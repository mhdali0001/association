<?php

namespace App\Services;

use App\Models\Member;
use App\Models\MemberScore;
use Illuminate\Support\Facades\DB;

/**
 * إضافة أو انقاص نقاط لعدد كبير من المستفيدين دفعة واحدة — يستعملها المسؤول مباشرة،
 * وتستعملها الموافقة على طلب الموظف، فتعطي النتيجة نفسها في الطريقين.
 *
 * - «إضافة وانقاص النقاط»: النقاط تتراكم فوق الإضافة أو الانقاص السابق ($set = false).
 * - «تعديلات النقاط» (زر «تعيين»): تصبح الإضافة أو الانقاص هي القيمة المطلوبة ($set = true).
 * - المبلغ المقدر يتحرك بمقدار تغيّر النقاط × 500 فقط، فيبقى أي تعديل يدوي سابق عليه.
 * - السبب الجديد يُضاف إلى السبب القديم، والسبب الفارغ لا يمسح القديم.
 */
class BulkScoreAdjuster
{
    public const POINT_VALUE = 500;
    public const REASON_MAX  = 255; // طول عمود السبب في member_scores
    private const SEPARATOR  = '؛ ';
    private const CHUNK      = 250;

    /**
     * @param  'addition'|'deduction'  $kind
     * @return array{updated: int, clamped: int} clamped = من لم يُنقَص منهم كامل المطلوب لأن نقاطهم وصلت إلى الصفر
     */
    public static function apply(array $memberIds, string $kind, int $points, ?string $reason, bool $set = false): array
    {
        $column    = $kind === 'addition' ? 'score_addition' : 'score_deduction';
        $reasonCol = $column . '_reason';
        $reason    = trim((string) $reason) ?: null;
        $updated   = 0;
        $clamped   = 0;

        foreach (array_chunk(array_values(array_unique(array_map('intval', $memberIds))), self::CHUNK) as $ids) {
            $members = Member::with('scores')->whereIn('id', $ids)->get(['id', 'score', 'estimated_amount']);
            $memberRows = [];
            $scoreRows  = [];

            foreach ($members as $member) {
                $scores = $member->scores ?? MemberScore::create(['member_id' => $member->id]);

                $raw      = self::rawScore($scores);
                $addition = (int) ($scores->score_addition ?? 0);
                $deduct   = (int) ($scores->score_deduction ?? 0);
                $oldTotal = max(0, $raw + $addition - $deduct);

                if ($kind === 'addition') {
                    $addition = $set ? $points : $addition + $points;
                } else {
                    $deduct = $set ? $points : $deduct + $points;
                }
                $value = $kind === 'addition' ? $addition : $deduct;
                $unclamped = $raw + $addition - $deduct;
                $newTotal  = max(0, $unclamped);
                if ($kind === 'deduction' && $unclamped < 0) $clamped++;

                // يتحرك المبلغ بفرق النقاط فقط؛ ومن لا مبلغ مسجّل له يبدأ من نقاطه
                $current  = $member->estimated_amount;
                $estimate = $current === null
                    ? $newTotal * self::POINT_VALUE
                    : max(0, (float) $current + ($newTotal - $oldTotal) * self::POINT_VALUE);

                $memberRows[$member->id] = ['score' => $newTotal, 'estimated_amount' => $estimate];
                $scoreRows[$scores->id]  = [
                    $column       => $value,
                    $reasonCol    => $value === 0 ? null : self::mergeReason($scores->{$reasonCol}, $reason),
                    'total_score' => $newTotal,
                ];
                $updated++;
            }

            self::updateRows('members', $memberRows);
            self::updateRows('member_scores', $scoreRows);
        }

        return ['updated' => $updated, 'clamped' => $clamped];
    }

    /**
     * هل طلب الموظف «تعيين» (من تعديلات النقاط) أم «إضافة/انقاص» فوق الموجود؟
     * الطلبات القديمة بلا mode تُعرف من عنوانها: طلبات «تعيين» كانت تبدأ بهذه الكلمة.
     */
    public static function isSetRequest(array $payload): bool
    {
        if (isset($payload['mode'])) return $payload['mode'] === 'set';

        return str_starts_with(trim((string) ($payload['label'] ?? '')), 'تعيين');
    }

    public static function rawScore(?MemberScore $scores): int
    {
        if (! $scores) return 0;

        return (int) ($scores->work_score ?? 0) + (int) ($scores->housing_score ?? 0)
             + (int) ($scores->dependents_score ?? 0) + (int) ($scores->dependent_status_score ?? 0)
             + (int) ($scores->illness_score ?? 0) + (int) ($scores->special_cases_score ?? 0);
    }

    /** يضيف السبب الجديد بعد القديم؛ إن طال عن العمود تُحذف أقدم الأسباب أولاً. */
    public static function mergeReason(?string $old, ?string $new): ?string
    {
        $old = trim((string) $old);
        $new = trim((string) $new);
        if ($new === '') return $old === '' ? null : $old;

        $parts = array_values(array_filter(array_map('trim', explode(trim(self::SEPARATOR), $old)), fn ($p) => $p !== ''));
        if (end($parts) !== $new) $parts[] = $new;

        while (count($parts) > 1 && mb_strlen(implode(self::SEPARATOR, $parts)) > self::REASON_MAX) {
            array_shift($parts);
        }

        return mb_substr(implode(self::SEPARATOR, $parts), 0, self::REASON_MAX);
    }

    /** UPDATE … SET col = CASE id WHEN … END — صفوف كثيرة باستعلام واحد بدل استعلام لكل عضو. */
    private static function updateRows(string $table, array $rows): void
    {
        if (! $rows) return;

        $columns  = array_keys(reset($rows));
        $sets     = [];
        $bindings = [];
        foreach ($columns as $column) {
            $sets[] = "{$column} = CASE id" . str_repeat(' WHEN ? THEN ?', count($rows)) . ' END';
            foreach ($rows as $id => $values) {
                array_push($bindings, $id, $values[$column]);
            }
        }
        $sets[]     = 'updated_at = ?';
        $bindings[] = now()->toDateTimeString();
        $ids        = array_keys($rows);

        DB::update(
            "UPDATE {$table} SET " . implode(', ', $sets) . ' WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
            array_merge($bindings, $ids)
        );
    }
}
