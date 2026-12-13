<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['email_verifications', 'password_reset_codes'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
                if ($name === 'password_reset_codes') {
                    $table->string('code_hash')->nullable();
                    $table->string('grant_hash')->nullable();
                } else {
                    $table->string('code_hash');
                }
                $table->timestamp('expires_at');
                $table->timestamp('sent_at')->useCurrent();
                $table->unsignedTinyInteger('attempts')->default(0);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_codes');
        Schema::dropIfExists('email_verifications');
    }
};
