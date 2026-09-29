<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->primary();
            $table->unsignedBigInteger('chat_id')->index();
            $table->string('first_name', 128)->nullable();
            $table->string('last_name', 128)->nullable();
            $table->string('username', 128)->nullable();
            $table->boolean('is_blocked')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('user_profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->enum('role', ['student', 'teacher'])->nullable()->index();
            $table->unsignedInteger('selected_id')->nullable();
            $table->string('selected_name', 128)->nullable();
            $table->string('selected_url', 128)->nullable();
            $table->string('state', 64)->default('initial');
            $table->text('state_data')->nullable();
            $table->boolean('subscription_enabled')->default(false)->index();
            $table->timestamps();

            $table->foreign('user_id')->references('user_id')->on('users')->onDelete('cascade');
        });

        Schema::create('catalog_items', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['student', 'teacher']);
            $table->string('name', 128);
            $table->string('url_path', 128);
            $table->string('raw_title', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->dateTime('last_verified_at')->nullable();
            $table->timestamps();

            $table->unique(['type', 'url_path']);
            $table->index(['type', 'is_active', 'name']);
        });

        Schema::create('schedule_cache', function (Blueprint $table) {
            $table->id();
            $table->enum('target_type', ['student', 'teacher']);
            $table->string('url_path', 128);
            $table->date('schedule_date')->index();
            $table->string('raw_title', 255)->nullable();
            $table->string('source_updated_at', 64)->nullable();
            $table->mediumText('lessons_json');
            $table->string('content_hash', 64);
            $table->boolean('is_empty_day')->default(false);
            $table->dateTime('fetched_at');

            $table->unique(['target_type', 'url_path', 'schedule_date']);
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->string('event_id', 128)->primary();
            $table->string('update_type', 64);
            $table->string('payload_hash', 64);
            $table->enum('status', ['received', 'processed', 'error'])->default('received');
            $table->dateTime('created_at')->index();
        });

        Schema::create('mailing_deliveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('schedule_date')->index();
            $table->string('target_url', 128);
            $table->string('content_hash', 64);
            $table->enum('status', ['pending', 'sent', 'failed', 'not_published_notified', 'skipped'])->index();
            $table->integer('retry_count')->default(0);
            $table->string('last_error', 255)->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'schedule_date']);
            $table->foreign('user_id')->references('user_id')->on('users')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mailing_deliveries');
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('schedule_cache');
        Schema::dropIfExists('catalog_items');
        Schema::dropIfExists('user_profiles');
        Schema::dropIfExists('users');
    }
};
