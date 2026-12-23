<?php

declare(strict_types=1);

namespace ModernIndigo\Files\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A conversion of a file with ffmpeg, run in the background.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $file_id
 * @property string $name
 * @property string $format
 * @property string $state
 * @property int $progress
 * @property string|null $error
 * @property int|null $result_id
 * @property Carbon|null $created_at
 */
class UserFileConversion extends Model
{
    public const string QUEUED = 'queued';

    public const string RUNNING = 'running';

    public const string DONE = 'done';

    public const string FAILED = 'failed';

    protected $table = 'user_file_conversions';

    protected $fillable = ['user_id', 'file_id', 'name', 'format', 'state', 'progress', 'error', 'result_id'];

    protected $casts = ['user_id' => 'integer', 'file_id' => 'integer', 'progress' => 'integer', 'result_id' => 'integer'];
}
