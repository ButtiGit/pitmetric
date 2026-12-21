<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Both shorter indexes are covered by the leftmost columns of the
        // operational composite indexes added in the preceding migration.
        Schema::table('maintenance_schedules', function (Blueprint $table): void {
            $table->dropIndex(['workspace_id', 'is_active']);
        });

        Schema::table('track_sessions', function (Blueprint $table): void {
            $table->dropIndex(['workspace_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('track_sessions', function (Blueprint $table): void {
            $table->index(['workspace_id', 'status']);
        });

        Schema::table('maintenance_schedules', function (Blueprint $table): void {
            $table->index(['workspace_id', 'is_active']);
        });
    }
};
