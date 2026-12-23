import { Button, PanelLink, httpErrorToHuman } from '@pterodactyl/sdk';
import { ExternalLink, Expand, Keyboard, Plug, Power, RotateCw } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { openConsole } from './api';
import { defaultLayout, LAYOUTS, saveLayout, strokeFor, type Layout } from './keyboardLayouts';
import { useT } from './shared';

// noVNC, the VNC client of Proxmox itself, loaded from its published files when the console opens (only then).
const NOVNC = 'https://cdn.jsdelivr.net/npm/@novnc/novnc@1.4.0/core/rfb.js';

type State = 'off' | 'connecting' | 'connected' | 'closed' | 'error';
type Zoom = 'fit' | number;
const ZOOMS: Zoom[] = ['fit', 1, 1.25, 1.5, 2];
const ZOOM_KEY = 'mi-vps:zoom';

const savedZoom = (): Zoom => {
    try {
        const value = window.localStorage.getItem(ZOOM_KEY);
        const number = value ? parseFloat(value) : NaN;
        return ZOOMS.includes(number) ? number : 'fit';
    } catch {
        return 'fit';
    }
};

// The keysym of a character, for typing a text into the machine (Latin-1 as it is, the rest as Unicode).
const keysym = (char: string): number => {
    const code = char.codePointAt(0) || 0;
    return code < 0x100 ? code : 0x01000000 | code;
};

const tool =
    'mvps:inline-flex mvps:h-7 mvps:items-center mvps:gap-1.5 mvps:rounded-md mvps:px-2 mvps:text-xs mvps:text-muted-foreground hover:mvps:bg-accent hover:mvps:text-foreground disabled:mvps:cursor-not-allowed disabled:mvps:opacity-40';

interface Props {
    uuid: string;
    /** False while the machine is off: nothing is opened, the screen says so. */
    active: boolean;
    height: string;
    /** On the page of the VPS: the keyboard is only taken once the screen is clicked, and a link opens it large. */
    embedded?: boolean;
}

