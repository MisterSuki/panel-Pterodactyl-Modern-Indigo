<?php

declare(strict_types=1);

namespace ModernIndigo\Files\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use ModernIndigo\Files\Models\UserFile;
use ModernIndigo\Files\Services\FileConverter;
use ModernIndigo\Files\Services\FileHosting;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\User;

/**
 * The files of the person who is signed in: the list and the space used, sending a file in pieces, renaming it,
 * sharing it or not, deleting it. Nobody sees the files of anyone else here.
 */
class ClientFilesController
{
    public function __construct(private readonly FileHosting $hosting, private readonly FileConverter $converter) {}

    public function index(Request $request): JsonResponse
    {
        $this->open();
        $user = $this->user($request);
        $config = $this->hosting->config();

        return new JsonResponse([
            'data' => UserFile::query()->where('user_id', $user->id)->orderByDesc('id')->limit(1000)->get()
                ->map(fn (UserFile $file) => $this->hosting->present($file))->all(),
            'meta' => [
                'used' => $this->hosting->used($user),
                'quota' => $this->hosting->quota($user),
                'max_file' => $this->hosting->maxFile($user),
                'chunk' => FileHosting::CHUNK,
                'media_only' => $config['types'] === 'media',
                'public_allowed' => $config['public'],
                'shares' => $this->hosting->shares($user),
                'converter' => $this->converter->available(),
            ],
        ]);
    }

    public function begin(Request $request): JsonResponse
    {
        $this->open();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'size' => ['required', 'integer', 'min:1'],
            'folder' => ['nullable', 'string', 'max:500'],
        ]);

        return new JsonResponse(['data' => [
            'upload' => $this->hosting->begin($this->user($request), $data['name'], (int) $data['size'], (string) ($data['folder'] ?? '')),
            'chunk' => FileHosting::CHUNK,
        ]]);
    }

    /**
     * A file no bigger than one piece, sent in a single request (the name, size and folder in the address, the file in
     * the body): a folder of many small files does not need three requests per file.
     */
    public function direct(Request $request): JsonResponse
    {
        $this->open();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'size' => ['required', 'integer', 'min:1', 'max:'.FileHosting::CHUNK],
            'folder' => ['nullable', 'string', 'max:500'],
        ]);
        $user = $this->user($request);
        $id = $this->hosting->begin($user, $data['name'], (int) $data['size'], (string) ($data['folder'] ?? ''));
        try {
            $this->hosting->chunk($user, $id, 0, $request->getContent(true));

            return new JsonResponse(['data' => $this->hosting->present($this->hosting->complete($user, $id))]);
        } catch (\Throwable $exception) {
            $this->hosting->cancel($user, $id);
            throw $exception;
        }
    }

    public function chunk(Request $request, string $upload): Response
    {
        $this->open();
        $index = (int) $request->query('index', '-1');
        $this->hosting->chunk($this->user($request), $upload, $index, $request->getContent(true));

        return response()->noContent();
    }

    public function complete(Request $request, string $upload): JsonResponse
    {
        $this->open();

        return new JsonResponse(['data' => $this->hosting->present($this->hosting->complete($this->user($request), $upload))]);
    }

    public function cancel(Request $request, string $upload): Response
    {
        $this->hosting->cancel($this->user($request), $upload);

        return response()->noContent();
    }

    public function update(Request $request, string $uuid): JsonResponse
    {
        $file = $this->find($request, $uuid);
        $data = $request->validate(['name' => ['sometimes', 'string', 'max:255'], 'public' => ['sometimes', 'boolean']]);
        if (array_key_exists('name', $data)) {
            $file->name = $this->hosting->cleanName($data['name']);
        }
        if (array_key_exists('public', $data)) {
            if ($data['public'] && ! $this->hosting->config()['public']) {
                throw new DisplayException('Public links are turned off by the administration.');
            }
            $file->public = (bool) $data['public'];
        }
        $file->save();

        return new JsonResponse(['data' => $this->hosting->present($file)]);
    }

    /**
     * The same change on several files at once: delete them, share them or not, move them to a folder.
     */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:delete,public,private,move'],
            'files' => ['required', 'array', 'min:1', 'max:1000'],
            'files.*' => ['string', 'uuid'],
            'folder' => ['nullable', 'string', 'max:500'],
        ]);
        $user = $this->user($request);
        $files = UserFile::query()->where('user_id', $user->id)->whereIn('uuid', $data['files'])->get();

        if ($data['action'] === 'delete') {
            $files->each(fn (UserFile $file) => $this->hosting->delete($file));
        } elseif ($data['action'] === 'move') {
            $this->hosting->move($user, $files->pluck('uuid')->all(), (string) ($data['folder'] ?? ''));
        } else {
            if ($data['action'] === 'public' && ! $this->hosting->config()['public']) {
                throw new DisplayException('Public links are turned off by the administration.');
            }
            UserFile::query()->whereIn('id', $files->pluck('id'))->update(['public' => $data['action'] === 'public']);
        }

        return new JsonResponse(['data' => ['count' => $files->count()]]);
    }

    /**
     * Shares a folder (and its folders) with a public link, or stops sharing it.
     */
    public function share(Request $request): JsonResponse
    {
        $this->open();
        $data = $request->validate(['folder' => ['required', 'string', 'max:500'], 'share' => ['required', 'boolean']]);
        $user = $this->user($request);
        if ($data['share']) {
            $this->hosting->shareFolder($user, $data['folder']);
        } else {
            $this->hosting->unshareFolder($user, $data['folder']);
        }

        return new JsonResponse(['data' => $this->hosting->shares($user)]);
    }

    /**
     * Converts a file into another format (in the background); the new file appears next to it.
     */
    public function convert(Request $request, string $uuid): JsonResponse
    {
        $this->open();
        $data = $request->validate(['format' => ['required', 'string', 'in:'.implode(',', array_keys(FileConverter::FORMATS))]]);
        $conversion = $this->converter->start($this->user($request), $this->find($request, $uuid), $data['format']);

        return new JsonResponse(['data' => $this->converter->present($conversion)]);
    }

    /**
     * The conversions of the last day, to follow them.
     */
    public function conversions(Request $request): JsonResponse
    {
        $this->open();

        return new JsonResponse(['data' => $this->converter->recent($this->user($request))]);
    }

    public function delete(Request $request, string $uuid): Response
    {
        $this->hosting->delete($this->find($request, $uuid));

        return response()->noContent();
    }

    private function find(Request $request, string $uuid): UserFile
    {
        return UserFile::query()->where('uuid', $uuid)->where('user_id', $this->user($request)->id)->firstOrFail();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    private function open(): void
    {
        if (! $this->hosting->enabled()) {
            throw new DisplayException('The file hosting is not open.');
        }
    }
}
