<?php

namespace App\Support;

/**
 * توحيد شكل أرقام الهاتف عند التصدير.
 *
 * الأرقام مخزنة بأشكال مختلفة: 959067679 (سقط الصفر عند الاستيراد من Excel)،
 * 0959067679، ‎+963 959 067 679، مع مسافات أو رموز اتجاه مخفية منسوخة من الموبايل.
 * هذا الصنف يعيدها كلها إلى الشكل المحلي 09xxxxxxxx دون تعديل قاعدة البيانات.
 */
final class PhoneNumber
{
    /** رموز اتجاه النص والمسافات الصفرية المخفية (LRM, RLM, LRE..PDF, LRI..PDI, BOM). */
    private const INVISIBLE = '/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u';

    private const EASTERN_DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    /**
     * الشكل الموحد للعرض والتصدير: رقم سوري → 0xxxxxxxxx، رقم أجنبي → +xxxxxxxx،
     * نص ليس رقماً (مثل "لا يوجد") → يبقى كما هو بعد التنظيف.
     */
    public static function normalize(mixed $raw): string
    {
        $value = trim(preg_replace(self::INVISIBLE, '', (string) $raw));
        if ($value === '') {
            return '';
        }

        $value  = strtr($value, self::EASTERN_DIGITS);
        $digits = preg_replace('/[\s\-\.\(\)\/]+/u', '', $value);

        if (!preg_match('/^\+?\d+$/', $digits)) {
            return $value;
        }

        // ‎+963 / 00963 / 963 متبوعة بالرقم الوطني (9 خانات)
        if (preg_match('/^(?:\+|00)?963([1-59]\d{8})$/', $digits, $m)) {
            return '0' . $m[1];
        }

        // رقم وطني من 9 خانات سقط صفره الأول (موبايل 9xxxxxxxx أو أرضي 11xxxxxxx...)
        if (preg_match('/^[1-59]\d{8}$/', $digits)) {
            return '0' . $digits;
        }

        if (str_starts_with($digits, '00')) {
            return '+' . substr($digits, 2);
        }

        return $digits;
    }

    /** الصيغة الدولية (+963...) لملفات جهات الاتصال وواتساب، أو null إذا لم يكن رقماً. */
    public static function international(mixed $raw): ?string
    {
        $phone = self::normalize($raw);

        if (!preg_match('/^\+?\d{6,}$/', $phone)) {
            return null;
        }
        if (preg_match('/^0([1-59]\d{8})$/', $phone, $m)) {
            return '+963' . $m[1];
        }

        return $phone;
    }
}
