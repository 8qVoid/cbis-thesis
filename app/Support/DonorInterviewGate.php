<?php

namespace App\Support;

use App\Models\Donor;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class DonorInterviewGate
{
    public static function validate(int $donorId, string $donatedAt): void
    {
        $donor = Donor::findOrFail($donorId);
        if (! $donor->user_id) return; // Walk-in donors complete the paper interview on site.

        $donation = Carbon::parse($donatedAt, 'Asia/Manila');
        if ($donation->toDateString() < '2026-12-02') return; // Older records predate this requirement.
        $dayStart = $donation->copy()->startOfDay()->utc();
        $dayEnd = $donation->copy()->endOfDay()->utc();
        if ($donor->interviews()->where('cue_response', 'not_safe')->whereBetween('declared_at', [$dayStart, $dayEnd])->exists()) {
            throw ValidationException::withMessages(['donor_id' => 'The donor marked this unit as not safe for transfusion. Follow the blood bank’s confidential unit exclusion procedure.']);
        }
        $interview = $donor->interviews()->latest('declared_at')->first();
        $submitted = $interview?->declared_at?->copy()->timezone('Asia/Manila');
        if (! $submitted || $submitted->toDateString() !== $donation->toDateString() || $submitted->gt($donation)) {
            throw ValidationException::withMessages(['donor_id' => 'The donor must submit the interview sheet before today’s donation is recorded. Ask them to complete it from their account, then review the answers.']);
        }
    }
}
