<?php

namespace App\Http\Controllers;

use App\Events\BloodReleased;
use App\Http\Requests\StoreBloodReleaseRequest;
use App\Models\BloodInventory;
use App\Models\BloodRelease;
use App\Models\BloodReservation;
use App\Models\Facility;
use App\Notifications\BloodReservationStatusChanged;
use App\Support\FacilityScope;
use App\Support\ReservedStock;
use App\Traits\LogsAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BloodReleaseController extends Controller
{
    use LogsAudit;

    public function index(): View
    {
        $releases = FacilityScope::apply(BloodRelease::query()->with(['facility', 'inventory']), auth()->user())
            ->latest('released_at')
            ->paginate(15);

        return view('blood-releases.index', compact('releases'));
    }

    public function create(): View
    {
        $user = auth()->user();
        $reservation = null;
        if (request()->filled('reservation')) {
            $reservation = BloodReservation::where('facility_id', $user->facility_id)
                ->where('status', 'approved')->findOrFail(request()->integer('reservation'));
        }
        $inventory = FacilityScope::apply(
            BloodInventory::query()
                ->when($reservation, fn ($query) => $query->where('blood_type', $reservation->blood_type)->where('component', $reservation->component))
                ->with('facility')
                ->where('status', '!=', 'expired')
                ->where('units_available', '>', 0)
                ->notExpired()
                ->orderBy('expiration_date')
                ->orderBy('expiration_time')
                ->orderBy('id'),
            $user
        )->get();

        return view('blood-releases.create', compact('inventory', 'reservation'));
    }

    public function store(StoreBloodReleaseRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $reservationId = $data['blood_reservation_id'] ?? null;
        $inventory = $reservationId
            ? null
            : FacilityScope::apply(BloodInventory::query(), auth()->user())->findOrFail($data['blood_inventory_id']);
        $facilityId = $reservationId
            ? FacilityScope::apply(BloodReservation::query(), auth()->user())->findOrFail($reservationId)->facility_id
            : $inventory?->facility_id;
        $data['facility_id'] = $facilityId;
        $data['released_by'] = auth()->id();

        $releases = DB::transaction(function () use ($data, $reservationId, $facilityId) {
            $reservation = null;
            if ($reservationId) {
                $reservation = FacilityScope::apply(BloodReservation::query(), auth()->user())->findOrFail($reservationId);
            }

            // Serialize stock allocations and releases within the facility.
            Facility::whereKey($facilityId)->lockForUpdate()->firstOrFail();

            if ($reservation) {
                $reservation = BloodReservation::where('facility_id', $facilityId)->lockForUpdate()->findOrFail($reservationId);
                if ($reservation->status !== 'approved') {
                    throw ValidationException::withMessages(['blood_reservation_id' => 'Only an approved reservation can be released.']);
                }

                $reservationRemaining = $reservation->units_requested - $reservation->releases()->sum('units_released');
                if ($data['units_released'] > $reservationRemaining) {
                    throw ValidationException::withMessages(['units_released' => 'This exceeds the remaining units on the reservation.']);
                }

                $batches = BloodInventory::where('facility_id', $facilityId)
                    ->where('blood_type', $reservation->blood_type)
                    ->where('component', $reservation->component)
                    ->whereIn('status', ['active', 'low_stock'])
                    ->where('units_available', '>', 0)
                    ->notExpired()
                    ->orderBy('expiration_date')->orderBy('expiration_time')->orderBy('id')
                    ->lockForUpdate()->get();
                $available = (int) $batches->sum('units_available');
                $reserved = ReservedStock::outstanding($facilityId, $reservation->blood_type, $reservation->component, $reservation->id);
                if ($available - $reserved < $data['units_released']) {
                    throw ValidationException::withMessages(['units_released' => 'There are not enough unreserved, unexpired matching units to complete this release.']);
                }

                $remaining = (int) $data['units_released'];
                $created = collect();
                foreach ($batches as $batch) {
                    if ($remaining <= 0) {
                        break;
                    }
                    $units = min($remaining, (int) $batch->units_available);
                    $release = BloodRelease::create([
                        ...$data,
                        'facility_id' => $facilityId,
                        'blood_inventory_id' => $batch->id,
                        'blood_reservation_id' => $reservation->id,
                        'patient_name' => $reservation->patient->name,
                        'units_released' => $units,
                    ]);
                    event(new BloodReleased($release));
                    $created->push($release);
                    $remaining -= $units;
                }
                if ($remaining > 0) {
                    throw ValidationException::withMessages(['units_released' => 'Stock changed. No release was saved. Please retry.']);
                }

                if ($reservation->releases()->sum('units_released') >= $reservation->units_requested) {
                    $reservation->update(['status' => 'fulfilled', 'reviewed_by' => auth()->id(), 'reviewed_at' => now()]);
                }

                return $created;
            }

            $stock = BloodInventory::whereKey($data['blood_inventory_id'])->lockForUpdate()->firstOrFail();
            $totalAvailable = BloodInventory::where('facility_id', $facilityId)
                ->where('blood_type', $stock->blood_type)->where('component', $stock->component)
                ->whereIn('status', ['active', 'low_stock'])->notExpired()->sum('units_available');
            $reserved = ReservedStock::outstanding($facilityId, $stock->blood_type, $stock->component);
            if ($totalAvailable - $reserved < $data['units_released']) {
                throw ValidationException::withMessages(['units_released' => 'These units are committed to approved reservations. Open the relevant reservation to release its blood.']);
            }

            $release = BloodRelease::create($data);
            event(new BloodReleased($release));

            return collect([$release]);
        });

        foreach ($releases as $release) {
            $this->logAudit('blood_release.created', $release, $data, $request);
        }

        $reservation = $reservationId
            ? FacilityScope::apply(BloodReservation::query()->with('patient'), auth()->user())->findOrFail($reservationId)
            : null;
        if ($reservation?->status === 'fulfilled') {
            try {
                $reservation->patient->notify(new BloodReservationStatusChanged($reservation));
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        if ($reservationId) {
            return redirect()->route('reservations.show', $reservationId)->with('success', $reservation?->status === 'fulfilled'
                ? 'All requested units have been released across the earliest-expiring matching stock batches.'
                : 'Release recorded across matching stock batches. The reservation remains open until all requested units are released.');
        }

        return redirect()->route('blood-releases.index')->with('success', 'Blood release recorded and inventory updated.');
    }

    public function show(BloodRelease $bloodRelease): View
    {
        $this->authorizeRecord($bloodRelease);

        return view('blood-releases.show', compact('bloodRelease'));
    }

    private function authorizeRecord(BloodRelease $record): void
    {
        if (! auth()->user()->isCentralAdmin() && $record->facility_id !== auth()->user()->facility_id) {
            abort(403);
        }
    }
}
