<?php

namespace App\Support;

use Carbon\Carbon;
use DateTimeInterface;

/**
 * التراجع الآمن عن أي إجراء: يُعاد فقط ما غيّره الإجراء نفسه، وفقط إن بقي كما تركه.
 * ما تغيّر بعده يبقى كما هو — التراجع عن تعديل قديم لا يمحو تعديلاً أحدث.
 */
class RevertPlan
{
    /**
     * @param array $before  القيم قبل الإجراء
     * @param array $after   القيم التي وضعها الإجراء
     * @param array $current القيم الآن
     * @return array{restore: array<string, mixed>, kept: string[]} restore: ما يُعاد (الحقل => القيمة قبل)، kept: ما تغيّر بعد الإجراء فبقي
     */
    public static function make(array $before, array $after, array $current): array
    {
        $restore = $kept = [];
        foreach (array_keys(array_intersect_key($after, $before)) as $key) {
            if (self::same($before[$key], $after[$key])) {
                continue; // لم يغيّره الإجراء
            }
            if (self::same($current[$key] ?? null, $after[$key])) {
                $restore[$key] = $before[$key];
            } else {
                $kept[] = $key;
            }
        }

        return ['restore' => $restore, 'kept' => $kept];
    }

    /** ما وضعه الإجراء ويختلف عن القيمة قبله */
    public static function changed(array $after, array $before): array
    {
        return array_filter($after, fn ($value, $key) => ! array_key_exists($key, $before) || ! self::same($value, $before[$key]), ARRAY_FILTER_USE_BOTH);
    }

    /** "1500.00" و 1500، و null و ""، و true و "1"، و "2026-11-24" و Carbon لنفس اليوم — القيمة نفسها */
    public static function same(mixed $a, mixed $b): bool
    {
        return self::normalize($a) === self::normalize($b);
    }

    private static function normalize(mixed $value): mixed
    {
        if (is_array($value)) {
            ksort($value);

            return array_map([self::class, 'normalize'], $value);
        }
        if ($value === null || $value === '') {
            return null;
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if ($value instanceof DateTimeInterface) {
            return self::date(Carbon::instance($value)->setTimezone(config('app.timezone')));
        }
        // تاريخ محفوظ بصيغة JSON (UTC) مثل 2026-05-31T21:00:00.000000Z
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?Z$/', $value)) {
            return self::date(Carbon::parse($value)->setTimezone(config('app.timezone')));
        }
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}( 00:00:00)?$/', $value)) {
            return substr($value, 0, 10);
        }

        return is_numeric($value) ? (string) (0 + $value) : (string) $value;
    }

    private static function date(Carbon $date): string
    {
        return $date->format('H:i:s') === '00:00:00' ? $date->format('Y-m-d') : $date->format('Y-m-d H:i:s');
    }
}
