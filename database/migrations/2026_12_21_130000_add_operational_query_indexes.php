<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('component_usage_entries', function (Blueprint $table): void {
            $table->index(['component_tracker_id', 'occurred_at', 'value'], 'pm_usage_tracker_date_value_idx');
        });

        Schema::table('components', function (Blueprint $table): void {
            $table->index(['workspace_id', 'deleted_at', 'name'], 'pm_components_workspace_name_idx');
        });

        Schema::table('maintenance_schedules', function (Blueprint $table): void {
            $table->index(['workspace_id', 'is_active', 'name'], 'pm_schedules_workspace_active_name_idx');
        });

        Schema::table('track_sessions', function (Blueprint $table): void {
            $table->index(['workspace_id', 'status', 'started_at'], 'pm_sessions_workspace_status_date_idx');
        });
    }

    public function down(): void
    {
        Schema::table('track_sessions', function (Blueprint $table): void {
            $table->dropIndex('pm_sessions_workspace_status_date_idx');
        });

        Schema::table('maintenance_schedules', function (Blueprint $table): void {
            $table->dropIndex('pm_schedules_workspace_active_name_idx');
        });

        Schema::table('components', function (Blueprint $table): void {
            $table->dropIndex('pm_components_workspace_name_idx');
        });

        Schema::table('component_usage_entries', function (Blueprint $table): void {
            $table->dropIndex('pm_usage_tracker_date_value_idx');
        });
    }
};
