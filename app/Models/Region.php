<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Region extends Model
{
    protected $fillable = ['name', 'is_active', 'sector_id', 'latitude', 'longitude'];

    public function members()
    {
        return $this->hasMany(Member::class);
    }

    public function sector()
    {
        return $this->belongsTo(Sector::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * اسم المنطقة بصيغة واحدة للمقارنة: «جديدة الخاص» و«جديده خاص» و«ركن الدين» و«ركن دين» متساوية.
     * يوحّد الهمزات والتاء المربوطة والألف المقصورة، ويحذف التشكيل والتطويل و«ال» أول كل كلمة.
     */
    public static function normalizeName(string $name): string
    {
        $name  = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $name);
        $name  = strtr($name, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ة' => 'ه', 'ى' => 'ي']);
        $words = preg_split('/\s+/u', mb_strtolower(trim($name)), -1, PREG_SPLIT_NO_EMPTY);
        $words = array_map(fn ($word) => mb_strlen($word) > 3 && str_starts_with($word, 'ال') ? mb_substr($word, 2) : $word, $words);

        return implode(' ', $words);
    }

    /** منطقة موجودة بالاسم نفسه تقريباً (normalizeName) — النشطة والمرتبطة بقطاع أولاً */
    public static function findSimilar(string $name, ?int $exceptId = null): ?self
    {
        $key = static::normalizeName($name);
        if ($key === '') {
            return null;
        }

        return static::query()
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->orderByDesc('is_active')->orderByRaw('sector_id IS NULL')->orderBy('id')
            ->get(['id', 'name', 'is_active', 'sector_id'])
            ->first(fn (self $region) => static::normalizeName($region->name) === $key);
    }

    /**
     * يربط مناطق بقطاع (أو يفكّها بـ null)، ومستفيدوها يتبعونها: قطاع كل مستفيد فيها يصبح قطاع منطقته.
     *
     * @return int عدد المستفيدين الذين تغيّر قطاعهم
     */
    public static function assignToSector(array $regionIds, ?int $sectorId): int
    {
        $regionIds = array_values(array_unique(array_map('intval', $regionIds)));
        if (! $regionIds) {
            return 0;
        }

        return DB::transaction(function () use ($regionIds, $sectorId) {
            static::whereIn('id', $regionIds)->update(['sector_id' => $sectorId]);

            return Member::whereIn('region_id', $regionIds)
                ->where(fn ($q) => $sectorId === null
                    ? $q->whereNotNull('sector_id')
                    : $q->whereNull('sector_id')->orWhere('sector_id', '!=', $sectorId))
                ->update(['sector_id' => $sectorId]);
        });
    }
}
