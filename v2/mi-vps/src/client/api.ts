import { http } from '@pterodactyl/sdk';

export const CLIENT = '/api/client/extensions/mi-vps';
export const ADMIN = '/api/admin/extensions/mi-vps';

export type VpsStatus = 'running' | 'stopped' | 'paused' | 'busy' | 'unknown';
export type VpsAction = 'start' | 'shutdown' | 'reboot' | 'stop';
export type VpsState = 'ready' | 'creating' | 'deleting' | 'failed';
export type VpsPermission = 'power' | 'console' | 'password';
export const PERMISSIONS: VpsPermission[] = ['power', 'console', 'password'];

export interface Vps {
    uuid: string;
    name: string;
    state: VpsState;
    status: VpsStatus;
    cpu: number | null;
    cores: number | null;
    memory: number | null;
    max_memory: number | null;
    max_disk: number | null;
    net_in: number | null;
    net_out: number | null;
    uptime: number | null;
    owner?: boolean;
    owner_name?: string;
}

export interface MiniVps {
    uuid: string;
    identifier: string;
    name: string;
    suspended: boolean;
}

export interface VpsDetails extends Vps {
    error: string | null;
    addresses: string[];
    os: string | null;
    agent: boolean;
    root_password: string | null;
    console: boolean;
    permissions: string[];
    subuser_id: number | null;
}

export interface Subuser {
    id: number;
    username: string;
    email: string;
    permissions: VpsPermission[];
    created_at: string | null;
}

export interface Point {
    at: number;
    cpu: number | null;
    memory: number | null;
    net_in: number | null;
    net_out: number | null;
}

export const keys = {
    summary: ['mi-vps', 'summary'] as const,
    list: ['mi-vps', 'list'] as const,
    one: (uuid: string) => ['mi-vps', 'vps', uuid] as const,
    history: (uuid: string, range: string) => ['mi-vps', 'history', uuid, range] as const,
    users: (uuid: string) => ['mi-vps', 'users', uuid] as const,
};

export const getSummary = async (): Promise<{ visible: boolean }> => (await http.get(`${CLIENT}/summary`)).data;
export const getList = async (): Promise<{ data: Vps[]; mini: MiniVps[] }> => (await http.get(`${CLIENT}/vps`)).data;
export const getVps = async (uuid: string): Promise<VpsDetails> => (await http.get(`${CLIENT}/vps/${uuid}`)).data.data;
export const getHistory = async (uuid: string, range: string): Promise<Point[]> => (await http.get(`${CLIENT}/vps/${uuid}/history`, { params: { range } })).data.data;
export const getUsers = async (uuid: string): Promise<Subuser[]> => (await http.get(`${CLIENT}/vps/${uuid}/users`)).data.data;
export const power = (uuid: string, action: VpsAction) => http.post(`${CLIENT}/vps/${uuid}/power`, { action });
export const openConsole = async (uuid: string): Promise<{ path: string; password: string }> => (await http.post(`${CLIENT}/vps/${uuid}/console`)).data.data;
