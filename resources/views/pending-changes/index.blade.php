@extends('layouts.app')

@section('title', 'طلبات التعديل — مسالك النور')
@section('max-width', 'max-w-6xl')

@section('breadcrumb')
    <span class="text-gray-700">طلبات التعديل</span>
@endsection

@section('content')

{{-- Hero --}}
<div class="relative bg-gradient-to-l from-amber-500 via-orange-500 to-amber-600 rounded-3xl p-6 mb-6 overflow-hidden shadow-lg">
    <div class="absolute inset-0 opacity-10">
        <div class="absolute -top-6 -left-6 w-40 h-40 bg-white rounded-full"></div>
        <div class="absolute -bottom-10 left-20 w-56 h-56 bg-white rounded-full"></div>
    </div>
    <div class="relative flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-black text-white mb-1">طلبات التعديل والموافقة</h1>
            <p class="text-amber-100 text-sm">
                الطلبات المعلّقة:
                <span class="font-black text-white text-lg mx-1">{{ $pendingCount }}</span>
                طلب بانتظار المراجعة
            </p>
        </div>
        <div class="w-14 h-14 bg-white/20 rounded-2xl flex items-center justify-center">
            <svg class="w-7 h-7 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
            </svg>
        </div>
    </div>
</div>

{{-- Stats row --}}
@php $hasActiveFilters = $modelType !== '' || $requestedBy !== '' || $dateFrom !== '' || $dateTo !== '' || $visitorName !== ''; @endphp
<div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm px-5 py-4 flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-gray-100 flex items-center justify-center shrink-0">
            <svg class="w-5 h-5 text-gray-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
        </div>
        <div>
            <p class="text-xs text-gray-400 font-medium flex items-center gap-1">
                الإجمالي
                @if($hasActiveFilters)
                    <span class="text-[10px] bg-amber-100 text-amber-600 rounded-full px-1.5 font-bold">مفلتر</span>
                @endif
            </p>
            <p class="text-2xl font-black text-gray-700">{{ number_format($totalCount) }}</p>
        </div>
    </div>
    <div class="bg-white rounded-2xl border border-amber-100 shadow-sm px-5 py-4 flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-amber-100 flex items-center justify-center shrink-0">
            <span class="w-2.5 h-2.5 bg-amber-500 rounded-full animate-pulse"></span>
        </div>
        <div>
            <p class="text-xs text-amber-500 font-medium">معلّقة</p>
            <p class="text-2xl font-black text-amber-600">{{ number_format($pendingCount) }}</p>
        </div>
    </div>
    <div class="bg-white rounded-2xl border border-emerald-100 shadow-sm px-5 py-4 flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-emerald-100 flex items-center justify-center shrink-0">
            <svg class="w-5 h-5 text-emerald-500" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
        </div>
        <div>
            <p class="text-xs text-emerald-500 font-medium">موافق عليها</p>
            <p class="text-2xl font-black text-emerald-600">{{ number_format($approvedCount) }}</p>
        </div>
    </div>
    <div class="bg-white rounded-2xl border border-red-100 shadow-sm px-5 py-4 flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-red-100 flex items-center justify-center shrink-0">
            <svg class="w-5 h-5 text-red-400" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
        </div>
        <div>
            <p class="text-xs text-red-400 font-medium">مرفوضة</p>
            <p class="text-2xl font-black text-red-500">{{ number_format($rejectedCount) }}</p>
        </div>
    </div>
</div>

{{-- Alerts --}}
@if(session('success'))
    <div class="mb-5 flex items-center gap-2 bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm rounded-xl px-4 py-3">
        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
        </svg>
        {{ session('success') }}
    </div>
@endif

