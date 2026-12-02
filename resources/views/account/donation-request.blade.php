@extends('layouts.app')

@section('content')
<div class="cbis-reference">
    <div class="cbis-page-heading">
        <div>
            <div class="cbis-eyebrow">Donation services</div>
            <h1 class="cbis-page-title mb-0">Request a donation visit</h1>
            <p class="cbis-page-subtitle">You do not need to register for a donation event. Blood Bank Staff review your request and choose the appointment date and time.</p>
        </div>
        <a href="{{ route('account.dashboard') }}" class="btn btn-outline-secondary">Back to Home</a>
    </div>

    @if($activeAppointment)
        <section class="card card-body mb-3" aria-live="polite">
            <h2 class="h5">You already have an active visit</h2>
            @if($activeAppointment->status === 'requested')
                <p class="mb-0">Your request was submitted {{ $activeAppointment->created_at->timezone('Asia/Manila')->format('M d, Y · g:i A') }} PHT and is waiting for staff review. Staff will set your appointment date and time. Check <a href="{{ route('account.status') }}">My Status</a> for updates.</p>
            @else
                <p class="mb-0">Your screening appointment is {{ $activeAppointment->scheduled_at?->timezone('Asia/Manila')->format('M d, Y · g:i A').' PHT' ?? 'being arranged' }}. Check <a href="{{ route('account.status') }}">My Status</a> for details.</p>
            @endif
        </section>
    @else
        <section class="card card-body mb-3">
            <h2 class="h5">Before you send the request</h2>
            <ul class="mb-0">
                <li>This is a request for a visit, not approval to donate.</li>
                <li>Blood Bank Staff review your donor record and choose the screening appointment date and time.</li>
                <li>Bring a valid ID. Staff will review your interview answers and conduct an in-person screening before any collection.</li>
                @if($nextDonationDate)<li>Your recorded earliest return date is <strong>{{ $nextDonationDate->format('M d, Y') }}</strong>; requests before this date are blocked.</li>@endif
            </ul>
        </section>

        <section class="card card-body">
            <h2 class="h5">Send request to Blood Bank Staff</h2>
            <p>Staff will contact you through your account and email when they set your appointment.</p>
            <form method="POST" action="{{ route('donor.donation-request.store') }}" class="js-confirm-action" data-confirm-title="Send donation visit request?" data-confirm-message="This asks Blood Bank Staff to review your donor record and choose an appointment time. It does not approve or record a donation." data-confirm-button="Send request">
                @csrf
                <label class="d-flex gap-2 align-items-start mb-3" for="donation-request-confirmed">
                    <input id="donation-request-confirmed" type="checkbox" name="request_confirmed" value="1" required class="mt-1">
                    <span>I understand staff must review me and schedule a visit, and that donation eligibility is decided in person.</span>
                </label>
                @error('request_confirmed')<p class="text-danger">{{ $message }}</p>@enderror
                <div class="d-flex flex-wrap gap-2">
                    <button class="btn btn-danger">Request donation appointment</button>
                    <a href="{{ route('public.map') }}" class="btn btn-outline-secondary">Browse donation events instead</a>
                </div>
            </form>
        </section>
    @endif
</div>
@endsection
