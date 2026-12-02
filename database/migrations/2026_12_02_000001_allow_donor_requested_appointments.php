<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('donation_appointments', function (Blueprint $table) {
            $table->foreignId('scheduled_by')->nullable()->change();
            $table->dateTime('scheduled_at')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Request-only rows cannot be made non-null without deleting user requests.
        // Keep the columns nullable when rolling back this feature migration.
    }
};
