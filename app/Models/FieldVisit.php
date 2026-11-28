<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FieldVisit extends Model
{
    protected $fillable = ['member_id', 'client_id', 'created_by', 'field_visit_status_id', 'house_type_id', 'house_condition_id', 'visit_date', 'visitor', 'estimated_amount', 'amount_reason', 'notes', 'has_video', 'has_special_case'];

    protected $casts = ['visit_date' => 'date', 'has_video' => 'boolean', 'has_special_case' => 'boolean'];

    public function member() { return $this->belongsTo(Member::class); }
    public function createdBy() { return $this->belongsTo(\App\Models\User::class, 'created_by'); }
    public function status() { return $this->belongsTo(FieldVisitStatus::class, 'field_visit_status_id'); }
    public function houseType() { return $this->belongsTo(HouseType::class); }
    public function houseCondition() { return $this->belongsTo(HouseCondition::class); }

    /** جولات حقيقية فقط — بلا الليبلات (مثل «لازم زيارة») */
    public function scopeWithoutLabels($query)
    {
        $ids    = FieldVisitStatus::labelIds();
        $column = $this->qualifyColumn('field_visit_status_id');

        return $ids ? $query->where(fn ($q) => $q->whereNull($column)->orWhereNotIn($column, $ids)) : $query;
    }

    /** الليبلات فقط */
    public function scopeLabels($query)
    {
        return $query->whereIn($this->qualifyColumn('field_visit_status_id'), FieldVisitStatus::labelIds() ?: [0]);
    }

    public function isLabel(): bool
    {
        return FieldVisitStatus::isLabel($this->field_visit_status_id);
    }

    /** جولة بلا أي معلومة غير الحالة: لا تاريخ ولا زائر ولا مبلغ ولا ملاحظات ولا بيانات البيت */
    public function hasNoDetails(): bool
    {
        return blank($this->visit_date) && blank($this->visitor)
            && ! (float) $this->estimated_amount && blank($this->amount_reason) && blank($this->notes)
            && blank($this->house_type_id) && blank($this->house_condition_id)
            && ! $this->has_video && ! $this->has_special_case;
    }

    /** زيارة حقيقية سُجّلت: تُزال ليبلات المستفيد التي لا تحمل غير الحالة (مثل «لازم زيارة») */
    public static function clearLabelsFor(int $memberId): int
    {
        $labels = static::where('member_id', $memberId)->labels()->get()->filter->hasNoDetails();

        return $labels->isEmpty() ? 0 : static::whereIn('id', $labels->modelKeys())->delete();
    }
}
