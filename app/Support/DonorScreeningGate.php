<?php

namespace App\Support;

use App\Models\Donor;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class DonorScreeningGate
{
    public static function validate(int $donorId, string $donatedAt): void
    {
        $donor = Donor::with('latestScreening')->findOrFail($donorId);
        $donationTime = Carbon::parse($donatedAt, 'Asia/Manila')->timezone('Asia/Manila');
        $donationDate = $donationTime->toDateString();

        $screening = $donor->latestScreening;
        if (! $screening || $screening->status !== 'eligible'
            || $screening->created_at?->timezone('Asia/Manila')->toDateString() !== $donationDate
            || $screening->created_at?->gt($donationTime)) {
            throw ValidationException::withMessages([
                'donor_id' => 'Record a same-day eligible physical screening before recording this donation. Review the donor interview and examination first.',
            ]);
        }

        $weight = $screening->physical_exam['weight_kg'] ?? null;
        if (! is_numeric($weight) || (float) $weight < DonationWeightPolicy::MINIMUM_KG) {
            throw ValidationException::withMessages([
                'donor_id' => 'The donor must weigh at least '.DonationWeightPolicy::MINIMUM_KG.' kg at today’s physical screening before a donation can be recorded.',
            ]);
        }

    }
}
