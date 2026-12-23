<?php

declare(strict_types=1);

namespace ModernIndigo\Landing\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use ModernIndigo\Landing\Services\LandingContent;
use ModernIndigo\Landing\Services\LandingPage;
use Pterodactyl\Facades\Activity;

/** Admin > Home page: what visitors see before signing in. */
class AdminController
{
    public function __construct(private readonly LandingContent $content, private readonly LandingPage $page) {}

    public function show(): JsonResponse
    {
        return new JsonResponse($this->payload());
    }

    public function update(Request $request): JsonResponse
    {
        $request->validate([
            'enabled' => ['required', 'boolean'],
            'features' => ['nullable', 'array', 'max:'.LandingContent::MAX_FEATURES],
            'features.*.title' => ['nullable', 'string', 'max:200'],
            'features.*.text' => ['nullable', 'string', 'max:1000'],
            'features.*.icon' => ['nullable', 'string', 'max:20'],
            'faq' => ['nullable', 'array', 'max:'.LandingContent::MAX_FAQ],
            'faq.*.q' => ['nullable', 'string', 'max:500'],
            'faq.*.a' => ['nullable', 'string', 'max:2000'],
            'show_offers' => ['sometimes', 'boolean'],
            'show_stats' => ['sometimes', 'boolean'],
        ]);
        $this->content->setEnabled($request->boolean('enabled'));
        $this->content->save($request->all());
        Activity::event('admin:landing.update')->log();

        return new JsonResponse($this->payload());
    }

    /** Back to the texts of the language files; whether the page is shown is kept. */
    public function reset(): JsonResponse
    {
        $this->content->reset();
        Activity::event('admin:landing.reset')->log();

        return new JsonResponse($this->payload());
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return [
            'enabled' => $this->content->enabled(),
            'content' => $this->content->get($this->page->locale()),
            'icons' => LandingContent::ICONS,
            'max_features' => LandingContent::MAX_FEATURES,
            'max_faq' => LandingContent::MAX_FAQ,
            'registration' => $this->page->registration(),
            'url' => '/welcome',
        ];
    }
}
