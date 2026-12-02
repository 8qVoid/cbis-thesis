<?php
namespace App\Http\Controllers;

use App\Models\Donor;
use App\Models\DonationAppointment;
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
            $appointment = DonationAppointment::create([
                'donor_id' => $donor->id, 'facility_id' => $user->facility_id, 'scheduled_by' => $user->id,
                'scheduled_at' => $date->copy()->utc(), 'notes' => $data['notes'] ?? null,
            ]);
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
