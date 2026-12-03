<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * تصحيح بيانات المناطق والقطاعات:
 * 1) دمج مناطق مكررة بإملاء آخر (أنشأها استيراد المناطق بلا قطاع) في المنطقة الأصلية المرتبطة بقطاع.
 * 2) ربط «دير الزور» بقطاع «محافظات أخرى» كباقي المحافظات.
 * 3) «القطاع يتبع المنطقة»: كل مستفيد منطقته مرتبطة بقطاع يأخذ قطاعها.
 *
 * ما تغيّر يُحفظ في storage/app/private/region-sector-fix-*.json (لا يمكن عكسه تلقائياً بـ down).
 */
return new class extends Migration
{
    /** المنطقة المكررة => المنطقة الأصلية */
    private array $duplicates = [
        'جديدة الخاص'   => 'جديده خاص',
        'ركن الدين'     => 'ركن دين',
        'حران العواميد' => 'حران عواميد',
        'الشبعه'        => 'شبعا',
        'ديابيه'        => 'ذيابيه',
    ];

    /** منطقة بلا قطاع => قطاعها */
    private array $regionSectors = [
        'دير الزور' => 'محافظات أخرى',
    ];

    public function up(): void
    {
        $before = DB::table('members')->get(['id', 'region_id', 'sector_id'])->keyBy('id');
        $log    = ['ran_at' => now()->toDateTimeString(), 'merged' => [], 'linked' => [], 'members' => []];

        DB::transaction(function () use (&$log) {
            $regions   = DB::table('regions')->get()->keyBy('name');
            $sectorIds = DB::table('sectors')->pluck('id', 'name');

            foreach ($this->duplicates as $fromName => $intoName) {
                $from = $regions[$fromName] ?? null;
                $into = $regions[$intoName] ?? null;
                if (! $from || ! $into || $from->id === $into->id) {
                    continue;
                }

                $moved = DB::table('members')->where('region_id', $from->id)->update(['region_id' => $into->id]);
                // التراجع الجماعي والطلبات المعلّقة تحفظ رقم المنطقة: تشير بعد الدمج إلى الأصلية (المحذوفة لا تُعاد)
                $this->remapRegionReferences($from->id, $into->id);
                if ($into->latitude === null && $from->latitude !== null) {
                    DB::table('regions')->where('id', $into->id)->update(['latitude' => $from->latitude, 'longitude' => $from->longitude]);
                }
                DB::table('regions')->where('id', $from->id)->delete();

                $log['merged'][] = ['region' => (array) $from, 'into_id' => $into->id, 'into_name' => $into->name, 'members' => $moved];
            }

            foreach ($this->regionSectors as $regionName => $sectorName) {
                $region   = $regions[$regionName] ?? null;
                $sectorId = $sectorIds[$sectorName] ?? null;
                if ($region && $sectorId && $region->sector_id === null) {
                    DB::table('regions')->where('id', $region->id)->update(['sector_id' => $sectorId]);
                    $log['linked'][] = ['region_id' => $region->id, 'region' => $regionName, 'sector_id' => $sectorId, 'sector' => $sectorName];
                }
            }

            foreach (DB::table('regions')->whereNotNull('sector_id')->pluck('sector_id', 'id') as $regionId => $sectorId) {
                DB::table('members')
                    ->where('region_id', $regionId)
                    ->where(fn ($q) => $q->whereNull('sector_id')->orWhere('sector_id', '!=', $sectorId))
                    ->update(['sector_id' => $sectorId]);
            }
        });

        foreach (DB::table('members')->get(['id', 'region_id', 'sector_id']) as $member) {
            $old = $before[$member->id] ?? null;
            if ($old && ($old->region_id != $member->region_id || $old->sector_id != $member->sector_id)) {
                $log['members'][] = [
                    'id'         => $member->id,
                    'region_id'  => [$old->region_id, $member->region_id],
                    'sector_id'  => [$old->sector_id, $member->sector_id],
                ];
            }
        }

        $path = storage_path('app/private/region-sector-fix-' . now()->format('Y-m-d_His') . '.json');
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($log, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    public function down(): void
    {
        // تصحيح بيانات: ما تغيّر محفوظ في storage/app/private/region-sector-fix-*.json لمن يحتاج إعادته يدوياً.
    }

    /** يستبدل رقم المنطقة في JSON المحفوظ نصاً: "region_id":157 أو "region_id":"157" */
    private function remapRegionReferences(int $from, int $to): void
    {
        $pairs = [
            "\"region_id\":{$from},"    => "\"region_id\":{$to},",
            "\"region_id\":{$from}}"    => "\"region_id\":{$to}}",
            "\"region_id\":\"{$from}\"" => "\"region_id\":\"{$to}\"",
        ];
        $targets = ['bulk_revert_items' => ['member_snapshot'], 'pending_changes' => ['payload', 'original']];

        foreach ($targets as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($columns as $column) {
                foreach ($pairs as $search => $replace) {
                    DB::table($table)->where($column, 'like', "%{$search}%")->update([
                        $column => DB::raw("REPLACE({$column}, " . DB::getPdo()->quote($search) . ', ' . DB::getPdo()->quote($replace) . ')'),
                    ]);
                }
            }
        }
    }
};
