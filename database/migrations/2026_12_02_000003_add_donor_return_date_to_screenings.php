<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('donor_screenings', function (Blueprint $table) {
            $table->date('next_eligible_on')->nullable()->after('review_on');
        });
    }

    public function down(): void
    {
        Schema::table('donor_screenings', function (Blueprint $table) {
            $table->dropColumn('next_eligible_on');
        });
    }
};
