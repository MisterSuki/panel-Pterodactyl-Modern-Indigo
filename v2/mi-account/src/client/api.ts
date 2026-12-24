import { http, httpErrorToHuman, toast } from '@pterodactyl/sdk';

export const CLIENT = '/api/client/extensions/mi-account';
export const ADMIN = '/api/admin/extensions/mi-account';

export const keys = {
    passkeys: ['mi-account', 'passkeys'] as const,
    appearance: ['mi-account', 'appearance'] as const,
    staffMe: ['mi-account', 'staff', 'me'] as const,
    staffAdmin: ['mi-account', 'staff', 'admin'] as const,
    impersonation: ['mi-account', 'impersonation'] as const,
    online: ['mi-account', 'online'] as const,
    user: (id: number) => ['mi-account', 'user', id] as const,
};

export const errorToast = (error: unknown) => toast.error(passkeyError(error) ?? httpErrorToHuman(error));

// Passkeys (WebAuthn): the panel and the browser exchange binary data as base64url text.
export const toBuffer = (text: string): ArrayBuffer => {
    const b64 = text.replace(/-/g, '+').replace(/_/g, '/');
    const binary = atob(b64 + '='.repeat((4 - (b64.length % 4)) % 4));
    const bytes = new Uint8Array(binary.length);
    for (let i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i);
    return bytes.buffer;
};

export const toText = (buffer: ArrayBuffer | null | undefined): string => {
    if (!buffer) return '';
    const bytes = new Uint8Array(buffer);
    let binary = '';
    for (let i = 0; i < bytes.length; i++) binary += String.fromCharCode(bytes[i]);
    return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
};

/** Whether this browser can use passkeys at all (it also needs HTTPS). */
export const passkeysSupported = (): boolean =>
    typeof window !== 'undefined' && !!window.PublicKeyCredential && !!navigator.credentials && window.isSecureContext;

/** A readable message for what the browser says when the passkey window is closed or refused; null for others. */
export const passkeyError = (error: unknown): string | null => {
    const e = error as { name?: unknown; message?: string; response?: unknown } | null;
    if (!e || typeof e.name !== 'string' || e.response) return null;
    switch (e.name) {
        case 'NotAllowedError':
        case 'AbortError':
            return 'The passkey request was cancelled or took too long.';
        case 'InvalidStateError':
            return 'This device already holds a passkey for your account.';
        case 'SecurityError':
            return 'Passkeys only work on the address of the panel, in HTTPS.';
        case 'NotSupportedError':
            return 'This device cannot make a passkey.';
        case 'Outdated':
            return 'This browser is too old to add a passkey. Update it, or use another one.';
        default:
            return null;
    }
};

/** A name for a new passkey, from the device it is made on. */
export const deviceName = (): string => {
    const ua = navigator.userAgent;
    if (/iPhone/.test(ua)) return 'iPhone';
    if (/iPad/.test(ua)) return 'iPad';
    if (/Macintosh/.test(ua)) return navigator.maxTouchPoints > 1 ? 'iPad' : 'Mac';
    if (/Android/.test(ua)) return 'Android';
    if (/Windows/.test(ua)) return 'Windows Hello';
    if (/CrOS/.test(ua)) return 'Chromebook';
    if (/Linux/.test(ua)) return 'Linux';
    return 'Passkey';
};

const cancelled = () => Object.assign(new Error('cancelled'), { name: 'NotAllowedError' });

export interface LoginData {
    complete: boolean;
    intended?: string;
}

export const loginWithPasskey = async (): Promise<LoginData> => {
    await http.get('/sanctum/csrf-cookie');
    const { data: options } = await http.post('/passkey/options');
    const credential = (await navigator.credentials.get({
        publicKey: {
            challenge: toBuffer(options.challenge),
            rpId: options.rpId,
            timeout: options.timeout,
            userVerification: options.userVerification,
            allowCredentials: [],
        },
    })) as PublicKeyCredential | null;
    if (!credential) throw cancelled();

    const response = credential.response as AuthenticatorAssertionResponse;
    const { data } = await http.post('/passkey/login', {
        id: toText(credential.rawId),
        client_data: toText(response.clientDataJSON),
        authenticator_data: toText(response.authenticatorData),
        signature: toText(response.signature),
        user_handle: response.userHandle ? toText(response.userHandle) : null,
    });
    return data.data;
};

