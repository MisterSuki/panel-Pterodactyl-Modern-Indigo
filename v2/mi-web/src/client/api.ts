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
    websites: boolean;
}

/** A website of the person, for the "Websites" page. */
export interface Site {
    uuid: string;
    identifier: string;
    name: string;
    kind: string | null;
    suspended: boolean;
    owner: boolean;
    url: string | null;
    preview: string | null;
}

export const summaryKey = ['mi-web', 'summary'] as const;
export const getSummary = async (): Promise<Summary> => (await http.get(`${CLIENT}/summary`)).data;

export const sitesKey = ['mi-web', 'sites'] as const;
export const getSites = async (): Promise<Site[]> => (await http.get(`${CLIENT}/sites`)).data.data;

/** Where a website answers: its domain (HTTPS first), or its temporary address while it has none. */
export interface SiteAddress {
    url: string | null;
    preview: string | null;
}
export const getSiteAddress = async (uuid: string): Promise<SiteAddress> => {
    const { data } = await http.get(`${serverApi(uuid)}/web`);
    return { url: data.url ?? null, preview: data.preview ?? null };
};
