<?php
namespace App\Support;

use App\Models\DonationRecord;
use App\Notifications\DonorUpdate;
use Illuminate\Support\Facades\DB;

class DonationConfirmation
{
    public static function sendAfterCommit(DonationRecord $record): void
    {
        $id = $record->id;
        DB::afterCommit(function () use ($id) {
            $record = DonationRecord::with('donor.user')->find($id);
            $user = $record?->donor?->user;
            if (! $user) return;
            $next = DonationInterval::nextDate($record->donor_id)?->format('M d, Y');
            try {
                $user->notify(new DonorUpdate('Blood donation recorded',
                    'Thank you. Your donation '.$record->donation_no.' was recorded on '.$record->donated_at->copy()->timezone('Asia/Manila')->format('M d, Y').
                    '. Earliest next whole-blood donation: '.$next.'. Staff screening is still required.'));
            } catch (\Throwable $exception) { report($exception); }
        });
    }
}
