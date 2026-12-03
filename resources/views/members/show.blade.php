@extends('layouts.app')

@section('title', $member->full_name . ' — مسالك النور')
@section('max-width', 'max-w-5xl')

@section('breadcrumb')
    <a href="{{ route('members.index') }}" class="hover:text-emerald-700 transition-colors">الأعضاء</a>
    <span class="text-gray-300 mx-1">/</span>
    <span class="text-gray-700">{{ $member->full_name }}</span>
@endsection

@section('content')

{{-- ── Hero header ── --}}
<div class="relative bg-gradient-to-l from-emerald-600 via-emerald-500 to-teal-500 rounded-3xl p-5 sm:p-6 mb-6 overflow-hidden shadow-lg">
    {{-- Background decoration --}}
    <div class="absolute inset-0 opacity-10">
        <div class="absolute -top-6 -left-6 w-40 h-40 bg-white rounded-full"></div>
        <div class="absolute -bottom-10 left-20 w-56 h-56 bg-white rounded-full"></div>
        <div class="absolute top-4 right-10 w-20 h-20 bg-white rounded-full"></div>
    </div>

    <div class="relative flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        {{-- Info row --}}
        <div class="flex items-center gap-3 sm:gap-4 min-w-0">
            {{-- Avatar --}}
            <div class="w-12 h-12 sm:w-16 sm:h-16 rounded-2xl bg-white/20 backdrop-blur border-2 border-white/40 flex items-center justify-center shadow-lg shrink-0">
                <span class="text-white font-black text-xl sm:text-2xl drop-shadow">{{ mb_substr($member->full_name, 0, 1) }}</span>
            </div>
            <div class="min-w-0">
                <h1 class="text-lg sm:text-2xl font-black text-white drop-shadow-sm leading-tight">{{ $member->full_name }}</h1>
                @if($member->dossier_number)
                    <div class="mt-0.5 flex items-center gap-1.5">
                        <span class="text-white/70 text-xs sm:text-sm">رقم الملف:</span>
                        <span class="text-white font-bold text-sm sm:text-lg tracking-wide drop-shadow">{{ $member->dossier_number }}</span>
                    </div>
                @endif
                <div class="flex items-center gap-1.5 mt-1.5 flex-wrap">
                    {{-- ليبلات الجولة (مثل «لازم زيارة»): تذكير لا جولة — تزول وحدها عند تسجيل زيارة حقيقية --}}
                    @foreach($member->labelVisits as $label)
                        <span class="inline-flex items-center gap-1 text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200 rounded-full px-2 py-0.5"
                              title="منذ {{ $label->created_at?->format('Y/m/d') }}">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            {{ $label->status?->name }}
                            <form method="POST" action="{{ route('field-visits.destroy', [$member, $label]) }}" class="inline-flex"
                                  onsubmit="return confirm('إزالة «{{ $label->status?->name }}» عن هذا المستفيد؟')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" title="إزالة" class="opacity-60 hover:opacity-100 font-black leading-none">×</button>
                            </form>
                        </span>
                    @endforeach
                    @if($member->verificationStatus)
                        <span class="text-xs bg-white/20 text-white border border-white/30 rounded-full px-2 py-0.5 font-medium backdrop-blur-sm">
                            {{ $member->verificationStatus->name }}
                        </span>
                    @endif
                    @if($member->marital_status)
                        <span class="text-xs bg-white/20 text-white border border-white/30 rounded-full px-2 py-0.5 font-medium backdrop-blur-sm">
                            {{ $member->marital_status }}
                        </span>
                    @endif
                    @if($member->gender)
                        <span class="text-xs bg-white/20 text-white border border-white/30 rounded-full px-2 py-0.5 font-medium backdrop-blur-sm">
                            {{ $member->gender }}
                        </span>
                    @endif
                    @if($member->finalStatus)
                        <span class="text-xs rounded-full px-2 py-0.5 font-medium border border-white/30 backdrop-blur-sm"
                              style="background:{{ $member->finalStatus->color }}40; color:white;">
                            {{ $member->finalStatus->name }}
                        </span>
                    @endif
                </div>
            </div>
        </div>

        {{-- Action buttons --}}
        <div class="flex items-center gap-2 shrink-0 flex-wrap">
            <a href="{{ route('members.edit', $member) }}"
               class="flex-1 sm:flex-none flex items-center justify-center gap-2 bg-white text-emerald-700 hover:bg-emerald-50 text-sm font-semibold px-4 py-2.5 sm:py-2 rounded-xl transition-colors shadow-md">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                </svg>
                تعديل
            </a>
            <button type="button" onclick="openMapModal()"
                    class="flex-1 sm:flex-none flex items-center justify-center gap-2 bg-white/15 hover:bg-white/25 border border-white/30 text-white text-sm font-medium px-4 py-2.5 sm:py-2 rounded-xl transition-colors backdrop-blur-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
                الخريطة
            </button>
            <a href="{{ route('members.index') }}"
               class="flex-1 sm:flex-none flex items-center justify-center text-sm text-white/90 hover:text-white bg-white/15 hover:bg-white/25 border border-white/30 px-4 py-2.5 sm:py-2 rounded-xl transition-colors backdrop-blur-sm font-medium">
                رجوع
            </a>
        </div>
    </div>
</div>

