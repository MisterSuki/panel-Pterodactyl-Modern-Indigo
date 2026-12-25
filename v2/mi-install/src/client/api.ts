import { http } from '@pterodactyl/sdk';

export const ADMIN = '/api/admin/extensions/mi-install';

export interface TaskStatus {
    state: 'idle' | 'running' | 'done' | 'failed';
    message: string | null;
    log: string;
    host?: string;
    fingerprint?: string;
    host_id?: number;
    nodes?: { id: number; name: string }[];
}

export interface SshForm {
    host: string;
    port: number;
    user: string;
    method: 'password' | 'key';
    password: string;
}

export const getKey = async (): Promise<string> => (await http.get(`${ADMIN}/key`)).data.public_key;
export const getWings = async (node: number): Promise<TaskStatus> => (await http.get(`${ADMIN}/nodes/${node}/wings`)).data;
export const startWings = async (node: number, form: SshForm): Promise<TaskStatus> => (await http.post(`${ADMIN}/nodes/${node}/wings`, form)).data;
export const getDatabaseHost = async (): Promise<TaskStatus> => (await http.get(`${ADMIN}/database-host`)).data;
export const startDatabaseHost = async (form: SshForm & { name: string; node_id: number | null; db_host: string; db_user: string }): Promise<TaskStatus> =>
    (await http.post(`${ADMIN}/database-host`, form)).data;
export const makeDatabaseHostCommand = async (form: { name: string; node_id: number | null; db_host: string; db_user: string }): Promise<{ command: string; expires_at: string }> =>
    (await http.post(`${ADMIN}/database-host/command`, form)).data;
export const getNodeOptions = async (): Promise<{ locations: { id: number; name: string }[] }> => (await http.get(`${ADMIN}/node-command`)).data;
export const makeNodeCommand = async (form: { name: string; location_id: number | null; fqdn: string; ports: string }): Promise<{ command: string; expires_at: string }> =>
    (await http.post(`${ADMIN}/node-command`, form)).data;
