{{-- زر «تراجع عن العملية» (يفتح المعاينة)، أو سبب عدم إمكانه --}}
@if(!$session->isReverted() && $info['blocker'])
<p class="text-xs text-gray-400 leading-relaxed max-w-xs">
    <span class="font-bold text-gray-500">التراجع غير متاح:</span> {{ $info['blocker'] }}
</p>
@elseif(!$session->isReverted())
<button type="button"
        onclick="openRevertPreview({ title: 'التراجع عن العملية #{{ $session->id }}', previewUrl: '{{ route('bulk-revert.preview', $session) }}', revertUrl: '{{ route('bulk-revert.revert', $session) }}' })"
        class="rv-action inline-flex items-center justify-center gap-1.5 text-xs font-bold px-3 py-1.5 rounded-xl border border-rose-200 text-rose-600 bg-rose-50 hover:bg-rose-100 transition-colors">
    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/>
    </svg>
    {{ ($info['held'] ?? 0) ? 'تراجع عن المتاحين (' . number_format($info['free']) . ')' : 'تراجع عن العملية' }}
</button>
@if($info['held'] ?? 0)
<p class="text-xs text-gray-400 leading-relaxed max-w-xs mt-1">
    {{ number_format($info['held']) }} غيّرتهم عمليات أحدث ({{ implode('، ', array_map(fn ($id) => "#{$id}", $info['holders'])) }}) ويُتركون —
    <a href="{{ route('bulk-revert.show', [$session, 'status' => 'held']) }}" class="font-semibold text-blue-600 hover:text-blue-800">عرضهم</a>
</p>
@endif
@endif
