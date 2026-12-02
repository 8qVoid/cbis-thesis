<?php
namespace App\Http\Controllers;

use App\Models\Donor;
use App\Models\DonationAppointment;
use App\Models\User;
use App\Notifications\DonationAppointmentRequested;
use App\Notifications\DonorUpdate;
use App\Support\DonationAgePolicy;
use App\Support\DonationInterval;
use App\Support\DonorScope;
use App\Support\MainChapter;
use App\Traits\LogsAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DonationAppointmentController extends Controller
{
    use LogsAudit;

    public function createRequest(Request $request)
    {
        $donor = $request->user()->donorProfile()->with('latestScreening')->firstOrFail();
        $activeAppointment = DonationAppointment::where('donor_id', $donor->id)
            ->whereIn('status', ['requested', 'scheduled'])->latest()->first();
        $nextDonationDate = DonationInterval::nextDate($donor->id);

        return view('account.donation-request', compact('donor', 'activeAppointment', 'nextDonationDate'));
    }

    public function requestAppointment(Request $request)
    {
        $user = $request->user();
        $donor = $user->donorProfile()->with('latestScreening')->firstOrFail();
        $request->validate(['request_confirmed' => ['accepted']]);

        if (! DonationAgePolicy::isOldEnough($donor->birth_date)) {
            throw ValidationException::withMessages(['request_confirmed' => DonationAgePolicy::message()]);
        }

        $facilityId = MainChapter::ids()->orderBy('id')->value('id');
        abort_unless($facilityId, 503, 'Donation appointment requests are temporarily unavailable. Please contact the main chapter.');

        $appointment = DB::transaction(function () use ($donor, $facilityId, $request) {
            Donor::whereKey($donor->id)->lockForUpdate()->firstOrFail();
            $existing = DonationAppointment::where('donor_id', $donor->id)
                ->whereIn('status', ['requested', 'scheduled'])->lockForUpdate()->first();
            if ($existing) {
                throw ValidationException::withMessages(['request_confirmed' => $existing->status === 'scheduled'
                    ? 'You already have a scheduled visit. Check My Status for its date.'
                    : 'Your donation appointment request is already awaiting staff review.']);
            }

            $next = DonationInterval::nextDate($donor->id);
            if ($next && now('Asia/Manila')->startOfDay()->lt($next->copy()->startOfDay())) {
                throw ValidationException::withMessages(['request_confirmed' => 'You can request an appointment on or after '.$next->format('M d, Y').'.']);
            }

            $review = $donor->latestScreening;
            if ($review?->status === 'deferred' && $review->next_eligible_on
                && now('Asia/Manila')->toDateString() < $review->next_eligible_on->toDateString()) {
                throw ValidationException::withMessages(['request_confirmed' => 'Your screening decision asks you to return on or after '.$review->next_eligible_on->format('M d, Y').'.']);
            }

            $appointment = DonationAppointment::create([
                'donor_id' => $donor->id,
                'facility_id' => $facilityId,
                'status' => 'requested',
                'notes' => null,
            ]);
            $this->logAudit('donation_appointment.requested', $appointment, [], $request);

            return $appointment;
        });

        try {
            $user->notify(new DonorUpdate('Donation visit request received', 'Blood Bank Staff will review your request and contact you with a screening appointment. Your request is not approval to donate.'));
        } catch (\Throwable $e) { report($e); }
        try {
            User::role(['Blood Bank Staff', 'Medical Staff / Nurse'])
                ->where('facility_id', $appointment->facility_id)->where('is_active', true)
                ->each(fn (User $staff) => $staff->notify(new DonationAppointmentRequested($appointment, $donor)));
        } catch (\Throwable $e) { report($e); }

        return redirect()->route('account.status')->with('success', 'Your donation visit request was sent to Blood Bank Staff for review. They will set the appointment date and time.');
    }

    public function store(Request $request, Donor $donor)
    {
        $user = $request->user();
        abort_unless($user->isBloodBankStaff() && $user->can('manage donors')
            && MainChapter::contains($user->facility_id) && $user->facility?->is_active, 403);
        abort_unless(DonorScope::apply(Donor::query(), $user)->whereKey($donor->id)->exists(), 403);
        $data = $request->validate([
            'scheduled_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $date = Carbon::createFromFormat('Y-m-d\TH:i', $data['scheduled_at'], 'Asia/Manila')->startOfMinute();
        if ($date->isPast()) throw ValidationException::withMessages(['scheduled_at' => 'Choose a future appointment in Philippine time.']);
        if (! DonationAgePolicy::isOldEnough($donor->birth_date)) {
            throw ValidationException::withMessages(['scheduled_at' => DonationAgePolicy::message()]);
        }
        $appointment = DB::transaction(function () use ($donor, $user, $date, $data, $request) {
            Donor::whereKey($donor->id)->lockForUpdate()->firstOrFail();
            $next = DonationInterval::nextDate($donor->id);
            if ($next && $date->lt($next)) {
                throw ValidationException::withMessages(['scheduled_at' => 'Schedule on or after '.$next->format('M d, Y').'.']);
            }
            $review = $donor->latestScreening;
            if ($review?->status === 'deferred' && $review->review_on && $date->toDateString() < $review->review_on->toDateString()) {
                throw ValidationException::withMessages(['scheduled_at' => 'Schedule on or after the donor screening review date.']);
            }
            DonationAppointment::where('donor_id', $donor->id)->where('status', 'scheduled')->update(['status' => 'rescheduled']);
            $appointment = DonationAppointment::where('donor_id', $donor->id)->where('status', 'requested')->latest()->lockForUpdate()->first();
            if ($appointment) {
                $appointment->update([
                    'facility_id' => $user->facility_id, 'scheduled_by' => $user->id,
                    'scheduled_at' => $date->copy()->utc(), 'status' => 'scheduled', 'notes' => $data['notes'] ?? null,
                ]);
            } else {
                $appointment = DonationAppointment::create([
                    'donor_id' => $donor->id, 'facility_id' => $user->facility_id, 'scheduled_by' => $user->id,
                    'scheduled_at' => $date->copy()->utc(), 'notes' => $data['notes'] ?? null,
                ]);
            }
            $this->logAudit('donation_appointment.scheduled', $appointment, [], $request);
            return $appointment;
        });
        try {
            $donor->user?->notify(new DonorUpdate('Donation appointment scheduled',
                'Staff scheduled your visit for '.$date->format('M d, Y g:i A').' PHT at '.$user->facility->name.
                '. '.$appointment->notes.' Screening is required before donating.'));
        } catch (\Throwable $e) { report($e); }
        return back()->with('success', 'Appointment saved. The donor can view it on their dashboard; an email notification was requested.');
    }
    public function cancel(Request $request, DonationAppointment $appointment)
    {
        $user = $request->user();
        abort_unless($user->isBloodBankStaff() && $user->can('manage donors')
            && $user->facility_id === $appointment->facility_id && MainChapter::contains($user->facility_id), 403);
        $changed = DonationAppointment::whereKey($appointment->id)->where('status', 'scheduled')->update(['status' => 'cancelled']);
        abort_unless($changed, 409, 'This appointment is already closed.');
        $this->logAudit('donation_appointment.cancelled', $appointment, [], $request);
        try { $appointment->donor->user?->notify(new DonorUpdate('Appointment cancelled', 'Your appointment on '.$appointment->scheduled_at->timezone('Asia/Manila')->format('M d, Y g:i A').' PHT was cancelled by staff. Contact the branch to arrange another visit.')); }
        catch (\Throwable $e) { report($e); }
        return back()->with('success', 'Appointment cancelled.');
    }

    public function markNoShow(Request $request, DonationAppointment $appointment)
    {
        $user = $request->user();
        abort_unless($user->isBloodBankStaff() && $user->can('manage donors')
            && $user->facility_id === $appointment->facility_id && MainChapter::contains($user->facility_id), 403);
        abort_unless($appointment->scheduled_at->lte(now()), 409, 'A future appointment cannot be marked as a no-show.');
        $changed = DonationAppointment::whereKey($appointment->id)->where('status', 'scheduled')
            ->where('scheduled_at', '<=', now())->update(['status' => 'no_show']);
        abort_unless($changed, 409, 'This appointment is already closed.');
        $this->logAudit('donation_appointment.no_show', $appointment, [], $request);
        try {
            $appointment->donor->user?->notify(new DonorUpdate(
                'Donation appointment marked as missed',
                'Your appointment on '.$appointment->scheduled_at->timezone('Asia/Manila')->format('M d, Y g:i A').' PHT was marked as missed. Contact the branch to arrange another visit. No donation was recorded.'
            ));
        } catch (\Throwable $e) { report($e); }
        return back()->with('success', 'Appointment marked as no-show. No donation or inventory was recorded.');
    }
}
