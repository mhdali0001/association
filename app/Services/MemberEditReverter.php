<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\BulkRevertItem;
use App\Models\Member;
use App\Models\MemberScore;
use App\Models\PaymentInfo;
use App\Models\PendingChange;
use App\Support\RevertPlan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * زر «تراجع» على تعديل مستفيد في سجل النشاط (لوحة التحكم وصفحة سجل النشاط).
 * يُعاد فقط ما غيّره ذلك التعديل، وفقط ما بقي كما تركه — لا يمحو تعديلات أحدث، ولا يُكرَّر.
 */
class MemberEditReverter
{
    private const PAYMENT = ['iban', 'barcode', 'recipient_name', 'data_entry_name'];

    /** بيانات المستفيد التي يغيّرها نموذج التعديل — تُحفظ قبل التعديل وبعده */
    public static function snapshot(Member $member): array
    {
        $member->loadMissing(['scores', 'paymentInfo']);

        return [
            'member'  => $member->only($member->getFillable()),
            'scores'  => $member->scores?->only($member->scores->getFillable()),
            'payment' => $member->paymentInfo?->only(self::PAYMENT),
        ];
    }

    /**
     * @return array{restored: string[], kept: string[]} أسماء الحقول التي أُعيدت، والتي بقيت لأنها تغيّرت بعد التعديل
     * @throws \DomainException إن تعذّر التراجع (السبب في الرسالة)
     */
    public static function revert(ActivityLog $log): array
    {
        $properties = $log->properties ?? [];
        if (! empty($properties['reverted_at'])) {
            throw new \DomainException('تم التراجع عن هذا التعديل مسبقاً.');
        }
        $old = $properties['old'] ?? null;
        if ($log->action !== 'updated' || $log->subject_type !== 'Member' || ! $old) {
            throw new \DomainException('لا يمكن التراجع عن هذا الإجراء.');
        }
        $member = Member::find($log->subject_id) ?? throw new \DomainException('المستفيد غير موجود.');

        $current = self::snapshot($member);
        $new     = $properties['new'] ?? self::legacyAfter($log, $member, $current);

        $plans = [];
        foreach (['member', 'scores', 'payment'] as $part) {
            if (! empty($old[$part]) && isset($new[$part])) {
                $plans[$part] = RevertPlan::make($old[$part], $new[$part], $current[$part] ?? []);
            }
        }
        $restored = self::labels(array_map(fn ($plan) => array_keys($plan['restore']), $plans));
        $kept     = self::labels(array_map(fn ($plan) => $plan['kept'], $plans));

        if (! $restored) {
            throw new \DomainException($kept
                ? 'لا شيء لإعادته: كل ما غيّره هذا التعديل تغيّر بعده (' . implode('، ', $kept) . ').'
                : 'هذا التعديل لم يغيّر أي بيانات.');
        }

        DB::transaction(function () use ($log, $member, $plans, $properties) {
            if ($restore = $plans['member']['restore'] ?? []) {
                $member->fill($restore)->save();
            }
            if ($restore = $plans['scores']['restore'] ?? []) {
                ($member->scores ?? new MemberScore(['member_id' => $member->id]))->fill($restore)->save();
            }
            if ($restore = $plans['payment']['restore'] ?? []) {
                ($member->paymentInfo ?? new PaymentInfo(['member_id' => $member->id]))->fill($restore)->save();
            }

            $log->update(['properties' => $properties + ['reverted_at' => now()->toDateTimeString(), 'reverted_by' => Auth::id()]]);
            ActivityLogger::log('updated', "تراجع عن تعديل بيانات المستفيد: {$member->full_name}", $member, ['reverted_log' => $log->id]);
        });

        return ['restored' => $restored, 'kept' => $kept];
    }

    /**
     * تعديل سُجّل قبل حفظ القيم «بعده»: ما بعده هو الحال الآن، بشرط ألا يكون شيء قد غيّر المستفيد منذه
     * (تعديل آخر، أو عملية جماعية، أو تعديل نقاطه أو معلومات دفعه).
     */
    private static function legacyAfter(ActivityLog $log, Member $member, array $current): array
    {
        $grace = $log->created_at->copy()->addSeconds(5);

        $newerEdit = ActivityLog::where('subject_type', 'Member')->where('subject_id', $member->id)
            ->where('action', 'updated')->where('id', '>', $log->id)->exists();
        $touched = collect([$member->updated_at, $member->scores?->updated_at, $member->paymentInfo?->updated_at])
            ->filter()->contains(fn ($time) => $time->gt($grace));
        $bulk = BulkRevertItem::where('member_id', $member->id)
            ->whereHas('session', fn ($q) => $q->where('created_at', '>', $log->created_at))->exists();

        if ($newerEdit || $touched || $bulk) {
            throw new \DomainException('سُجّل هذا التعديل قبل حفظ القيم بعده، وتغيّرت بيانات المستفيد منذ ذلك — لا يمكن معرفة ما غيّره بالضبط. عدّل البيانات يدوياً.');
        }

        return $current;
    }

    private static function labels(array $keysByPart): array
    {
        $labels = PendingChange::memberFieldLabels() + [
            'scores.total_score'            => 'مجموع النقاط',
            'scores.score_addition'         => 'نقاط الإضافة',
            'scores.score_addition_reason'  => 'سبب الإضافة',
            'scores.score_deduction'        => 'نقاط الإنقاص',
            'scores.score_deduction_reason' => 'سبب الإنقاص',
        ];

        $names = [];
        foreach ($keysByPart as $part => $keys) {
            foreach ($keys as $key) {
                $id      = $part === 'member' ? $key : "{$part}.{$key}";
                $names[] = $labels[$id] ?? $labels[$key] ?? $key;
            }
        }

        return array_values(array_unique($names));
    }
}
