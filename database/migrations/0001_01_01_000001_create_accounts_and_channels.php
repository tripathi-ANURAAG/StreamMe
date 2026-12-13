<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->string('country', 64)->unique();
            $table->boolean('disabled')->default(false);
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('username', 50)->nullable()->unique();
            $table->string('email', 254)->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->string('channel_name', 100)->nullable();
            $table->string('handle', 100)->nullable()->unique();
            $table->string('avatar', 512)->nullable();
            $table->string('banner', 512)->nullable();
            $table->text('bio')->nullable();
            $table->date('dob')->nullable();
            $table->enum('gender', ['male', 'female', 'other'])->nullable();
            $table->foreignId('country_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('terms_accepted_at')->nullable();
            $table->boolean('notify_uploads')->default(true);
            $table->text('two_factor_secret')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->text('recovery_codes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('country_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->string('handle', 100)->unique();
            $table->string('slug', 100)->unique();
            $table->text('description')->nullable();
            $table->json('tags')->nullable();
            $table->string('image', 512)->nullable();
            $table->string('cover', 512)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['user_id', 'id']);
        });

        // Add the active selection only after both sides of the cycle exist.
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('channel_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('channel_id');
        });
        Schema::dropIfExists('channels');
        Schema::dropIfExists('users');
        Schema::dropIfExists('countries');
    }
};
