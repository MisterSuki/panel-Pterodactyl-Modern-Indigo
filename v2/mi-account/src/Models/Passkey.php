<?php

declare(strict_types=1);

namespace ModernIndigo\Account\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Pterodactyl\Models\User;

/**
 * A passkey of a user: the public key of a device (Face ID, Touch ID, Windows Hello, a phone, a security key).
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $rp_id
 * @property string $credential_id
 * @property string $public_key
 * @property int $algorithm
 * @property int $sign_count
 * @property string|null $transports
 * @property Carbon|null $last_used_at
 * @property Carbon|null $created_at
 * @property User|null $user
 */
class Passkey extends Model
{
    protected $table = 'user_passkeys';

    protected $fillable = ['user_id', 'name', 'rp_id', 'credential_id', 'public_key', 'algorithm', 'sign_count', 'transports'];

    protected $hidden = ['public_key'];

    protected $casts = [
        'user_id' => 'integer',
        'algorithm' => 'integer',
        'sign_count' => 'integer',
        'last_used_at' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
