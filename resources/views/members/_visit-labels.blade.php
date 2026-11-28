{{-- ليبلات الجولة (مثل «لازم زيارة»): تذكير بما يلزم، يُعرض شارةً لا جولة --}}
@foreach($member->labelVisits->unique('field_visit_status_id') as $label)
    <span class="inline-flex items-center gap-1 text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200 rounded-full px-2 py-px"
          title="منذ {{ $label->created_at?->format('Y/m/d') }}">
        <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        {{ $label->status?->name }}
    </span>
@endforeach
