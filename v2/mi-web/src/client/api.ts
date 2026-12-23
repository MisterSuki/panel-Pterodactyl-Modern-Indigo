import { http } from '@pterodactyl/sdk';

export const CLIENT = '/api/client/extensions/mi-web';
export const ADMIN = '/api/admin/extensions/mi-web';
export const serverApi = (uuid: string) => `/api/client/servers/${uuid}/extensions/mi-web`;

export interface DnsRecord {
    type: string;
    name: string;
    content: string;
}

export interface Summary {
    subdomains: boolean;
    mail: boolean;
}

export const summaryKey = ['mi-web', 'summary'] as const;
export const getSummary = async (): Promise<Summary> => (await http.get(`${CLIENT}/summary`)).data;
