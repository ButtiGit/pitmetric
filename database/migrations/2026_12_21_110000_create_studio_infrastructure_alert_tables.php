<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('studio_infrastructure_alert_states', function (Blueprint $table): void {
            $table->string('check_key', 32)->primary();
            $table->string('candidate_status', 8)->default('ok');
            $table->unsignedTinyInteger('streak')->default(0);
            $table->string('confirmed_status', 8)->default('ok');
            $table->unsignedBigInteger('last_observed_at')->default(0);
        });

        Schema::create('studio_infrastructure_alert_events', function (Blueprint $table): void {
            $table->id();
            $table->string('check_key', 32);
            $table->string('severity', 8);
            $table->unsignedBigInteger('observed_at')->index();
            $table->string('delivery', 16);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedBigInteger('next_attempt_at')->default(0);
            $table->unsignedBigInteger('attempted_at')->nullable();
            $table->index(['delivery', 'next_attempt_at'], 'studio_infra_alert_delivery_due');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('studio_infrastructure_alert_events');
        Schema::dropIfExists('studio_infrastructure_alert_states');
    }
};
