<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DonorScreening extends Model
{
    protected $fillable = ['donor_id', 'reviewed_by', 'status', 'donor_message', 'review_on', 'next_eligible_on', 'physical_exam'];

    protected function casts(): array
    {
        return ['review_on' => 'date', 'next_eligible_on' => 'date', 'physical_exam' => 'array'];
    }

    public function donor()
    {
        return $this->belongsTo(Donor::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
