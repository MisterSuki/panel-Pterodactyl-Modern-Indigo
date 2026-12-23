<?php

declare(strict_types=1);

namespace ModernIndigo\Notify\Http\Controllers;

use Illuminate\Http\Response;

/**
 * The service worker that shows the notifications on the devices. Served under /push, it is allowed to work for the
 * whole panel (Service-Worker-Allowed), so a click opens the right page.
 */
class ServiceWorkerController
{
    public function __invoke(): Response
    {
        $script = (string) file_get_contents(dirname(__DIR__, 3).'/public/sw.js');

        return response($script, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Service-Worker-Allowed' => '/',
            'Cache-Control' => 'no-cache',
        ]);
    }
}
