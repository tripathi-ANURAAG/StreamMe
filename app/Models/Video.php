<?php

namespace App\Models;

use App\Support\Media;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Video extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id', 'channel_id', 'title', 'description', 'video_path', 'thumbnail_path',
        'duration', 'views', 'visibility', 'category', 'tags', 'status', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'duration' => 'integer',
            'views' => 'integer',
            'tags' => 'array',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Video $video) {
            $video->public_id ??= (string) Str::uuid();
            $video->channel_id ??= User::findOrFail($video->user_id)->channel_id;
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeDiscoverable(Builder $query): Builder
    {
        return $query->where('videos.visibility', 'public')->where('videos.status', 'ready')
            ->where('videos.published_at', '<=', now())->whereHas('channel.user');
    }

    /** Personal lists may include linked videos and the viewer's private uploads. */
    public function scopeViewableBy(Builder $query, User $viewer): Builder
    {
        return $query->whereHas('channel.user')->where(fn ($q) => $q->where('videos.user_id', $viewer->id)
            ->orWhere(fn ($q) => $q->where('videos.visibility', '!=', 'private')
                ->where('videos.status', 'ready')->where('videos.published_at', '<=', now())));
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    public function thumbnailUrl(): string
    {
        if (! Media::available($this->thumbnail_path)) {
            return asset('storage/poster.svg');
        }

        return route('media', [$this->public_id, 'thumbnail']);
    }

    public function categoryRecord(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category', 'slug');
    }

    public function renditions(): HasMany
    {
        return $this->hasMany(VideoRendition::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function likes(): MorphMany
    {
        return $this->morphMany(Like::class, 'likeable');
    }

    public function playlists(): BelongsToMany
    {
        return $this->belongsToMany(Playlist::class)->using(PlaylistVideo::class)
            ->withPivot('position')->withTimestamps();
    }

    public function watchHistories(): HasMany
    {
        return $this->hasMany(WatchHistory::class);
    }

    public function viewEvents(): HasMany
    {
        return $this->hasMany(VideoView::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function notifySubscribers(): void
    {
        if ($this->visibility !== 'public' || $this->status !== 'ready' || ! $this->published_at?->isPast()) {
            return;
        }
        $this->channel->subscribers()->where('notify_uploads', true)->select('users.id')
            ->chunkById(200, function ($users) {
                Notification::insertOrIgnore($users->map(fn ($user) => [
                    'user_id' => $user->id, 'video_id' => $this->id, 'created_at' => now(),
                ])->all());
            }, 'users.id', 'id');
    }
}
