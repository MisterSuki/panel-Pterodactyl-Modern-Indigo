<?php

declare(strict_types=1);

namespace ModernIndigo\Files\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use ModernIndigo\Files\Models\UserFile;
use ModernIndigo\Files\Services\FileConverter;
use ModernIndigo\Files\Services\FileHosting;
use Pterodactyl\Models\User;

/**
 * The file hosting in the administration: open it, its limits, the space of one user, and the files kept (to remove
 * one that should not be there).
 */
class AdminFilesController
{
    public function __construct(private readonly FileHosting $hosting, private readonly FileConverter $converter) {}

    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $files = UserFile::query()->with('user:id,username,email')
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhereHas('user', fn ($user) => $user->where('username', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%'));
            }))
            ->orderByDesc('id')->paginate(50, ['*'], 'page');

        $people = trim((string) $request->query('users', ''));
        $usage = UserFile::query()->selectRaw('user_id, SUM(size) as used, COUNT(*) as files')->groupBy('user_id');
        $users = User::query()
            ->leftJoinSub($usage, 'fh_usage', 'fh_usage.user_id', '=', 'users.id')
            ->leftJoin('mi_file_limits', 'mi_file_limits.user_id', '=', 'users.id')
            ->select(['users.id', 'users.username', 'users.email', 'mi_file_limits.quota'])
            ->addSelect(DB::raw('COALESCE(fh_usage.used, 0) as used'), DB::raw('COALESCE(fh_usage.files, 0) as files'))
            ->when($people !== '', fn ($query) => $query->where(fn ($q) => $q->where('users.username', 'like', '%'.$people.'%')->orWhere('users.email', 'like', '%'.$people.'%')))
            ->orderByDesc('used')->orderBy('users.username')
            ->paginate(15, ['*'], 'users_page');

        $free = @disk_free_space(storage_path('app'));

        return new JsonResponse([
            'config' => $this->hosting->config(),
            'converter' => $this->converter->available(),
            'stats' => [
                'count' => UserFile::query()->count(),
                'size' => (int) UserFile::query()->sum('size'),
                'users' => UserFile::query()->distinct()->count('user_id'),
                'free' => $free === false ? null : (int) $free,
            ],
            'files' => [
                'data' => collect($files->items())->map(fn (UserFile $file) => array_merge($this->hosting->present($file), [
                    'id' => $file->id,
                    'owner' => $file->user?->username,
                ]))->values(),
                'page' => $files->currentPage(),
                'pages' => $files->lastPage(),
                'total' => $files->total(),
            ],
            'users' => [
                'data' => collect($users->items())->map(fn ($row) => [
                    'id' => (int) $row->id,
                    'username' => (string) $row->username,
                    'email' => (string) $row->email,
                    'used' => (int) $row->used,
                    'files' => (int) $row->files,
                    'quota' => $row->quota === null ? null : (int) $row->quota,
                ])->values(),
                'page' => $users->currentPage(),
                'pages' => $users->lastPage(),
            ],
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'public' => ['required', 'boolean'],
            'types' => ['required', 'in:all,media'],
            'quota_mb' => ['required', 'integer', 'min:1', 'max:1048576'],
        ]);
        $this->hosting->save($data);

        return new JsonResponse($this->hosting->config());
    }

    /** The space of one user: empty for the default one. */
    public function limits(Request $request, int $user): Response
    {
        $data = $request->validate(['quota_mb' => ['nullable', 'integer', 'min:0', 'max:1048576']]);
        $target = User::query()->where('id', $user)->firstOrFail();
        $this->hosting->setQuota($target, isset($data['quota_mb']) ? (int) $data['quota_mb'] * 1048576 : null);

        return response()->noContent();
    }

    public function destroy(int $file): Response
    {
        $this->hosting->delete(UserFile::query()->where('id', $file)->firstOrFail());

        return response()->noContent();
    }
}
