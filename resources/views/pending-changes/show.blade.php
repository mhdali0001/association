@extends('layouts.app')

@section('title', 'تفاصيل الطلب — مسالك النور')
@section('max-width', 'max-w-4xl')

@section('breadcrumb')
    <a href="{{ route('pending-changes.index') }}" class="hover:text-amber-700 transition-colors">طلبات التعديل</a>
    <span class="text-gray-300 mx-1">/</span>
    <span class="text-gray-700">طلب #{{ $pendingChange->id }}</span>
@endsection

@section('content')

@php
    $payload   = $pendingChange->payload  ?? [];
    $original  = $pendingChange->original ?? [];
    $action    = $pendingChange->action;
    $modelType = $pendingChange->model_type;

    $actionColors = ['create' => 'emerald', 'update' => 'blue', 'delete' => 'red'];
    $ac = $actionColors[$action] ?? 'gray';

    // Dynamic field list & labels based on model type
    if ($modelType === 'donation') {
        $labels      = \App\Models\PendingChange::donationFieldLabels();
        $topFields   = array_keys($labels);
        $scoreFields = [];
        $paymentFields = [];
    } elseif ($modelType === 'member_image') {
        $labels      = \App\Models\PendingChange::memberImageFieldLabels();
        $topFields   = array_keys($labels);
        $scoreFields = [];
        $paymentFields = [];
    } elseif ($modelType === 'marital_status') {
        $labels      = \App\Models\PendingChange::maritalStatusFieldLabels();
        $topFields   = array_keys($labels);
        $scoreFields = [];
        $paymentFields = [];
    } elseif ($modelType === 'association') {
        $labels      = \App\Models\PendingChange::associationFieldLabels();
        $topFields   = array_keys($labels);
        $scoreFields = [];
        $paymentFields = [];
    } elseif ($modelType === 'verification_status') {
        $labels      = \App\Models\PendingChange::verificationStatusFieldLabels();
        $topFields   = array_keys($labels);
        $scoreFields = [];
        $paymentFields = [];
    } elseif ($modelType === 'field_visit') {
        $labels      = \App\Models\PendingChange::fieldVisitFieldLabels();
        $topFields   = array_keys($labels);
        $scoreFields = [];
        $paymentFields = [];
    } elseif ($modelType === 'region') {
        $labels      = \App\Models\PendingChange::regionFieldLabels();
        $topFields   = array_keys($labels);
        $scoreFields = [];
        $paymentFields = [];
    } elseif ($modelType === 'note') {
        $labels      = \App\Models\PendingChange::noteFieldLabels();
        $topFields   = array_keys($labels);
        $scoreFields = [];
        $paymentFields = [];
    } elseif ($modelType === 'note_attachment') {
        $labels      = ['note_label' => 'الملاحظة', 'file_name' => 'اسم الملف'];
        $topFields   = array_keys($labels);
        $scoreFields = [];
        $paymentFields = [];
    } else {
        $labels = \App\Models\PendingChange::memberFieldLabels();
        $topFields = [
            'full_name','age','gender','mother_name','national_id','verification_status_id',
            'final_status_id','dossier_number','current_address','region_id','sector_id',
            'marital_status','disease_type','phone','phone2','network','provider_status','job',
            'housing_status_id','dependents_count','payments_count','notes',
            'illness_details','special_cases','special_cases_description','sham_cash_account',
            'other_association','representative_id','delegate','second_person',
            'data_entry_name','association_id','score','estimated_amount',
        ];
        // طلب التعديل لا يغيّر عدد الدفعات (يُدار من صفحة الدفعات) — لا يُعرض كتغيير
        if ($pendingChange->action === 'update') {
            $topFields = array_values(array_diff($topFields, ['payments_count']));
        }
        $scoreFields   = ['work_score','housing_score','dependents_score','dependent_status_score','illness_score','special_cases_score'];
        $paymentFields = ['iban','barcode','data_entry_name'];
    }

    // Resolve member link
    $memberId = match($modelType) {
        'field_visit', 'donation', 'member_image' => $payload['member_id'] ?? ($original['member_id'] ?? null),
        default => $pendingChange->model_id,
    };
    $memberLink = ($memberId && in_array($modelType, ['member','field_visit','donation','member_image']))
        ? route('members.show', $memberId)
        : null;

    // Maps for ID → name resolution
    $fvsMap         = \App\Models\FieldVisitStatus::pluck('name', 'id')->toArray();
    $vsMap          = \App\Models\VerificationStatus::pluck('name', 'id')->toArray();
    $houseTypeMap   = \App\Models\HouseType::pluck('name', 'id')->toArray();
    $houseCondMap   = \App\Models\HouseCondition::pluck('name', 'id')->toArray();
    $regionMap      = \App\Models\Region::pluck('name', 'id')->toArray();
    $sectorMap      = \App\Models\Sector::pluck('name', 'id')->toArray();
    $finalStatusMap = \App\Models\FinalStatus::pluck('name', 'id')->toArray();
    $housingStatMap = \App\Models\HousingStatus::pluck('name', 'id')->toArray();

    // Helper: resolve any known ID field to its display name
    $resolveId = function($field, $value) use ($fvsMap, $vsMap, $houseTypeMap, $houseCondMap, $regionMap, $sectorMap, $finalStatusMap, $housingStatMap) {
        if ($field === 'field_visit_status_id')  return $fvsMap[$value]         ?? $value;
        if ($field === 'verification_status_id') return $vsMap[$value]          ?? $value;
        if ($field === 'house_type_id')          return $houseTypeMap[$value]   ?? $value;
        if ($field === 'house_condition_id')     return $houseCondMap[$value]   ?? $value;
        if ($field === 'region_id')              return $regionMap[$value]      ?? $value;
        if ($field === 'sector_id')              return $sectorMap[$value]      ?? $value;
        if ($field === 'final_status_id')        return $finalStatusMap[$value] ?? $value;
        if ($field === 'housing_status_id')      return $housingStatMap[$value] ?? $value;
        return $value;
    };
@endphp

{{-- Header card --}}
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden mb-6">
    <div class="bg-gradient-to-l from-amber-50 to-orange-50 border-b border-amber-100 px-6 py-4 flex items-center justify-between">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-amber-100 flex items-center justify-center">
                <svg class="w-5 h-5 text-amber-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                </svg>
            </div>
            <div>
                <h1 class="text-base font-bold text-amber-900">
                    طلب {{ $pendingChange->actionLabel() }} {{ $pendingChange->modelLabel() }}
                </h1>
                <p class="text-xs text-amber-500 mt-0.5">
                    مقدّم من: <span class="font-semibold">{{ $pendingChange->requester?->name }}</span>
                    — {{ $pendingChange->created_at->format('d/m/Y H:i') }}
                    ({{ $pendingChange->created_at->diffForHumans() }})
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2 flex-wrap justify-end">
            @if($memberLink)
                <a href="{{ $memberLink }}" target="_blank"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-sm font-bold bg-gray-100 text-gray-700 border border-gray-200 hover:bg-gray-200 transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                    </svg>
                    ملف العضو
                </a>
            @endif
            @if($pendingChange->isPending())
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-sm font-bold bg-amber-100 text-amber-700 border border-amber-200">
                <span class="w-2 h-2 bg-amber-500 rounded-full animate-pulse"></span>
                بانتظار المراجعة
            </span>
        @elseif($pendingChange->isApproved())
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-sm font-bold bg-emerald-100 text-emerald-700 border border-emerald-200">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                موافق عليه — {{ $pendingChange->reviewer?->name }}
            </span>
        @else
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-sm font-bold bg-red-100 text-red-600 border border-red-200">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                مرفوض — {{ $pendingChange->reviewer?->name }}
            </span>
        @endif
        </div>
    </div>

    {{-- Requester note (from user edit) --}}
    @if(!empty($pendingChange->payload['_requester_notes']))
        <div class="px-6 py-3 bg-amber-50 border-b border-amber-100 flex items-start gap-2">
            <svg class="w-4 h-4 text-amber-500 mt-0.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z"/>
            </svg>
            <p class="text-sm text-amber-800"><span class="font-semibold">ملاحظة مقدّم الطلب:</span> {{ $pendingChange->payload['_requester_notes'] }}</p>
        </div>
    @endif

    {{-- Reviewer notes --}}
    @if($pendingChange->reviewer_notes)
        <div class="px-6 py-3 bg-red-50 border-b border-red-100 flex items-start gap-2">
            <svg class="w-4 h-4 text-red-500 mt-0.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z"/>
            </svg>
            <p class="text-sm text-red-700"><span class="font-semibold">ملاحظة المراجع:</span> {{ $pendingChange->reviewer_notes }}</p>
        </div>
    @endif
