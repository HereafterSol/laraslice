{{-- LaraSlice core filter bar: search + selects + toggle. Props: search placeholder/label, filters [name=>label options], toggle label. Emits data-filter-* hooks; page JS or Livewire wires behaviour. --}}
@props(['searchPlaceholder'=>'Search','searchLabel'=>'Search','filters'=>[],'toggle'=>null])
<div class="filter-bar" role="search" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
  <input type="search" data-filter-search placeholder="{{ $searchPlaceholder }}" aria-label="{{ $searchLabel }}" style="flex:2;min-width:180px">
  @foreach($filters as $name=>$f)
  <select data-filter="{{ $name }}" aria-label="Filter by {{ $name }}" style="flex:1;min-width:140px">
    <option value="">{{ $f['all'] ?? 'All' }}</option>
    @foreach($f['options'] ?? [] as $v=>$label)<option value="{{ $v }}">{{ $label }}</option>@endforeach
  </select>
  @endforeach
  @if($toggle)<label style="display:flex;gap:6px;align-items:center"><input type="checkbox" data-filter-toggle> {{ $toggle }}</label>@endif
</div>
