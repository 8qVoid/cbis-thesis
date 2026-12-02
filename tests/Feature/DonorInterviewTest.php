<?php

namespace Tests\Feature;

use App\Models\Donor;
use App\Models\DonorInterview;
use App\Models\Facility;
use App\Models\User;
use App\Support\DonorInterviewGate;
use App\Support\DonorInterviewQuestions;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DonorInterviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_donation_requires_an_interview(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-02 09:00:00', 'Asia/Manila'));
        $this->seed(RolePermissionSeeder::class);
        $facility = Facility::create(['code' => 'INT-MAIN', 'name' => 'Bacolod', 'type' => 'blood_bank', 'is_main_chapter' => true, 'is_active' => true]);
        $member = User::factory()->create(['email_verified_at' => now()]);
        $member->assignRole('Donor');
        $donor = Donor::create(['user_id' => $member->id, 'facility_id' => $facility->id, 'first_name' => 'Ana', 'last_name' => 'Cruz', 'birth_date' => '1990-01-01', 'sex' => 'female', 'blood_type' => 'O+']);
        $staff = User::factory()->create(['facility_id' => $facility->id]);
        $staff->assignRole('Blood Bank Staff');

        $this->expectException(ValidationException::class);
        DonorInterviewGate::validate($donor->id, '2026-12-02 10:00:00');
    }

    public function test_submitted_answers_are_required_and_block_a_not_safe_unit(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-02 09:00:00', 'Asia/Manila'));
        $this->seed(RolePermissionSeeder::class);
        $facility = Facility::create(['code' => 'INT-MAIN', 'name' => 'Bacolod', 'type' => 'blood_bank', 'is_main_chapter' => true, 'is_active' => true]);
        $member = User::factory()->create(['email_verified_at' => now()]);
        $member->assignRole('Donor');
        $donor = Donor::create(['user_id' => $member->id, 'facility_id' => $facility->id, 'first_name' => 'Ana', 'last_name' => 'Cruz', 'birth_date' => '1990-01-01', 'sex' => 'female', 'blood_type' => 'O+']);
        $staff = User::factory()->create(['facility_id' => $facility->id]);
        $staff->assignRole('Blood Bank Staff');
        $payload = [
            'civil_status' => 'Single', 'nationality' => 'Filipino', 'identification_type' => 'other',
            'identification_number' => 'A12345', 'answers' => array_fill_keys(array_keys(DonorInterviewQuestions::QUESTIONS), 'no'),
            'cue_response' => 'safe', 'declaration' => '1',
        ];
        $this->actingAs($member)->post(route('donor.interview.store'), array_diff_key($payload, ['answers' => true]))->assertSessionHasErrors();
        $this->post(route('donor.interview.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame(1, DonorInterview::count());
        DonorInterviewGate::validate($donor->id, '2026-12-02 10:00:00');
        $this->actingAs($staff)->get(route('donors.show', $donor))->assertOk()->assertSee('View interview answers');
        $this->actingAs($member)->get(route('donors.show', $donor))->assertForbidden();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-02 11:00:00', 'Asia/Manila'));
        $this->actingAs($staff)->post(route('donation-records.store'), [
            'donor_id' => $donor->id, 'donation_no' => 'INT-001', 'donated_at' => '2026-12-02 10:00:00',
            'blood_type' => 'O+', 'volume_ml' => 450, 'expiration_date' => '2027-01-01',
            'expiration_time' => '12:00', 'status' => 'pending',
        ])->assertSessionHasNoErrors();
        $this->actingAs($member);
        $this->post(route('donor.interview.store'), [...$payload, 'cue_response' => 'not_safe'])->assertSessionHasNoErrors();
        $this->post(route('donor.interview.store'), $payload)->assertSessionHasNoErrors();
        $this->actingAs($staff)->patch(route('donors.screening', $donor), ['status' => 'eligible', 'screening_confirmed' => '1'])
            ->assertSessionHasErrors('status');
        $this->expectException(ValidationException::class);
        DonorInterviewGate::validate($donor->id, '2026-12-02 10:00:00');
    }
}
