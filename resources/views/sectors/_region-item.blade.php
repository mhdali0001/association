{{-- منطقة في لوحة «تعديل المناطق» — تنتقل بين القائمتين بزرها (sectors/show: toggleRegion) --}}
<div class="region-item flex items-center justify-between gap-2 bg-white rounded-lg px-3 py-2 border border-gray-100 shadow-sm"
     data-id="{{ $region->id }}" data-name="{{ $region->name }}"
     data-sector="{{ $otherSector }}" data-original="{{ $original ? '1' : '0' }}">
    <span class="text-sm font-medium text-gray-700 min-w-0 truncate">
        {{ $region->name }}
        @if($otherSector)
            <span class="text-xs font-normal text-amber-600">({{ $otherSector }})</span>
        @endif
    </span>
    <button type="button" onclick="toggleRegion(this)" class="region-btn shrink-0 transition-colors p-1 rounded">
        <svg class="icon-add w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
        </svg>
        <svg class="icon-remove w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
        </svg>
    </button>
</div>
