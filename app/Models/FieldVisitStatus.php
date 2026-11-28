<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FieldVisitStatus extends Model
{
    /**
     * حالات تُعرض كليبل (تذكير بما يلزم) لا كنتيجة زيارة: لا تُحسب جولةً في العدد والإحصائيات،
     * ولا يكتبها التعديل الجماعي فوق نتيجة زيارة حقيقية، وتُزال حين تُسجَّل زيارة حقيقية.
     */
    public const LABEL_NAMES = ['لازم زيارة'];

    protected $fillable = ['name', 'color', 'is_active'];

    public function scopeActive($query) { return $query->where('is_active', true); }

    public function fieldVisits() { return $this->hasMany(FieldVisit::class); }

    /** @return int[] أرقام حالات الليبل */
    public static function labelIds(): array
    {
        return once(fn () => rescue(
            fn () => static::whereIn('name', self::LABEL_NAMES)->pluck('id')->map(fn ($id) => (int) $id)->all(),
            [], false,
        ));
    }

    public static function isLabel(mixed $statusId): bool
    {
        return $statusId !== null && $statusId !== '' && in_array((int) $statusId, self::labelIds(), true);
    }

    public function getIsLabelAttribute(): bool
    {
        return in_array($this->name, self::LABEL_NAMES, true);
    }
}
