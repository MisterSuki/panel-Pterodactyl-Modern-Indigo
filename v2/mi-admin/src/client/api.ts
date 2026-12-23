import { http } from '@pterodactyl/sdk';

export const ADMIN = '/api/admin/extensions/mi-admin';

export interface UpdateStatus {
    theme: { installed: string | null; latest: string | null; known: boolean; upToDate: boolean; message: string | null; repoUrl: string; command: string };
    panel: string;
    extensions: { id: string; state: 'missing' | 'off' | 'on' | 'error'; version: string | null; error: string | null }[];
    updater: { available: boolean; pending: boolean; state: 'idle' | 'running' | 'done' | 'failed'; code: number | null; startedAt: number | null; finishedAt: number | null; log: string };
}

export interface Usage {
    allocated: number;
    total: number;
    percent: number | null;
}

export interface Overview {
    counts: {
        servers: { total: number; suspended: number; attention: number };
        users: { total: number; admins: number };
        nodes: { total: number; maintenance: number };
    };
    nodes: { id: number; name: string; maintenance: boolean; servers: number; memory: Usage; disk: Usage }[];
    servers: { id: number; name: string; owner: string | null; node: string | null; status: string | null; created_at: string | null }[];
    users: { id: number; username: string; admin: boolean; created_at: string | null }[];
}

export const keys = { update: ['mi-admin', 'update'] as const, overview: ['mi-admin', 'overview'] as const };

export const getUpdate = async (): Promise<UpdateStatus> => (await http.get<UpdateStatus>(`${ADMIN}/update`)).data;
export const startUpdate = async (): Promise<UpdateStatus> => (await http.post<UpdateStatus>(`${ADMIN}/update`)).data;
export const checkUpdate = async (): Promise<UpdateStatus> => (await http.post<UpdateStatus>(`${ADMIN}/update/check`)).data;
export const getOverview = async (): Promise<Overview> => (await http.get<Overview>(`${ADMIN}/overview`)).data;

/** A result of the quick search of the administration. */
export interface SearchItem {
    id: number;
    title: string;
    subtitle: string;
    badge: string | null;
}
export interface SearchGroup {
    kind: 'servers' | 'users' | 'nodes';
    items: SearchItem[];
}
export const search = async (q: string, signal?: AbortSignal): Promise<SearchGroup[]> =>
    (await http.get(`${ADMIN}/search`, { params: { q }, signal })).data.groups;
