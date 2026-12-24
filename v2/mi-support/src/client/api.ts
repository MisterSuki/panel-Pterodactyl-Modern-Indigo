import { http } from '@pterodactyl/sdk';

export const CLIENT = '/api/client/extensions/mi-support';
export const ADMIN = '/api/admin/extensions/mi-support';
export const STAFF = '/api/client/extensions/mi-support/staff';

/** Admin > Tickets is also the "Staff" page of a role (mi-account): outside the admin area it reads the staff routes. */
export const inAdmin = (): boolean => typeof window === 'undefined' || window.location.pathname.startsWith('/panel');
export const ticketsBase = (): string => (inAdmin() ? ADMIN : STAFF);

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

// Screen sharing with the support, as on 1.x.
export interface ScreenRequest {
    id: string;
    state: 'requested' | 'offered' | 'connected' | 'declined' | 'stopped';
    admin: string;
    answer: string | null;
}

export interface ScreenSession {
    id: string;
    state: ScreenRequest['state'];
    offer: string | null;
    alive: boolean;
}

export const getScreenRequest = async (): Promise<ScreenRequest | null> => (await http.get(`${CLIENT}/screen`)).data.data;
export const offerScreen = async (sdp: string): Promise<void> => void (await http.post(`${CLIENT}/screen/offer`, { sdp }));
export const declineScreen = async (): Promise<void> => void (await http.post(`${CLIENT}/screen/decline`));
export const stopScreen = async (): Promise<void> => void (await http.delete(`${CLIENT}/screen`));

export const askScreen = async (user: number): Promise<ScreenSession | null> => (await http.post(`${ADMIN}/screen/${user}`)).data.data;
export const getScreenSession = async (user: number): Promise<ScreenSession | null> => (await http.get(`${ADMIN}/screen/${user}`)).data.data;
export const answerScreen = async (user: number, id: string, sdp: string): Promise<void> => void (await http.post(`${ADMIN}/screen/${user}/answer`, { id, sdp }));
export const endScreen = async (user: number): Promise<void> => void (await http.delete(`${ADMIN}/screen/${user}`));

export const ICE_SERVERS: RTCIceServer[] = [{ urls: 'stun:stun.l.google.com:19302' }];

/** Every line of a description ends with a line break, the last one too. */
export const withLineBreaks = (sdp: string): string => sdp.replace(/\r?\n/g, '\r\n').replace(/(\r\n)*$/, '\r\n');

/** Waits until the browser found all the ways to reach it, so that one message carries everything. */
export const gathered = (peer: RTCPeerConnection): Promise<void> =>
    new Promise((resolve) => {
        if (peer.iceGatheringState === 'complete') {
            resolve();
            return;
        }
        const done = () => {
            if (peer.iceGatheringState === 'complete') {
                peer.removeEventListener('icegatheringstatechange', done);
                resolve();
            }
        };
        peer.addEventListener('icegatheringstatechange', done);
        window.setTimeout(resolve, 4000);
    });