{{-- ── Stats banner ── --}}
<div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
    <div class="relative bg-gradient-to-br from-emerald-500 to-emerald-700 rounded-2xl p-4 text-white shadow-md overflow-hidden">
        <div class="absolute -bottom-3 -left-3 w-16 h-16 bg-white/10 rounded-full"></div>
        <p class="text-emerald-100 text-xs font-medium mb-1">مجموع النقاط</p>
        <p class="text-4xl font-black">{{ $member->score ?? '—' }}</p>
        <p class="text-emerald-200 text-xs mt-0.5">نقطة تقييم</p>
    </div>
    <div class="relative bg-gradient-to-br from-blue-500 to-blue-700 rounded-2xl p-4 text-white shadow-md overflow-hidden">
        <div class="absolute -bottom-3 -left-3 w-16 h-16 bg-white/10 rounded-full"></div>
        <p class="text-blue-100 text-xs font-medium mb-1">المبلغ المقدر</p>
        <p class="text-2xl font-black">{{ $member->estimated_amount ? number_format($member->estimated_amount, 0) : '—' }}</p>
        <p class="text-blue-200 text-xs mt-0.5">ل.س</p>
    </div>
    @php
        $latestVisitAmt = $member->fieldVisits->first()?->estimated_amount ?? 0;
        $computedFinal  = ($member->estimated_amount ?? 0) + $latestVisitAmt;
    @endphp
    <div class="relative bg-gradient-to-br from-purple-500 to-purple-700 rounded-2xl p-4 text-white shadow-md overflow-hidden">
        <div class="absolute -bottom-3 -left-3 w-16 h-16 bg-white/10 rounded-full"></div>
        <p class="text-purple-100 text-xs font-medium mb-1">المبلغ النهائي</p>
        @if($latestVisitAmt > 0)
            <p class="text-purple-200 text-xs font-medium mt-1 leading-relaxed">
                {{ number_format($member->estimated_amount ?? 0, 0) }}
                <span class="text-white/70">+</span>
                {{ number_format($latestVisitAmt, 0) }}
                <span class="text-white/50 text-[10px]">(زيارة)</span>
                <span class="text-white/70">=</span>
            </p>
        @endif
        <p class="text-2xl font-black">{{ $computedFinal > 0 ? number_format($computedFinal, 0) : '—' }}</p>
    </div>
    <div class="relative bg-gradient-to-br from-violet-500 to-violet-700 rounded-2xl p-4 text-white shadow-md overflow-hidden">
        <div class="absolute -bottom-3 -left-3 w-16 h-16 bg-white/10 rounded-full"></div>
        <p class="text-violet-100 text-xs font-medium mb-1">عدد المعالين</p>
        <p class="text-4xl font-black">{{ $member->dependents_count ?? '—' }}</p>
        <p class="text-violet-200 text-xs mt-0.5">فرد</p>
    </div>
    <div class="relative bg-gradient-to-br from-orange-400 to-orange-600 rounded-2xl p-4 text-white shadow-md overflow-hidden">
        <div class="absolute -bottom-3 -left-3 w-16 h-16 bg-white/10 rounded-full"></div>
        <p class="text-orange-100 text-xs font-medium mb-1">تاريخ التسجيل</p>
        <p class="text-lg font-black leading-tight">{{ $member->created_at->format('Y/m/d') }}</p>
        <p class="text-orange-200 text-xs mt-0.5">{{ $member->created_at->diffForHumans() }}</p>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

    {{-- ── Right column (2/3) ── --}}
    <div class="lg:col-span-2 space-y-5">

        {{-- البيانات الشخصية --}}
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm">
            <div class="flex items-center gap-2.5 bg-gradient-to-l from-blue-50 to-indigo-50 border-b border-blue-100 px-6 py-3.5 rounded-t-2xl">
                <div class="w-7 h-7 rounded-lg bg-blue-100 flex items-center justify-center">
                    <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                    </svg>
                </div>
                <h2 class="text-sm font-bold text-blue-800">البيانات الشخصية</h2>
            </div>
            <div class="grid grid-cols-2 divide-x divide-x-reverse divide-gray-50">
                @php
                    $personal = [
                        'الاسم الكامل'       => $member->full_name,
                        'اسم الأم'           => $member->mother_name,
                        'العمر'              => $member->age ? $member->age . ' سنة' : null,
                        'الجنس'             => $member->gender,
                        'رقم الهوية'         => $member->national_id,
                        'رقم الهاتف'         => $member->phone,
                        'رقم الهاتف الثاني'  => $member->phone2,
                        'الحالة الاجتماعية'  => $member->marital_status,
                        'الحالة النهائية'    => $member->finalStatus?->name,
                        'المدخل'             => $member->representative?->name,
                        'اسم المدخل (يدوي)' => $member->data_entry_name,
                        'مندوب'              => $member->delegate,
                        'الفرد الثاني'       => $member->second_person,
                        'عدد الدفعات'        => $member->paymentBatchEntries->count(),
                        'ملاحظة'             => $member->notes,
                    ];
                @endphp
                @foreach($personal as $label => $value)
                    <div class="px-5 py-3.5 border-b border-gray-50 last:border-b-0 hover:bg-gray-50/50 transition-colors">
                        <p class="text-xs text-gray-400 mb-0.5 font-medium">{{ $label }}</p>
                        <p class="text-sm font-semibold {{ $value ? 'text-gray-800' : 'text-gray-300' }}">{{ $value ?? '—' }}</p>
                    </div>
                @endforeach

                {{-- العنوان التفصيلي — قابل للتعديل inline --}}
                <div class="px-5 py-3.5 border-b border-gray-50 hover:bg-gray-50/50 transition-colors">
                    <div class="flex items-center justify-between gap-2 mb-0.5">
                        <p class="text-xs text-gray-400 font-medium">العنوان التفصيلي</p>
                        <button type="button" onclick="toggleAddressEdit()"
                                class="text-xs text-indigo-500 hover:text-indigo-700 flex items-center gap-1 transition-colors">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                            </svg>
                            تعديل
                        </button>
                    </div>
                    <p id="address-display" class="text-sm font-semibold {{ $member->current_address ? 'text-gray-800' : 'text-gray-300' }}">
                        {{ $member->current_address ?? '—' }}
                    </p>
                    <form id="address-form" class="hidden mt-2"
                          method="POST" action="{{ route('members.address.update', $member) }}">
                        @csrf @method('PATCH')
                        <div class="flex gap-2">
                            <input type="text" name="current_address"
                                   value="{{ $member->current_address }}"
                                   placeholder="أدخل العنوان..."
                                   class="flex-1 border border-indigo-200 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-400 focus:border-indigo-400 bg-indigo-50/30">
                            <button type="submit"
                                    class="bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold px-3 py-2 rounded-lg transition-colors shrink-0">
                                حفظ
                            </button>
                            <button type="button" onclick="toggleAddressEdit()"
                                    class="border border-gray-200 text-gray-500 hover:bg-gray-50 text-xs px-3 py-2 rounded-lg transition-colors shrink-0">
                                إلغاء
                            </button>
                        </div>
                    </form>
                </div>

                {{-- المنطقة — قابلة للتعديل inline --}}
                <div class="px-5 py-3.5 hover:bg-gray-50/50 transition-colors">
                    <div class="flex items-center justify-between gap-2 mb-0.5">
                        <p class="text-xs text-gray-400 font-medium">المنطقة</p>
                        <button type="button" onclick="toggleRegionEdit()"
                                class="text-xs text-teal-500 hover:text-teal-700 flex items-center gap-1 transition-colors">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                            </svg>
                            تعديل
                        </button>
                    </div>
                    <p id="region-display" class="text-sm font-semibold {{ $member->region ? 'text-gray-800' : 'text-gray-300' }}">
                        {{ $member->region?->name ?? '—' }}
                    </p>
                    <form id="region-form" class="hidden mt-2"
                          method="POST" action="{{ route('members.region.update', $member) }}">
                        @csrf @method('PATCH')
                        @php $allRegions = \App\Models\Region::active()->orderBy('name')->get(); @endphp
                        <input type="hidden" name="region_id" id="region-id-input" value="{{ $member->region_id }}">
                        <div class="mb-2 relative" id="region-dropdown">
                            <button type="button" onclick="toggleRegionDropdown(event)"
                                    class="w-full flex items-center justify-between gap-2 border border-teal-200 rounded-lg px-3 py-2 text-sm bg-teal-50/30 hover:border-teal-400 focus:outline-none transition-colors text-right">
                                <span id="region-selected-label" class="truncate {{ $member->region_id ? 'text-gray-800 font-medium' : 'text-gray-400' }}">
                                    {{ $member->region?->name ?? '— بدون منطقة —' }}
                                </span>
                                <svg class="w-4 h-4 text-gray-400 shrink-0" id="region-chevron" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div id="region-panel" class="hidden absolute z-50 top-full mt-1 w-full bg-white border border-gray-200 rounded-xl shadow-xl overflow-hidden">
                                <div class="p-2 border-b border-gray-100">
                                    <input type="text" id="region-search" placeholder="ابحث في المناطق..."
                                           oninput="filterRegions(this.value)" autocomplete="off"
                                           class="w-full px-3 py-1.5 text-sm border border-gray-200 rounded-lg focus:ring-2 focus:ring-teal-400 focus:outline-none">
                                </div>
                                <ul id="region-list" class="max-h-52 overflow-y-auto py-1">
                                    <li class="region-opt">
                                        <button type="button" onclick="selectRegion('', '— بدون منطقة —')"
                                                class="w-full text-right px-3 py-2 text-sm text-gray-400 hover:bg-gray-50 transition-colors">
                                            — بدون منطقة —
                                        </button>
                                    </li>
                                    @foreach($allRegions as $reg)
                                    <li class="region-opt">
                                        <button type="button"
                                                onclick="selectRegion('{{ $reg->id }}', '{{ addslashes($reg->name) }}')"
                                                data-name="{{ mb_strtolower($reg->name) }}"
                                                class="w-full text-right px-3 py-2 text-sm transition-colors hover:bg-teal-50
                                                       {{ $member->region_id == $reg->id ? 'bg-teal-50 text-teal-700 font-bold' : 'text-gray-700' }}">
                                            {{ $reg->name }}
                                        </button>
                                    </li>
                                    @endforeach
                                </ul>
                                <div id="region-no-results" class="hidden px-3 py-2 text-xs text-gray-400 text-center">لا توجد نتائج</div>
                            </div>
                        </div>
                        <div class="flex gap-2">
                            <button type="submit"
                                    class="bg-teal-600 hover:bg-teal-700 text-white text-xs font-bold px-3 py-2 rounded-lg transition-colors shrink-0">
                                حفظ
                            </button>
                            <button type="button" onclick="toggleRegionEdit()"
                                    class="border border-gray-200 text-gray-500 hover:bg-gray-50 text-xs px-3 py-2 rounded-lg transition-colors shrink-0">
                                إلغاء
                            </button>
                        </div>
                    </form>
                </div>

                {{-- القطاع --}}
                <div class="px-5 py-3.5 hover:bg-gray-50/50 transition-colors">
                    <div class="flex items-center justify-between gap-2 mb-0.5">
                        <p class="text-xs text-gray-400 font-medium">القطاع</p>
                        @php
                            // القطاع يتبع المنطقة: يُعدَّل يدوياً فقط لمن منطقته غير مرتبطة بقطاع (وللمسؤول وحده)
                            $sectorFromRegion = $member->region?->sector_id;
                            $canEditSector    = auth()->user()?->role === 'admin' && ! $sectorFromRegion;
                        @endphp
                        @if($canEditSector)
                        <button type="button" onclick="toggleSectorEdit()"
                                class="text-xs text-indigo-500 hover:text-indigo-700 flex items-center gap-1 transition-colors">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                            </svg>
                            تعديل
                        </button>
                        @elseif($sectorFromRegion)
                        <span class="text-xs text-gray-400" title="لتغييره غيّر المنطقة، أو انقل المنطقة إلى قطاع آخر من صفحة القطاعات">يتبع المنطقة</span>
                        @endif
                    </div>
                    <p id="sector-display" class="text-sm font-semibold {{ $member->sector ? 'text-gray-800' : 'text-gray-300' }}">
                        {{ $member->sector?->name ?? '—' }}
                    </p>
                    @if($canEditSector)
                    <form id="sector-form" class="hidden mt-2"
                          method="POST" action="{{ route('members.sector.update', $member) }}">
                        @csrf @method('PATCH')
                        @php $allSectors = \App\Models\Sector::active()->orderBy('name')->get(); @endphp

                        {{-- Searchable sector picker --}}
                        <input type="hidden" name="sector_id" id="sector-hidden-val" value="{{ $member->sector_id ?? '' }}">
                        <div class="relative mb-2" id="sector-picker">
                            <div class="flex items-center border border-indigo-200 rounded-lg bg-indigo-50/30 focus-within:ring-2 focus-within:ring-indigo-400 overflow-hidden">
                                <svg class="w-3.5 h-3.5 text-gray-400 mr-2 shrink-0 me-0 ms-2" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 105 11a6 6 0 0012 0z"/>
                                </svg>
                                <input type="text" id="sector-search-input"
                                       placeholder="بحث عن قطاع…"
                                       autocomplete="off"
                                       value="{{ $member->sector?->name ?? '' }}"
                                       class="w-full bg-transparent px-2 py-2 text-sm focus:outline-none"
                                       oninput="filterSectors(this.value)"
                                       onfocus="openSectorDrop()"
                                       onblur="closeSectorDrop()">
                                @if($member->sector_id)
                                <button type="button" onclick="clearSector()" class="px-2 text-gray-300 hover:text-red-400 transition-colors shrink-0" tabindex="-1">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                </button>
                                @endif
                            </div>
                            <div id="sector-drop"
                                 class="hidden absolute z-50 w-full mt-1 bg-white border border-gray-200 rounded-xl shadow-lg max-h-52 overflow-y-auto">
                                <div id="sector-no-result" class="hidden px-4 py-3 text-sm text-gray-400 text-center">لا توجد نتائج</div>
                                <div class="py-1">
                                    <button type="button" data-id="" data-name="— بدون قطاع —"
                                            onmousedown="selectSector('', '— بدون قطاع —')"
                                            class="sector-opt w-full text-right px-4 py-2 text-sm text-gray-400 hover:bg-gray-50 transition-colors">
                                        — بدون قطاع —
                                    </button>
                                    @foreach($allSectors as $sec)
                                    <button type="button"
                                            data-id="{{ $sec->id }}"
                                            data-name="{{ $sec->name }}"
                                            onmousedown="selectSector(@js((string) $sec->id), @js($sec->name))"
                                            class="sector-opt w-full text-right px-4 py-2 text-sm font-medium text-gray-700 hover:bg-indigo-50 hover:text-indigo-700 transition-colors {{ $member->sector_id == $sec->id ? 'bg-indigo-50 text-indigo-700 font-bold' : '' }}">
                                        {{ $sec->name }}
                                    </button>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <div class="flex gap-2">
                            <button type="submit"
                                    class="bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold px-3 py-2 rounded-lg transition-colors shrink-0">
                                حفظ
                            </button>
                            <button type="button" onclick="toggleSectorEdit()"
                                    class="border border-gray-200 text-gray-500 hover:bg-gray-50 text-xs px-3 py-2 rounded-lg transition-colors shrink-0">
                                إلغاء
                            </button>
                        </div>
                    </form>
                    @endif
                </div>
            </div>
        </div>

        {{-- الوضع المعيشي والعمل --}}
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="flex items-center gap-2.5 bg-gradient-to-l from-amber-50 to-yellow-50 border-b border-amber-100 px-6 py-3.5">
                <div class="w-7 h-7 rounded-lg bg-amber-100 flex items-center justify-center">
                    <svg class="w-4 h-4 text-amber-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                    </svg>
                </div>
                <h2 class="text-sm font-bold text-amber-800">الوضع المعيشي والعمل</h2>
            </div>
            <div class="grid grid-cols-2 divide-x divide-x-reverse divide-gray-50">
                @php
                    $living = [
                        'الوظيفة / العمل' => $member->job,
                        'وضع السكن'       => $member->housingStatus?->name,
                        'الشبكة'          => $member->network,
                        'حالة المشغل'     => $member->provider_status,
                    ];
                @endphp
                @foreach($living as $label => $value)
                    <div class="px-5 py-3.5 border-b border-gray-50 last:border-b-0 hover:bg-gray-50/50 transition-colors">
                        <p class="text-xs text-gray-400 mb-0.5 font-medium">{{ $label }}</p>
                        <p class="text-sm font-semibold {{ $value ? 'text-gray-800' : 'text-gray-300' }}">{{ $value ?? '—' }}</p>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- الحالة الصحية --}}
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="flex items-center gap-2.5 bg-gradient-to-l from-rose-50 to-pink-50 border-b border-rose-100 px-6 py-3.5">
                <div class="w-7 h-7 rounded-lg bg-rose-100 flex items-center justify-center">
                    <svg class="w-4 h-4 text-rose-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/>
                    </svg>
                </div>
                <h2 class="text-sm font-bold text-rose-800">الحالة الصحية</h2>
            </div>
            <div class="p-5 space-y-4">
                <div class="grid grid-cols-2 gap-4">
                    <div class="bg-gray-50 rounded-xl p-3">
                        <p class="text-xs text-gray-400 mb-1 font-medium">نوع المرض / الحالة</p>
                        <p class="text-sm font-semibold text-gray-800">{{ $member->disease_type ?? '—' }}</p>
                    </div>
                    <div class="rounded-xl p-3 {{ $member->special_cases ? 'bg-orange-50 border border-orange-100' : 'bg-gray-50' }} flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-full flex items-center justify-center shrink-0
                            {{ $member->special_cases ? 'bg-orange-100' : 'bg-gray-200' }}">
                            <svg class="w-4 h-4 {{ $member->special_cases ? 'text-orange-500' : 'text-gray-400' }}" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                            </svg>
                        </div>
                        <div>
                            <p class="text-xs text-gray-400 font-medium">حالة خاصة</p>
                            <p class="text-sm font-bold {{ $member->special_cases ? 'text-orange-600' : 'text-gray-400' }}">
                                {{ $member->special_cases ? 'نعم' : 'لا' }}
                            </p>
                        </div>
                    </div>
                </div>
                @if($member->illness_details)
                    <div>
                        <p class="text-xs text-gray-400 mb-1.5 font-medium">تفاصيل المرض</p>
                        <p class="text-sm text-gray-700 leading-relaxed bg-rose-50 rounded-xl p-3.5 border border-rose-100">{{ $member->illness_details }}</p>
                    </div>
                @endif
                @if($member->special_cases && $member->special_cases_description)
                    <div>
                        <p class="text-xs text-gray-400 mb-1.5 font-medium">وصف الحالة الخاصة</p>
                        <p class="text-sm text-gray-700 leading-relaxed bg-orange-50 rounded-xl p-3.5 border border-orange-100">{{ $member->special_cases_description }}</p>
                    </div>
                @endif
            </div>
        </div>

        {{-- الجمعيات --}}
        @if($member->associations->count())
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="flex items-center gap-2.5 bg-gradient-to-l from-cyan-50 to-sky-50 border-b border-cyan-100 px-6 py-3.5">
                <div class="w-7 h-7 rounded-lg bg-cyan-100 flex items-center justify-center">
                    <svg class="w-4 h-4 text-cyan-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a4 4 0 00-5-3.87M9 20H4v-2a4 4 0 015-3.87m6-4.13a4 4 0 11-8 0 4 4 0 018 0zm6-4a3 3 0 11-6 0 3 3 0 016 0z"/>
                    </svg>
                </div>
                <h2 class="text-sm font-bold text-cyan-800">الجمعيات المنتسب إليها</h2>
            </div>
            <div class="p-5 flex flex-wrap gap-2">
                @foreach($member->associations as $assoc)
                    <span class="text-sm bg-gradient-to-l from-cyan-50 to-sky-50 text-cyan-700 border border-cyan-200 rounded-xl px-3.5 py-1.5 font-semibold shadow-sm">
                        {{ $assoc->name }}
                    </span>
                @endforeach
            </div>
        </div>
        @endif

    </div>

    {{-- ── Left column (1/3) ── --}}
    <div class="space-y-5">

        {{-- بيانات إضافية --}}
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="flex items-center gap-2.5 bg-gradient-to-l from-violet-50 to-purple-50 border-b border-violet-100 px-6 py-3.5">
                <div class="w-7 h-7 rounded-lg bg-violet-100 flex items-center justify-center">
                    <svg class="w-4 h-4 text-violet-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                    </svg>
                </div>
                <h2 class="text-sm font-bold text-violet-800">بيانات إضافية</h2>
            </div>
            <div class="p-5 space-y-4">
                @if($member->verificationStatus)
                    <div>
                        <p class="text-xs text-gray-400 mb-1.5 font-medium">حالة التحقق</p>
                        <span class="inline-flex items-center gap-1.5 text-xs font-bold rounded-xl px-3 py-1.5 border shadow-sm"
                              style="color: {{ $member->verificationStatus->color }}; border-color: {{ $member->verificationStatus->color }}40; background: {{ $member->verificationStatus->color }}15">
                            <span class="w-2 h-2 rounded-full" style="background:{{ $member->verificationStatus->color }}"></span>
                            {{ $member->verificationStatus->name }}
                        </span>
                    </div>
                @endif

                <div class="space-y-2">
                    {{-- Sham Cash --}}
                    @php
                        $shamLabels = ['done' => ['label' => 'نعم (تم)', 'color' => 'emerald'], 'manual' => ['label' => 'يدوي', 'color' => 'amber']];
                        $shamInfo = $shamLabels[$member->sham_cash_account] ?? null;
                    @endphp
                    <div class="flex items-center justify-between p-2.5 rounded-xl {{ $shamInfo ? 'bg-emerald-50' : 'bg-gray-50' }}">
                        <span class="text-sm font-medium {{ $shamInfo ? 'text-emerald-700' : 'text-gray-500' }}">حساب شام كاش</span>
                        @if($shamInfo)
                            <span class="text-xs bg-{{ $shamInfo['color'] }}-100 text-{{ $shamInfo['color'] }}-700 border border-{{ $shamInfo['color'] }}-200 rounded-full px-2.5 py-0.5 font-bold">{{ $shamInfo['label'] }}</span>
                        @else
                            <span class="text-xs bg-gray-100 text-gray-400 rounded-full px-2.5 py-0.5 font-medium">لا</span>
                        @endif
                    </div>
                    {{-- Other Association --}}
                    <div class="flex items-center justify-between p-2.5 rounded-xl {{ $member->other_association ? 'bg-blue-50' : 'bg-gray-50' }}">
                        <span class="text-sm font-medium {{ $member->other_association ? 'text-blue-700' : 'text-gray-500' }}">جمعية أخرى</span>
                        @if($member->other_association)
                            <span class="text-xs bg-blue-100 text-blue-700 border border-blue-200 rounded-full px-2.5 py-0.5 font-bold">نعم</span>
                        @else
                            <span class="text-xs bg-gray-100 text-gray-400 rounded-full px-2.5 py-0.5 font-medium">لا</span>
                        @endif
                    </div>
                </div>

                @if($member->representative)
                    <div class="flex items-center gap-2.5 p-2.5 bg-emerald-50 rounded-xl">
                        <div class="w-7 h-7 rounded-full bg-emerald-200 flex items-center justify-center text-xs font-black text-emerald-700 shrink-0">
                            {{ mb_substr($member->representative->name, 0, 1) }}
                        </div>
                        <div>
                            <p class="text-xs text-emerald-600 font-medium">الممثل المسؤول</p>
                            <p class="text-sm font-bold text-emerald-800">{{ $member->representative->name }}</p>
                        </div>
                    </div>
                @endif
            </div>
        </div>

        {{-- نقاط التقييم --}}
        @if($member->scores)
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="flex items-center gap-2.5 bg-gradient-to-l from-emerald-50 to-teal-50 border-b border-emerald-100 px-6 py-3.5">
                <div class="w-7 h-7 rounded-lg bg-emerald-100 flex items-center justify-center">
                    <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                    </svg>
                </div>
                <h2 class="text-sm font-bold text-emerald-800">نقاط التقييم</h2>
            </div>
            <div class="p-5 space-y-3.5">
                @php
                    $scoreItems = [
                        ['label' => 'نقاط حالة المعيل',    'value' => $member->scores->dependent_status_score, 'max' => 2,  'color' => '#8b5cf6'],
                        ['label' => 'نقاط العمل',           'value' => $member->scores->work_score,             'max' => 2,  'color' => '#f59e0b'],
                        ['label' => 'نقاط السكن', 'value' => $member->scores->housing_score, 'max' => 4, 'color' => '#06b6d4'],
                        ['label' => 'نقاط عدد الأفراد',    'value' => $member->scores->dependents_score,       'max' => 20, 'color' => '#06b6d4'],
                        ['label' => 'نقاط المرض',           'value' => $member->scores->illness_score,          'max' => 10, 'color' => '#ef4444'],
                        ['label' => 'نقاط الحالات الخاصة', 'value' => $member->scores->special_cases_score,   'max' => 10, 'color' => '#f97316'],
                    ];
                @endphp
                @foreach($scoreItems as $item)
                    @php $pct = $item['max'] > 0 ? ($item['value'] / $item['max']) * 100 : 0; @endphp
                    <div>
                        <div class="flex justify-between text-xs mb-1.5">
                            <span class="text-gray-600 font-medium flex items-center gap-1.5">
                                {{ $item['label'] }}
                            </span>
                            <span class="font-bold text-gray-700">{{ $item['value'] }} <span class="text-gray-400 font-normal">/ {{ $item['max'] }}</span></span>
                        </div>
                        <div class="h-2 bg-gray-100 rounded-full overflow-hidden">
                            <div class="h-full rounded-full transition-all duration-500"
                                 style="width: {{ $pct }}%; background: {{ $item['color'] }}"></div>
                        </div>
                    </div>
                @endforeach
                @if(($member->scores->score_addition ?? 0) > 0)
                <div class="flex justify-between items-center bg-emerald-50 border border-emerald-200 rounded-xl px-3 py-2.5 mt-1">
                    <div>
                        <span class="text-sm font-bold text-emerald-700">إضافة نقاط</span>
                        @if($member->scores->score_addition_reason)
                            <p class="text-xs text-emerald-500 mt-0.5">{{ $member->scores->score_addition_reason }}</p>
                        @endif
                    </div>
                    <span class="text-2xl font-black text-emerald-600">+{{ $member->scores->score_addition }}</span>
                </div>
                @endif
                @if(($member->scores->score_deduction ?? 0) > 0)
                <div class="flex justify-between items-center bg-red-50 border border-red-200 rounded-xl px-3 py-2.5 mt-1">
                    <div>
                        <span class="text-sm font-bold text-red-700">انقاص النقاط</span>
                        @if($member->scores->score_deduction_reason)
                            <p class="text-xs text-red-400 mt-0.5">{{ $member->scores->score_deduction_reason }}</p>
                        @endif
                    </div>
                    <span class="text-2xl font-black text-red-600">−{{ $member->scores->score_deduction }}</span>
                </div>
                @endif
                <div class="pt-3 border-t border-gray-100 flex justify-between items-center bg-gradient-to-l from-emerald-50 to-teal-50 rounded-xl px-3 py-2.5 mt-1">
                    <span class="text-sm font-bold text-emerald-700">المجموع الكلي</span>
                    <span class="text-2xl font-black text-emerald-600">{{ $member->scores->total_score }}</span>
                </div>
            </div>
        </div>
        @endif

        {{-- معلومات الدفع AI --}}
        @if($member->paymentInfoAI && ($member->paymentInfoAI->iban || $member->paymentInfoAI->barcode || $member->paymentInfoAI->recipient_name))
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="flex items-center gap-2.5 bg-gradient-to-l from-violet-50 to-purple-50 border-b border-violet-100 px-6 py-3.5">
                <div class="w-7 h-7 rounded-lg bg-violet-100 flex items-center justify-center">
                    <svg class="w-4 h-4 text-violet-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                    </svg>
                </div>
                <h2 class="text-sm font-bold text-violet-700">معلومات الدفع AI</h2>
            </div>
            <div class="p-5 space-y-4">
                @if($member->paymentInfoAI->recipient_name)
                    <div>
                        <p class="text-xs text-gray-400 mb-1 font-medium">اسم المستلم AI</p>
                        <p class="text-sm font-semibold text-gray-800 bg-violet-50 rounded-xl px-3 py-2 border border-violet-100">{{ $member->paymentInfoAI->recipient_name }}</p>
                    </div>
                @endif
                @if($member->paymentInfoAI->iban)
                    <div>
                        <p class="text-xs text-gray-400 mb-1 font-medium">رقم الآيبان AI</p>
                        <p class="text-sm font-mono font-semibold text-gray-800 bg-violet-50 rounded-xl px-3 py-2 break-all border border-violet-100" dir="ltr">{{ $member->paymentInfoAI->iban }}</p>
                    </div>
                @endif
                @if($member->paymentInfoAI->barcode)
                    <div>
                        <p class="text-xs text-gray-400 mb-1 font-medium">الباركود AI</p>
                        <p class="text-sm font-mono font-semibold text-gray-800 bg-violet-50 rounded-xl px-3 py-2 break-all border border-violet-100" dir="ltr">{{ $member->paymentInfoAI->barcode }}</p>
                    </div>
                @endif
            </div>
        </div>
        @endif

        {{-- معلومات الدفع --}}
        @if($member->paymentInfo && ($member->paymentInfo->iban || $member->paymentInfo->barcode || $member->paymentInfo->iban_image || $member->paymentInfo->barcode_image || $member->paymentInfo->recipient_name || $member->paymentInfo->data_entry_name))
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="flex items-center gap-2.5 bg-gradient-to-l from-slate-50 to-gray-50 border-b border-gray-100 px-6 py-3.5">
                <div class="w-7 h-7 rounded-lg bg-slate-100 flex items-center justify-center">
                    <svg class="w-4 h-4 text-slate-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                    </svg>
                </div>
                <h2 class="text-sm font-bold text-slate-700">معلومات الدفع</h2>
            </div>
            <div class="p-5 space-y-4">
                @if($member->paymentInfo->recipient_name)
                    <div>
                        <p class="text-xs text-gray-400 mb-1 font-medium">اسم المستلم</p>
                        <p class="text-sm font-semibold text-gray-800 bg-slate-50 rounded-xl px-3 py-2 border border-slate-100">{{ $member->paymentInfo->recipient_name }}</p>
                    </div>
                @endif
                @if($member->paymentInfo->data_entry_name)
                    <div>
                        <p class="text-xs text-gray-400 mb-1 font-medium">اسم مدخل البيانات</p>
                        <p class="text-sm font-semibold text-gray-800 bg-slate-50 rounded-xl px-3 py-2 border border-slate-100">{{ $member->paymentInfo->data_entry_name }}</p>
                    </div>
                @endif
                @if($member->paymentInfo->iban)
                    <div>
                        <p class="text-xs text-gray-400 mb-1 font-medium">رقم الآيبان</p>
                        <p class="text-sm font-mono font-semibold text-gray-800 bg-slate-50 rounded-xl px-3 py-2 break-all border border-slate-100" dir="ltr">{{ $member->paymentInfo->iban }}</p>
                    </div>
                @endif
                @if($member->paymentInfo->iban_image)
                    <div>
                        <p class="text-xs text-gray-400 mb-1.5 font-medium">صورة الآيبان</p>
                        <a href="{{ Storage::url($member->paymentInfo->iban_image) }}" target="_blank" class="block group">
                            <img src="{{ Storage::url($member->paymentInfo->iban_image) }}" alt="صورة الآيبان"
                                 class="w-full rounded-xl border border-gray-200 object-contain max-h-40 bg-gray-50 group-hover:opacity-90 transition-opacity cursor-zoom-in shadow-sm">
                        </a>
                    </div>
                @endif
                @if($member->paymentInfo->barcode)
                    <div>
                        <p class="text-xs text-gray-400 mb-1 font-medium">الباركود</p>
                        <p class="text-sm font-mono font-semibold text-gray-800 bg-slate-50 rounded-xl px-3 py-2 break-all border border-slate-100" dir="ltr">{{ $member->paymentInfo->barcode }}</p>
                    </div>
                @endif
                @if($member->paymentInfo->barcode_image)
                    <div>
                        <p class="text-xs text-gray-400 mb-1.5 font-medium">صورة الباركود</p>
                        <a href="{{ Storage::url($member->paymentInfo->barcode_image) }}" target="_blank" class="block group">
                            <img src="{{ Storage::url($member->paymentInfo->barcode_image) }}" alt="صورة الباركود"
                                 class="w-full rounded-xl border border-gray-200 object-contain max-h-40 bg-gray-50 group-hover:opacity-90 transition-opacity cursor-zoom-in shadow-sm">
                        </a>
                    </div>
                @endif
            </div>
        </div>
        @endif

    </div>

