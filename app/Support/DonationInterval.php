<?php
namespace App\Support;

use App\Models\DonationRecord;
use App\Models\Donor;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class DonationInterval
{
    public static function nextDate(int $donorId, ?int $ignoreDonationId = null): ?Carbon
    {
        $last = DonationRecord::withTrashed()->where('donor_id', $donorId)
            ->when($ignoreDonationId, fn ($query) => $query->where('id', '!=', $ignoreDonationId))
            ->max('donated_at');
        $minimum = $last ? Carbon::parse($last, 'UTC')->timezone('Asia/Manila')->startOfDay()->addMonthsNoOverflow(3) : null;
        $returnDate = Donor::find($donorId)?->screenings()->whereNotNull('next_eligible_on')->max('next_eligible_on');
        $reviewDate = $returnDate ? Carbon::parse($returnDate, 'Asia/Manila')->startOfDay() : null;
        if (! $minimum) return $reviewDate;
        if (! $reviewDate) return $minimum;
        return $minimum->greaterThan($reviewDate) ? $minimum : $reviewDate;
    }

    public static function validate(int $donorId, string $date, ?int $ignoreId = null): void
    {
        // Called inside the write transaction; serializes simultaneous collection records.
        Donor::whereKey($donorId)->lockForUpdate()->firstOrFail();
        $candidate = Carbon::parse($date, config('app.timezone'))->timezone('Asia/Manila')->startOfDay();
        if ($candidate->gt(now('Asia/Manila')->startOfDay())) {
            throw ValidationException::withMessages(['donated_at' => 'Record an actual donation date, not a future appointment.']);
        }
        $next = self::nextDate($donorId, $ignoreId);
        if ($next && $candidate->lt($next->copy()->startOfDay())) {
            throw ValidationException::withMessages(['donated_at' => 'The donor’s recorded earliest return date is '.$next->format('M d, Y').'. Follow the screening decision and donation interval.']);
        }
        $records = DonationRecord::withTrashed()->where('donor_id', $donorId)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->get(['donated_at']);
        foreach ($records as $record) {
            $existing = $record->donated_at->copy()->timezone('Asia/Manila')->startOfDay();
            $earlier = $candidate->lt($existing) ? $candidate : $existing;
            $later = $candidate->lt($existing) ? $existing : $candidate;
            if ($later->lt($earlier->copy()->addMonthsNoOverflow(3))) {
                throw ValidationException::withMessages(['donated_at' => 'Allow at least three months between whole-blood donations. Check the donor history before recording collection.']);
            }
        }
    }
}
