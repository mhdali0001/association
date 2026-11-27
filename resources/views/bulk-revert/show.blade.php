@extends('layouts.app')

@section('title', "العملية #{$session->id} — التراجع الجماعي")

@section('breadcrumb')
    <a href="{{ route('bulk-revert.index') }}" class="text-gray-400 hover:text-gray-600">التراجع الجماعي</a>
    <span class="text-gray-300 mx-1">/</span>
    <span class="text-gray-700">العملية #{{ $session->id }}</span>
@endsection

@section('content')
<style>
    #revert-selected:disabled { opacity: .5; cursor: not-allowed; }
    .revert-all:hover { background: #be123c; }
    .member-rows td { vertical-align: top; }
</style>
@php
    $active    = ! $session->isReverted();
    $canRevert = $active && ! $info['blocker'];
    $statusStyles = [
        'restore'  => 'bg-blue-50 text-blue-700 border-blue-200',
        'changed'  => 'bg-amber-50 text-amber-700 border-amber-200',
        'left'     => 'bg-amber-50 text-amber-700 border-amber-200',
        'reverted' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'missing'  => 'bg-gray-100 text-gray-500 border-gray-200',
        'unrestored' => 'bg-red-50 text-red-800 border-red-200',
    ];
    $labels  = \App\Services\BulkRevertService::STATUS_LABELS;
    $filterUrl = fn ($value) => route('bulk-revert.show', array_filter(['session' => $session->id, 'status' => $value, 'q' => $search]));
@endphp

@if(session('success'))
<div class="mb-4 bg-emerald-50 border border-emerald-200 text-emerald-800 px-5 py-3.5 rounded-2xl text-sm font-semibold">{{ session('success') }}</div>
@endif
@if(session('error'))
<div class="mb-4 bg-red-50 border border-red-200 text-red-800 px-5 py-3.5 rounded-2xl text-sm font-semibold">{{ session('error') }}</div>
@endif

{{-- العملية --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 mb-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="text-xs font-semibold text-gray-400 mb-1">
                {{ \App\Models\BulkRevertSession::OPERATION_LABELS[$session->operation] ?? $session->operation }} — العملية #{{ $session->id }}
            </p>
            <h1 class="text-lg font-black text-gray-800 leading-snug">{{ $session->display_description }}</h1>
            <p class="text-xs text-gray-500 mt-1">
                نفّذها {{ $session->user?->name ?? '—' }} في {{ $session->created_at->format('Y/m/d H:i') }}
                · {{ number_format($session->affected_count) }} مستفيد
                @if($info['fields'])· يعيد التراجع: {{ \App\Services\BulkRevertService::fieldLabels($info['fields']) }}@endif
            </p>
        </div>
        <div class="shrink-0">
            @if($session->isReverted())
                <span class="inline-flex items-center gap-1 text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 px-2.5 py-1 rounded-full">تم التراجع</span>
                <p class="text-xs text-gray-400 mt-1">{{ $session->revertedByUser?->name }} — {{ $session->reverted_at->format('Y/m/d H:i') }}</p>
            @elseif($counts['reverted'] ?? 0)
                <span class="inline-flex items-center gap-1 text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200 px-2.5 py-1 rounded-full">تراجع جزئي</span>
            @else
                <span class="inline-flex items-center gap-1 text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200 px-2.5 py-1 rounded-full">نشطة</span>
            @endif
        </div>
    </div>

    @if($active && $info['blocker'])
    <p class="mt-3 bg-gray-50 rounded-xl px-4 py-2.5 text-xs text-gray-500"><span class="font-bold text-gray-600">التراجع غير متاح:</span> {{ $info['blocker'] }}</p>
    @endif
    @if($legacy)
    <p class="mt-3 bg-amber-50 rounded-xl px-4 py-2.5 text-xs text-amber-700"><span class="font-bold">عملية قديمة:</span> لم تُحفظ قيمها بعد التنفيذ، فعمود «بعد العملية» فارغ، ولا يُعرف من تغيّرت بياناته بعدها — التراجع يعيد الجميع إلى ما كانوا عليه قبلها.</p>
    @endif

    {{-- عدد المستفيدين في كل حالة — للفلترة --}}
    <div class="flex flex-wrap gap-2 mt-4">
        <a href="{{ $filterUrl(null) }}" class="text-xs font-bold px-3 py-1.5 rounded-xl border {{ $status === '' ? 'bg-gray-800 text-white border-gray-800' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-50' }}">
            الكل {{ number_format($counts->sum()) }}
        </a>
        @foreach($labels as $key => $label)
            @if($counts[$key] ?? 0)
            <a href="{{ $filterUrl($key) }}" class="text-xs font-bold px-3 py-1.5 rounded-xl border {{ $status === $key ? 'bg-gray-800 text-white border-gray-800' : $statusStyles[$key] }}">
                {{ $label }} {{ number_format($counts[$key]) }}
            </a>
            @endif
        @endforeach
    </div>
</div>

{{-- بحث وإجراءات --}}
<div class="flex flex-wrap items-center gap-2 mb-3">
    <form method="GET" action="{{ route('bulk-revert.show', $session) }}" class="flex gap-2 flex-1 min-w-0">
        @if($status !== '')<input type="hidden" name="status" value="{{ $status }}">@endif
        <input type="text" name="q" value="{{ $search }}" placeholder="بحث بالاسم أو رقم الإضبارة…"
               class="flex-1 min-w-0 text-sm border border-gray-200 rounded-xl px-3 py-2.5 bg-white focus:outline-none focus:ring-2 focus:ring-blue-400">
        <button type="submit" class="text-sm font-bold px-4 py-2.5 rounded-xl bg-blue-600 text-white hover:bg-blue-700 transition-colors">بحث</button>
    </form>
    <a href="{{ route('bulk-revert.export', $session) }}" class="text-sm font-semibold px-4 py-2.5 rounded-xl border border-gray-200 bg-white text-gray-600 hover:bg-gray-50 transition-colors">تصدير Excel</a>
    @if($canRevert)
    <button type="button" id="revert-selected" disabled
            class="text-sm font-bold px-4 py-2.5 rounded-xl border border-rose-200 text-rose-600 bg-rose-50 hover:bg-rose-100 transition-colors">
        تراجع عن المحددين (<span id="selected-count">0</span>)
    </button>
    <button type="button"
            onclick="openRevertPreview({ title: 'التراجع عن العملية #{{ $session->id }}', previewUrl: '{{ route('bulk-revert.preview', $session) }}', revertUrl: '{{ route('bulk-revert.revert', $session) }}' })"
            class="text-sm font-bold px-4 py-2.5 rounded-xl bg-rose-600 text-white transition-colors revert-all">
        تراجع عن الكل
    </button>
    @endif
</div>

<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
    @if($rows->isEmpty())
        <p class="text-center text-gray-400 text-sm py-16">لا يوجد مستفيدون مطابقون.</p>
    @else
    <div class="overflow-x-auto">
        <table class="w-full text-sm member-rows">
            <thead>
                <tr class="bg-gray-50/70 border-b border-gray-100">
                    <th class="px-4 py-3 w-10">
                        @if($canRevert)<input type="checkbox" id="select-page" title="تحديد كل من يمكن إعادته في هذه الصفحة" class="rounded border-gray-300">@endif
                    </th>
                    <th class="text-right px-4 py-3 font-semibold text-gray-400 text-xs">الإضبارة</th>
                    <th class="text-right px-4 py-3 font-semibold text-gray-400 text-xs">المستفيد</th>
                    <th class="text-right px-4 py-3 font-semibold text-gray-400 text-xs">قبل العملية</th>
                    <th class="text-right px-4 py-3 font-semibold text-gray-400 text-xs">بعد العملية</th>
                    <th class="text-right px-4 py-3 font-semibold text-gray-400 text-xs">الآن</th>
                    <th class="text-right px-4 py-3 font-semibold text-gray-400 text-xs">الحالة</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @foreach($rows as $row)
                @php($many = count($row['changes']) > 1)
                <tr class="hover:bg-gray-50/50">
                    <td class="px-4 py-3">
                        @if($canRevert && $row['status'] === 'restore')
                            <input type="checkbox" class="row-select rounded border-gray-300" value="{{ $row['member_id'] }}">
                        @endif
                    </td>
                    <td class="px-4 py-3 text-xs text-gray-500 font-mono">{{ $row['dossier'] ?? '—' }}</td>
                    <td class="px-4 py-3">
                        @if($row['status'] !== 'missing')
                            <a href="{{ route('members.show', $row['member_id']) }}" class="font-semibold text-gray-800 hover:text-blue-700 hover:underline">{{ $row['name'] }}</a>
                        @else
                            <span class="text-gray-400">{{ $row['name'] }}</span>
                        @endif
                    </td>
                    @foreach(['before', 'after', 'now'] as $when)
                    <td class="px-4 py-3 text-xs {{ $when === 'now' ? 'font-semibold text-gray-800' : 'text-gray-600' }}">
                        @foreach($row['changes'] as $change)
                            <div>@if($many)<span class="text-gray-400">{{ $change['label'] }}:</span> @endif{{ $change[$when] ?? '—' }}</div>
                        @endforeach
                    </td>
                    @endforeach
                    <td class="px-4 py-3">
                        <span class="inline-flex text-xs font-bold px-2.5 py-1 rounded-full border {{ $statusStyles[$row['status']] ?? '' }}">{{ $labels[$row['status']] ?? $row['status'] }}</span>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if($rows->hasPages())
    <div class="px-5 py-4 border-t border-gray-100">{{ $rows->links() }}</div>
    @endif
    @endif
</div>

@if($canRevert)
<p class="text-xs text-gray-400 mt-2">«بعد العملية» هي القيمة التي وضعتها العملية. من تغيّرت قيمته «الآن» عنها لا يُعاد، فلا يُمحى تعديل أحدث.</p>
@endif

@include('bulk-revert._preview')

@if($canRevert)
@push('scripts')
<script>
(function () {
    const boxes  = () => Array.from(document.querySelectorAll('.row-select'));
    const button = document.getElementById('revert-selected');
    const count  = document.getElementById('selected-count');
    const page   = document.getElementById('select-page');

    function refresh() {
        const n = boxes().filter((b) => b.checked).length;
        count.textContent = n.toLocaleString('ar');
        button.disabled = n === 0;
        if (page) page.checked = n > 0 && n === boxes().length;
    }
    document.addEventListener('change', (e) => {
        if (e.target === page) boxes().forEach((b) => { b.checked = page.checked; });
        if (e.target === page || e.target.classList.contains('row-select')) refresh();
    });
    button.addEventListener('click', () => {
        const ids = boxes().filter((b) => b.checked).map((b) => b.value);
        openRevertPreview({
            title: 'التراجع عن ' + ids.length.toLocaleString('ar') + ' مستفيد في العملية #{{ $session->id }}',
            previewUrl: '{{ route('bulk-revert.preview', $session) }}',
            revertUrl: '{{ route('bulk-revert.revert', $session) }}',
            memberIds: ids,
        });
    });
})();
</script>
@endpush
@endif
@endsection
