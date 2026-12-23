<?php

declare(strict_types=1);

namespace ModernIndigo\Files\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\User;

/**
 * A folder of a user shared with a public link (/d/<token>), with its folders.
 *
 * @property int $id
 * @property int $user_id
 * @property string $folder
 * @property string $token
 * @property int $views
 * @property User|null $user
 */
class UserFolderShare extends Model
{
    protected $table = 'user_folder_shares';

    protected $fillable = ['user_id', 'folder', 'token', 'views'];

    protected $casts = ['user_id' => 'integer', 'views' => 'integer'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
