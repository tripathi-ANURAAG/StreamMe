<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable implements MustVerifyEmail
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'username', 'email', 'password', 'dob', 'gender', 'country_id',
        'channel_name', 'handle', 'avatar', 'banner', 'bio', 'notify_uploads',
    ];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'recovery_codes'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'dob' => 'date',
            'email_verified_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'notify_uploads' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
            'recovery_codes' => 'encrypted:array',
        ];
    }

    public function selectChannel(Channel $channel): void
    {
        if (! $this->channels()->whereKey($channel->getKey())->exists()) {
            throw new \InvalidArgumentException('Select a channel owned by this account.');
        }

        $this->activeChannel()->associate($channel);
        $this->saveOrFail();
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function channels(): HasMany
    {
        return $this->hasMany(Channel::class);
    }

    public function activeChannel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }

    public function videos(): HasMany
    {
        return $this->hasMany(Video::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function likes(): HasMany
    {
        return $this->hasMany(Like::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'subscriber_id');
    }

    public function subscribedChannels(): BelongsToMany
    {
        return $this->belongsToMany(Channel::class, 'subscriptions', 'subscriber_id', 'channel_id')->withTimestamps();
    }

    public function playlists(): HasMany
    {
        return $this->hasMany(Playlist::class);
    }

    public function watchHistories(): HasMany
    {
        return $this->hasMany(WatchHistory::class);
    }

    public function searchHistories(): HasMany
    {
        return $this->hasMany(SearchHistory::class);
    }

    public function browserKey(): string
    {
        return hash_hmac('sha256', $this->id.'|'.$this->created_at?->timestamp, config('app.key'));
    }

    public function watchedVideos(): BelongsToMany
    {
        return $this->belongsToMany(Video::class, 'watch_histories')->withPivot('watched_at', 'position_seconds')
            ->withTimestamps()->orderByPivot('watched_at', 'desc');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function videoViews(): HasMany
    {
        return $this->hasMany(VideoView::class);
    }

    public function emailOtp(): HasOne
    {
        return $this->hasOne(EmailOtp::class);
    }

    public function passwordResetCode(): HasOne
    {
        return $this->hasOne(PasswordResetCode::class);
    }
}
