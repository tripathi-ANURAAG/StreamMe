<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('playlists', function (Blueprint $table) {
            $table->foreignId('channel_id')->nullable()->constrained()->nullOnDelete();
            $table->index(['channel_id', 'visibility']);
        });

        // Existing playlists belong to the owner's selected channel at migration time.
        DB::table('playlists')->update([
            'channel_id' => DB::raw('(SELECT id FROM channels WHERE user_id = playlists.user_id
                AND id = (SELECT channel_id FROM users WHERE id = playlists.user_id) AND deleted_at IS NULL)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('playlists', function (Blueprint $table) {
            $table->dropForeign(['channel_id']);
        });
        Schema::table('playlists', function (Blueprint $table) {
            $table->dropIndex(['channel_id', 'visibility']);
            $table->dropColumn('channel_id');
        });
    }
};
