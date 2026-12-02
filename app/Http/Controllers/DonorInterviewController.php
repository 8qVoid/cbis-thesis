<?php

namespace App\Http\Controllers;

use App\Models\DonorInterview;
use App\Support\DonorInterviewQuestions;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DonorInterviewController extends Controller
{
    public function create(Request $request)
    {
        abort_unless($request->user()->donorProfile, 403);
        return view('donor-portal.interview', ['donor' => $request->user()->donorProfile]);
    }

    public function store(Request $request)
    {
        $donor = $request->user()->donorProfile;
        abort_unless($donor, 403);

        $female = in_array(strtolower((string) $donor->sex), ['female', 'f'], true);
        $rules = [
            'civil_status' => ['required', 'string', 'max:50'],
            'office_address' => ['nullable', 'string', 'max:255'],
            'nationality' => ['required', 'string', 'max:100'],
            'religion' => ['nullable', 'string', 'max:100'],
            'education' => ['nullable', 'string', 'max:100'],
            'occupation' => ['nullable', 'string', 'max:100'],
            'identification_type' => ['required', Rule::in(['school', 'company', 'prc', 'drivers_license', 'sss_gsis_bir', 'other'])],
            'identification_number' => ['required', 'string', 'max:100'],
            'answers' => ['required', 'array'],
            'remarks' => ['nullable', 'array'],
            'cue_response' => ['required', Rule::in(['safe', 'not_safe'])],
            'declaration' => ['accepted'],
        ];
        foreach (DonorInterviewQuestions::QUESTIONS as $number => $question) {
            $rules['answers.'.$number] = [$female || ! in_array($number, DonorInterviewQuestions::FEMALE_ONLY, true) ? 'required' : 'nullable', Rule::in(['yes', 'no'])];
            $rules['remarks.'.$number] = ['nullable', 'string', 'max:500'];
        }
        if ($female) {
            $rules['last_childbirth_on'] = ['nullable', 'date', 'before_or_equal:today'];
            $rules['last_menstrual_period_on'] = ['nullable', 'date', 'before_or_equal:today'];
        }
        $data = $request->validate($rules);
        $answers = [];
        foreach (DonorInterviewQuestions::QUESTIONS as $number => $question) {
            if (isset($data['answers'][$number])) {
                $answers[$number] = ['answer' => $data['answers'][$number], 'remark' => $data['remarks'][$number] ?? null];
            }
        }
        if ($female) {
            $answers['last_childbirth_on'] = $data['last_childbirth_on'] ?? null;
            $answers['last_menstrual_period_on'] = $data['last_menstrual_period_on'] ?? null;
        }
        DonorInterview::create([
            'donor_id' => $donor->id,
            'personal_details' => collect($data)->only(['civil_status', 'office_address', 'nationality', 'religion', 'education', 'occupation', 'identification_type', 'identification_number'])->all(),
            'answers' => $answers,
            'cue_response' => $data['cue_response'],
            'declared_at' => now(),
        ]);
        return redirect()->route('account.dashboard')->with('success', 'Interview submitted. Blood Bank Staff will review your answers before donation.');
    }
}
