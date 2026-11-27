{{-- حالة العملية: تم التراجع / تراجع جزئي / نشطة — في الجدول وفي بطاقات الموبايل --}}
@if($session->isReverted())
<div>
    <span class="inline-flex items-center gap-1 text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 px-2.5 py-1 rounded-full">
        <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
        تم التراجع
    </span>
    @if($session->revertedByUser)
    <p class="text-xs text-gray-400 mt-1">{{ $session->revertedByUser->name }} — {{ $session->reverted_at->format('Y/m/d H:i') }}</p>
    @endif
</div>
@elseif($partial[$session->id] ?? 0)
<div>
    <span class="inline-flex items-center gap-1 text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200 px-2.5 py-1 rounded-full">
        <span class="w-1.5 h-1.5 bg-blue-500 rounded-full"></span>
        تراجع جزئي
    </span>
    <p class="text-xs text-gray-400 mt-1">أُعيد {{ number_format($partial[$session->id]) }} من {{ number_format($session->affected_count) }}</p>
</div>
@else
<span class="inline-flex items-center gap-1 text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200 px-2.5 py-1 rounded-full">
    <span class="w-1.5 h-1.5 bg-amber-500 rounded-full"></span>
    نشطة
</span>
@endif
