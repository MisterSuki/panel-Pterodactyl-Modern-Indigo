<?php

declare(strict_types=1);

namespace ModernIndigo\Support\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use ModernIndigo\Support\StaffAccess;
use Pterodactyl\Models\User;
use Symfony\Component\HttpFoundation\Response;

/** The staff routes of the tickets: only for someone whose role gives the permission (or a root administrator). */
class StaffCan
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();
        abort_unless(StaffAccess::can($user instanceof User ? $user : null, $permission), 403, 'Your staff role does not allow this.');

        return $next($request);
    }
}
