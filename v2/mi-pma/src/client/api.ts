import { http } from '@pterodactyl/sdk';

export const serverApi = (uuid: string) => `/api/client/servers/${uuid}/extensions/mi-pma`;
export const ADMIN = '/api/admin/extensions/mi-pma';

export interface PmaDatabases {
    enabled: boolean;
    can_open: boolean;
    databases: { id: number; name: string; username: string; host: string }[];
}

export interface PmaStatus {
    enabled: boolean;
    url: string | null;
    secret_set: boolean;
    command: string;
}

export const getDatabases = async (uuid: string): Promise<PmaDatabases> => (await http.get(`${serverApi(uuid)}/databases`)).data;
export const openLink = async (uuid: string, id: number): Promise<string> => (await http.post(`${serverApi(uuid)}/databases/${id}`)).data.url;
export const getStatus = async (): Promise<PmaStatus> => (await http.get(`${ADMIN}/status`)).data;
