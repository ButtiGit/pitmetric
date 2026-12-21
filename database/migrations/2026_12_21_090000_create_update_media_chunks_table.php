<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('update_media_chunks', function (Blueprint $table): void {
            $table->foreignId('update_id')->constrained('updates')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('mime_type', 80);
            $table->longText('content');
            $table->primary(['update_id', 'position']);
        });

        Schema::table('updates', function (Blueprint $table): void {
            $table->boolean('media_archived')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('updates', function (Blueprint $table): void {
            $table->dropColumn('media_archived');
        });

        Schema::dropIfExists('update_media_chunks');
    }
};
