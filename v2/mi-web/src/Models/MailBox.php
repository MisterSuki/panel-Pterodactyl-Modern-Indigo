<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A mailbox. Its password is kept only as a SHA512-CRYPT hash, the form the mail server reads.
 *
 * @property int $id
 * @property int $server_id
 * @property int $mail_domain_id
 * @property string $local_part
 * @property string $address
 * @property string $password
 * @property int $quota_mb
 * @property int|null $used_bytes
 * @property \Carbon\CarbonInterface|null $created_at
 */
class MailBox extends Model
{
    protected $table = 'server_mail_boxes';

    protected $guarded = ['id'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['quota_mb' => 'integer', 'used_bytes' => 'integer', 'server_id' => 'integer'];
    }
}
