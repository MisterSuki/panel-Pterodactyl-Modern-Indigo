<?php

declare(strict_types=1);

namespace ModernIndigo\Notify\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A message of the bell: for one person (user_id), or an announcement for everybody (user_id null).
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $kind
 * @property string $title
 * @property string|null $body
 * @property string|null $url
 * @property bool $public
 * @property Carbon|null $created_at
 */
class PanelNotification extends Model
{
    public const array KINDS = ['info', 'success', 'warning', 'danger', 'maintenance', 'update'];

    public const UPDATED_AT = null;

    protected $table = 'panel_notifications';

    protected $guarded = ['id'];

    protected $casts = ['public' => 'boolean', 'created_at' => 'datetime'];
}
