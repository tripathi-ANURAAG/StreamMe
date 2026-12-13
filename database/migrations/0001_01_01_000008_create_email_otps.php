<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_otps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('email', 254)->unique();
            $table->string('code_hash');
            $table->enum('purpose', ['signup', 'login']);
            $table->timestamp('expires_at')->index();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('created_at')->useCurrent();
        });

        // Superseded verification codes must no longer be usable.
        Schema::dropIfExists('email_verifications');
    }

    public function down(): void
    {
        Schema::dropIfExists('email_otps');
        Schema::create('email_verifications', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('code_hash');
            $table->timestamp('expires_at');
            $table->timestamp('sent_at')->useCurrent();
            $table->unsignedTinyInteger('attempts')->default(0);
        });
    }
};
