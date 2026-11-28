<?php

namespace App\Models;

use App\Models\Association;
use App\Models\DeletedMember;
use App\Models\Donation;
use App\Models\MaritalStatus;
use App\Models\MemberImage;
use App\Models\MemberScore;
use App\Models\PaymentInfoAI;
use App\Models\VerificationStatus;
use App\Services\BulkRevertService;
use App\Support\RevertPlan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PendingChange extends Model
{
    protected $fillable = [
        'model_type', 'model_id', 'action', 'payload', 'original',
        'requested_by', 'status', 'reviewed_by', 'reviewed_at', 'reviewer_notes',
    ];

    protected $casts = [
        'payload'     => 'array',
        'original'    => 'array',
        'reviewed_at' => 'datetime',
    ];

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function memberSnapshots()
    {
        return $this->hasMany(PendingChangeMember::class);
    }

    /**
     * Create a bulk PendingChange and populate per-member snapshots.
     */
    public static function createWithSnapshots(array $data, array $memberIds): self
    {
        $change = self::create($data);
        $change->populateMemberSnapshots($memberIds);
        return $change;
    }

    public function populateMemberSnapshots(array $memberIds): void
    {
        if (empty($memberIds)) return;

        $action  = $this->action;
        $payload = $this->payload ?? [];

        // Fields needed from members table beyond the basics
        $selectFields = ['id', 'full_name', 'dossier_number', 'score', 'phone'];
        $withScores   = false;

        if ($action === 'bulk_update') {
            $changedFields = array_keys($payload['fields'] ?? []);
            $memberTableFields = array_intersect($changedFields, [
                'network', 'marital_status', 'current_address', 'region_id', 'sector_id',
                'housing_status_id', 'verification_status_id', 'estimated_amount',
                'payments_count', 'delegate', 'final_status_id', 'sham_cash_account',
            ]);
            $selectFields = array_unique(array_merge($selectFields, $memberTableFields));
            // «المبلغ النهائي» قبل الطلب = المبلغ المقدر + مبلغ آخر جولة
            if (in_array('final_amount', $changedFields, true)) {
                $selectFields[] = 'estimated_amount';
                $withLatestVisit = true;
            }
        } elseif (in_array($action, ['bulk_score_addition', 'bulk_score_deduction', 'bulk_score_equalize'])) {
            $withScores = true;
        }

        $query = Member::whereIn('id', $memberIds)->select(array_values(array_unique($selectFields)));
        if ($withScores) $query->with('scores');
        if ($withLatestVisit ?? false) $query->with('latestFieldVisit');

        $now  = now()->toDateTimeString();
        $rows = [];

        foreach ($query->cursor() as $member) {
            [$before, $after] = self::buildSnapshots($member, $action, $payload);
            $rows[] = [
                'pending_change_id' => $this->id,
                'member_id'         => $member->id,
                'full_name'         => $member->full_name,
                'dossier_number'    => $member->dossier_number,
                'before'            => json_encode($before),
                'after'             => json_encode($after),
                'created_at'        => $now,
                'updated_at'        => $now,
            ];

            if (count($rows) >= 300) {
                DB::table('pending_change_members')->insert($rows);
                $rows = [];
            }
        }

        if (!empty($rows)) {
            DB::table('pending_change_members')->insert($rows);
        }
    }

    private static function buildSnapshots(Member $member, string $action, array $payload): array
    {
        $scores = $member->relationLoaded('scores') ? $member->scores : null;

        $rawScore = $scores
            ? ((int)($scores->work_score ?? 0)
               + (int)($scores->housing_score ?? 0)
               + (int)($scores->dependents_score ?? 0) + (int)($scores->dependent_status_score ?? 0)
               + (int)($scores->illness_score ?? 0) + (int)($scores->special_cases_score ?? 0))
            : (int)($member->score ?? 0);

        switch ($action) {
            case 'bulk_delete':
                return [
                    ['score' => $member->score, 'phone' => $member->phone],
                    null,
                ];

            case 'bulk_update':
                $fields = $payload['fields'] ?? [];
                $before = [];
                foreach ($fields as $field => $newVal) {
                    $before[$field] = $member->{$field} ?? null;
                }
                return [$before, $fields];

            case 'bulk_score_addition':
                $addition  = (int)($payload['score_addition'] ?? 0);
                $deduction = (int)($scores?->score_deduction ?? 0);
                $newTotal  = max(0, $rawScore + $addition - $deduction);
                return [
                    ['score' => (int)$member->score, 'score_addition' => (int)($scores?->score_addition ?? 0)],
                    ['score' => $newTotal,            'score_addition' => $addition],
                ];

            case 'bulk_score_deduction':
                $deduction = (int)($payload['score_deduction'] ?? 0);
                $addition  = (int)($scores?->score_addition ?? 0);
                $newTotal  = max(0, $rawScore + $addition - $deduction);
                return [
                    ['score' => (int)$member->score, 'score_deduction' => (int)($scores?->score_deduction ?? 0)],
                    ['score' => $newTotal,            'score_deduction' => $deduction],
                ];

            case 'bulk_score_equalize':
                $target = (int)($payload['target_score'] ?? 0);
                return [
                    ['score' => (int)$member->score],
                    ['score' => $target],
                ];

            default:
                return [null, null];
        }
    }

    public function isPending(): bool  { return $this->status === 'pending'; }
    public function isApproved(): bool { return $this->status === 'approved'; }
    public function isRejected(): bool { return $this->status === 'rejected'; }

    /** Arabic action label */
    public function actionLabel(): string
    {
        return match($this->action) {
            'create'       => 'إضافة',
            'update'       => 'تعديل',
            'delete'       => 'حذف',
            'bulk_amount'           => 'تعديل جماعي للمبلغ',
            'bulk_fv_reduction'     => 'تخفيض جماعي للمبلغ',
            'bulk_fv_raise'         => 'رفع جماعي للمبلغ',
            'bulk_score_deduction'  => 'انقاص جماعي للنقاط',
            'bulk_score_addition'   => 'إضافة جماعية للنقاط',
            'bulk_score_equalize'   => 'تسوية جماعية للنقاط',
            'bulk_delete'           => 'حذف جماعي',
            'bulk_update'           => 'تعديل جماعي',
            default        => $this->action,
        };
    }

    /** Arabic model label */
    public function modelLabel(): string
    {
        return match($this->model_type) {
            'member'              => 'مستفيد',
            'donation'            => 'تبرع',
            'member_image'        => 'ملف / صورة',
            'marital_status'      => 'حالة اجتماعية',
            'association'         => 'جمعية',
            'verification_status' => 'حالة تحقق',
            'field_visit'         => 'جولة ميدانية',
            'region'              => 'منطقة',
            'note'                => 'ملاحظة',
            'note_attachment'     => 'مرفق ملاحظة',
            default               => $this->model_type,
        };
    }

    /** A short description for list views */
    public function summary(): string
    {
        if (in_array($this->action, ['bulk_amount', 'bulk_fv_reduction', 'bulk_fv_raise', 'bulk_score_deduction', 'bulk_score_addition', 'bulk_score_equalize'])) {
            return "{$this->actionLabel()}: " . ($this->payload['label'] ?? '');
        }

        if ($this->action === 'bulk_delete') {
            $count   = $this->payload['count'] ?? count($this->payload['member_ids'] ?? []);
            $preview = implode('، ', array_slice($this->payload['names_preview'] ?? [], 0, 3));
            $extra   = $count > 3 ? ' و' . ($count - 3) . ' آخرين' : '';
            return "حذف جماعي لـ {$count} مستفيد: {$preview}{$extra}";
        }

        if ($this->action === 'bulk_update') {
            $count   = $this->payload['count'] ?? count($this->payload['member_ids'] ?? []);
            $fields  = array_keys($this->payload['fields'] ?? []);
            $labels  = self::memberFieldLabels();
            $fNames  = implode('، ', array_map(fn($f) => $labels[$f] ?? $f, $fields));
            return "تعديل جماعي لـ {$count} مستفيد — الحقول: {$fNames}";
        }

        $name = match($this->model_type) {
            'member'              => $this->payload['full_name']   ?? $this->getAttribute('original')['full_name']   ?? "#{$this->model_id}",
            'donation'            => $this->payload['member_name'] ?? $this->getAttribute('original')['member_name'] ?? "#{$this->model_id}",
            'member_image'        => $this->payload['member_name'] ?? $this->getAttribute('original')['member_name'] ?? "#{$this->model_id}",
            'field_visit'         => $this->payload['member_name'] ?? $this->getAttribute('original')['member_name'] ?? "#{$this->model_id}",
            'note'                => $this->payload['member_name'] ?? $this->getAttribute('original')['member_name'] ?? $this->payload['title'] ?? $this->getAttribute('original')['title'] ?? "#{$this->model_id}",
            'note_attachment'     => $this->payload['note_label'] ?? "#{$this->model_id}",
            'marital_status',
            'association',
            'verification_status',
            'region'              => $this->payload['name'] ?? $this->getAttribute('original')['name'] ?? "#{$this->model_id}",
            default               => "#{$this->model_id}",
        };
        return "{$this->actionLabel()} {$this->modelLabel()}: {$name}";
    }

    /**
     * Apply the pending change to the database.
     * Only call this after confirming the user is an admin.
     */
    public function apply(): void
    {
        // كله أو لا شيء: فشل خطوة (مثل رقم إضبارة مكرر) لا يترك عضواً بلا نقاط أو طلباً نصف مطبّق
        DB::transaction(fn () => $this->applyChange());
    }

    private function applyChange(): void
    {
        // العمليات الجماعية تُسجَّل في «التراجع الجماعي» مثل عمليات المسؤول، فيمكن التراجع عنها لاحقاً
        if ($this->action === 'bulk_amount') {
            $this->applyBulk('bulk_update', fn () => $this->applyBulkAmount(), ['estimated_amount']);
        } elseif ($this->action === 'bulk_fv_reduction') {
            $this->applyBulk('bulk_fv_reduction', fn () => $this->applyBulkFvReduction());
        } elseif ($this->action === 'bulk_fv_raise') {
            $this->applyBulk('bulk_fv_raise', fn () => $this->applyBulkFvRaise());
        } elseif ($this->action === 'bulk_score_deduction') {
            $this->applyBulk('score_deduction', fn () => $this->applyBulkScoreDeduction());
        } elseif ($this->action === 'bulk_score_addition') {
            $this->applyBulk('score_addition', fn () => $this->applyBulkScoreAddition());
        } elseif ($this->action === 'bulk_score_equalize') {
            $this->applyBulk('score_equalize', fn () => $this->applyBulkScoreEqualize());
        } elseif ($this->action === 'bulk_delete') {
            $this->applyBulkDelete();
        } elseif ($this->action === 'bulk_update') {
            $this->applyBulk('bulk_update', fn () => $this->applyBulkUpdate(), \App\Services\BulkMemberUpdater::changedFields(array_keys($this->payload['fields'] ?? [])));
        } else {
            match($this->model_type) {
                'member'              => $this->applyMember(),
                'donation'            => $this->applyDonation(),
                'member_image'        => $this->applyMemberImage(),
                'marital_status'      => $this->applyMaritalStatus(),
                'association'         => $this->applyAssociation(),
                'verification_status' => $this->applyVerificationStatus(),
                'field_visit'         => $this->applyFieldVisit(),
                'region'              => $this->applyRegion(),
                'note'                => $this->applyNote(),
                'note_attachment'     => $this->applyNoteAttachment(),
                default               => throw new \RuntimeException("Unknown model type: {$this->model_type}"),
            };
        }

        $this->update([
            'status'      => 'approved',
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ]);
    }

    private function applyBulk(string $operation, callable $apply, array $fields = []): void
    {
        $ids = $this->payload['member_ids'] ?? [];
        if (empty($ids)) {
            return;
        }

        $what = $this->action === 'bulk_update'
            ? 'تعديل جماعي على ' . count($ids) . ' مستفيد: ' . BulkRevertService::describe($this->payload['fields'] ?? [])
            : $this->summary();
        $values  = $this->action === 'bulk_update' ? ($this->payload['fields'] ?? []) : [];
        $session = BulkRevertService::run($ids, $operation, "{$what} (طلب #{$this->id})", $apply, $fields, $values);
        $this->payload = ($this->payload ?? []) + ['bulk_revert_session_id' => $session->id];
    }

    private function applyBulkDelete(): void
    {
        $ids = $this->payload['member_ids'] ?? [];
        if (empty($ids)) return;

        Member::whereIn('id', $ids)->get()->each(function (Member $member) {
            DeletedMember::archive($member, Auth::id());
            $member->delete();
        });
    }

    private function applyBulkUpdate(): void
    {
        $ids    = $this->payload['member_ids'] ?? [];
        $fields = $this->payload['fields']     ?? [];
        if (empty($ids) || empty($fields)) return;

        \App\Services\BulkMemberUpdater::apply($ids, $fields);
    }

    private function applyBulkAmount(): void
    {
        $p         = $this->payload ?? [];
        $operation = $p['operation'];
        $amount    = (float) $p['amount'];
        $ids       = $p['member_ids'] ?? [];
        $field = 'estimated_amount';

        if (empty($ids)) {
            return;
        }

        $query = Member::whereIn('id', $ids);

        switch ($operation) {
            case 'add':
                $query->update([$field => \Illuminate\Support\Facades\DB::raw('COALESCE(' . $field . ', 0) + ' . $amount)]);
                break;
            case 'subtract':
                $query->update([$field => \Illuminate\Support\Facades\DB::raw('GREATEST(COALESCE(' . $field . ', 0) - ' . $amount . ', 0)')]);
                break;
            default: // set
                $query->update([$field => $amount]);
        }
    }

    private function applyBulkFvReduction(): void
    {
        $p          = $this->payload ?? [];
        $percentage = (float) ($p['percentage'] ?? 0);
        $reason     = $p['reason'] ?? null;
        $ids        = $p['member_ids'] ?? [];

        if (empty($ids) || $percentage <= 0) return;

        foreach ($ids as $memberId) {
            $member = Member::with('scores')->find($memberId);
            if (!$member || !$member->estimated_amount) continue;

            $currentAmount  = (float) $member->estimated_amount;
            $reduction      = (int) floor($currentAmount * $percentage / 100);
            $pointsDeducted = (int) floor($reduction / 500);

            if ($pointsDeducted <= 0) continue;

            $scores = $member->scores ?? new MemberScore(['member_id' => $memberId]);

            $rawScore = ($scores->work_score            ?? 0)
                      + ($scores->housing_score          ?? 0)
                      + ($scores->dependents_score       ?? 0)
                      + ($scores->dependent_status_score ?? 0)
                      + ($scores->illness_score          ?? 0)
                      + ($scores->special_cases_score    ?? 0);

            $addition     = (int)($scores->score_addition  ?? 0);
            $newDeduction = (int)($scores->score_deduction ?? 0) + $pointsDeducted;
            $totalScore   = max(0, $rawScore + $addition - $newDeduction);
            $newAmount    = $totalScore * 500;

            $scores->fill([
                'member_id'              => $memberId,
                'score_deduction'        => $newDeduction,
                'score_deduction_reason' => $reason ?? 'تخفيض الجولة الميدانية',
                'total_score'            => $totalScore,
            ])->save();

            DB::table('members')->where('id', $memberId)->update([
                'score'            => $totalScore,
                'estimated_amount' => $newAmount,
            ]);
        }
    }

    private function applyBulkFvRaise(): void
    {
        $p          = $this->payload ?? [];
        $percentage = (float) ($p['percentage'] ?? 0);
        $reason     = $p['reason'] ?? null;
        $ids        = $p['member_ids'] ?? [];

        if (empty($ids) || $percentage <= 0) return;

        foreach ($ids as $memberId) {
            $member = Member::with('scores')->find($memberId);
            if (!$member || !$member->estimated_amount) continue;

            $currentAmount = (float) $member->estimated_amount;
            $raise         = (int) floor($currentAmount * $percentage / 100);
            $pointsAdded   = (int) floor($raise / 500);

            if ($pointsAdded <= 0) continue;

            $scores = $member->scores ?? new MemberScore(['member_id' => $memberId]);

            $rawScore = ($scores->work_score            ?? 0)
                      + ($scores->housing_score          ?? 0)
                      + ($scores->dependents_score       ?? 0)
                      + ($scores->dependent_status_score ?? 0)
                      + ($scores->illness_score          ?? 0)
                      + ($scores->special_cases_score    ?? 0);

            $deduction   = (int)($scores->score_deduction ?? 0);
            $newAddition = (int)($scores->score_addition  ?? 0) + $pointsAdded;
            $totalScore  = max(0, $rawScore + $newAddition - $deduction);
            $newAmount   = $totalScore * 500;

            $scores->fill([
                'member_id'             => $memberId,
                'score_addition'        => $newAddition,
                'score_addition_reason' => $reason ?? 'رفع الجولة الميدانية',
                'total_score'           => $totalScore,
            ])->save();

            DB::table('members')->where('id', $memberId)->update([
                'score'            => $totalScore,
                'estimated_amount' => $newAmount,
            ]);
        }
    }

    private function applyBulkScoreDeduction(): void
    {
        $p         = $this->payload ?? [];
        $deduction = (int) ($p['score_deduction'] ?? 0);
        $reason    = $p['score_deduction_reason'] ?? null;
        $ids       = $p['member_ids'] ?? [];

        if (empty($ids)) return;

        foreach ($ids as $memberId) {
            $member = Member::find($memberId);
            if (!$member) continue;

            $scores = $member->scores ?? new MemberScore(['member_id' => $memberId]);

            $rawScore = ($scores->work_score            ?? 0)
                      + ($scores->housing_score          ?? 0)
                      + ($scores->dependents_score       ?? 0)
                      + ($scores->dependent_status_score ?? 0)
                      + ($scores->illness_score          ?? 0)
                      + ($scores->special_cases_score    ?? 0);

            $addition   = (int)($scores->score_addition ?? 0);
            $totalScore = max(0, $rawScore + $addition - $deduction);

            $scores->fill([
                'member_id'              => $memberId,
                'score_deduction'        => $deduction,
                'score_deduction_reason' => $reason,
                'total_score'            => $totalScore,
            ])->save();

            $member->update([
                'score'            => $totalScore,
                'estimated_amount' => $totalScore * 500,
            ]);
        }
    }

    private function applyBulkScoreAddition(): void
    {
        $p        = $this->payload ?? [];
        $addition = (int) ($p['score_addition'] ?? 0);
        $reason   = $p['score_addition_reason'] ?? null;
        $ids      = $p['member_ids'] ?? [];

        if (empty($ids)) return;

        foreach ($ids as $memberId) {
            $member = Member::find($memberId);
            if (!$member) continue;

            $scores = $member->scores ?? new MemberScore(['member_id' => $memberId]);

            $rawScore = ($scores->work_score            ?? 0)
                      + ($scores->housing_score          ?? 0)
                      + ($scores->dependents_score       ?? 0)
                      + ($scores->dependent_status_score ?? 0)
                      + ($scores->illness_score          ?? 0)
                      + ($scores->special_cases_score    ?? 0);

            $deduction  = (int)($scores->score_deduction ?? 0);
            $totalScore = max(0, $rawScore + $addition - $deduction);

            $scores->fill([
                'member_id'             => $memberId,
                'score_addition'        => $addition,
                'score_addition_reason' => $reason,
                'total_score'           => $totalScore,
            ])->save();

            $member->update([
                'score'            => $totalScore,
                'estimated_amount' => $totalScore * 500,
            ]);
        }
    }

    private function applyBulkScoreEqualize(): void
    {
        $p      = $this->payload ?? [];
        $target = (int) ($p['target_score'] ?? 0);
        $reason = $p['reason'] ?? null;
        $ids    = $p['member_ids'] ?? [];

        if (empty($ids)) return;

        foreach ($ids as $memberId) {
            $member = Member::find($memberId);
            if (!$member) continue;

            $scores = $member->scores ?? new MemberScore(['member_id' => $memberId]);

            $rawScore = ($scores->work_score            ?? 0)
                      + ($scores->housing_score          ?? 0)
                      + ($scores->dependents_score       ?? 0)
                      + ($scores->dependent_status_score ?? 0)
                      + ($scores->illness_score          ?? 0)
                      + ($scores->special_cases_score    ?? 0);

            $clamped = max(0, $target);
            if ($clamped >= $rawScore) {
                $addition  = $clamped - $rawScore;
                $deduction = 0;
            } else {
                $addition  = 0;
                $deduction = $rawScore - $clamped;
            }

            $scores->fill([
                'member_id'              => $memberId,
                'score_addition'         => $addition,
                'score_addition_reason'  => $addition > 0 ? $reason : null,
                'score_deduction'        => $deduction,
                'score_deduction_reason' => $deduction > 0 ? $reason : null,
                'total_score'            => $clamped,
            ])->save();

            $member->update([
                'score'            => $clamped,
                'estimated_amount' => $clamped * 500,
            ]);
        }
    }

    /**
     * Reverse a previously-applied change (called from revoke).
     * Best-effort: bulk and delete-type actions may not be fully reversible.
     */
    private const BULK_ACTIONS = ['bulk_amount', 'bulk_fv_reduction', 'bulk_fv_raise', 'bulk_score_deduction', 'bulk_score_addition', 'bulk_score_equalize', 'bulk_delete', 'bulk_update'];

    /** هل تُرجع «إعادة الرفض» بيانات هذا الطلب؟ (وإلا يتغيّر وضعه فقط) */
    public function canUndo(): bool
    {
        if (in_array($this->action, self::BULK_ACTIONS, true)) {
            // الطلبات الجماعية: فقط ما وُوفق عليه بعد حفظ قيمه السابقة في «التراجع الجماعي»
            return $this->action !== 'bulk_delete' && isset($this->payload['bulk_revert_session_id']);
        }
        if ($this->action === 'delete') {
            return $this->model_type === 'field_visit';
        }

        return in_array($this->model_type, ['field_visit', 'member', 'donation', 'member_image', 'note', 'note_attachment'], true);
    }

    /**
     * التراجع عن طلب وافق عليه المسؤول («إعادة رفض»): يُعاد فقط ما غيّره الطلب، وفقط ما بقي كما تركه —
     * لا يمحو تعديلاً حدث بعد الموافقة.
     *
     * @return string|null ملاحظة عمّا بقي دون إعادة لأنه تغيّر بعد الموافقة
     * @throws \DomainException إن لم يبقَ شيء يمكن إعادته
     */
    public function undo(): ?string
    {
        if (in_array($this->action, self::BULK_ACTIONS, true)) {
            return $this->undoBulk();
        }

        return match($this->model_type) {
            'field_visit'         => $this->undoFieldVisit(),
            'member'              => $this->undoMember(),
            'donation'            => $this->undoDonation(),
            'member_image'        => $this->undoMemberImage(),
            'note'                => $this->undoNote(),
            'note_attachment'     => $this->undoNoteAttachment(),
            default               => null,
        };
    }

    private function undoBulk(): ?string
    {
        $session = BulkRevertSession::find($this->payload['bulk_revert_session_id'] ?? 0);
        if (! $session || $this->action === 'bulk_delete') {
            throw new \DomainException('لا يمكن إرجاع بيانات هذا الطلب الجماعي تلقائياً.');
        }
        if ($session->isReverted()) {
            return null; // تُرُوجع عنه من صفحة «التراجع الجماعي»
        }

        ['skipped' => $skipped] = BulkRevertService::revert($session);

        return $skipped ? "بقي {$skipped} مستفيد كما هم لأن بياناتهم تغيّرت بعد الموافقة." : null;
    }

    /**
     * @param array<string, array{restore: array, kept: string[]}> $plans خطة كل جزء (member، scores، payment…)
     * @throws \DomainException إن لم يبقَ ما يُعاد
     */
    private static function revertNote(array $plans, array $labels): ?string
    {
        $restored = $kept = [];
        foreach ($plans as $part => $plan) {
            $name = fn ($key) => $labels[$part === 'member' ? $key : "{$part}.{$key}"] ?? $labels[$key] ?? $key;
            $restored = array_merge($restored, array_map($name, array_keys($plan['restore'])));
            $kept     = array_merge($kept, array_map($name, $plan['kept']));
        }
        $kept = implode('، ', array_unique($kept));

        if (! $restored && $kept !== '') {
            throw new \DomainException("لا شيء لإعادته: كل ما غيّره الطلب تغيّر بعد الموافقة ({$kept}).");
        }

        return $kept !== '' ? "بقي كما هو ما تغيّر بعد الموافقة: {$kept}." : null;
    }

    private function undoFieldVisit(): ?string
    {
        $p      = $this->payload  ?? [];
        $o      = $this->getAttribute('original') ?? [];
        $member = \App\Models\Member::find($p['member_id'] ?? $o['member_id'] ?? null);

        if ($this->action === 'create') {
            \App\Models\FieldVisit::find($this->model_id)?->delete();
        } elseif ($this->action === 'update') {
            $visit = \App\Models\FieldVisit::find($this->model_id);
            if ($visit && !empty($o)) {
                $requested = $this->fieldVisitData();
                $plan = RevertPlan::make($o, $requested, $visit->only(array_keys($requested)));
                $note = self::revertNote(['member' => $plan], self::fieldVisitFieldLabels());
                if ($plan['restore']) {
                    $visit->update($plan['restore']);
                }

                return $note;
            }
        } elseif ($this->action === 'delete') {
            // Re-create the deleted field visit from its payload
            if ($member) {
                $member->fieldVisits()->create([
                    'field_visit_status_id' => $p['field_visit_status_id'] ?? null,
                    'house_type_id'         => $p['house_type_id']         ?? null,
                    'house_condition_id'    => $p['house_condition_id']    ?? null,
                    'visit_date'            => $p['visit_date']            ?? null,
                    'visitor'               => $p['visitor']               ?? null,
                    'estimated_amount'      => $p['estimated_amount']      ?? null,
                    'amount_reason'         => $p['amount_reason']         ?? null,
                    'notes'                 => $p['notes']                 ?? null,
                    'has_video'             => (bool) ($p['has_video']          ?? false),
                    'has_special_case'      => (bool) ($p['has_special_case']   ?? false),
                ]);
            }
        }

        return null;
    }

    private function undoMember(): ?string
    {
        $o = $this->getAttribute('original') ?? [];

        if ($this->action === 'create') {
            if ($member = Member::find($this->model_id)) {
                DeletedMember::archive($member, Auth::id()); // مثل أي حذف: تبقى نسخة في الأرشيف
                $member->delete();
            }
            return null;
        }

        if ($this->action !== 'update' || empty($o)) {
            return null; // delete action: cannot restore (record is gone from DB)
        }

        $member = Member::find($this->model_id);
        if (!$member) return null;

        $requested = $this->memberRequestData();
        $before    = $this->memberOriginalParts();
        $current   = [
            'member'     => $member->only(array_keys($requested['member'])),
            'scores'     => $member->scores?->only(array_keys($requested['scores'])) ?? [],
            'payment'    => $member->paymentInfo?->only(array_keys($requested['payment'])) ?? [],
            'payment_ai' => $member->paymentInfoAI?->only(array_keys($requested['payment_ai'])) ?? [],
        ];
        $plans = [];
        foreach ($requested as $part => $values) {
            $plans[$part] = RevertPlan::make($before[$part], $values, $current[$part]);
        }
        $note = self::revertNote($plans, self::memberFieldLabels());

        $memberRestore = $plans['member']['restore'];
        if ($restore = $plans['scores']['restore']) {
            $scores = $member->scores ?? new MemberScore(['member_id' => $member->id]);
            $scores->fill($restore);
            $scores->total_score = self::totalScore($scores);
            $scores->save();
            $memberRestore += ['score' => $scores->total_score, 'estimated_amount' => $scores->total_score * 500];
        }
        if ($memberRestore) {
            $member->update($memberRestore);
        }
        if ($restore = $plans['payment']['restore']) {
            ($member->paymentInfo ?? new PaymentInfo(['member_id' => $member->id]))->fill($restore)->save();
        }
        if ($restore = $plans['payment_ai']['restore']) {
            ($member->paymentInfoAI ?? new PaymentInfoAI(['member_id' => $member->id]))->fill($restore)->save();
        }

        return $note;
    }

    private function undoDonation(): ?string
    {
        $o = $this->getAttribute('original') ?? [];

        if ($this->action === 'create') {
            Donation::find($this->model_id)?->delete();
        } elseif ($this->action === 'update' && !empty($o)) {
            $donation = Donation::find($this->model_id);
            if ($donation) {
                $keys = ['member_id', 'amount', 'donation_month', 'type', 'status', 'reference_number', 'notes'];
                $plan = RevertPlan::make(Arr::only($o, $keys), Arr::only($this->payload ?? [], $keys), $donation->only($keys));
                $note = self::revertNote(['member' => $plan], self::donationFieldLabels());
                if ($plan['restore']) {
                    $donation->update($plan['restore']);
                }

                return $note;
            }
        }

        return null;
    }

    /** ما يطلبه طلب تعديل المستفيد، بأجزائه — فقط ما في الطلب (طلب قديم بلا نقاط لا يصفّر النقاط) */
    private function memberRequestData(): array
    {
        $p = $this->payload ?? [];
        [$memberData, $scoresData] = $this->memberData();

        return [
            // عدد الدفعات يُدار من صفحة الدفعات: طلبات التعديل القديمة أرسلته فارغاً لأن النموذج يعرضه للقراءة فقط
            'member'     => array_intersect_key(Arr::except($memberData, ['score', 'estimated_amount', 'payments_count']), $p),
            'scores'     => isset($p['scores']) ? array_intersect_key(Arr::except($scoresData, ['total_score']), $p['scores']) : [],
            'payment'    => array_filter($p['payment'] ?? [], fn ($value) => $value !== null),
            'payment_ai' => array_filter($p['payment_ai'] ?? [], fn ($value) => $value !== null),
        ];
    }

    /** بيانات المستفيد وقت إرسال الطلب، بالأجزاء نفسها */
    private function memberOriginalParts(): array
    {
        $o = $this->getAttribute('original') ?? [];

        return [
            'member'     => Arr::except($o, ['scores', 'payment', 'payment_ai']),
            'scores'     => $o['scores'] ?? [],
            'payment'    => $o['payment'] ?? [],
            'payment_ai' => $o['payment_ai'] ?? [],
        ];
    }

    private static function totalScore(MemberScore $scores): int
    {
        return max(0, (int) $scores->work_score + (int) $scores->housing_score + (int) $scores->dependents_score
            + (int) $scores->dependent_status_score + (int) $scores->illness_score + (int) $scores->special_cases_score
            + (int) $scores->score_addition - (int) $scores->score_deduction);
    }

    /** حقول الجولة التي في الطلب — طلب «تعديل المبلغ» فيه المبلغ والسبب فقط، فلا يمسّ باقي الجولة */
    private function fieldVisitData(): array
    {
        $data = Arr::only($this->payload ?? [], [
            'field_visit_status_id', 'house_type_id', 'house_condition_id', 'visit_date', 'visitor',
            'estimated_amount', 'amount_reason', 'notes', 'has_video', 'has_special_case',
        ]);
        foreach (['has_video', 'has_special_case'] as $flag) {
            if (array_key_exists($flag, $data)) {
                $data[$flag] = (bool) $data[$flag];
            }
        }

        return $data;
    }

    private function undoMemberImage(): void
    {
        $o = $this->getAttribute('original') ?? [];

        if ($this->action === 'create') {
            $img = MemberImage::find($this->model_id);
            if ($img) {
                Storage::disk('public')->delete($img->file_path);
                $img->delete();
            }
        } elseif ($this->action === 'update') {
            MemberImage::find($this->model_id)?->update(['title' => $o['title'] ?? null]);
        }
    }

    /** Delete uploaded file(s) when a pending upload request is rejected */
    public function cleanup(): void
    {
        if ($this->model_type === 'member_image' && $this->action === 'create') {
            $path = $this->payload['file_path'] ?? null;
            if ($path) {
                Storage::disk('public')->delete($path);
            }
        }

        if (in_array($this->model_type, ['note', 'note_attachment'], true) && $this->action === 'create') {
            foreach ($this->payload['attachments'] ?? [] as $att) {
                if (! empty($att['file_path'])) {
                    Storage::disk('public')->delete($att['file_path']);
                }
            }
        }
    }

    private function applyMember(): void
    {
        $p = $this->payload ?? [];

        if ($this->action === 'delete') {
            $member = Member::find($this->model_id);
            if ($member) {
                DeletedMember::archive($member, Auth::id());
                $member->delete();
            }
            return;
        }

        [$memberData, $scoresData] = $this->memberData();
        $payment   = $p['payment']    ?? [];
        $paymentAI = $p['payment_ai'] ?? [];

        $this->ensureUniqueMemberFields($memberData);

        if ($this->action === 'create') {
            $member = Member::create($memberData);
            $this->updateQuietly(['model_id' => $member->id]);
            MemberScore::create(array_merge($scoresData, ['member_id' => $member->id]));
            PaymentInfo::create(array_merge([
                'member_id'       => $member->id,
                'iban'            => $payment['iban']            ?? null,
                'barcode'         => $payment['barcode']         ?? null,
                'iban_image'      => $payment['iban_image']      ?? null,
                'barcode_image'   => $payment['barcode_image']   ?? null,
                'recipient_name'  => $payment['recipient_name']  ?? null,
                'data_entry_name' => $payment['data_entry_name'] ?? null,
            ]));
            PaymentInfoAI::create([
                'member_id'      => $member->id,
                'iban'           => $paymentAI['iban']           ?? null,
                'barcode'        => $paymentAI['barcode']        ?? null,
                'recipient_name' => $paymentAI['recipient_name'] ?? null,
            ]);
            if (!empty($p['association_ids'])) {
                $member->associations()->sync($p['association_ids']);
            }
        } elseif ($this->action === 'update') {
            $member = Member::findOrFail($this->model_id);

            // يُطبَّق ما غيّره الطلب فقط: حقل لم يمسّه صاحب الطلب لا تعود قيمته القديمة (وقت إرسال الطلب)
            // فوق تعديل حدث بعدها — مثل عملية جماعية أو تعديل المسؤول بين الطلب والموافقة
            $requested = $this->memberRequestData();
            $before    = $this->memberOriginalParts();
            $changes   = array_map(fn ($part) => RevertPlan::changed($requested[$part], $before[$part]), array_combine(array_keys($requested), array_keys($requested)));

            $memberChanges = $changes['member'];
            if ($changes['scores']) {
                $scores = $member->scores ?? new MemberScore(['member_id' => $member->id]);
                $scores->fill($changes['scores']);
                $scores->total_score = self::totalScore($scores);
                $scores->save();
                $memberChanges += ['score' => $scores->total_score, 'estimated_amount' => $scores->total_score * 500];
            }
            if ($memberChanges) {
                $member->update($memberChanges);
            }
            if ($changes['payment']) {
                ($member->paymentInfo ?? new PaymentInfo(['member_id' => $member->id]))->fill($changes['payment'])->save();
            }
            if ($changes['payment_ai']) {
                ($member->paymentInfoAI ?? new PaymentInfoAI(['member_id' => $member->id]))->fill($changes['payment_ai'])->save();
            }

            if (isset($p['association_ids'])) {
                $member->associations()->sync($p['association_ids']);
            }
        }
    }

    /** بيانات المستفيد ونقاطه كما في الطلب @return array{0: array, 1: array} */
    private function memberData(): array
    {
        $p = $this->payload ?? [];

        // Scores
        $scores = $p['scores'] ?? [];
        $workScore            = (int)($scores['work_score']             ?? 0);
        $housingScore         = (int)($scores['housing_score']          ?? 0);
        $dependentsScore      = (int)($scores['dependents_score']       ?? 0);
        $dependentStatusScore = (int)($scores['dependent_status_score'] ?? 0);
        $illnessScore         = (int)($scores['illness_score']          ?? 0);
        $specialScore         = (int)($scores['special_cases_score']    ?? 0);
        $scoreDeduction       = max(0, (int)($scores['score_deduction'] ?? 0));
        $scoreDeductionReason = $scores['score_deduction_reason']       ?? null;
        $scoreAddition        = max(0, (int)($scores['score_addition']  ?? 0));
        $scoreAdditionReason  = $scores['score_addition_reason']        ?? null;
        $rawScore             = $workScore + $housingScore + $dependentsScore + $dependentStatusScore + $illnessScore + $specialScore;
        $totalScore           = max(0, $rawScore + $scoreAddition - $scoreDeduction);

        $memberData = [
            'full_name'                 => $p['full_name']                 ?? null,
            'age'                       => $p['age']                       ?? null,
            'gender'                    => $p['gender']                    ?? null,
            'mother_name'               => $p['mother_name']               ?? null,
            'national_id'               => $p['national_id']               ?? null,
            'verification_status_id'    => $p['verification_status_id']    ?? null,
            'final_status_id'           => $p['final_status_id']           ?? null,
            'dossier_number'            => $p['dossier_number']            ?? null,
            'current_address'           => $p['current_address']           ?? null,
            'region_id'                 => $p['region_id']                 ?? null,
            'sector_id'                 => $p['sector_id']                 ?? null,
            'marital_status'            => $p['marital_status']            ?? null,
            'disease_type'              => $p['disease_type']              ?? null,
            'other_association'         => $p['other_association']         ?? false,
            'phone'                     => $p['phone']                     ?? null,
            'phone2'                    => $p['phone2']                    ?? null,
            'representative_id'         => $p['representative_id']         ?? null,
            'data_entry_name'           => $p['data_entry_name']           ?? null,
            'delegate'                  => $p['delegate']                  ?? null,
            'second_person'             => $p['second_person']             ?? null,
            'association_id'            => $p['association_id']            ?? null,
            'network'                   => $p['network']                   ?? null,
            'provider_status'           => $p['provider_status']           ?? null,
            'job'                       => $p['job']                       ?? null,
            'housing_status_id'         => $p['housing_status_id']         ?? null,
            'dependents_count'          => $p['dependents_count']          ?? null,
            'payments_count'            => $p['payments_count']            ?? null,
            'notes'                     => $p['notes']                     ?? null,
            'illness_details'           => $p['illness_details']           ?? null,
            'special_cases'             => $p['special_cases']             ?? false,
            'special_cases_description' => $p['special_cases_description'] ?? null,
            'sham_cash_account'         => in_array($p['sham_cash_account'] ?? '', ['done','manual']) ? $p['sham_cash_account'] : null,
            'score'                     => $totalScore,
            'estimated_amount'          => $totalScore * 500,
            'latitude'                  => $p['latitude']  ?? null,
            'longitude'                 => $p['longitude'] ?? null,
        ];

        $scoresData = [
            'work_score'             => $workScore,
            'housing_score'          => $housingScore,
            'dependents_score'       => $dependentsScore,
            'dependent_status_score' => $dependentStatusScore,
            'illness_score'          => $illnessScore,
            'special_cases_score'    => $specialScore,
            'total_score'            => $totalScore,
            'score_deduction'        => $scoreDeduction,
            'score_deduction_reason' => $scoreDeductionReason,
            'score_addition'         => $scoreAddition,
            'score_addition_reason'  => $scoreAdditionReason,
        ];

        return [$memberData, $scoresData];
    }

    /**
     * رقم الإضبارة ورقم الهوية فريدان، وقد يأخذهما عضو آخر بين إرسال الطلب والموافقة عليه:
     * رسالة واضحة للمسؤول بدل خطأ قاعدة البيانات، فيعدّل الرقم في الطلب ثم يوافق.
     */
    private function ensureUniqueMemberFields(array $memberData): void
    {
        $current = $this->action === 'update' ? Member::find($this->model_id) : null;

        foreach (['dossier_number' => 'رقم الإضبارة', 'national_id' => 'رقم الهوية'] as $field => $label) {
            $value = trim((string) ($memberData[$field] ?? ''));
            // تعديل لا يغيّر الرقم لا يُرفض بسبب تكرار قديم موجود أصلاً
            if ($value === '' || ($current && (string) $current->{$field} === $value)) {
                continue;
            }
            $taken = Member::where($field, $value)
                ->when($current, fn ($q) => $q->whereKeyNot($current->id))
                ->first(['full_name', 'dossier_number']);
            if ($taken) {
                throw new \RuntimeException("{$label} {$value} مستخدم مسبقاً للعضو «{$taken->full_name}» (ملف {$taken->dossier_number}) — عدّل {$label} في الطلب ثم وافق عليه.");
            }
        }
    }

    private function applyDonation(): void
    {
        $p = $this->payload ?? [];

        if ($this->action === 'delete') {
            Donation::find($this->model_id)?->delete();
            return;
        }

        $data = [
            'member_id'        => $p['member_id'],
            'amount'           => $p['amount'],
            'donation_month'   => $p['donation_month'],
            'type'             => $p['type'],
            'status'           => $p['status'],
            'reference_number' => $p['reference_number'] ?? null,
            'notes'            => $p['notes']            ?? null,
            'user_id'          => $p['user_id']          ?? Auth::id(),
        ];

        if ($this->action === 'create') {
            $donation = Donation::create($data);
            $this->updateQuietly(['model_id' => $donation->id]);
        } elseif ($this->action === 'update') {
            Donation::findOrFail($this->model_id)->update($data);
        }
    }

    private function applyMemberImage(): void
    {
        $p = $this->payload ?? [];

        if ($this->action === 'delete') {
            $img = MemberImage::find($this->model_id);
            if ($img) {
                Storage::disk('public')->delete($img->file_path);
                $img->delete();
            }
            return;
        }

        if ($this->action === 'create') {
            $img = MemberImage::create([
                'member_id'   => $p['member_id'],
                'title'       => $p['title']       ?? null,
                'file_path'   => $p['file_path'],
                'file_name'   => $p['file_name'],
                'file_size'   => $p['file_size']   ?? null,
                'mime_type'   => $p['mime_type']   ?? null,
                'uploaded_by' => $p['uploaded_by'] ?? Auth::id(),
            ]);
            $this->updateQuietly(['model_id' => $img->id]);
        } elseif ($this->action === 'update') {
            MemberImage::findOrFail($this->model_id)->update(['title' => $p['title'] ?? null]);
        }
    }

    /** Arabic labels for diff display */
    public static function memberFieldLabels(): array
    {
        return [
            'full_name'                 => 'الاسم الكامل',
            'age'                       => 'العمر',
            'gender'                    => 'الجنس',
            'mother_name'               => 'اسم الأم',
            'national_id'               => 'رقم الهوية',
            'verification_status_id'    => 'حالة التحقق',
            'dossier_number'            => 'رقم الاضبارة',
            'current_address'           => 'العنوان التفصيلي',
            'marital_status'            => 'الحالة الاجتماعية',
            'disease_type'              => 'نوع المرض',
            'phone'                     => 'الهاتف',
            'phone2'                    => 'الهاتف الثاني',
            'network'                   => 'نوع الشبكة',
            'provider_status'           => 'حالة المعيل',
            'job'                       => 'العمل',
            'housing_status_id'         => 'وضع السكن',
            'region_id'                 => 'المنطقة',
            'sector_id'                 => 'القطاع',
            'final_status_id'           => 'الحالة النهائية',
            'dependents_count'          => 'عدد المعالين',
            'payments_count'            => 'عدد الدفعات',
            'notes'                     => 'ملاحظة',
            'illness_details'           => 'تفاصيل المرض',
            'special_cases'             => 'حالة خاصة',
            'special_cases_description' => 'وصف الحالة الخاصة',
            'sham_cash_account'         => 'حساب شام كاش',
            'other_association'         => 'جمعية أخرى',
            'representative_id'         => 'الممثل المسؤول',
            'data_entry_name'           => 'اسم المدخل (يدوي)',
            'delegate'                  => 'المندوب الخارجي',
            'second_person'             => 'الشخص الثاني',
            'association_id'            => 'الجمعية',
            'score'                     => 'مجموع النقاط',
            'estimated_amount'          => 'المبلغ المقدر',
            'scores.work_score'             => 'نقاط العمل',
            'scores.housing_score'          => 'نقاط السكن',
            'scores.dependents_score'       => 'نقاط عدد الأفراد',
            'scores.dependent_status_score' => 'نقاط حالة المعيل',
            'scores.illness_score'          => 'نقاط المرض',
            'scores.special_cases_score'    => 'نقاط الحالات الخاصة',
            'payment.iban'                  => 'رقم الآيبان',
            'payment.barcode'               => 'الباركود',
            'payment.recipient_name'        => 'اسم المستلم',
            'payment.data_entry_name'       => 'اسم مدخل بيانات الدفع',
            'estimated_amount'              => 'المبلغ المقدر',
            'final_amount'                  => 'المبلغ النهائي',
            'field_visit_status_id'         => 'حالة الجولة الميدانية',
            'fv_visitor'                    => 'زائر الجولة',
            'payment_data_entry_name'       => 'اسم مدخل الدفع',
            'payment_ai.iban'               => 'رقم الآيبان AI',
            'payment_ai.barcode'            => 'الباركود AI',
            'payment_ai.recipient_name'     => 'اسم المستلم AI',
        ];
    }

    public static function donationFieldLabels(): array
    {
        return [
            'member_name'      => 'العضو',
            'amount'           => 'المبلغ (ل.س)',
            'donation_month'   => 'شهر التبرع',
            'type'             => 'النوع',
            'status'           => 'الحالة',
            'reference_number' => 'رقم المرجع',
            'notes'            => 'ملاحظات',
        ];
    }

    public static function memberImageFieldLabels(): array
    {
        return [
            'member_name' => 'العضو',
            'title'       => 'العنوان / الوصف',
            'file_name'   => 'اسم الملف',
            'mime_type'   => 'نوع الملف',
            'file_size'   => 'الحجم',
        ];
    }

    private function applyMaritalStatus(): void
    {
        $p = $this->payload ?? [];

        if ($this->action === 'delete') {
            MaritalStatus::find($this->model_id)?->delete();
            return;
        }

        $data = ['name' => $p['name'], 'is_active' => $p['is_active'] ?? 1];

        if ($this->action === 'create') {
            MaritalStatus::create($data);
        } elseif ($this->action === 'update') {
            MaritalStatus::findOrFail($this->model_id)->update($data);
        }
    }

    private function applyAssociation(): void
    {
        $p = $this->payload ?? [];

        if ($this->action === 'delete') {
            Association::find($this->model_id)?->delete();
            return;
        }

        $data = ['name' => $p['name'], 'is_active' => $p['is_active'] ?? true];

        if ($this->action === 'create') {
            Association::create($data);
        } elseif ($this->action === 'update') {
            Association::findOrFail($this->model_id)->update($data);
        }
    }

    private function applyVerificationStatus(): void
    {
        $p = $this->payload ?? [];

        if ($this->action === 'delete') {
            VerificationStatus::find($this->model_id)?->delete();
            return;
        }

        $data = ['name' => $p['name'], 'color' => $p['color'] ?? 'gray', 'is_active' => $p['is_active'] ?? true];

        if ($this->action === 'create') {
            VerificationStatus::create($data);
        } elseif ($this->action === 'update') {
            VerificationStatus::findOrFail($this->model_id)->update($data);
        }
    }

    public static function maritalStatusFieldLabels(): array
    {
        return [
            'name'      => 'الاسم',
            'is_active' => 'نشط',
        ];
    }

    public static function associationFieldLabels(): array
    {
        return [
            'name'      => 'الاسم',
            'is_active' => 'نشط',
        ];
    }

    public static function verificationStatusFieldLabels(): array
    {
        return [
            'name'      => 'الاسم',
            'color'     => 'اللون',
            'is_active' => 'نشط',
        ];
    }

    public static function fieldVisitFieldLabels(): array
    {
        return [
            'member_name'           => 'المستفيد',
            'field_visit_status_id' => 'حالة الجولة',
            'house_type_id'         => 'نوع البيت',
            'house_condition_id'    => 'حالة البيت',
            'visit_date'            => 'تاريخ الزيارة',
            'visitor'               => 'اسم الزائر',
            'estimated_amount'      => 'المبلغ المقدر (ل.س)',
            'amount_reason'         => 'سبب المبلغ',
            'notes'                 => 'ملاحظات',
            'has_video'             => 'يوجد فيديو',
            'has_special_case'      => 'حالة خاصة',
        ];
    }

    private function applyRegion(): void
    {
        $p = $this->payload ?? [];

        if ($this->action === 'delete') {
            \App\Models\Region::find($this->model_id)?->delete();
            return;
        }

        $data = ['name' => $p['name'], 'is_active' => $p['is_active'] ?? true];

        if ($this->action === 'create') {
            $region = \App\Models\Region::create($data);
            $this->updateQuietly(['model_id' => $region->id]);
        } elseif ($this->action === 'update') {
            \App\Models\Region::findOrFail($this->model_id)->update($data);
        }
    }

    public static function regionFieldLabels(): array
    {
        return [
            'name'      => 'الاسم',
            'is_active' => 'نشط',
        ];
    }

    private function applyFieldVisit(): void
    {
        $p = $this->payload ?? [];

        if ($this->action === 'delete') {
            \App\Models\FieldVisit::find($this->model_id)?->delete();
            return;
        }

        $data   = $this->fieldVisitData();
        $member = \App\Models\Member::find($p['member_id'] ?? null);

        if ($this->action === 'create') {
            if ($member) {
                $data += ['has_video' => false, 'has_special_case' => false];
                $data['created_by'] = $this->requested_by;
                // من صفحة العمل الميداني فقط — طلبات نموذج صفحة العضو لا تحتاج هذا العمود
                if (! empty($p['client_id'])) {
                    $data['client_id'] = $p['client_id'];
                }
                $visit = $member->fieldVisits()->create($data);
                $this->updateQuietly(['model_id' => $visit->id]);
                if (! $visit->isLabel()) {
                    \App\Models\FieldVisit::clearLabelsFor($member->id); // زيارة حقيقية سُجّلت: يزول ليبل «لازم زيارة»
                }
            }
        } elseif ($this->action === 'update') {
            $visit = \App\Models\FieldVisit::find($this->model_id);
            // ما في الطلب وتغيّر فقط: طلب «تعديل المبلغ» لا يمسح الحالة والتاريخ والزائر،
            // وحقل لم يغيّره الطلب لا تعود قيمته القديمة فوق تعديل أحدث
            $changes = RevertPlan::changed($data, $this->getAttribute('original') ?? []);
            if ($visit && $changes) {
                $visit->update($changes);
            }
        }
    }

    public static function noteFieldLabels(): array
    {
        return [
            'members_label'  => 'المستفيدون',
            'category_label' => 'التصنيف',
            'title'          => 'العنوان',
            'body'           => 'نص الملاحظة',
            'note_date'      => 'التاريخ',
        ];
    }

    private function applyNote(): void
    {
        $p = $this->payload ?? [];

        if ($this->action === 'delete') {
            \App\Models\Note::find($this->model_id)?->delete();
            return;
        }

        $data = [
            'title'     => $p['title']     ?? null,
            'category'  => $p['category']  ?? null,
            'body'      => $p['body']      ?? '',
            'note_date' => $p['note_date'] ?? null,
            'pinned'    => (bool) ($p['pinned'] ?? false),
        ];

        if ($this->action === 'create') {
            $data['created_by'] = $p['created_by'] ?? $this->requested_by;
            $note = \App\Models\Note::create($data);
            $this->updateQuietly(['model_id' => $note->id]);

            foreach ($p['attachments'] ?? [] as $att) {
                $note->attachments()->create([
                    'file_path'   => $att['file_path'],
                    'file_name'   => $att['file_name'],
                    'file_size'   => $att['file_size']   ?? null,
                    'mime_type'   => $att['mime_type']   ?? null,
                    'uploaded_by' => $att['uploaded_by'] ?? $this->requested_by,
                ]);
            }
        } else { // update
            $note = \App\Models\Note::find($this->model_id);
            if (! $note) return;
            $note->update($data);
        }

        $note->members()->sync($p['member_ids'] ?? []);
    }

    private function applyNoteAttachment(): void
    {
        $p = $this->payload ?? [];

        if ($this->action === 'delete') {
            \App\Models\NoteAttachment::find($this->model_id)?->delete();
            return;
        }

        // create
        $note = \App\Models\Note::find($p['note_id'] ?? null);
        if (! $note) return;

        foreach ($p['attachments'] ?? [] as $att) {
            $note->attachments()->create([
                'file_path'   => $att['file_path'],
                'file_name'   => $att['file_name'],
                'file_size'   => $att['file_size']   ?? null,
                'mime_type'   => $att['mime_type']   ?? null,
                'uploaded_by' => $att['uploaded_by'] ?? $this->requested_by,
            ]);
        }
    }

    private function undoNote(): void
    {
        $o = $this->getAttribute('original') ?? [];

        if ($this->action === 'create') {
            \App\Models\Note::find($this->model_id)?->delete();
            return;
        }

        if ($this->action !== 'update') return;

        $note = \App\Models\Note::find($this->model_id);
        if (! $note) return;

        $note->update([
            'title'     => $o['title']     ?? null,
            'category'  => $o['category']  ?? null,
            'body'      => $o['body']      ?? $note->body,
            'note_date' => $o['note_date'] ?? null,
            'pinned'    => (bool) ($o['pinned'] ?? false),
        ]);

        if (array_key_exists('member_ids', $o)) {
            $note->members()->sync($o['member_ids'] ?? []);
        }
    }

    private function undoNoteAttachment(): void
    {
        if ($this->action !== 'create') return;

        foreach ($this->payload['attachments'] ?? [] as $att) {
            if (! empty($att['file_path'])) {
                \App\Models\NoteAttachment::where('file_path', $att['file_path'])->get()->each->delete();
            }
        }
    }
}
