import { cn } from '@pterodactyl/sdk';

export interface Series {
    values: (number | null)[];
    className: string;
    fill?: boolean;
}

const W = 600;
const H = 160;

/** A small line chart in SVG: the slots without a value leave a gap. */
export function LineChart({ series, labels, max, format }: { series: Series[]; labels: string[]; max?: number; format: (v: number) => string }) {
    const top = Math.max(max ?? 0, 1, ...series.flatMap((s) => s.values.filter((v): v is number => v !== null)));
    const count = Math.max(1, ...series.map((s) => s.values.length));
    const x = (i: number) => (count === 1 ? W / 2 : (i / (count - 1)) * W);
    const y = (v: number) => H - (v / top) * (H - 8);

    const paths = (values: (number | null)[]) => {
        const parts: string[] = [];
        let open = false;
        values.forEach((v, i) => {
            if (v === null) {
                open = false;
                return;
            }
            parts.push(`${open ? 'L' : 'M'}${x(i).toFixed(1)},${y(v).toFixed(1)}`);
            open = true;
        });
        return parts.join(' ');
    };

    const step = Math.max(1, Math.ceil(labels.length / 6));

    return (
        <div>
            <div className='mgam:flex mgam:gap-2'>
                <div className='mgam:flex mgam:w-12 mgam:flex-col mgam:justify-between mgam:text-right mgam:text-[10px] mgam:text-muted-foreground'>
                    <span>{format(top)}</span>
                    <span>{format(top / 2)}</span>
                    <span>0</span>
                </div>
                <svg viewBox={`0 0 ${W} ${H}`} preserveAspectRatio='none' className='mgam:h-40 mgam:w-full mgam:overflow-visible'>
                    {[0, 0.5, 1].map((f) => (
                        <line key={f} x1={0} x2={W} y1={H - f * (H - 8)} y2={H - f * (H - 8)} className='mgam:stroke-border' strokeDasharray='4 4' vectorEffect='non-scaling-stroke' />
                    ))}
                    {series.map((s, i) => (
                        <path key={i} d={paths(s.values)} className={cn('mgam:fill-none', s.className)} strokeWidth={2} vectorEffect='non-scaling-stroke' strokeLinejoin='round' />
                    ))}
                </svg>
            </div>
            <div className='mgam:ml-14 mgam:flex mgam:justify-between mgam:text-[10px] mgam:text-muted-foreground'>
                {labels.filter((_, i) => i % step === 0).map((label, i) => (
                    <span key={i}>{label}</span>
                ))}
            </div>
        </div>
    );
}

/** The busy hours: a bar for each hour of the day. */
export function HourBars({ hours }: { hours: (number | null)[] }) {
    const top = Math.max(1, ...hours.filter((v): v is number => v !== null));
    const now = new Date().getHours();

    return (
        <div>
            <div className='mgam:flex mgam:h-28 mgam:items-end mgam:gap-[3px]'>
                {hours.map((v, h) => (
                    <div
                        key={h}
                        title={`${h}:00 · ${v ?? 0}`}
                        className={cn('mgam:flex-1 mgam:rounded-t-sm', h === now ? 'mgam:bg-primary' : 'mgam:bg-primary/40')}
                        style={{ height: `${Math.max(2, ((v ?? 0) / top) * 100)}%` }}
                    />
                ))}
            </div>
            <div className='mgam:mt-1 mgam:flex mgam:justify-between mgam:text-[10px] mgam:text-muted-foreground'>
                {[0, 6, 12, 18, 23].map((h) => (
                    <span key={h}>{h}h</span>
                ))}
            </div>
        </div>
    );
}
