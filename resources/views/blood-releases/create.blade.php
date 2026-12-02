@extends('layouts.app')
@section('content')
<div class="cbis-page-heading"><div><div class="cbis-eyebrow">Inventory release</div><h1 class="cbis-page-title mb-0">Record blood release</h1><p class="cbis-page-subtitle">Select available stock and record where and when it was released.</p></div><a href="{{ route('blood-releases.index') }}" class="btn btn-outline-secondary">Back to releases</a></div>
<form method="POST" action="{{ route('blood-releases.store') }}" class="card card-body cbis-compact-form cbis-legacy-form">@csrf
<div class="row g-3">
@if($reservation)
<input type="hidden" name="blood_reservation_id" value="{{ $reservation->id }}">
<div class="col-12"><div class="alert alert-info">Releasing for {{ $reservation->reference }} — {{ $reservation->patient->name }}. Remaining: {{ $reservation->units_requested - $reservation->releases()->sum('units_released') }} unit(s). The system will use matching stock batches in earliest-expiry order and complete the reservation when all units are released.</div></div>
@else
<div class="col-12"><p class="text-muted">For an online request, open its approved reservation and choose <strong>Record Blood Release</strong>. This form records a separate release and cannot use stock committed to other reservations.</p></div>
@endif
@if($inventory->isEmpty())
<div class="col-12"><div class="alert alert-warning mb-0">No active inventory units are available for release.</div></div>
@else
@if($reservation)
<div class="col-md-6"><label class="form-label" for="reservation-units-release">Units Released</label><input type="number" name="units_released" id="reservation-units-release" min="1" max="{{ $reservation->units_requested - $reservation->releases()->sum('units_released') }}" value="{{ $reservation->units_requested - $reservation->releases()->sum('units_released') }}" class="form-control" required><small class="text-muted">Up to the remaining request amount. Matching bags will be taken across stock batches in earliest-expiry order.</small></div>
@else
<div class="col-md-6"><label class="form-label" for="releaseInventorySearch">Find stock</label><div class="cbis-stock-search-wrap"><input type="search" id="releaseInventorySearch" class="form-control" placeholder="Search blood type or component" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="releaseStockSuggestions"><div id="releaseStockSuggestions" class="cbis-stock-suggestions" role="listbox" hidden></div></div><small class="d-block text-muted mt-2 mb-2">Sorted by earliest expiry date and time (first to expire, first out).</small><label class="form-label" for="releaseInventorySelect">Available stock batch</label><select name="blood_inventory_id" id="releaseInventorySelect" class="form-select">@foreach($inventory as $item)<option value="{{ $item->id }}" data-units="{{ $item->units_available }}" data-search="{{ strtolower($item->blood_type.' '.$item->component_label) }}">{{ $item->blood_type }} · {{ $item->component_label }} · {{ $item->units_available }} units · expires {{ $item->expiresAt()?->format('M j, Y g:i A') }} PHT @if(auth('web')->user()?->isCentralAdmin()) - {{ $item->facility->name ?? 'No facility' }} @endif</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label">Units Released</label><input type="number" name="units_released" id="releaseUnitsInput" min="1" max="{{ $inventory->first()?->units_available ?? 1 }}" value="1" class="form-control" required><small class="text-muted" id="releaseUnitsHelp">Available in selected batch: {{ $inventory->first()?->units_available }} unit(s)</small></div>
@endif
<div class="col-md-3"><label class="form-label">Released At</label><input type="datetime-local" name="released_at" value="{{ now('Asia/Manila')->format('Y-m-d\TH:i') }}" class="form-control" required></div>
<div class="col-md-6"><label class="form-label">Patient Name</label><input name="patient_name" value="{{ $reservation?->patient?->name }}" class="form-control" @disabled($reservation)>@if($reservation)<input type="hidden" name="patient_name" value="{{ $reservation->patient->name }}"><small class="text-muted">Filled from the approved reservation.</small>@endif</div>
<div class="col-md-6"><label class="form-label">Requesting department / unit</label><input name="requesting_unit" class="form-control"><small class="text-muted">Name of the receiving department, not the number of blood bags.</small></div>
@unless($reservation)<div class="col-12"><small class="text-muted">A manual release uses one stock batch per entry. To record a reservation, open it and use its release action.</small></div>@endunless
<div class="col-12 cbis-form-actions"><a href="{{ route('blood-releases.index') }}" class="btn btn-outline-secondary">Cancel</a><button class="btn btn-danger">Record release</button></div>
@endif
</div></form>
@if($inventory->isNotEmpty() && ! $reservation)
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const inventorySelect = document.getElementById('releaseInventorySelect');
        const unitsInput = document.getElementById('releaseUnitsInput');
        const searchInput = document.getElementById('releaseInventorySearch');
        const suggestions = document.getElementById('releaseStockSuggestions');
        const stockOptions = [...inventorySelect.options];
        const closeSuggestions = () => { suggestions.hidden = true; searchInput.setAttribute('aria-expanded', 'false'); };
        const selectStock = (option) => {
            inventorySelect.value = option.value;
            searchInput.value = '';
            stockOptions.forEach(item => { item.hidden = false; });
            closeSuggestions();
            syncAvailableUnits();
        };
        searchInput.addEventListener('input', () => {
            const query = searchInput.value.trim().toLowerCase();
            const matches = stockOptions.filter(option => !query || option.dataset.search.includes(query));
            suggestions.replaceChildren();
            if (!query) { closeSuggestions(); return; }
            if (!matches.length) {
                const empty = document.createElement('div'); empty.className = 'cbis-stock-suggestion-empty'; empty.textContent = 'No matching stock. Try a blood type or component.'; suggestions.append(empty);
            } else {
                matches.slice(0, 8).forEach(option => {
                    const button = document.createElement('button'); button.type = 'button'; button.className = 'cbis-stock-suggestion'; button.role = 'option'; button.textContent = option.textContent.trim();
                    button.addEventListener('click', () => selectStock(option)); suggestions.append(button);
                });
            }
            suggestions.hidden = false; searchInput.setAttribute('aria-expanded', 'true');
        });
        searchInput.addEventListener('keydown', (event) => { if (event.key === 'Enter' && !suggestions.hidden) { event.preventDefault(); suggestions.querySelector('button')?.click(); } if (event.key === 'Escape') closeSuggestions(); });
        document.addEventListener('click', (event) => { if (!event.target.closest('.cbis-stock-search-wrap')) closeSuggestions(); });
        const unitsHelp = document.getElementById('releaseUnitsHelp');

        const reservationRemaining = @json($reservation ? $reservation->units_requested - $reservation->releases()->sum('units_released') : null);
        const syncAvailableUnits = () => {
            const selected = inventorySelect.options[inventorySelect.selectedIndex];
            const available = selected?.dataset.units || '1';
            const maximum = reservationRemaining === null ? Number(available) : Math.min(Number(available), reservationRemaining);

            unitsInput.max = String(maximum);
            unitsHelp.textContent = `Available in selected batch: ${available} unit(s)` + (reservationRemaining === null ? '' : ` · Request remaining: ${reservationRemaining} unit(s)`);

            if (reservationRemaining !== null) {
                unitsInput.value = String(maximum);
            } else if (Number(unitsInput.value) > maximum) {
                unitsInput.value = String(maximum);
            }
        };

        inventorySelect.addEventListener('change', syncAvailableUnits);
        syncAvailableUnits();
    });
</script>
@endif
@endsection
