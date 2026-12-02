<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DonorInterview extends Model
{
    protected $fillable = ['donor_id', 'personal_details', 'answers', 'cue_response', 'declared_at'];

    protected function casts(): array
    {
        return ['personal_details' => 'array', 'answers' => 'array', 'declared_at' => 'datetime'];
    }

    public function donor()
    {
        return $this->belongsTo(Donor::class);
    }
}
