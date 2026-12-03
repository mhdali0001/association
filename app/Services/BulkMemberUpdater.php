<?php

namespace App\Services;

use App\Models\FieldVisit;
use App\Models\Member;
use App\Models\PaymentInfo;
use App\Models\Region;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * «التعديل الجماعي» للمستفيدين — مشترك بين المسؤول (MemberController) والموافقة على طلبات المستخدمين (PendingChange).
 * حالة الجولة واسم الزائر تُحفظ في آخر جولة ميدانية، واسم مدخل الدفع في معلومات الدفع، والباقي في جدول الأعضاء.
 */
class BulkMemberUpdater
{
    /** كل الحقول التي يمكن تعديلها جماعياً */
    public const FIELDS = [
        'network', 'marital_status', 'current_address', 'region_id', 'sector_id', 'housing_status_id',
        'verification_status_id', 'final_status_id', 'estimated_amount', 'payments_count', 'delegate',
        'sham_cash_account', 'field_visit_status_id', 'fv_visitor', 'payment_data_entry_name', 'final_amount',
    ];

    /** الحقول التي تتغيّر فعلاً (للتراجع): «المبلغ النهائي» يغيّر المبلغ المقدر، والمنطقة تغيّر القطاع معها */
    public static function changedFields(array $fields): array
    {
        return array_values(array_unique(array_merge(...array_map(fn ($field) => match ($field) {
            'final_amount' => ['estimated_amount'],
            'region_id'    => ['region_id', 'sector_id'],
            default        => [$field],
        }, $fields))));
    }

    /**
     * @return array{clamped: int, deleted_visits: int, sector_locked: int}
     *         clamped: من لم يصل مبلغه النهائي إلى المطلوب لأن مبلغ جولته الأخيرة أكبر منه
     *         deleted_visits: جولات حُذفت لأنه لم يبقَ فيها شيء بعد إفراغ حالتها
     *         sector_locked: من لم يتغيّر قطاعه لأن منطقته مرتبطة بقطاع آخر (القطاع يتبع المنطقة)
     */
    public static function apply(array $ids, array $data): array
    {
        $result = ['clamped' => 0, 'deleted_visits' => 0, 'sector_locked' => 0];

        // القطاع يتبع المنطقة (Member::syncSectorFromRegion): النقل إلى منطقة مرتبطة بقطاع ينقل إلى قطاعها،
        // وإلى منطقة بلا قطاع يفرّغ القطاع إلا إن اختير معها. والقطاع وحده لا يتغيّر لمن منطقته مرتبطة بقطاع.
        $sectorIds = null;
        if (array_key_exists('region_id', $data)) {
            $regionSector = $data['region_id'] ? Region::whereKey($data['region_id'])->value('sector_id') : null;
            if ($regionSector) {
                $data['sector_id'] = $regionSector;
            } elseif (! array_key_exists('sector_id', $data)) {
                $data['sector_id'] = null;
            }
        } elseif (array_key_exists('sector_id', $data)) {
            $locked    = Member::whereIn('id', $ids)->whereIn('region_id', Region::whereNotNull('sector_id')->select('id'));
            $sector    = $data['sector_id'];
            $result['sector_locked'] = (clone $locked)
                ->where(fn ($q) => $sector ? $q->whereNull('sector_id')->orWhere('sector_id', '!=', $sector) : $q->whereNotNull('sector_id'))
                ->count();
            $sectorIds = array_values(array_diff($ids, $locked->pluck('id')->all()));
        }

        $visit = [];
        if (array_key_exists('field_visit_status_id', $data)) $visit['field_visit_status_id'] = $data['field_visit_status_id'];
        if (array_key_exists('fv_visitor', $data))            $visit['visitor']               = $data['fv_visitor'];

        if ($visit) {
            $all = self::visitsByMember($ids);
            foreach ($ids as $memberId) {
                if ($existing = self::targetVisit($all->get($memberId, collect()), $data)) {
                    $existing->fill($visit);
                    // جولة كانت حالة فقط (مثل «لازم زيارة») وأُفرغت حالتها: لا تبقى جولة فارغة — تُحذف
                    if (self::isEmptyVisit($existing)) {
                        $existing->delete();
                        $result['deleted_visits']++;
                    } else {
                        $existing->save();
                    }
                } elseif (! empty($visit['field_visit_status_id'])) {
                    // لا جولة يُعدَّل فيها (أو ليبل فوق زيارة حقيقية): تُنشأ جولة بالحالة المختارة — أما «بدون» فلا تنشئ شيئاً
                    FieldVisit::create(['member_id' => $memberId] + $visit);
                }
            }
        }

        if (array_key_exists('payment_data_entry_name', $data)) {
            PaymentInfo::whereIn('member_id', $ids)->update(['data_entry_name' => $data['payment_data_entry_name'] ?: null]);
        }

        $memberData = Arr::except($data, ['field_visit_status_id', 'fv_visitor', 'payment_data_entry_name', 'final_amount']);
        if ($sectorIds !== null) {
            unset($memberData['sector_id']);
            if ($sectorIds) {
                Member::whereIn('id', $sectorIds)->update(['sector_id' => $data['sector_id']]);
            }
        }
        if ($memberData) {
            Member::whereIn('id', $ids)->update($memberData);
        }

        // المبلغ النهائي = المبلغ المقدر + مبلغ آخر جولة: يُعدَّل المقدر لكل مستفيد حسب جولته، والجولة لا تُمس
        if (array_key_exists('final_amount', $data)) {
            $target  = (float) $data['final_amount'];
            $visits  = self::latestVisits($ids, realOnly: true); // الليبلات لا مبلغ لها ولا تُحسب
            $byValue = [];
            foreach (Member::whereIn('id', $ids)->pluck('id') as $memberId) {
                $estimated = round($target - (float) ($visits->get($memberId)?->estimated_amount ?? 0), 2);
                if ($estimated < 0) { // مبلغ الجولة وحده أكبر من المطلوب
                    $estimated = 0;
                    $result['clamped']++;
                }
                $byValue[(string) $estimated][] = $memberId;
            }
            foreach ($byValue as $estimated => $memberIds) {
                Member::whereIn('id', $memberIds)->update(['estimated_amount' => (float) $estimated]);
            }
        }

        return $result;
    }

