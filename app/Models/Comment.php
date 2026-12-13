<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Comment extends Model
{
    use SoftDeletes;

    protected $fillable = ['user_id', 'video_id', 'parent_id', 'body'];

    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Comment $comment) {
            if ($comment->parent_id === null) {
                return;
            }

            $parent = self::whereKey($comment->parent_id)->where('video_id', $comment->video_id)
                ->whereNull('parent_id')->first();

            if (! $parent || $parent->is($comment) || ($comment->exists && $comment->replies()->exists())) {
                throw new \InvalidArgumentException('Reply to a top-level comment on the same video.');
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Comment::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(Comment::class, 'parent_id');
    }

    public function likes(): MorphMany
    {
        return $this->morphMany(Like::class, 'likeable');
    }
}
