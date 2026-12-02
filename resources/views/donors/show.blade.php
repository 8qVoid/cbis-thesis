@extends('layouts.app')
@section('content')
@php
    $screeningStatus = $donor->latestScreening?->status ?? 'awaiting';
    $screeningTone = match ($screeningStatus) {
        'eligible' => 'cbis-tone-success',
        'deferred' => 'cbis-tone-danger',
        default => 'cbis-tone-warning',
    };
    $lastDonation = $donor->donationRecords()->withTrashed()->latest('donated_at')->first();
    $earliestReturn = \App\Support\DonationInterval::nextDate($donor->id);
@endphp
<div class="cbis-page-heading">
    <div><div class="cbis-eyebrow">Donor profile</div><h1 class="cbis-page-title mb-0">{{ $donor->full_name }}</h1><p class="cbis-page-subtitle">Identity, contact information, and current screening status.</p></div>
    <div class="d-flex flex-wrap gap-2"><a href="{{ route('donors.index') }}" class="btn btn-outline-secondary">Back to donors</a></div>
</div>
@can('manage donors')
@if($lastDonation && $earliestReturn && now('Asia/Manila')->startOfDay()->lt($earliestReturn))
<div class="alert alert-warning mt-3" role="status"><strong>Walk-in donation interval warning.</strong> Last donation: {{ $lastDonation->donated_at->timezone('Asia/Manila')->format('M d, Y g:i A') }} PHT. Earliest return: {{ $earliestReturn->format('M d, Y') }}. Do not record a donation before that date; assess the donor in person and follow qualified screening guidance.</div>
@else
<div class="alert alert-info mt-3" role="status"><strong>Walk-in screening check.</strong> Last donation: {{ $lastDonation?->donated_at?->timezone('Asia/Manila')->format('M d, Y g:i A').' PHT' ?? 'No donation recorded' }}. Earliest return: {{ $earliestReturn?->format('M d, Y') ?? 'Not restricted by recorded history' }}. Confirm identity and conduct today’s physical screening before recording any collection.</div>
@endif
@endcan
<div class="cbis-donor-staff-summary" data-live-region="donor-details">
    <section class="card"><small>Blood type</small><strong>{{ $donor->blood_type }}</strong></section>
    <section class="card"><small>Age</small><strong>{{ $donor->birth_date?->age ?? '—' }}</strong><span>{{ $donor->birth_date?->format('M j, Y') ?? 'Birth date not recorded' }}</span></section>
    <section class="card"><small>Eligibility</small><span class="cbis-inline-status {{ $screeningTone }}">{{ $donor->screening_label }}</span></section>
    <section class="card"><small>Home facility</small><strong class="cbis-summary-text">{{ $donor->facility?->name ?? 'Not assigned' }}</strong></section>
</div>
<section class="card mt-3">
    <div class="card-header cbis-card-title"><span>Contact information</span></div>
    <div class="card-body">@can('view detailed donors')<dl class="cbis-record-details mb-0"><div><dt>Mobile number</dt><dd>{{ $donor->contact_number ?: 'Not recorded' }}</dd></div><div><dt>Email</dt><dd>{{ $donor->email ?: $donor->user?->email ?: 'Not recorded' }}</dd></div><div class="cbis-detail-span"><dt>Address</dt><dd>{{ $donor->address ?: 'Not recorded' }}</dd></div></dl>@else<p class="text-muted mb-0">Contact details and private records are restricted to Blood Bank Staff.</p>@endcan</div>
