<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * How many subdomains a server may have when the administration set it apart from the default.
 *
 * @property int $server_id
 * @property int|null $subdomain_limit
 */
class ServerLimit extends Model
{
    protected $table = 'mi_web_server_limits';

    protected $primaryKey = 'server_id';

    public $incrementing = false;

    protected $guarded = [];
}
