<?php

declare(strict_types=1);

namespace ModernIndigo\Assistant\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use ModernIndigo\Assistant\Models\FileChange;
use ModernIndigo\Assistant\Services\AssistantFiles;
use ModernIndigo\Assistant\Services\AssistantSettings;
use ModernIndigo\Assistant\Services\Fail;
use ModernIndigo\Assistant\Services\ServerAssistant;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * The AI assistant of a server, for the people who can see its console: the questions, and the changes of files it
 * prepares (applied, or put back, only when the person clicks).
 */
class AssistantController extends Controller
{
    public function __construct(private AssistantSettings $settings, private ServerAssistant $assistant, private AssistantFiles $files) {}

    public function show(Request $request, Server $server): JsonResponse
    {
        $user = $this->user($request);
        $allowed = $this->settings->allows($user) && $user->can('websocket.connect', $server);

        return new JsonResponse([
            'enabled' => $allowed,
            'remaining' => $allowed ? $this->assistant->remaining($user) : null,
            'files' => $user->can('file.read', $server),
        ]);
    }

    public function ask(Request $request, Server $server): JsonResponse
    {
        $user = $this->user($request);
        abort_unless($user->can('websocket.connect', $server), 403);
        $data = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:30'],
            'messages.*.role' => ['required', 'string', 'in:user,assistant'],
            'messages.*.content' => ['required', 'string', 'max:20000'],
        ]);

        /** @var list<array{role: string, content: string}> $messages */
        $messages = array_values($data['messages']);
        $result = $this->assistant->ask($server, $user, $messages);

        return new JsonResponse([
            'answer' => $result['answer'],
            'changes' => array_map(fn (FileChange $change): array => $this->files->present($change), $result['changes']),
            'remaining' => $this->assistant->remaining($user),
        ]);
    }

    /** The changes of files prepared on this server (the last 30 days). */
    public function changes(Request $request, Server $server): JsonResponse
    {
        abort_unless($this->user($request)->can('file.read', $server), 403);

        return new JsonResponse(['data' => $this->files->history($server)->map(fn (FileChange $change): array => $this->files->present($change))->values()->all()]);
    }

    public function apply(Request $request, Server $server, int $change): JsonResponse
    {
        return new JsonResponse(['data' => $this->files->present($this->files->apply($server, $this->user($request), $this->find($server, $change)))]);
    }

    public function revert(Request $request, Server $server, int $change): JsonResponse
    {
        $record = $this->find($server, $change);

        return new JsonResponse(['data' => $this->files->present($this->files->revert($server, $this->user($request), $record, $request->boolean('force')))]);
    }

    public function dismiss(Request $request, Server $server, int $change): JsonResponse
    {
        abort_unless($this->user($request)->can('file.read', $server), 403);
        $record = $this->find($server, $change);
        if ($record->state !== FileChange::PROPOSED) {
            throw Fail::with('change_done');
        }
        $record->forceFill(['state' => FileChange::DISMISSED])->save();

        return new JsonResponse(['data' => $this->files->present($record)]);
    }

    private function find(Server $server, int $id): FileChange
    {
        return FileChange::query()->where('server_id', $server->id)->findOrFail($id);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
