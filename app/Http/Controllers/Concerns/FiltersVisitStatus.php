<?php

namespace App\Http\Controllers\Concerns;

/** فلتر حالة الجولة — مشترك بين صفحة المستفيدين وصفحة القطاع */
trait FiltersVisitStatus
{
    /**
     * فلتر حالة الجولة. «بدون جولة ميدانية» = لا جولة حقيقية (فمن عليه «لازم زيارة» فقط يظهر فيه)،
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
            $conditions[] = fn ($q) => $q->doesntHave('fieldVisits');
        }
        if ($visitIds || $hasOtherFvFilters) {
            $conditions[] = fn ($q) => $q->whereHas('fieldVisits', fn ($v) => $applyFvFilters($v, $visitIds));
        }
        if ($labels) {
            $conditions[] = fn ($q) => $q->whereHas('labelVisits', fn ($l) => $l->whereIn('field_visit_status_id', $labels));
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
