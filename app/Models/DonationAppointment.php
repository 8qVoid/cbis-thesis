<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class DonationAppointment extends Model
{
    protected $fillable = ['donor_id','facility_id','scheduled_by','scheduled_at','status','notes'];
    protected function casts(): array { return ['scheduled_at' => 'datetime']; }
    public function donor() { return $this->belongsTo(Donor::class); }
    public function facility() { return $this->belongsTo(Facility::class); }
}
