import { Button, httpErrorToHuman } from '@pterodactyl/sdk';
import { Monitor, Square } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { ICE_SERVERS, declineScreen, gathered, getScreenRequest, offerScreen, stopScreen, withLineBreaks, type ScreenRequest } from '../api';
import { useT } from '../shared';

// How often the page asks whether somebody wants to see the screen. In every open tab: 10 s is enough to see that the
// staff asks, and stays light for the rate limit of the panel.
const POLL_MS = 10_000;

// What is being shared lives outside of the component: going from one page to another must not end the sharing.
const shared: { peer: RTCPeerConnection | null; stream: MediaStream | null; answered: string; starting: boolean; live: boolean } = {
    peer: null,
    stream: null,
    answered: '',
    starting: false,
    live: false,
};
const listeners = new Set<() => void>();
const notify = () => listeners.forEach((listener) => listener());

const release = () => {
    shared.stream?.getTracks().forEach((track) => track.stop());
    shared.stream = null;
    shared.peer?.close();
    shared.peer = null;
    shared.answered = '';
    shared.live = false;
    notify();
};

const stopSharing = () => {
    release();
    stopScreen().catch(() => undefined);
};

/**
 * Somebody of the staff asks to see the screen to help. Nothing is shared unless the person says yes here and then
 * picks, in their own browser, what to share; a banner says it is shared, with a button to stop. In the top bar of
 * every page, as on 1.x.
 */
export default function ScreenShare() {
    const { t } = useT();
    const [session, setSession] = useState<ScreenRequest | null>(null);
    const [, redraw] = useState(0);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        const listener = () => redraw((count) => count + 1);
        listeners.add(listener);
        return () => {
            listeners.delete(listener);
        };
    }, []);

    const stop = useCallback(() => {
        setSession(null);
        stopSharing();
    }, []);

    useEffect(() => {
        let alive = true;
        const tick = () => {
            if (document.hidden && !shared.peer) return;
            getScreenRequest()
                .then((next) => {
                    if (!alive) return;
                    setSession(next);
                    if (!next || next.state === 'stopped' || next.state === 'declined') {
                        // The staff member stopped, or the request went out of date.
                        if (shared.peer) release();
                        return;
                    }
                    if (next.state !== 'requested' && !shared.peer && !shared.starting) {
                        // A session started before this page was opened cannot be picked up again.
                        stopScreen().catch(() => undefined);
                        return;
                    }
                    if (next.answer && shared.peer && next.answer !== shared.answered) {
                        shared.answered = next.answer;
                        shared.peer.setRemoteDescription({ type: 'answer', sdp: withLineBreaks(next.answer) }).catch(() => stop());
                    }
                })
                .catch(() => undefined);
        };

        tick();
        const timer = window.setInterval(tick, POLL_MS);
        document.addEventListener('visibilitychange', tick);
        return () => {
            alive = false;
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', tick);
        };
    }, [stop]);

    const decline = () => {
        setError('');
        setSession(null);
        declineScreen().catch(() => undefined);
    };

    const accept = async () => {
        if (busy) return;
        setBusy(true);
        shared.starting = true;
        setError('');
        try {
            if (!navigator.mediaDevices?.getDisplayMedia) throw new Error(t('screen.no_browser'));
            // The browser now asks what to share; a refusal there is a refusal of the request.
            const media = await navigator.mediaDevices.getDisplayMedia({ video: true, audio: false });
            shared.stream = media;
            const connection = new RTCPeerConnection({ iceServers: ICE_SERVERS });
            shared.peer = connection;
            media.getTracks().forEach((track) => {
                connection.addTrack(track, media);
                // The button of the browser to stop sharing.
                track.addEventListener('ended', stopSharing);
            });
            await connection.setLocalDescription(await connection.createOffer());
            await gathered(connection);
            await offerScreen(connection.localDescription?.sdp ?? '');
            shared.live = true;
            notify();
        } catch (e) {
            release();
            declineScreen().catch(() => undefined);
            setSession(null);
            if (e instanceof Error && e.name !== 'NotAllowedError' && e.name !== 'AbortError') {
                setError(e.message === t('screen.no_browser') ? e.message : httpErrorToHuman(e));
            }
        } finally {
            shared.starting = false;
            setBusy(false);
        }
    };

    const sharing = shared.live;
    const asking = session?.state === 'requested' && !sharing;

    return (
        <>
            {(asking || error) && (
                <div className='msup:fixed msup:inset-0 msup:z-[60] msup:flex msup:items-center msup:justify-center msup:bg-black/60 msup:p-4'>
                    <div role='dialog' aria-label={t('screen.ask_title')} className='msup:w-full msup:max-w-md msup:rounded-2xl msup:border msup:border-border msup:bg-card msup:p-6 msup:text-center msup:text-card-foreground msup:shadow-xl'>
                        <div className='msup:mx-auto msup:mb-4 msup:flex msup:size-14 msup:items-center msup:justify-center msup:rounded-full msup:bg-primary/15 msup:text-primary'>
                            <Monitor className='msup:size-7' aria-hidden />
                        </div>
                        <h2 className='msup:text-lg msup:font-semibold'>{t('screen.ask_title')}</h2>
                        {asking && <p className='msup:mt-2 msup:text-sm msup:text-muted-foreground'>{t('screen.ask_text', { name: session?.admin ?? '' })}</p>}
                        {error && <p className='msup:mt-3 msup:text-sm msup:text-destructive'>{error}</p>}
                        <div className='msup:mt-5 msup:flex msup:justify-center msup:gap-3'>
                            {asking ? (
                                <>
                                    <Button.Text onClick={decline} disabled={busy}>
                                        {t('screen.decline')}
                                    </Button.Text>
                                    <Button onClick={() => void accept()} disabled={busy} isLoading={busy}>
                                        {t('screen.accept')}
                                    </Button>
                                </>
                            ) : (
                                <Button.Text onClick={() => setError('')}>OK</Button.Text>
                            )}
                        </div>
                    </div>
                </div>
            )}
            {sharing && (
                <div className='msup:fixed msup:left-1/2 msup:top-3 msup:z-[60] msup:flex msup:-translate-x-1/2 msup:items-center msup:gap-3 msup:rounded-full msup:border msup:border-destructive/40 msup:bg-card msup:py-1.5 msup:pl-4 msup:pr-2 msup:text-sm msup:text-card-foreground msup:shadow-xl'>
                    <span className='msup:size-2.5 msup:animate-pulse msup:rounded-full msup:bg-destructive' />
                    <span>{t('screen.shared_with', { name: session?.admin ?? 'support' })}</span>
                    <button type='button' onClick={stop} className='msup:flex msup:items-center msup:gap-1.5 msup:rounded-full msup:bg-destructive msup:px-3 msup:py-1 msup:text-xs msup:font-semibold msup:text-white'>
                        <Square className='msup:size-3' aria-hidden />
                        {t('screen.stop')}
                    </button>
                </div>
            )}
        </>
    );
}
