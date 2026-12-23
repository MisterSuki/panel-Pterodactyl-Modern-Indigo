<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What the panel last saw of a website: whether it answers, how fast, and when its certificate ends.
 *
 * @property int $server_id
 * @property string|null $url
 * @property string $state
 * @property int|null $status_code
 * @property int|null $response_ms
 * @property int $failures
 * @property \Carbon\CarbonInterface|null $down_since
 * @property bool $alerted
 * @property string|null $last_error
 * @property \Carbon\CarbonInterface|null $last_checked_at
 * @property \Carbon\CarbonInterface|null $ssl_expires_at
 * @property \Carbon\CarbonInterface|null $ssl_checked_at
 * @property \Carbon\CarbonInterface|null $ssl_warned_at
 */
class WebsiteMonitor extends Model
{
    protected $table = 'website_monitors';

    protected $primaryKey = 'server_id';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'alerted' => 'boolean',
            'failures' => 'integer',
            'down_since' => 'datetime',
            'last_checked_at' => 'datetime',
            'ssl_expires_at' => 'datetime',
            'ssl_checked_at' => 'datetime',
            'ssl_warned_at' => 'datetime',
        ];
    }
}