</section>
@can('manage donors')
@php($latestInterview = $donor->interviews()->latest('declared_at')->first())
@php($unsafeInterviewToday = $donor->interviews()->where('cue_response', 'not_safe')->whereBetween('declared_at', [now('Asia/Manila')->startOfDay()->utc(), now('Asia/Manila')->endOfDay()->utc()])->exists())
<section class="card mt-3"><div class="card-header cbis-card-title">Donor interview sheet</div><div class="card-body">
@if($latestInterview)
<p>Submitted {{ $latestInterview->declared_at->timezone('Asia/Manila')->format('M d, Y g:i A') }} PHT. Review the donor’s answers with them and record today’s on-site examination below.</p>
@if($latestInterview->declared_at->timezone('Asia/Manila')->toDateString() !== now('Asia/Manila')->toDateString())<div class="alert alert-warning">This interview is from an earlier day. Ask the donor to submit a new one before recording today's collection.</div>@endif
@if($unsafeInterviewToday)<div class="alert alert-danger">The donor marked this unit as not safe for transfusion today. Follow the confidential unit exclusion procedure. Do not collect or release it.</div>@endif
<details><summary>Review donor answers ({{ count(\App\Support\DonorInterviewQuestions::QUESTIONS) }} questions; authorized BBS staff only)</summary>
<dl class="row mt-3">@foreach($latestInterview->personal_details as $key => $value)<dt class="col-sm-4">{{ str($key)->replace('_',' ')->title() }}</dt><dd class="col-sm-8">{{ $value ?: '—' }}</dd>@endforeach</dl>
@foreach(\App\Support\DonorInterviewQuestions::QUESTIONS as $number => $question)
@if(isset($latestInterview->answers[$number]))<p class="mb-2"><strong>{{ $number }}. {{ $question }}</strong><br>{{ ucfirst($latestInterview->answers[$number]['answer']) }}@if($latestInterview->answers[$number]['remark']) — {{ $latestInterview->answers[$number]['remark'] }}@endif</p>@endif
@endforeach
@foreach(['last_childbirth_on'=>'Last childbirth','last_menstrual_period_on'=>'Last menstrual period'] as $key=>$label)@if($latestInterview->answers[$key] ?? null)<p>{{ $label }}: {{ $latestInterview->answers[$key] }}</p>@endif @endforeach
</details>
@else<p class="mb-0">No donor interview submitted. Ask the donor to complete it in their account before collection.</p>@endif
</div></section>
@if($donor->latestScreening?->physical_exam)
<section class="card mt-3"><div class="card-header cbis-card-title">Most recent physical screening measurements</div><div class="card-body">
<p class="small text-muted">Recorded {{ $donor->latestScreening->created_at->timezone('Asia/Manila')->format('M d, Y g:i A') }} PHT. These are historical measurements; conduct a new examination for today’s visit.</p>
<dl class="row mb-0">@foreach(['weight_kg'=>'Body weight (kg)','specific_gravity'=>'Specific gravity','hemoglobin'=>'Hemoglobin','hematocrit'=>'Hematocrit (%)','rbc'=>'RBC','wbc'=>'WBC','platelet_count'=>'Platelet count','blood_type'=>'Confirmed blood type','blood_pressure'=>'Blood pressure','pulse_rate'=>'Pulse rate (bpm)','body_temperature_c'=>'Body temperature (°C)','general_appearance'=>'General appearance','skin'=>'Skin','heent'=>'HEENT','heart_and_lungs'=>'Heart and lungs'] as $key=>$label)@if(isset($donor->latestScreening->physical_exam[$key]) && $donor->latestScreening->physical_exam[$key] !== '')<dt class="col-sm-4">{{ $label }}</dt><dd class="col-sm-8">{{ $donor->latestScreening->physical_exam[$key] }}</dd>@endif @endforeach</dl>
</div></section>
@endif
@php($donorMeetsMinimumAge = \App\Support\DonationAgePolicy::isOldEnough($donor->birth_date))
<section class="card mt-3 cbis-screening-panel">
    <div class="card-body">
    <div class="cbis-screening-panel-header" data-live-region="donor-screening-header">
        <div>
            <small>Blood Bank Staff decision</small>
            <h2 class="h5">Record screening decision</h2>
            <p>Choose the result after checking the donor’s age, health condition, and screening requirements.</p>
        </div>
        <span class="cbis-inline-status {{ $screeningTone }}">{{ $donor->screening_label }}</span>
    </div>
    @include('account.screening-status')
    @unless($donorMeetsMinimumAge)
        <div class="alert alert-warning">This donor profile can stay active, but eligibility cannot be approved until the donor is at least {{ \App\Support\DonationAgePolicy::MINIMUM_AGE }}.</div>
    @endunless
    <form method="POST" action="{{ route('donors.screening', $donor) }}" class="cbis-compact-form">
        @csrf @method('PATCH')
        <div class="row g-3"><div class="col-lg-5"><label for="screeningStatus" class="form-label">Decision after screening</label>
        <select id="screeningStatus" name="status" class="form-select">
            @foreach(['awaiting' => 'Awaiting screening', 'eligible' => 'Eligible at this screening', 'deferred' => 'Deferred'] as $value => $label)
            <option value="{{ $value }}" @selected(old('status', $donor->latestScreening?->status ?? 'awaiting') === $value) @disabled($value === 'eligible' && ! $donorMeetsMinimumAge)>{{ $label }}{{ $value === 'eligible' && ! $donorMeetsMinimumAge ? ' — donor must be 18+' : '' }}</option>
            @endforeach
        </select></div><div class="col-lg-7"><label for="screeningReview" class="form-label">Review date (optional)</label><input id="screeningReview" type="date" name="review_on" min="{{ today()->toDateString() }}" value="{{ old('review_on') }}" class="form-control"></div>
        <div class="col-lg-6"><label for="nextEligibleOn" class="form-label">Earliest return / next-eligible date <span class="text-muted">(required when deferred)</span></label><input id="nextEligibleOn" type="date" name="next_eligible_on" min="{{ today()->toDateString() }}" value="{{ old('next_eligible_on', $donor->latestScreening?->next_eligible_on?->toDateString()) }}" class="form-control">@error('next_eligible_on')<small class="text-danger">{{ $message }}</small>@enderror<small class="text-muted">Set this based on the qualified screener’s decision. The system still enforces the minimum 3-month whole-blood interval.</small></div>
        <div class="col-12"><h3 class="h6 mt-2">Physical examination and initial screening</h3><p class="small text-muted">Enter measurements taken at this visit. Weight, hemoglobin, blood pressure, pulse, and temperature are required before marking the donor eligible. The Philippine Red Cross qualification requires a measured weight of at least {{ \App\Support\DonationWeightPolicy::MINIMUM_KG }} kg.</p></div>
        <div class="col-md-3"><label class="form-label" for="examWeight">Body weight (kg)</label><input id="examWeight" type="number" step="0.1" min="1" max="350" name="physical_exam[weight_kg]" value="{{ old('physical_exam.weight_kg') }}" class="form-control" aria-describedby="examWeightHelp">@error('physical_exam.weight_kg')<small class="text-danger">{{ $message }}</small>@enderror<small id="examWeightHelp" class="form-text">Record the actual measurement. Below {{ \App\Support\DonationWeightPolicy::MINIMUM_KG }} kg cannot be approved as eligible.</small></div>
        <div class="col-md-3"><label class="form-label" for="examGravity">Specific gravity</label><input id="examGravity" type="number" step="0.001" min="1" max="2" name="physical_exam[specific_gravity]" value="{{ old('physical_exam.specific_gravity') }}" class="form-control"></div>
        <div class="col-md-3"><label class="form-label" for="examHemoglobin">Hemoglobin</label><input id="examHemoglobin" type="number" step="0.1" min="1" max="30" name="physical_exam[hemoglobin]" value="{{ old('physical_exam.hemoglobin') }}" class="form-control">@error('physical_exam.hemoglobin')<small class="text-danger">{{ $message }}</small>@enderror</div>
        <div class="col-md-3"><label class="form-label" for="examHematocrit">Hematocrit (%)</label><input id="examHematocrit" type="number" step="0.1" min="1" max="100" name="physical_exam[hematocrit]" value="{{ old('physical_exam.hematocrit') }}" class="form-control"></div>
        <div class="col-md-3"><label class="form-label" for="examRbc">RBC</label><input id="examRbc" name="physical_exam[rbc]" value="{{ old('physical_exam.rbc') }}" class="form-control" maxlength="40"></div>
        <div class="col-md-3"><label class="form-label" for="examWbc">WBC</label><input id="examWbc" name="physical_exam[wbc]" value="{{ old('physical_exam.wbc') }}" class="form-control" maxlength="40"></div>
        <div class="col-md-3"><label class="form-label" for="examPlatelets">Platelet count</label><input id="examPlatelets" name="physical_exam[platelet_count]" value="{{ old('physical_exam.platelet_count') }}" class="form-control" maxlength="40"></div>
        <div class="col-md-3"><label class="form-label" for="examBloodType">Confirmed blood type</label><select id="examBloodType" name="physical_exam[blood_type]" class="form-select"><option value="">Not recorded</option>@foreach(\App\Models\BloodInventory::BLOOD_TYPES as $type)<option value="{{ $type }}" @selected(old('physical_exam.blood_type', $donor->blood_type) === $type)>{{ $type }}</option>@endforeach</select></div>
        <div class="col-md-3"><label class="form-label" for="examBloodPressure">Blood pressure</label><input id="examBloodPressure" name="physical_exam[blood_pressure]" value="{{ old('physical_exam.blood_pressure') }}" class="form-control" placeholder="e.g. systolic/diastolic">@error('physical_exam.blood_pressure')<small class="text-danger">{{ $message }}</small>@enderror</div>
        <div class="col-md-3"><label class="form-label" for="examPulse">Pulse rate (bpm)</label><input id="examPulse" type="number" name="physical_exam[pulse_rate]" value="{{ old('physical_exam.pulse_rate') }}" class="form-control">@error('physical_exam.pulse_rate')<small class="text-danger">{{ $message }}</small>@enderror</div>
        <div class="col-md-3"><label class="form-label" for="examTemp">Body temperature (°C)</label><input id="examTemp" type="number" step="0.1" name="physical_exam[body_temperature_c]" value="{{ old('physical_exam.body_temperature_c') }}" class="form-control">@error('physical_exam.body_temperature_c')<small class="text-danger">{{ $message }}</small>@enderror</div>
        @foreach(['general_appearance'=>'General appearance','skin'=>'Skin','heent'=>'HEENT','heart_and_lungs'=>'Heart and lungs'] as $field=>$label)<div class="col-md-6"><label class="form-label" for="exam-{{ $field }}">{{ $label }}</label><textarea id="exam-{{ $field }}" name="physical_exam[{{ $field }}]" rows="2" maxlength="500" class="form-control">{{ old('physical_exam.'.$field) }}</textarea></div>@endforeach
        <div class="col-12"><label for="screeningMessage" class="form-label">Message to donor (required when deferred)</label><textarea id="screeningMessage" name="donor_message" class="form-control" rows="3" maxlength="1000">{{ old('donor_message') }}</textarea></div></div>
        <div class="cbis-form-actions justify-content-between align-items-center"><label class="small mb-0"><input type="checkbox" name="screening_confirmed" value="1" required> I am recording the authorized decision. The donor will see this message.</label><button class="btn btn-danger">Save screening decision</button></div>
    </form>
    </div>
</section>
@endcan
@include('donors.appointment')
@endsection