/** The screen of a VPS in the browser (noVNC), through the console relay of the panel. */
export default function Screen({ uuid, active, height, embedded }: Props) {
    const { t } = useT();
    const screen = useRef<HTMLDivElement>(null);
    const frame = useRef<HTMLDivElement>(null);
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    const rfb = useRef<any>(null);
    const failures = useRef(0);
    const [state, setState] = useState<State>(active ? 'connecting' : 'off');
    const [message, setMessage] = useState<string | null>(null);
    const [attempt, setAttempt] = useState(0);
    const [typing, setTyping] = useState(false);
    const [layout, setLayout] = useState<Layout>(defaultLayout);
    const [full, setFull] = useState(false);
    const [text, setText] = useState('');
    const [zoom, setZoom] = useState<Zoom>(savedZoom);
    const zoomRef = useRef<Zoom>(zoom);

    useEffect(() => {
        const changed = () => {
            setFull(!!frame.current && document.fullscreenElement === frame.current);
            window.requestAnimationFrame(() => window.dispatchEvent(new Event('resize')));
            window.setTimeout(() => window.dispatchEvent(new Event('resize')), 250);
        };
        document.addEventListener('fullscreenchange', changed);
        return () => document.removeEventListener('fullscreenchange', changed);
    }, []);

    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    const applyZoom = (client: any) => {
        if (!client) return;
        client.scaleViewport = zoomRef.current === 'fit';
        if (zoomRef.current !== 'fit' && client._display) {
            client._display.scale = zoomRef.current;
        }
    };

    useEffect(() => {
        zoomRef.current = zoom;
        try {
            window.localStorage.setItem(ZOOM_KEY, String(zoom));
        } catch {
            // Not kept: the default comes back next time.
        }
        applyZoom(rfb.current);
    }, [zoom]);

    useEffect(() => {
        if (!active) {
            setState('off');
            setMessage(null);
            return;
        }
        let cancelled = false;
        let retry: number | undefined;
        setState('connecting');
        setMessage(null);

        // Tries again by itself a few times (the machine restarting, a short cut of the network), then waits for a click.
        const again = (seconds: number) => {
            if (failures.current >= 3) return;
            failures.current += 1;
            retry = window.setTimeout(() => setAttempt((value) => value + 1), seconds * 1000);
        };

        Promise.all([openConsole(uuid), import(/* @vite-ignore */ NOVNC)])
            .then(([session, module]) => {
                if (cancelled || !screen.current) return;
                const RFB = module.default;
                const url = `${window.location.protocol === 'https:' ? 'wss' : 'ws'}://${window.location.host}${session.path}`;
                const client = new RFB(screen.current, url, { credentials: { password: session.password }, wsProtocols: ['binary'] });
                const updateScale = client._updateScale?.bind(client);
                if (updateScale) {
                    client._updateScale = () => {
                        if (zoomRef.current === 'fit' || !client._display) return updateScale();
                        client._display.scale = zoomRef.current;
                    };
                }
                applyZoom(client);
                client.resizeSession = false;
                client.background = '#000000';
                client.showDotCursor = true;
                client.addEventListener('connect', () => {
                    failures.current = 0;
                    setState('connected');
                    if (!embedded) client.focus();
                });
                client.addEventListener('disconnect', (event: CustomEvent<{ clean?: boolean }>) => {
                    if (cancelled) return;
                    const clean = !!event.detail?.clean;
                    setState(clean ? 'closed' : 'error');
                    if (!clean) {
                        setMessage(t('ui.console.lost'));
                        again(4);
                    }
                });
                client.addEventListener('credentialsrequired', () => client.sendCredentials({ password: session.password }));
                client.addEventListener('securityfailure', () => {
                    setState('error');
                    setMessage(t('ui.console.refused'));
                });
                rfb.current = client;
            })
            .catch((error) => {
                if (cancelled) return;
                setState('error');
                if (error?.response?.status === 429) {
                    const seconds = parseInt(String(error.response.headers?.['retry-after'] || ''), 10);
                    setMessage(t('ui.console.too_many'));
                    retry = window.setTimeout(() => setAttempt((value) => value + 1), Math.min(60, Math.max(3, isNaN(seconds) ? 10 : seconds)) * 1000);
                    return;
                }
                setMessage(error?.response ? httpErrorToHuman(error) : t('ui.console.load_failed'));
            });

        return () => {
            cancelled = true;
            window.clearTimeout(retry);
            try {
                rfb.current?.disconnect();
            } catch {
                // Already closed.
            }
            rfb.current = null;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [uuid, active, attempt]);

    const reconnect = () => {
        failures.current = 0;
        setAttempt((value) => value + 1);
    };

    const typeText = () => {
        const client = rfb.current;
        if (!client || !text) return;
        for (const char of Array.from(text)) {
            if (char === '\n') {
                client.sendKey(0xff0d, 'Enter');
                continue;
            }
            if (char === '\t') {
                client.sendKey(0xff09, 'Tab');
                continue;
            }
            const stroke = strokeFor(char, layout);
            if (!stroke) {
                client.sendKey(keysym(char));
                continue;
            }
            if (stroke.altgr) client.sendKey(0xfe03, 'AltRight', true);
            if (stroke.shift) client.sendKey(0xffe1, 'ShiftLeft', true);
            client.sendKey(stroke.keysym, stroke.code, true);
            client.sendKey(stroke.keysym, stroke.code, false);
            if (stroke.shift) client.sendKey(0xffe1, 'ShiftLeft', false);
            if (stroke.altgr) client.sendKey(0xfe03, 'AltRight', false);
        }
        setText('');
        setTyping(false);
        client.focus();
    };

    const fullscreen = () => {
        const element = frame.current;
        if (!element) return;
        if (document.fullscreenElement) {
            document.exitFullscreen().catch(() => undefined);
        } else {
            element.requestFullscreen().catch(() => undefined);
        }
    };

    const connected = state === 'connected';
    const dot = state === 'connected' ? 'mvps:bg-green-500' : state === 'connecting' ? 'mvps:bg-amber-500 mvps:animate-pulse' : state === 'off' ? 'mvps:bg-neutral-500' : 'mvps:bg-red-500';

    return (
        <div ref={frame} className='mvps:relative mvps:flex mvps:flex-col mvps:overflow-hidden mvps:rounded-xl mvps:border mvps:border-border mvps:bg-card' style={full ? { width: '100vw', height: '100vh', borderRadius: 0, background: '#000' } : undefined}>
            <div className='mvps:flex mvps:flex-wrap mvps:items-center mvps:justify-between mvps:gap-2 mvps:border-b mvps:border-border mvps:px-3 mvps:py-2'>
                <span className='mvps:inline-flex mvps:min-w-0 mvps:items-center mvps:gap-2 mvps:text-xs'>
                    <span className={`mvps:size-2 mvps:shrink-0 mvps:rounded-full ${dot}`} />
                    <span className='mvps:font-medium'>{t('ui.console.title')}</span>
                    <span className='mvps:truncate mvps:text-muted-foreground'>{t(`ui.console.states.${state}`)}</span>
                </span>
                <div className='mvps:flex mvps:flex-wrap mvps:items-center mvps:gap-1'>
                    <button type='button' className={tool} disabled={!connected} onClick={() => rfb.current?.sendCtrlAltDel()}>
                        <Keyboard className='mvps:size-3.5' /> Ctrl+Alt+Del
                    </button>
                    <button type='button' className={tool} disabled={!connected} onClick={() => setTyping((value) => !value)}>
                        {t('ui.console.type')}
                    </button>
                    {(state === 'closed' || state === 'error') && (
                        <button type='button' className={tool} onClick={reconnect}>
                            <RotateCw className='mvps:size-3.5' /> {t('ui.console.reconnect')}
                        </button>
                    )}
                    <select
                        value={String(zoom)}
                        onChange={(event) => setZoom(event.target.value === 'fit' ? 'fit' : parseFloat(event.target.value))}
                        aria-label={t('ui.console.zoom')}
                        className='mvps:h-7 mvps:rounded-md mvps:border mvps:border-border mvps:bg-background mvps:px-2 mvps:text-xs'
                    >
                        {ZOOMS.map((value) => (
                            <option key={String(value)} value={String(value)}>
                                {value === 'fit' ? t('ui.console.fit') : `${Math.round(value * 100)} %`}
                            </option>
                        ))}
                    </select>
                    <button type='button' className={tool} disabled={state === 'off'} aria-label={t('ui.console.fullscreen')} onClick={fullscreen}>
                        <Expand className='mvps:size-3.5' />
                    </button>
                    {embedded && active && (
                        <PanelLink destination={{ extension: 'mi-vps', screen: 'vps-console', params: { vps: uuid } }} className={tool} aria-label={t('ui.console.large')}>
                            <ExternalLink className='mvps:size-3.5' />
                        </PanelLink>
                    )}
                </div>
            </div>

            {typing && (
                <div className='mvps:flex mvps:gap-2 mvps:border-b mvps:border-border mvps:px-3 mvps:py-2'>
                    <input
                        type='text'
                        value={text}
                        autoFocus
                        onChange={(event) => setText(event.target.value)}
                        onKeyDown={(event) => event.key === 'Enter' && typeText()}
                        placeholder={t('ui.console.type_placeholder')}
                        className='mvps:h-8 mvps:min-w-0 mvps:flex-1 mvps:rounded-md mvps:border mvps:border-border mvps:bg-background mvps:px-3 mvps:text-sm'
                    />
                    <select
                        value={layout}
                        onChange={(event) => {
                            const value = event.target.value as Layout;
                            setLayout(value);
                            saveLayout(value);
                        }}
                        aria-label={t('ui.console.keyboard')}
                        className='mvps:h-8 mvps:rounded-md mvps:border mvps:border-border mvps:bg-background mvps:px-2 mvps:text-xs'
                    >
                        {LAYOUTS.map((item) => (
                            <option key={item.value} value={item.value}>
                                {item.label}
                            </option>
                        ))}
                    </select>
                    <Button size='small' onClick={typeText} disabled={!text}>
                        {t('ui.console.send')}
                    </Button>
                </div>
            )}

            <div className='mvps:relative mvps:bg-black' style={full ? { flex: '1 1 auto', minHeight: 0 } : { height, minHeight: 280 }}>
                <div ref={screen} className='mvps:absolute mvps:inset-0' />
                {!connected && (
                    <div className='mvps:absolute mvps:inset-0 mvps:flex mvps:flex-col mvps:items-center mvps:justify-center mvps:gap-3 mvps:px-6 mvps:text-center'>
                        {state === 'off' ? <Power className='mvps:size-7 mvps:text-neutral-600' /> : <Plug className={`mvps:size-7 mvps:text-neutral-600 ${state === 'connecting' ? 'mvps:animate-pulse' : ''}`} />}
                        <p className='mvps:max-w-sm mvps:text-sm mvps:text-neutral-400'>
                            {state === 'off' ? t('ui.console.start_first') : state === 'connecting' ? t('ui.console.opening') : message || t('ui.console.closed')}
                        </p>
                        {(state === 'closed' || state === 'error') && (
                            <Button size='small' onClick={reconnect}>
                                {t('ui.console.reconnect')}
                            </Button>
                        )}
                    </div>
                )}
            </div>
        </div>
    );
}
