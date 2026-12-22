<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('books', function (Blueprint $table) {
            $table->id();
            $table->string('external_id', 100)->unique();
            $table->string('title', 255);
            $table->string('author_name', 255)->nullable();
            $table->unsignedSmallInteger('first_publish_year')->nullable();
            $table->timestamp('synced_at')->nullable()->index();
            $table->foreignId('last_sync_log_id')
                ->nullable()
                ->constrained('sync_logs')
                ->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('books');
    }
};
