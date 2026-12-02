<?php

namespace Database\Seeders;

use App\Models\BloodBankLocation;
use App\Models\BloodInventory;
use App\Models\BloodRelease;
use App\Models\BloodReservation;
use App\Models\BloodReservationDocument;
use App\Models\BloodlettingRecord;
use App\Models\DonationRecord;
use App\Models\DonationAppointment;
use App\Models\DonationSchedule;
use App\Models\Donor;
use App\Models\DonorInterview;
use App\Models\DonorScreening;
use App\Models\EventRegistration;
use App\Models\Facility;
use App\Models\User;
use App\Notifications\ActivitySubmittedForReview;
use App\Notifications\BloodReservationStatusChanged;
use App\Notifications\BloodReservationSubmitted;
use App\Notifications\DonorScreeningUpdated;
use App\Notifications\DonorUpdate;
use App\Notifications\EventPostedNotification;
use App\Notifications\LowStockAlert;
use App\Support\DonationInterval;
use App\Support\DonorInterviewQuestions;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ShowcaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Showcase records may only be seeded locally.');
        }

        $this->call([RolePermissionSeeder::class, FacilitySeeder::class]);

        DB::transaction(function (): void {
            $main = Facility::where('is_main_chapter', true)->firstOrFail();
            $qao = User::role('Quality Assurance Officer')->whereNull('facility_id')->firstOrFail();
            $bbs = User::role('Blood Bank Staff')->where('facility_id', $main->id)->firstOrFail();

            $facilities = $this->facilities($main);
            [$donors, $patients] = $this->people($main, $bbs);
            $events = $this->events($facilities, $qao);
            $this->registrations($donors, $events);
            $this->retireExtraBranches();
            $this->interviews($donors);
            $this->donations($donors, $main, $bbs);
            $this->appointments($donors, $main, $bbs);
            $stock = $this->stock($main);
            $requests = $this->requests($patients, $stock, $main, $bbs);
            $this->requestDocuments($requests);
            $this->notifications($donors, $requests, $stock, $events, $qao, $bbs);
        });

        $this->command?->table(['Record', 'Count'], [
            ['Synthetic users', User::where('is_showcase', true)->where('email', 'like', '%@gmail.com')->count()],
            ['Donations', DonationRecord::where('donation_no', 'like', 'SC-DON-%')->count()],
            ['Donor interview sheets', DonorInterview::whereHas('donor.user', fn ($query) => $query->where('is_showcase', true))->count()],
            ['Physical screening records', DonorScreening::whereHas('donor.user', fn ($query) => $query->where('is_showcase', true))->whereNotNull('physical_exam')->count()],
            ['Staff-set donor return dates', DonorScreening::whereHas('donor.user', fn ($query) => $query->where('is_showcase', true))->whereNotNull('next_eligible_on')->count()],
            ['Scheduled donation appointments', DonationAppointment::whereHas('donor.user', fn ($query) => $query->where('is_showcase', true))->where('status', 'scheduled')->count()],
            ['Missed donation appointments', DonationAppointment::whereHas('donor.user', fn ($query) => $query->where('is_showcase', true))->where('status', 'no_show')->count()],
            ['Cancelled donation appointments', DonationAppointment::whereHas('donor.user', fn ($query) => $query->where('is_showcase', true))->where('status', 'cancelled')->count()],
            ['Manual stock batches', BloodInventory::whereNotNull('showcase_key')->count()],
            ['Requests', BloodReservation::where('reference', 'like', 'SC-REQ-%')->count()],
            ['Request releases', BloodRelease::whereHas('reservation', fn ($query) => $query->where('reference', 'like', 'SC-REQ-%'))->count()],
            ['Request documents', BloodReservationDocument::whereHas('reservation', fn ($query) => $query->where('reference', 'like', 'SC-REQ-%'))->count()],
            ['Events', DonationSchedule::where('title', 'like', 'Community %')->count()],
            ['Event registrations', EventRegistration::whereHas('event', fn ($query) => $query->where('title', 'like', 'Community %'))->count()],
        ]);
    }

    private function facilities(Facility $main): array
    {
        $silay = Facility::where('code', 'FAC-002')->firstOrFail();
        $places = [
            [$main, 'Bacolod Public Plaza, Bacolod City', 10.6712, 122.9448],
            [$silay, 'Silay City Public Plaza, Silay City', 10.7989, 122.9755],
        ];
        foreach ([
            ['Manapla', 10.9490, 123.1230],
            ['Victorias', 10.9010, 123.0775],
            ['Cadiz', 10.9553, 123.3105],
        ] as [$city, $lat, $lng]) {
            $placeName = $city === 'Manapla' ? $city : $city.' City';
            $places[] = [$silay, $city.' Public Plaza, '.$placeName, $lat, $lng];
        }

        foreach (array_slice($places, 0, 2) as [$facility, $address, $lat, $lng]) {
            BloodBankLocation::firstOrCreate(['facility_id' => $facility->id, 'address' => $address], [
                'latitude' => $lat, 'longitude' => $lng, 'contact_number' => '09170009999',
            ]);
        }

        return $places;
    }

    private function people(Facility $main, User $bbs): array
    {
        $firstNames = ['Maria', 'Jose', 'Angela', 'Carlo', 'Jasmine', 'Paolo', 'Nicole', 'Miguel', 'Bea', 'Daniel', 'Sofia', 'Antonio'];
        $lastNames = ['Santos', 'Villanueva', 'Dela Cruz', 'Ramirez', 'Flores', 'Gonzales', 'Bautista', 'Navarro', 'Castillo', 'Fernandez'];
        $cities = ['Bacolod City', 'Silay City', 'Manapla', 'Victorias City', 'Cadiz City'];
        $types = BloodInventory::BLOOD_TYPES;
        $donors = $patients = [];

        for ($number = 1; $number <= 100; $number++) {
            $first = $firstNames[($number - 1) % count($firstNames)];
            $last = $lastNames[intdiv($number - 1, count($firstNames))];
            $suffix = sprintf('%03d', $number);
            $emailStem = Str::slug($first.'.'.$last, '.').'.'.$suffix;
            $email = $emailStem.'@gmail.com';
            $previousEmail = $emailStem.'@cbis.test';
            $sex = $number % 2 ? 'female' : 'male';
            $birth = today('Asia/Manila')->subYears(20 + $number % 35)->subDays($number)->toDateString();
            $phone = '0917000'.sprintf('%04d', $number);
            $address = 'Barangay 1, '.$cities[($number - 1) % count($cities)].', Negros Occidental';
            $user = User::withTrashed()->where('email', $email)->first();
            if ($user && ! $user->is_showcase) {
                throw new RuntimeException('An existing account uses a showcase email address: '.$email);
            }
            if (! $user) {
                $user = User::withTrashed()->where('email', $previousEmail)->where('is_showcase', true)->first();
                if ($user) {
                    $user->forceFill(['email' => $email])->save();
                }
            }
            if (! $user) {
                $user = new User;
                $user->forceFill([
                    'email' => $email, 'name' => $first.' '.$last,
                    'first_name' => $first, 'last_name' => $last,
                    'birth_date' => $birth, 'sex' => $sex, 'phone' => $phone, 'address' => $address,
                    'password' => Hash::make(in_array($number, [1, 66], true) ? 'CBIS-Local-2026!' : Str::random(48)),
                    'email_verified_at' => now(), 'is_active' => true, 'is_showcase' => true,
                ])->save();
                $user->syncRoles(array_values(array_filter([
                    'Donor',
                ])));
            }
            if ($user->trashed()) {
                continue;
            }
            if (! $user->hasRole('Donor') || $user->hasRole('Patient')) {
                $user->syncRoles(['Donor']);
            }

            if ($user->hasRole('Donor')) {
                $donor = Donor::withTrashed()->firstOrCreate(['user_id' => $user->id], [
                    'facility_id' => $main->id, 'first_name' => $first, 'last_name' => $last,
                    'birth_date' => $birth, 'sex' => $sex, 'blood_type' => $types[($number - 1) % count($types)],
                    'contact_number' => $phone, 'address' => $address,
                    'is_eligible' => $number % 9 !== 0 && $number % 11 !== 0,
                    'is_online_registered' => true,
                ]);
                if (! $donor->trashed()) {
                    if ($number % 11 !== 0) {
                        $eligible = $number % 9 !== 0;
                        $screening = DonorScreening::firstOrCreate(['donor_id' => $donor->id, 'donor_message' => 'Routine eligibility screening completed.'], [
                            'reviewed_by' => $bbs->id, 'status' => $eligible ? 'eligible' : 'deferred',
                            'review_on' => $eligible ? null : today('Asia/Manila')->addDays(30),
                            'next_eligible_on' => ! $eligible && $number % 3 === 0 ? today('Asia/Manila')->addDays($number % 6 === 0 ? 120 : 90) : null,
                            'physical_exam' => $this->samplePhysicalExam($donor, $number),
                        ]);
                        // Fill newly added sample fields on older showcase rows without
                        // overwriting an existing staff-entered exam or return date.
                        $screening->forceFill(array_filter([
                            'physical_exam' => $screening->physical_exam ?: $this->samplePhysicalExam($donor, $number),
                            'next_eligible_on' => $screening->next_eligible_on ?: (! $eligible && $number % 3 === 0
                                ? today('Asia/Manila')->addDays($number % 6 === 0 ? 120 : 90)->toDateString()
                                : null),
                        ], fn ($value) => $value !== null))->save();
                    }
                    $donors[] = $donor;
                }
            }
            $patients[] = $user;
        }

        return [$donors, $patients];
    }

    private function events(array $places, User $qao): array
    {
        $events = [];
        foreach (range(0, 11) as $index) {
            [$facility, $venue, $lat, $lng] = $places[$index % count($places)];
            $past = $index < 5;
            $pending = $index >= 10;
            $date = $past ? today('Asia/Manila')->subDays(70 - $index * 11) : today('Asia/Manila')->addDays(5 + ($index - 5) * 7);
            $title = 'Community Blood Drive - '.explode(' Public Plaza', $venue)[0].' - '.($index + 1);
            $event = DonationSchedule::withTrashed()->updateOrCreate(['title' => $title], [
                'facility_id' => $facility->id, 'event_type' => $index % 3 === 0 ? 'bloodletting' : 'blood_donation',
                'event_date' => $date, 'start_time' => '08:00', 'end_time' => '16:00',
                'start_at' => $date->copy()->setTime(8, 0), 'end_at' => $date->copy()->setTime(16, 0),
                'venue' => $venue, 'latitude' => $lat, 'longitude' => $lng,
                'photo_path' => 'event-photos/community-blood-drive.jpg',
                'description' => 'Community blood donation and health screening at the public plaza.',
                'contact_person' => 'Branch Coordinator', 'contact_number' => '09170009999',
                'is_public' => ! $pending, 'approval_status' => $pending ? 'pending' : 'approved',
                'reviewed_by' => $pending ? null : $qao->id,
                'reviewed_at' => $pending ? null : $date->copy()->subDays(14),
                'status' => $past ? 'completed' : 'planned',
            ]);
            if ($event->trashed()) {
                $event->restore();
            }
            if (! $event->trashed() && $event->facility_id !== $facility->id) {
                $event->update(['facility_id' => $facility->id]);
            }
            $events[] = $event;
        }

        return $events;
    }

    private function registrations(array $donors, array $events): void
    {
        foreach ($donors as $index => $donor) {
            foreach ([$index % 10, ($index + 3) % 10] as $eventIndex) {
                $event = $events[$eventIndex];
                if ($event->trashed()) {
                    continue;
                }
                $registration = EventRegistration::updateOrCreate([
                    'donation_schedule_id' => $event->id, 'donor_id' => $donor->id,
                ], [
                    'facility_id' => $event->facility_id,
                    'status' => $eventIndex < 5 ? ($index % 7 === 0 ? 'no_show' : 'attended') : 'registered',
                    'registered_at' => $event->event_date->copy()->subDays(7),
                ]);
            }
        }
    }

    private function interviews(array $donors): void
    {
        $civilStatuses = ['Single', 'Married', 'Single', 'Single', 'Married'];
        $occupations = ['Teacher', 'Retail associate', 'Office staff', 'Health worker', 'Small business owner'];
        $identificationTypes = ['prc', 'drivers_license', 'sss_gsis_bir', 'company', 'other'];

        foreach ($donors as $index => $donor) {
            $number = $index + 1;
            $female = in_array(strtolower((string) $donor->sex), ['female', 'f'], true);
            $identificationType = $identificationTypes[$number % count($identificationTypes)];
            $identificationNumber = match ($identificationType) {
                'prc' => 'PRC-2026-'.str_pad((string) (1842000 + $number), 8, '0', STR_PAD_LEFT),
                'drivers_license' => 'N03-26-'.str_pad((string) (730000 + $number), 6, '0', STR_PAD_LEFT),
                'sss_gsis_bir' => 'SSS-'.str_pad((string) (3400000000 + $number), 10, '0', STR_PAD_LEFT),
                'company' => 'EMP-'.str_pad((string) (260000 + $number), 6, '0', STR_PAD_LEFT),
                default => 'ID-'.str_pad((string) (510000 + $number), 6, '0', STR_PAD_LEFT),
            };
            $answers = [];
            foreach (DonorInterviewQuestions::QUESTIONS as $questionNumber => $question) {
                if (! $female && in_array($questionNumber, DonorInterviewQuestions::FEMALE_ONLY, true)) {
                    continue;
                }
                $answers[$questionNumber] = [
                    'answer' => in_array($questionNumber, [1, 4], true) ? 'yes' : 'no',
                    'remark' => null,
                ];
            }
            if ($female) {
                $answers['last_childbirth_on'] = null;
                $answers['last_menstrual_period_on'] = today('Asia/Manila')->subDays(7 + ($number % 22))->toDateString();
            }

            $declaredAt = today('Asia/Manila')->setTime(8 + ($number % 8), ($number * 7) % 60)->utc();
            DonorInterview::firstOrCreate([
                'donor_id' => $donor->id,
                'declared_at' => $declaredAt,
            ], [
                'personal_details' => [
                    'civil_status' => $civilStatuses[$number % count($civilStatuses)],
                    'office_address' => 'Negros Occidental',
                    'nationality' => 'Filipino',
                    'religion' => 'Roman Catholic',
                    'education' => 'College level',
                    'occupation' => $occupations[$number % count($occupations)],
                    'identification_type' => $identificationType,
                    'identification_number' => $identificationNumber,
                ],
                'answers' => $answers,
                'cue_response' => 'safe',
            ]);
        }
    }

    private function retireExtraBranches(): void
    {
        Facility::whereIn('code', ['SC-MANAPLA', 'SC-VICTORIAS', 'SC-CADIZ'])->get()->each(function (Facility $facility): void {
            $facility->locations()->delete();
            $facility->delete();
        });
    }

    private function donations(array $donors, Facility $main, User $bbs): void
    {
        foreach (array_slice($donors, 0, 70) as $index => $donor) {
            if (! $donor->is_eligible) {
                continue;
            }
            foreach ([0, 1] as $round) {
                $number = ($index + 1) * 2 - 1 + $round;
                // Keep the latest seeded donation at least 30 days old so sample
                // donors respect the monthly donation interval.
                $donatedAt = today('Asia/Manila')->subDays(30 + $index % 12 + $round * 100)->setTime(8 + $index % 7, 20);
                $expiration = $round ? today('Asia/Manila')->subDays(4 + $index % 14) : today('Asia/Manila')->addDays(6 + $index % 42);
                $status = $index % 17 === 0 && ! $round ? 'pending' : 'verified';
                $donation = DonationRecord::withTrashed()->firstOrCreate(['donation_no' => sprintf('SC-DON-%04d', $number)], [
                    'facility_id' => $main->id, 'donor_id' => $donor->id, 'recorded_by' => $bbs->id,
                    'donated_at' => $donatedAt, 'blood_type' => $donor->blood_type,
                    'volume_ml' => 450, 'expiration_date' => $expiration, 'expiration_time' => sprintf('%02d:30', 9 + $index % 7),
                    'status' => $status, 'remarks' => 'Collected during a scheduled blood service visit.',
                ]);
                if ($donation->trashed()) {
                    continue;
                }
                if ($donation->donated_at?->timezone('Asia/Manila')->gt(today('Asia/Manila')->subDays(30))) {
                    $donation->forceFill(['donated_at' => $donatedAt])->save();
                    BloodlettingRecord::where('donation_record_id', $donation->id)->update(['bloodletting_at' => $donatedAt]);
                }
                BloodlettingRecord::withTrashed()->firstOrCreate(['donation_record_id' => $donation->id], [
                    'facility_id' => $main->id, 'medical_technologist_id' => $bbs->id,
                    'bloodletting_at' => $donatedAt,
                    'verification_status' => $status,
                    'findings' => $status === 'verified' ? 'Collection completed without incident.' : 'Pending staff verification.',
                ]);
                if ($status === 'verified') {
                    BloodInventory::withTrashed()->firstOrCreate(['donation_record_id' => $donation->id], [
                        'facility_id' => $main->id, 'blood_type' => $donor->blood_type,
                        'component' => 'whole_blood', 'units_available' => $round ? 0 : 1,
                        'expiration_date' => $expiration,
                        'expiration_time' => $donation->expiration_time,
                        'status' => $round ? 'expired' : 'low_stock',
                        'last_low_stock_alert_at' => now(),
                    ]);
                }
                $nextDonationDate = DonationInterval::nextDate($donor->id)?->format('M d, Y');
                $this->notify($donor->user, 'donation-'.$donation->id, DonorUpdate::class, [
                    'title' => 'Blood donation recorded',
                    'message' => 'Thank you. Your donation '.$donation->donation_no.' was recorded on '.$donation->donated_at->copy()->timezone('Asia/Manila')->format('M d, Y').'. Earliest next whole-blood donation: '.($nextDonationDate ?? 'to be determined').'. Staff screening is still required.',
                ], $status === 'verified');
            }
        }
    }

    private function appointments(array $donors, Facility $main, User $bbs): void
    {
        foreach (array_slice($donors, 70, 9) as $index => $donor) {
            $scheduledAt = now('Asia/Manila')->addDays(8 + $index)->setTime(9 + $index % 5, 0);
            $appointment = DonationAppointment::updateOrCreate(
                ['donor_id' => $donor->id],
                ['facility_id' => $main->id, 'scheduled_by' => $bbs->id,
                    'scheduled_at' => $scheduledAt->copy()->timezone('UTC'),
                    'status' => 'scheduled', 'notes' => 'Scheduled blood donation visit.']
            );
            $this->notify($donor->user, 'appointment-'.$appointment->id, DonorUpdate::class, [
                'title' => 'Donation appointment scheduled',
                'message' => 'Your donation visit is scheduled for '.$scheduledAt->timezone('Asia/Manila')->format('M d, Y g:i A').' Philippine time.',
            ]);
        }

        foreach (array_slice($donors, 79, 5) as $index => $donor) {
            $scheduledAt = now('Asia/Manila')->subDays(2 + $index)->setTime(9 + $index % 5, 0);
            $appointment = DonationAppointment::updateOrCreate(
                ['donor_id' => $donor->id],
                ['facility_id' => $main->id, 'scheduled_by' => $bbs->id,
                    'scheduled_at' => $scheduledAt->copy()->timezone('UTC'),
                    'status' => 'no_show', 'notes' => 'Showcase appointment marked as missed.']
            );
            $this->notify($donor->user, 'appointment-no-show-'.$appointment->id, DonorUpdate::class, [
                'title' => 'Donation appointment missed',
                'message' => 'Your appointment on '.$scheduledAt->format('M d, Y g:i A').' Philippine time was marked as missed. Contact the branch to arrange another visit. No donation was recorded.',
            ], true);
        }

        foreach (array_slice($donors, 84, 5) as $index => $donor) {
            $scheduledAt = now('Asia/Manila')->addDays(15 + $index)->setTime(10 + $index % 4, 0);
            $appointment = DonationAppointment::updateOrCreate(
                ['donor_id' => $donor->id, 'notes' => 'Showcase appointment cancelled by staff.'],
                ['facility_id' => $main->id, 'scheduled_by' => $bbs->id,
                    'scheduled_at' => $scheduledAt->copy()->timezone('UTC'),
                    'status' => 'cancelled', 'notes' => 'Showcase appointment cancelled by staff.']
            );
            $this->notify($donor->user, 'appointment-cancelled-'.$appointment->id, DonorUpdate::class, [
                'title' => 'Donation appointment cancelled',
                'message' => 'Your appointment on '.$scheduledAt->format('M d, Y g:i A').' Philippine time was cancelled by staff. Contact the branch to arrange another visit.',
            ], true);
        }
    }

    private function samplePhysicalExam(Donor $donor, int $number): array
    {
        return [
            'weight_kg' => number_format(52 + ($number % 25) * 1.2, 1, '.', ''),
            'specific_gravity' => number_format(1.050 + ($number % 8) * 0.001, 3, '.', ''),
            'hemoglobin' => number_format(12.5 + ($number % 16) * 0.2, 1, '.', ''),
            'hematocrit' => number_format(37 + ($number % 10) * 0.8, 1, '.', ''),
            'rbc' => number_format(4.0 + ($number % 10) * 0.1, 1, '.', '').' x10^12/L',
            'wbc' => number_format(5.0 + ($number % 20) * 0.2, 1, '.', '').' x10^9/L',
            'platelet_count' => (string) (180 + ($number % 20) * 8).' x10^9/L',
            'blood_type' => $donor->blood_type,
            'blood_pressure' => (string) (108 + $number % 18).'/'.(68 + $number % 12),
            'pulse_rate' => (string) (64 + $number % 24),
            'body_temperature_c' => number_format(36.2 + ($number % 8) * 0.1, 1, '.', ''),
            'general_appearance' => 'Alert and well-appearing at the time of screening.',
            'skin' => 'No concerning findings recorded.',
            'heent' => 'No concerning findings recorded.',
            'heart_and_lungs' => 'No concerning findings recorded.',
        ];
    }

    private function stock(Facility $main): array
    {
        $batches = [];
        $components = array_keys(BloodInventory::COMPONENTS);
        foreach (BloodInventory::BLOOD_TYPES as $typeIndex => $bloodType) {
            foreach ($components as $componentIndex => $component) {
                $number = $typeIndex * count($components) + $componentIndex;
                $units = $number % 5 === 0 ? 2 + $number % 3 : 8 + $number % 21;
                $threshold = BloodInventory::lowStockThreshold($component);
                $low = $units <= $threshold;
                $batch = BloodInventory::withTrashed()->firstOrCreate(['showcase_key' => 'SC-STOCK-'.sprintf('%02d', $number)], [
                    'facility_id' => $main->id, 'donation_record_id' => null,
                    'blood_type' => $bloodType, 'component' => $component,
                    'units_available' => $units,
                    'expiration_date' => today('Asia/Manila')->addDays(12 + $number * 2),
                    'expiration_time' => sprintf('%02d:00', 8 + $number % 10),
                    'status' => $low ? 'low_stock' : 'active',
                    'last_low_stock_alert_at' => $low ? now() : null,
                ]);
                $batches[$bloodType.'|'.$component] = $batch;
            }
        }
        foreach (BloodInventory::BLOOD_TYPES as $index => $bloodType) {
            BloodInventory::withTrashed()->firstOrCreate(['showcase_key' => 'SC-EXPIRED-'.sprintf('%02d', $index)], [
                'facility_id' => $main->id, 'donation_record_id' => null,
                'blood_type' => $bloodType, 'component' => $components[$index % count($components)],
                'units_available' => 0, 'expiration_date' => today('Asia/Manila')->subDays(2 + $index), 'expiration_time' => '17:00', 'status' => 'expired',
            ]);
        }

        // Keep two dedicated time examples relative to Philippine time on each local seed.
        $nowPht = now('Asia/Manila')->startOfMinute();
        foreach ([
            ['SC-TIME-EXPIRED', $nowPht->copy()->subHour(), 'expired', 0],
            ['SC-TIME-AVAILABLE', $nowPht->copy()->addHours(2), 'low_stock', 2],
        ] as [$key, $expiresAt, $status, $units]) {
            BloodInventory::updateOrCreate(['showcase_key' => $key], [
                'facility_id' => $main->id, 'donation_record_id' => null,
                'blood_type' => 'O-', 'component' => 'whole_blood',
                'units_available' => $units, 'expiration_date' => $expiresAt->toDateString(),
                'expiration_time' => $expiresAt->format('H:i:s'), 'status' => $status,
                'last_low_stock_alert_at' => $status === 'low_stock' ? now() : null,
            ]);
        }

        return $batches;
    }

    private function requests(array $patients, array $stock, Facility $main, User $bbs): array
    {
        $requests = [];
        $components = array_keys(BloodInventory::COMPONENTS);
        $statuses = ['submitted', 'under_review', 'fulfilled', 'rejected', 'cancelled'];
        foreach (range(0, 99) as $index) {
            $bloodType = BloodInventory::BLOOD_TYPES[$index % 8];
            $component = $components[intdiv($index, 25)];
            $status = $statuses[$index % count($statuses)];
            $units = 1 + $index % 3;
            $batch = $stock[$bloodType.'|'.$component];
            if ($status === 'fulfilled') {
                $units = min($units, max(1, $batch->units_available));
            }
            $patient = $patients[$index % count($patients)];
            $request = BloodReservation::firstOrCreate(['reference' => sprintf('SC-REQ-%03d', $index + 1)], [
                'patient_user_id' => $patient->id, 'facility_id' => $main->id,
                'blood_type' => $bloodType, 'component' => $component, 'units_requested' => $units,
                'needed_on' => in_array($status, ['fulfilled', 'rejected', 'cancelled'], true)
                    ? today('Asia/Manila')->subDays(2 + $index % 9) : today('Asia/Manila')->addDays(2 + $index % 12),
                'clinical_purpose' => 'Hospital transfusion request following physician assessment.',
                'status' => $status, 'reviewed_by' => $status === 'submitted' ? null : $bbs->id,
                'reviewed_at' => $status === 'submitted' ? null : now()->subDays($index % 6),
                'review_notes' => match ($status) {
                    'fulfilled' => 'Requested units were released to the receiving department.',
                    'rejected' => 'Referral details need clarification before a new request is submitted.',
                    default => null,
                },
            ]);
            // Approval now releases stock immediately, so a persisted intermediate
            // "approved" state is invalid. Keep old showcase rows in review until
            // staff takes an action through the real workflow.
            if ($request->status === 'approved') {
                $request->update(['status' => 'under_review', 'reviewed_by' => null, 'reviewed_at' => null]);
            }
            $requests[] = $request;

            if ($status !== 'fulfilled') {
                if ($request->status === 'fulfilled') {
                    $this->ensureRequestReleased($request, $patient, $main, $bbs);
                }
                continue;
            }
            $this->ensureRequestReleased($request, $patient, $main, $bbs, now()->subDays(1 + $index % 5));
        }

        return $requests;
    }

    private function ensureRequestReleased(BloodReservation $request, User $patient, Facility $main, User $bbs, $releasedAt = null): void
    {
        $remaining = max(0, (int) $request->units_requested - (int) $request->releases()->sum('units_released'));
        if ($remaining === 0) {
            if ($request->status !== 'fulfilled') {
                $request->update(['status' => 'fulfilled', 'reviewed_by' => $bbs->id, 'reviewed_at' => now()]);
            }

            return;
        }

        $batches = BloodInventory::query()
            ->where('facility_id', $request->facility_id)
            ->where('blood_type', $request->blood_type)
            ->where('component', $request->component)
            ->whereIn('status', ['active', 'low_stock'])
            ->where('units_available', '>', 0)
            ->notExpired()
            ->orderBy('expiration_date')->orderBy('expiration_time')->orderBy('id')
            ->lockForUpdate()->get();

        if ((int) $batches->sum('units_available') < $remaining) {
            $request->update([
                'status' => 'under_review',
                'review_notes' => 'Awaiting sufficient matching, unexpired stock.',
            ]);

            return;
        }

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }
            $available = max(0, (int) $batch->units_available);
            $units = min($remaining, $available);
            if ($units <= 0) {
                continue;
            }

            $existingRelease = $request->releases()->where('blood_inventory_id', $batch->id)->first();
            if ($existingRelease) {
                $existingRelease->increment('units_released', $units);
            } else {
                BloodRelease::create([
                    'facility_id' => $request->facility_id,
                    'blood_inventory_id' => $batch->id,
                    'blood_reservation_id' => $request->id,
                    'released_by' => $bbs->id,
                    'patient_name' => $patient->name,
                    'requesting_unit' => 'Receiving Hospital Blood Bank',
                    'released_at' => $releasedAt ?? now()->subDays(1),
                    'units_released' => $units,
                    'purpose' => 'Requested transfusion.',
                ]);
            }
            $batch->decrement('units_available', $units);
            $batch->refresh();
            if ($batch->units_available <= BloodInventory::lowStockThreshold($batch->component)) {
                $batch->forceFill(['status' => 'low_stock', 'last_low_stock_alert_at' => now()])->save();
            }
            $remaining -= $units;
        }

        if ($remaining === 0 && $request->status !== 'fulfilled') {
            $request->update(['status' => 'fulfilled', 'reviewed_by' => $bbs->id, 'reviewed_at' => now()]);
        }
    }

    private function requestDocuments(array $requests): void
    {
        foreach ($requests as $request) {
            $request->loadMissing(['patient', 'facility']);
            foreach (['blood_request', 'identification'] as $type) {
                $name = $type === 'blood_request' ? 'Blood-Request-'.$request->reference.'.pdf' : 'Patient-Profile-'.$request->reference.'.pdf';
                $path = 'reservations/'.$request->id.'/'.$name;
                if (! Storage::disk('local')->exists($path)) {
                    $pdf = Pdf::loadView('pdf.showcase-request-document', [
                        'reservation' => $request,
                        'type' => $type,
                    ])->setPaper('a4');
                    Storage::disk('local')->put($path, $pdf->output());
                    unset($pdf);
                    gc_collect_cycles();
                }
                $request->documents()->firstOrCreate(['type' => $type, 'path' => $path], [
                    'original_name' => $name,
                    'mime_type' => 'application/pdf',
                    'size' => Storage::disk('local')->size($path),
                ]);
            }
        }
    }

    private function notifications(array $donors, array $requests, array $stock, array $events, User $qao, User $bbs): void
    {
        $publicEvent = $events[5];
        foreach ($donors as $donor) {
            $user = $donor->user;
            $this->notify($user, 'event-'.$publicEvent->id, EventPostedNotification::class, [
                'title' => 'New donation activity', 'event_id' => $publicEvent->id,
                'event_title' => $publicEvent->title, 'event_type' => $publicEvent->event_type,
                'event_date' => $publicEvent->event_date->toDateString(),
                'facility_id' => $publicEvent->facility_id, 'facility_name' => $publicEvent->facility->name,
            ]);
            $screening = $donor->screenings()->first();
            if ($screening) {
                $this->notify($user, 'screening-'.$donor->id, DonorScreeningUpdated::class, [
                    'title' => 'Donation screening updated', 'status' => $screening->status,
                    'donor_message' => $screening->donor_message,
                    'review_on' => $screening->review_on?->toDateString(),
                    'next_eligible_on' => $screening->next_eligible_on?->toDateString(),
                ], true);
            }
        }

        foreach ($requests as $request) {
            $this->notify($bbs, 'request-'.$request->id, BloodReservationSubmitted::class, [
                'title' => 'New blood reservation', 'reservation_id' => $request->id,
                'reference' => $request->reference, 'facility_id' => $request->facility_id,
                'blood_type' => $request->blood_type, 'component' => $request->component,
            ], $request->status !== 'submitted');
            $this->notify($qao, 'request-'.$request->id, BloodReservationSubmitted::class, [
                'title' => 'New blood reservation', 'reservation_id' => $request->id,
                'reference' => $request->reference, 'facility_id' => $request->facility_id,
                'blood_type' => $request->blood_type, 'component' => $request->component,
            ], true);
            $this->notify($request->patient, 'request-status-'.$request->id, BloodReservationStatusChanged::class, [
                'title' => 'Reservation status updated', 'reservation_id' => $request->id,
                'reference' => $request->reference, 'status' => $request->status,
                'review_notes' => $request->review_notes,
            ], in_array($request->status, ['fulfilled', 'rejected', 'cancelled'], true));
        }

        $facilityId = $stock[array_key_first($stock)]->facility_id;
        $lowStockItems = BloodInventory::with('facility')
            ->where('facility_id', $facilityId)
            ->whereIn('status', ['active', 'low_stock'])
            ->notExpired()
            ->get()
            ->filter(fn (BloodInventory $batch) => $batch->units_available <= BloodInventory::lowStockThreshold($batch->component));

        foreach ($lowStockItems as $batch) {
            $batch->forceFill(['status' => 'low_stock', 'last_low_stock_alert_at' => now()])->save();
            $data = [
                'title' => 'Low blood stock detected', 'facility_id' => $batch->facility_id,
                'facility_name' => $batch->facility->name, 'blood_type' => $batch->blood_type,
                'component' => $batch->component_label, 'units_available' => $batch->units_available,
                'expiration_date' => $batch->expiration_date->toDateString(),
                'expiration_time' => substr($batch->expiration_time ?: '23:59', 0, 5),
            ];
            foreach ([$qao, $bbs] as $recipient) {
                $this->notify($recipient, 'low-stock-'.$batch->id, LowStockAlert::class, $data);
            }
        }
        foreach ($events as $event) {
            if ($event->trashed()) {
                continue;
            }
            if ($event->approval_status === 'pending') {
                $this->notify($qao, 'event-review-'.$event->id, ActivitySubmittedForReview::class, [
                    'title' => 'Activity pending QAO review', 'activity_id' => $event->id,
                    'activity_title' => $event->title, 'activity_type' => $event->event_type,
                    'event_date' => $event->event_date->toDateString(),
                    'facility_id' => $event->facility_id, 'facility_name' => $event->facility->name,
                    'venue' => $event->venue, 'submitted_by' => 'Branch Coordinator',
                    'approval_status' => 'pending',
                ]);
            } else {
                $this->notify($qao, 'event-published-'.$event->id, EventPostedNotification::class, [
                    'title' => 'Donation event published', 'event_id' => $event->id,
                    'event_title' => $event->title, 'event_type' => $event->event_type,
                    'event_date' => $event->event_date->toDateString(),
                    'facility_id' => $event->facility_id, 'facility_name' => $event->facility->name,
                ], true);
            }
        }
    }

    private function notify(User $recipient, string $key, string $type, array $data, bool $read = false): void
    {
        $hex = substr(hash('sha256', 'cbis-local-showcase-'.$key.'-'.$recipient->id), 0, 32);
        $id = substr($hex, 0, 8).'-'.substr($hex, 8, 4).'-'.substr($hex, 12, 4).'-'.substr($hex, 16, 4).'-'.substr($hex, 20);
        $notification = $recipient->notifications()->firstOrCreate(['id' => $id], [
            'type' => $type, 'data' => $data, 'read_at' => $read ? now()->subDays(1) : null,
        ]);
        if (! $notification->wasRecentlyCreated && $notification->data !== $data) {
            $notification->update(['data' => $data]);
        }
    }
}
