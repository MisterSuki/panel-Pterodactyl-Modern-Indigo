import { Badge, httpErrorToHuman, toast, useExtensionTranslation } from '@pterodactyl/sdk';
import type { VpsState, VpsStatus } from './api';

export function useT() {
    return useExtensionTranslation('messages');
}

export function errorToast(error: unknown) {
    toast.error(httpErrorToHuman(error));
}

export function Field({ label, hint, children }: { label: string; hint?: React.ReactNode; children: React.ReactNode }) {
    return (
        <label className='mvps:block mvps:space-y-1'>
            <span className='mvps:text-sm mvps:font-medium'>{label}</span>
            {children}
            {hint && <span className='mvps:block mvps:text-xs mvps:text-muted-foreground'>{hint}</span>}
        </label>
    );
}

export const cell = 'mvps:px-3 mvps:py-2 mvps:align-middle';

export function SimpleTable({ head, children }: { head: React.ReactNode[]; children: React.ReactNode }) {
    return (
        <div className='mvps:overflow-x-auto'>
            <table className='mvps:w-full mvps:text-left mvps:text-sm'>
                <thead className='mvps:text-xs mvps:uppercase mvps:text-muted-foreground'>
                    <tr>
                        {head.map((item, index) => (
                            <th key={index} className='mvps:px-3 mvps:py-2 mvps:font-medium'>
                                {item}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className='mvps:divide-y mvps:divide-border'>{children}</tbody>
            </table>
        </div>
    );
}

const TONE: Record<string, 'success' | 'warning' | 'danger' | 'neutral' | 'info'> = { running: 'success', stopped: 'neutral', paused: 'warning', busy: 'info', unknown: 'neutral' };

/** The state of a VPS: being created or deleted, failed, or else whether it runs. */
export function StatusBadge({ state, status }: { state: VpsState; status: VpsStatus }) {
    const { t } = useT();
    if (state !== 'ready') {
        return (
            <Badge size='sm' variant='soft' tone={state === 'failed' ? 'danger' : 'info'}>
                {t(`ui.state.${state}`)}
            </Badge>
        );
    }
    return (
        <Badge size='sm' variant='soft' tone={TONE[status] ?? 'neutral'}>
            {t(`ui.status.${status}`)}
        </Badge>
    );
}

export function bytes(value: number | null | undefined, locale: string): string {
    if (value == null) return '—';
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    let size = value;
    let unit = 0;
    while (size >= 1024 && unit < units.length - 1) {
        size /= 1024;
        unit++;
    }
    return `${size.toLocaleString(locale, { maximumFractionDigits: unit > 1 ? 1 : 0 })} ${units[unit]}`;
}

export function duration(seconds: number | null | undefined): string {
    if (!seconds) return '—';
    const days = Math.floor(seconds / 86400);
    const hours = Math.floor((seconds % 86400) / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);
    return days > 0 ? `${days} j ${hours} h` : hours > 0 ? `${hours} h ${minutes} min` : `${minutes} min`;
}

/** A small line chart, enough to see how a figure moved over the hour, the day or the week. */
export function Sparkline({ values, max, className }: { values: (number | null)[]; max?: number; className?: string }) {
    const points = values.map((value, index) => [index, value ?? 0] as const);
    const top = max ?? Math.max(1, ...points.map(([, value]) => value));
    const width = Math.max(1, points.length - 1);
    const path = points.map(([x, y], index) => `${index === 0 ? 'M' : 'L'}${((x / width) * 100).toFixed(2)},${(40 - (y / top) * 38).toFixed(2)}`).join(' ');
    return (
        <svg viewBox='0 0 100 40' preserveAspectRatio='none' className={className ?? 'mvps:h-16 mvps:w-full'} aria-hidden='true'>
            {points.length > 1 && <path d={path} fill='none' stroke='currentColor' strokeWidth='1.5' vectorEffect='non-scaling-stroke' />}
        </svg>
    );
}
