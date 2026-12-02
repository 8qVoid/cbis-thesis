@extends('layouts.app')
@section('content')
@php($latestReservation = $reservations->first())
<div class="cbis-reference cbis-combined">
    <div class="cbis-page-heading">
        <div><h1 class="cbis-page-title">Your dashboard</h1><p class="cbis-page-subtitle">Welcome, {{ $user->first_name ?: str($user->name)->before(' ') }}. Manage your donations and blood requests.</p></div>

    </div>
    @include('account.screening-status')
    @if($donor)
    <section class="card card-body mb-3">
      <h2 class="h5">Physical screening and donation appointments</h2>
      @forelse(\App\Models\DonationAppointment::with('facility')->where('donor_id', $donor->id)->latest('scheduled_at')->limit(3)->get() as $appointment)
        <p><span class="cbis-inline-status {{ $appointment->status === 'scheduled' ? 'cbis-tone-warning' : ($appointment->status === 'completed' ? 'cbis-tone-success' : 'cbis-tone-danger') }}">{{ str($appointment->status)->replace('_',' ')->title() }}</span><br><strong>{{ $appointment->scheduled_at->timezone('Asia/Manila')->format('M d, Y g:i A') }} PHT</strong><br>{{ $appointment->facility->name }}<br>{{ $appointment->notes }}</p>
        @if($appointment->status === 'scheduled')<small>Staff assigned this physical screening visit. Contact the branch to change it. Screening is required and the appointment does not guarantee donation eligibility.</small>@elseif($appointment->status === 'no_show')<small>Contact the branch if you want to arrange a new appointment.</small>@endif
      @empty<p class="mb-0">No appointment recorded. Contact Blood Bank Staff to arrange your next visit.</p>@endforelse
    </section>
    @endif
    @if($donor)
    @php($nextDonationDate = \App\Support\DonationInterval::nextDate($donor->id))
    <section class="card card-body mb-3">
        <h2 class="h5">Blood donor interview</h2>
        <p class="mb-2">Complete the health questions and declaration on the day you donate. Blood Bank Staff review your answers and perform screening before collection.</p>
        @php($todayInterview = $donor->interviews()->latest('declared_at')->first())
        <p class="mb-2">{{ $todayInterview?->declared_at?->timezone('Asia/Manila')->toDateString() === now('Asia/Manila')->toDateString() ? 'Interview submitted today.' : 'No interview submitted today.' }}</p>
        <div><a class="btn btn-outline-danger" href="{{ route('donor.interview.create') }}">Fill out interview sheet</a></div>
    </section>
    <section class="card card-body mb-3">
        <h2 class="h5">Next whole-blood donation</h2>
        <p class="mb-0">{{ $nextDonationDate ? $nextDonationDate->format('M d, Y').' or later' : 'No previous donation recorded' }}. Staff screening is required at each visit.</p>
    </section>
    @endif
    <section class="card card-body mb-3">
        <h2 class="h5">Donation updates</h2>
        @forelse($user->notifications()->where('type', \App\Notifications\DonorUpdate::class)->latest()->limit(5)->get() as $update)
        <p><strong>{{ $update->data['title'] }}</strong><br>{{ $update->data['message'] }}</p>
        @empty<p class="mb-0">Donation confirmations and appointment updates will appear here.</p>@endforelse
    </section>
    @include('account.donation-preparation')
    <div class="cbis-combined-grid" data-live-region="account-combined-cards">
        <section class="card cbis-combined-card">
            <div class="cbis-reference-request-title"><span class="cbis-reference-icon"><x-ui.icon name="drop" /></span><h2>Donation Services</h2></div>
            <div class="cbis-service-card-content">
            @if($donationHistory->isEmpty())
                <div class="cbis-empty-message"><strong>No donations recorded yet</strong><p>Join an approved event. Staff record your donation after collection.</p></div>
            @endif
            <dl class="cbis-combined-facts cbis-combined-stats">
                <div><dt>Blood type</dt><dd>{{ $donor?->blood_type ?? 'Not recorded' }}</dd></div>
                @if($donationHistory->isNotEmpty())
                <div><dt>Donations</dt><dd>{{ $donationHistory->count() }}</dd></div>
                <div><dt>Last donation</dt><dd>{{ $donationHistory->first()?->donated_at?->format('M d, Y') ?? 'No donations recorded' }}</dd></div>
                @endif
                @if($upcomingEvents->isNotEmpty())
                <div><dt>Next approved event</dt><dd>{{ $upcomingEvents->first()?->event_date?->format('M d, Y') ?? 'No upcoming events' }}</dd></div>
                @endif
            </dl>
            </div>
            <div class="cbis-service-card-actions">
            <a href="{{ route('public.map') }}" class="btn btn-danger cbis-reference-action"><x-ui.icon name="calendar" /> Find Donation Event</a>
            <a href="{{ route('donor.history') }}" class="cbis-combined-detail">View donation history <span aria-hidden="true">›</span></a>
            </div>
        </section>
        <section class="card cbis-combined-card">
            <div class="cbis-reference-request-title"><span class="cbis-reference-icon"><x-ui.icon name="report" /></span><h2>My Blood Requests</h2></div>
            <div class="cbis-service-card-content">
            @if($latestReservation)
            <dl class="cbis-combined-facts">
                <div><dt>Latest request</dt><dd>{{ $latestReservation->reference }}</dd></div>
                <div><dt>Status</dt><dd><span class="cbis-inline-status {{ in_array($latestReservation->status, ['rejected', 'cancelled']) ? 'cbis-tone-danger' : (in_array($latestReservation->status, ['approved', 'fulfilled']) ? 'cbis-tone-success' : 'cbis-tone-warning') }}">{{ str($latestReservation->status)->replace('_', ' ')->title() }}</span></dd></div>
                <div><dt>Required documents</dt><dd>ID + doctor's blood request</dd></div>
                <div><dt>Processing location</dt><dd>Bacolod Main Chapter</dd></div>
            </dl>
            @else
                <div class="cbis-empty-message"><strong>No requests yet</strong><p>Prepare your ID and doctor's blood request to get started.</p></div>
                <dl class="cbis-combined-facts"><div><dt>Processing location</dt><dd>Bacolod Main Chapter</dd></div></dl>
            @endif
            </div>
            <div class="cbis-service-card-actions">
            <a href="{{ route('reservations.create') }}" class="btn btn-danger cbis-reference-action"><x-ui.icon name="report" /> Request Blood</a>
            <a href="{{ route('reservations.index') }}" class="cbis-combined-detail">View blood request history <span aria-hidden="true">›</span></a>
            </div>
        </section>
    </div>
    <details class="cbis-page-help mt-3"><summary>About your services</summary><p>Your donor account lets you find donation events, view screening results, and submit blood requests. Blood Bank Staff handle screening and request decisions.</p></details>
</div>
@endsection
