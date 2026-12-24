import { http } from '@pterodactyl/sdk';

export const CLIENT = '/api/client/extensions/mi-shop';
export const ADMIN = '/api/admin/extensions/mi-shop';
export const STAFF = '/api/client/extensions/mi-shop/staff';

/** The shop pages of the admin are also the "Staff" pages of a role (mi-account): outside /panel they read the staff routes. */
export const shopBase = (): string => (typeof window === 'undefined' || window.location.pathname.startsWith('/panel') ? ADMIN : STAFF);
export const serverApi = (uuid: string) => `/api/client/servers/${uuid}/extensions/mi-shop`;

export type Kind = 'minecraft' | 'fivem' | 'survival' | 'bot' | 'website' | 'linux' | 'game';
export type ResourceKey = 'ram' | 'disk' | 'cpu' | 'database' | 'backup' | 'port';
export type OrderStatus = 'provisioning' | 'active' | 'expired' | 'failed' | 'cancelled';

export interface ShopOffer {
    id: number;
    category_id: number | null;
    name: string;
    description: string | null;
    price_cents: number;
    duration_days: number;
    memory: number;
    disk: number;
    cpu: number;
    databases: number;
    backups: number;
    location: string | null;
    available: boolean;
    stock: number | null;
    game: Kind;
    featured: boolean;
}

export interface ShopOrder {
    id: number;
    name: string;
    status: OrderStatus;
    price_cents: number;
    duration_days: number;
    expires_at: string | null;
    custom: boolean;
    monthly_cents: number;
    server: { identifier: string; name: string } | null;
}

export interface CustomItem {
    key: ResourceKey;
    unit: number;
    min: number;
    max: number;
    default: number;
    price: number;
}

export interface CustomConfig {
    enabled: boolean;
    eggs: { id: number; name: string; variables: { env: string; name: string; description: string }[] }[];
    locations: { id: number; name: string }[];
    items: CustomItem[];
    max_per_user: number;
    owned: number;
}

export interface ShopIndex {
    enabled: boolean;
    currency: string;
    balance_cents: number;
    min_topup_cents: number;
    max_topup_cents: number;
    providers: { code: string; label: string }[];
    custom: CustomConfig;
    categories: { id: number; name: string }[];
    offers: ShopOffer[];
    orders: ShopOrder[];
    invoices: { id: number; period: string; status: 'open' | 'paid' | 'void'; total_cents: number; due_at: string | null; overdue: boolean }[];
    transactions: { id: number; type: string; amount_cents: number; note: string | null; at: string | null }[];
}

export interface ShopServer {
    uuid: string;
    identifier: string;
    status: OrderStatus;
    custom: boolean;
    changeable: boolean;
    expires_at: string | null;
}

export interface ServerResources {
    currency: string;
    balance_cents: number;
    monthly_cents: number;
    custom: boolean;
    items: { key: ResourceKey; unit: number; min: number; max: number; current: number; price_cents: number; billed_from: number }[];
}

export const shopQueryKey = ['mi-shop', 'index'] as const;
export const serversQueryKey = ['mi-shop', 'servers'] as const;

export const getShop = async (): Promise<ShopIndex> => (await http.get(CLIENT)).data;
export const getShopServers = async (): Promise<ShopServer[]> => (await http.get(`${CLIENT}/servers`)).data.servers;
export const getServerResources = async (uuid: string): Promise<ServerResources> => (await http.get(`${serverApi(uuid)}/resources`)).data;
