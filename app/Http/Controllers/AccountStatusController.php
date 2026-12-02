<?php

namespace App\Http\Controllers;

use App\Models\DonationAppointment;
use App\Models\DonationRecord;
use App\Notifications\BloodReservationStatusChanged;
use App\Notifications\DonorScreeningUpdated;
use App\Notifications\DonorUpdate;
use App\Support\DonationInterval;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountStatusController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->hasAnyRole(['Donor', 'Patient']), 403);

        $donor = $user->donorProfile()->with(['facility', 'latestScreening'])->first();
        $appointments = $donor
            ? DonationAppointment::with('facility')->where('donor_id', $donor->id)->latest('created_at')->limit(10)->get()
            : collect();
        $donations = $donor
            ? DonationRecord::with('facility')->where('donor_id', $donor->id)->latest('donated_at')->limit(10)->get()
            : collect();
        $todayInterview = $donor?->interviews()->latest('declared_at')->first();
        $nextDonationDate = $donor ? DonationInterval::nextDate($donor->id) : null;
        $reservations = $user->bloodReservations()->with('facility')->latest()->limit(10)->get();
        $updates = $user->notifications()
            ->whereIn('type', [DonorUpdate::class, DonorScreeningUpdated::class, BloodReservationStatusChanged::class])
            ->latest()
            ->limit(10)
            ->get();

        return view('account.status', compact('user', 'donor', 'appointments', 'donations', 'reservations', 'updates', 'todayInterview', 'nextDonationDate'));
    }
}
