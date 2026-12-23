<?php

declare(strict_types=1);

namespace ModernIndigo\Landing\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use ModernIndigo\Landing\Services\LandingPage;

/**
 * The home page: at / for visitors who are not signed in, and at /welcome for everybody (the administration looks at it
 * there). Public: it only shows what the administration chose to show.
 */
class LandingController
{
    public function __construct(private readonly LandingPage $page) {}

    public function __invoke(Request $request): Response
    {
        return new Response(view('ext-mi-landing::landing', $this->page->data($request))->render(), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
