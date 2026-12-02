<?php

namespace App\Http\Controllers;

use App\Http\Requests\FilterPublicEventsRequest;
use App\Http\Requests\FilterPublicInventoryRequest;
use App\Models\BloodBankLocation;
use App\Models\BloodInventory;
use App\Models\DonationSchedule;
use App\Models\EventRegistration;
use App\Models\Facility;
use App\Support\DonationInterval;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class PublicPortalController extends Controller
{
    public function index(FilterPublicEventsRequest $request): View
    {
        $filters = $request->validated();

        $schedulesQuery = DonationSchedule::query()
            ->with('facility')
            ->where('is_public', true)
            ->where('approval_status', 'approved')
            ->whereDate('event_date', '>=', now()->toDateString())
            ->whereIn('status', ['planned', 'ongoing']);

        if (! empty($filters['event_type'])) {
            $schedulesQuery->where('event_type', $filters['event_type']);
        }

        if (! empty($filters['facility_id'])) {
            $schedulesQuery->where('facility_id', $filters['facility_id']);
        }

        if (! empty($filters['event_date'])) {
            $schedulesQuery->whereDate('event_date', $filters['event_date']);
        }

        $schedules = $schedulesQuery
            ->orderBy('event_date')
            ->orderBy('start_time')
            ->limit(20)
            ->get();

        $facilities = Facility::query()->where('is_active', true)->orderBy('name')->get();

        $registeredEventIds = $this->registeredEventIdsForDonor($schedules->pluck('id')->all());

        $nextDonationDate = $this->nextDonationDateForCurrentDonor();

        return view('public-portal.index', compact('schedules', 'facilities', 'registeredEventIds', 'nextDonationDate'));
    }

    public function events(FilterPublicEventsRequest $request): View
    {
        $filters = $request->validated();

        $eventsQuery = DonationSchedule::query()
            ->with('facility')
            ->where('is_public', true)
            ->where('approval_status', 'approved')
            ->whereDate('event_date', '>=', now()->toDateString())
            ->whereIn('status', ['planned', 'ongoing']);

        if (! empty($filters['event_type'])) {
            $eventsQuery->where('event_type', $filters['event_type']);
        }

        if (! empty($filters['facility_id'])) {
            $eventsQuery->where('facility_id', $filters['facility_id']);
        }

        if (! empty($filters['event_date'])) {
            $eventsQuery->whereDate('event_date', $filters['event_date']);
        }

        $events = $eventsQuery
            ->orderBy('event_date')
            ->orderBy('start_time')
            ->paginate(20)
            ->withQueryString();

        $facilities = Facility::query()->where('is_active', true)->orderBy('name')->get();

        $registeredEventIds = $this->registeredEventIdsForDonor($events->pluck('id')->all());
        $nextDonationDate = $this->nextDonationDateForCurrentDonor();

        return view('public-portal.events', compact('events', 'facilities', 'registeredEventIds', 'nextDonationDate'));
    }

    public function map(FilterPublicEventsRequest $request): View
    {
        $filters = $request->validated();

        $eventsQuery = DonationSchedule::query()
            ->with('facility')
            ->where('is_public', true)
            ->where('approval_status', 'approved')
            ->whereDate('event_date', '>=', now()->toDateString())
            ->whereIn('status', ['planned', 'ongoing']);

        if (! empty($filters['event_type'])) {
            $eventsQuery->where('event_type', $filters['event_type']);
        }

        if (! empty($filters['facility_id'])) {
            $eventsQuery->where('facility_id', $filters['facility_id']);
        }

        if (! empty($filters['event_date'])) {
            $eventsQuery->whereDate('event_date', $filters['event_date']);
        }

        $events = $eventsQuery->orderBy('event_date')->orderBy('start_time')->get();

        $facilities = Facility::query()->where('is_active', true)->orderBy('name')->get();
        $registeredEventIds = $this->registeredEventIdsForDonor($events->pluck('id')->all());
        $nextDonationDate = $this->nextDonationDateForCurrentDonor();

        $facilityLocationsQuery = BloodBankLocation::query()
            ->with('facility')
            ->whereHas('facility', fn ($query) => $query->where('is_active', true))
            ->whereNotNull('latitude')
            ->whereNotNull('longitude');

        if (! empty($filters['facility_id'])) {
            $facilityLocationsQuery->where('facility_id', $filters['facility_id']);
        }

        $facilityLocations = $facilityLocationsQuery
            ->get()
            ->filter(fn (BloodBankLocation $location) => $location->facility !== null);

        $facilityLocationById = $facilityLocations
            ->keyBy('facility_id');

        $eventMapLocations = $events
            ->map(function (DonationSchedule $event) use ($facilityLocationById, $registeredEventIds, $nextDonationDate) {
                $fallbackLocation = $facilityLocationById->get($event->facility_id);
                $lat = $event->latitude ?? $fallbackLocation?->latitude;
                $lng = $event->longitude ?? $fallbackLocation?->longitude;

                if ($lat === null || $lng === null) {
                    return null;
                }

                return [
                    'type' => 'event',
                    'event_id' => $event->id,
                    'title' => $event->title,
                    'event_type' => $event->event_type_label,
                    'facility' => $event->facility?->name ?? 'Unknown Facility',
                    'date' => $event->event_date?->toDateString(),
                    'time' => $event->time_range_label,
                    'venue' => $event->venue,
                    'description' => $event->description,
                    'contact_person' => $event->contact_person,
                    'contact_number' => $event->contact_number,
                    'lat' => (float) $lat,
                    'lng' => (float) $lng,
                    'photo_url' => $event->photo_path ? asset('storage/'.$event->photo_path) : null,
                    'action_url' => route('donor.events.join', $event),
                    'registration_url' => route('donor.events.index'),
                    'is_registered' => in_array($event->id, $registeredEventIds, true),
                    'registration_blocked' => $nextDonationDate !== null && $event->event_date?->lt($nextDonationDate->copy()->startOfDay()),
                    'next_eligible_on' => $nextDonationDate?->toDateString(),
                ];
            })
            ->filter()
            ->values();

        $facilityMapLocations = $facilityLocations
            ->map(function (BloodBankLocation $location) {
                return [
                    'type' => 'facility',
                    'title' => $location->facility?->name ?? 'Unknown Facility',
                    'facility_type' => ucwords(str_replace('_', ' ', $location->facility?->type ?? 'facility')),
                    'address' => $location->address ?: ($location->facility?->address ?? 'N/A'),
                    'contact_person' => $location->facility?->contact_person ?? 'N/A',
                    'contact_number' => $location->contact_number ?: ($location->facility?->contact_number ?? 'N/A'),
                    'email' => $location->facility?->email ?? 'N/A',
                    'lat' => (float) $location->latitude,
                    'lng' => (float) $location->longitude,
                    'photo_url' => $location->photo_path ? asset('storage/'.$location->photo_path) : null,
                ];
            })
            ->values();

        return view('public-portal.map', [
            'mapLocations' => $eventMapLocations->concat($facilityMapLocations)->values(),
            'eventMapLocations' => $eventMapLocations,
            'facilityMapLocations' => $facilityMapLocations,
            'events' => $events,
            'facilities' => $facilities,
            'registeredEventIds' => $registeredEventIds,
            'nextDonationDate' => $nextDonationDate,
        ]);
    }

    public function availability(FilterPublicInventoryRequest $request): View
    {
        $filters = $request->validated();
        $bloodTypes = ! empty($filters['blood_type'])
            ? [$filters['blood_type']]
            : BloodInventory::BLOOD_TYPES;

        $facilitiesQuery = Facility::query()
            ->where('is_active', true)
            ->where('type', 'blood_bank')
            ->orderBy('name');

        if (! empty($filters['facility_id'])) {
            $facilitiesQuery->where('id', $filters['facility_id']);
        }

        $facilities = $facilitiesQuery->get();

        $availablePairs = BloodInventory::query()
            ->select('facility_id', 'blood_type')
            ->whereIn('facility_id', $facilities->pluck('id'))
            ->whereIn('blood_type', $bloodTypes)
            ->where('units_available', '>', 0)
            ->where('status', '!=', 'expired')
            ->notExpired()
            ->groupBy('facility_id', 'blood_type')
            ->get()
            ->groupBy('facility_id')
            ->map(fn (Collection $rows) => $rows->pluck('blood_type')->all());

        $availabilityByFacility = $facilities->map(function (Facility $facility) use ($availablePairs) {
            $availableTypes = $availablePairs->get($facility->id, []);

            return [
                'facility' => $facility,
                'blood_types' => array_values($availableTypes),
            ];
        })->filter(fn (array $facilityAvailability) => $facilityAvailability['blood_types'] !== [])->values();

        $facilityOptions = Facility::query()
            ->where('is_active', true)
            ->where('type', 'blood_bank')
            ->orderBy('name')
            ->get();

        return view('public-portal.availability', [
            'availabilityByFacility' => $availabilityByFacility,
            'bloodTypes' => BloodInventory::BLOOD_TYPES,
            'selectedBloodTypes' => $bloodTypes,
            'facilities' => $facilityOptions,
        ]);
    }

    private function registeredEventIdsForDonor(array $eventIds): array
    {
        $donor = auth()->user()?->donorProfile ?? auth('donor')->user();

        if ($donor === null || $eventIds === []) {
            return [];
        }

        return EventRegistration::query()
            ->where('donor_id', $donor->id)
            ->whereIn('status', ['registered', 'attended'])
            ->whereIn('donation_schedule_id', $eventIds)
            ->pluck('donation_schedule_id')
            ->all();
    }

    private function nextDonationDateForCurrentDonor(): ?Carbon
    {
        $donor = auth()->user()?->donorProfile ?? auth('donor')->user();

        return $donor ? DonationInterval::nextDate($donor->id) : null;
    }
}
