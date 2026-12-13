<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VideoView extends Model
{
    public $timestamps = false;

    protected $fillable = ['video_id', 'user_id', 'country_id', 'playback_id', 'started_at', 'watched_seconds'];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'watched_seconds' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }
}
