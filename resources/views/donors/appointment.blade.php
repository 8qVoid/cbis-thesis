@if(auth()->user()->isBloodBankStaff() && auth()->user()->can('manage donors'))
@php($nextDonationDate = \App\Support\DonationInterval::nextDate($donor->id))
<section class="card card-body mt-3">
<h2 class="h5">Schedule donation appointment</h2>
<p>Earliest next whole-blood donation: <strong>{{ $nextDonationDate?->format('M d, Y') ?? 'No prior donation recorded' }}</strong>. Staff screening is still required.</p>
@foreach(\App\Models\DonationAppointment::with('facility')->where('donor_id', $donor->id)->where('status', 'scheduled')->get() as $appointment)
<p>Scheduled: {{ $appointment->scheduled_at->timezone('Asia/Manila')->format('M d, Y g:i A') }} PHT - {{ $appointment->facility->name }}</p>
@if($appointment->facility_id === auth()->user()->facility_id)
<form method="POST" action="{{ route('donor-appointments.cancel', $appointment) }}" class="js-confirm-action mb-3" data-confirm-message="Cancel this donor appointment?">@csrf @method('DELETE')<button class="btn btn-outline-danger">Cancel appointment</button></form>
@endif
@endforeach
<form method="POST" action="{{ route('donor-appointments.store', $donor) }}" class="js-confirm-action" data-confirm-title="Schedule donor visit?" data-confirm-message="This replaces any active appointment and notifies the donor." data-confirm-button="Schedule appointment">
@csrf
<label for="appointment-date" class="form-label">Appointment date and time (Philippine time)</label>
<input id="appointment-date" type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at') }}" class="form-control mb-2" required>
@error('scheduled_at')<p class="text-danger">{{ $message }}</p>@enderror
<label for="appointment-notes" class="form-label">Instructions (optional)</label>
<textarea id="appointment-notes" name="notes" class="form-control mb-2" maxlength="1000">{{ old('notes') }}</textarea>
<button class="btn btn-danger">Schedule and notify donor</button>
</form>
</section>
@endif
