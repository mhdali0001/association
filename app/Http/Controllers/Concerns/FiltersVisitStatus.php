<?php

namespace App\Http\Controllers\Concerns;

/** فلتر حالة الجولة — مشترك بين صفحة المستفيدين وصفحة القطاع */
trait FiltersVisitStatus
{
    /**
     * فلتر حالة الجولة. «بدون جولة ميدانية» = لا جولة حقيقية ولا ليبل (من عليه «لازم زيارة» لا يظهر فيه، وله خياره)،
     * وحالات الليبل (مثل «لازم زيارة») تُطابق الليبلات، وباقي الحالات وفلاتر الجولة تُطابق الجولات الحقيقية.
     *
     * @param \Closure $applyFvFilters fn ($visitQuery, array $statusIds) — فلاتر الجولة الحقيقية
     */
    protected function applyVisitStatusFilter($query, array $statusIds, bool $hasOtherFvFilters, \Closure $applyFvFilters): void
    {
        $ids      = array_values(array_filter($statusIds, fn ($id) => $id !== 'none'));
        $labels   = array_values(array_filter($ids, fn ($id) => \App\Models\FieldVisitStatus::isLabel($id)));
        $visitIds = array_values(array_diff($ids, $labels));

        $conditions = [];
        if (in_array('none', $statusIds, true)) {
            $conditions[] = fn ($q) => $q->doesntHave('fieldVisits')->doesntHave('labelVisits');
        }
        // الجولات الحقيقية: بالحالات المختارة منها، أو بفلاتر الجولة وحدها إن لم تُختر أي حالة.
        // (اختيار «لازم زيارة» وحده مع زائر/مدخل/تاريخ لا يجلب كل من له جولة حقيقية بذلك الفلتر)
        if ($visitIds || ($hasOtherFvFilters && ! $ids)) {
            $conditions[] = fn ($q) => $q->whereHas('fieldVisits', fn ($v) => $applyFvFilters($v, $visitIds));
        }
        // الليبلات تُصفّى بفلاتر الجولة نفسها (الزائر، المدخل، التاريخ...) لا بالحالة وحدها
        if ($labels) {
            $conditions[] = fn ($q) => $q->whereHas('labelVisits', fn ($l) => $applyFvFilters($l, $labels));
        }
        if ($conditions) {
            $query->where(function ($q) use ($conditions) {
                foreach ($conditions as $condition) {
                    $q->orWhere($condition);
                }
            });
        }
    }
}
