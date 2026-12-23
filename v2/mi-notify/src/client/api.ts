import { http, httpErrorToHuman, toast } from '@pterodactyl/sdk';

export const CLIENT = '/api/client/extensions/mi-notify';
export const ADMIN = '/api/admin/extensions/mi-notify';
export const serverApi = (uuid: string) => `/api/client/servers/${uuid}/extensions/mi-notify`;

export type Kind = 'info' | 'success' | 'warning' | 'danger' | 'maintenance' | 'update';

export interface Notification {
    id: number;
    kind: Kind;
    title: string;
    body: string | null;
    url: string | null;
    everyone: boolean;
    read: boolean;
    created_at: string | null;
}

export interface Bell {
    unread: number;
    data: Notification[];
}

export type AlertKey = 'crash' | 'start' | 'stop' | 'memory' | 'disk' | 'site' | 'bell' | 'dm';

export interface ServerAlerts {
    events: Record<AlertKey, boolean>;
    webhook: boolean;
    discord: boolean;
}

export interface Announcement {
    id: number;
    kind: Kind;
    title: string;
    body: string | null;
    url: string | null;
    public: boolean;
    created_at: string | null;
}

export interface Maintenance {
    id: number;
    title: string;
    body: string | null;
    starts_at: string;
    ends_at: string;
    components: string[];
    state: 'active' | 'upcoming' | 'over';
}

export interface StatusConfig {
    enabled: boolean;
    title: string;
    show_nodes: boolean;
    show_vps: boolean;
}

export interface AdminData {
    announcements: Announcement[];
    maintenances: Maintenance[];
    components: Record<string, string>;
    status: StatusConfig;
    timezone: string;
}

export const keys = {
    bell: ['mi-notify', 'bell'] as const,
    push: ['mi-notify', 'push'] as const,
    alerts: (uuid: string) => ['mi-notify', 'alerts', uuid] as const,
    admin: ['mi-notify', 'admin'] as const,
};

export const getBell = async (): Promise<Bell> => (await http.get<Bell>(`${CLIENT}/notifications`)).data;
export const readBell = async (ids?: number[]): Promise<Bell> => (await http.post<Bell>(`${CLIENT}/notifications/read`, ids ? { ids } : {})).data;
export const hideBell = async (ids?: number[]): Promise<Bell> => (await http.post<Bell>(`${CLIENT}/notifications/hide`, ids ? { ids } : {})).data;
export const getAdmin = async (): Promise<AdminData> => (await http.get<AdminData>(`${ADMIN}/announcements`)).data;

export function errorToast(error: unknown) {
    toast.error(httpErrorToHuman(error));
}

export function when(value: string | null): string {
    if (!value) return '';
    const date = new Date(value);
    const seconds = Math.round((Date.now() - date.getTime()) / 1000);
    if (seconds < 60) return 'just now';
    if (seconds < 3600) return `${Math.floor(seconds / 60)} min ago`;
    if (seconds < 86400) return `${Math.floor(seconds / 3600)} h ago`;
    return date.toLocaleString(undefined, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
}
