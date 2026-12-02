@extends('layouts.app')
@section('content')
<div class="cbis-page-heading">
    <div>
        <h1 class="cbis-page-title mb-0">Events, Facilities and Map</h1>
        <p class="cbis-page-subtitle">Upcoming public activities and blood service facilities in Negros.</p>
    </div>
</div>

@if($nextDonationDate && $nextDonationDate->isFuture())
    <div class="alert alert-info" role="status">
        <strong>Next eligible donation: {{ $nextDonationDate->format('M d, Y') }}.</strong>
        Registration for earlier events is unavailable based on your donation history or BBS return date. Blood Bank Staff still confirm eligibility at screening.
    </div>
@endif

@if(! auth('web')->check() && ! auth('donor')->check())
    @include('public-portal.partials.nav')
@endif

<form method="GET" class="card card-body mb-3 cbis-filter-card" data-auto-filter="true">
    <div class="row g-2">
        <div class="col-md-3">
            <label class="form-label">Event Type</label>
            <select name="event_type" class="form-select">
                <option value="">All</option>
                <option value="blood_donation" @selected(request('event_type') === 'blood_donation')>Blood Donation</option>
                <option value="bloodletting" @selected(request('event_type') === 'bloodletting')>Bloodletting</option>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">Facility</label>
            <select name="facility_id" class="form-select">
                <option value="">All</option>
                @foreach($facilities as $facility)
                    <option value="{{ $facility->id }}" @selected((int) request('facility_id') === $facility->id)>{{ $facility->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">Date</label>
            <input type="date" name="event_date" class="form-control" value="{{ request('event_date') }}">
        </div>
    </div>
</form>

<div class="d-flex flex-wrap align-items-center gap-3 mb-2 cbis-map-controls">
    <div class="d-flex align-items-center gap-2 small fw-semibold">
        <span class="cbis-map-dot cbis-map-dot-event"></span> Events / Activities
    </div>
    <div class="d-flex align-items-center gap-2 small fw-semibold">
        <span class="cbis-map-dot cbis-map-dot-facility"></span> Facilities
    </div>
    <div class="form-check form-switch ms-md-auto">
        <input class="form-check-input js-map-toggle" type="checkbox" id="toggleEvents" value="event" checked>
        <label class="form-check-label small" for="toggleEvents">Show events</label>
    </div>
    <div class="form-check form-switch">
        <input class="form-check-input js-map-toggle" type="checkbox" id="toggleFacilities" value="facility" checked>
        <label class="form-check-label small" for="toggleFacilities">Show facilities</label>
    </div>
    <select class="form-select form-select-sm js-near-me-type" style="width:auto" aria-label="Find nearest event or facility">
        <option value="event">Near events only</option>
        <option value="facility">Near facilities only</option>
    </select>
    <button type="button" class="btn btn-sm btn-outline-danger js-near-me">Near Me</button>
</div>
<p class="small text-muted mb-2">Pins at the same location appear side by side so you can open each one.</p>

<style>
    .cbis-map-dot {
        display: inline-block;
        width: 12px;
        height: 12px;
        border-radius: 999px;
        box-shadow: 0 0 0 3px rgba(0, 0, 0, .08);
    }

    .cbis-map-dot-event { background: #0d6efd; }
    .cbis-map-dot-facility { background: #dc3545; }

    .cbis-map-pin {
        display: block;
        position: relative;
        width: 22px;
        height: 22px;
        border: 3px solid #fff;
        border-radius: 999px 999px 999px 0;
        box-shadow: 0 3px 10px rgba(20, 24, 31, .3);
        transform: rotate(-45deg);
    }

    .cbis-map-pin::after {
        content: "";
        position: absolute;
        inset: 5px;
        border-radius: 999px;
        background: rgba(255, 255, 255, .9);
    }

    .cbis-map-pin-event { background: #0d6efd; }
    .cbis-map-pin-facility { background: #dc3545; }

    .leaflet-popup-content {
        margin: 0;
    }

    .leaflet-popup-content-wrapper {
        border-radius: 12px;
        box-shadow: 0 18px 45px rgba(15, 23, 42, .2);
        overflow: hidden;
    }

    .leaflet-container .leaflet-popup-close-button {
        top: 9px;
        right: 9px;
        width: 26px;
        height: 26px;
        border-radius: 999px;
        background: rgba(255, 255, 255, .94);
        color: #526173;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
        font-weight: 800;
        line-height: 1;
        box-shadow: 0 5px 15px rgba(15, 23, 42, .18);
        z-index: 20;
    }

    .leaflet-container .leaflet-popup-close-button:hover,
    .leaflet-container .leaflet-popup-close-button:focus {
        background: #fff;
        color: #c91f42;
        text-decoration: none;
    }

    .cbis-map-popup {
        width: min(300px, 78vw);
        max-height: min(360px, 58vh);
        overflow-y: auto;
        padding: 1rem 1.15rem 1rem .9rem;
        color: #10233f;
        scrollbar-gutter: stable;
    }

    .cbis-map-popup img {
        width: 100%;
        height: 92px;
        object-fit: cover;
        border-radius: 10px;
        margin-bottom: .75rem;
        background: #f1f3f5;
    }

    .cbis-map-popup-title {
        font-size: 1.02rem;
        line-height: 1.2;
        font-weight: 800;
        margin-bottom: .45rem;
    }

    .cbis-map-popup-meta {
        display: flex;
        flex-wrap: wrap;
        gap: .35rem;
        margin-bottom: .55rem;
    }

    .cbis-map-popup-chip {
        border-radius: 999px;
        background: #f3f6fa;
        color: #43566f;
        font-size: .72rem;
        font-weight: 700;
        padding: .18rem .5rem;
    }

    .cbis-map-popup-row {
        display: grid;
        grid-template-columns: 72px 1fr;
        gap: .5rem;
        font-size: .86rem;
        line-height: 1.35;
        margin-bottom: .25rem;
    }

    .cbis-map-popup-row strong {
        color: #4d5f78;
        font-size: .75rem;
        text-transform: uppercase;
    }

    .cbis-map-popup-description {
        line-height: 1.35;
        margin: .5rem 0 .35rem;
        padding: .55rem .65rem;
        border-radius: 10px;
        background: #f7f9fc;
        font-size: .84rem;
    }

    .cbis-map-popup-actions {
        display: flex;
        flex-wrap: wrap;
        gap: .45rem;
        margin-top: .65rem;
    }

    .cbis-map-popup-actions .btn {
        margin-top: 0 !important;
    }

    .cbis-map-user-pin {
        display: block;
        width: 18px;
        height: 18px;
        border: 3px solid #fff;
        border-radius: 999px;
        background: #198754;
        box-shadow: 0 0 0 6px rgba(25, 135, 84, .18), 0 3px 12px rgba(20, 24, 31, .28);
    }

    .cbis-map-route-note {
        margin-top: .45rem;
        color: #198754;
        font-weight: 700;
    }
</style>

<script type="application/json" id="cbis-live-map-data">@json($mapLocations)</script>
<div class="cbis-map-workspace">
    <div class="cbis-map-canvas">
        <x-maps-leaflet
            id="map"
            class="cbis-lara-map"
            :centerPoint="['lat' => 10.6765, 'long' => 122.9511]"
            :zoomLevel="9"
            :maxZoomLevel="19"
            leafletVersion="1.9.4"
            style="height: 540px;"
        />
        <div class="js-route-tools" role="group" aria-label="Map directions controls"></div>
        <div class="cbis-map-status js-location-status" role="status" aria-live="polite">Select an event or facility pin to view its details and directions.</div>
    </div>
    <aside class="cbis-map-details" aria-label="Selected location details">
        <div class="cbis-map-details-label">Selected location</div>
        <div class="js-selected-location">
            <div class="cbis-map-empty">
                <span class="cbis-map-empty-icon" aria-hidden="true">⌖</span>
                <h2>Plan your visit</h2>
                <p>Select a pin to see its address, activity details, and directions here.</p>
                <p>Use <strong>Near Me</strong> to find the closest event or facility. Switch to <strong>Satellite</strong> for an aerial view.</p>
            </div>
        </div>
        <div class="cbis-map-route-summary js-route-summary" hidden></div>
    </aside>
</div>

<div class="card" data-live-region="public-map-events">
    <div class="card-header">Upcoming Events</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table mb-0 cbis-fit-table cbis-map-events-table">
                <thead>
                    <tr>
                        <th>Title</th>
                        <th>Type</th>
                        <th>Facility</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th>Venue</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($events as $event)
                        <tr>
                            <td>{{ $event->title }}</td>
                            <td>{{ $event->event_type_label }}</td>
                            <td>{{ $event->facility?->name ?? '-' }}</td>
                            <td>{{ $event->event_date?->toDateString() }}</td>
                            <td>{{ $event->time_range_label }}</td>
                            <td>{{ $event->venue }}</td>
                            <td>
                                @php($registrationBlockedByInterval = $nextDonationDate && $event->event_date && $event->event_date->lt($nextDonationDate->copy()->startOfDay()))
                                @if(in_array($event->id, $registeredEventIds ?? [], true))
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <span class="badge text-bg-success">Already Registered</span>
                                        <a href="{{ route('donor.events.index') }}" class="btn btn-sm btn-outline-secondary">Show registration</a>
                                    </div>
                                @elseif($registrationBlockedByInterval)
                                    <span class="d-block small text-muted mb-1">Available to register on or after {{ $nextDonationDate->format('M d, Y') }}.</span>
                                    <button class="btn btn-sm btn-outline-secondary" type="button" disabled aria-disabled="true">Not eligible yet</button>
                                @else
                                    <a href="{{ route('donor.events.join', $event) }}" class="btn btn-sm btn-outline-danger">Register for this Event</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center">No public events found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
<div class="modal fade" id="posterViewer" tabindex="-1" aria-labelledby="posterViewerTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-5 text-break" id="posterViewerTitle">Event poster</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close poster"></button>
            </div>
            <div class="modal-body bg-light">
                <p class="js-poster-status small text-muted" role="status"></p>
                <img class="cbis-poster-full" alt="" hidden>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-danger" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
const NEGROS_CENTER = [10.6765, 122.9511];
const NEGROS_BOUNDS = L.latLngBounds([9.0, 122.0], [11.5, 123.8]);
const map = window.leafletMaps?.map ?? L.map('map', {
    scrollWheelZoom: true
}).setView(NEGROS_CENTER, 9);
map.scrollWheelZoom.enable();
CbisMaps.addLayers(map, { clearExisting: true });
const mapDataElement = document.getElementById('cbis-live-map-data');
let data = JSON.parse(mapDataElement.textContent);
const inBoundsMarkers = [];
const markersByType = { event: [], facility: [] };
const markerItems = [];
const overlapConnectors = [];
let userLatLng = null;
let userMarker = null;
let selectedMarker = null;
let selectedItem = null;
const selectedLocation = document.querySelector('.js-selected-location');
const emptyLocation = selectedLocation.innerHTML;
const routeSummary = document.querySelector('.js-route-summary');

const markerIcons = {
    event: L.divIcon({
        className: 'cbis-map-pin-wrap',
        html: '<span class="cbis-map-pin cbis-map-pin-event"></span>',
        iconSize: [22, 22],
        iconAnchor: [11, 22],
        popupAnchor: [0, -20],
    }),
    facility: L.divIcon({
        className: 'cbis-map-pin-wrap',
        html: '<span class="cbis-map-pin cbis-map-pin-facility"></span>',
        iconSize: [22, 22],
        iconAnchor: [11, 22],
        popupAnchor: [0, -20],
    }),
};

const userIcon = L.divIcon({
    className: 'cbis-map-user-pin-wrap',
    html: '<span class="cbis-map-user-pin"></span>',
    iconSize: [18, 18],
    iconAnchor: [9, 9],
    popupAnchor: [0, -12],
});

const escapeHtml = (value) => String(value ?? 'N/A')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');

const popupImage = (item) => {
    if (!item.photo_url) {
        return '';
    }

    return `<button type="button" class="cbis-poster-preview" data-bs-toggle="modal" data-bs-target="#posterViewer" data-photo-url="${escapeHtml(item.photo_url)}" data-photo-title="${escapeHtml(item.title)}" aria-label="Enlarge poster: ${escapeHtml(item.title)}"><img src="${escapeHtml(item.photo_url)}" alt="${escapeHtml(item.title)}"><span>View full image ↗</span></button>`;
};

const googleDirectionsUrl = (item) => {
    const params = new URLSearchParams({
        api: '1',
        destination: `${item.lat},${item.lng}`,
        travelmode: 'driving',
    });

    if (userLatLng) {
        params.set('origin', `${userLatLng.lat},${userLatLng.lng}`);
    }

    return `https://www.google.com/maps/dir/?${params.toString()}`;
};

const directionsButton = (item) => `
    <a href="${googleDirectionsUrl(item)}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success">
        Open in Google Maps
    </a>
`;

const routeDistanceNote = (item) => {
    if (!userLatLng) {
        return '';
    }

    const distanceKm = userLatLng.distanceTo(L.latLng(item.lat, item.lng)) / 1000;

    return `<div class="cbis-map-route-note">Approximate proximity: ${distanceKm.toFixed(1)} km</div>`;
};

const eventPopup = (item) => {
    const action = item.is_registered
        ? `<div class="d-flex flex-wrap align-items-center gap-2"><span class="badge text-bg-success align-self-center">Already Registered</span><a href="${escapeHtml(item.registration_url)}" class="btn btn-sm btn-outline-secondary">Show registration</a></div>`
        : item.registration_blocked
            ? `<div><span class="badge text-bg-secondary">Not eligible yet</span><small class="d-block mt-1">Registration opens on or after ${escapeHtml(item.next_eligible_on)}.</small></div>`
        : `<a href="${escapeHtml(item.action_url)}" class="btn btn-sm btn-outline-danger">Register</a>`;

    return `
        <div class="cbis-map-popup">
            ${popupImage(item)}
            <div class="cbis-map-popup-title">${escapeHtml(item.title)}</div>
            <div class="cbis-map-popup-meta">
                <span class="cbis-map-popup-chip">${escapeHtml(item.event_type)}</span>
                <span class="cbis-map-popup-chip">${escapeHtml(item.date)}</span>
            </div>
            <div class="cbis-map-popup-row"><strong>Time</strong><span>${escapeHtml(item.time)}</span></div>
            <div class="cbis-map-popup-row"><strong>Facility</strong><span>${escapeHtml(item.facility)}</span></div>
            <div class="cbis-map-popup-row"><strong>Venue</strong><span>${escapeHtml(item.venue)}</span></div>
            ${item.description ? `<div class="cbis-map-popup-description">${escapeHtml(item.description)}</div>` : ''}
            ${item.contact_person || item.contact_number ? `<div class="cbis-map-popup-row"><strong>Contact</strong><span>${[item.contact_person, item.contact_number].filter(Boolean).map(escapeHtml).join(' / ')}</span></div>` : ''}
            ${routeDistanceNote(item)}
            <div class="cbis-map-popup-actions">
                ${directionsButton(item)}
                ${action}
            </div>
        </div>
    `;
};

const facilityPopup = (item) => `
    <div class="cbis-map-popup">
        ${popupImage(item)}
        <div class="cbis-map-popup-title">${escapeHtml(item.title)}</div>
        <div class="cbis-map-popup-meta">
            <span class="cbis-map-popup-chip">${escapeHtml(item.facility_type)}</span>
        </div>
        <div class="cbis-map-popup-row"><strong>Address</strong><span>${escapeHtml(item.address)}</span></div>
        <div class="cbis-map-popup-row"><strong>Contact</strong><span>${escapeHtml(item.contact_person)} / ${escapeHtml(item.contact_number)}</span></div>
        <div class="cbis-map-popup-row"><strong>Email</strong><span>${escapeHtml(item.email)}</span></div>
        ${routeDistanceNote(item)}
        <div class="cbis-map-popup-actions">
            ${directionsButton(item)}
        </div>
    </div>
`;

const buildPopup = (item) => item.type === 'facility' ? facilityPopup(item) : eventPopup(item);

let refreshTools = () => {};
const routing = CbisMaps.directions(map, (message, error, state = {}) => {
    setLocationStatus(message, error, state);
    refreshTools();
    routeSummary.replaceChildren();
    routeSummary.hidden = Boolean(state.cleared);
    if (state.route) {
        const metrics = document.createElement('div'); metrics.className = 'cbis-map-route-metrics';
        [[`${(state.route.distance / 1000).toFixed(1)} km`, 'Road distance'], [`${Math.max(1, Math.round(state.route.duration / 60))} min`, 'Estimated drive']].forEach(([value, label]) => {
            const group = document.createElement('div');
            const number = document.createElement('strong'); number.textContent = value;
            const caption = document.createElement('span'); caption.textContent = label;
            group.append(number, caption); metrics.append(group);
        });
        const note = document.createElement('small'); note.textContent = 'To the nearest mapped road. Live traffic is not included.';
        routeSummary.append(metrics, note);
    } else {
        CbisMaps.statusView(routeSummary)(message, error, state);
    }
});
const selectLocation = (item, marker) => {
    selectedMarker?.getElement()?.classList.remove('cbis-map-pin-selected');
    selectedMarker?.setZIndexOffset(0);
    selectedMarker = marker; selectedItem = item;
    marker.getElement()?.classList.add('cbis-map-pin-selected');
    marker.setZIndexOffset(1000);
    selectedLocation.innerHTML = buildPopup(item);
    selectedLocation.querySelectorAll('img').forEach(image => {
        image.addEventListener('error', () => {
            const fallback = document.createElement('div');
            fallback.className = 'cbis-map-photo-missing';
            fallback.textContent = 'Photo currently unavailable';
            (image.closest('.cbis-poster-preview') ?? image).replaceWith(fallback);
        }, { once: true });
    });
};
const focusDirections = (item) => {
    const entry = markerItems.find(entry => entry.item === item);
    if (entry) selectLocation(item, entry.marker);
    routing.show(item, userLatLng);
};

const focusNearestPin = () => {
    if (!userLatLng || markerItems.length === 0) {
        setLocationStatus('No pins are available for the current filters.', true);
        return;
    }

    const nearMeType = document.querySelector('.js-near-me-type')?.value ?? 'event';
    const candidates = markerItems
        .filter(({ item, marker }) => {
            return item.type === nearMeType && map.hasLayer(marker);
        })
        .map(({ item, marker }) => ({
            item,
            marker,
            distance: userLatLng.distanceTo(L.latLng(item.lat, item.lng)),
        }))
        .sort((a, b) => a.distance - b.distance);

    if (candidates.length === 0) {
        setLocationStatus('No visible pins found for the selected Near Me option.', true);
        return;
    }

    const nearest = candidates[0];
    focusDirections(nearest.item);
};

const addMarkers = (locations) => locations.forEach((item) => {
    if (!NEGROS_BOUNDS.contains([item.lat, item.lng])) {
        return;
    }
    const marker = L.marker([item.lat, item.lng], {
        icon: markerIcons[item.type] ?? markerIcons.event,
        title: item.title,
        alt: item.title,
    });
    if (document.querySelector(`.js-map-toggle[value="${item.type}"]`)?.checked !== false) marker.addTo(map);
    inBoundsMarkers.push(marker);
    markersByType[item.type]?.push(marker);
    markerItems.push({ marker, item });
    marker.bindTooltip(escapeHtml(item.title), { direction: 'top', offset: [0, -20] });
    marker.on('click', () => {
        focusDirections(item);
    });
});
const spreadOverlappingPins = () => {
    overlapConnectors.forEach((line) => line.removeFrom(map));
    overlapConnectors.length = 0;
    const groups = new Map();
    markerItems.filter(({ marker }) => map.hasLayer(marker)).forEach((entry) => {
        const key = `${Number(entry.item.lat).toFixed(5)},${Number(entry.item.lng).toFixed(5)}`;
        if (!groups.has(key)) groups.set(key, []);
        groups.get(key).push(entry);
    });
    groups.forEach((entries) => {
        entries.forEach(({ marker, item }, index) => {
            const actual = L.latLng(item.lat, item.lng);
            if (entries.length === 1) {
                marker.setLatLng(actual);
                return;
            }
            // Offset only the visible pins. Directions and distance still use the actual coordinates.
            const angle = entries.length === 2 ? (index === 0 ? Math.PI : 0) : -Math.PI / 2 + index * 2 * Math.PI / entries.length;
            const radius = entries.length === 2 ? 16 : Math.max(19, entries.length * 5);
            const point = map.project(actual, map.getZoom()).add(L.point(Math.cos(angle) * radius, Math.sin(angle) * radius));
            const displayed = map.unproject(point, map.getZoom());
            marker.setLatLng(displayed);
            overlapConnectors.push(L.polyline([actual, displayed], {
                color: '#53657a', weight: 1.5, opacity: 0.7, interactive: false,
            }).addTo(map));
        });
    });
};
addMarkers(data);
spreadOverlappingPins();
map.on('zoomend', spreadOverlappingPins);

document.addEventListener('cbis:live-document', (event) => {
    const nextDataElement = event.detail.document.getElementById('cbis-live-map-data');
    if (!nextDataElement || nextDataElement.textContent === mapDataElement.textContent) return;

    const nextData = JSON.parse(nextDataElement.textContent);
    const hadMarkers = markerItems.length > 0;
    const previousSelected = selectedItem;
    const selectedKey = selectedItem?.type === 'event'
        ? `event:${selectedItem.event_id}`
        : selectedItem ? `facility:${selectedItem.title}:${selectedItem.lat}:${selectedItem.lng}` : null;

    markerItems.forEach(({ marker }) => marker.removeFrom(map));
    inBoundsMarkers.length = 0;
    markersByType.event.length = 0;
    markersByType.facility.length = 0;
    markerItems.length = 0;
    data = nextData;
    mapDataElement.textContent = nextDataElement.textContent;
    addMarkers(data);
    spreadOverlappingPins();

    const selected = markerItems.find(({ item }) =>
        (item.type === 'event' ? `event:${item.event_id}` : `facility:${item.title}:${item.lat}:${item.lng}`) === selectedKey);
    if (selected) {
        if (previousSelected.lat !== selected.item.lat || previousSelected.lng !== selected.item.lng) routing.clear();
        selectLocation(selected.item, selected.marker);
    } else if (selectedKey) {
        selectedMarker = null;
        selectedItem = null;
        selectedLocation.innerHTML = emptyLocation;
        routing.clear();
    }
    if (!hadMarkers && inBoundsMarkers.length) map.closePopup();
    if (hadMarkers && !inBoundsMarkers.length) {
        L.popup().setLatLng(map.getCenter()).setContent('No map coordinates available for the current filters.').openOn(map);
    }
});

if (inBoundsMarkers.length === 0) {
    L.popup()
        .setLatLng(NEGROS_CENTER)
        .setContent('No map coordinates available for the current filters.')
        .openOn(map);
} else {
    const featureGroup = L.featureGroup(inBoundsMarkers);
    map.fitBounds(featureGroup.getBounds().pad(0.15));
}

const focusedEventId = window.location.hash.match(/^#event-(\d+)$/)?.[1];
if (focusedEventId) {
    const focusedEvent = markerItems.find(({ item }) => item.type === 'event' && String(item.event_id) === focusedEventId);
    if (focusedEvent) {
        selectLocation(focusedEvent.item, focusedEvent.marker);
        map.setView(focusedEvent.marker.getLatLng(), Math.max(map.getZoom(), 14));
    }
}

document.querySelectorAll('.js-map-toggle').forEach((toggle) => {
    toggle.addEventListener('change', () => {
        const type = toggle.value;
        routing.clear();
        setLocationStatus('');
        if (!toggle.checked && selectedItem?.type === type) {
            selectedMarker?.getElement()?.classList.remove('cbis-map-pin-selected');
            selectedMarker?.setZIndexOffset(0);
            selectedMarker = null; selectedItem = null;
            selectedLocation.innerHTML = emptyLocation;
        }

        markersByType[type].forEach((marker) => {
            if (toggle.checked) {
                marker.addTo(map);
            } else {
                marker.removeFrom(map);
            }
        });
        spreadOverlappingPins();
    });
});

document.querySelector('.js-near-me-type')?.addEventListener('change', () => { if (userLatLng) focusNearestPin(); });

const nearMeButton = document.querySelector('.js-near-me');
const locationStatus = document.querySelector('.js-location-status');

const setLocationStatus = CbisMaps.statusView(locationStatus);
refreshTools = CbisMaps.toolbar(map, routing, document.querySelector('.js-route-tools'), setLocationStatus);

nearMeButton?.addEventListener('click', () => {
    if (!navigator.geolocation) {
        setLocationStatus('Location is not supported by this browser.', true);
        return;
    }

    nearMeButton.disabled = true;
    setLocationStatus('Getting your location…', false, { loading: true });

    navigator.geolocation.getCurrentPosition((position) => {
        userLatLng = L.latLng(position.coords.latitude, position.coords.longitude);

        if (userMarker) {
            userMarker.setLatLng(userLatLng);
        } else {
            userMarker = L.marker(userLatLng, { icon: userIcon })
                .addTo(map)
                .bindPopup('You are here');
        }

        map.setView(userLatLng, 15);
        userMarker.openPopup();
        setLocationStatus('Location found. Finding the nearest matching pin...');
        focusNearestPin();
        nearMeButton.disabled = false;
    }, (error) => {
        const message = error.code === error.PERMISSION_DENIED
            ? 'Location permission was denied.'
            : 'Could not get your current location.';

        setLocationStatus(message, true);
        nearMeButton.disabled = false;
    }, {
        enableHighAccuracy: true,
        timeout: 10000,
        maximumAge: 60000,
    });
});
if (window.ResizeObserver) new ResizeObserver(() => map.invalidateSize()).observe(document.getElementById('map'));
const posterViewer = document.getElementById('posterViewer');
const posterImage = posterViewer.querySelector('img');
const posterStatus = posterViewer.querySelector('.js-poster-status');
posterViewer.addEventListener('show.bs.modal', event => {
    const trigger = event.relatedTarget;
    if (!trigger?.dataset.photoUrl) return;
    posterImage.hidden = true;
    posterStatus.textContent = 'Loading full image…';
    posterViewer.querySelector('#posterViewerTitle').textContent = trigger.dataset.photoTitle || 'Event poster';
    posterImage.onload = () => { posterImage.hidden = false; posterStatus.textContent = ''; };
    posterImage.onerror = () => { posterImage.hidden = true; posterStatus.textContent = 'This photo is currently unavailable.'; };
    posterImage.alt = trigger.dataset.photoTitle || 'Event poster';
    posterImage.src = trigger.dataset.photoUrl;
});
posterViewer.addEventListener('hidden.bs.modal', () => {
    posterImage.onload = posterImage.onerror = null;
    posterImage.removeAttribute('src');
    posterImage.hidden = true;
});
</script>
@endpush