export interface Passkey {
    id: number;
    name: string;
    site: string;
    created_at: string | null;
    last_used_at: string | null;
}

export const getPasskeys = (): Promise<Passkey[]> => http.get(`${CLIENT}/passkeys`).then(({ data }) => data.data);

export const deletePasskey = (id: number): Promise<Passkey[]> => http.delete(`${CLIENT}/passkeys/${id}`).then(({ data }) => data.data);

export const addPasskey = async (name: string): Promise<Passkey[]> => {
    const { data: options } = await http.post(`${CLIENT}/passkeys/options`);
    const credential = (await navigator.credentials.create({
        publicKey: {
            ...options,
            challenge: toBuffer(options.challenge),
            user: { ...options.user, id: toBuffer(options.user.id) },
            excludeCredentials: (options.excludeCredentials || []).map((c: { id: string }) => ({ type: 'public-key', id: toBuffer(c.id) })),
        },
    })) as PublicKeyCredential | null;
    if (!credential) throw cancelled();

    // getPublicKey() gives the key in a standard form, so the panel has nothing to decode. Every recent browser has it.
    const response = credential.response as AuthenticatorAttestationResponse;
    const publicKey = typeof response.getPublicKey === 'function' ? response.getPublicKey() : null;
    if (!publicKey) throw Object.assign(new Error('outdated'), { name: 'Outdated' });

    const { data } = await http.post(`${CLIENT}/passkeys`, {
        name,
        id: toText(credential.rawId),
        client_data: toText(response.clientDataJSON),
        authenticator_data: toText(response.getAuthenticatorData()),
        public_key: toText(publicKey),
        algorithm: response.getPublicKeyAlgorithm(),
        transports: typeof response.getTransports === 'function' ? response.getTransports() : [],
    });
    return data.data;
};

export interface RegisterValues {
    username: string;
    email: string;
    name_first: string;
    name_last: string;
    password: string;
    password_confirmation: string;
}

export const register = async (values: RegisterValues, captcha: string | null): Promise<LoginData> => {
    await http.get('/sanctum/csrf-cookie');
    const { data } = await http.post('/register', { ...values, ...(captcha ? { 'g-recaptcha-response': captcha } : {}) });
    return data.data;
};

interface Grecaptcha {
    ready: (callback: () => void) => void;
    render: (element: HTMLElement, options: Record<string, unknown>) => number;
    execute: (widget: number) => void;
    reset: (widget: number) => void;
}

let script: Promise<Grecaptcha> | null = null;

/** The token of the invisible reCAPTCHA the panel asks for, when it has one switched on. */
export const captchaToken = (siteKey: string): Promise<string> => {
    script ??= new Promise<Grecaptcha>((resolve, reject) => {
        const tag = document.createElement('script');
        tag.src = 'https://www.google.com/recaptcha/api.js?render=explicit';
        tag.async = true;
        tag.onload = () => {
            const g = (window as unknown as { grecaptcha?: Grecaptcha }).grecaptcha;
            if (g) g.ready(() => resolve(g));
            else reject(new Error('reCAPTCHA'));
        };
        tag.onerror = () => reject(new Error('reCAPTCHA'));
        document.head.appendChild(tag);
    });
    return script.then(
        (g) =>
            new Promise<string>((resolve, reject) => {
                const holder = document.createElement('div');
                document.body.appendChild(holder);
                const done = (value: string | null) => {
                    holder.remove();
                    value ? resolve(value) : reject(new Error('Captcha verification failed, please try again.'));
                };
                const widget = g.render(holder, { sitekey: siteKey, size: 'invisible', callback: (token: string) => done(token), 'error-callback': () => done(null) });
                g.execute(widget);
            }),
    );
};

export interface Impersonation {
    active: boolean;
    admin: string | null;
}

