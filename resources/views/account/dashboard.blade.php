@extends('layouts.app')
@section('content')
@php($latestReservation = $reservations->first())
<div class="cbis-reference cbis-combined">
    <div class="cbis-page-heading">
        <div><h1 class="cbis-page-title">Home</h1><p class="cbis-page-subtitle">Welcome, {{ $user->first_name ?: str($user->name)->before(' ') }}. Find donor services and manage your blood requests.</p></div>
        @if($donor)<a href="{{ route('account.status') }}" class="btn btn-outline-danger">View My Status</a>@endif
    </div>
    <div class="cbis-combined-grid" data-live-region="account-combined-cards">
        <section class="card cbis-combined-card">
            <div class="cbis-reference-request-title"><span class="cbis-reference-icon"><x-ui.icon name="drop" /></span><h2>Donation Services</h2></div>
            <div class="cbis-service-card-content">
            @if($donationHistory->isEmpty())
                <div class="cbis-empty-message"><strong>No donations recorded yet</strong><p>Request a donation visit directly, or join an approved event. Staff review and schedule direct requests.</p></div>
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
            <a href="{{ route('donor.donation-request.create') }}" class="btn btn-danger cbis-reference-action"><x-ui.icon name="drop" /> Request Donation Visit</a>
            <a href="{{ route('public.map') }}" class="cbis-combined-detail">Browse donation events <span aria-hidden="true">›</span></a>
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
    <details class="cbis-page-help mt-3"><summary>About your services</summary><p>Your donor account lets you request a donation visit without joining an event, optionally register for events, view screening results, and submit blood requests. Blood Bank Staff review requests and set appointment times.</p></details>
</div>
@endsection
