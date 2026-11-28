<?php

namespace App\Services;

use App\Models\BulkRevertItem;
use App\Models\BulkRevertSession;
use App\Models\FieldVisit;
use App\Models\Member;
use App\Models\MemberScore;
use App\Models\PaymentInfo;
use App\Models\PendingChange;
use App\Support\RevertPlan;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * التراجع عن العمليات الجماعية (صفحة «التراجع الجماعي»).
 *
 * run() يحفظ قبل العملية قيم الحقول التي ستغيّرها — في جدول الأعضاء، وسجل النقاط، وآخر جولة ميدانية،
 * ومعلومات الدفع — ثم ينفّذها ويحفظ القيم بعدها. التراجع يعيد هذه الحقول وحدها، ويحذف الجولات التي
 * أنشأتها العملية، ويترك كل مستفيد تغيّرت هذه الحقول عنده بعد العملية، فلا يمحو تعديلاً أحدث.
 *
 * العمليات القديمة (قبل هذا) حفظت جدول الأعضاء وسجل النقاط فقط وبلا قيم «بعد»: يُعاد منها الحقل الذي
 * غيّرته العملية فقط، ولا يمكن التراجع عن ما غيّرته في الجولات الميدانية أو معلومات الدفع.
 */
class BulkRevertService
{
    /** حقول «التعديل الجماعي» المحفوظة في آخر جولة ميدانية / في معلومات الدفع => اسم عمودها هناك */
    public const VISIT_FIELDS   = ['field_visit_status_id' => 'field_visit_status_id', 'fv_visitor' => 'visitor'];
    public const PAYMENT_FIELDS = ['payment_data_entry_name' => 'data_entry_name'];

    /** عمليات النقاط تغيّر مجموع النقاط والمبلغ المقدّر وسجل النقاط كله */
    private const SCORES       = 'scores';
    private const SCORE_FIELDS = ['score', 'estimated_amount', self::SCORES];

    /**
     * ينفّذ عملية جماعية قابلة للتراجع — الحفظ قبلها وتنفيذها والحفظ بعدها معاً أو لا شيء.
     * $fields: حقول «التعديل الجماعي» (bulk_update)؛ عمليات النقاط تُعرف حقولها من نوعها.
     */
    public static function run(array $memberIds, string $operation, string $description, callable $apply, array $fields = []): BulkRevertSession
    {
        $fields = $operation === 'bulk_update' ? array_values(array_unique($fields)) : self::SCORE_FIELDS;

        return DB::transaction(function () use ($memberIds, $operation, $description, $apply, $fields) {
            $session = self::capture($memberIds, $operation, $description, $fields);
            $apply();
            self::recordAfter($session, $fields);

            return $session;
        });
    }

    /** حالة كل مستفيد عند التراجع */
    public const STATUS_LABELS = [
        'restore'  => 'سيُعاد',
        'changed'  => 'تغيّرت بياناته بعد العملية',
        'missing'  => 'حُذف المستفيد',
        'reverted' => 'أُعيد',
        'left'     => 'تُرك (تغيّر بعد العملية)',
        'unrestored' => 'لم يُعَد (التراجع القديم لم يشمل الجولات)',
    ];

    /**
     * يعيد ما غيّرته العملية — للجميع، أو للمستفيدين المحددين فقط ($memberIds).
     *
     * @return array{restored: int, skipped: int}
     * @throws \DomainException إن تعذّر التراجع (السبب في الرسالة)
     */
    public static function revert(BulkRevertSession $session, ?array $memberIds = null): array
    {
        return DB::transaction(function () use ($session, $memberIds) {
            $session = BulkRevertSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($reason = self::overview([$session], $memberIds)[$session->id]['blocker']) {
                throw new \DomainException($reason);
            }

            $fields   = self::fieldsOf($session, $session->items()->first());
            $restored = $skipped = 0;
            $stamp    = ['at' => now()->toDateTimeString(), 'by' => Auth::id()];

            self::items($session, $memberIds)->chunkById(500, function (Collection $items) use ($fields, $stamp, &$restored, &$skipped) {
                $done = [];
                foreach (self::evaluate($items, $fields) as $row) {
                    if ($row['status'] === 'restore') {
                        self::restore($row['member'], $row['item'], $row['before'], $fields, $row['visit'], $row['createdVisit'], $row['payment']);
                        $done[] = $row['item'];
                        $restored++;
                    } elseif ($row['status'] !== 'reverted') {
                        $skipped++; // تغيّر بعد العملية أو حُذف: يبقى كما هو
                    }
                }
                self::markReverted($done, $stamp);
            });

            // تكتمل العملية حين لا يبقى فيها من يمكن إعادته
            $left = $memberIds === null ? 0 : self::items($session)->where('member_snapshot', 'not like', '%"__reverted"%')->count();
            if ($left === 0) {
                $session->update(['reverted_at' => now(), 'reverted_by' => Auth::id()]);
            }

            ActivityLogger::log('updated', ($memberIds === null ? 'تراجع جماعي: ' : 'تراجع جزئي: ')
                . "{$session->display_description} ({$restored} مستفيد"
                . ($skipped ? "، وتُرك {$skipped} تغيّرت بياناتهم بعد العملية" : '') . ')');

            return ['restored' => $restored, 'skipped' => $skipped];
        });
    }

