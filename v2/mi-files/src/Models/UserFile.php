<?php

declare(strict_types=1);

namespace ModernIndigo\Files\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Pterodactyl\Models\User;

/**
 * A file kept on the panel for a user, with its link (/f/<token>).
 *
 * @property int $id
 * @property string $uuid
 * @property int $user_id
 * @property string $name
 * @property string $folder
 * @property string $path
 * @property string $mime
 * @property int $size
 * @property string $token
 * @property bool $public
 * @property int $views
 * @property Carbon|null $created_at
 * @property User|null $user
 */
class UserFile extends Model
{
    protected $table = 'user_files';

    protected $fillable = ['uuid', 'user_id', 'name', 'folder', 'path', 'mime', 'size', 'token', 'public', 'views'];

    protected $casts = ['user_id' => 'integer', 'size' => 'integer', 'public' => 'boolean', 'views' => 'integer'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
