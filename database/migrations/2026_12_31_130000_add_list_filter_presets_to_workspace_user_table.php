<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_user', function (Blueprint $table): void {
            $table->json('list_filter_presets')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('workspace_user', function (Blueprint $table): void {
            $table->dropColumn('list_filter_presets');
        });
    }
};
