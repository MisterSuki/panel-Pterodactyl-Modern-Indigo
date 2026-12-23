import { http } from '@pterodactyl/sdk';

export const CLIENT = '/api/client/extensions/mi-support';
export const ADMIN = '/api/admin/extensions/mi-support';

export type TicketStatus = 'open' | 'answered' | 'closed';
export type Category = 'general' | 'technical' | 'billing' | 'other';
export type Priority = 'low' | 'normal' | 'high' | 'urgent';

export const CATEGORIES: Category[] = ['general', 'technical', 'billing', 'other'];
export const PRIORITIES: Priority[] = ['low', 'normal', 'high', 'urgent'];
export const STATUSES: TicketStatus[] = ['open', 'answered', 'closed'];

export interface Ticket {
    id: number;
    subject: string;
    category: Category;
    priority: Priority;
    status: TicketStatus;
    server: { id: number; name: string | null; identifier: string | null } | null;
    unread: boolean;
    created_at: string;
    last_message_at: string;
    closed_at: string | null;
}

export interface AdminTicket extends Ticket {
    user: { id: number; username: string } | null;
    assignee: { id: number; username: string } | null;
    email?: string | null;
}

export interface Message {
    id: number;
    body: string;
    staff: boolean;
    internal: boolean;
    author: string;
    avatar: string | null;
    mine: boolean;
    at: string;
}

export interface TicketList {
    tickets: Ticket[];
    servers: { id: number; name: string }[];
    max_body: number;
}

export interface DiscordStatus {
    available: boolean;
    linked: boolean;
    username: string | null;
}

export const keys = {
    list: ['mi-support', 'tickets'] as const,
    unread: ['mi-support', 'unread'] as const,
    discord: ['mi-support', 'discord'] as const,
    admin: ['mi-support', 'admin'] as const,
};

export const getTickets = async (): Promise<TicketList> => (await http.get(`${CLIENT}/tickets`)).data;
export const getUnread = async (): Promise<number> => (await http.get(`${CLIENT}/tickets/unread`)).data.count;
export const getDiscord = async (): Promise<DiscordStatus> => (await http.get(`${CLIENT}/discord`)).data;

/** Downloads a transcript (the API needs the session, so it cannot be a plain link). */
export async function openTranscript(base: string, format: 'txt' | 'html'): Promise<void> {
    const response = await http.get(`${base}/transcript`, { params: format === 'html' ? { format } : {}, responseType: 'blob' });
    const url = URL.createObjectURL(response.data as Blob);
    if (format === 'html') {
        window.open(url, '_blank', 'noopener');
    } else {
        const link = document.createElement('a');
        const match = /filename="([^"]+)"/.exec(String(response.headers['content-disposition'] ?? ''));
        link.href = url;
        link.download = match?.[1] ?? 'transcript.txt';
        link.click();
    }
    window.setTimeout(() => URL.revokeObjectURL(url), 60_000);
}