    /** جولة بلا أي معلومة: لا حالة ولا تاريخ ولا زائر ولا مبلغ ولا ملاحظات ولا بيانات البيت */
    public static function isEmptyVisit(FieldVisit $visit): bool
    {
        return blank($visit->field_visit_status_id) && $visit->hasNoDetails();
    }

    /**
     * الجولة التي يعدّلها التعديل الجماعي لهذا المستفيد، أو null (تُنشأ جولة جديدة، أو لا شيء).
     * الليبل (مثل «لازم زيارة») لا يُكتب فوق نتيجة زيارة حقيقية: يُحدَّث ليبل أو جولة بلا تفاصيل، وإلا يُنشأ ليبل جديد.
     *
     * @param Collection $visits جولات المستفيد مرتبة من الأقدم
     */
    public static function targetVisit(Collection $visits, array $data): ?FieldVisit
    {
        $latest = $visits->last();
        if (! array_key_exists('field_visit_status_id', $data)) {
            // الزائر وحده: على آخر جولة حقيقية
            return $visits->reject(fn (FieldVisit $v) => $v->isLabel())->last();
        }
        if (\App\Models\FieldVisitStatus::isLabel($data['field_visit_status_id'])) {
            return $latest && ($latest->isLabel() || $latest->hasNoDetails()) ? $latest : null;
        }

        return $latest;
    }

    /** جولات كل مستفيد مرتبة من الأقدم، مفهرسة برقم المستفيد */
    public static function visitsByMember(array $memberIds): Collection
    {
        return FieldVisit::whereIn('member_id', $memberIds)->orderBy('created_at')->orderBy('id')->get()->groupBy('member_id');
    }

    /** آخر جولة لكل مستفيد (الأحدث إنشاءً كما في Member::latestFieldVisit)، مفهرسة برقم المستفيد */
    public static function latestVisits(array $memberIds, bool $realOnly = false): Collection
    {
        return FieldVisit::whereIn('member_id', $memberIds)
            ->when($realOnly, fn ($q) => $q->withoutLabels())
            ->orderBy('created_at')->orderBy('id')
            ->get()
            ->keyBy('member_id'); // الأخيرة تبقى
    }
}
