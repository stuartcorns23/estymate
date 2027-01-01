<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Codes that give a business a longer free trial, or a trial of another plan.
     */
    public function up(): void
    {
        Schema::create('trial_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('plan');
            $table->unsignedInteger('trial_days');
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('uses')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('disabled_at')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->string('trial_plan')->nullable();
            $table->foreignId('trial_code_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('trial_code_id');
            $table->dropColumn('trial_plan');
        });

        Schema::dropIfExists('trial_codes');
    }
};
