<?php

declare(strict_types=1);

namespace ModernIndigo\Vps\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use ModernIndigo\Vps\Models\Host;
use ModernIndigo\Vps\Models\Ip;
use ModernIndigo\Vps\Models\Vm;
use ModernIndigo\Vps\Models\VmUser;
use ModernIndigo\Vps\Services\Fail;
use ModernIndigo\Vps\Services\MiniVps;
use ModernIndigo\Vps\Services\ProxmoxProvisioner;
use ModernIndigo\Vps\Services\ProxmoxService;
use Pterodactyl\Models\User;

/**
 * The Proxmox hosts of the panel: their machines and templates, the public addresses to give, the VPS of the clients
 * (created from a template, or an existing machine given to someone), and the eggs of the Mini VPS. The secret of a
 * token is never sent back to the browser.
 */
class AdminProxmoxController
{
    public function __construct(private readonly ProxmoxService $proxmox, private readonly ProxmoxProvisioner $provisioner) {}

    /** The hosts and what the panel knows of them; their live overview is asked host by host by the page. */
    public function index(MiniVps $mini): JsonResponse
    {
        return new JsonResponse([
            'console' => $this->proxmox->consoleAvailable(),
            'mini_vps' => $mini->eggs()->map(fn ($egg): array => ['id' => $egg->id, 'name' => $egg->name])->values(),
            'hosts' => Host::query()->orderBy('name')->get()->map(fn (Host $host): array => $this->entry($host))->values(),
        ]);
    }

    /** What Proxmox says of a host right now (kept 30 seconds), or why it does not answer. */
    public function overview(Request $request, int $host): JsonResponse
    {
        return new JsonResponse($this->proxmox->overview(Host::query()->findOrFail($host), $request->boolean('fresh')));
    }

    public function store(Request $request): JsonResponse
    {
        return $this->save($request, null);
    }

    public function update(Request $request, int $host): JsonResponse
    {
        return $this->save($request, Host::query()->findOrFail($host));
    }

    public function delete(int $host): JsonResponse
    {
        $model = Host::query()->findOrFail($host);
        VmUser::query()->whereIn('vm_id', $model->vms()->select('id'))->delete();
        $model->vms()->delete();
        $model->delete();

        return new JsonResponse([], 204);
    }

    /** Asks Proxmox for its version, which proves that the address and the token work. */
    public function test(int $host): JsonResponse
    {
        $model = Host::query()->findOrFail($host);
        $version = $this->proxmox->client($model)->version();
        $this->proxmox->overview($model, true);

        return new JsonResponse(['version' => $version]);
    }

    /** Gives an existing machine of the host to someone (found by email or username), who then sees it as a VPS. */
    public function assign(Request $request, int $host): JsonResponse
    {
        $model = Host::query()->findOrFail($host);
        $data = $request->validate([
            'vmid' => ['required', 'integer', 'min:100', 'max:999999999'],
            'user' => ['required', 'string', 'max:191'],
            'name' => ['nullable', 'string', 'max:100'],
        ]);
        $user = $this->findUser($data['user']);
        $machine = collect($this->proxmox->overview($model, true)['vms'])->firstWhere('vmid', (int) $data['vmid']);
        if (! is_array($machine)) {
            throw Fail::with('machine_unknown');
        }

        // Given to someone else: the sub-users of the former owner lose their access.
        $existing = Vm::query()->where('host_id', $model->id)->where('vmid', (int) $data['vmid'])->first();
        if ($existing instanceof Vm && $existing->user_id !== $user->id) {
            $existing->subusers()->delete();
        }
        Vm::query()->updateOrCreate(['host_id' => $model->id, 'vmid' => (int) $data['vmid']], [
            'uuid' => $existing->uuid ?? (string) Str::uuid(),
            'node' => $machine['node'],
            'user_id' => $user->id,
            'name' => mb_trim((string) ($data['name'] ?? '')) ?: ($machine['name'] ?: 'VPS '.$data['vmid']),
        ]);

        return new JsonResponse($this->entry($model));
    }

    /** A new VPS for someone: a copy of a template with the cores, memory, disk and address chosen here. */
    public function create(Request $request, int $host): JsonResponse
    {
        $model = Host::query()->findOrFail($host);
        $data = $request->validate([
            'user' => ['required', 'string', 'max:191'],
            'name' => ['required', 'string', 'max:63'],
            'template' => ['required', 'integer', 'min:100'],
            'cores' => ['required', 'integer', 'min:1', 'max:64'],
            'memory' => ['required', 'integer', 'min:256', 'max:524288'],
            'disk' => ['required', 'integer', 'min:1', 'max:16384'],
            'ip' => ['nullable', 'integer'],
            'ssh_key' => ['nullable', 'string', 'max:4000'],
        ]);
        $this->provisioner->create($model, $this->findUser($data['user']), $data);

        return new JsonResponse($this->entry($model));
    }

    public function retry(int $vm): JsonResponse
    {
        $model = Vm::query()->findOrFail($vm);
        if ($model->state === 'failed') {
            $this->provisioner->retry($model);
        }

        return new JsonResponse($this->entry($model->host));
    }

