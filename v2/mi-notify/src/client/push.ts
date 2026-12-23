import { http } from '@pterodactyl/sdk';
import { CLIENT } from './api';

/** Whether this browser can get the notifications of the panel (Web Push needs a secure page and a service worker). */
export function pushSupported(): boolean {
    return typeof window !== 'undefined' && window.isSecureContext && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
}

function keyBytes(base64: string): Uint8Array<ArrayBuffer> {
    const padded = (base64 + '='.repeat((4 - (base64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
    const raw = atob(padded);
    const bytes = new Uint8Array(new ArrayBuffer(raw.length));
    for (let i = 0; i < raw.length; i++) bytes[i] = raw.charCodeAt(i);
    return bytes;
}

async function registration(): Promise<ServiceWorkerRegistration> {
    return navigator.serviceWorker.register('/push/sw.js', { scope: '/' });
}

/** The subscription of this device, when it has one. */
export async function currentSubscription(): Promise<PushSubscription | null> {
    if (!pushSupported()) return null;
    const existing = await navigator.serviceWorker.getRegistration('/');
    return existing ? existing.pushManager.getSubscription() : null;
}

/** Asks the permission, subscribes this device with the key of the panel and tells the panel. */
export async function subscribe(publicKey: string): Promise<void> {
    const permission = await Notification.requestPermission();
    if (permission !== 'granted') throw new Error('denied');
    const worker = await registration();
    await navigator.serviceWorker.ready;
    let subscription = await worker.pushManager.getSubscription();
    // Made with another key of the panel: it cannot get anything any more.
    const current = subscription?.options.applicationServerKey;
    if (subscription && current && btoa(String.fromCharCode(...new Uint8Array(current))) !== btoa(String.fromCharCode(...keyBytes(publicKey)))) {
        await subscription.unsubscribe();
        subscription = null;
    }
    subscription ??= await worker.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(publicKey) });
    await http.post(`${CLIENT}/push`, subscription.toJSON());
}

export async function unsubscribe(): Promise<void> {
    const subscription = await currentSubscription();
    if (!subscription) return;
    await http.post(`${CLIENT}/push/remove`, { endpoint: subscription.endpoint });
    await subscription.unsubscribe();
}