</div>

{{-- BULK AMOUNT case --}}
@if($action === 'bulk_amount')
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden mb-6">
        <div class="flex items-center gap-2.5 bg-gradient-to-l from-violet-50 to-purple-50 border-b border-violet-100 px-6 py-3.5">
            <div class="w-7 h-7 rounded-lg bg-violet-100 flex items-center justify-center">
                <svg class="w-4 h-4 text-violet-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
            </div>
            <h2 class="text-sm font-bold text-violet-800">تعديل جماعي للمبلغ المقدر</h2>
        </div>
        <div class="p-5 grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div class="bg-violet-50 rounded-xl px-3 py-2.5 border border-violet-100">
                <p class="text-xs text-gray-400 mb-0.5">العملية</p>
                <p class="text-sm font-bold text-violet-700">
                    @php $opLabels = ['add' => 'إضافة', 'subtract' => 'طرح', 'set' => 'تعيين']; @endphp
                    {{ $opLabels[$payload['operation']] ?? $payload['operation'] }}
                </p>
            </div>
            <div class="bg-violet-50 rounded-xl px-3 py-2.5 border border-violet-100">
                <p class="text-xs text-gray-400 mb-0.5">المبلغ</p>
                <p class="text-sm font-bold text-violet-700">{{ number_format($payload['amount']) }} ل.س</p>
            </div>
            <div class="bg-violet-50 rounded-xl px-3 py-2.5 border border-violet-100">
                <p class="text-xs text-gray-400 mb-0.5">عدد الأعضاء</p>
                <p class="text-sm font-bold text-violet-700">{{ $payload['count'] ?? count($payload['member_ids'] ?? []) }}</p>
            </div>
        </div>
    </div>

{{-- BULK SCORE DEDUCTION case --}}
@elseif($action === 'bulk_score_deduction')
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden mb-6">
        <div class="flex items-center gap-2.5 bg-gradient-to-l from-red-50 to-orange-50 border-b border-red-100 px-6 py-3.5">
            <div class="w-7 h-7 rounded-lg bg-red-100 flex items-center justify-center">
                <svg class="w-4 h-4 text-red-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 12H4"/>
                </svg>
            </div>
            <h2 class="text-sm font-bold text-red-800">انقاص جماعي للنقاط</h2>
        </div>
        <div class="p-5 grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div class="bg-red-50 rounded-xl px-3 py-2.5 border border-red-100">
                <p class="text-xs text-gray-400 mb-0.5">مقدار الانقاص</p>
                <p class="text-sm font-bold text-red-700">{{ $payload['score_deduction'] ?? 0 }} نقطة</p>
                <p class="text-xs text-gray-400 mt-0.5">{{ \App\Services\BulkScoreAdjuster::isSetRequest($payload) ? 'تعيين: تصبح هذه قيمة الانقاص' : 'تُضاف إلى الانقاص الحالي' }}</p>
            </div>
            <div class="bg-red-50 rounded-xl px-3 py-2.5 border border-red-100">
                <p class="text-xs text-gray-400 mb-0.5">عدد الأعضاء</p>
                <p class="text-sm font-bold text-red-700">{{ $payload['count'] ?? count($payload['member_ids'] ?? []) }}</p>
            </div>
            @if(!empty($payload['score_deduction_reason']))
            <div class="bg-red-50 rounded-xl px-3 py-2.5 border border-red-100 sm:col-span-2">
                <p class="text-xs text-gray-400 mb-0.5">السبب</p>
                <p class="text-sm font-bold text-red-700">{{ $payload['score_deduction_reason'] }}</p>
            </div>
            @endif
        </div>
    </div>

{{-- BULK SCORE ADDITION case --}}
@elseif($action === 'bulk_score_addition')
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden mb-6">
        <div class="flex items-center gap-2.5 bg-gradient-to-l from-emerald-50 to-teal-50 border-b border-emerald-100 px-6 py-3.5">
            <div class="w-7 h-7 rounded-lg bg-emerald-100 flex items-center justify-center">
                <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                </svg>
            </div>
            <h2 class="text-sm font-bold text-emerald-800">إضافة جماعية للنقاط</h2>
        </div>
        <div class="p-5 grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div class="bg-emerald-50 rounded-xl px-3 py-2.5 border border-emerald-100">
                <p class="text-xs text-gray-400 mb-0.5">مقدار الإضافة</p>
                <p class="text-sm font-bold text-emerald-700">{{ $payload['score_addition'] ?? 0 }} نقطة</p>
                <p class="text-xs text-gray-400 mt-0.5">{{ \App\Services\BulkScoreAdjuster::isSetRequest($payload) ? 'تعيين: تصبح هذه قيمة الإضافة' : 'تُضاف إلى الإضافة الحالية' }}</p>
            </div>
            <div class="bg-emerald-50 rounded-xl px-3 py-2.5 border border-emerald-100">
                <p class="text-xs text-gray-400 mb-0.5">عدد الأعضاء</p>
                <p class="text-sm font-bold text-emerald-700">{{ $payload['count'] ?? count($payload['member_ids'] ?? []) }}</p>
            </div>
            @if(!empty($payload['score_addition_reason']))
            <div class="bg-emerald-50 rounded-xl px-3 py-2.5 border border-emerald-100 sm:col-span-2">
                <p class="text-xs text-gray-400 mb-0.5">السبب</p>
                <p class="text-sm font-bold text-emerald-700">{{ $payload['score_addition_reason'] }}</p>
            </div>
            @endif
        </div>
    </div>

{{-- DELETE case --}}
@elseif($action === 'delete')
    <div class="bg-red-50 border border-red-200 rounded-2xl p-6 mb-6">
        <div class="flex items-center gap-3 mb-4">
            <div class="w-9 h-9 bg-red-100 rounded-xl flex items-center justify-center">
                <svg class="w-5 h-5 text-red-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                </svg>
            </div>
            <h2 class="text-base font-bold text-red-800">طلب حذف {{ $pendingChange->modelLabel() }}</h2>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
            @foreach($topFields as $field)
                @if(isset($original[$field]))
                    @php $dispOrig = $resolveId($field, $original[$field]); @endphp
                    <div class="bg-white rounded-xl px-3 py-2.5 border border-red-100">
                        <p class="text-xs text-gray-400 mb-0.5">{{ $labels[$field] ?? $field }}</p>
                        <p class="text-sm font-semibold text-gray-800">
                            @if(is_bool($original[$field]))
                                {{ $original[$field] ? 'نعم' : 'لا' }}
                            @else
                                {{ $dispOrig ?: '—' }}
                            @endif
                        </p>
                    </div>
                @endif
            @endforeach
        </div>
    </div>

