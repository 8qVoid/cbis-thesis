<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use App\Models\User;
use App\Models\Donor;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration {
    public function up(): void
    {
        // Existing patient accounts may not have supplied donation-specific details.
        Schema::table('donors', function (Blueprint $table) {
            $table->string('blood_type')->nullable()->change();
            $table->date('birth_date')->nullable()->change();
            $table->string('sex')->nullable()->change();
        });
        Role::findOrCreate('Donor', 'web');
        User::withTrashed()->whereHas('roles', fn ($q) => $q->whereIn('name', ['Donor', 'Patient']))
            ->each(function (User $user) {
                $user->assignRole('Donor');
                if ($user->hasRole('Patient')) $user->removeRole('Patient');
                if (! Donor::withTrashed()->where('user_id', $user->id)->exists()) {
                    Donor::create([
                        'user_id' => $user->id, 'facility_id' => null,
                        'first_name' => $user->first_name ?: $user->name,
                        'last_name' => $user->last_name ?: '', 'middle_name' => $user->middle_name,
                        'birth_date' => $user->birth_date, 'sex' => $user->sex,
                        'blood_type' => null, 'contact_number' => $user->phone,
                        'address' => $user->address, 'is_eligible' => false, 'is_online_registered' => true,
                    ]);
                }
            });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Schema::create('donation_appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('donor_id')->constrained();
            $table->foreignId('facility_id')->constrained();
            $table->foreignId('scheduled_by')->constrained('users');
            $table->dateTime('scheduled_at');
            $table->string('status')->default('scheduled');
            $table->string('notes', 1000)->nullable();
            $table->timestamps();
            $table->index(['donor_id', 'status', 'scheduled_at']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('donation_appointments');
        // Role consolidation is intentionally not reversed: original services cannot be inferred.
    }
};
