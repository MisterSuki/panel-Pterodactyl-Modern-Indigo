<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\Server;

/**
 * A domain whose email the mail server of the panel takes, with the DKIM key the mail agent made for it.
 *
 * @property int $id
 * @property int $server_id
 * @property string $hostname
 * @property string|null $dkim
 * @property-read Server|null $server
 */
class MailDomain extends Model
{
    protected $table = 'server_mail_domains';

    protected $guarded = ['id'];

    /** @return BelongsTo<Server, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }
}
