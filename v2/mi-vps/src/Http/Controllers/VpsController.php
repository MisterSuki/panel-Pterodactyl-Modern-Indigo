<?php

declare(strict_types=1);

namespace ModernIndigo\Vps\Http\Controllers;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use ModernIndigo\Vps\Models\Vm;
use ModernIndigo\Vps\Models\VmUser;
use ModernIndigo\Vps\Services\Fail;
use ModernIndigo\Vps\Services\MiniVps;
use ModernIndigo\Vps\Services\ProxmoxClient;
use ModernIndigo\Vps\Services\ProxmoxService;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\User;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** The VPS of a person: the list, a VPS with its figures, its power, its console, its history and its sub-users. */
class VpsController
{
    private const int MAX_SUBUSERS = 20;

    public function __construct(private readonly ProxmoxService $proxmox) {}

    public function index(Request $request, MiniVps $mini): JsonResponse
    {
        $user = $this->user($request);
        $vms = Vm::query()->with(['host', 'user'])->accessibleBy($user)->orderBy('name')->limit(100)->get();
        $live = $vms->isEmpty() ? [] : $this->proxmox->live($vms);

        return new JsonResponse([
            'data' => $vms->map(fn (Vm $vm): array => array_merge(
                $this->proxmox->present($vm, $live[$vm->id] ?? null),
                ['owner' => $vm->user_id === $user->id, 'owner_name' => $vm->user->username ?? ''],
            ))->values()->all(),
            'mini' => $mini->of($user),
        ]);
    }

    /** Whether the menu shows "VPS": the person has a VPS or a Mini VPS. */
    public function summary(Request $request, MiniVps $mini): JsonResponse
    {
        $user = $this->user($request);

        return new JsonResponse(['visible' => Vm::query()->accessibleBy($user)->exists() || $mini->of($user) !== []]);
    }

    public function show(Request $request, string $uuid): JsonResponse
    {
        $user = $this->user($request);
        $vm = $this->find($request, $uuid);
        $client = $this->proxmox->client($vm->host);
        $permissions = $vm->permissionsFor($user);
        $access = [
            'owner' => in_array('owner', $permissions, true),
            'permissions' => $permissions,
            // The sub-user line of the person, so they can leave the VPS (null for the owner).
            'subuser_id' => $vm->user_id === $user->id ? null : $vm->subusers()->where('user_id', $user->id)->value('id'),
            'console' => $this->proxmox->consoleAvailable(),
        ];

        if (! $vm->isReady()) {
            return new JsonResponse(['data' => array_merge($this->proxmox->present($vm, null), [
                'error' => $vm->state === 'failed' ? Fail::text('creation_failed') : null,
                'addresses' => $vm->ip ? [$vm->ip->address] : [],
                'os' => null,
                'agent' => false,
                'root_password' => null,
            ], $access)]);
        }

        try {
            $path = '/nodes/'.rawurlencode($vm->node).'/qemu/'.$vm->vmid;
            $answers = $client->many(['status' => $path.'/status/current', 'config' => $path.'/config']);
            foreach ($answers as $answer) {
                if ($answer instanceof DisplayException) {
                    throw $answer;
                }
            }
            $live = (array) $answers['status'];
            $config = (array) $answers['config'];
        } catch (DisplayException $exception) {
            return new JsonResponse(['data' => array_merge($this->proxmox->present($vm, null), [
                'error' => $exception->getMessage(),
                'addresses' => $vm->ip ? [$vm->ip->address] : [],
                'os' => null,
                'agent' => false,
                'root_password' => in_array('password', $permissions, true) ? $this->password($vm) : null,
            ], $access)]);
        }

        $running = $this->proxmox->status($live) === 'running';

        return new JsonResponse(['data' => array_merge($this->proxmox->present($vm, $live), [
            'cores' => (int) ($live['cpus'] ?? 0) ?: (int) ($config['cores'] ?? 1) * (int) ($config['sockets'] ?? 1),
            'error' => null,
            // The page asks often: the addresses (asked to the agent inside the machine) are kept 30 seconds.
            'addresses' => array_values(array_unique(array_merge(
                $vm->ip ? [$vm->ip->address] : [],
                $running && ! empty($config['agent']) ? Cache::remember('mi-vps:addresses:'.$vm->id, 30, fn () => $client->addresses($vm->node, $vm->vmid)) : [],
            ))),
            'root_password' => in_array('password', $permissions, true) ? $this->password($vm) : null,
            'os' => isset($config['ostype']) ? (string) $config['ostype'] : null,
            'agent' => ! empty($config['agent']),
        ], $access)]);
    }

    /** The last hour, day or week of the machine, as kept by Proxmox. */
    public function history(Request $request, string $uuid): JsonResponse
    {
        $vm = $this->find($request, $uuid);
        if (! $vm->isReady()) {
            return new JsonResponse(['data' => []]);
        }
        $range = (string) $request->query('range', 'hour');
        $range = in_array($range, ['hour', 'day', 'week'], true) ? $range : 'hour';
        $rows = $this->proxmox->client($vm->host)->history($vm->node, $vm->vmid, $range);

        $points = [];
        foreach ($rows as $row) {
            if (! isset($row['time'])) {
                continue;
            }
            $points[] = [
                'at' => (int) $row['time'],
                'cpu' => isset($row['cpu']) ? round((float) $row['cpu'] * 100, 2) : null,
                'memory' => isset($row['mem']) ? (int) $row['mem'] : null,
                'net_in' => isset($row['netin']) ? (int) $row['netin'] : null,
                'net_out' => isset($row['netout']) ? (int) $row['netout'] : null,
            ];
        }

        return new JsonResponse(['data' => $points]);
    }

