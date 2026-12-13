<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VideoRendition extends Model
{
    protected $fillable = ['video_id', 'height', 'path', 'status'];

    protected function casts(): array
    {
        return [
            'height' => 'integer',
        ];
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }
}
