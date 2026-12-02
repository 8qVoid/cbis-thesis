@extends('layouts.app')
@section('content')
<div class="container py-4" style="max-width: 980px">
    <div class="d-flex justify-content-between align-items-start gap-3 mb-3"><div><h1 class="h3">Blood donor interview</h1><p class="text-muted">Complete this on the day of your donation. Staff will review it with you before collection.</p></div><a href="{{ route('account.dashboard') }}" class="btn btn-outline-secondary">Back to dashboard</a></div>
    @if($errors->any())<div class="alert alert-danger">Please complete all required answers and the declaration below.</div>@endif
    <form method="POST" action="{{ route('donor.interview.store') }}" class="card card-body">
        @csrf
        <h2 class="h5">I. PERSONAL DATA</h2>
        <p><strong>{{ $donor->full_name }}</strong> · {{ $donor->birth_date?->format('M d, Y') }} · {{ ucfirst($donor->sex) }}<br>{{ $donor->address }}<br>{{ $donor->contact_number }} · {{ $donor->user?->email }}</p>
        <p class="small text-muted">If these details are wrong, update your account profile before submitting.</p>
        <div class="row g-3 mb-4">
            <div class="col-md-4"><label class="form-label">Civil status *</label><select name="civil_status" class="form-select" required><option value="">Choose</option>@foreach(['Single','Married','Widowed','Separated','Other'] as $choice)<option value="{{ $choice }}" @selected(old('civil_status') === $choice)>{{ $choice }}</option>@endforeach</select>@error('civil_status')<small class="text-danger">{{ $message }}</small>@enderror</div>
            <div class="col-md-4"><label class="form-label">Nationality *</label><input name="nationality" class="form-control" value="{{ old('nationality', 'Filipino') }}" maxlength="100" required></div>
            <div class="col-md-4"><label class="form-label">Occupation</label><input name="occupation" class="form-control" value="{{ old('occupation') }}" maxlength="100"></div>
            <div class="col-md-6"><label class="form-label">Office address</label><input name="office_address" class="form-control" value="{{ old('office_address') }}" maxlength="255"></div>
            <div class="col-md-3"><label class="form-label">Religion (optional)</label><input name="religion" class="form-control" value="{{ old('religion') }}" maxlength="100"></div>
            <div class="col-md-3"><label class="form-label">Education (optional)</label><input name="education" class="form-control" value="{{ old('education') }}" maxlength="100"></div>
            <div class="col-md-4"><label class="form-label">Identification type *</label><select name="identification_type" class="form-select" required><option value="">Choose</option>@foreach(['school'=>'School','company'=>'Company','prc'=>'PRC','drivers_license'=>'Driver’s license','sss_gsis_bir'=>'SSS / GSIS / BIR','other'=>'Other'] as $value=>$label)<option value="{{ $value }}" @selected(old('identification_type') === $value)>{{ $label }}</option>@endforeach</select></div>
            <div class="col-md-8"><label class="form-label">Identification number *</label><input name="identification_number" class="form-control" value="{{ old('identification_number') }}" maxlength="100" required></div>
        </div>
        <h2 class="h5">II. MEDICAL HISTORY</h2>
        <p class="small text-muted">Please read carefully and answer all relevant questions. Tick the appropriate answer. Staff make the screening decision. At the in-person examination, staff measure your weight; the Philippine Red Cross qualification is at least {{ \App\Support\DonationWeightPolicy::MINIMUM_KG }} kg. Submitting this interview does not clear you to donate.</p>
        @foreach(\App\Support\DonorInterviewQuestions::QUESTIONS as $number => $question)
            @if(!in_array($number, \App\Support\DonorInterviewQuestions::FEMALE_ONLY, true) || in_array(strtolower((string)$donor->sex), ['female','f'], true))
            @if($number === 9)<h3 class="h6 mt-4">IN THE PAST 6 MONTHS HAVE YOU:</h3>@endif
            @if($number === 12)<h3 class="h6 mt-4">IN THE PAST 12 MONTHS HAVE YOU:</h3>@endif
            @if($number === 20)<h3 class="h6 mt-4">HAVE YOU EVER:</h3>@endif
            @if($number === 26)<h3 class="h6 mt-4">HAD ANY OF THE FOLLOWING:</h3>@endif
            @if($number === 33)<h3 class="h6 mt-4">FOR FEMALE DONORS ONLY:</h3>@endif
            <fieldset class="border rounded p-3 mb-2"><legend class="float-none w-auto px-1 fs-6 mb-1">{{ $number }}. {{ $question }}</legend>
                <div class="d-flex gap-4"><label><input type="radio" name="answers[{{ $number }}]" value="yes" @checked(old('answers.'.$number) === 'yes') required> Yes</label><label><input type="radio" name="answers[{{ $number }}]" value="no" @checked(old('answers.'.$number) === 'no') required> No</label></div>
                <label class="small mt-2 d-block">Remarks (optional)<input name="remarks[{{ $number }}]" class="form-control" value="{{ old('remarks.'.$number) }}" maxlength="500"></label>
                @error('answers.'.$number)<small class="text-danger">{{ $message }}</small>@enderror
            </fieldset>
            @if($number === 33)
            <div class="mb-3"><label class="form-label" for="last-childbirth-on">34. When was your last childbirth? (if applicable)</label><input id="last-childbirth-on" type="date" name="last_childbirth_on" class="form-control" value="{{ old('last_childbirth_on') }}" max="{{ today()->toDateString() }}"></div>
            @endif
            @if($number === 36)
            <div class="mb-3"><label class="form-label" for="last-menstrual-period-on">37. When was your last menstrual period? (if applicable)</label><input id="last-menstrual-period-on" type="date" name="last_menstrual_period_on" class="form-control" value="{{ old('last_menstrual_period_on') }}" max="{{ today()->toDateString() }}"></div>
            @endif
            @endif
        @endforeach
        <h2 class="h5 mt-3">CONFIDENTIAL UNIT EXCLUSION (CUE)</h2>
        <p class="small">If you are unsure about the safety of your blood, tell Blood Bank Staff immediately. Choose one response. This response is restricted to authorized staff.</p>
        <div class="d-flex flex-wrap gap-4 mb-3"><label><input type="radio" name="cue_response" value="safe" @checked(old('cue_response') === 'safe') required> I believe my blood is safe for transfusion</label><label><input type="radio" name="cue_response" value="not_safe" @checked(old('cue_response') === 'not_safe') required> I believe my blood is not safe for transfusion</label></div>
        <h2 class="h5">III. DONOR’S DECLARATION</h2>
        <ul class="small">
            <li>I certify that I am the person referred to above and that all the entries are read and well understood by me and to the best of my knowledge, truthfully answered all the questions in this Blood Donor Interview Sheet.</li>
            <li>I understand that all questions are pertinent for my safety and for the benefit of the patient who will undergo blood transfusion.</li>
            <li>I am voluntarily giving my blood through the Philippine Red Cross, without remuneration, for the use of persons in need of this vital fluid without regard to rank, race, color, creed, religion, or political persuasion.</li>
            <li>I understand that my blood will be screened for malaria, syphilis, hepatitis B, hepatitis C and HIV. I am aware that the screening tests are not diagnostic and may yield false positive results. Should any of the screening tests give a reactive result, I authorize the Red Cross to inform me utilizing the information I have supplied, subject the results to confirmatory tests, offer counselling and to dispose of my donated blood in any way it may deem advisable for the safety of the majority of the populace.</li>
            <li>I confirm that I am over the age of 18 years.</li>
            <li>I understand that all information herein is treated confidential in compliance with the Data Privacy Act of 2012. I therefore authorize the Philippine Red Cross to utilize the information I supplied for purposes of research or studies for the benefit and safety of the community.</li>
        </ul>
        <label class="mb-3"><input type="checkbox" name="declaration" value="1" required> I have read and agree to the declaration above *</label>
        <div><button class="btn btn-danger">Submit interview to Blood Bank Staff</button></div>
    </form>
</div>
@endsection
