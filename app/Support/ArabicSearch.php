<?php

namespace App\Support;

use App\Services\SimilarNameFinder;

/**
 * بحث يتجاهل اختلاف الإملاء العربي: «احمد» يجد «أحمد»، و«فاطمه» يجد «فاطمة»، و«عبدالرزاق» يجد «عبد الرزاق».
 * نفس قواعد صفحة الأسماء المتشابهة (SimilarNameFinder::normalize)، مع حذف المسافات.
 */
class ArabicSearch
{
    /** ما يُوحَّد في عمود قاعدة البيانات — بالترتيب: التشكيل، ثم أشكال الحروف، ثم المسافات */
    private const SPELLING = [
        'ً' => '', 'ٌ' => '', 'ٍ' => '', 'َ' => '', 'ُ' => '', 'ِ' => '', 'ّ' => '', 'ْ' => '', 'ٰ' => '', 'ـ' => '',
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
        'ة' => 'ه', 'ى' => 'ي', 'ئ' => 'ي', 'ی' => 'ي', 'ؤ' => 'و', 'ء' => '', 'ک' => 'ك',
        ' ' => '',
    ];

    /** نص البحث بالإملاء الموحّد (فارغ إن لم يكن فيه حروف، كرقم هاتف أو إضبارة) */
    public static function term(?string $search): string
    {
        return str_replace(' ', '', SimilarNameFinder::normalize($search));
    }

    /** العمود نفسه بالإملاء الموحّد، للمقارنة بـ LIKE مع term() */
    public static function column(string $column): string
    {
        $sql = $column;
        foreach (self::SPELLING as $from => $to) {
            $sql = "REPLACE({$sql}, '{$from}', '{$to}')";
        }

        return $sql;
    }
}
