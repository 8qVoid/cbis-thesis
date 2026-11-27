<?php

namespace App\Http\Controllers;

use App\Models\DonationSchedule;
use App\Models\EventRegistration;
use App\Support\DonationAgePolicy;
use App\Support\DonationInterval;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DonorEventRegistrationController extends Controller
{
    public function index(): View
    {
        $donor = auth()->user()?->donorProfile;
        abort_unless($donor, 403);

        $registrations = EventRegistration::query()
            ->with(['event.facility'])
            ->where('donor_id', $donor->id)
            ->latest('registered_at')
            ->paginate(15);

        return view('donor-portal.events', compact('registrations'));
    }

    public function join(DonationSchedule $donationSchedule): View|RedirectResponse
    {
        $donor = auth()->user()?->donorProfile;
        if ($donor && ! DonationAgePolicy::isOldEnough($donor->birth_date)) {
            return redirect()->route('public.map')->withErrors(['event' => DonationAgePolicy::message()]);
        }

        if ($donor && ($next = DonationInterval::nextDate($donor->id)) && $donationSchedule->event_date->toDateString() < $next->toDateString()) {
            return redirect()->route('public.map')->withErrors(['event' => 'Your next whole-blood donation is on or after '.$next->format('M d, Y').'. Choose a later event.']);
        }

        if ($this->hasActiveRegistration($donationSchedule)) {
            return redirect()
                ->route('donor.events.index')
                ->with('success', 'You are already registered for this event. Your registration is shown below.');
        }

        abort_unless($donationSchedule->isRegistrationOpen(), 422, 'This event is no longer open for registration.');

        return view('donor-portal.confirm-event-registration', compact('donationSchedule'));
    }

    public function store(DonationSchedule $donationSchedule): RedirectResponse
    {
        $donor = auth()->user()?->donorProfile;
        if ($donor && ! DonationAgePolicy::isOldEnough($donor->birth_date)) {
            return redirect()->route('public.map')->withErrors(['event' => DonationAgePolicy::message()]);
        }

        if ($donor && ($next = DonationInterval::nextDate($donor->id)) && $donationSchedule->event_date->toDateString() < $next->toDateString()) {
            return redirect()->route('public.map')->withErrors(['event' => 'Your next whole-blood donation is on or after '.$next->format('M d, Y').'. Choose a later event.']);
        }

        $created = $this->registerForEvent($donationSchedule);

        return redirect()->route($created ? 'public.map' : 'donor.events.index')->with(
            'success',
            $created ? 'You are now registered for this event.' : 'You are already registered for this event. Your registration is shown below.'
        );
    }

    public function destroy(DonationSchedule $donationSchedule): RedirectResponse
    {
        $donor = auth()->user()?->donorProfile;
        abort_unless($donor, 403);

        if (! $donationSchedule->isRegistrationOpen()) {
            return back()->withErrors(['event' => 'This event registration can no longer be cancelled.']);
        }

        $cancelled = EventRegistration::query()
            ->where('donation_schedule_id', $donationSchedule->id)
            ->where('donor_id', $donor->id)
            ->where('status', 'registered')
            ->update(['status' => 'cancelled']);

        if (! $cancelled) {
            return back()->withErrors(['event' => 'This event registration was already closed.']);
        }

        return back()->with('success', 'Your event registration has been cancelled.');
    }

    private function registerForEvent(DonationSchedule $donationSchedule): bool
    {
        $donor = auth()->user()?->donorProfile;
        abort_unless($donor, 403);

        $existingRegistration = EventRegistration::query()
            ->where('donation_schedule_id', $donationSchedule->id)
            ->where('donor_id', $donor->id)
            ->first();

        if (in_array($existingRegistration?->status, ['registered', 'attended'], true)) {
            return false;
        }

        abort_unless($donationSchedule->isRegistrationOpen(), 422, 'This event is no longer open for registration.');

        EventRegistration::query()->updateOrCreate(
            [
                'donation_schedule_id' => $donationSchedule->id,
                'donor_id' => $donor->id,
            ],
            [
                'facility_id' => $donationSchedule->facility_id,
                'status' => 'registered',
                'registered_at' => now(),
            ]
        );

        return true;
    }

    private function hasActiveRegistration(DonationSchedule $donationSchedule): bool
    {
        $donor = auth()->user()?->donorProfile;

        if (! $donor) {
            return false;
        }

        return EventRegistration::query()
            ->where('donation_schedule_id', $donationSchedule->id)
            ->where('donor_id', $donor->id)
            ->whereIn('status', ['registered', 'attended'])
            ->exists();
    }
}