</div>

{{-- ── سجل الدفعات السابقة ── --}}
@if($member->paymentBatchEntries->isNotEmpty())
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden mt-6">
    <div class="flex items-center gap-2.5 bg-gradient-to-l from-emerald-50 to-teal-50 border-b border-emerald-100 px-6 py-3.5">
        <div class="w-7 h-7 rounded-lg bg-emerald-100 flex items-center justify-center">
            <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
        </div>
        <h2 class="text-sm font-bold text-emerald-700">سجل الدفعات</h2>
        <span class="text-xs text-emerald-600 bg-emerald-100 rounded-full px-2 py-0.5 font-semibold">{{ $member->paymentBatchEntries->count() }}</span>
    </div>

    {{-- Mobile cards --}}
    <div class="sm:hidden divide-y divide-gray-50">
        @foreach($member->paymentBatchEntries as $entry)
        @php
            $batch = $entry->batch;
            $isAdd = $batch?->operation === 'add';
            $isSub = $batch?->operation === 'subtract';
        @endphp
        <div class="px-4 py-3.5 space-y-2">
            <div class="flex items-center justify-between gap-2">
                <div class="min-w-0">
                    @if($batch)
                    <a href="{{ route('members.payment-batches.show', $batch->id) }}"
                       class="font-semibold text-gray-800 hover:text-emerald-700 transition-colors text-sm">
                        {{ $batch->label ?: 'دفعة #' . $batch->id }}
                    </a>
                    @if($batch->notes)
                        <p class="text-xs text-gray-400 mt-0.5 truncate">{{ $batch->notes }}</p>
                    @endif
                    @else
                    <span class="text-gray-400 text-sm">—</span>
                    @endif
                </div>
                @if($batch)
                <span class="inline-flex items-center gap-1 text-xs font-bold px-2.5 py-1 rounded-full shrink-0
                    {{ $isAdd ? 'bg-emerald-100 text-emerald-700' : ($isSub ? 'bg-red-100 text-red-600' : 'bg-blue-100 text-blue-700') }}">
                    @if($isAdd)
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                        إضافة {{ $batch->amount }}
                    @elseif($isSub)
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20 12H4"/></svg>
                        طرح {{ $batch->amount }}
                    @else
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        تعيين {{ $batch->amount }}
                    @endif
                </span>
                @endif
            </div>
            <div class="flex items-center gap-3 flex-wrap text-xs text-gray-500">
                <span>{{ $batch?->payment_date?->format('d/m/Y') ?? '—' }}</span>
                <span class="text-gray-300">|</span>
                <span>
                    قبل: <span class="font-bold text-gray-600">{{ $entry->previous_count ?? '—' }}</span>
                    &nbsp;→&nbsp;
                    بعد: <span class="font-bold {{ $isAdd ? 'text-emerald-700' : ($isSub ? 'text-red-600' : 'text-blue-700') }}">{{ $entry->new_count ?? '—' }}</span>
                </span>
                @if($entry->estimated_amount)
                <span class="text-gray-300">|</span>
                <span class="font-semibold text-gray-700">{{ number_format($entry->estimated_amount, 0) }} ل.س</span>
                @endif
                @if($batch?->appliedBy)
                <span class="text-gray-300">|</span>
                <span>{{ $batch->appliedBy->name }}</span>
                @endif
            </div>
        </div>
        @endforeach
    </div>

    {{-- Desktop table --}}
    <div class="hidden sm:block overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="bg-gray-50 border-b border-gray-100">
                    <th class="text-right px-4 py-3 text-xs font-bold text-gray-500 whitespace-nowrap">الدفعة</th>
                    <th class="text-right px-4 py-3 text-xs font-bold text-gray-500 whitespace-nowrap">تاريخ الدفع</th>
                    <th class="text-right px-4 py-3 text-xs font-bold text-gray-500 whitespace-nowrap">العملية</th>
                    <th class="text-center px-4 py-3 text-xs font-bold text-gray-500 whitespace-nowrap">قبل</th>
                    <th class="text-center px-4 py-3 text-xs font-bold text-gray-500 whitespace-nowrap">بعد</th>
                    <th class="text-right px-4 py-3 text-xs font-bold text-gray-500 whitespace-nowrap">المبلغ المقدّر</th>
                    <th class="text-right px-4 py-3 text-xs font-bold text-gray-500 whitespace-nowrap">بواسطة</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @foreach($member->paymentBatchEntries as $entry)
                @php
                    $batch = $entry->batch;
                    $isAdd = $batch?->operation === 'add';
                    $isSub = $batch?->operation === 'subtract';
                @endphp
                <tr class="hover:bg-gray-50/60 transition-colors">
                    <td class="px-4 py-3">
                        @if($batch)
                        <a href="{{ route('members.payment-batches.show', $batch->id) }}"
                           class="font-semibold text-gray-800 hover:text-emerald-700 transition-colors">
                            {{ $batch->label ?: 'دفعة #' . $batch->id }}
                        </a>
                        @if($batch->notes)
                            <p class="text-xs text-gray-400 mt-0.5 truncate max-w-xs">{{ $batch->notes }}</p>
                        @endif
                        @else
                        <span class="text-gray-400">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-gray-600 whitespace-nowrap">
                        {{ $batch?->payment_date?->format('d/m/Y') ?? '—' }}
                    </td>
                    <td class="px-4 py-3 whitespace-nowrap">
                        @if($batch)
                        <span class="inline-flex items-center gap-1 text-xs font-bold px-2.5 py-1 rounded-full
                            {{ $isAdd ? 'bg-emerald-100 text-emerald-700' : ($isSub ? 'bg-red-100 text-red-600' : 'bg-blue-100 text-blue-700') }}">
                            @if($isAdd)
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                                إضافة {{ $batch->amount }}
                            @elseif($isSub)
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20 12H4"/></svg>
                                طرح {{ $batch->amount }}
                            @else
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                تعيين {{ $batch->amount }}
                            @endif
                        </span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-center">
                        <span class="inline-block text-xs font-bold text-gray-500 bg-gray-100 rounded-lg px-2.5 py-1">{{ $entry->previous_count ?? '—' }}</span>
                    </td>
                    <td class="px-4 py-3 text-center">
                        <span class="inline-block text-xs font-bold rounded-lg px-2.5 py-1
                            {{ $isAdd ? 'text-emerald-700 bg-emerald-100' : ($isSub ? 'text-red-600 bg-red-100' : 'text-blue-700 bg-blue-100') }}">
                            {{ $entry->new_count ?? '—' }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-gray-700 font-semibold whitespace-nowrap">
                        {{ $entry->estimated_amount ? number_format($entry->estimated_amount, 0) . ' ل.س' : '—' }}
                    </td>
                    <td class="px-4 py-3 text-gray-500 text-xs whitespace-nowrap">
                        {{ $batch?->appliedBy?->name ?? '—' }}
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

{{-- ── الجولات الميدانية ── --}}
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden mt-6">
    <div class="flex items-center gap-2.5 bg-gradient-to-l from-indigo-50 to-violet-50 border-b border-indigo-100 px-6 py-3.5">
        <div class="w-7 h-7 rounded-lg bg-indigo-100 flex items-center justify-center">
            <svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
            </svg>
        </div>
        <h2 class="text-sm font-bold text-indigo-700">الجولات الميدانية</h2>
        <span class="text-xs text-indigo-500 bg-indigo-100 rounded-full px-2 py-0.5 font-semibold">{{ $member->fieldVisits->count() }}</span>
    </div>

    <div class="p-5 space-y-4">

        {{-- Existing visits --}}
        @forelse($member->fieldVisits as $visit)
        <div class="border border-gray-100 rounded-xl p-4 bg-gray-50/50 group relative" id="visit-{{ $visit->id }}">
            <div class="flex items-start justify-between gap-3">
                <div class="flex-1 space-y-2">
                    <div class="flex items-center gap-2 flex-wrap">
                        @if($visit->status)
                            <span class="inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded-full text-white"
                                  style="background: {{ $visit->status->color }}">
                                {{ $visit->status->name }}
                            </span>
                        @endif
                        @if($visit->houseType)
                            <span class="inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded-full text-white"
                                  style="background: {{ $visit->houseType->color }}">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 9.75L12 3l9 6.75V21H15v-6H9v6H3V9.75z"/></svg>
                                {{ $visit->houseType->name }}
                            </span>
                        @endif
                        @if($visit->visit_date)
                            <span class="text-xs text-gray-500 font-medium">
                                <svg class="w-3 h-3 inline ml-1" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                {{ $visit->visit_date->format('Y/m/d') }}
                            </span>
                        @endif
                        @if($visit->visitor)
                            <span class="text-xs text-gray-500">
                                <svg class="w-3 h-3 inline ml-1" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                {{ $visit->visitor }}
                            </span>
                        @endif
                    </div>
                    @if($visit->estimated_amount !== null)
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="text-sm font-black {{ $visit->estimated_amount < 0 ? 'text-red-600' : 'text-emerald-700' }}">
                                {{ $visit->estimated_amount >= 0 ? '+' : '' }}{{ number_format($visit->estimated_amount) }} ل.س
                            </span>
                            @if($visit->amount_reason)
                                <span class="text-xs text-gray-500 italic">— {{ $visit->amount_reason }}</span>
                            @endif
                            <button type="button" onclick="toggleAdjust({{ $visit->id }})"
                                    class="inline-flex items-center gap-1 text-xs font-bold text-indigo-600 bg-indigo-50 border border-indigo-200 hover:bg-indigo-100 px-2 py-0.5 rounded-lg transition-colors">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                                </svg>
                                تعديل المبلغ
                            </button>
                        </div>
                        {{-- Adjust amount mini-form --}}
                        <div id="adjust-{{ $visit->id }}" class="hidden mt-2">
                            <form method="POST" action="{{ route('field-visits.adjust', [$member, $visit]) }}"
                                  class="flex flex-wrap items-end gap-2 bg-white border border-indigo-100 rounded-xl p-3">
                                @csrf @method('PATCH')
                                <div>
                                    <label class="block text-xs font-bold text-gray-500 mb-1">العملية</label>
                                    <div class="flex gap-1">
                                        <label class="flex items-center gap-1.5 px-3 py-2 rounded-lg border cursor-pointer text-xs font-bold transition-all has-[:checked]:bg-emerald-500 has-[:checked]:text-white has-[:checked]:border-emerald-500 bg-white text-gray-600 border-gray-200">
                                            <input type="radio" name="operation" value="add" checked class="hidden"> + إضافة
                                        </label>
                                        <label class="flex items-center gap-1.5 px-3 py-2 rounded-lg border cursor-pointer text-xs font-bold transition-all has-[:checked]:bg-red-500 has-[:checked]:text-white has-[:checked]:border-red-500 bg-white text-gray-600 border-gray-200">
                                            <input type="radio" name="operation" value="subtract" class="hidden"> − إنقاص
                                        </label>
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-500 mb-1">المبلغ (ل.س)</label>
                                    <input type="number" name="amount" min="0.01" step="any" required
                                           placeholder="0"
                                           class="w-32 border border-gray-200 rounded-lg px-2.5 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-400 font-mono">
                                </div>
                                <div class="flex-1 min-w-[140px]">
                                    <label class="block text-xs font-bold text-gray-500 mb-1">السبب (اختياري)</label>
                                    <input type="text" name="amount_reason"
                                           placeholder="وصف التعديل..."
                                           class="w-full border border-gray-200 rounded-lg px-2.5 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-400">
                                </div>
                                <div class="flex gap-1.5">
                                    <button type="submit"
                                            class="bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold px-4 py-2 rounded-lg transition-colors">
                                        حفظ
                                    </button>
                                    <button type="button" onclick="toggleAdjust({{ $visit->id }})"
                                            class="text-xs text-gray-500 px-3 py-2 rounded-lg border border-gray-200 hover:bg-gray-50 transition-colors">
                                        إلغاء
                                    </button>
                                </div>
                            </form>
                        </div>
                    @endif
                    @if($visit->notes)
                        <p class="text-xs text-gray-600 bg-white rounded-lg px-3 py-2 border border-gray-100">{{ $visit->notes }}</p>
                    @endif
                    @if($visit->houseCondition)
                        <p class="text-xs bg-amber-50 rounded-lg px-3 py-2 border border-amber-100">
                            <span class="font-bold text-amber-700">حالة البيت:</span>
                            <span class="inline-flex items-center gap-1 ml-1">
                                <span class="inline-block w-2 h-2 rounded-full" style="background:{{ $visit->houseCondition->color }}"></span>
                                {{ $visit->houseCondition->name }}
                            </span>
                        </p>
                    @endif
                    @if($visit->has_video)
                        <span class="inline-flex items-center gap-1 text-xs font-bold px-2.5 py-1 rounded-full bg-rose-50 text-rose-700 border border-rose-200">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.069A1 1 0 0121 8.82v6.36a1 1 0 01-1.447.894L15 14M3 8a2 2 0 012-2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V8z"/></svg>
                            يوجد فيديو
                        </span>
                    @endif
                    @if($visit->has_special_case)
                        <span class="inline-flex items-center gap-1 text-xs font-bold px-2.5 py-1 rounded-full bg-orange-50 text-orange-700 border border-orange-200">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                            حالة خاصة
                        </span>
                    @endif
                </div>
                <div class="flex gap-1 shrink-0">
                    <button onclick="toggleEditVisit({{ $visit->id }})"
                            class="p-1.5 rounded-lg text-indigo-400 hover:text-indigo-600 hover:bg-indigo-50 transition-colors">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    </button>
                    <form method="POST" action="{{ route('field-visits.destroy', [$member, $visit]) }}"
                          data-confirm="هل أنت متأكد من حذف هذه الجولة الميدانية؟">
                        @csrf @method('DELETE')
                        <button type="submit" class="p-1.5 rounded-lg text-red-400 hover:text-red-600 hover:bg-red-50 transition-colors">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        </button>
                    </form>
                </div>
            </div>

            {{-- Edit form (hidden) --}}
            <div id="edit-visit-{{ $visit->id }}" class="hidden mt-4 pt-4 border-t border-gray-200">
                <form method="POST" action="{{ route('field-visits.update', [$member, $visit]) }}">
                    @csrf @method('PUT')
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">الحالة</label>
                            <select name="field_visit_status_id" class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-400">
                                <option value="">— غير محدد —</option>
                                @foreach($fieldVisitStatuses as $s)
                                    <option value="{{ $s->id }}" {{ $visit->field_visit_status_id == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">نوع البيت</label>
                            <select name="house_type_id" class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-400">
                                <option value="">— غير محدد —</option>
                                @foreach($houseTypes as $ht)
                                    <option value="{{ $ht->id }}" {{ $visit->house_type_id == $ht->id ? 'selected' : '' }}>{{ $ht->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">تاريخ الزيارة</label>
                            <input type="date" name="visit_date" value="{{ $visit->visit_date?->format('Y-m-d') }}"
                                   class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">اسم الزائر</label>
                            <input type="text" name="visitor" value="{{ $visit->visitor }}"
                                   class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">المبلغ المقدر (ل.س)</label>
                            <div class="flex gap-1.5">
                                <label class="flex items-center justify-center gap-1 px-3 py-2 rounded-xl border cursor-pointer text-xs font-bold transition-all has-[:checked]:bg-emerald-500 has-[:checked]:text-white has-[:checked]:border-emerald-500 bg-white text-gray-600 border-gray-200 shrink-0">
                                    <input type="radio" name="amount_operation" value="add" {{ ($visit->estimated_amount ?? 0) >= 0 ? 'checked' : '' }} class="hidden"> + إضافة
                                </label>
                                <label class="flex items-center justify-center gap-1 px-3 py-2 rounded-xl border cursor-pointer text-xs font-bold transition-all has-[:checked]:bg-red-500 has-[:checked]:text-white has-[:checked]:border-red-500 bg-white text-gray-600 border-gray-200 shrink-0">
                                    <input type="radio" name="amount_operation" value="subtract" {{ ($visit->estimated_amount ?? 0) < 0 ? 'checked' : '' }} class="hidden"> − إنقاص
                                </label>
                                <input type="number" name="estimated_amount" id="amount-{{ $visit->id }}"
                                       value="{{ abs($visit->estimated_amount ?? 0) }}" min="0" step="0.01"
                                       class="flex-1 min-w-0 border border-gray-200 rounded-xl px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-400 font-mono">
                            </div>
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">سبب المبلغ</label>
                            <input type="text" name="amount_reason" value="{{ $visit->amount_reason }}"
                                   placeholder="وصف موجز لسبب تحديد هذا المبلغ"
                                   class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">ملاحظات</label>
                            <textarea name="notes" rows="2"
                                      class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-400 resize-none">{{ $visit->notes }}</textarea>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">حالة البيت</label>
                            <select name="house_condition_id"
                                    class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-400">
                                <option value="">— بدون —</option>
                                @foreach($houseConditions as $hc)
                                    <option value="{{ $hc->id }}" {{ $visit->house_condition_id == $hc->id ? 'selected' : '' }}>{{ $hc->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex items-center gap-4">
                            <label class="inline-flex items-center gap-2 cursor-pointer mt-4">
                                <input type="hidden" name="has_video" value="0">
                                <input type="checkbox" name="has_video" value="1" {{ $visit->has_video ? 'checked' : '' }}
                                       class="w-4 h-4 text-rose-600 border-gray-300 rounded focus:ring-rose-400">
                                <span class="text-xs font-bold text-gray-600">يوجد فيديو</span>
                            </label>
                            <label class="inline-flex items-center gap-2 cursor-pointer mt-4">
                                <input type="hidden" name="has_special_case" value="0">
                                <input type="checkbox" name="has_special_case" value="1" {{ $visit->has_special_case ? 'checked' : '' }}
                                       class="w-4 h-4 text-orange-600 border-gray-300 rounded focus:ring-orange-400">
                                <span class="text-xs font-bold text-gray-600">حالة خاصة</span>
                            </label>
                        </div>
                    </div>
                    <div class="flex gap-2 mt-3">
                        <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold px-4 py-2 rounded-lg transition-colors">حفظ التعديلات</button>
                        <button type="button" onclick="toggleEditVisit({{ $visit->id }})"
                                class="text-xs text-gray-500 hover:text-gray-700 px-3 py-2 rounded-lg border border-gray-200 hover:bg-gray-50 transition-colors">إلغاء</button>
                    </div>
                </form>
            </div>
        </div>
        @empty
            <p class="text-sm text-gray-400 text-center py-4">لا توجد جولات ميدانية مسجّلة بعد.</p>
        @endforelse

        {{-- Add new visit form --}}
        <div class="border-t border-dashed border-gray-200 pt-4">
            <button onclick="toggleAddVisit()" id="add-visit-btn"
                    class="w-full flex items-center justify-center gap-3 font-bold text-indigo-600 hover:text-indigo-800 md:w-auto md:justify-start bg-indigo-50 hover:bg-indigo-100 md:bg-transparent md:hover:bg-transparent border-2 border-indigo-200 border-dashed md:border-0 rounded-2xl px-4 py-4 md:px-0 md:py-0 transition-colors text-base md:text-sm md:font-semibold md:gap-2">
                <svg class="w-6 h-6 md:w-4 md:h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                إضافة جولة ميدانية
            </button>
            <div id="add-visit-form" class="hidden mt-4">
                <form method="POST" action="{{ route('field-visits.store', $member) }}">
                    @csrf
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">الحالة</label>
                            <select name="field_visit_status_id" class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-400">
                                <option value="">— غير محدد —</option>
                                @foreach($fieldVisitStatuses as $s)
                                    <option value="{{ $s->id }}">{{ $s->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">نوع البيت</label>
                            <select name="house_type_id" class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-400">
                                <option value="">— غير محدد —</option>
                                @foreach($houseTypes as $ht)
                                    <option value="{{ $ht->id }}">{{ $ht->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">تاريخ الزيارة</label>
                            <input type="date" name="visit_date" value="{{ now()->format('Y-m-d') }}"
                                   class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">اسم الزائر</label>
                            <input type="text" name="visitor" placeholder="الاسم الكامل للزائر"
                                   class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">المبلغ (ل.س)</label>
                            <div class="flex gap-1.5">
                                <label class="flex items-center justify-center gap-1 px-3 py-2 rounded-xl border cursor-pointer text-xs font-bold transition-all has-[:checked]:bg-emerald-500 has-[:checked]:text-white has-[:checked]:border-emerald-500 bg-white text-gray-600 border-gray-200 shrink-0">
                                    <input type="radio" name="amount_operation" value="add" checked class="hidden"> + إضافة
                                </label>
                                <label class="flex items-center justify-center gap-1 px-3 py-2 rounded-xl border cursor-pointer text-xs font-bold transition-all has-[:checked]:bg-red-500 has-[:checked]:text-white has-[:checked]:border-red-500 bg-white text-gray-600 border-gray-200 shrink-0">
                                    <input type="radio" name="amount_operation" value="subtract" class="hidden"> − إنقاص
                                </label>
                                <input type="number" name="estimated_amount" min="0" step="0.01" placeholder="0"
                                       class="flex-1 border border-gray-200 rounded-xl px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-400 font-mono">
                            </div>
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">سبب المبلغ</label>
                            <input type="text" name="amount_reason" placeholder="وصف موجز لسبب تحديد هذا المبلغ"
                                   class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">ملاحظات</label>
                            <textarea name="notes" rows="2" placeholder="ملاحظات الجولة..."
                                      class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-400 resize-none"></textarea>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">حالة البيت</label>
                            <select name="house_condition_id"
                                    class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-400">
                                <option value="">— بدون —</option>
                                @foreach($houseConditions as $hc)
                                    <option value="{{ $hc->id }}">{{ $hc->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex items-center gap-4">
                            <label class="inline-flex items-center gap-2 cursor-pointer mt-4">
                                <input type="hidden" name="has_video" value="0">
                                <input type="checkbox" name="has_video" value="1"
                                       class="w-4 h-4 text-rose-600 border-gray-300 rounded focus:ring-rose-400">
                                <span class="text-xs font-bold text-gray-600">يوجد فيديو</span>
                            </label>
                            <label class="inline-flex items-center gap-2 cursor-pointer mt-4">
                                <input type="hidden" name="has_special_case" value="0">
                                <input type="checkbox" name="has_special_case" value="1"
                                       class="w-4 h-4 text-orange-600 border-gray-300 rounded focus:ring-orange-400">
                                <span class="text-xs font-bold text-gray-600">حالة خاصة</span>
                            </label>
                        </div>
                    </div>
                    <div class="flex gap-2 mt-3">
                        <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-bold px-5 py-2 rounded-xl transition-colors">إضافة الجولة</button>
                        <button type="button" onclick="toggleAddVisit()"
                                class="text-sm text-gray-500 hover:text-gray-700 px-4 py-2 rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">إلغاء</button>
                    </div>
                </form>
            </div>
        </div>

    </div>
</div>

{{-- ── أرشيف الصور ── --}}
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden mt-6">
        <div class="flex items-center justify-between bg-gradient-to-l from-violet-50 to-purple-50 border-b border-violet-100 px-6 py-4">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-violet-100 flex items-center justify-center">
                    <svg class="w-5 h-5 text-violet-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                    </svg>
                </div>
                <div>
                    <h2 class="text-base font-bold text-violet-800">أرشيف الصور والمستندات</h2>
                    <p class="text-xs text-violet-400 mt-0.5">
                        {{ $member->images->count() ? $member->images->count() . ' ملف مرفق' : 'لا توجد ملفات مرفقة' }}
                    </p>
                </div>
            </div>
            <button onclick="document.getElementById('upload-panel').classList.toggle('hidden')"
                    class="flex items-center gap-2 text-sm bg-violet-600 hover:bg-violet-700 text-white font-semibold px-4 py-2 rounded-xl transition-colors shadow-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                </svg>
                رفع ملف
            </button>
        </div>

        {{-- Upload form (hidden by default) --}}
        <div id="upload-panel" class="hidden border-b border-violet-100 bg-violet-50/50 px-6 py-5">
            @if(session('upload_success'))
                <div class="mb-4 flex items-center gap-2 bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm rounded-xl px-4 py-3">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                    </svg>
                    {{ session('upload_success') }}
                </div>
            @endif
            <form action="{{ route('member-images.store', $member) }}" method="POST" enctype="multipart/form-data"
                  class="flex flex-col sm:flex-row gap-4 items-start sm:items-end">
                @csrf
                <div class="flex-1">
                    <label class="block text-sm font-semibold text-gray-500 mb-1.5">الملف <span class="text-red-400">*</span></label>
                    <input type="file" name="image" accept="image/*,.pdf" required
                           class="block w-full text-sm text-gray-600 file:mr-0 file:ml-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-violet-100 file:text-violet-700 hover:file:bg-violet-200 border border-gray-200 rounded-xl bg-white px-2 py-2 cursor-pointer transition">
                    @error('image')
                        <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full sm:w-64">
                    <label class="block text-sm font-semibold text-gray-500 mb-1.5">وصف الملف (اختياري)</label>
                    <input type="text" name="title" value="{{ old('title') }}" placeholder="مثال: هوية شخصية..."
                           class="w-full text-sm border border-gray-200 rounded-xl px-3 py-2.5 bg-white focus:outline-none focus:ring-2 focus:ring-violet-400 transition">
                </div>
                <button type="submit"
                        class="flex items-center gap-2 bg-violet-600 hover:bg-violet-700 text-white text-sm font-bold px-6 py-2.5 rounded-xl transition-colors shadow-sm shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                    </svg>
                    رفع
                </button>
            </form>
            <p class="text-xs text-gray-400 mt-3">الأنواع المدعومة: JPG, PNG, GIF, WEBP, PDF — الحجم الأقصى: 10 ميغابايت</p>
        </div>

        {{-- Gallery --}}
        <div class="p-6">
            @if($member->images->isEmpty())
                <div class="flex flex-col items-center justify-center py-16 text-center">
                    <div class="w-20 h-20 rounded-2xl bg-gray-100 flex items-center justify-center mb-4">
                        <svg class="w-10 h-10 text-gray-300" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3 18h18M3.75 4.5h16.5a1.5 1.5 0 011.5 1.5v12a1.5 1.5 0 01-1.5 1.5H3.75a1.5 1.5 0 01-1.5-1.5V6a1.5 1.5 0 011.5-1.5z"/>
                        </svg>
                    </div>
                    <p class="text-base text-gray-400 font-semibold">لا توجد صور أو مستندات مرفقة</p>
                    <p class="text-sm text-gray-300 mt-1">استخدم زر "رفع ملف" لإضافة أول مستند</p>
                </div>
            @else
                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-5">
                    @foreach($member->images as $img)
                        <div class="group relative bg-gray-50 rounded-2xl border border-gray-100 overflow-hidden hover:border-violet-300 hover:shadow-lg transition-all">
                            {{-- Thumbnail --}}
                            @if($img->isImage())
                                <a href="{{ $img->url }}" target="_blank" class="block overflow-hidden bg-gray-100" style="height: 200px">
                                    <img src="{{ $img->url }}" alt="{{ $img->title ?? $img->file_name }}"
                                         class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300 cursor-zoom-in">
                                </a>
                            @else
                                <a href="{{ $img->url }}" target="_blank"
                                   class="flex flex-col items-center justify-center bg-red-50 hover:bg-red-100 transition-colors cursor-pointer" style="height: 200px">
                                    <svg class="w-14 h-14 text-red-400 mb-2" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/>
                                    </svg>
                                    <span class="text-sm font-bold text-red-500 uppercase tracking-widest">PDF</span>
                                </a>
                            @endif

                            {{-- Info bar --}}
                            <div class="px-4 py-3 border-t border-gray-100 bg-white">
                                <p class="text-sm font-semibold text-gray-700 truncate" title="{{ $img->title ?? $img->file_name }}">
                                    {{ $img->title ?: $img->file_name }}
                                </p>
                                <div class="flex items-center justify-between mt-1.5">
                                    <span class="text-xs text-gray-400">{{ $img->file_size_human }}</span>
                                    <span class="text-xs text-gray-400">{{ $img->created_at->format('d/m/Y') }}</span>
                                </div>
                                @if($img->uploader)
                                    <p class="text-xs text-violet-400 truncate mt-1">{{ $img->uploader->name }}</p>
                                @endif
                            </div>

                            {{-- Delete button --}}
                            <form action="{{ route('member-images.destroy', $img) }}" method="POST"
                                  onsubmit="return confirm('هل أنت متأكد من حذف هذا الملف؟')"
                                  class="absolute top-2.5 left-2.5 opacity-0 group-hover:opacity-100 transition-opacity">
                                @csrf
                                @method('DELETE')
                                <button type="submit"
                                        class="w-8 h-8 flex items-center justify-center bg-red-500 hover:bg-red-600 text-white rounded-lg shadow-lg transition-colors">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                    </svg>
                                </button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

{{-- ── ملاحظات المستفيد ── --}}
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden mt-6">
        <div class="flex items-center justify-between bg-gradient-to-l from-emerald-50 to-teal-50 border-b border-emerald-100 px-6 py-4">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-emerald-100 flex items-center justify-center">
                    <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                    </svg>
                </div>
                <div>
                    <h2 class="text-base font-bold text-emerald-800">الملاحظات</h2>
                    <p class="text-xs text-emerald-400 mt-0.5">
                        {{ $member->caseNotes->count() ? $member->caseNotes->count() . ' ملاحظة' : 'لا توجد ملاحظات' }}
                    </p>
                </div>
            </div>
            <a href="{{ route('notes.create', ['member' => $member->id]) }}"
               class="flex items-center gap-2 text-sm bg-emerald-600 hover:bg-emerald-700 text-white font-semibold px-4 py-2 rounded-xl transition-colors shadow-sm shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                </svg>
                ملاحظة
            </a>
        </div>

        <div class="p-4 sm:p-6">
            @forelse($member->caseNotes as $note)
                <a href="{{ route('notes.show', $note) }}"
                   class="block rounded-xl border border-gray-100 hover:border-emerald-200 hover:bg-emerald-50/30 transition-colors p-4 {{ !$loop->last ? 'mb-3' : '' }}">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1.5 text-xs text-gray-400">
                        @include('notes._category-badge', ['note' => $note])
                        @if($note->pinned)
                            <svg class="w-3.5 h-3.5 text-amber-500" fill="currentColor" viewBox="0 0 20 20"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.286 3.958a1 1 0 00.95.69h4.162c.969 0 1.371 1.24.588 1.81l-3.368 2.447a1 1 0 00-.363 1.118l1.287 3.958c.3.922-.755 1.688-1.539 1.118l-3.367-2.447a1 1 0 00-1.176 0l-3.367 2.447c-.784.57-1.838-.196-1.539-1.118l1.287-3.958a1 1 0 00-.363-1.118L2.343 9.385c-.783-.57-.38-1.81.588-1.81h4.162a1 1 0 00.951-.69l1.286-3.958z"/></svg>
                        @endif
                        <span>{{ $note->creator?->name ?? '—' }}</span>
                        <span class="w-1 h-1 rounded-full bg-gray-300"></span>
                        <span title="{{ $note->exactDate() }}">{{ $note->relativeDate() }}</span>
                        @if($note->attachments_count)
                            <span class="inline-flex items-center gap-1 mr-auto">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                                {{ $note->attachments_count }}
                            </span>
                        @endif
                    </div>
                    @if($note->title)
                        <p class="text-sm font-bold text-gray-800 mt-2">{{ $note->title }}</p>
                    @endif
                    <p class="text-sm text-gray-600 leading-relaxed whitespace-pre-line line-clamp-2 mt-1">{{ $note->body }}</p>
                </a>
            @empty
                <div class="flex flex-col items-center justify-center py-12 text-center">
                    <div class="w-16 h-16 rounded-2xl bg-gray-100 flex items-center justify-center mb-3">
                        <svg class="w-8 h-8 text-gray-300" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                        </svg>
                    </div>
                    <p class="text-sm text-gray-400 font-semibold">لا توجد ملاحظات لهذا المستفيد</p>
                    <p class="text-xs text-gray-300 mt-1">استخدم زر "ملاحظة" لتسجيل أول ملاحظة</p>
                </div>
            @endforelse
        </div>
    </div>

{{-- Auto-open upload panel on validation errors or after upload --}}
@if($errors->has('image') || session('upload_success'))
<script>document.getElementById('upload-panel').classList.remove('hidden');</script>
@endif

<script>
function toggleAddVisit() {
    const form = document.getElementById('add-visit-form');
    const btn  = document.getElementById('add-visit-btn');
    form.classList.toggle('hidden');
    btn.classList.toggle('hidden');
}
function toggleEditVisit(id) {
    document.getElementById('edit-visit-' + id).classList.toggle('hidden');
}
function adjustVisitAmount(inputId, delta) {
    const input = document.getElementById(inputId);
    const current = parseFloat(input.value) || 0;
    input.value = current + delta;
}
function toggleAdjust(id) {
    const el = document.getElementById('adjust-' + id);
    el.classList.toggle('hidden');
    if (!el.classList.contains('hidden')) {
        el.querySelector('input[name="amount"]').focus();
    }
}
function toggleAddressEdit() {
    document.getElementById('address-form').classList.toggle('hidden');
    document.getElementById('address-display').classList.toggle('hidden');
}
function toggleRegionEdit() {
    document.getElementById('region-form').classList.toggle('hidden');
    document.getElementById('region-display').classList.toggle('hidden');
    if (!document.getElementById('region-form').classList.contains('hidden')) {
        setTimeout(() => document.getElementById('region-search').focus(), 50);
    }
}

function toggleSectorEdit() {
    const form = document.getElementById('sector-form');
    const disp = document.getElementById('sector-display');
    form.classList.toggle('hidden');
    disp.classList.toggle('hidden');
    if (!form.classList.contains('hidden')) {
        setTimeout(() => document.getElementById('sector-search-input')?.focus(), 50);
    }
}

function openSectorDrop() {
    document.getElementById('sector-drop').classList.remove('hidden');
}
function closeSectorDrop() {
    setTimeout(() => document.getElementById('sector-drop')?.classList.add('hidden'), 150);
}
function selectSector(id, name) {
    document.getElementById('sector-hidden-val').value = id;
    document.getElementById('sector-search-input').value = name === '— بدون قطاع —' ? '' : name;
    document.getElementById('sector-drop').classList.add('hidden');
}
function clearSector() {
    document.getElementById('sector-hidden-val').value = '';
    document.getElementById('sector-search-input').value = '';
    filterSectors('');
}
function filterSectors(q) {
    const term = q.trim().toLowerCase();
    let visible = 0;
    document.querySelectorAll('#sector-drop .sector-opt').forEach(btn => {
        const name = (btn.dataset.name || '').toLowerCase();
        const show = !term || name.includes(term);
        btn.style.display = show ? '' : 'none';
        if (show && btn.dataset.id) visible++;
    });
    const noResult = document.getElementById('sector-no-result');
    noResult.classList.toggle('hidden', visible > 0 || !term);
    openSectorDrop();
}

function toggleRegionDropdown(e) {
    e.stopPropagation();
    const panel = document.getElementById('region-panel');
    const isHidden = panel.classList.contains('hidden');
    panel.classList.toggle('hidden', !isHidden);
    document.getElementById('region-chevron').style.transform = isHidden ? 'rotate(180deg)' : '';
    if (isHidden) {
        const s = document.getElementById('region-search');
        s.value = '';
        filterRegions('');
        setTimeout(() => s.focus(), 50);
    }
}

function selectRegion(id, name) {
    document.getElementById('region-id-input').value = id;
    const lbl = document.getElementById('region-selected-label');
    lbl.textContent = name;
    lbl.className = id ? 'truncate text-gray-800 font-medium' : 'truncate text-gray-400';
    document.getElementById('region-panel').classList.add('hidden');
    document.getElementById('region-chevron').style.transform = '';
}

function filterRegions(q) {
    q = q.toLowerCase().trim();
    let visible = 0;
    document.querySelectorAll('#region-list .region-opt').forEach((li, i) => {
        if (i === 0) { li.style.display = q ? 'none' : ''; return; } // "بدون منطقة" row
        const btn = li.querySelector('button');
        const match = !q || (btn.dataset.name || '').includes(q);
        li.style.display = match ? '' : 'none';
        if (match) visible++;
    });
    document.getElementById('region-no-results').classList.toggle('hidden', visible > 0 || !q);
}

document.addEventListener('click', function(e) {
    const dd = document.getElementById('region-dropdown');
    if (dd && !dd.contains(e.target)) {
        document.getElementById('region-panel')?.classList.add('hidden');
        const ch = document.getElementById('region-chevron');
        if (ch) ch.style.transform = '';
    }
});
</script>

{{-- ── Map Modal ── --}}
<div id="map-modal" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true">
    <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" onclick="closeMapModal()"></div>
    <div class="absolute inset-4 sm:inset-8 md:inset-16 bg-white rounded-2xl shadow-2xl flex flex-col overflow-hidden">
        {{-- Header --}}
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-xl bg-gradient-to-br from-green-500 to-teal-600 flex items-center justify-center">
                    <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-black text-gray-800">الموقع الجغرافي</h3>
                    <p class="text-xs text-gray-400">{{ $member->full_name }}</p>
                </div>
            </div>
            <button onclick="closeMapModal()" class="text-gray-400 hover:text-gray-600 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        {{-- Coordinate inputs + save form --}}
        <form method="POST" action="{{ route('members.location.update', $member) }}" class="px-5 py-3 border-b border-gray-100 flex items-end gap-3 flex-wrap">
            @csrf
            @method('PATCH')
            <div class="flex-1 min-w-[140px]">
                <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">خط العرض</label>
                <input type="number" name="latitude" id="modal_latitude" step="0.0000001"
                       value="{{ $member->latitude }}" placeholder="33.5138" dir="ltr"
                       class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-teal-400 font-mono"
                       oninput="syncModalMapFromInputs()">
            </div>
            <div class="flex-1 min-w-[140px]">
                <label class="block text-xs font-bold text-gray-500 uppercase tracking-wide mb-1">خط الطول</label>
                <input type="number" name="longitude" id="modal_longitude" step="0.0000001"
                       value="{{ $member->longitude }}" placeholder="36.2765" dir="ltr"
                       class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-teal-400 font-mono"
                       oninput="syncModalMapFromInputs()">
            </div>
            <div class="flex gap-2">
                <button type="submit"
                        class="flex items-center gap-2 bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold px-4 py-2 rounded-xl transition-colors shadow-sm">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                    </svg>
                    حفظ
                </button>
                @if($member->latitude && $member->longitude)
                    <a href="https://www.openstreetmap.org/?mlat={{ $member->latitude }}&mlon={{ $member->longitude }}&zoom=16"
                       target="_blank" rel="noopener"
                       class="flex items-center gap-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-medium px-3 py-2 rounded-xl transition-colors">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                        </svg>
                        فتح في OSM
                    </a>
                @endif
            </div>
        </form>

        <p class="text-xs text-gray-400 px-5 py-2">انقر على الخريطة لتحديد الموقع، أو اسحب العلامة، أو أدخل الإحداثيات يدوياً.</p>

        {{-- Map --}}
        <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
        <div id="modal-map" class="flex-1 min-h-0"></div>
    </div>
</div>

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
(function () {
    const defaultLat = 33.5138, defaultLng = 36.2765, defaultZoom = 8;
    let modalMap = null, modalMarker = null;

    window.openMapModal = function () {
        document.getElementById('map-modal').classList.remove('hidden');
        document.body.style.overflow = 'hidden';

        if (!modalMap) {
            const latVal = parseFloat(document.getElementById('modal_latitude').value);
            const lngVal = parseFloat(document.getElementById('modal_longitude').value);
            const hasCoords = !isNaN(latVal) && !isNaN(lngVal);
            const initLat = hasCoords ? latVal : defaultLat;
            const initLng = hasCoords ? lngVal : defaultLng;
            const initZoom = hasCoords ? 14 : defaultZoom;

            modalMap = L.map('modal-map').setView([initLat, initLng], initZoom);

            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
                maxZoom: 19,
            }).addTo(modalMap);

            if (hasCoords) {
                modalMarker = L.marker([initLat, initLng], { draggable: true }).addTo(modalMap);
                modalMarker.on('dragend', updateInputsFromMarker);
            }

            modalMap.on('click', function (e) {
                const { lat, lng } = e.latlng;
                setModalCoords(lat, lng);
            });
        } else {
            modalMap.invalidateSize();
        }
    };

    window.closeMapModal = function () {
        document.getElementById('map-modal').classList.add('hidden');
        document.body.style.overflow = '';
    };

    function setModalCoords(lat, lng) {
        document.getElementById('modal_latitude').value  = lat.toFixed(7);
        document.getElementById('modal_longitude').value = lng.toFixed(7);
        if (modalMarker) {
            modalMarker.setLatLng([lat, lng]);
        } else {
            modalMarker = L.marker([lat, lng], { draggable: true }).addTo(modalMap);
            modalMarker.on('dragend', updateInputsFromMarker);
        }
        modalMap.setView([lat, lng], Math.max(modalMap.getZoom(), 14));
    }

    function updateInputsFromMarker() {
        const pos = modalMarker.getLatLng();
        document.getElementById('modal_latitude').value  = pos.lat.toFixed(7);
        document.getElementById('modal_longitude').value = pos.lng.toFixed(7);
    }

    window.syncModalMapFromInputs = function () {
        if (!modalMap) return;
        const lat = parseFloat(document.getElementById('modal_latitude').value);
        const lng = parseFloat(document.getElementById('modal_longitude').value);
        if (isNaN(lat) || isNaN(lng)) return;
        if (lat < -90 || lat > 90 || lng < -180 || lng > 180) return;
        setModalCoords(lat, lng);
    };

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeMapModal();
    });
})();
</script>
@endpush

@endsection
