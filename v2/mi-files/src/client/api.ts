import { http, httpErrorToHuman, toast } from '@pterodactyl/sdk';

export const CLIENT = '/api/client/extensions/mi-files';
export const ADMIN = '/api/admin/extensions/mi-files';

/** A file the person keeps on the panel, with the link to share it. */
export interface HostedFile {
    uuid: string;
    name: string;
    /** "" for the top, "Holidays/2026" for a folder in a folder. */
    folder: string;
    mime: string;
    kind: 'image' | 'video' | 'audio' | 'other';
    /** The browser shows it (a safe picture, video or sound); other files are downloaded. */
    inline: boolean;
    size: number;
    public: boolean;
    views: number;
    url: string;
    created_at: string | null;
}

export interface FolderShare {
    folder: string;
    url: string;
    views: number;
}

export interface HostingMeta {
    used: number;
    quota: number;
    max_file: number;
    chunk: number;
    media_only: boolean;
    public_allowed: boolean;
    shares: FolderShare[];
    converter: boolean;
}

export interface Conversion {
    id: number;
    name: string;
    format: string;
    state: 'queued' | 'running' | 'done' | 'failed';
    progress: number;
    error: string | null;
    result: string | null;
    created_at: string | null;
}

export const keys = {
    files: ['mi-files', 'files'] as const,
    conversions: ['mi-files', 'conversions'] as const,
    admin: ['mi-files', 'admin'] as const,
};

export const errorToast = (error: unknown) => toast.error(httpErrorToHuman(error));

export const getFiles = (): Promise<{ data: HostedFile[]; meta: HostingMeta }> => http.get(CLIENT).then(({ data }) => data);

export const getConversions = (): Promise<Conversion[]> => http.get(`${CLIENT}/conversions`).then(({ data }) => data.data);

const wait = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

/** Runs a request again when the panel says "too many requests" (a folder of many files), after the time it asks for. */
const patiently = async <T>(request: () => Promise<T>, signal: { cancelled: boolean }): Promise<T> => {
    for (let attempt = 0; ; attempt++) {
        try {
            return await request();
        } catch (error) {
            const response = (error as { response?: { status?: number; headers?: Record<string, string> } }).response;
            if (response?.status !== 429 || attempt >= 20 || signal.cancelled) throw error;
            const after = parseInt(String(response.headers?.['retry-after'] ?? ''), 10);
            await wait(Math.min(60, Math.max(2, Number.isNaN(after) ? 5 : after)) * 1000 + Math.random() * 1000);
        }
    }
};

const binary = { 'Content-Type': 'application/octet-stream' };

/**
 * Sends a file: in one request when it is small, in pieces otherwise (so it can be bigger than the upload limit of the
 * web server), telling how far it is.
 */
export const uploadFile = async (
    file: File,
    folder: string,
    chunk: number,
    onProgress: (sent: number) => void,
    signal: { cancelled: boolean },
): Promise<HostedFile> => {
    if (file.size <= chunk) {
        const { data } = await patiently(
            () =>
                http.post(`${CLIENT}/uploads/direct`, file, {
                    params: { name: file.name, size: file.size, folder },
                    headers: binary,
                    timeout: 0,
                    onUploadProgress: (event) => onProgress(event.loaded || 0),
                }),
            signal,
        );
        onProgress(file.size);
        return data.data;
    }

    const { data: begin } = await patiently(() => http.post(`${CLIENT}/uploads`, { name: file.name, size: file.size, folder }), signal);
    const id: string = begin.data.upload;
    const piece: number = begin.data.chunk;
    try {
        for (let index = 0, offset = 0; offset < file.size; index++, offset += piece) {
            if (signal.cancelled) throw new Error('cancelled');
            const part = file.slice(offset, Math.min(file.size, offset + piece));
            const start = offset;
            await patiently(
                () =>
                    http.post(`${CLIENT}/uploads/${id}`, part, {
                        params: { index },
                        headers: binary,
                        timeout: 0,
                        onUploadProgress: (event) => onProgress(start + (event.loaded || 0)),
                    }),
                signal,
            );
            onProgress(Math.min(file.size, offset + part.size));
        }
        const { data } = await patiently(() => http.post(`${CLIENT}/uploads/${id}/complete`, null, { timeout: 0 }), signal);
        return data.data;
    } catch (error) {
        http.delete(`${CLIENT}/uploads/${id}`).catch(() => undefined);
        throw error;
    }
};

export const updateFile = (uuid: string, values: { name?: string; public?: boolean }): Promise<HostedFile> =>
    http.patch(`${CLIENT}/${uuid}`, values).then(({ data }) => data.data);

export const deleteFile = (uuid: string) => http.delete(`${CLIENT}/${uuid}`);

export const bulk = (action: 'delete' | 'public' | 'private' | 'move', files: string[], folder?: string) =>
    http.post(`${CLIENT}/bulk`, { action, files, folder: folder ?? '' });

export const shareFolder = (folder: string, share: boolean): Promise<FolderShare[]> =>
    http.post(`${CLIENT}/shares`, { folder, share }).then(({ data }) => data.data);

export const convert = (uuid: string, format: string): Promise<Conversion> =>
    http.post(`${CLIENT}/${uuid}/convert`, { format }).then(({ data }) => data.data);

/** The formats a file can be turned into, as the panel decides them ([] when ffmpeg is not there). */
export const targets = (mime: string, converter: boolean): string[] => {
    if (!converter) return [];
    let list: string[] = [];
    if (mime === 'image/svg+xml') list = [];
    else if (mime === 'image/gif') list = ['mp4', 'webm', 'png'];
    else if (mime.startsWith('image/')) list = ['png', 'jpg', 'webp', 'gif'];
    else if (mime.startsWith('video/')) list = ['mp4', 'webm', 'gif', 'mp3'];
    else if (mime.startsWith('audio/')) list = ['mp3', 'ogg', 'wav', 'm4a', 'flac'];
    const same: Record<string, string> = {
        'image/png': 'png',
        'image/jpeg': 'jpg',
        'image/webp': 'webp',
        'image/gif': 'gif',
        'video/mp4': 'mp4',
        'video/webm': 'webm',
        'audio/mpeg': 'mp3',
        'audio/mp3': 'mp3',
        'audio/ogg': 'ogg',
        'audio/wav': 'wav',
        'audio/x-wav': 'wav',
        'audio/mp4': 'm4a',
        'audio/flac': 'flac',
        'audio/x-flac': 'flac',
    };
    return list.filter((format) => format !== same[mime]);
};

/** Whether a folder is the given one or inside it ("A/B" is within "A", "AB" is not). */
export const within = (folder: string, parent: string) => parent === '' || folder === parent || folder.startsWith(`${parent}/`);

export interface AdminFile extends HostedFile {
    id: number;
    owner: string | null;
}

export interface AdminUser {
    id: number;
    username: string;
    email: string;
    used: number;
    files: number;
    quota: number | null;
}

export interface AdminData {
    config: { enabled: boolean; quota_mb: number; types: 'all' | 'media'; public: boolean };
    converter: boolean;
    stats: { count: number; size: number; users: number; free: number | null };
    files: { data: AdminFile[]; page: number; pages: number; total: number };
    users: { data: AdminUser[]; page: number; pages: number };
}

export const getAdmin = (params: { search: string; page: number; users: string; users_page: number }): Promise<AdminData> =>
    http.get(ADMIN, { params }).then(({ data }) => data);
