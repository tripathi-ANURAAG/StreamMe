<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PasswordResetCode extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['user_id', 'code_hash', 'grant_hash', 'expires_at', 'attempts', 'sent_at'];

    protected $hidden = ['code_hash', 'grant_hash'];

    protected static function booted(): void
    {
        static::saving(function (PasswordResetCode $reset) {
            if (filled($reset->code_hash) === filled($reset->grant_hash)) {
                throw new \InvalidArgumentException('Provide exactly one reset code hash or grant hash.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'sent_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
