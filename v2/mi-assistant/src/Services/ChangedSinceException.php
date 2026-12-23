<?php

declare(strict_types=1);

namespace ModernIndigo\Assistant\Services;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Putting a file back: it was changed again after the change of the assistant (409: the page asks first). */
final class ChangedSinceException extends ConflictHttpException
{
    public function __construct()
    {
        parent::__construct(Fail::text('changed_since'));
    }
}
