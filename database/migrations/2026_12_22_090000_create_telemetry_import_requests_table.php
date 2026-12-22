<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telemetry_import_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('track_sessions')->cascadeOnDelete();
            $table->unsignedBigInteger('driver_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source_vendor', 40);
            $table->string('original_filename');
            $table->string('status', 20)->default('queued');
            $table->foreignId('telemetry_import_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telemetry_import_requests');
    }
};
