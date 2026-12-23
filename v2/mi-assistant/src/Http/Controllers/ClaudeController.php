<?php

declare(strict_types=1);

namespace ModernIndigo\Assistant\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use ModernIndigo\Assistant\Models\ClaudeConnection;
use ModernIndigo\Assistant\Services\Fail;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\User;

/**
 * The links of the person that connect the Claude app to the panel: create one (its address is shown once), see them,
 * delete one (Claude loses the access at once).
 */
class ClaudeController extends Controller
{
    private const int MAX = 10;

    public function index(Request $request): JsonResponse
    {
        return new JsonResponse(['data' => ClaudeConnection::query()->where('user_id', $this->user($request)->id)->orderByDesc('id')->get()
            ->map(fn (ClaudeConnection $connection): array => $this->present($connection))->values()->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60'], 'read_only' => ['required', 'boolean']]);
        $user = $this->user($request);
        if (ClaudeConnection::query()->where('user_id', $user->id)->count() >= self::MAX) {
            throw Fail::with('too_many_links', ['max' => self::MAX]);
        }

        $token = Str::random(48);
        $connection = ClaudeConnection::query()->create([
            'user_id' => $user->id,
            'name' => mb_trim($data['name']),
            'token_hash' => hash('sha256', $token),
            'read_only' => (bool) $data['read_only'],
        ]);
        Activity::event('user:claude.create')->property(['name' => $connection->name, 'read_only' => $connection->read_only])->log();

        return new JsonResponse(['data' => $this->present($connection) + ['url' => mb_rtrim((string) config('app.url'), '/').'/mcp/'.$token]]);
    }

    public function delete(Request $request, int $id): Response
    {
        $connection = ClaudeConnection::query()->where('user_id', $this->user($request)->id)->findOrFail($id);
        $connection->delete();
        Activity::event('user:claude.delete')->property(['name' => $connection->name])->log();

        return new Response('', 204);
    }

    /** @return array<string, mixed> */
    private function present(ClaudeConnection $connection): array
    {
        return [
            'id' => $connection->id,
            'name' => $connection->name,
            'read_only' => $connection->read_only,
            'last_used_at' => $connection->last_used_at?->toAtomString(),
            'created_at' => $connection->created_at?->toAtomString(),
        ];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
