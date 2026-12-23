import { http } from '@pterodactyl/sdk';

export const CLIENT = '/api/client/extensions/mi-assistant';
export const ADMIN = '/api/admin/extensions/mi-assistant';
export const serverApi = (uuid: string) => `/api/client/servers/${uuid}/extensions/mi-assistant`;

export interface Info {
    enabled: boolean;
    remaining: number | null;
    files: boolean;
}

export interface Message {
    role: 'user' | 'assistant';
    content: string;
}

export interface Hunk {
    removed: string;
    added: string;
}

export type ChangeState = 'proposed' | 'applied' | 'reverted' | 'dismissed';

export interface FileChange {
    id: number;
    path: string;
    summary: string;
    state: ChangeState;
    created: boolean;
    hunks: Hunk[];
    created_at: string | null;
    applied_at: string | null;
    reverted_at: string | null;
}

export interface Answer {
    answer: string;
    changes: FileChange[];
    remaining: number | null;
}

export interface ClaudeLink {
    id: number;
    name: string;
    read_only: boolean;
    last_used_at: string | null;
    created_at: string | null;
    url?: string;
}

export interface AdminInfo {
    enabled: boolean;
    has_key: boolean;
    model: string;
    models: string[];
    audience: 'all' | 'staff';
    daily: number;
    claude_links: number;
}

export const keys = {
    info: (uuid: string) => ['mi-assistant', 'info', uuid] as const,
    changes: (uuid: string) => ['mi-assistant', 'changes', uuid] as const,
    claude: ['mi-assistant', 'claude'] as const,
    admin: ['mi-assistant', 'admin'] as const,
};

export const getInfo = async (uuid: string): Promise<Info> => (await http.get(serverApi(uuid))).data;
export const ask = async (uuid: string, messages: Message[]): Promise<Answer> => (await http.post(`${serverApi(uuid)}/ask`, { messages }, { timeout: 180_000 })).data;
export const getChanges = async (uuid: string): Promise<FileChange[]> => (await http.get(`${serverApi(uuid)}/changes`)).data.data;
export const changeAction = async (uuid: string, id: number, action: 'apply' | 'revert' | 'dismiss', force = false): Promise<FileChange> =>
    (await http.post(`${serverApi(uuid)}/changes/${id}/${action}`, action === 'revert' ? { force } : {})).data.data;
export const getLinks = async (): Promise<ClaudeLink[]> => (await http.get(`${CLIENT}/claude`)).data.data;
