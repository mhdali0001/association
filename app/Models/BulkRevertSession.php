<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BulkRevertSession extends Model
{
    public const OPERATION_LABELS = [
        'bulk_update'       => 'تعديل جماعي',
        'score_addition'    => 'إضافة نقاط',
        'score_deduction'   => 'إنقاص نقاط',
        'score_equalize'    => 'تسوية نقاط',
        'bulk_score_update' => 'تعديل نقاط',
        'bulk_fv_raise'     => 'رفع المبلغ',
        'bulk_fv_reduction' => 'تخفيض المبلغ',
    ];

    protected $fillable = [
        'user_id', 'operation', 'description', 'affected_count',
        'reverted_at', 'reverted_by',
    ];

    protected $casts = [
        'reverted_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function revertedByUser()
    {
        return $this->belongsTo(User::class, 'reverted_by');
    }

    public function items()
    {
        return $this->hasMany(BulkRevertItem::class, 'session_id');
    }

    public function isReverted(): bool
    {
        return $this->reverted_at !== null;
    }

    /** الوصف بأسماء الحقول بالعربية — العمليات القديمة كُتبت بأسماء الأعمدة (field_visit_status_id…) */
    public function getDisplayDescriptionAttribute(): string
    {
        if ($this->operation !== 'bulk_update' || ! str_contains($this->description, ': ')) {
            return $this->description;
        }

        [$head, $list] = explode(': ', $this->description, 2);
        $labels = PendingChange::memberFieldLabels();

        return $head . ': ' . collect(preg_split('/\s*[،,]\s*/u', trim($list)))
            ->map(fn ($field) => $labels[$field] ?? $field)
            ->implode('، ');
    }
}
