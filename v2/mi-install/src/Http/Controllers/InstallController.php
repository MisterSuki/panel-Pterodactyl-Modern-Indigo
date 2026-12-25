<?php

declare(strict_types=1);

namespace ModernIndigo\Install\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use ModernIndigo\Install\Services\DatabaseHostCommand;
use ModernIndigo\Install\Services\DatabaseHostInstaller;
use ModernIndigo\Install\Services\NodeCommand;
use ModernIndigo\Install\Services\PanelKey;
use ModernIndigo\Install\Services\WingsInstaller;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Location;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Throwable;

/** The installations of the administration (root administrators only): Wings on a node, a database host. */
class InstallController
{
    private const string HOST = 'regex:/^[A-Za-z0-9.\-:\[\]]+$/';

    public function __construct(private readonly PanelKey $key, private readonly WingsInstaller $wings, private readonly DatabaseHostInstaller $database, private readonly DatabaseHostCommand $command, private readonly NodeCommand $nodeCommand) {}

    public function key(): JsonResponse
    {
        return new JsonResponse(['public_key' => $this->key->publicKey()]);
    }

    public function wings(int $node): JsonResponse
    {
        Node::query()->findOrFail($node);

        return new JsonResponse($this->wings->forNode($node)->status());
    }

    public function startWings(Request $request, int $node): JsonResponse
    {
        $model = Node::query()->findOrFail($node);
        $data = $this->ssh($request);
        $installer = $this->wings->forNode($model);
        $installer->start($request->user(), $data['host'], $data['port'], $data['user'], $data['password'], $request->getSchemeAndHttpHost());
        $this->log('admin:node.install-wings', $model, $data['host']);

        return new JsonResponse($installer->status());
    }

    public function database(): JsonResponse
    {
        return new JsonResponse($this->database->status() + [
            'nodes' => Node::query()->orderBy('name')->get(['id', 'name'])->map(fn (Node $node): array => ['id' => (int) $node->id, 'name' => (string) $node->name])->all(),
        ]);
    }

    public function startDatabase(Request $request): JsonResponse
    {
        $ssh = $this->ssh($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:60'],
            'node_id' => ['nullable', 'integer', 'exists:nodes,id'],
            'db_host' => ['nullable', 'string', 'max:191', self::HOST],
            'db_user' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{2,31}$/'],
        ]);
        $this->database->start([
            'name' => $data['name'],
            'node_id' => isset($data['node_id']) ? (int) $data['node_id'] : null,
            'host' => $ssh['host'],
            'port' => $ssh['port'],
            'user' => $ssh['user'],
            'password' => $ssh['password'],
            'db_host' => trim(trim((string) ($data['db_host'] ?? '')) ?: $ssh['host'], '[]'),
            'db_user' => $data['db_user'],
        ]);
        $this->log('admin:database-host.install', null, $ssh['host']);

        return new JsonResponse($this->database->status());
    }

    /** The command to run as root on the machine of the databases (a token valid one hour). */
    public function databaseCommand(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:60'],
            'node_id' => ['nullable', 'integer', 'exists:nodes,id'],
            'db_host' => ['nullable', 'string', 'max:191', self::HOST],
            'db_user' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{2,31}$/'],
        ]);
        $url = $this->panelUrl($request);

        return new JsonResponse($this->command->create([
            'name' => $data['name'],
            'node_id' => isset($data['node_id']) ? (int) $data['node_id'] : null,
            'db_host' => trim(trim((string) ($data['db_host'] ?? '')), '[]'),
            'db_user' => $data['db_user'],
        ], $url));
    }

    /** The locations a new node can go in. */
    public function nodeOptions(): JsonResponse
    {
        return new JsonResponse([
            'locations' => Location::query()->orderBy('short')->get(['id', 'short', 'long'])
                ->map(fn (Location $location): array => ['id' => (int) $location->id, 'name' => (string) $location->short.($location->long ? ' ('.$location->long.')' : '')])->all(),
        ]);
    }

    /** The command to run as root on the machine of a new node (a token valid one hour). */
    public function nodeCommand(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'regex:/^([\w .-]{1,100})$/'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'fqdn' => ['nullable', 'string', 'max:191', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'ports' => ['nullable', 'string', 'max:191', 'regex:/^[0-9]+(-[0-9]+)?( *, *[0-9]+(-[0-9]+)?)*$/'],
        ]);
        $admin = $request->user();
        abort_unless($admin instanceof User, 403);

        return new JsonResponse($this->nodeCommand->create([
            'name' => $data['name'],
            'location_id' => isset($data['location_id']) ? (int) $data['location_id'] : null,
            'fqdn' => trim((string) ($data['fqdn'] ?? '')),
            'ports' => trim((string) ($data['ports'] ?? '')),
        ], $admin, $this->panelUrl($request)));
    }

    private function panelUrl(Request $request): string
    {
        $url = rtrim((string) config('app.url'), '/');

        return preg_match('#^https?://[A-Za-z0-9._:-]+$#', $url) === 1 ? $url : $request->getSchemeAndHttpHost();
    }

    /** @return array{host: string, port: int, user: string, password: ?string} */
    private function ssh(Request $request): array
    {
        $data = $request->validate([
            'host' => ['required', 'string', 'max:191', self::HOST],
            'port' => ['required', 'integer', 'min:1', 'max:65535'],
            'user' => ['required', 'string', 'max:32', 'regex:/^[a-z_][a-z0-9_.-]*$/'],
            'method' => ['required', 'in:password,key'],
            'password' => ['nullable', 'required_if:method,password', 'string', 'max:500'],
        ]);

        return [
            'host' => trim($data['host'], '[]'),
            'port' => (int) $data['port'],
            'user' => $data['user'],
            'password' => $data['method'] === 'password' ? (string) $data['password'] : null,
        ];
    }

    private function log(string $event, ?Node $node, string $host): void
    {
        try {
            $activity = Activity::event($event)->property('host', $host);
            if ($node !== null) {
                $activity->subject($node);
            }
            $activity->log();
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