    /**
     * ما سيحدث عند التراجع، دون تنفيذه: كم مستفيداً يُعاد، ومن يُترك ولماذا، وأمثلة لما سيُعاد.
     *
     * @return array{blocker: ?string, restore: int, skip: int, samples: array, skipped: array}
     */
    public static function preview(BulkRevertSession $session, ?array $memberIds = null): array
    {
        $first   = $session->items()->first();
        $fields  = self::fieldsOf($session, $first);
        $result  = [
            'blocker' => self::overview([$session], $memberIds)[$session->id]['blocker'],
            // عملية قديمة لم تُحفظ قيمها بعد التنفيذ: لا يُعرف من تغيّر بعدها، فيُعاد الجميع
            'legacy'  => self::isLegacy($first),
            'restore' => 0, 'skip' => 0, 'samples' => [], 'skipped' => [],
        ];

        self::items($session, $memberIds)->chunkById(500, function (Collection $items) use ($fields, &$result) {
            foreach (self::evaluate($items, $fields) as $row) {
                if ($row['status'] === 'restore') {
                    $result['restore']++;
                    if (count($result['samples']) < 5) {
                        $result['samples'][] = self::present($row, $fields);
                    }
                } elseif ($row['status'] !== 'reverted') {
                    $result['skip']++;
                    if (count($result['skipped']) < 30) {
                        $result['skipped'][] = self::present($row, $fields);
                    }
                }
            }
        });

        return $result;
    }

    /**
     * كل مستفيدي العملية مع قيمهم قبلها وبعدها والآن، وحالة كل منهم — لصفحة تفاصيل العملية والتصدير.
     *
     * @return Collection<int, array{member_id: int, name: string, dossier: ?string, status: string, changes: array}>
     */
    public static function rows(BulkRevertSession $session): Collection
    {
        $fields = self::fieldsOf($session, $session->items()->first());
        $rows   = collect();

        // عملية تم التراجع عنها: من لم يُعلَّم «أُعيد» تُرك لأنه تغيّر بعدها — والتراجع القديم لم يكن يعلّم أحداً،
        // وكان يعيد جدول الأعضاء فقط: ما غيّرته العملية في الجولات أو معلومات الدفع لم يُعَد
        $reverted = $session->reverted_at !== null;
        $flagged  = $reverted && self::items($session)->where('member_snapshot', 'like', '%"__reverted"%')->exists();
        $oldUndo  = $reverted && ! $flagged
            ? ((self::visitColumns($fields) || self::paymentColumns($fields)) ? 'unrestored' : 'reverted')
            : null;

        $session->items()->chunkById(500, function (Collection $items) use ($fields, $rows, $reverted, $oldUndo) {
            foreach (self::evaluate($items, $fields) as $row) {
                if ($reverted && $row['status'] !== 'reverted') {
                    $row['status'] = $oldUndo ?? 'left';
                }
                $rows->push(self::present($row, $fields));
            }
        });

        return $rows;
    }

    /** وصف ما تضعه عملية «التعديل الجماعي»: «الحالة النهائية ← كامل1، المنطقة ← بدون» */
    public static function describe(array $data): string
    {
        $labels = PendingChange::memberFieldLabels();

        return implode('، ', array_map(
            fn ($field, $value) => ($labels[$field] ?? $field) . ' ← ' . self::formatValue($field, $value),
            array_keys($data), $data,
        ));
    }

