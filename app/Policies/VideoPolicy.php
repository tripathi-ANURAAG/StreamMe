<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Video;

class VideoPolicy
{
    public function view(?User $user, Video $video): bool
    {
        if (! $video->channel?->user) {
            return false;
        }

        return $user?->id === $video->user_id || (
            $video->status === 'ready' && $video->visibility !== 'private'
            && $video->published_at?->isPast()
        );
    }

    public function update(User $user, Video $video): bool
    {
        return $user->id === $video->user_id && $video->channel?->user_id === $user->id;
    }

    public function delete(User $user, Video $video): bool
    {
        return $this->update($user, $video);
    }
}
