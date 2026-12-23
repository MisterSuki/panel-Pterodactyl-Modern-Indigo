import { Button, httpErrorToHuman, type SlotComponentProps, type SlotData, useCurrentUser } from '@pterodactyl/sdk';
import { Eye, Maximize, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { ICE_SERVERS, answerScreen, askScreen, endScreen, gathered, getScreenSession, withLineBreaks } from '../api';
import { useT } from '../shared';

type Status = { text: string; kind: 'wait' | 'end' } | null;

/**
 * The window in which a root administrator watches the screen of a person who agreed to share it, as on 1.x. The
 * picture comes straight from the browser of the person (WebRTC); the panel only carries the messages that the two
 * browsers need to find each other.
 */
function Viewer({ user, name, onClose }: { user: number; name: string; onClose: () => void }) {
    const { t } = useT();
    const video = useRef<HTMLVideoElement>(null);
    const [status, setStatus] = useState<Status>({ text: t('screen.asking'), kind: 'wait' });
    const [playing, setPlaying] = useState(false);
    const over = useRef(false);

    useEffect(() => {
        let peer: RTCPeerConnection | null = null;
        let timer = 0;
        const started = Date.now();
        over.current = false;

        // The window stays open with the reason, so that nothing disappears without a word.
        const end = (text: string) => {
            over.current = true;
            window.clearInterval(timer);
            peer?.close();
            peer = null;
            if (video.current) video.current.srcObject = null;
            setPlaying(false);
            setStatus({ text, kind: 'end' });
        };

        const connect = (id: string, offer: string) => {
            const connection = new RTCPeerConnection({ iceServers: ICE_SERVERS });
            peer = connection;
            connection.ontrack = (event) => {
                if (video.current) video.current.srcObject = event.streams[0] ?? null;
                setPlaying(true);
                setStatus(null);
            };
            connection.onconnectionstatechange = () => {
                if (connection.connectionState === 'failed') setStatus({ text: t('screen.failed'), kind: 'end' });
                if (connection.connectionState === 'disconnected') setStatus({ text: t('screen.lost'), kind: 'wait' });
            };
            connection
                .setRemoteDescription({ type: 'offer', sdp: withLineBreaks(offer) })
                .then(() => connection.createAnswer())
                .then((answer) => connection.setLocalDescription(answer))
                .then(() => gathered(connection))
                .then(() => answerScreen(user, id, connection.localDescription?.sdp ?? ''))
                .catch((error) => end(httpErrorToHuman(error)));
        };

        const poll = () => {
            if (over.current) return;
            getScreenSession(user)
                .then((session) => {
                    if (over.current) return;
                    if (!session || session.state === 'stopped') return end(t('screen.stopped'));
                    if (session.state === 'declined') return end(t('screen.declined'));
                    if (session.state === 'requested') {
                        if (Date.now() - started > 125_000) return end(t('screen.no_answer'));
                        return setStatus({ text: t('screen.waiting'), kind: 'wait' });
                    }
                    if (session.state === 'offered' && !peer && session.offer) {
                        setStatus({ text: t('screen.connecting'), kind: 'wait' });
                        return connect(session.id, session.offer);
                    }
                    if (peer && !session.alive && session.state === 'connected') setStatus({ text: t('screen.away'), kind: 'wait' });
                })
                .catch(() => undefined);
        };

        askScreen(user)
            .then(() => {
                if (over.current) return;
                timer = window.setInterval(poll, 1500);
                poll();
            })
            .catch((error) => end(httpErrorToHuman(error)));

        return () => {
            over.current = true;
            window.clearInterval(timer);
            peer?.close();
            endScreen(user).catch(() => undefined);
        };
    }, [user, t]);

    useEffect(() => {
        const key = (event: KeyboardEvent) => {
            if (event.key === 'Escape' && !document.fullscreenElement) onClose();
        };
        document.addEventListener('keydown', key);
        return () => document.removeEventListener('keydown', key);
    }, [onClose]);

    return (
        <div className='msup:fixed msup:inset-0 msup:z-[60] msup:flex msup:items-center msup:justify-center msup:bg-black/70 msup:p-4'>
            <div role='dialog' aria-label={t('screen.title', { name })} className='msup:flex msup:max-h-full msup:w-full msup:max-w-5xl msup:flex-col msup:gap-3 msup:rounded-2xl msup:border msup:border-border msup:bg-card msup:p-4 msup:text-card-foreground msup:shadow-xl'>
                <div className='msup:flex msup:items-center msup:justify-between msup:gap-3'>
                    <h3 className='msup:flex msup:items-center msup:gap-2 msup:font-semibold'>
                        <Eye className='msup:size-4' aria-hidden /> {t('screen.title', { name })}
                    </h3>
                    <div className='msup:flex msup:gap-2'>
                        {playing && (
                            <Button.Text size='small' onClick={() => void video.current?.requestFullscreen?.()}>
                                <Maximize className='msup:mr-1 msup:size-4' aria-hidden /> {t('screen.full')}
                            </Button.Text>
                        )}
                        <Button.Danger size='small' onClick={onClose}>
                            <X className='msup:mr-1 msup:size-4' aria-hidden /> {t('screen.stop')}
                        </Button.Danger>
                    </div>
                </div>
                <div className='msup:relative msup:flex msup:min-h-64 msup:items-center msup:justify-center msup:overflow-hidden msup:rounded-lg msup:bg-black'>
                    <video ref={video} autoPlay playsInline muted className={playing ? 'msup:max-h-[75vh] msup:w-full msup:object-contain' : 'msup:hidden'} />
                    {status && <p className={`msup:p-6 msup:text-center msup:text-sm ${status.kind === 'end' ? 'msup:text-destructive' : 'msup:text-white/80'}`}>{status.text}</p>}
                </div>
                <p className='msup:text-xs msup:text-muted-foreground'>{t('screen.note')}</p>
            </div>
        </div>
    );
}

/** "Watch the screen": the button, and the window once it is pressed. */
export function WatchScreen({ user, name, size = 'small' }: { user: number; name: string; size?: 'xsmall' | 'small' }) {
    const { t } = useT();
    const [open, setOpen] = useState(false);

    return (
        <>
            <Button.Text size={size} onClick={() => setOpen(true)}>
                <Eye className='msup:mr-1 msup:size-4' aria-hidden /> {t('screen.watch')}
            </Button.Text>
            {open && <Viewer user={user} name={name} onClose={() => setOpen(false)} />}
        </>
    );
}

/** On the page of a user in the administration. */
export default function UserScreen({ data }: SlotComponentProps<SlotData<'panel.users.detail.actions'>>) {
    const me = useCurrentUser();
    const attributes = data.resource.attributes;
    if (attributes.uuid === me.uuid) return null;

    return (
        <div className='msup:mb-4'>
            <WatchScreen user={attributes.id} name={attributes.username} />
        </div>
    );
}
