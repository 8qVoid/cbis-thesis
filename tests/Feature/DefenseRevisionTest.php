<?php
namespace Tests\Feature;

use App\Models\{User,Facility,Donor,BloodInventory,BloodReservation,DonationRecord,DonationAppointment};
use App\Notifications\DonorUpdate;
use App\Support\{DonationInterval,DonationConfirmation};
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Notification};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DefenseRevisionTest extends TestCase
{
    use RefreshDatabase;
    private User $bbs;
    private User $member;
    private Donor $donor;
    private Facility $facility;
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-26 03:00:00', 'UTC'));
        $this->seed(RolePermissionSeeder::class);
        $this->facility = Facility::create(['code'=>'DEF-MAIN','name'=>'Bacolod','type'=>'blood_bank','is_active'=>true,'is_main_chapter'=>true]);
        $this->bbs = User::factory()->create(['facility_id'=>$this->facility->id]);
        $this->bbs->assignRole('Blood Bank Staff');
        $this->member = User::factory()->create(['email_verified_at'=>now(),'facility_id'=>null]);
        $this->member->assignRole('Donor');
        $this->donor = Donor::create(['user_id'=>$this->member->id,'facility_id'=>null,'first_name'=>'Ana','last_name'=>'Cruz','birth_date'=>'1990-01-01','sex'=>'female','blood_type'=>'O+','is_eligible'=>true]);
    }
    private function stock(int $units, string $date): BloodInventory
    {
        return BloodInventory::create(['facility_id'=>$this->facility->id,'blood_type'=>'O+','component'=>'whole_blood','units_available'=>$units,'expiration_date'=>$date,'expiration_time'=>'12:00','status'=>'active']);
    }
    private function requestBlood(int $units): BloodReservation
    {
        return BloodReservation::create(['reference'=>'DEF-'.uniqid(),'patient_user_id'=>$this->member->id,'facility_id'=>$this->facility->id,'blood_type'=>'O+','component'=>'whole_blood','units_requested'=>$units,'needed_on'=>'2026-11-27','status'=>'under_review']);
    }
    private function donation(string $date): DonationRecord
    {
        return DonationRecord::create(['donation_no'=>'DEF-'.uniqid(),'donor_id'=>$this->donor->id,'facility_id'=>$this->facility->id,'recorded_by'=>$this->bbs->id,'donated_at'=>$date,'blood_type'=>'O+','volume_ml'=>450,'expiration_date'=>'2027-01-01','expiration_time'=>'12:00','status'=>'pending']);
    }
    public function test_donor_has_both_services_and_no_service_switch(): void
    {
        $this->actingAs($this->member)->get(route('reservations.create'))->assertOk();
        $this->get(route('account.dashboard', ['view'=>'patient']))->assertOk()
            ->assertSee('Donation Services')->assertSee('My Blood Requests')->assertDontSee('Open Patient View');
    }
    public function test_approval_releases_across_batches_once_in_expiry_order(): void
    {
        $early=$this->stock(1,'2026-11-28'); $later=$this->stock(4,'2026-12-05');
        $r=$this->requestBlood(3);
        $this->actingAs($this->bbs)->patch(route('reservations.review',$r),['status'=>'approved'])->assertSessionHasNoErrors();
        $this->assertSame('fulfilled',$r->fresh()->status);
        $this->assertSame(0,$early->fresh()->units_available);
        $this->assertSame(2,$later->fresh()->units_available);
        $this->assertEquals(3,$r->releases()->sum('units_released'));
        $this->patch(route('reservations.review',$r),['status'=>'approved'])->assertSessionHasErrors('status');
        $this->assertSame(2,$r->releases()->count());
    }
    public function test_manual_reservation_release_accepts_full_quantity_across_batches(): void
    {
        $early = $this->stock(1, '2026-11-28');
        $later = $this->stock(4, '2026-12-05');
        $reservation = $this->requestBlood(3);
        $reservation->update(['status' => 'approved']);

        $this->actingAs($this->bbs)->post(route('blood-releases.store'), [
            'blood_reservation_id' => $reservation->id,
            'units_released' => 3,
            'released_at' => now()->toDateTimeString(),
        ])->assertRedirect(route('reservations.show', $reservation));

        $this->assertSame('fulfilled', $reservation->fresh()->status);
        $this->assertSame(0, $early->fresh()->units_available);
        $this->assertSame(2, $later->fresh()->units_available);
        $this->assertSame(3, (int) $reservation->releases()->sum('units_released'));
        $this->assertSame(2, $reservation->releases()->count());
    }
    public function test_shortage_or_expiry_does_not_partially_release(): void
    {
        $good=$this->stock(1,'2026-12-05'); $expired=$this->stock(9,'2026-11-20'); $r=$this->requestBlood(2);
        $this->actingAs($this->bbs)->patch(route('reservations.review',$r),['status'=>'approved'])->assertSessionHasErrors('status');
        $this->assertSame('under_review',$r->fresh()->status);
        $this->assertSame(1,$good->fresh()->units_available);
        $this->assertSame(0,$r->releases()->count());
    }
    public function test_interval_blocks_daily_collection_even_for_deleted_record(): void
    {
        $record=$this->donation('2026-11-25 10:00:00'); $record->delete();
        $this->assertSame('2027-02-25',DonationInterval::nextDate($this->donor->id)->toDateString());
        $this->expectException(ValidationException::class);
        DB::transaction(fn()=>DonationInterval::validate($this->donor->id,'2026-11-26 10:00:00'));
    }
    public function test_three_month_boundary_is_allowed(): void
    {
        $this->donation('2026-08-26 00:00:00');
        DB::transaction(fn()=>DonationInterval::validate($this->donor->id,'2026-11-26 00:00:00'));
        $this->assertSame('2026-11-26',DonationInterval::nextDate($this->donor->id)->toDateString());
    }
    public function test_staff_schedules_in_philippine_time_and_notifies_donor(): void
    {
        $this->actingAs($this->bbs)->post(route('donor-appointments.store',$this->donor),['scheduled_at'=>'2026-11-27T09:30','notes'=>'Bring ID.'])->assertSessionHasNoErrors();
        $appointment=DonationAppointment::sole();
        $this->assertSame('2026-11-27 01:30:00',$appointment->scheduled_at->format('Y-m-d H:i:s'));
        Notification::assertSentTo($this->member,DonorUpdate::class);
        $this->actingAs($this->member)->get(route('account.dashboard'))->assertOk()->assertSee('Nov 27, 2026 9:30 AM');
        $this->post(route('donor-appointments.store',$this->donor),['scheduled_at'=>'2026-11-28T09:30'])->assertForbidden();
    }
    public function test_appointment_before_next_donation_is_rejected(): void
    {
        $this->donation('2026-11-25 10:00:00');
        $this->actingAs($this->bbs)->post(route('donor-appointments.store',$this->donor),['scheduled_at'=>'2026-11-27T09:30'])->assertSessionHasErrors('scheduled_at');
        $this->assertSame(0,DonationAppointment::count());
    }
    public function test_recording_donation_notifies_and_blocks_a_second_collection(): void
    {
        $payload = [
            'donor_id' => $this->donor->id, 'donation_no' => 'DEF-REAL-001',
            'donated_at' => '2026-11-26', 'blood_type' => 'O+', 'volume_ml' => 450,
            'expiration_date' => '2027-01-01', 'expiration_time' => '12:00', 'status' => 'pending',
        ];
        $this->actingAs($this->bbs)->post(route('donation-records.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame(1, DonationRecord::count());
        Notification::assertSentTo($this->member, DonorUpdate::class);
        $this->post(route('donation-records.store'), [...$payload, 'donation_no' => 'DEF-REAL-002'])
            ->assertSessionHasErrors('donated_at');
        $this->assertSame(1, DonationRecord::count());
    }
    public function test_actual_donation_confirmation_is_sent_after_commit(): void
    {
        DB::transaction(function () { $record=$this->donation('2026-11-26 00:00:00'); DonationConfirmation::sendAfterCommit($record); });
        Notification::assertSentTo($this->member,DonorUpdate::class, fn($n)=>str_contains($n->message,'Feb 26, 2027') && $n->via($this->member)===['database','mail']);
    }
}