    /** قيمة حقل كما يفهمها المستخدم: اسم الحالة بدل رقمها، «بدون» للفارغ */
    public static function formatValue(string $field, mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'بدون';
        }
        $lookups = once(fn () => array_map(fn ($model) => rescue(fn () => $model::pluck('name', 'id')->all(), [], false), [
            'verification_status_id' => \App\Models\VerificationStatus::class,
            'final_status_id'        => \App\Models\FinalStatus::class,
            'housing_status_id'      => \App\Models\HousingStatus::class,
            'region_id'              => \App\Models\Region::class,
            'sector_id'              => \App\Models\Sector::class,
            'field_visit_status_id'  => \App\Models\FieldVisitStatus::class,
        ]));

        return match (true) {
            $field === 'sham_cash_account'           => ['done' => 'تم', 'manual' => 'يدوي'][$value] ?? (string) $value,
            in_array($field, ['estimated_amount', 'final_amount'], true) => number_format((float) $value) . ' ل.س',
            isset($lookups[$field])                  => $lookups[$field][$value] ?? "#{$value}",
            default                                  => Str::limit((string) $value, 60),
        };
    }

    /** عملية سُجّلت قبل حفظ القيم بعد التنفيذ: لا يُعرف من تغيّر بعدها */
    public static function isLegacy(?BulkRevertItem $item): bool
    {
        return $item !== null && ! array_key_exists('__after', $item->member_snapshot ?? []);
    }

    /** عناصر العملية، أو عناصر مستفيدين محددين فيها */
    private static function items(BulkRevertSession $session, ?array $memberIds = null)
    {
        return $session->items()->when($memberIds !== null, fn ($q) => $q->whereIn('member_id', $memberIds));
    }

    /**
     * يقيّم كل مستفيد: يُعاد (restore)، أو تغيّرت بياناته بعد العملية (changed)، أو حُذف (missing)، أو أُعيد سابقاً (reverted).
     *
     * @return array<int, array> مع النماذج اللازمة للإعادة
     */
    private static function evaluate(Collection $items, array $fields): array
    {
        $ids      = $items->pluck('member_id')->all();
        $members  = Member::with('scores')->whereIn('id', $ids)->get()->keyBy('id');
        $visitIds = $items->flatMap(fn (BulkRevertItem $item) => [
            $item->member_snapshot['__visit']['id'] ?? null,
            $item->member_snapshot['__after']['visit']['id'] ?? null,
        ])->filter()->unique()->values()->all();
        $visits   = $visitIds ? FieldVisit::whereIn('id', $visitIds)->get()->keyBy('id') : collect();
        $payments = self::paymentColumns($fields) ? PaymentInfo::whereIn('member_id', $ids)->get()->keyBy('member_id') : collect();
        // عملية قديمة لم تحفظ أي جولة: تُعرض آخر جولة لكل مستفيد كما هي الآن
        $latest   = self::visitColumns($fields) && self::isLegacy($items->first())
            ? BulkMemberUpdater::latestVisits($ids) : collect();

        $rows = [];
        foreach ($items as $item) {
            $before       = $item->member_snapshot ?? [];
            $after        = $before['__after'] ?? null;
            $member       = $members->get($item->member_id);
            $visitBefore  = $before['__visit'] ?? null;
            $visitAfter   = $after['visit'] ?? null;
            $createdVisit = $visitBefore === null && $visitAfter !== null; // لم تكن له جولة فأنشأتها العملية
            $visit        = $visits->get($visitBefore['id'] ?? $visitAfter['id'] ?? 0) ?? $latest->get($item->member_id);
            $payment      = $payments->get($item->member_id);

            $status = match (true) {
                isset($before['__reverted']) => 'reverted',
                $member === null             => 'missing',
                // تغيّرت بعد العملية: يبقى التعديل الأحدث
                $after !== null && ! RevertPlan::same($after, self::state($member, $visit, $payment, $fields, $createdVisit)) => 'changed',
                default                      => 'restore',
            };

            $rows[] = compact('item', 'member', 'before', 'after', 'visit', 'createdVisit', 'payment', 'status');
        }

        return $rows;
    }

    /** مستفيد في العملية كما يُعرض: قيم كل حقل قبل العملية وبعدها والآن */
    private static function present(array $row, array $fields): array
    {
        $labels  = PendingChange::memberFieldLabels();
        $before  = $row['before'];
        $after   = $row['after'];
        $changes = [];

        foreach (self::memberColumns($fields) as $column) {
            $changes[] = [
                'label'  => $labels[$column] ?? $column,
                'before' => self::formatValue($column, $before[$column] ?? null),
                'after'  => $after !== null ? self::formatValue($column, $after['member'][$column] ?? null) : null,
                'now'    => $row['member'] ? self::formatValue($column, $row['member']->{$column}) : '—',
            ];
        }
        foreach ([[self::VISIT_FIELDS, '__visit', 'visit'], [self::PAYMENT_FIELDS, '__payment', 'payment']] as [$map, $beforeKey, $afterKey]) {
            foreach (array_intersect_key($map, array_flip($fields)) as $field => $column) {
                $none   = $afterKey === 'visit' ? 'لا توجد جولة' : 'لا توجد معلومات دفع';
                $value  = fn (?array $state) => $state === null ? $none : self::formatValue($field, $state[$column] ?? null);
                $model  = $row[$afterKey];
                $changes[] = [
                    'label'  => $labels[$field] ?? $field,
                    'before' => array_key_exists($beforeKey, $before) ? $value($before[$beforeKey]) : '—',
                    'after'  => $after !== null ? $value($after[$afterKey] ?? null) : null,
                    'now'    => $model ? self::formatValue($field, $model->{$column}) : $none,
                ];
            }
        }

        return [
            'member_id' => $row['item']->member_id,
            'name'      => $row['member']?->full_name ?? 'مستفيد محذوف',
            'dossier'   => $row['member']?->dossier_number,
            'status'    => $row['status'],
            'changes'   => $changes,
        ];
    }

    /** يعلّم المستفيدين الذين أُعيدوا، فلا يُعادون مرة ثانية ولا يمنعون التراجع عن عمليات أقدم */
    private static function markReverted(array $items, array $stamp): void
    {
        if (! $items) {
            return;
        }
        $rows = array_map(fn (BulkRevertItem $item) => [
            'id'              => $item->id,
            'session_id'      => $item->session_id,
            'member_id'       => $item->member_id,
            'member_snapshot' => self::json(($item->member_snapshot ?? []) + ['__reverted' => $stamp]),
            'scores_snapshot' => $item->getRawOriginal('scores_snapshot'),
            'created_at'      => $item->getRawOriginal('created_at'),
        ], $items);

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('bulk_revert_items')->upsert($chunk, ['id'], ['member_snapshot']);
        }
    }

    /**
     * لكل عملية: الحقول التي يعيدها التراجع، وسبب عدم إمكانه (null = ممكن).
     *
     * @param array|null $memberIds للتراجع الجزئي: يُفحص هؤلاء المستفيدون فقط
     * @return array<int, array{fields: string[], blocker: ?string}>
     */
    public static function overview(iterable $sessions, ?array $memberIds = null): array
    {
        $sessions = collect($sessions);
        $active   = BulkRevertSession::whereNull('reverted_at')->get(['id', 'operation', 'description']);
        $ids      = $active->pluck('id')->merge($sessions->pluck('id'))->unique()->values()->all();
        $first    = BulkRevertItem::whereIn('id', BulkRevertItem::selectRaw('MIN(id)')->whereIn('session_id', $ids)->groupBy('session_id'))
            ->get()->keyBy('session_id');
        $fields   = $active->concat($sessions)->mapWithKeys(fn ($s) => [$s->id => self::fieldsOf($s, $first->get($s->id))]);

        return $sessions->mapWithKeys(fn (BulkRevertSession $session) => [$session->id => [
            'fields'  => $fields[$session->id],
            'blocker' => self::blocker($session, $fields, $first->get($session->id), $active, $memberIds),
        ]])->all();
    }

    /** أسماء الحقول بالعربية */
    public static function fieldLabels(array $fields): string
    {
        if (array_intersect($fields, [self::SCORES])) {
            return 'النقاط والمبلغ المقدّر';
        }
        $labels = PendingChange::memberFieldLabels();

        return implode('، ', array_map(fn ($field) => $labels[$field] ?? $field, $fields));
    }

    private static function capture(array $memberIds, string $operation, string $description, array $fields): BulkRevertSession
    {
        $members = Member::with('scores')->whereIn('id', $memberIds)->get();

        $session = BulkRevertSession::create([
            'user_id'        => Auth::id(),
            'operation'      => $operation,
            'description'    => Str::limit($description, 495),
            'affected_count' => $members->count(),
        ]);

        $visits   = self::visitColumns($fields) ? BulkMemberUpdater::latestVisits($members->modelKeys()) : null;
        $payments = self::paymentColumns($fields) ? PaymentInfo::whereIn('member_id', $members->modelKeys())->get()->keyBy('member_id') : null;

        $now  = now();
        $rows = $members->map(function (Member $member) use ($session, $fields, $visits, $payments, $now) {
            $before = $member->only(self::memberColumns($fields)) + ['__fields' => $fields];
            if ($visits !== null) {
                $before['__visit'] = self::visitState($visits->get($member->id), $fields);
            }
            if ($payments !== null) {
                $before['__payment'] = $payments->get($member->id)?->only(self::paymentColumns($fields));
            }

            return [
                'session_id'      => $session->id,
                'member_id'       => $member->id,
                'member_snapshot' => self::json($before),
                'scores_snapshot' => in_array(self::SCORES, $fields, true) && $member->scores
                    ? self::json($member->scores->only($member->scores->getFillable()))
                    : null,
                'created_at'      => $now,
            ];
        })->all();

        foreach (array_chunk($rows, 500) as $chunk) {
            BulkRevertItem::insert($chunk);
        }

        return $session;
    }

    /** يحفظ قيم الحقول بعد العملية، ليُعرف عند التراجع من تغيّر بعدها */
    private static function recordAfter(BulkRevertSession $session, array $fields): void
    {
        $session->items()->chunkById(500, function (Collection $items) use ($fields) {
            $ids      = $items->pluck('member_id')->all();
            $members  = Member::with('scores')->whereIn('id', $ids)->get()->keyBy('id');
            $visits   = self::visitColumns($fields) ? BulkMemberUpdater::latestVisits($ids) : collect();
            $payments = self::paymentColumns($fields) ? PaymentInfo::whereIn('member_id', $ids)->get()->keyBy('member_id') : collect();

            $rows = $items->map(function (BulkRevertItem $item) use ($fields, $members, $visits, $payments) {
                $before  = $item->member_snapshot;
                $visit   = $visits->get($item->member_id);
                $created = array_key_exists('__visit', $before) && $before['__visit'] === null && $visit !== null;
                $member  = $members->get($item->member_id);
                $before['__after'] = $member ? self::state($member, $visit, $payments->get($item->member_id), $fields, $created) : null;

                return [
                    'id'              => $item->id,
                    'session_id'      => $item->session_id,
                    'member_id'       => $item->member_id,
                    'member_snapshot' => self::json($before),
                    'scores_snapshot' => $item->getRawOriginal('scores_snapshot'),
                    'created_at'      => $item->getRawOriginal('created_at'),
                ];
            })->all();

            DB::table('bulk_revert_items')->upsert($rows, ['id'], ['member_snapshot']);
        });
    }

    private static function restore(Member $member, BulkRevertItem $item, array $before, array $fields, ?FieldVisit $visit, bool $createdVisit, ?PaymentInfo $payment): void
    {
        if ($columns = self::memberColumns($fields)) {
            $member->fill(Arr::only($before, $columns))->save();
        }

        if (in_array(self::SCORES, $fields, true)) {
            if ($scores = $item->scores_snapshot) {
                ($member->scores ?? new MemberScore(['member_id' => $member->id]))
                    ->fill(Arr::only($scores, (new MemberScore)->getFillable()))->save();
            } else {
                $member->scores?->delete(); // لم يكن له سجل نقاط قبل العملية
            }
        }

        if (($columns = self::visitColumns($fields)) && $visit) {
            if ($createdVisit) {
                $visit->delete();
            } elseif (isset($before['__visit'])) {
                $visit->update(Arr::only($before['__visit'], $columns));
            }
        }

        if (($columns = self::paymentColumns($fields)) && $payment && ! empty($before['__payment'])) {
            $payment->update(Arr::only($before['__payment'], $columns));
        }
    }

    private static function blocker(BulkRevertSession $session, Collection $fields, ?BulkRevertItem $first, Collection $active, ?array $memberIds = null): ?string
    {
        if ($session->reverted_at !== null) {
            return 'تم التراجع عن هذه العملية مسبقاً.';
        }
        $own = $fields[$session->id];
        if (! $first || ! $own) {
            return 'لا توجد بيانات محفوظة لهذه العملية.';
        }
        if (! array_key_exists('__after', $first->member_snapshot ?? []) && (self::visitColumns($own) || self::paymentColumns($own))) {
            return 'نُفّذت قبل حفظ القيم السابقة للجولات الميدانية ومعلومات الدفع، فلا يمكن إعادتها تلقائياً.';
        }

        // التراجع بالترتيب: عملية أحدث غيّرت الحقل نفسه لبعض المستفيدين أنفسهم تُلغى أولاً
        $newer = $active->filter(fn ($s) => $s->id > $session->id && array_intersect($fields[$s->id], $own))->pluck('id');
        if ($newer->isNotEmpty()) {
            $conflicts = BulkRevertItem::whereIn('session_id', $newer)
                ->whereIn('member_id', BulkRevertItem::select('member_id')->where('session_id', $session->id))
                ->when($memberIds !== null, fn ($q) => $q->whereIn('member_id', $memberIds))
                ->where('member_snapshot', 'not like', '%"__reverted"%') // من أُعيد في العملية الأحدث لم يعد يمنع
                ->distinct()->orderByDesc('session_id')->pluck('session_id');
            if ($conflicts->isNotEmpty()) {
                return 'عمليات أحدث غيّرت الحقول نفسها لبعض المستفيدين أنفسهم: '
                    . $conflicts->map(fn ($id) => "#{$id}")->implode('، ') . ' — تراجع عنها أولاً.';
            }
        }

        return null;
    }

    /** الحقول التي غيّرتها العملية */
    private static function fieldsOf(BulkRevertSession $session, ?BulkRevertItem $first): array
    {
        if ($session->operation !== 'bulk_update') {
            return self::SCORE_FIELDS;
        }
        if (isset($first?->member_snapshot['__fields'])) {
            return $first->member_snapshot['__fields'];
        }
        // عملية قديمة: حقولها مكتوبة في الوصف «تعديل جماعي على 7 مستفيد: field_visit_status_id، …»
        $listed = preg_split('/\s*[،,]\s*/u', trim(Str::after($session->description, ': ')));

        return array_values(array_intersect($listed, BulkMemberUpdater::FIELDS));
    }

    /** قيم الحقول التي تغيّرها العملية، الآن */
    private static function state(Member $member, ?FieldVisit $visit, ?PaymentInfo $payment, array $fields, bool $createdVisit): array
    {
        $state = ['member' => $member->only(self::memberColumns($fields))];
        if (in_array(self::SCORES, $fields, true)) {
            $state['scores'] = $member->scores?->only($member->scores->getFillable());
        }
        if (self::visitColumns($fields)) {
            $state['visit'] = self::visitState($visit, $fields);
            // جولة أنشأتها العملية تُحذف عند التراجع — إلا إن عُدّلت بعدها (أُضيف لها تاريخ أو ملاحظات…)
            if ($createdVisit && $visit) {
                $state['visit']['updated_at'] = $visit->getRawOriginal('updated_at');
            }
        }
        if (self::paymentColumns($fields)) {
            $state['payment'] = $payment?->only(self::paymentColumns($fields));
        }

        return $state;
    }

    private static function visitState(?FieldVisit $visit, array $fields): ?array
    {
        return $visit ? ['id' => $visit->id] + $visit->only(self::visitColumns($fields)) : null;
    }

    private static function memberColumns(array $fields): array
    {
        return array_values(array_diff($fields, [self::SCORES], array_keys(self::VISIT_FIELDS), array_keys(self::PAYMENT_FIELDS)));
    }

    private static function visitColumns(array $fields): array
    {
        return array_values(array_intersect_key(self::VISIT_FIELDS, array_flip($fields)));
    }

    private static function paymentColumns(array $fields): array
    {
        return array_values(array_intersect_key(self::PAYMENT_FIELDS, array_flip($fields)));
    }

    private static function json(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE);
    }
}
