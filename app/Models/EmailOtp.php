<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailOtp extends Model
{
    public const UPDATED_AT = null;
    public const MAX_ATTEMPTS = 5;
    public const COOLDOWN = 60;
    public const MINUTES = 10;

    protected $fillable = ['email', 'code_hash', 'purpose', 'expires_at', 'attempts'];
    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'attempts' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