export const getImpersonation = (): Promise<Impersonation> => http.get(`${CLIENT}/impersonation`).then(({ data }) => data);

export const stopImpersonation = (): Promise<string> => http.post(`${CLIENT}/impersonation/stop`).then(({ data }) => data.redirect);

export const startImpersonation = (user: number): Promise<string> => http.post(`${ADMIN}/users/${user}/impersonate`).then(({ data }) => data.redirect);

export const ping = (path: string) => http.post(`${CLIENT}/presence`, { path });

export interface OnlinePerson {
    id: number;
    username: string;
    email: string;
    admin: boolean;
    avatar: string | null;
    page: string | null;
    server: string | null;
    server_uuid: string | null;
    seconds: number;
}

export interface UserPresence {
    online: boolean;
    page: string | null;
    server: string | null;
    server_uuid: string | null;
    seconds: number | null;
}

export const getOnline = (): Promise<OnlinePerson[]> => http.get(`${ADMIN}/presence`).then(({ data }) => data.data);

export const getUserPresence = (id: number): Promise<UserPresence> => http.get(`${ADMIN}/users/${id}/presence`).then(({ data }) => data);

const PAGES: Record<string, string> = {
    dashboard: 'Server list',
    account: 'Account',
    support: 'Support',
    shop: 'Shop',
    vps: 'VPS',
    console: 'Console',
    databases: 'Databases',
    schedules: 'Schedules',
    users: 'Users',
    backups: 'Backups',
    network: 'Network',
    startup: 'Startup',
    settings: 'Settings',
    activity: 'Activity',
    alerts: 'Alerts',
    web: 'Website',
    server: 'Server',
    admin: 'Administration',
    panel: 'Panel',
};

/** The page someone is on, in words: "files" is "My files" outside of a server. */
export const pageName = (page: string | null, server: string | null): string =>
    page === 'files' ? (server ? 'Files' : 'My files') : (PAGES[page ?? ''] ?? 'Panel');

export const ago = (seconds: number): string => (seconds < 60 ? `${seconds} s` : `${Math.floor(seconds / 60)} min`);

// The look each person chooses for themselves; the theme listens for APPEARANCE_EVENT to show it at once.
export interface Appearance {
    accent: string;
    mode: string;
    gradient: string;
    effect: string;
    motion: boolean;
}

export const APPEARANCE_EVENT = 'mi:appearance';

export const getAppearance = async (): Promise<Appearance> => (await http.get(`${CLIENT}/appearance`)).data.appearance;
export const saveAppearance = async (values: Partial<Appearance>): Promise<Appearance> => (await http.put(`${CLIENT}/appearance`, values)).data.appearance;

// The staff roles: what a role lets someone do, in the parts of the theme the staff works in.
export interface StaffMe {
    root: boolean;
    role: string | null;
    permissions: string[];
}

export interface StaffRole {
    id: number;
    name: string;
    description: string | null;
    permissions: string[];
    members: number;
}

export interface StaffMember {
    id: number;
    username: string;
    email: string;
    role_id: number;
}

export interface StaffAdmin {
    catalog: Record<string, Record<string, string>>;
    roles: StaffRole[];
    members: StaffMember[];
}

export const getStaffMe = async (): Promise<StaffMe> => (await http.get(`${CLIENT}/staff`)).data;
export const getStaffAdmin = async (): Promise<StaffAdmin> => (await http.get(`${ADMIN}/staff`)).data;
export const saveStaffRole = async (role: { id?: number; name: string; description: string | null; permissions: string[] }): Promise<void> => {
    if (role.id) await http.put(`${ADMIN}/staff/roles/${role.id}`, role);
    else await http.post(`${ADMIN}/staff/roles`, role);
};
export const deleteStaffRole = async (id: number): Promise<void> => void (await http.delete(`${ADMIN}/staff/roles/${id}`));
export const addStaffMember = async (user: string, roleId: number): Promise<void> => void (await http.post(`${ADMIN}/staff/members`, { user, role_id: roleId }));
export const removeStaffMember = async (id: number): Promise<void> => void (await http.delete(`${ADMIN}/staff/members/${id}`));
