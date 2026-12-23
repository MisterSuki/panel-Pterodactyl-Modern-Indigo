<?php

declare(strict_types=1);

namespace ModernIndigo\Landing\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use ModernIndigo\Landing\Http\Controllers\LandingController;
use ModernIndigo\Landing\Services\LandingContent;
use Symfony\Component\HttpFoundation\Response;

/**
 * As on 1.x: a visitor who is not signed in and opens the address of the panel sees the home page instead of being
 * sent to the sign-in page, unless the administration turned the page off.
 */
class ShowLandingToGuests
{
    public function __construct(private readonly LandingContent $content) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->getMethod(), ['GET', 'HEAD'], true) && $request->path() === '/' && Auth::guard('web')->guest() && $this->content->enabled()) {
            return app(LandingController::class)($request);
        }

        return $next($request);
    }
}
