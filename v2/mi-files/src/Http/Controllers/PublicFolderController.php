<?php

declare(strict_types=1);

namespace ModernIndigo\Files\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use ModernIndigo\Files\Models\UserFile;
use ModernIndigo\Files\Models\UserFolderShare;
use ModernIndigo\Files\Services\FileHosting;
use ModernIndigo\Files\Services\FolderTexts;
use Pterodactyl\Models\User;

/**
 * A shared folder (/d/<token>): its files and folders, for anyone with the link. Only what is in the shared folder (and
 * its folders) can be reached.
 */
class PublicFolderController
{
    public function __construct(private readonly FileHosting $hosting) {}

    public function __invoke(Request $request, string $token): View
    {
        $share = preg_match('/^[A-Za-z0-9]{24}$/', $token) === 1 ? UserFolderShare::query()->where('token', $token)->first() : null;
        abort_unless($share instanceof UserFolderShare && $this->hosting->enabled() && $this->hosting->config()['public'], 404);

        // The folder opened, relative to the shared one ("" for the shared folder itself).
        $sub = $this->hosting->cleanFolder((string) $request->query('p', ''));
        $current = $sub === '' ? $share->folder : $share->folder . '/' . $sub;

        $all = UserFile::query()->where('user_id', $share->user_id)
            ->where(fn ($q) => $q->where('folder', $share->folder)->orWhere('folder', 'like', addcslashes($share->folder, '%_\\') . '/%'))
            ->orderBy('name')->get();

        $inside = $all->filter(fn (UserFile $file) => $this->hosting->within((string) $file->folder, $current));
        abort_if($sub !== '' && $inside->isEmpty(), 404);

        if ($sub === '') {
            UserFolderShare::query()->where('id', $share->id)->increment('views');
        }

        // The folders right under the one opened, with what they hold.
        $folders = $inside->filter(fn (UserFile $file) => (string) $file->folder !== $current)
            ->groupBy(fn (UserFile $file) => explode('/', substr((string) $file->folder, strlen($current) + 1))[0])
            ->map(fn ($files, $name) => [
                'name' => (string) $name,
                'path' => ltrim($sub . '/' . $name, '/'),
                'count' => $files->count(),
                'size' => (int) $files->sum('size'),
            ])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        $files = $inside->filter(fn (UserFile $file) => (string) $file->folder === $current)
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn (UserFile $file) => $this->hosting->present($file))->values();

        // The way back: the shared folder, then each folder opened in it.
        $crumbs = [['name' => basename($share->folder), 'path' => '']];
        $walked = '';
        foreach ($sub === '' ? [] : explode('/', $sub) as $part) {
            $walked = ltrim($walked . '/' . $part, '/');
            $crumbs[] = ['name' => $part, 'path' => $walked];
        }

        $viewer = $request->user();

        return view('ext-mi-files::folder', [
            't' => FolderTexts::for($viewer instanceof User ? $viewer->language : null, $request->getPreferredLanguage(['en', 'fr'])),
            'token' => $share->token,
            'owner' => $share->user?->username,
            'crumbs' => $crumbs,
            'folders' => $folders,
            'files' => $files,
            'total' => ['count' => $all->count(), 'size' => (int) $all->sum('size')],
        ]);
    }
}
