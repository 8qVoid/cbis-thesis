<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDonorRequest;
use App\Http\Requests\UpdateDonorRequest;
use App\Models\BloodInventory;
use App\Models\Donor;
use App\Models\Facility;
use App\Notifications\DonorScreeningUpdated;
use App\Support\DonationAgePolicy;
use App\Support\DonationWeightPolicy;
use App\Support\DonorScope;
use App\Support\MainChapter;
use App\Traits\LogsAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DonorController extends Controller
{
    use LogsAudit;

    public function screen(Request $request, Donor $donor): RedirectResponse
    {
        $this->authorizeDonor($donor);
        abort_unless($request->user()->isBloodBankStaff(), 403);
        $weightMinimumRule = $request->input('status') === 'eligible'
            ? 'min:'.DonationWeightPolicy::MINIMUM_KG
            : 'min:1';
        $data = $request->validate([
            'status' => ['required', 'in:awaiting,eligible,deferred'],
            'screening_confirmed' => ['accepted'],
            'donor_message' => ['required_if:status,deferred', 'nullable', 'string', 'max:1000'],
            'review_on' => ['nullable', 'date', 'after_or_equal:today'],
            'next_eligible_on' => ['required_if:status,deferred', 'nullable', 'date', 'after_or_equal:today'],
            'physical_exam' => ['nullable', 'array'],
            'physical_exam.weight_kg' => ['required_if:status,eligible', 'nullable', 'numeric', $weightMinimumRule, 'max:350'],
            'physical_exam.specific_gravity' => ['nullable', 'numeric', 'min:1', 'max:2'],
            'physical_exam.hemoglobin' => ['required_if:status,eligible', 'nullable', 'numeric', 'min:1', 'max:30'],
            'physical_exam.hematocrit' => ['nullable', 'numeric', 'min:1', 'max:100'],
            'physical_exam.rbc' => ['nullable', 'string', 'max:40'],
            'physical_exam.wbc' => ['nullable', 'string', 'max:40'],
            'physical_exam.platelet_count' => ['nullable', 'string', 'max:40'],
            'physical_exam.blood_type' => ['nullable', 'in:'.implode(',', BloodInventory::BLOOD_TYPES)],
            'physical_exam.blood_pressure' => ['required_if:status,eligible', 'nullable', 'string', 'max:30'],
            'physical_exam.pulse_rate' => ['required_if:status,eligible', 'nullable', 'integer', 'min:20', 'max:250'],
            'physical_exam.body_temperature_c' => ['required_if:status,eligible', 'nullable', 'numeric', 'min:30', 'max:45'],
            'physical_exam.general_appearance' => ['nullable', 'string', 'max:500'],
            'physical_exam.skin' => ['nullable', 'string', 'max:500'],
            'physical_exam.heent' => ['nullable', 'string', 'max:500'],
            'physical_exam.heart_and_lungs' => ['nullable', 'string', 'max:500'],
        ], [
            'physical_exam.weight_kg.min' => 'Record the measured weight. A donor below '.DonationWeightPolicy::MINIMUM_KG.' kg cannot be marked eligible to donate.',
        ]);

        if ($data['status'] === 'eligible' && ! DonationAgePolicy::isOldEnough($donor->birth_date)) {
            return back()->withInput()->withErrors(['status' => DonationAgePolicy::message()]);
        }

        $todayStart = now('Asia/Manila')->startOfDay()->utc();
        $todayEnd = now('Asia/Manila')->endOfDay()->utc();
        if ($data['status'] === 'eligible' && $donor->interviews()->where('cue_response', 'not_safe')
            ->whereBetween('declared_at', [$todayStart, $todayEnd])->exists()) {
            return back()->withInput()->withErrors(['status' => 'The donor marked their blood as not safe today. Follow the confidential unit exclusion procedure.']);
        }

        $screening = DB::transaction(function () use ($donor, $data, $request) {
            $data['physical_exam'] = array_filter($data['physical_exam'] ?? [], fn ($value) => $value !== null && $value !== '');
            $screening = $donor->screenings()->create([...collect($data)->except('screening_confirmed')->all(), 'reviewed_by' => $request->user()->id]);
            $donor->update(['is_eligible' => $data['status'] === 'eligible']);
            $this->logAudit('donor.screening_recorded', $screening, ['status' => $data['status']], $request);
            $donor->user?->notify(new DonorScreeningUpdated($screening));

            return $screening;
        });

        return back()->with('success', 'Screening decision saved. The donor can see the updated status in their account.');
    }

    public function index(): View
    {
        $filters = request()->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'blood_type' => ['nullable', 'in:'.implode(',', BloodInventory::BLOOD_TYPES)],
            'facility_id' => ['nullable', 'integer', 'exists:facilities,id'],
            'eligibility' => ['nullable', 'in:awaiting,eligible,deferred'],
        ]);
        $donors = DonorScope::apply(Donor::query()->with(['facility', 'latestScreening']), auth()->user())
            ->when($filters['q'] ?? null, function ($query, $search): void {
                $term = '%'.addcslashes(trim($search), '%_\\').'%';
                $query->where(fn ($donor) => $donor
                    ->where('first_name', 'like', $term)->orWhere('middle_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term)->orWhere('email', 'like', $term)
                    ->orWhere('contact_number', 'like', $term));
            })
            ->when($filters['blood_type'] ?? null, fn ($query, $type) => $query->where('blood_type', $type))
            ->when($filters['facility_id'] ?? null, fn ($query, $facility) => $query->where('facility_id', $facility))
            ->when(($filters['eligibility'] ?? null) === 'awaiting', fn ($query) => $query->where(fn ($donor) => $donor->whereDoesntHave('latestScreening')->orWhereHas('latestScreening', fn ($screening) => $screening->whereNotIn('status', ['eligible', 'deferred']))))
            ->when(in_array($filters['eligibility'] ?? null, ['eligible', 'deferred'], true), fn ($query) => $query->whereHas('latestScreening', fn ($screening) => $screening->where('status', $filters['eligibility'])))
            ->latest()
            ->paginate(15)->withQueryString();

        $facilities = Facility::query()->orderBy('name')->get(['id', 'name']);

        return view('donors.index', compact('donors', 'facilities', 'filters'));
    }

    public function create(): View
    {
        $facilities = Facility::query()->orderBy('name')->get();

        return view('donors.create', compact('facilities'));
    }

    public function store(StoreDonorRequest $request): RedirectResponse
    {
        $data = $request->validated();
        if (! auth()->user()->isCentralAdmin()) {
            $data['facility_id'] = auth()->user()->facility_id;
        }

        $donor = Donor::create($data);
        $this->logAudit('donor.created', $donor, $data, $request);

        return redirect()->route('donors.index')->with('success', 'Donor added.');
    }

    public function show(Donor $donor): View
    {
        $this->authorizeDonor($donor);

        return view('donors.show', compact('donor'));
    }

    public function edit(Donor $donor): View
    {
        abort(403, 'Donor personal details are managed by the account holder.');
        $this->authorizeDonor($donor);
        $facilities = Facility::query()->orderBy('name')->get();

        return view('donors.edit', compact('donor', 'facilities'));
    }

    public function update(UpdateDonorRequest $request, Donor $donor): RedirectResponse
    {
        abort(403, 'Donor personal details are managed by the account holder.');
        $this->authorizeDonor($donor);

        $data = $request->validated();
        if (! auth()->user()->isCentralAdmin()) {
            $data['facility_id'] = auth()->user()->facility_id;
        }

        $donor->update($data);
        $this->logAudit('donor.updated', $donor, $data, $request);

        return redirect()->route('donors.index')->with('success', 'Donor updated.');
    }

    public function destroy(Donor $donor): RedirectResponse
    {
        $this->authorizeDonor($donor);
        if ($donor->user_id || $donor->donationRecords()->exists() || $donor->eventRegistrations()->exists() || $donor->screenings()->exists()) {
            return back()->withErrors(['donor' => 'This donor has an account or recorded history and cannot be deleted. Keep the profile for traceability; QAO can deactivate account access when needed.']);
        }
        $donor->delete();
        $this->logAudit('donor.deleted', $donor);

        return redirect()->route('donors.index')->with('success', 'Donor removed.');
    }

    private function authorizeDonor(Donor $donor): void
    {
        $user = auth()->user();

        if ($user->isCentralAdmin() || ($user->isBloodBankStaff() && MainChapter::contains($user->facility_id))) {
            return;
        }

        $facilityId = $user->facility_id;

        $isScoped = Donor::query()
            ->whereKey($donor->id)
            ->where(function (Builder $builder) use ($facilityId): void {
                $builder->where('facility_id', $facilityId)
                    ->orWhereHas('donationRecords', fn (Builder $q) => $q->where('facility_id', $facilityId))
                    ->orWhereHas('eventRegistrations', fn (Builder $q) => $q->where('facility_id', $facilityId));
            })
            ->exists();

        if (! $isScoped) {
            abort(403);
        }
    }
}
