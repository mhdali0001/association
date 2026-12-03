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
    public static function run(array $memberIds, string $operation, string $description, callable $apply, array $fields = [], array $values = []): BulkRevertSession
    {
        $fields = $operation === 'bulk_update' ? array_values(array_unique($fields)) : self::SCORE_FIELDS;

        return DB::transaction(function () use ($memberIds, $operation, $description, $apply, $fields, $values) {
            $session = self::capture($memberIds, $operation, $description, $fields, $values);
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
        'held'     => 'عدّلته عملية أحدث',
        'left'     => 'تُرك (تغيّر بعد العملية)',
        'unrestored' => 'لم يُعَد (التراجع القديم لم يشمل الجولات)',
    ];

    /** من لم يُعَد، لأيّ سبب — لقائمة «لم يُعَد» بعد التراجع */
    public const NOT_RESTORED = ['held', 'changed', 'left', 'missing', 'unrestored'];

    /**
     * يعيد ما غيّرته العملية — للجميع، أو للمستفيدين المحددين فقط ($memberIds).
     * يُعاد كل من لم يتغيّر بعدها؛ ومن غيّرته عملية أحدث يبقى معلّقاً، فيُعاد بعد التراجع عن تلك العملية.
     *
     * @return array{restored: int, skipped: int, held: int, changed: int, missing: int}
     * @throws \DomainException إن لم يكن هناك من يمكن إعادته (السبب في الرسالة)
     */
    public static function revert(BulkRevertSession $session, ?array $memberIds = null): array
    {
        return DB::transaction(function () use ($session, $memberIds) {
            $session = BulkRevertSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($reason = self::overview([$session], $memberIds)[$session->id]['blocker']) {
                throw new \DomainException($reason);
            }

            $fields = self::fieldsOf($session, $session->items()->first());
            $newer  = self::newerOverlapping($session, $fields);
            $counts = ['restored' => 0, 'held' => 0, 'changed' => 0, 'missing' => 0];
            $stamp  = ['at' => now()->toDateTimeString(), 'by' => Auth::id()];

            // عملية غيّرت حقول جدول المستفيدين فقط (كالحالة النهائية): من يعود إلى القيمة نفسها يُعاد باستعلام واحد
            $columns = self::memberColumns($fields);
            $simple  = $columns && ! in_array(self::SCORES, $fields, true) && ! self::visitColumns($fields) && ! self::paymentColumns($fields);

            self::items($session, $memberIds)->chunkById(500, function (Collection $items) use ($fields, $newer, $stamp, $columns, $simple, &$counts) {
                $done = []; $groups = [];
                foreach (self::evaluate($items, $fields, self::heldBy($newer, $items->pluck('member_id')->all())) as $row) {
                    if ($row['status'] === 'restore') {
                        if ($simple) {
                            $groups[json_encode(Arr::only($row['before'], $columns))][] = $row['member']->id;
                        } else {
                            self::restore($row['member'], $row['item'], $row['before'], $fields, $row['visit'], $row['createdVisit'], $row['payment']);
                        }
                        $done[] = $row['item'];
                        $counts['restored']++;
                    } elseif (isset($counts[$row['status']])) {
                        $counts[$row['status']]++; // يبقى كما هو
                    }
                }
                foreach ($groups as $values => $ids) {
                    Member::whereIn('id', $ids)->update(json_decode($values, true));
                }
                // القطاع يتبع المنطقة: من أُعيدت منطقته يأخذ قطاعها (العمليات القديمة حفظت المنطقة وحدها)
                if ($groups && in_array('region_id', $columns, true)) {
                    Member::syncSectorsFromRegions(array_merge(...array_values($groups)));
                }
                self::markReverted($done, $stamp);
            });

            // تكتمل العملية حين لا يبقى من ينتظر: من غيّرتهم عمليات أحدث تبقى العملية مفتوحة لأجلهم
            $remaining = self::items($session)->where('member_snapshot', 'not like', '%"__reverted"%');
            $stillHeld = $newer->isEmpty() ? 0 : (clone $remaining)->whereIn('member_id', self::heldQuery($newer))->count();
            if ((clone $remaining)->count() === 0 || ($memberIds === null && $stillHeld === 0)) {
                $session->update(['reverted_at' => now(), 'reverted_by' => Auth::id()]);
            }

            $counts['skipped'] = $counts['held'] + $counts['changed'] + $counts['missing'];
            ActivityLogger::log('updated', ($memberIds === null ? 'تراجع جماعي: ' : 'تراجع جزئي: ')
                . "{$session->display_description} ({$counts['restored']} مستفيد"
                . ($counts['held'] ? "، وتُرك {$counts['held']} غيّرتهم عمليات أحدث" : '')
                . ($counts['changed'] ? "، و{$counts['changed']} تغيّرت بياناتهم بعد العملية" : '')
                . ($counts['missing'] ? "، و{$counts['missing']} حُذفوا" : '') . ')');

            return $counts;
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
        $newer   = self::newerOverlapping($session, $fields);
        $result  = [
            'blocker' => self::overview([$session], $memberIds)[$session->id]['blocker'],
            // عملية قديمة لم تُحفظ قيمها بعد التنفيذ: لا يُعرف من تغيّر بعدها، فيُعاد الجميع
            'legacy'  => self::isLegacy($first),
            'restore' => 0, 'skip' => 0, 'held' => 0, 'changed' => 0, 'missing' => 0, 'samples' => [], 'skipped' => [],
        ];

        self::items($session, $memberIds)->chunkById(500, function (Collection $items) use ($fields, $newer, &$result) {
            foreach (self::evaluate($items, $fields, self::heldBy($newer, $items->pluck('member_id')->all())) as $row) {
                if ($row['status'] === 'restore') {
                    $result['restore']++;
                    if (count($result['samples']) < 5) {
                        $result['samples'][] = self::present($row, $fields);
                    }
                } elseif ($row['status'] !== 'reverted') {
                    $result['skip']++;
                    $result[$row['status']] = ($result[$row['status']] ?? 0) + 1;
                    if (count($result['skipped']) < 30) {
                        $result['skipped'][] = self::present($row, $fields);
                    }
                }
            }
        });
        $result['skipped'] = self::explain($session, $result['skipped']);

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

        $newer = $reverted ? collect() : self::newerOverlapping($session, $fields);
        $held  = self::heldBy($newer, null, $session);

        $session->items()->chunkById(500, function (Collection $items) use ($fields, $rows, $reverted, $oldUndo, $held) {
            foreach (self::evaluate($items, $fields, $held) as $row) {
                if ($reverted && $row['status'] !== 'reverted') {
                    $row['status'] = $oldUndo ?? (in_array($row['status'], ['changed', 'missing'], true) ? $row['status'] : 'left');
                }
                $rows->push(self::present($row, $fields));
            }
        });

        return $rows;
    }

    /**
     * سبب عدم إعادة كل مستفيد (للعرض): العملية الأحدث التي غيّرته، أو آخر ما عدّله بعد العملية.
     *
     * @param array $rows صفوف من rows()/preview() — تُحسب الأسباب للصفحة المعروضة فقط
     */
    public static function explain(BulkRevertSession $session, array $rows): array
    {
        $holders = collect($rows)->pluck('held_by')->flatten()->unique()->values()->all();
        $names   = $holders ? BulkRevertSession::whereIn('id', $holders)->get()->mapWithKeys(fn ($s) => [$s->id => $s->display_description]) : collect();

        foreach ($rows as &$row) {
            $row['reason'] = match ($row['status']) {
                'held'               => self::heldReason($row['held_by'], $names),
                'changed', 'left'    => self::lastChange($row['member_id'], $session->created_at),
                'missing'            => 'حُذف المستفيد بعد العملية.',
                'unrestored'         => 'التراجع القديم كان يعيد جدول المستفيدين فقط، لا الجولات الميدانية.',
                default              => null,
            };
        }

        return $rows;
    }

    private static function heldReason(array $sessionIds, Collection $names): string
    {
        $newest = $sessionIds[0];
        $text   = "غيّرته العملية الأحدث #{$newest}" . ($names->has($newest) ? ' (' . Str::limit($names[$newest], 70) . ')' : '');
        if (count($sessionIds) > 1) {
            $text .= '، وكذلك ' . implode('، ', array_map(fn ($id) => "#{$id}", array_slice($sessionIds, 1)));
        }

        return $text . ' — يمكن إعادته بعد التراجع عنها.';
    }

    /** آخر ما عدّل المستفيد بعد العملية: طلب وُوفق عليه، أو تعديل مسجّل في سجل النشاط */
    private static function lastChange(int $memberId, $since): string
    {
        $request = PendingChange::where('model_type', 'member')->where('model_id', $memberId)->where('status', 'approved')
            ->where('reviewed_at', '>', $since)->latest('reviewed_at')->first(['id', 'reviewed_at']);
        $log = \App\Models\ActivityLog::with('user:id,name')->where('subject_type', 'Member')->where('subject_id', $memberId)
            ->where('action', 'updated')->where('created_at', '>', $since)->latest('id')->first(['id', 'description', 'created_at', 'user_id']);

        if ($request && (! $log || $request->reviewed_at->gt($log->created_at))) {
            return "عُدّل بعد العملية بطلب #{$request->id} (وُوفق عليه في {$request->reviewed_at->format('Y/m/d')}).";
        }
        if ($log) {
            $who = $log->user?->name ? " — {$log->user->name}" : '';
            return 'عُدّل بعد العملية: ' . Str::limit(Str::before($log->description, ':'), 40) . "{$who} في {$log->created_at->format('Y/m/d')}.";
        }

        return 'تغيّرت بياناته بعد العملية.';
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
    private static function evaluate(Collection $items, array $fields, array $held = []): array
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

            $heldBy = $held[$item->member_id] ?? [];
            $status = match (true) {
                isset($before['__reverted']) => 'reverted',
                $member === null             => 'missing',
                // غيّرته عملية جماعية أحدث على الحقل نفسه: يُعاد بعد التراجع عنها
                $heldBy !== []               => 'held',
                // تغيّرت بعد العملية: يبقى التعديل الأحدث
                $after !== null && ! RevertPlan::same($after, self::state($member, $visit, $payment, $fields, $createdVisit)) => 'changed',
                default                      => 'restore',
            };

            $rows[] = compact('item', 'member', 'before', 'after', 'visit', 'createdVisit', 'payment', 'status', 'heldBy');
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
            'held_by'   => $row['heldBy'] ?? [],
            'reason'    => null, // explain() يملؤه للصفحة المعروضة
            'changes'   => $changes,
        ];
    }

    /** العمليات الأحدث النشطة التي غيّرت حقلاً من حقول هذه العملية، الأحدث أولاً */
    private static function newerOverlapping(BulkRevertSession $session, array $fields): Collection
    {
        $newer = BulkRevertSession::whereNull('reverted_at')->where('id', '>', $session->id)->orderByDesc('id')->get(['id', 'operation', 'description']);
        if ($newer->isEmpty()) {
            return $newer;
        }
        $first = self::firstItems($newer->modelKeys());

        return $newer->filter(fn ($s) => array_intersect(self::fieldsOf($s, $first->get($s->id)), $fields))->values();
    }

    /** مستفيدو العمليات الأحدث الذين لم يُتراجع عنهم فيها */
    private static function heldQuery(Collection $newer)
    {
        return BulkRevertItem::select('member_id')->whereIn('session_id', $newer->modelKeys())
            ->where('member_snapshot', 'not like', '%"__reverted"%');
    }

    /**
     * من غيّرتهم العمليات الأحدث => أرقام تلك العمليات (الأحدث أولاً)
     *
     * @param array|null $memberIds هؤلاء فقط، أو كل مستفيدي $session
     */
    private static function heldBy(Collection $newer, ?array $memberIds, ?BulkRevertSession $session = null): array
    {
        if ($newer->isEmpty()) {
            return [];
        }
        $held = [];
        BulkRevertItem::whereIn('session_id', $newer->modelKeys())
            ->where('member_snapshot', 'not like', '%"__reverted"%')
            ->when($memberIds !== null, fn ($q) => $q->whereIn('member_id', $memberIds))
            ->when($memberIds === null && $session, fn ($q) => $q->whereIn('member_id', BulkRevertItem::select('member_id')->where('session_id', $session->id)))
            ->orderByDesc('session_id')
            ->get(['session_id', 'member_id'])
            ->each(function ($row) use (&$held) { $held[$row->member_id][] = $row->session_id; });

        return $held;
    }

    private static function firstItems(array $sessionIds): Collection
    {
        return BulkRevertItem::whereIn('id', BulkRevertItem::selectRaw('MIN(id)')->whereIn('session_id', $sessionIds)->groupBy('session_id'))
            ->get()->keyBy('session_id');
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
     * free: من يمكن إعادتهم (لم تغيّرهم عملية أحدث)، held: من غيّرتهم عمليات أحدث، holders: أرقام تلك العمليات.
     *
     * @param array|null $memberIds للتراجع الجزئي: يُفحص هؤلاء المستفيدون فقط
     * @return array<int, array{fields: string[], blocker: ?string, free: int, held: int, holders: int[]}>
     */
    public static function overview(iterable $sessions, ?array $memberIds = null): array
    {
        $sessions = collect($sessions);
        $active   = BulkRevertSession::whereNull('reverted_at')->get(['id', 'operation', 'description']);
        $ids      = $active->pluck('id')->merge($sessions->pluck('id'))->unique()->values()->all();
        $first    = self::firstItems($ids);
        $fields   = $active->concat($sessions)->mapWithKeys(fn ($s) => [$s->id => self::fieldsOf($s, $first->get($s->id))]);
        $members  = self::memberMap($ids);

        return $sessions->mapWithKeys(fn (BulkRevertSession $session) => [
            $session->id => ['fields' => $fields[$session->id]] + self::assess($session, $fields, $first->get($session->id), $active, $memberIds, $members),
        ])->all();
    }

    /**
     * مستفيدو كل عملية ممن لم يُتراجع عنهم فيها، باستعلام واحد: [رقم العملية => [رقم المستفيد => true]]
     */
    private static function memberMap(array $sessionIds): array
    {
        $map = [];
        DB::table('bulk_revert_items')->whereIn('session_id', $sessionIds)
            ->selectRaw('session_id, member_id, CASE WHEN member_snapshot LIKE ? THEN 1 ELSE 0 END AS reverted', ['%"__reverted"%'])
            ->get()
            ->each(function ($row) use (&$map) {
                $map[$row->session_id] ??= [];
                if (! $row->reverted) {
                    $map[$row->session_id][$row->member_id] = true;
                }
            });

        return $map;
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

    private static function capture(array $memberIds, string $operation, string $description, array $fields, array $values = []): BulkRevertSession
    {
        $members = Member::with('scores')->whereIn('id', $memberIds)->get();

        $session = BulkRevertSession::create([
            'user_id'        => Auth::id(),
            'operation'      => $operation,
            'description'    => Str::limit($description, 495),
            'affected_count' => $members->count(),
        ]);

        $visits   = self::visitColumns($fields) ? BulkMemberUpdater::visitsByMember($members->modelKeys()) : null;
        $payments = self::paymentColumns($fields) ? PaymentInfo::whereIn('member_id', $members->modelKeys())->get()->keyBy('member_id') : null;

        $now  = now();
        $rows = $members->map(function (Member $member) use ($session, $fields, $values, $visits, $payments, $now) {
            $before = $member->only(self::memberColumns($fields)) + ['__fields' => $fields];
            if ($visits !== null) {
                // الجولة التي ستعدّلها العملية (بقاعدة BulkMemberUpdater نفسها — الليبل لا يُكتب فوق زيارة حقيقية)،
                // وأكبر رقم جولة قبلها: ما فوقه أنشأته العملية
                $own = $visits->get($member->id, collect());
                $before['__visit']     = self::visitState($values ? BulkMemberUpdater::targetVisit($own, $values) : $own->last(), $fields);
                $before['__visit_max'] = (int) $own->max('id');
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
            // الجولة التي عدّلتها العملية نفسها — وقد تكون حذفتها (أُفرغت حالتها ولم يبقَ فيها شيء)
            $touched  = self::visitColumns($fields)
                ? FieldVisit::whereIn('id', $items->pluck('member_snapshot')->pluck('__visit.id')->filter()->all())->get()->keyBy('id') : collect();
            $payments = self::paymentColumns($fields) ? PaymentInfo::whereIn('member_id', $ids)->get()->keyBy('member_id') : collect();

            $rows = $items->map(function (BulkRevertItem $item) use ($fields, $members, $visits, $touched, $payments) {
                $before  = $item->member_snapshot;
                $visit   = isset($before['__visit']['id']) ? $touched->get($before['__visit']['id']) : $visits->get($item->member_id);
                if (! isset($before['__visit']['id']) && $visit && $visit->id <= ($before['__visit_max'] ?? 0)) {
                    $visit = null; // جولة كانت موجودة قبل العملية — لم تُنشئها هي
                }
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

        if ($columns = self::visitColumns($fields)) {
            if ($createdVisit) {
                $visit?->delete();
            } elseif (isset($before['__visit']) && $visit) {
                $visit->update(Arr::only($before['__visit'], $columns));
            } elseif (isset($before['__visit'])) {
                // حذفتها العملية (لم يبقَ فيها شيء بعد إفراغ حالتها): تُعاد كما كانت
                FieldVisit::create(['member_id' => $member->id] + Arr::only($before['__visit'], $columns));
            }
        }

        if (($columns = self::paymentColumns($fields)) && $payment && ! empty($before['__payment'])) {
            $payment->update(Arr::only($before['__payment'], $columns));
        }
    }

    /** @return array{blocker: ?string, free: int, held: int, holders: int[]} */
    private static function assess(BulkRevertSession $session, Collection $fields, ?BulkRevertItem $first, Collection $active, ?array $memberIds, array $members): array
    {
        $result = fn (?string $blocker, int $free = 0, int $held = 0, array $holders = []) => compact('blocker', 'free', 'held', 'holders');

        if ($session->reverted_at !== null) {
            return $result('تم التراجع عن هذه العملية مسبقاً.');
        }
        $own = $fields[$session->id];
        if (! $first || ! $own) {
            return $result('لا توجد بيانات محفوظة لهذه العملية.');
        }
        if (! array_key_exists('__after', $first->member_snapshot ?? []) && (self::visitColumns($own) || self::paymentColumns($own))) {
            return $result('نُفّذت قبل حفظ القيم السابقة للجولات الميدانية ومعلومات الدفع، فلا يمكن إعادتها تلقائياً.');
        }

        // من ينتظر التراجع، ومن غيّرته منهم عملية أحدث على الحقل نفسه (يُترك حتى يُتراجع عنها)
        $pending = $members[$session->id] ?? [];
        if ($memberIds !== null) {
            $pending = array_intersect_key($pending, array_flip($memberIds));
        }
        $heldSet = []; $holders = [];
        foreach ($active->filter(fn ($s) => $s->id > $session->id && array_intersect($fields[$s->id], $own))->sortByDesc('id') as $newer) {
            if ($overlap = array_intersect_key($pending, $members[$newer->id] ?? [])) {
                $holders[] = $newer->id;
                $heldSet  += $overlap;
            }
        }
        $held = count($heldSet);
        $free = count($pending) - $held;

        if ($free === 0 && $held > 0) {
            return $result('كل ' . ($memberIds === null ? 'مستفيدي هذه العملية' : 'المحددين') . ' غيّرتهم عمليات أحدث: '
                . implode('، ', array_map(fn ($id) => "#{$id}", $holders)) . ' — لا أثر لها الآن عليهم؛ تراجع عن تلك أولاً إن أردت.', 0, $held, $holders);
        }
        if ($free === 0) {
            return $result($memberIds === null ? 'لا يوجد من يمكن إعادته في هذه العملية.' : 'المحددون أُعيدوا مسبقاً.');
        }

        return $result(null, $free, $held, $holders);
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
