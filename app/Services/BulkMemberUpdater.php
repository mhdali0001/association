<?php

namespace App\Services;

use App\Models\FieldVisit;
use App\Models\Member;
use App\Models\PaymentInfo;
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
        'sham_cash_account', 'field_visit_status_id', 'fv_visitor', 'payment_data_entry_name',
    ];

    public static function apply(array $ids, array $data): void
    {
        $visit = [];
        if (array_key_exists('field_visit_status_id', $data)) $visit['field_visit_status_id'] = $data['field_visit_status_id'];
        if (array_key_exists('fv_visitor', $data))            $visit['visitor']               = $data['fv_visitor'];

        if ($visit) {
            $latest = self::latestVisits($ids);
            foreach ($ids as $memberId) {
                if ($existing = $latest->get($memberId)) {
                    $existing->update($visit);
                } elseif (! empty($visit['field_visit_status_id'])) {
                    // مستفيد بلا جولة: تُنشأ جولة بالحالة المختارة — أما «بدون حالة» فلا تنشئ جولة فارغة
                    FieldVisit::create(['member_id' => $memberId] + $visit);
                }
            }
        }

        if (array_key_exists('payment_data_entry_name', $data)) {
            PaymentInfo::whereIn('member_id', $ids)->update(['data_entry_name' => $data['payment_data_entry_name'] ?: null]);
        }

        $memberData = Arr::except($data, ['field_visit_status_id', 'fv_visitor', 'payment_data_entry_name']);
        if ($memberData) {
            Member::whereIn('id', $ids)->update($memberData);
        }
    }

    /** آخر جولة لكل مستفيد (الأحدث إنشاءً كما في Member::latestFieldVisit)، مفهرسة برقم المستفيد */
    public static function latestVisits(array $memberIds): Collection
    {
        return FieldVisit::whereIn('member_id', $memberIds)
            ->orderBy('created_at')->orderBy('id')
            ->get()
            ->keyBy('member_id'); // الأخيرة تبقى
    }
}
