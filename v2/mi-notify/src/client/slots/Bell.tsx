import { cn } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Bell as BellIcon, CheckCheck, Megaphone, Trash2, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { errorToast, getBell, hideBell, keys, readBell, when, type Bell as BellData, type Kind } from '../api';

const DOT: Record<Kind, string> = {
    info: 'mntf:bg-sky-400',
    success: 'mntf:bg-emerald-400',
    warning: 'mntf:bg-amber-400',
    danger: 'mntf:bg-red-500',
    maintenance: 'mntf:bg-amber-400',
    update: 'mntf:bg-(--mi-accent,var(--primary))',
};

/**
 * The bell of the top bar, as on 1.x: the alerts of the servers and the announcements of the administration, with the
 * number not read yet. Opened, it marks them read.
 */
export default function Bell() {
    const client = useQueryClient();
    const [open, setOpen] = useState(false);
    const box = useRef<HTMLDivElement>(null);
    const { data } = useQuery({ queryKey: keys.bell, queryFn: getBell, refetchInterval: 60_000, refetchOnWindowFocus: true });

    useEffect(() => {
        if (!open) return;
        const close = (event: MouseEvent | KeyboardEvent) => {
            if (event instanceof KeyboardEvent ? event.key === 'Escape' : !box.current?.contains(event.target as Node)) setOpen(false);
        };
        document.addEventListener('mousedown', close);
        document.addEventListener('keydown', close);
        return () => {
            document.removeEventListener('mousedown', close);
            document.removeEventListener('keydown', close);
        };
    }, [open]);

    const update = async (action: () => Promise<BellData>) => {
        try {
            client.setQueryData(keys.bell, await action());
        } catch (error) {
            errorToast(error);
        }
    };

    const toggle = () => {
        const next = !open;
        setOpen(next);
        if (next && data && data.unread > 0) {
            void update(() => readBell());
        }
    };

    const unread = data?.unread ?? 0;
    const items = data?.data ?? [];

    return (
        <div ref={box} className='mntf:relative'>
            <button
                type='button'
                onClick={toggle}
                aria-label={unread > 0 ? `Notifications (${unread})` : 'Notifications'}
                aria-expanded={open}
                className='mntf:relative mntf:flex mntf:size-9 mntf:items-center mntf:justify-center mntf:rounded-lg mntf:text-muted-foreground mntf:transition-colors mntf:hover:bg-white/5 mntf:hover:text-foreground'
            >
                <BellIcon className='mntf:size-4' />
                {unread > 0 && (
                    <span className='mntf:absolute mntf:top-1 mntf:right-1 mntf:flex mntf:min-w-4 mntf:items-center mntf:justify-center mntf:rounded-full mntf:bg-red-500 mntf:px-1 mntf:text-[10px] mntf:leading-4 mntf:font-semibold mntf:text-white'>
                        {unread > 99 ? '99+' : unread}
                    </span>
                )}
            </button>

            {open && (
                <div className='mntf:absolute mntf:right-0 mntf:top-full mntf:z-50 mntf:mt-2 mntf:w-[min(24rem,calc(100vw-1.5rem))] mntf:overflow-hidden mntf:rounded-xl mntf:border mntf:border-white/10 mntf:bg-(--mi-glass,var(--card)) mntf:shadow-2xl mntf:backdrop-blur-xl'>
                    <div className='mntf:flex mntf:items-center mntf:justify-between mntf:border-b mntf:border-white/10 mntf:px-4 mntf:py-3'>
                        <span className='mntf:text-sm mntf:font-semibold'>Notifications</span>
                        {items.length > 0 && (
                            <button
                                type='button'
                                onClick={() => update(() => hideBell())}
                                className='mntf:flex mntf:items-center mntf:gap-1 mntf:text-xs mntf:text-muted-foreground mntf:hover:text-foreground'
                            >
                                <CheckCheck className='mntf:size-3.5' />
                                <span>Clear the bell</span>
                            </button>
                        )}
                    </div>
                    <ul className='mntf:max-h-[26rem] mntf:overflow-y-auto'>
                        {items.length === 0 && <li className='mntf:px-4 mntf:py-8 mntf:text-center mntf:text-sm mntf:text-muted-foreground'>No notification.</li>}
                        {items.map((item) => {
                            const content = (
                                <>
                                    <span className={cn('mntf:mt-1.5 mntf:size-2 mntf:shrink-0 mntf:rounded-full', DOT[item.kind] ?? DOT.info)} />
                                    <span className='mntf:min-w-0 mntf:flex-1'>
                                        <span className='mntf:flex mntf:items-center mntf:gap-1.5 mntf:text-sm mntf:font-medium mntf:text-foreground'>
                                            {item.everyone && <Megaphone className='mntf:size-3.5 mntf:shrink-0 mntf:text-muted-foreground' />}
                                            <span className='mntf:min-w-0' data-no-translate={item.everyone ? true : undefined}>
                                                {item.title}
                                            </span>
                                        </span>
                                        {item.body && (
                                            <span className='mntf:mt-0.5 mntf:block mntf:text-xs mntf:whitespace-pre-line mntf:text-muted-foreground' data-no-translate={item.everyone ? true : undefined}>
                                                {item.body}
                                            </span>
                                        )}
                                        <span className='mntf:mt-1 mntf:block mntf:text-[11px] mntf:text-muted-foreground/70'>{when(item.created_at)}</span>
                                    </span>
                                </>
                            );
                            return (
                                <li key={item.id} className={cn('mntf:group mntf:relative mntf:border-b mntf:border-white/5 mntf:last:border-0', !item.read && 'mntf:bg-white/[0.03]')}>
                                    {item.url ? (
                                        <a href={item.url} className='mntf:flex mntf:gap-3 mntf:px-4 mntf:py-3 mntf:pr-10 mntf:no-underline mntf:hover:bg-white/5'>
                                            {content}
                                        </a>
                                    ) : (
                                        <div className='mntf:flex mntf:gap-3 mntf:px-4 mntf:py-3 mntf:pr-10'>{content}</div>
                                    )}
                                    <button
                                        type='button'
                                        aria-label='Remove'
                                        onClick={() => update(() => hideBell([item.id]))}
                                        className='mntf:absolute mntf:top-3 mntf:right-3 mntf:rounded mntf:p-1 mntf:text-muted-foreground mntf:opacity-0 mntf:transition-opacity mntf:group-hover:opacity-100 mntf:focus:opacity-100 mntf:hover:text-foreground'
                                    >
                                        {item.everyone ? <X className='mntf:size-3.5' /> : <Trash2 className='mntf:size-3.5' />}
                                    </button>
                                </li>
                            );
                        })}
                    </ul>
                </div>
            )}
        </div>
    );
}
