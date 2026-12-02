@extends('layouts.app')

@section('content')
<div class="cbis-reference cbis-status-page">
    <div class="cbis-page-heading">
        <div>
            <h1 class="cbis-page-title">My Status</h1>
            <p class="cbis-page-subtitle">Track your screening, appointments, donations, and blood requests in one place.</p>
        </div>
        <a href="{{ route('account.dashboard') }}" class="btn btn-outline-secondary">Back to Home</a>
    </div>

    @if($donor)
        @include('account.screening-status')

        <section class="card card-body mb-3" aria-labelledby="donor-appointments-heading">
            @php($activeDonationAppointment = $appointments->first(fn ($item) => in_array($item->status, ['requested', 'scheduled'], true)))
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <h2 class="h5 mb-0" id="donor-appointments-heading">Physical screening appointments</h2>
                @if(!$activeDonationAppointment)<a href="{{ route('donor.donation-request.create') }}" class="btn btn-outline-danger btn-sm">Request a donation visit</a>@else<span class="text-muted small">Scheduled by Blood Bank Staff</span>@endif
            </div>
            @forelse($appointments as $appointment)
                @php($appointmentTone = match($appointment->status) { 'completed' => 'cbis-tone-success', 'scheduled' => 'cbis-tone-warning', 'requested' => 'cbis-tone-warning', default => 'cbis-tone-danger' })
                <article class="border rounded p-3 mb-2">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <div>
                            <span class="cbis-inline-status {{ $appointmentTone }}">{{ str($appointment->status)->replace('_', ' ')->title() }}</span>
                            @if($appointment->scheduled_at)<strong class="d-block mt-2">{{ $appointment->scheduled_at->timezone('Asia/Manila')->format('M d, Y · g:i A') }} PHT</strong>@elseif($appointment->status === 'requested')<strong class="d-block mt-2">Request sent {{ $appointment->created_at->timezone('Asia/Manila')->format('M d, Y · g:i A') }} PHT</strong>@endif
                            <span>{{ $appointment->facility?->name ?? 'Blood Bank' }}</span>
                        </div>
                    </div>
                    @if($appointment->notes)<p class="mb-0 mt-2">{{ $appointment->notes }}</p>@endif
                    @if($appointment->status === 'requested')<small class="text-muted d-block mt-2">Waiting for Blood Bank Staff to review your request and set the appointment date and time.</small>@elseif($appointment->status === 'scheduled')<small class="text-muted d-block mt-2">This appointment is for screening. It does not guarantee approval to donate.</small>@elseif($appointment->status === 'no_show')<small class="text-muted d-block mt-2">This visit was marked missed. Contact the branch to arrange another appointment.</small>@endif
                </article>
            @empty
                <p class="mb-0">No physical screening appointment has been scheduled yet. Contact Blood Bank Staff to arrange a visit.</p>
            @endforelse
        </section>

        <section class="card card-body mb-3" aria-labelledby="donor-interview-heading">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <h2 class="h5 mb-0" id="donor-interview-heading">Blood donor interview</h2>
                <a class="btn btn-outline-danger btn-sm" href="{{ route('donor.interview.create') }}">Fill out interview sheet</a>
            </div>
            <p class="mb-0">{{ $todayInterview?->declared_at?->timezone('Asia/Manila')->toDateString() === now('Asia/Manila')->toDateString() ? 'Interview submitted today.' : 'No interview submitted today.' }} Complete the health questions on the day of your donation. Blood Bank Staff review your answers and perform screening before collection.</p>
        </section>

        <section class="card card-body mb-3" aria-labelledby="next-donation-heading">
            <h2 class="h5" id="next-donation-heading">Next whole-blood donation</h2>
            <p class="mb-0">{{ $nextDonationDate ? $nextDonationDate->format('M d, Y').' or later' : 'No previous donation recorded' }}. Staff screening is required at every visit; this date does not guarantee eligibility.</p>
        </section>

        <section class="card card-body mb-3" aria-labelledby="donation-records-heading">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <h2 class="h5 mb-0" id="donation-records-heading">Recorded donations</h2>
                <a href="{{ route('donor.history') }}" class="small">View full donation history</a>
            </div>
            @forelse($donations as $donation)
                @php($donationTone = match($donation->status) { 'verified' => 'cbis-tone-success', 'rejected' => 'cbis-tone-danger', default => 'cbis-tone-warning' })
                <article class="border rounded p-3 mb-2">
                    <strong>{{ $donation->donation_no }}</strong>
                    <span class="cbis-inline-status {{ $donationTone }}">{{ str($donation->status)->headline() }}</span>
                    <p class="mb-0 mt-2">{{ $donation->donated_at?->timezone('Asia/Manila')->format('M d, Y · g:i A') ?? 'Date not recorded' }} PHT · {{ $donation->blood_type }} · {{ $donation->volume_ml }} ml</p>
                    <small class="text-muted">{{ $donation->facility?->name ?? 'Blood Bank' }}</small>
                </article>
            @empty
                <p class="mb-0">No donation has been recorded yet. Staff add a record after an actual collection.</p>
            @endforelse
        </section>
    @else
        <section class="card card-body mb-3">
            <h2 class="h5">Donor status</h2>
            <p class="mb-0">Your donor profile is not set up yet. Donation screening and appointment information will appear here after it is created.</p>
        </section>
    @endif

    @if($donor)
        @include('account.donation-preparation')
    @endif

    <section class="card card-body mb-3" aria-labelledby="blood-request-status-heading">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <h2 class="h5 mb-0" id="blood-request-status-heading">Blood requests</h2>
            <a href="{{ route('reservations.index') }}" class="small">View all requests</a>
        </div>
        @forelse($reservations as $reservation)
            <article class="border rounded p-3 mb-2">
                @php($requestTone = in_array($reservation->status, ['rejected', 'cancelled']) ? 'cbis-tone-danger' : (in_array($reservation->status, ['approved', 'fulfilled']) ? 'cbis-tone-success' : 'cbis-tone-warning'))
                <div class="d-flex flex-wrap justify-content-between gap-2">
                    <div><strong>{{ $reservation->reference }}</strong><span class="text-muted"> · {{ $reservation->blood_type }} {{ $reservation->component }} · {{ $reservation->units_requested }} unit(s)</span></div>
                    <span class="cbis-inline-status {{ $requestTone }}">{{ str($reservation->status)->replace('_', ' ')->title() }}</span>
                </div>
                <p class="mb-1 mt-2">Submitted {{ $reservation->created_at->timezone('Asia/Manila')->format('M d, Y') }} · Needed {{ $reservation->needed_on?->format('M d, Y') ?? 'Date not set' }}</p>
                @if($reservation->review_notes)<p class="mb-1">Staff update: {{ $reservation->review_notes }}</p>@endif
                <a href="{{ route('reservations.show', $reservation) }}" class="small">Open request details</a>
            </article>
        @empty
            <p class="mb-0">No blood requests submitted.</p>
        @endforelse
    </section>

    <section class="card card-body" aria-labelledby="status-updates-heading">
        <h2 class="h5" id="status-updates-heading">Recent status updates</h2>
        @forelse($updates as $update)
            @php($updateData = $update->data ?? [])
            <article class="border-bottom py-2">
                <strong>{{ $updateData['title'] ?? 'Status update' }}</strong>
                <p class="mb-1">
                    @if($update->type === \App\Notifications\BloodReservationStatusChanged::class)
                        {{ $updateData['reference'] ?? 'Blood request' }}: {{ str($updateData['status'] ?? 'updated')->replace('_', ' ')->title() }}
                        @if($updateData['review_notes'] ?? null) — {{ $updateData['review_notes'] }}@endif
                    @elseif($update->type === \App\Notifications\DonorScreeningUpdated::class)
                        {{ str($updateData['status'] ?? 'awaiting')->replace('_', ' ')->title() }}
                        @if($updateData['donor_message'] ?? null) — {{ $updateData['donor_message'] }}@endif
                        @if($updateData['next_eligible_on'] ?? null) Earliest return date: {{ \Illuminate\Support\Carbon::parse($updateData['next_eligible_on'])->format('M d, Y') }}.@endif
                    @else
                        {{ $updateData['message'] ?? '' }}
                    @endif
                </p>
                <small class="text-muted">{{ $update->created_at?->timezone('Asia/Manila')->format('M d, Y · g:i A') }} PHT</small>
            </article>
        @empty
            <p class="mb-0">Screening, appointment, donation, and request updates will appear here.</p>
        @endforelse
    </section>
</div>
@endsection
