<?php

declare(strict_types=1);

namespace ModernIndigo\Assistant\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use ModernIndigo\Assistant\Models\ClaudeConnection;
use ModernIndigo\Assistant\Services\AssistantSettings;
use ModernIndigo\Assistant\Services\ServerAssistant;

/** What the administration sees of the AI assistant (its settings are on the form of the extension), and a test. */
class AdminController extends Controller
{
    public function __construct(private AssistantSettings $settings, private ServerAssistant $assistant) {}

    public function index(): JsonResponse
    {
        return new JsonResponse([
            'enabled' => $this->settings->enabled(),
            'has_key' => $this->settings->key() !== null,
            'model' => $this->settings->model(),
            'models' => AssistantSettings::SUGGESTED_MODELS,
            'audience' => $this->settings->audience(),
            'daily' => $this->settings->daily(),
            'claude_links' => ClaudeConnection::query()->count(),
        ]);
    }

    public function test(): JsonResponse
    {
        return new JsonResponse(['answer' => mb_substr($this->assistant->test(), 0, 80)]);
    }
}