    public function power(Request $request, string $uuid): JsonResponse
    {
        $vm = $this->find($request, $uuid);
        $this->allow($request, $vm, 'power');
        $data = $request->validate(['action' => ['required', 'string', Rule::in(ProxmoxClient::ACTIONS)]]);
        if (! $vm->isReady()) {
            throw Fail::with('not_ready');
        }
        $this->proxmox->client($vm->host)->power($vm->node, $vm->vmid, $data['action']);
        Activity::event('user:vps.power')->property(['name' => $vm->name, 'action' => $data['action']])->log();

        return new JsonResponse([], 204);
    }

    /**
     * Opens the console (noVNC) of the machine. The browser gets the address of the relay of the panel and the VNC
     * password; the token of Proxmox stays on the server.
     */
    public function console(Request $request, string $uuid): JsonResponse
    {
        $vm = $this->find($request, $uuid);
        $this->allow($request, $vm, 'console');
        if (! $vm->isReady()) {
            throw Fail::with('not_ready');
        }
        if (! $this->proxmox->consoleAvailable()) {
            throw Fail::with('console_missing');
        }
        $console = $this->proxmox->openConsole($vm);
        Activity::event('user:vps.console')->property(['name' => $vm->name])->log();

        return new JsonResponse(['data' => ['path' => '/vnc-relay/'.$console['session'], 'password' => $console['password']]]);
    }

    public function users(Request $request, string $uuid): JsonResponse
    {
        $vm = $this->find($request, $uuid);
        $this->allow($request, $vm, 'owner');

        return new JsonResponse(['data' => $vm->subusers()->with('user')->orderBy('id')->get()->map(fn (VmUser $subuser): array => $this->presentSubuser($subuser))->values()->all()]);
    }

    public function addUser(Request $request, string $uuid): JsonResponse
    {
        $vm = $this->find($request, $uuid);
        $this->allow($request, $vm, 'owner');
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:191'],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in(VmUser::PERMISSIONS)],
        ]);
        $user = User::query()->where('email', $data['email'])->first();
        if (! $user instanceof User) {
            throw Fail::with('user_unknown');
        }
        if ($user->id === $vm->user_id) {
            throw Fail::with('user_owner');
        }
        if ($vm->subusers()->where('user_id', $user->id)->exists()) {
            throw Fail::with('user_already');
        }
        if ($vm->subusers()->count() >= self::MAX_SUBUSERS) {
            throw Fail::with('user_limit', ['max' => self::MAX_SUBUSERS]);
        }
        $subuser = $vm->subusers()->create(['user_id' => $user->id, 'permissions' => array_values(array_unique($data['permissions']))]);
        $subuser->setRelation('user', $user);
        Activity::event('user:vps.subuser.create')->property(['name' => $vm->name, 'email' => $user->email])->log();

        return new JsonResponse(['data' => $this->presentSubuser($subuser)]);
    }

    public function updateUser(Request $request, string $uuid, int $id): JsonResponse
    {
        $vm = $this->find($request, $uuid);
        $this->allow($request, $vm, 'owner');
        $data = $request->validate(['permissions' => ['present', 'array'], 'permissions.*' => ['string', Rule::in(VmUser::PERMISSIONS)]]);
        $subuser = $vm->subusers()->with('user')->findOrFail($id);
        $subuser->update(['permissions' => array_values(array_unique($data['permissions']))]);
        Activity::event('user:vps.subuser.update')->property(['name' => $vm->name, 'email' => $subuser->user->email])->log();

        return new JsonResponse(['data' => $this->presentSubuser($subuser)]);
    }

    /** The owner removes a sub-user, or a sub-user leaves the VPS. */
    public function removeUser(Request $request, string $uuid, int $id): JsonResponse
    {
        $user = $this->user($request);
        $vm = $this->find($request, $uuid);
        $subuser = $vm->subusers()->with('user')->findOrFail($id);
        if ($vm->user_id !== $user->id && $subuser->user_id !== $user->id) {
            throw new AccessDeniedHttpException(Fail::text('owner_only'));
        }
        $subuser->delete();
        Activity::event('user:vps.subuser.delete')->property(['name' => $vm->name, 'email' => $subuser->user->email])->log();

        return new JsonResponse([], 204);
    }

    private function allow(Request $request, Vm $vm, string $permission): void
    {
        if (! in_array($permission, $vm->permissionsFor($this->user($request)), true)) {
            throw new AccessDeniedHttpException(Fail::text($permission === 'owner' ? 'owner_only' : 'forbidden'));
        }
    }

    /** @return array<string, mixed> */
    private function presentSubuser(VmUser $subuser): array
    {
        return [
            'id' => $subuser->id,
            'username' => $subuser->user->username,
            'email' => $subuser->user->email,
            'permissions' => array_values(array_intersect(VmUser::PERMISSIONS, (array) $subuser->permissions)),
            'created_at' => $subuser->created_at?->toAtomString(),
        ];
    }

    /** The root password set when the panel created the machine: the one of the first start. */
    private function password(Vm $vm): ?string
    {
        if (! $vm->password) {
            return null;
        }
        try {
            return Crypt::decryptString($vm->password);
        } catch (DecryptException) {
            return null;
        }
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    private function find(Request $request, string $uuid): Vm
    {
        return Vm::query()->with(['host', 'ip'])->where('uuid', $uuid)->accessibleBy($this->user($request))->firstOrFail();
    }
}
