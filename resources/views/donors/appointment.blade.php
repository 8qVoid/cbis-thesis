@if(auth()->user()->isBloodBankStaff() && auth()->user()->can('manage donors'))
@php($nextDonationDate = \App\Support\DonationInterval::nextDate($donor->id))
@php($pendingAppointmentRequest = \App\Models\DonationAppointment::where('donor_id', $donor->id)->where('status', 'requested')->oldest()->first())
<section class="card card-body mt-3">
<h2 class="h5">Physical screening and donation visit</h2>
<p>Earliest return date: <strong>{{ $nextDonationDate?->format('M d, Y') ?? 'No prior donation or staff-set return date' }}</strong>. This is a scheduling guide, not medical clearance; staff must assess the donor at the visit.</p>
@foreach(\App\Models\DonationAppointment::with('facility')->where('donor_id', $donor->id)->latest()->limit(8)->get() as $appointment)
<p><strong>{{ str($appointment->status)->replace('_',' ')->title() }}</strong> — {{ $appointment->scheduled_at?->timezone('Asia/Manila')->format('M d, Y g:i A').' PHT' ?? 'Requested '.$appointment->created_at->timezone('Asia/Manila')->format('M d, Y g:i A').' PHT' }} - {{ $appointment->facility->name }}</p>
@if($appointment->facility_id === auth()->user()->facility_id)
@if($appointment->status === 'scheduled' && $appointment->scheduled_at->lte(now()))
<form method="POST" action="{{ route('donor-appointments.no-show', $appointment) }}" class="js-confirm-action mb-2" data-confirm-message="Mark this past appointment as a no-show? This will not record a donation or change inventory.">@csrf @method('PATCH')<button class="btn btn-outline-warning">Mark no-show</button></form>
@endif
@if($appointment->status === 'scheduled')
<form method="POST" action="{{ route('donor-appointments.cancel', $appointment) }}" class="js-confirm-action mb-3" data-confirm-message="Cancel this donor appointment?">@csrf @method('DELETE')<button class="btn btn-outline-danger">Cancel appointment</button></form>
@endif
@endif
@endforeach
@if($pendingAppointmentRequest)<div class="alert alert-info"><strong>Donation visit request awaiting review.</strong> Submitted {{ $pendingAppointmentRequest->created_at->timezone('Asia/Manila')->format('M d, Y g:i A') }} PHT. Scheduling below will respond to this request and notify the donor. It does not approve a donation.</div>@endif
<form method="POST" action="{{ route('donor-appointments.store', $donor) }}" class="js-confirm-action" data-confirm-title="{{ $pendingAppointmentRequest ? 'Schedule requested visit?' : 'Schedule donor visit?' }}" data-confirm-message="{{ $pendingAppointmentRequest ? 'This schedules the donor’s pending request and notifies them. It does not approve a donation.' : 'This replaces any active appointment and notifies the donor.' }}" data-confirm-button="Schedule appointment">
@csrf
<label for="appointment-date" class="form-label">{{ $pendingAppointmentRequest ? 'Choose appointment date and time for this request (Philippine time)' : 'Physical screening appointment date and time (Philippine time)' }}</label>
<input id="appointment-date" type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at') }}" class="form-control mb-2" required>
@error('scheduled_at')<p class="text-danger">{{ $message }}</p>@enderror
<label for="appointment-notes" class="form-label">Instructions (optional)</label>
<textarea id="appointment-notes" name="notes" class="form-control mb-2" maxlength="1000">{{ old('notes') }}</textarea>
<button class="btn btn-danger">{{ $pendingAppointmentRequest ? 'Review and schedule visit' : 'Schedule and notify donor' }}</button>
</form>
</section>
@endif
