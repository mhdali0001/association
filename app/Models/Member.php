<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Member extends Model
{
    /** المبلغ النهائي في SQL: المبلغ المقدر + مبلغ آخر جولة حقيقية (كما في getFinalAmountAttribute) — الليبلات لا تُحسب */
    public static function finalAmountSql(): string
    {
        $labels = FieldVisitStatus::labelIds();
        $real   = $labels ? ' AND (fv.field_visit_status_id IS NULL OR fv.field_visit_status_id NOT IN (' . implode(',', $labels) . '))' : '';

        return "(COALESCE(members.estimated_amount, 0) + COALESCE((SELECT fv.estimated_amount FROM field_visits fv WHERE fv.member_id = members.id{$real} ORDER BY fv.created_at DESC, fv.id DESC LIMIT 1), 0))";
    }

    protected $fillable = [
        'full_name', 'age', 'gender', 'mother_name', 'national_id',
        'verification_status_id', 'final_status_id', 'dossier_number', 'current_address', 'region_id', 'sector_id',
        'marital_status', 'disease_type', 'other_association', 'phone', 'phone2',
        'representative_id', 'data_entry_name', 'delegate', 'second_person', 'network', 'provider_status', 'job',
        'housing_status_id', 'dependents_count', 'illness_details',
        'special_cases', 'special_cases_description', 'score',
        'estimated_amount', 'payments_count', 'notes', 'sham_cash_account', 'association_id',
        'latitude', 'longitude',
    ];

    protected $casts = [
        'other_association' => 'boolean',
        'special_cases'     => 'boolean',
        // sham_cash_account is enum('done','manual') nullable — no cast needed
        'estimated_amount'  => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::saving(fn (Member $member) => $member->syncSectorFromRegion());
    }

    /**
     * «القطاع يتبع المنطقة»: منطقة مرتبطة بقطاع تحدد قطاع المستفيد دائماً.
     * منطقة بلا قطاع (أو بلا منطقة) يُختار قطاعها يدوياً؛ ومن انتقل إليها يُفرَّغ قطاعه القديم إلا إن اختير معها قطاع
     * — كما يفعل نموذج المستفيد في المتصفح. ما يعدّل المناطق باستعلام مباشر يستعمل syncSectorsFromRegions.
     */
    public function syncSectorFromRegion(): void
    {
        if (! $this->isDirty('region_id') && ! $this->isDirty('sector_id')) {
            return;
        }

        $regionSector = $this->region_id ? Region::whereKey($this->region_id)->value('sector_id') : null;
        if ($regionSector) {
            $this->sector_id = $regionSector;
        } elseif ($this->exists && $this->isDirty('region_id') && ! $this->isDirty('sector_id')) {
            $this->sector_id = null;
        }
    }

    /**
     * يفرض «القطاع يتبع المنطقة» على مستفيدين تغيّرت مناطقهم باستعلام مباشر (لا تمرّ عليه أحداث النموذج):
     * من منطقته مرتبطة بقطاع يأخذ قطاعها، ومن منطقته بلا قطاع يبقى كما هو.
     *
     * @return int عدد من تغيّر قطاعه
     */
    public static function syncSectorsFromRegions(array $memberIds): int
    {
        $changed = 0;
        foreach (array_chunk(array_values(array_unique($memberIds)), 1000) as $chunk) {
            $rows = static::query()
                ->join('regions', 'regions.id', '=', 'members.region_id')
                ->whereIn('members.id', $chunk)
                ->whereNotNull('regions.sector_id')
                ->where(fn ($q) => $q->whereNull('members.sector_id')->orWhereColumn('members.sector_id', '!=', 'regions.sector_id'))
                ->get(['members.id', 'regions.sector_id as region_sector_id']);

            foreach ($rows->groupBy('region_sector_id') as $sectorId => $group) {
                $changed += static::whereIn('id', $group->pluck('id'))->update(['sector_id' => $sectorId]);
            }
        }

        return $changed;
    }

    public function region()
    {
        return $this->belongsTo(Region::class);
    }

    public function sector()
    {
        return $this->belongsTo(Sector::class);
    }

    public function representative()
    {
        return $this->belongsTo(User::class, 'representative_id');
    }

    public function verificationStatus()
    {
        return $this->belongsTo(VerificationStatus::class, 'verification_status_id');
    }

    public function finalStatus()
    {
        return $this->belongsTo(FinalStatus::class, 'final_status_id');
    }

    public function housingStatus()
    {
        return $this->belongsTo(HousingStatus::class, 'housing_status_id');
    }

    public function scores()
    {
        return $this->hasOne(MemberScore::class);
    }

    public function paymentInfo()
    {
        return $this->hasOne(PaymentInfo::class);
    }

    public function paymentInfoAI()
    {
        return $this->hasOne(PaymentInfoAI::class);
    }

    public function paymentReview()
    {
        return $this->hasOne(PaymentReview::class);
    }

    public function association()
    {
        return $this->belongsTo(Association::class);
    }

    public function associations()
    {
        return $this->belongsToMany(Association::class, 'member_associations');
    }

    public function images()
    {
        return $this->hasMany(MemberImage::class)->latest();
    }

    /**
     * ملاحظات المستفيد (كيان Notes) — الاسم "caseNotes" لتفادي التعارض مع عمود members.notes النصّي.
     */
    public function caseNotes()
    {
        return $this->belongsToMany(Note::class, 'note_member')
            ->orderByDesc('notes.pinned')
            ->orderByDesc('notes.note_date')
            ->orderByDesc('notes.id');
    }

    /** الجولات الحقيقية — الليبلات (مثل «لازم زيارة») لا تُحسب جولة؛ هي في labelVisits */
    public function fieldVisits()
    {
        return $this->hasMany(\App\Models\FieldVisit::class)->withoutLabels()->latest();
    }

    public function latestFieldVisit()
    {
        return $this->hasOne(\App\Models\FieldVisit::class)->withoutLabels()->latest();
    }

    /** ليبلات الجولة (مثل «لازم زيارة»): تُعرض شارة بجانب المستفيد، لا جولة */
    public function labelVisits()
    {
        return $this->hasMany(\App\Models\FieldVisit::class)->labels()->latest();
    }

    public function paymentBatchEntries()
    {
        return $this->hasMany(PaymentBatchMember::class)->latest();
    }

    public function getFinalAmountAttribute(): float
    {
        $visitAmt = 0;
        if ($this->relationLoaded('fieldVisits')) {
            $visitAmt = $this->fieldVisits->first()?->estimated_amount ?? 0;
        } elseif ($this->relationLoaded('latestFieldVisit')) {
            $visitAmt = $this->latestFieldVisit?->estimated_amount ?? 0;
        } else {
            $visitAmt = $this->fieldVisits()->value('estimated_amount') ?? 0;
        }
        return (float)($this->estimated_amount ?? 0) + (float)$visitAmt;
    }
}
