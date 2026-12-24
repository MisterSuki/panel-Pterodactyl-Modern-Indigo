import { useEffect, useRef, type CSSProperties } from 'react';
import { onThemeChange, readThemeToken, useThemeSettings } from '@pterodactyl/sdk/theme';
import { EFFECTS, Painter, palette, type Effect } from './effects';
import { usePersonal } from './personal';

interface Settings {
    background?: string;
    effect?: string;
    image?: string | null;
    blur?: number;
}

/** The colour a token holds, as r g b, from any CSS colour the browser understands. */
function tokenRgb(name: `--${string}`, fallback: [number, number, number]): [number, number, number] {
    const value = readThemeToken(name);
    if (!value || typeof document === 'undefined') {
        return fallback;
    }
    const probe = document.createElement('canvas').getContext('2d');
    if (!probe) {
        return fallback;
    }
    probe.fillStyle = '#000';
    probe.fillStyle = value;
    const hex = String(probe.fillStyle);
    const match = /^#([0-9a-f]{6})$/i.exec(hex);
    if (!match) {
        return fallback;
    }
    const n = parseInt(match[1], 16);

    return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
}

function reducedMotion(): boolean {
    try {
        return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    } catch {
        return false;
    }
}

/** An animated effect, drawn by a small WebGL shader at half the size of the window and at most 30 times a second. */
function Effect({ effect, motion }: { effect: Effect; motion: boolean }) {
    const canvas = useRef<HTMLCanvasElement>(null);

    useEffect(() => {
        const element = canvas.current;
        if (!element) {
            return;
        }
        const painter = new Painter(element);
        if (!painter.ready) {
            return;
        }
        let colors = palette(tokenRgb('--mi-accent', [10, 132, 255]));
        const still = !motion || reducedMotion();
        const start = performance.now() - 20000;
        let last = 0;
        let frame = 0;
        let stopped = false;

        const size = () => {
            element.width = Math.max(64, Math.round(window.innerWidth * 0.5));
            element.height = Math.max(64, Math.round(window.innerHeight * 0.5));
        };
        const paint = (now: number) => painter.draw(effect, colors, still ? 24 : (now - start) / 1000);
        const loop = (now: number) => {
            if (stopped) {
                return;
            }
            // Nobody watches a hidden tab: it waits there.
            if (!document.hidden && now - last >= 33) {
                last = now;
                paint(now);
            }
            frame = requestAnimationFrame(loop);
        };
        const onResize = () => {
            size();
            paint(performance.now());
        };
        // A new accent colour (the setting changed in another tab, or a preview): painted with it.
        const stopWatching = onThemeChange(() => {
            colors = palette(tokenRgb('--mi-accent', [10, 132, 255]));
            if (still) {
                paint(performance.now());
            }
        });

        size();
        window.addEventListener('resize', onResize);
        if (still) {
            paint(performance.now());
        } else {
            frame = requestAnimationFrame(loop);
        }

        return () => {
            stopped = true;
            cancelAnimationFrame(frame);
            window.removeEventListener('resize', onResize);
            stopWatching();
            painter.dispose();
        };
    }, [effect, motion]);

    return <canvas ref={canvas} className='absolute inset-0 block size-full' />;
}

/**
 * The background chosen on Admin > Themes (or by the person on their account page), on a fixed layer behind the panel. A gradient is painted by the stylesheet
 * on <body>, so there is nothing to draw for it here.
 */
export default function Background() {
    const settings = useThemeSettings<Settings>();
    // The background the person chose for themselves replaces the site's one.
    const personal = usePersonal();
    const own = personal !== null && personal.mode !== 'default';
    const mode = own ? personal.mode : (settings.background ?? 'gradient');
    const wanted = own ? personal.effect : settings.effect;
    const effect = (EFFECTS as readonly string[]).includes(wanted ?? '') ? (wanted as Effect) : 'aurora';
    const motion = personal?.motion !== false;

    if (mode !== 'animated' && !(mode === 'image' && settings.image)) {
        return null;
    }

    return (
        <div aria-hidden className='pointer-events-none fixed inset-0 -z-10 overflow-hidden bg-background' data-mi-layer={mode}>
            {mode === 'image' ? (
                <div
                    className='mi-picture absolute inset-0'
                    style={{ '--mi-blur-scale': String((settings.blur ?? 0) / 120) } as CSSProperties}
                />
            ) : (
                <Effect effect={effect} motion={motion} />
            )}
            <div className='mi-veil absolute inset-0' />
        </div>
    );
}
