<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('donor_interviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('donor_id')->constrained()->cascadeOnDelete();
            $table->json('personal_details');
            $table->json('answers');
            $table->string('cue_response', 20);
            $table->timestamp('declared_at');
            $table->timestamps();
            $table->index(['donor_id', 'declared_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('donor_interviews');
    }
};
