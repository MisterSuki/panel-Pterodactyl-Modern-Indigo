import { http } from '@pterodactyl/sdk';

export const ADMIN = '/api/admin/extensions/mi-landing';

export interface Feature {
    icon: string;
    title: string;
    text: string;
}

export interface Question {
    q: string;
    a: string;
}

export interface Content {
    title: string;
    subtitle: string;
    features_title: string;
    games_title: string;
    about_title: string;
    about_text: string;
    offers_title: string;
    faq_title: string;
    footer_text: string;
    features: Feature[];
    faq: Question[];
    show_offers: boolean;
    show_stats: boolean;
}

export interface Page {
    enabled: boolean;
    content: Content;
    icons: string[];
    max_features: number;
    max_faq: number;
    registration: boolean;
    url: string;
}

export const pageKey = ['mi-landing', 'content'] as const;
export const getPage = async (): Promise<Page> => (await http.get(`${ADMIN}/content`)).data;
export const savePage = async (enabled: boolean, content: Content): Promise<Page> => (await http.put(`${ADMIN}/content`, { ...content, enabled })).data;
export const resetPage = async (): Promise<Page> => (await http.delete(`${ADMIN}/content`)).data;