{{-- CREATE case --}}
@elseif($action === 'create')
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden mb-6">
        <div class="flex items-center gap-2.5 bg-gradient-to-l from-emerald-50 to-teal-50 border-b border-emerald-100 px-6 py-3.5">
            <div class="w-7 h-7 rounded-lg bg-emerald-100 flex items-center justify-center">
                <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                </svg>
            </div>
            <h2 class="text-sm font-bold text-emerald-800">بيانات {{ $pendingChange->modelLabel() }} الجديد</h2>
        </div>
        <div class="p-5 grid grid-cols-2 sm:grid-cols-3 gap-3">
            @foreach($topFields as $field)
                @if(isset($payload[$field]))
                    @php $dispVal = $resolveId($field, $payload[$field]); @endphp
                    <div class="bg-emerald-50/50 rounded-xl px-3 py-2.5 border border-emerald-100">
                        <p class="text-xs text-gray-400 mb-0.5">{{ $labels[$field] ?? $field }}</p>
                        <p class="text-sm font-semibold text-gray-800">
                            @if(is_bool($payload[$field]))
                                {{ $payload[$field] ? 'نعم' : 'لا' }}
                            @else
                                {{ $dispVal ?: '—' }}
                            @endif
                        </p>
                    </div>
                @endif
            @endforeach
        </div>
        @if($modelType === 'member_image' && !empty($payload['file_path']))
            <div class="border-t border-gray-100 p-5">
                <p class="text-xs font-bold text-gray-500 mb-3">معاينة الملف</p>
                @php $fileUrl = \Illuminate\Support\Facades\Storage::disk('public')->url($payload['file_path']); @endphp
                @if(str_starts_with($payload['mime_type'] ?? '', 'image/'))
                    <img src="{{ $fileUrl }}" alt="{{ $payload['file_name'] }}"
                         class="max-h-64 rounded-xl border border-gray-200 object-contain">
                @else
                    <a href="{{ $fileUrl }}" target="_blank"
                       class="inline-flex items-center gap-2 bg-gray-50 border border-gray-200 rounded-xl px-4 py-3 text-sm text-gray-700 hover:bg-gray-100 transition-colors">
                        <svg class="w-5 h-5 text-red-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                        </svg>
                        {{ $payload['file_name'] }} — فتح الملف
                    </a>
                @endif
            </div>
        @endif
        @if(in_array($modelType, ['note', 'note_attachment']) && !empty($payload['attachments']))
            <div class="border-t border-gray-100 p-5">
                <p class="text-xs font-bold text-gray-500 mb-3">الملفات المرفقة ({{ count($payload['attachments']) }})</p>
                <div class="space-y-2">
                    @foreach($payload['attachments'] as $att)
                        @php $attUrl = \Illuminate\Support\Facades\Storage::disk('public')->url($att['file_path'] ?? ''); @endphp
                        <a href="{{ $attUrl }}" target="_blank"
                           class="flex items-center gap-2 bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-100 transition-colors">
                            <svg class="w-5 h-5 text-emerald-500 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                            </svg>
                            <span class="truncate">{{ $att['file_name'] ?? 'ملف' }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
        @if(!empty($payload['scores']))
            <div class="border-t border-gray-100 p-5">
                <p class="text-xs font-bold text-gray-500 mb-3">النقاط</p>
                <div class="grid grid-cols-3 sm:grid-cols-6 gap-3">
                    @foreach($scoreFields as $sf)
                        <div class="bg-violet-50 rounded-xl px-3 py-2.5 text-center border border-violet-100">
                            <p class="text-xs text-gray-400 mb-1">{{ $labels['scores.'.$sf] ?? $sf }}</p>
                            <p class="text-lg font-black text-violet-700">{{ $payload['scores'][$sf] ?? 0 }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

{{-- UPDATE case — precise diff --}}
@elseif($action === 'update')
@php
    $changedFields   = [];
    $unchangedFields = [];
    // score & estimated_amount are server-computed on approve — not present in payload
    $skipTopFields = ['score', 'estimated_amount'];
    foreach ($topFields as $field) {
        if (in_array($field, $skipTopFields)) continue;
        $o = $original[$field] ?? null;
        $n = $payload[$field]  ?? null;
        // Loose equality handles int/string parity (47 == "47") but misses null vs 0/""/false
        if ($o != $n || ($o === null) !== ($n === null)) { $changedFields[] = $field; }
        elseif (isset($original[$field]) || isset($payload[$field])) { $unchangedFields[] = $field; }
    }
    $changedScores   = [];
    $unchangedScores = [];
    $hasScores = !empty($original['scores']) || !empty($payload['scores']);
    foreach ($scoreFields as $sf) {
        $o = $original['scores'][$sf] ?? null;
        $n = $payload['scores'][$sf]  ?? null;
        if ($o != $n || ($o === null) !== ($n === null)) { $changedScores[] = $sf; }
        elseif ($o !== null || $n !== null) { $unchangedScores[] = $sf; }
    }
    $changedPayments   = [];
    $unchangedPayments = [];
    $hasPayment = !empty($original['payment']) || !empty($payload['payment']);
    foreach ($paymentFields as $pf) {
        $o = $original['payment'][$pf] ?? null;
        $n = $payload['payment'][$pf]  ?? null;
        if ($o != $n || ($o === null) !== ($n === null)) { $changedPayments[] = $pf; }
        elseif ($o !== null || $n !== null) { $unchangedPayments[] = $pf; }
    }
    $totalChanged   = count($changedFields) + count($changedScores) + count($changedPayments);
    $totalUnchanged = count($unchangedFields) + count($unchangedScores) + count($unchangedPayments);
@endphp

<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden mb-6">
    {{-- Header --}}
    <div class="flex items-center justify-between bg-gradient-to-l from-blue-50 to-indigo-50 border-b border-blue-100 px-6 py-3.5">
        <div class="flex items-center gap-2.5">
            <div class="w-7 h-7 rounded-lg bg-blue-100 flex items-center justify-center">
                <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                </svg>
            </div>
            <h2 class="text-sm font-bold text-blue-800">التغييرات المقترحة</h2>
        </div>
        <div class="flex items-center gap-2">
            @if($totalChanged > 0)
                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-blue-600 text-white">
                    {{ $totalChanged }} {{ $totalChanged === 1 ? 'حقل تغيّر' : 'حقول تغيّرت' }}
                </span>
            @else
                <span class="text-xs text-gray-400">لا توجد تغييرات</span>
            @endif
            @if($totalUnchanged > 0)
                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-500">
                    {{ $totalUnchanged }} بدون تغيير
                </span>
            @endif
        </div>
    </div>

    @if($totalChanged === 0)
        <div class="p-8 text-center text-sm text-gray-400">لا توجد تغييرات مسجّلة في هذا الطلب</div>
    @else

    {{-- ── Changed top-level fields ── --}}
    @if(!empty($changedFields))
    <div class="p-5 space-y-2.5">
        @foreach($changedFields as $field)
            @php
                $oldVal    = $original[$field] ?? null;
                $newVal    = $payload[$field]  ?? null;
                $dispOld   = $resolveId($field, $oldVal);
                $dispNew   = $resolveId($field, $newVal);
            @endphp
            <div class="flex items-start gap-3 bg-blue-50 rounded-xl px-4 py-3 border border-blue-100">
                <span class="mt-1.5 w-2 h-2 rounded-full bg-blue-500 shrink-0"></span>
                <div class="flex-1 min-w-0">
                    <p class="text-xs font-bold text-blue-700 mb-1.5">{{ $labels[$field] ?? $field }}</p>
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="inline-block px-2.5 py-1 rounded-lg bg-red-100 text-red-700 text-sm line-through break-all">
                            @if(is_bool($oldVal)){{ $oldVal ? 'نعم' : 'لا' }}@elseif($dispOld !== null && $dispOld !== ''){{ $dispOld }}@else—@endif
                        </span>
                        <svg class="w-4 h-4 text-gray-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                        </svg>
                        <span class="inline-block px-2.5 py-1 rounded-lg bg-emerald-100 text-emerald-700 text-sm font-bold break-all">
                            @if(is_bool($newVal)){{ $newVal ? 'نعم' : 'لا' }}@elseif($dispNew !== null && $dispNew !== ''){{ $dispNew }}@else—@endif
                        </span>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    @endif

    {{-- ── Scores section (full breakdown) ── --}}
    @if($hasScores)
    <div class="px-5 pb-5 {{ !empty($changedFields) ? '' : 'pt-5' }}">
        <div class="bg-violet-50 rounded-xl border border-violet-200 overflow-hidden">
            <div class="flex items-center justify-between px-4 py-2.5 border-b border-violet-200 bg-violet-100/60">
                <p class="text-xs font-bold text-violet-800">النقاط</p>
                @if(!empty($changedScores))
                    <span class="text-xs font-bold text-violet-600">{{ count($changedScores) }} نقطة تغيّرت</span>
                @endif
            </div>
            <div class="p-3 grid grid-cols-2 sm:grid-cols-3 gap-2">
                @foreach($scoreFields as $sf)
                    @php
                        $oldScore    = $original['scores'][$sf] ?? null;
                        $newScore    = $payload['scores'][$sf]  ?? null;
                        $scoreChg    = $oldScore != $newScore;
                        if ($oldScore === null && $newScore === null) continue;
                    @endphp
                    <div class="rounded-xl px-3 py-2.5 {{ $scoreChg ? 'bg-white border-2 border-violet-400 shadow-sm' : 'bg-violet-50/70 border border-violet-100' }}">
                        <p class="text-xs text-gray-500 mb-1.5">{{ $labels['scores.'.$sf] ?? $sf }}</p>
                        @if($scoreChg)
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="text-sm font-bold text-red-500 line-through">{{ $oldScore ?? '—' }}</span>
                                <svg class="w-3 h-3 text-gray-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                                </svg>
                                <span class="text-base font-black text-emerald-600">{{ $newScore ?? '—' }}</span>
                            </div>
                        @else
                            <p class="text-sm font-semibold text-gray-600">{{ $oldScore ?? '—' }}</p>
                        @endif
                    </div>
                @endforeach
            </div>
            {{-- Total score + estimated amount rows --}}
            @php
                // Use nested scores.total_score (set by buildMemberPayload) not the flat member.score column
                $oldTotal     = $original['scores']['total_score'] ?? $original['score'] ?? null;
                $newTotal     = $payload['scores']['total_score']  ?? null;
                $totalChg     = $oldTotal != $newTotal;
                $oldEstimated = $original['estimated_amount'] ?? ($oldTotal !== null ? $oldTotal * 500 : null);
                $newEstimated = $newTotal !== null ? $newTotal * 500 : null;
                $estimatedChg = $oldEstimated != $newEstimated;
            @endphp
            @if($oldTotal !== null || $newTotal !== null)
            <div class="px-4 py-3 border-t border-violet-200 bg-violet-100/40 flex items-center justify-between">
                <p class="text-xs font-bold text-violet-800">مجموع النقاط</p>
                @if($totalChg)
                    <div class="flex items-center gap-2">
                        <span class="text-sm font-bold text-red-500 line-through">{{ $oldTotal ?? '—' }}</span>
                        <svg class="w-4 h-4 text-gray-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                        </svg>
                        <span class="text-xl font-black text-emerald-600">{{ $newTotal ?? '—' }}</span>
                        @if($oldTotal !== null && $newTotal !== null)
                            @php $diff = $newTotal - $oldTotal; @endphp
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-bold {{ $diff > 0 ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-600' }}">
                                {{ $diff > 0 ? '+' : '' }}{{ $diff }}
                            </span>
                        @endif
                    </div>
                @else
                    <span class="text-base font-black text-gray-700">{{ $oldTotal ?? '—' }}</span>
                @endif
            </div>
            @if($oldEstimated !== null || $newEstimated !== null)
            <div class="px-4 py-2.5 border-t border-violet-100 bg-violet-50/50 flex items-center justify-between">
                <p class="text-xs font-semibold text-violet-600">المبلغ المقدر</p>
                @if($estimatedChg)
                    <div class="flex items-center gap-2">
                        <span class="text-xs text-red-400 line-through">{{ $oldEstimated !== null ? number_format($oldEstimated) . ' ل.س' : '—' }}</span>
                        <svg class="w-3.5 h-3.5 text-gray-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                        </svg>
                        <span class="text-sm font-bold text-emerald-600">{{ $newEstimated !== null ? number_format($newEstimated) . ' ل.س' : '—' }}</span>
                    </div>
                @else
                    <span class="text-sm font-semibold text-gray-600">{{ $oldEstimated !== null ? number_format($oldEstimated) . ' ل.س' : '—' }}</span>
                @endif
            </div>
            @endif
            @endif
        </div>
    </div>
    @endif

    {{-- ── Payment section ── --}}
    @if($hasPayment && !empty($changedPayments))
    <div class="px-5 pb-5">
        <div class="bg-amber-50 rounded-xl border border-amber-200 overflow-hidden">
            <div class="px-4 py-2.5 border-b border-amber-200 bg-amber-100/60">
                <p class="text-xs font-bold text-amber-800">بيانات الدفع</p>
            </div>
            <div class="p-3 space-y-2">
                @foreach($changedPayments as $pf)
                    @php
                        $oldVal = $original['payment'][$pf] ?? null;
                        $newVal = $payload['payment'][$pf]  ?? null;
                    @endphp
                    <div class="bg-white rounded-xl px-3 py-2.5 border border-amber-100">
                        <p class="text-xs font-bold text-amber-700 mb-1.5">{{ $labels['payment.'.$pf] ?? $pf }}</p>
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="px-2 py-1 rounded bg-red-100 text-red-700 text-xs font-mono line-through break-all">{{ $oldVal ?: '—' }}</span>
                            <svg class="w-3.5 h-3.5 text-gray-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                            </svg>
                            <span class="px-2 py-1 rounded bg-emerald-100 text-emerald-700 text-xs font-bold font-mono break-all">{{ $newVal ?: '—' }}</span>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    @endif

    @endif {{-- end totalChanged > 0 --}}

    {{-- ── Unchanged fields (collapsible) ── --}}
    @if($totalUnchanged > 0)
    <div class="border-t border-gray-100">
        <button type="button"
                onclick="this.nextElementSibling.classList.toggle('hidden'); this.querySelector('.chev').classList.toggle('rotate-180')"
                class="w-full flex items-center justify-between px-5 py-3 text-xs font-semibold text-gray-400 hover:text-gray-600 hover:bg-gray-50 transition-colors">
            <span>الحقول غير المُعدَّلة ({{ $totalUnchanged }})</span>
            <svg class="chev w-4 h-4 transition-transform duration-200" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
            </svg>
        </button>
        <div class="hidden px-5 pb-5 grid grid-cols-2 sm:grid-cols-3 gap-2">
            @foreach($unchangedFields as $field)
                @php
                    $val     = $original[$field] ?? $payload[$field] ?? null;
                    $dispVal = $resolveId($field, $val);
                @endphp
                <div class="rounded-xl px-3 py-2.5 bg-gray-50 border border-gray-100">
                    <p class="text-xs text-gray-400 mb-0.5">{{ $labels[$field] ?? $field }}</p>
                    <p class="text-sm text-gray-600">
                        @if(is_bool($val)){{ $val ? 'نعم' : 'لا' }}@elseif($dispVal !== null && $dispVal !== ''){{ $dispVal }}@else—@endif
                    </p>
                </div>
            @endforeach
            @foreach($unchangedScores as $sf)
                @php $val = $original['scores'][$sf] ?? $payload['scores'][$sf] ?? null; @endphp
                <div class="rounded-xl px-3 py-2.5 bg-gray-50 border border-gray-100">
                    <p class="text-xs text-gray-400 mb-0.5">{{ $labels['scores.'.$sf] ?? $sf }}</p>
                    <p class="text-sm text-gray-600">{{ $val ?? '—' }}</p>
                </div>
            @endforeach
            @foreach($unchangedPayments as $pf)
                @php $val = $original['payment'][$pf] ?? $payload['payment'][$pf] ?? null; @endphp
                <div class="rounded-xl px-3 py-2.5 bg-gray-50 border border-gray-100">
                    <p class="text-xs text-gray-400 mb-0.5">{{ $labels['payment.'.$pf] ?? $pf }}</p>
                    <p class="text-sm text-gray-600 font-mono">{{ $val ?: '—' }}</p>
                </div>
            @endforeach
        </div>
    </div>
    @endif
</div>
@endif

{{-- Member Snapshots Table (bulk actions only) --}}
@if($memberSnapshots !== null)
@php
    $isBulkScore  = in_array($pendingChange->action, ['bulk_score_addition','bulk_score_deduction','bulk_score_equalize']);
    $isBulkUpdate = $pendingChange->action === 'bulk_update';
    $isBulkDelete = $pendingChange->action === 'bulk_delete';
    $fieldLabels  = \App\Models\PendingChange::memberFieldLabels();
@endphp
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden mb-6">
    <div class="flex items-center justify-between bg-gradient-to-l from-slate-50 to-gray-50 border-b border-gray-100 px-6 py-3.5">
        <div class="flex items-center gap-2.5">
            <div class="w-7 h-7 rounded-lg bg-slate-100 flex items-center justify-center">
                <svg class="w-4 h-4 text-slate-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
            </div>
            <h2 class="text-sm font-bold text-slate-800">الأشخاص المشمولون بالطلب</h2>
            <span class="text-xs text-slate-400">— {{ $memberSnapshots->total() }} شخص</span>
        </div>
        <span class="text-xs text-slate-400">صفحة {{ $memberSnapshots->currentPage() }} من {{ $memberSnapshots->lastPage() }}</span>
    </div>

    @if($memberSnapshots->isEmpty())
        <div class="px-6 py-8 text-center text-sm text-gray-400">لا توجد بيانات مخزنة لهذا الطلب</div>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="bg-gray-50 border-b border-gray-100 text-right">
                        <th class="px-4 py-3 text-xs font-semibold text-gray-500 whitespace-nowrap">#</th>
                        <th class="px-4 py-3 text-xs font-semibold text-gray-500 whitespace-nowrap">الاسم</th>
                        <th class="px-4 py-3 text-xs font-semibold text-gray-500 whitespace-nowrap">رقم الاضبارة</th>
                        @if($isBulkScore)
                            <th class="px-4 py-3 text-xs font-semibold text-gray-500 whitespace-nowrap">النقاط قبل</th>
                            <th class="px-4 py-3 text-xs font-semibold text-gray-500 whitespace-nowrap">النقاط بعد</th>
                            <th class="px-4 py-3 text-xs font-semibold text-gray-500 whitespace-nowrap">التغيير</th>
                        @elseif($isBulkUpdate)
                            @foreach(array_keys($memberSnapshots->first()->after ?? []) as $col)
                                <th class="px-4 py-3 text-xs font-semibold text-gray-500 whitespace-nowrap">{{ $fieldLabels[$col] ?? $col }} (قبل)</th>
                                <th class="px-4 py-3 text-xs font-semibold text-gray-500 whitespace-nowrap">{{ $fieldLabels[$col] ?? $col }} (بعد)</th>
                            @endforeach
                        @elseif($isBulkDelete)
                            <th class="px-4 py-3 text-xs font-semibold text-gray-500 whitespace-nowrap">النقاط</th>
                            <th class="px-4 py-3 text-xs font-semibold text-gray-500 whitespace-nowrap">الهاتف</th>
                        @endif
                        <th class="px-4 py-3 text-xs font-semibold text-gray-500 whitespace-nowrap">الملف</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach($memberSnapshots as $snap)
                    @php
                        $before = $snap->before ?? [];
                        $after  = $snap->after  ?? [];
                    @endphp
                    <tr class="hover:bg-gray-50/60 transition-colors">
                        <td class="px-4 py-3 text-xs text-gray-400">{{ $loop->iteration + ($memberSnapshots->currentPage() - 1) * $memberSnapshots->perPage() }}</td>
                        <td class="px-4 py-3 font-medium text-gray-800 whitespace-nowrap">{{ $snap->full_name }}</td>
                        <td class="px-4 py-3 text-gray-500 text-xs font-mono">{{ $snap->dossier_number ?: '—' }}</td>

                        @if($isBulkScore)
                            @php
                                $scoreBefore = $before['score'] ?? null;
                                $scoreAfter  = $after['score']  ?? null;
                                $diff        = $scoreAfter !== null && $scoreBefore !== null ? ($scoreAfter - $scoreBefore) : null;
                            @endphp
                            <td class="px-4 py-3 text-center">
                                <span class="font-semibold text-gray-700">{{ $scoreBefore ?? '—' }}</span>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span class="font-semibold {{ $scoreAfter > $scoreBefore ? 'text-emerald-700' : ($scoreAfter < $scoreBefore ? 'text-red-600' : 'text-gray-700') }}">
                                    {{ $scoreAfter ?? '—' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-center">
                                @if($diff !== null && $diff !== 0)
                                    <span class="inline-flex items-center gap-1 text-xs font-bold px-2 py-0.5 rounded-full
                                        {{ $diff > 0 ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-600' }}">
                                        {{ $diff > 0 ? '+' : '' }}{{ $diff }}
                                    </span>
                                @elseif($diff === 0)
                                    <span class="text-xs text-gray-400">بدون تغيير</span>
                                @else
                                    <span class="text-xs text-gray-300">—</span>
                                @endif
                            </td>

                        @elseif($isBulkUpdate)
                            @foreach(array_keys($after) as $col)
                                <td class="px-4 py-3 text-sm text-red-500 line-through">{{ $before[$col] ?? '—' }}</td>
                                <td class="px-4 py-3 text-sm font-semibold text-emerald-700">{{ $after[$col] ?? '—' }}</td>
                            @endforeach

                        @elseif($isBulkDelete)
                            <td class="px-4 py-3 text-center text-sm font-semibold text-gray-700">{{ $before['score'] ?? '—' }}</td>
                            <td class="px-4 py-3 text-sm text-gray-500">{{ $before['phone'] ?? '—' }}</td>
                        @endif

                        <td class="px-4 py-3">
                            @if($snap->member_id)
                                <a href="{{ route('members.show', $snap->member_id) }}" target="_blank"
                                   class="inline-flex items-center gap-1 text-xs font-bold text-indigo-600 hover:text-indigo-800 transition-colors">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                                    </svg>
                                    ملف
                                </a>
                            @else
                                <span class="text-xs text-gray-300">محذوف</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if($memberSnapshots->hasPages())
            <div class="px-6 py-3 border-t border-gray-100 flex items-center justify-between">
                <span class="text-xs text-gray-400">
                    عرض {{ $memberSnapshots->firstItem() }}–{{ $memberSnapshots->lastItem() }} من {{ $memberSnapshots->total() }}
                </span>
                <div class="flex items-center gap-1">
                    @if($memberSnapshots->onFirstPage())
                        <span class="px-3 py-1.5 text-xs text-gray-300 border border-gray-100 rounded-lg">السابق</span>
                    @else
                        <a href="{{ $memberSnapshots->previousPageUrl() }}" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors">السابق</a>
                    @endif
                    @if($memberSnapshots->hasMorePages())
                        <a href="{{ $memberSnapshots->nextPageUrl() }}" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors">التالي</a>
                    @else
                        <span class="px-3 py-1.5 text-xs text-gray-300 border border-gray-100 rounded-lg">التالي</span>
                    @endif
                </div>
            </div>
        @endif
    @endif
</div>
@endif

{{-- Actions (admin only, pending only) --}}
@if($pendingChange->isPending())
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
        <h2 class="text-sm font-bold text-gray-700 mb-4">قرار المراجعة</h2>
        <div class="flex flex-col sm:flex-row gap-3 mb-4">

            {{-- Approve as-is --}}
            <form action="{{ route('pending-changes.approve', $pendingChange) }}" method="POST"
                  onsubmit="return confirm('الموافقة وتطبيق التعديل كما هو؟')"
                  class="flex-1">
                @csrf
                <button type="submit"
                        class="w-full flex items-center justify-center gap-2 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold px-6 py-3 rounded-xl transition-colors shadow-sm">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                    </svg>
                    موافقة وتطبيق
                </button>
            </form>

            {{-- Approve with edit toggle --}}
            @if($action !== 'delete' && !in_array($action, ['bulk_amount','bulk_delete','bulk_update','bulk_score_deduction','bulk_score_addition']))
            <button type="button" onclick="toggleEditPanel()"
                    class="flex-1 flex items-center justify-center gap-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold px-6 py-3 rounded-xl transition-colors shadow-sm">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                </svg>
                تعديل والموافقة
            </button>
            @endif

            {{-- Reject --}}
            <form action="{{ route('pending-changes.reject', $pendingChange) }}" method="POST" class="flex-1">
                @csrf
                <div class="flex gap-2">
                    <input type="text" name="reviewer_notes" placeholder="سبب الرفض..."
                           class="flex-1 text-sm border border-gray-200 rounded-xl px-3 py-3 bg-gray-50 focus:outline-none focus:ring-2 focus:ring-red-300 transition">
                    <button type="submit"
                            class="flex items-center gap-2 bg-red-500 hover:bg-red-600 text-white text-sm font-bold px-5 py-3 rounded-xl transition-colors shadow-sm shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                        رفض
                    </button>
                </div>
            </form>

        </div>

        {{-- Edit & Approve panel --}}
        @if($action !== 'delete' && !in_array($action, ['bulk_amount','bulk_delete','bulk_update','bulk_score_deduction','bulk_score_addition']))
        <div id="edit-panel" class="hidden border-t border-blue-100 pt-5 mt-2">
            <div class="flex items-center gap-2 mb-4">
                <div class="w-7 h-7 bg-blue-100 rounded-lg flex items-center justify-center">
                    <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                    </svg>
                </div>
                <h3 class="text-sm font-bold text-blue-800">تعديل البيانات قبل الموافقة</h3>
                <span class="text-xs text-blue-400">— اترك الحقل فارغاً للإبقاء على القيمة الأصلية</span>
            </div>

            <form action="{{ route('pending-changes.approve-edit', $pendingChange) }}" method="POST">
                @csrf

                @php
                    $editPayload = $pendingChange->payload ?? [];
                @endphp

                {{-- Field visit fields --}}
                @if($modelType === 'field_visit')
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">حالة الجولة</label>
                            <select name="payload[field_visit_status_id]"
                                    class="w-full border border-gray-200 rounded-xl px-3 py-2.5 text-sm focus:ring-2 focus:ring-blue-400 bg-gray-50">
                                <option value="">— اختر الحالة —</option>
                                @foreach(\App\Models\FieldVisitStatus::orderBy('name')->get() as $fvs)
                                    <option value="{{ $fvs->id }}" {{ ($editPayload['field_visit_status_id'] ?? '') == $fvs->id ? 'selected' : '' }}>
                                        {{ $fvs->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">نوع البيت</label>
                            <select name="payload[house_type_id]"
                                    class="w-full border border-gray-200 rounded-xl px-3 py-2.5 text-sm focus:ring-2 focus:ring-blue-400 bg-gray-50">
                                <option value="">— اختر النوع —</option>
                                @foreach(\App\Models\HouseType::active()->orderBy('name')->get() as $ht)
                                    <option value="{{ $ht->id }}" {{ ($editPayload['house_type_id'] ?? '') == $ht->id ? 'selected' : '' }}>
                                        {{ $ht->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">حالة البيت</label>
                            <select name="payload[house_condition_id]"
                                    class="w-full border border-gray-200 rounded-xl px-3 py-2.5 text-sm focus:ring-2 focus:ring-blue-400 bg-gray-50">
                                <option value="">— اختر الحالة —</option>
                                @foreach(\App\Models\HouseCondition::active()->orderBy('name')->get() as $hc)
                                    <option value="{{ $hc->id }}" {{ ($editPayload['house_condition_id'] ?? '') == $hc->id ? 'selected' : '' }}>
                                        {{ $hc->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">تاريخ الزيارة</label>
                            <input type="date" name="payload[visit_date]" value="{{ $editPayload['visit_date'] ?? '' }}"
                                   class="w-full border border-gray-200 rounded-xl px-3 py-2.5 text-sm focus:ring-2 focus:ring-blue-400 bg-gray-50">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">اسم الزائر</label>
                            <input type="text" name="payload[visitor]" value="{{ $editPayload['visitor'] ?? '' }}"
                                   class="w-full border border-gray-200 rounded-xl px-3 py-2.5 text-sm focus:ring-2 focus:ring-blue-400 bg-gray-50">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">المبلغ المقدر (ل.س)</label>
                            <input type="number" name="payload[estimated_amount]" value="{{ $editPayload['estimated_amount'] ?? '' }}" step="0.01"
                                   class="w-full border border-gray-200 rounded-xl px-3 py-2.5 text-sm focus:ring-2 focus:ring-blue-400 bg-gray-50">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">سبب المبلغ</label>
                            <input type="text" name="payload[amount_reason]" value="{{ $editPayload['amount_reason'] ?? '' }}"
                                   class="w-full border border-gray-200 rounded-xl px-3 py-2.5 text-sm focus:ring-2 focus:ring-blue-400 bg-gray-50">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">ملاحظات</label>
                            <textarea name="payload[notes]" rows="2"
                                      class="w-full border border-gray-200 rounded-xl px-3 py-2.5 text-sm focus:ring-2 focus:ring-blue-400 bg-gray-50 resize-none">{{ $editPayload['notes'] ?? '' }}</textarea>
                        </div>
                        <div class="flex items-center gap-4 pt-1">
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="hidden" name="payload[has_video]" value="0">
                                <input type="checkbox" name="payload[has_video]" value="1"
                                       {{ !empty($editPayload['has_video']) ? 'checked' : '' }}
                                       class="w-4 h-4 text-rose-600 border-gray-300 rounded focus:ring-rose-400">
                                <span class="text-xs font-bold text-gray-600">يوجد فيديو</span>
                            </label>
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="hidden" name="payload[has_special_case]" value="0">
                                <input type="checkbox" name="payload[has_special_case]" value="1"
                                       {{ !empty($editPayload['has_special_case']) ? 'checked' : '' }}
                                       class="w-4 h-4 text-orange-600 border-gray-300 rounded focus:ring-orange-400">
                                <span class="text-xs font-bold text-gray-600">حالة خاصة</span>
                            </label>
                        </div>
                    </div>

                {{-- Donation fields --}}
                @elseif($modelType === 'donation')
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">المبلغ (ل.س)</label>
                            <input type="number" name="payload[amount]" value="{{ $editPayload['amount'] ?? '' }}" min="0"
                                   class="w-full border border-gray-200 rounded-xl px-3 py-2.5 text-sm focus:ring-2 focus:ring-blue-400 bg-gray-50">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">شهر التبرع</label>
                            <input type="month" name="payload[donation_month]" value="{{ $editPayload['donation_month'] ?? '' }}"
                                   class="w-full border border-gray-200 rounded-xl px-3 py-2.5 text-sm focus:ring-2 focus:ring-blue-400 bg-gray-50">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">ملاحظات</label>
                            <textarea name="payload[notes]" rows="2"
                                      class="w-full border border-gray-200 rounded-xl px-3 py-2.5 text-sm focus:ring-2 focus:ring-blue-400 bg-gray-50 resize-none">{{ $editPayload['notes'] ?? '' }}</textarea>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">رقم المرجع</label>
                            <input type="text" name="payload[reference_number]" value="{{ $editPayload['reference_number'] ?? '' }}"
                                   class="w-full border border-gray-200 rounded-xl px-3 py-2.5 text-sm focus:ring-2 focus:ring-blue-400 bg-gray-50">
                        </div>
                    </div>

                {{-- Marital status / Association / Verification status --}}
                @elseif(in_array($modelType, ['marital_status','association','verification_status','region']))
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">الاسم</label>
                            <input type="text" name="payload[name]" value="{{ $editPayload['name'] ?? '' }}"
                                   class="w-full border border-gray-200 rounded-xl px-3 py-2.5 text-sm focus:ring-2 focus:ring-blue-400 bg-gray-50">
                        </div>
                        @if($modelType === 'verification_status')
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">اللون</label>
                            <input type="color" name="payload[color]" value="{{ $editPayload['color'] ?? '#6366f1' }}"
                                   class="h-11 w-24 border border-gray-200 rounded-xl cursor-pointer p-1">
                        </div>
                        @endif
                    </div>

                {{-- Member fields (all fields) --}}
                @elseif($modelType === 'member')
                @php
                    $verificationStatuses = \App\Models\VerificationStatus::active()->orderBy('name')->get();
                    $maritalStatusList    = \App\Models\MaritalStatus::active()->orderBy('id')->get();
                    $associationList      = \App\Models\Association::active()->orderBy('name')->get();
                    $representativeList   = \App\Models\User::orderBy('name')->get();
                    $housingStatusList    = \App\Models\HousingStatus::active()->orderBy('name')->get();
                    $inp = 'w-full border border-gray-200 rounded-xl px-3 py-2.5 text-sm focus:ring-2 focus:ring-blue-400 bg-gray-50';
                @endphp

                {{-- Section: البيانات الشخصية --}}
                <p class="text-xs font-bold text-blue-600 uppercase tracking-wider mb-2">البيانات الشخصية</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 mb-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">الاسم الكامل</label>
                        <input type="text" name="payload[full_name]" value="{{ $editPayload['full_name'] ?? '' }}" class="{{ $inp }}">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">اسم الأم</label>
                        <input type="text" name="payload[mother_name]" value="{{ $editPayload['mother_name'] ?? '' }}" class="{{ $inp }}">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">رقم الهوية</label>
                        <input type="text" name="payload[national_id]" value="{{ $editPayload['national_id'] ?? '' }}" class="{{ $inp }}">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">العمر</label>
                        <input type="number" name="payload[age]" value="{{ $editPayload['age'] ?? '' }}" min="0" class="{{ $inp }}">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">الجنس</label>
                        <select name="payload[gender]" class="{{ $inp }}">
                            <option value="">— اختر —</option>
                            <option value="ذكر" {{ ($editPayload['gender'] ?? '') === 'ذكر' ? 'selected' : '' }}>ذكر</option>
                            <option value="أنثى" {{ ($editPayload['gender'] ?? '') === 'أنثى' ? 'selected' : '' }}>أنثى</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">الحالة الاجتماعية</label>
                        <select name="payload[marital_status]" class="{{ $inp }}">
                            <option value="">— اختر —</option>
                            @foreach($maritalStatusList as $ms)
                                <option value="{{ $ms->name }}" {{ ($editPayload['marital_status'] ?? '') === $ms->name ? 'selected' : '' }}>{{ $ms->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">الهاتف</label>
                        <input type="text" name="payload[phone]" value="{{ $editPayload['phone'] ?? '' }}" class="{{ $inp }}">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">الهاتف الثاني</label>
                        <input type="text" name="payload[phone2]" value="{{ $editPayload['phone2'] ?? '' }}" class="{{ $inp }}">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">رقم الاضبارة</label>
                        <input type="text" name="payload[dossier_number]" value="{{ $editPayload['dossier_number'] ?? '' }}" class="{{ $inp }}">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">العنوان الحالي</label>
                        <input type="text" name="payload[current_address]" value="{{ $editPayload['current_address'] ?? '' }}" class="{{ $inp }}">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">حالة التحقق</label>
                        <select name="payload[verification_status_id]" class="{{ $inp }}">
                            <option value="">— اختر —</option>
                            @foreach($verificationStatuses as $vs)
                                <option value="{{ $vs->id }}" {{ ($editPayload['verification_status_id'] ?? '') == $vs->id ? 'selected' : '' }}>{{ $vs->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">المندوب</label>
                        <input type="text" name="payload[delegate]" value="{{ $editPayload['delegate'] ?? '' }}" class="{{ $inp }}">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">الممثل المسؤول</label>
                        <select name="payload[representative_id]" class="{{ $inp }}">
                            <option value="">— اختر —</option>
                            @foreach($representativeList as $rep)
                                <option value="{{ $rep->id }}" {{ ($editPayload['representative_id'] ?? '') == $rep->id ? 'selected' : '' }}>{{ $rep->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">الجمعية</label>
                        <select name="payload[association_id]" class="{{ $inp }}">
                            <option value="">— اختر —</option>
                            @foreach($associationList as $assoc)
                                <option value="{{ $assoc->id }}" {{ ($editPayload['association_id'] ?? '') == $assoc->id ? 'selected' : '' }}>{{ $assoc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                {{-- Section: الوضع المعيشي --}}
                <p class="text-xs font-bold text-blue-600 uppercase tracking-wider mb-2">الوضع المعيشي</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 mb-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">العمل</label>
                        <input type="text" name="payload[job]" value="{{ $editPayload['job'] ?? '' }}" class="{{ $inp }}">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">وضع السكن</label>
                        <select name="payload[housing_status]" class="{{ $inp }}">
                            <option value="">— اختر —</option>
                            @foreach($housingStatusList as $hs)
                                <option value="{{ $hs->name }}" {{ ($editPayload['housing_status'] ?? '') === $hs->name ? 'selected' : '' }}>{{ $hs->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">الشبكة</label>
                        <input type="text" name="payload[network]" value="{{ $editPayload['network'] ?? '' }}" class="{{ $inp }}">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">حالة المعيل</label>
                        <input type="text" name="payload[provider_status]" value="{{ $editPayload['provider_status'] ?? '' }}" class="{{ $inp }}">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">عدد المعالين</label>
                        <input type="number" name="payload[dependents_count]" value="{{ $editPayload['dependents_count'] ?? '' }}" min="0" class="{{ $inp }}">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">المبلغ المقدر (ل.س)</label>
                        <input type="number" name="payload[estimated_amount]" value="{{ $editPayload['estimated_amount'] ?? '' }}" step="0.01" class="{{ $inp }}">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">
                            حساب شام كاش
                            @if(auth()->user()?->role !== 'admin')
                                <span class="mr-1 text-xs font-normal text-amber-600 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">للمسؤول فقط</span>
                            @endif
                        </label>
                        @if(auth()->user()?->role === 'admin')
                            <select name="payload[sham_cash_account]" class="{{ $inp }}">
                                <option value="">— لا يوجد —</option>
                                <option value="done" {{ ($editPayload['sham_cash_account'] ?? '') === 'done' ? 'selected' : '' }}>تم</option>
                                <option value="manual" {{ ($editPayload['sham_cash_account'] ?? '') === 'manual' ? 'selected' : '' }}>يدوي</option>
                            </select>
                        @else
                            <input type="hidden" name="payload[sham_cash_account]" value="{{ $editPayload['sham_cash_account'] ?? '' }}">
                            <div class="px-3 py-2 rounded-xl border border-gray-200 bg-gray-50 text-sm text-gray-500 inline-flex items-center gap-2 cursor-not-allowed">
                                <svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                                </svg>
                                {{ ['done' => 'تم', 'manual' => 'يدوي'][$editPayload['sham_cash_account'] ?? ''] ?? 'لا يوجد' }}
                            </div>
                        @endif
                    </div>
                    <div class="flex items-center gap-4 pt-5">
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input type="hidden" name="payload[other_association]" value="0">
                            <input type="checkbox" name="payload[other_association]" value="1"
                                   {{ !empty($editPayload['other_association']) ? 'checked' : '' }}
                                   class="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-400">
                            <span class="text-xs font-bold text-gray-600">جمعية أخرى</span>
                        </label>
                    </div>
                </div>

                {{-- Section: الحالة الصحية --}}
                <p class="text-xs font-bold text-blue-600 uppercase tracking-wider mb-2">الحالة الصحية</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">نوع المرض</label>
                        <input type="text" name="payload[disease_type]" value="{{ $editPayload['disease_type'] ?? '' }}" class="{{ $inp }}">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">وصف الحالة الخاصة</label>
                        <input type="text" name="payload[special_cases_description]" value="{{ $editPayload['special_cases_description'] ?? '' }}" class="{{ $inp }}">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold text-gray-500 mb-1">تفاصيل المرض</label>
                        <textarea name="payload[illness_details]" rows="2"
                                  class="{{ $inp }} resize-none">{{ $editPayload['illness_details'] ?? '' }}</textarea>
                    </div>
                    <div class="flex items-center gap-4">
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input type="hidden" name="payload[special_cases]" value="0">
                            <input type="checkbox" name="payload[special_cases]" value="1"
                                   {{ !empty($editPayload['special_cases']) ? 'checked' : '' }}
                                   class="w-4 h-4 text-orange-600 border-gray-300 rounded focus:ring-orange-400">
                            <span class="text-xs font-bold text-gray-600">حالة خاصة</span>
                        </label>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold text-gray-500 mb-1">ملاحظة</label>
                        <textarea name="payload[notes]" rows="2"
                                  class="{{ $inp }} resize-none">{{ $editPayload['notes'] ?? '' }}</textarea>
                    </div>
                </div>

                {{-- Section: النقاط --}}
                @if(!empty($editPayload['scores']))
                <p class="text-xs font-bold text-blue-600 uppercase tracking-wider mb-2">النقاط</p>
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 mb-3">
                    @foreach(['work_score' => 'نقاط العمل','housing_score' => 'نقاط السكن','dependents_score' => 'نقاط الأفراد','dependent_status_score' => 'نقاط المعيل','illness_score' => 'نقاط المرض','special_cases_score' => 'نقاط الخاصة'] as $sf => $slbl)
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">{{ $slbl }}</label>
                        <input type="number" name="payload[scores][{{ $sf }}]" value="{{ $editPayload['scores'][$sf] ?? 0 }}" min="0" step="0.5" class="{{ $inp }}">
                    </div>
                    @endforeach
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4 p-3 bg-emerald-50 border border-emerald-200 rounded-xl">
                    <div>
                        <label class="block text-xs font-bold text-emerald-700 mb-1">إضافة النقاط</label>
                        <input type="number" name="payload[scores][score_addition]" value="{{ $editPayload['scores']['score_addition'] ?? 0 }}" min="0"
                               class="w-full border border-emerald-200 rounded-xl px-3 py-2.5 text-sm focus:ring-2 focus:ring-emerald-400 bg-white text-emerald-700 font-bold text-center">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-emerald-700 mb-1">سبب الإضافة</label>
                        <input type="text" name="payload[scores][score_addition_reason]" value="{{ $editPayload['scores']['score_addition_reason'] ?? '' }}"
                               placeholder="سبب إضافة النقاط..."
                               class="w-full border border-emerald-200 rounded-xl px-3 py-2.5 text-sm focus:ring-2 focus:ring-emerald-400 bg-white">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4 p-3 bg-red-50 border border-red-200 rounded-xl">
                    <div>
                        <label class="block text-xs font-bold text-red-600 mb-1">انقاص النقاط</label>
                        <input type="number" name="payload[scores][score_deduction]" value="{{ $editPayload['scores']['score_deduction'] ?? 0 }}" min="0"
                               class="w-full border border-red-200 rounded-xl px-3 py-2.5 text-sm focus:ring-2 focus:ring-red-400 bg-white text-red-700 font-bold text-center">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-red-600 mb-1">سبب الانقاص</label>
                        <input type="text" name="payload[scores][score_deduction_reason]" value="{{ $editPayload['scores']['score_deduction_reason'] ?? '' }}"
                               placeholder="سبب انقاص النقاط..."
                               class="w-full border border-red-200 rounded-xl px-3 py-2.5 text-sm focus:ring-2 focus:ring-red-400 bg-white">
                    </div>
                </div>
                @endif

                {{-- Section: بيانات الدفع --}}
                @if(!empty($editPayload['payment']))
                <p class="text-xs font-bold text-blue-600 uppercase tracking-wider mb-2">بيانات الدفع</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">اسم المستلم</label>
                        <input type="text" name="payload[payment][recipient_name]" value="{{ $editPayload['payment']['recipient_name'] ?? '' }}" class="{{ $inp }}">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">اسم مدخل البيانات</label>
                        <input type="text" name="payload[payment][data_entry_name]" value="{{ $editPayload['payment']['data_entry_name'] ?? '' }}" class="{{ $inp }}">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">رقم الآيبان</label>
                        <input type="text" name="payload[payment][iban]" value="{{ $editPayload['payment']['iban'] ?? '' }}" class="{{ $inp }}" dir="ltr">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">الباركود</label>
                        <input type="text" name="payload[payment][barcode]" value="{{ $editPayload['payment']['barcode'] ?? '' }}" class="{{ $inp }}" dir="ltr">
                    </div>
                </div>
                @endif
                @endif

                <div class="flex gap-3 items-end">
                    <div class="flex-1">
                        <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">ملاحظة المراجع (اختياري)</label>
                        <input type="text" name="reviewer_notes" placeholder="ملاحظة على التعديلات..."
                               class="w-full border border-gray-200 rounded-xl px-3 py-2.5 text-sm focus:ring-2 focus:ring-blue-400 bg-gray-50">
                    </div>
                    <button type="submit"
                            onclick="return confirm('تطبيق الطلب مع التعديلات؟')"
                            class="flex items-center gap-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold px-6 py-2.5 rounded-xl transition-colors shadow-sm shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                        </svg>
                        تأكيد الموافقة مع التعديل
                    </button>
                </div>
            </form>
        </div>
        @endif

    </div>
@endif

{{-- Revoke action (admin only, approved only) --}}
@if($pendingChange->isApproved())
    <div class="bg-white rounded-2xl border border-red-100 shadow-sm p-6">
        <h2 class="text-sm font-bold text-gray-700 mb-3">إعادة رفض الطلب</h2>
        @if($pendingChange->canUndo())
        <p class="text-xs text-gray-400 mb-4">سيُعاد تصنيف الطلب إلى "مرفوض" وتُعاد التغييرات التي طبّقها — ويبقى كما هو ما تغيّر بعد الموافقة.</p>
        @else
        <p class="text-xs text-gray-400 mb-4">سيُعاد تصنيف الطلب إلى "مرفوض" — لن يتم التراجع عن التغييرات المُطبَّقة تلقائياً.</p>
        @endif
        <form action="{{ route('pending-changes.revoke', $pendingChange) }}" method="POST"
              onsubmit="return confirm('إعادة رفض هذا الطلب الموافق عليه؟')">
            @csrf
            <div class="flex gap-2">
                <input type="text" name="reviewer_notes" placeholder="سبب إعادة الرفض..."
                       class="flex-1 text-sm border border-gray-200 rounded-xl px-3 py-2.5 bg-gray-50 focus:outline-none focus:ring-2 focus:ring-red-300 transition">
                <button type="submit"
                        class="flex items-center gap-2 bg-red-500 hover:bg-red-600 text-white text-sm font-bold px-5 py-2.5 rounded-xl transition-colors shadow-sm shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                    إعادة رفض
                </button>
            </div>
        </form>
    </div>
@endif

{{-- Reopen action (admin only, rejected only, and not previously applied) --}}
@if($pendingChange->isRejected())
    <div class="bg-white rounded-2xl border border-amber-100 shadow-sm p-6">
        <h2 class="text-sm font-bold text-gray-700 mb-3">إعادة فتح الطلب</h2>
        <p class="text-xs text-gray-400 mb-4">سيُعاد الطلب إلى حالة "بانتظار المراجعة" ويمكن الموافقة عليه أو رفضه مجدداً.</p>
        <form action="{{ route('pending-changes.reopen', $pendingChange) }}" method="POST"
              onsubmit="return confirm('إعادة فتح هذا الطلب المرفوض؟')">
            @csrf
            <button type="submit"
                    class="flex items-center gap-2 bg-amber-500 hover:bg-amber-600 text-white text-sm font-bold px-6 py-3 rounded-xl transition-colors shadow-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                </svg>
                إعادة فتح الطلب
            </button>
        </form>
    </div>
@endif

<script>
function toggleEditPanel() {
    const panel = document.getElementById('edit-panel');
    panel.classList.toggle('hidden');
    panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}
</script>

@endsection
