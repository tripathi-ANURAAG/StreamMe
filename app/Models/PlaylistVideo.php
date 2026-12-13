<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

class PlaylistVideo extends Pivot
{
    protected $table = 'playlist_video';

    protected $fillable = ['playlist_id', 'video_id', 'position'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    public function playlist(): BelongsTo
    {
        return $this->belongsTo(Playlist::class);
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }
}
