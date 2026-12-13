<?php

namespace App\Providers;

use App\Models\Channel;
use App\Models\Comment;
use App\Models\Video;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        Paginator::useBootstrapFive();
        // web.php is skipped when the router loads the production route cache.
        Route::bind('handle', fn (string $value) => Channel::whereHas('user')
            ->where('handle', strtolower(ltrim($value, '@')))->firstOrFail());
        Relation::enforceMorphMap(['video' => Video::class, 'comment' => Comment::class]);
    }
}