{{-- Status tabs --}}
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm mb-6">
    <div class="flex border-b border-gray-100">
        @foreach(['pending' => ['label' => 'معلّقة', 'color' => 'amber'], 'approved' => ['label' => 'موافق عليها', 'color' => 'emerald'], 'rejected' => ['label' => 'مرفوضة', 'color' => 'red']] as $s => $info)
            <a href="{{ route('pending-changes.index', array_filter(['status' => $s, 'date_from' => $dateFrom, 'date_to' => $dateTo, 'model_type' => $modelType, 'requested_by' => $requestedBy, 'visitor_name' => $visitorName], fn($v) => $v !== '')) }}"
               class="flex-1 text-center py-3.5 text-sm font-semibold transition-colors border-b-2 {{ $status === $s ? 'border-'.$info['color'].'-500 text-'.$info['color'].'-600 bg-'.$info['color'].'-50/50' : 'border-transparent text-gray-400 hover:text-gray-600' }}">
                {{ $info['label'] }}
                @if($s === 'pending' && $pendingCount > 0)
                    <span class="mr-1 bg-amber-500 text-white text-xs font-black rounded-full px-1.5 py-0.5">{{ $pendingCount }}</span>
                @endif
            </a>
        @endforeach
    </div>

    {{-- Filters bar --}}
    <div class="flex flex-col gap-3 px-4 py-3 border-b border-gray-100 bg-gray-50/50">

        {{-- Model type filter (links) --}}
        <div class="flex items-center gap-2 flex-wrap">
            <span class="text-xs font-semibold text-gray-500 shrink-0">نوع التعديل:</span>
            @php
            $modelTypes = [
                ''                    => 'الكل',
                'member'              => 'مستفيد',
                'field_visit'         => 'جولة ميدانية',
                'donation'            => 'تبرع',
                'member_image'        => 'ملف / صورة',
                'note'                => 'ملاحظة',
                'note_attachment'     => 'مرفق ملاحظة',
                'marital_status'      => 'حالة اجتماعية',
                'association'         => 'جمعية',
                'verification_status' => 'حالة تحقق',
                'final_status'        => 'حالة خاصة',
            ];
            @endphp
            @foreach($modelTypes as $val => $lbl)
                <a href="{{ route('pending-changes.index', array_filter(['status' => $status, 'model_type' => $val, 'date_from' => $dateFrom, 'date_to' => $dateTo, 'requested_by' => $requestedBy, 'visitor_name' => $visitorName], fn($v) => $v !== '')) }}"
                   class="px-3 py-1.5 rounded-xl border text-xs font-semibold transition-all
                       {{ $modelType === $val
                           ? 'bg-amber-500 text-white border-amber-500'
                           : 'bg-white text-gray-600 border-gray-200 hover:border-amber-400 hover:text-amber-700' }}">
                    {{ $lbl }}
                </a>
            @endforeach
        </div>

        {{-- Requester + Visitor + Date range (single form) --}}
        <form method="GET" action="{{ route('pending-changes.index') }}" class="flex items-center gap-2 flex-wrap">
            <input type="hidden" name="status" value="{{ $status }}">
            <input type="hidden" name="model_type" value="{{ $modelType }}">

            {{-- Requester select --}}
            <span class="text-xs font-semibold text-gray-500 shrink-0">مقدّم الطلب:</span>
            <select name="requested_by"
                    class="text-sm border border-gray-200 rounded-xl px-3 py-1.5 bg-white focus:outline-none focus:ring-2 focus:ring-amber-400 transition min-w-[140px]">
                <option value="">الكل</option>
                @foreach($usersList as $u)
                    <option value="{{ $u->id }}" {{ $requestedBy == $u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                @endforeach
            </select>

            <span class="text-xs text-gray-300 mx-1">|</span>

            {{-- Visitor name --}}
            <span class="text-xs font-semibold text-gray-500 shrink-0">اسم الزائر:</span>
            <input type="text" name="visitor_name" value="{{ $visitorName }}"
                   placeholder="ابحث بالاسم..."
                   class="text-sm border rounded-xl px-3 py-1.5 bg-white focus:outline-none focus:ring-2 focus:ring-amber-400 transition min-w-[140px]
                          {{ $visitorName !== '' ? 'border-amber-400 bg-amber-50/40' : 'border-gray-200' }}">

            <span class="text-xs text-gray-300 mx-1">|</span>

            {{-- Date range --}}
            <span class="text-xs font-semibold text-gray-500 shrink-0">تاريخ الإضافة:</span>
            <input type="date" name="date_from" value="{{ $dateFrom }}"
                   class="text-sm border border-gray-200 rounded-xl px-3 py-1.5 bg-white focus:outline-none focus:ring-2 focus:ring-amber-400 transition">
            <span class="text-xs text-gray-400">—</span>
            <input type="date" name="date_to" value="{{ $dateTo }}"
                   class="text-sm border border-gray-200 rounded-xl px-3 py-1.5 bg-white focus:outline-none focus:ring-2 focus:ring-amber-400 transition">
            <button type="submit"
                    class="text-sm bg-amber-500 hover:bg-amber-600 text-white font-semibold px-3 py-1.5 rounded-xl transition-colors">
                تطبيق
            </button>
            @if($dateFrom !== '' || $dateTo !== '' || $modelType !== '' || $requestedBy !== '' || $visitorName !== '')
                <a href="{{ route('pending-changes.index', ['status' => $status]) }}"
                   class="text-sm text-gray-400 hover:text-gray-600 underline">مسح الكل</a>
            @endif
        </form>

    </div>

    {{-- Result count --}}
    @if($hasActiveFilters)
        <div class="px-4 py-2.5 border-b border-gray-100 bg-amber-50/40 flex items-center gap-2">
            <svg class="w-4 h-4 text-amber-500 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2a1 1 0 01-.293.707L13 13.414V19a1 1 0 01-.553.894l-4 2A1 1 0 017 21v-7.586L3.293 6.707A1 1 0 013 6V4z"/>
            </svg>
            <span class="text-sm text-gray-600">
                نتائج الفلتر:
                <span class="font-black text-amber-600 mx-1">{{ number_format($changes->total()) }}</span>
                طلب
            </span>
        </div>
    @endif

    {{-- Bulk action toolbar (pending only) --}}
    @if($status === 'pending' && !$changes->isEmpty())
    <div id="bulk-bar" class="hidden items-center gap-3 px-4 py-2.5 border-b border-amber-100 bg-amber-50/60">
        <span class="text-xs font-bold text-amber-700">
            <span id="bulk-count">0</span> طلب محدد
        </span>
        <div class="flex items-center gap-2 mr-auto">
            <form id="bulk-approve-form" action="{{ route('pending-changes.bulk-approve') }}" method="POST">
                @csrf
                <div id="bulk-approve-ids"></div>
                <button type="submit"
                        onclick="return confirm('الموافقة على الطلبات المحددة؟')"
                        class="flex items-center gap-1.5 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold px-3 py-1.5 rounded-xl transition-colors shadow-sm">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                    </svg>
                    موافقة جماعية
                </button>
            </form>
            <form id="bulk-reject-form" action="{{ route('pending-changes.bulk-reject') }}" method="POST">
                @csrf
                <div id="bulk-reject-ids"></div>
                <button type="submit"
                        onclick="return confirm('رفض الطلبات المحددة؟')"
                        class="flex items-center gap-1.5 bg-red-500 hover:bg-red-600 text-white text-xs font-bold px-3 py-1.5 rounded-xl transition-colors shadow-sm">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                    رفض جماعي
                </button>
            </form>
            <button onclick="clearSelection()"
                    class="text-xs text-gray-400 hover:text-gray-600 font-medium underline">
                إلغاء التحديد
            </button>
        </div>
    </div>
    @endif

    {{-- Table --}}
    @if($changes->isEmpty())
        <div class="flex flex-col items-center justify-center py-16 text-center">
            <div class="w-14 h-14 bg-gray-100 rounded-2xl flex items-center justify-center mb-3">
                <svg class="w-7 h-7 text-gray-300" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                </svg>
            </div>
            <p class="text-gray-400 font-medium">لا توجد طلبات في هذه الفئة</p>
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="bg-gray-50/70 border-b border-gray-100">
                        @if($status === 'pending')
                        <th class="px-4 py-3.5 w-10">
                            <input type="checkbox" id="select-all"
                                   class="w-4 h-4 rounded border-gray-300 text-amber-500 focus:ring-amber-400 cursor-pointer"
                                   onchange="toggleAll(this)">
                        </th>
                        @endif
                        <th class="text-right font-semibold text-gray-500 px-5 py-3.5">#</th>
                        <th class="text-right font-semibold text-gray-500 px-5 py-3.5">نوع الطلب</th>
                        <th class="text-right font-semibold text-gray-500 px-5 py-3.5">العنصر</th>
                        <th class="text-right font-semibold text-gray-500 px-5 py-3.5">مقدّم الطلب</th>
                        <th class="text-right font-semibold text-gray-500 px-5 py-3.5">التاريخ</th>
                        <th class="text-right font-semibold text-gray-500 px-5 py-3.5">الحالة</th>
                        <th class="px-5 py-3.5"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach($changes as $change)
                        <tr class="hover:bg-gray-50 transition-colors bulk-row" data-id="{{ $change->id }}">
                            @if($status === 'pending')
                            <td class="px-4 py-4">
                                <input type="checkbox" value="{{ $change->id }}"
                                       class="bulk-cb w-4 h-4 rounded border-gray-300 text-amber-500 focus:ring-amber-400 cursor-pointer"
                                       onchange="onCheckChange()">
                            </td>
                            @endif
                            <td class="px-5 py-4 text-gray-400 font-mono text-xs">{{ $change->id }}</td>
                            <td class="px-5 py-4">
                                @php
                                    $actionColors = ['create' => 'emerald', 'update' => 'blue', 'delete' => 'red', 'bulk_amount' => 'violet', 'bulk_delete' => 'rose', 'bulk_update' => 'indigo'];
                                    $ac = $actionColors[$change->action] ?? 'gray';
                                @endphp
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-{{ $ac }}-50 text-{{ $ac }}-700 border border-{{ $ac }}-100">
                                    {{ $change->actionLabel() }} {{ $change->modelLabel() }}
                                </span>
                            </td>
                            <td class="px-5 py-4 font-semibold text-gray-800">
                                {{ $change->payload['full_name'] ?? $change->payload['member_name'] ?? $change->payload['note_label'] ?? $change->getAttribute('original')['full_name'] ?? $change->getAttribute('original')['member_name'] ?? '—' }}
                                @php
                                    $memberId = $change->model_type === 'member'
                                        ? $change->model_id
                                        : ($change->payload['member_id'] ?? $change->getAttribute('original')['member_id'] ?? null);
                                    $dossier = $dossierMap[$memberId]
                                        ?? $visitDossierMap[$change->model_id]
                                        ?? ($change->payload['dossier_number'] ?? $change->getAttribute('original')['dossier_number'] ?? null);
                                @endphp
                                @if($dossier)
                                    <span class="text-xs text-emerald-600 font-bold bg-emerald-50 border border-emerald-100 rounded-full px-2 py-0.5 mr-1">ملف {{ $dossier }}</span>
                                @endif
                            </td>
                            <td class="px-5 py-4 text-gray-600">{{ $change->requester?->name ?? '—' }}</td>
                            <td class="px-5 py-4 text-gray-500 text-xs">{{ $change->created_at->format('d/m/Y H:i') }}</td>
                            <td class="px-5 py-4">
                                @if($change->isPending())
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                        <span class="w-1.5 h-1.5 bg-amber-500 rounded-full animate-pulse"></span>
                                        معلّق
                                    </span>
                                @elseif($change->isApproved())
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-100">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                        موافق عليه
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-red-50 text-red-600 border border-red-100">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                        مرفوض
                                    </span>
                                @endif
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-3">
                                    <a href="{{ route('pending-changes.show', $change) }}"
                                       class="flex items-center gap-1 text-xs font-semibold text-amber-600 hover:text-amber-800 transition-colors">
                                        عرض التفاصيل
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                                        </svg>
                                    </a>
                                    @if($change->isApproved())
                                        <form action="{{ route('pending-changes.revoke', $change) }}" method="POST"
                                              onsubmit="return confirm({{ $change->canUndo() ? "'إعادة رفض هذا الطلب؟ ستُعاد التغييرات التي طبّقها (ما لم يتغيّر بعد الموافقة).'" : "'إعادة رفض هذا الطلب؟ لن تُرجَع بياناته تلقائياً.'" }})">
                                            @csrf
                                            <button type="submit"
                                                    class="flex items-center gap-1 text-xs font-semibold text-red-500 hover:text-red-700 transition-colors">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                                </svg>
                                                إعادة رفض
                                            </button>
                                        </form>
                                    @endif
                                    @if($change->isRejected())
                                        <form action="{{ route('pending-changes.reopen', $change) }}" method="POST"
                                              onsubmit="return confirm('إعادة فتح هذا الطلب؟')">
                                            @csrf
                                            <button type="submit"
                                                    class="flex items-center gap-1 text-xs font-semibold text-amber-500 hover:text-amber-700 transition-colors">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                                </svg>
                                                إعادة فتح
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if($changes->hasPages())
            <div class="px-5 py-4 border-t border-gray-100">
                {{ $changes->links() }}
            </div>
        @endif
    @endif
</div>

@if($status === 'pending')
<script>
function getChecked() {
    return [...document.querySelectorAll('.bulk-cb:checked')].map(cb => cb.value);
}

function syncForms(ids) {
    ['bulk-approve-ids', 'bulk-reject-ids'].forEach(containerId => {
        const container = document.getElementById(containerId);
        if (!container) return;
        container.innerHTML = '';
        ids.forEach(id => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'ids[]';
            input.value = id;
            container.appendChild(input);
        });
    });
}

function onCheckChange() {
    const ids = getChecked();
    const bar = document.getElementById('bulk-bar');
    const countEl = document.getElementById('bulk-count');
    if (bar) {
        bar.classList.toggle('hidden', ids.length === 0);
        bar.classList.toggle('flex', ids.length > 0);
    }
    if (countEl) countEl.textContent = ids.length;
    syncForms(ids);

    const allCb = document.getElementById('select-all');
    const total = document.querySelectorAll('.bulk-cb').length;
    if (allCb) {
        allCb.indeterminate = ids.length > 0 && ids.length < total;
        allCb.checked = ids.length === total;
    }

    // highlight selected rows
    document.querySelectorAll('.bulk-row').forEach(row => {
        const cb = row.querySelector('.bulk-cb');
        row.classList.toggle('bg-amber-50/40', cb?.checked ?? false);
    });
}

function toggleAll(master) {
    document.querySelectorAll('.bulk-cb').forEach(cb => { cb.checked = master.checked; });
    onCheckChange();
}

function clearSelection() {
    document.querySelectorAll('.bulk-cb').forEach(cb => { cb.checked = false; });
    const allCb = document.getElementById('select-all');
    if (allCb) { allCb.checked = false; allCb.indeterminate = false; }
    onCheckChange();
}
</script>
@endif

@endsection
