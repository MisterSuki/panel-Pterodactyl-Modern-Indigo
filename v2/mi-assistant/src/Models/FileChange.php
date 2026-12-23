<?php

declare(strict_types=1);

namespace ModernIndigo\Assistant\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A change of a file prepared by the AI assistant of a server (or made from Claude), applied by the person or not,
 * and put back when they want.
 *
 * @property int $id
 * @property int $server_id
 * @property int $user_id
 * @property string $path
 * @property string $summary
 * @property string|null $before null when the change creates the file
 * @property string $after
 * @property string $hunks JSON: [{"removed": "...", "added": "..."}]
 * @property string $state proposed, applied, reverted or dismissed
 * @property \Illuminate\Support\Carbon|null $applied_at
 * @property \Illuminate\Support\Carbon|null $reverted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class FileChange extends Model
{
    public const string PROPOSED = 'proposed';

    public const string APPLIED = 'applied';

    public const string REVERTED = 'reverted';

    public const string DISMISSED = 'dismissed';

    protected $table = 'assistant_file_changes';

    protected $fillable = ['server_id', 'user_id', 'path', 'summary', 'before', 'after', 'hunks', 'state', 'applied_at', 'reverted_at'];

    protected function casts(): array
    {
        return ['server_id' => 'integer', 'user_id' => 'integer', 'applied_at' => 'datetime', 'reverted_at' => 'datetime'];
    }
}