    /** Deletes the machine on Proxmox with its disks, then takes it out of the panel. */
    public function destroy(int $vm): JsonResponse
    {
        $model = Vm::query()->findOrFail($vm);
        $this->provisioner->delete($model);

        return new JsonResponse($this->entry($model->host));
    }

    /** Takes the VPS back from its user: the machine itself is left untouched on Proxmox. */
    public function unassign(int $vm): JsonResponse
    {
        $model = Vm::query()->findOrFail($vm);
        $host = $model->host;
        Ip::query()->where('vm_id', $model->id)->update(['vm_id' => null]);
        $model->forgetWithSubusers();

        return new JsonResponse($this->entry($host));
    }

    /**
     * Adds public addresses to the host, one per line ("203.0.113.5", "203.0.113.5/32", or followed by the virtual MAC
     * address the host gave for it), with the netmask and the gateway they share.
     */
    public function addIps(Request $request, int $host): JsonResponse
    {
        $model = Host::query()->findOrFail($host);
        $data = $request->validate([
            'addresses' => ['required', 'string', 'max:20000'],
            'cidr' => ['required', 'integer', 'min:1', 'max:32'],
            'gateway' => ['required', 'ipv4'],
        ]);

        $added = 0;
        $skipped = [];
        foreach (preg_split('/\r?\n/', $data['addresses']) ?: [] as $line) {
            $line = mb_trim($line);
            if ($line === '') {
                continue;
            }
            $parts = preg_split('/[\s,;]+/', $line) ?: [];
            [$address, $cidr] = array_pad(explode('/', (string) $parts[0], 2), 2, null);
            $mac = isset($parts[1]) ? mb_strtolower($parts[1]) : null;
            if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
                || ($cidr !== null && (! ctype_digit($cidr) || (int) $cidr < 1 || (int) $cidr > 32))
                || ($mac !== null && preg_match('/^([0-9a-f]{2}:){5}[0-9a-f]{2}$/', $mac) !== 1)
                || Ip::query()->where('address', $address)->exists()) {
                $skipped[] = $line;

                continue;
            }
            Ip::query()->create([
                'host_id' => $model->id,
                'address' => $address,
                'cidr' => $cidr !== null ? (int) $cidr : (int) $data['cidr'],
                'gateway' => $data['gateway'],
                'mac' => $mac,
            ]);
            $added++;
        }

        return new JsonResponse(['added' => $added, 'skipped' => array_slice($skipped, 0, 10)] + $this->entry($model));
    }

    public function deleteIp(int $ip): JsonResponse
    {
        $model = Ip::query()->findOrFail($ip);
        if ($model->vm_id !== null) {
            throw Fail::with('ip_in_use');
        }
        $host = $model->host;
        $model->delete();

        return new JsonResponse($this->entry($host));
    }

    public function installMiniVps(MiniVps $mini): JsonResponse
    {
        return new JsonResponse(['names' => $mini->install()]);
    }

    private function save(Request $request, ?Host $host): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'url' => ['required', 'string', 'max:191'],
            'token_id' => ['required', 'string', 'max:191', 'regex:/^[^@\s]+@[^!\s]+![A-Za-z0-9._-]+$/'],
            'token_secret' => [$host ? 'nullable' : 'required', 'string', 'max:191'],
            'verify_tls' => ['sometimes', 'boolean'],
        ], ['token_id.regex' => Fail::text('token_id')]);
        $data['verify_tls'] = $request->boolean('verify_tls');
        $host = $this->proxmox->saveHost($data, $host);

        // Saved: say at once whether it answers.
        try {
            $version = $this->proxmox->client($host)->version();
            $error = null;
        } catch (\Pterodactyl\Exceptions\DisplayException $exception) {
            $version = null;
            $error = $exception->getMessage();
        }

        return new JsonResponse(['version' => $version, 'error' => $error] + $this->entry($host));
    }

    /** @return array<string, mixed> */
    private function entry(Host $host): array
    {
        $vms = Vm::query()->where('host_id', $host->id)->with(['user:id,username,email', 'ip'])->orderBy('name')->get();

        return [
            'id' => $host->id,
            'name' => $host->name,
            'url' => $host->url,
            'token_id' => $host->token_id,
            'verify_tls' => $host->verify_tls,
            'vms' => $vms->map(fn (Vm $vm): array => [
                'id' => $vm->id,
                'uuid' => $vm->uuid,
                'vmid' => $vm->vmid,
                'node' => $vm->node,
                'name' => $vm->name,
                'state' => $vm->state,
                'error' => $vm->error,
                'user' => $vm->user?->username,
                'email' => $vm->user?->email,
                'ip' => $vm->ip?->address,
            ])->values()->all(),
            'ips' => Ip::query()->where('host_id', $host->id)->with('vm:id,name')->orderBy('address')->get()->map(fn (Ip $ip): array => [
                'id' => $ip->id,
                'address' => $ip->address,
                'cidr' => $ip->cidr,
                'gateway' => $ip->gateway,
                'mac' => $ip->mac,
                'vm' => $ip->vm?->name,
            ])->values()->all(),
        ];
    }

    private function findUser(string $search): User
    {
        $user = User::query()->where('email', $search)->orWhere('username', $search)->first();
        if (! $user instanceof User) {
            throw Fail::with('user_not_found');
        }

        return $user;
    }
}
