import { Dialog, Input, cn, useCurrentUser, usePanelNavigate, useShortcut, type PanelDestination } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { HardDrive, Search, Server, User } from 'lucide-react';
import { useEffect, useState, type KeyboardEvent } from 'react';
import { search, type SearchGroup, type SearchItem } from './api';

const GROUPS: Record<SearchGroup['kind'], { label: string; icon: typeof Server }> = {
    servers: { label: 'Servers', icon: Server },
    users: { label: 'Users', icon: User },
    nodes: { label: 'Nodes', icon: HardDrive },
};

const BADGES: Record<string, string> = { suspended: 'Suspended', admin: 'Admin' };

function destination(kind: SearchGroup['kind'], item: SearchItem): PanelDestination {
    const id = String(item.id);
    if (kind === 'users') return { to: '/panel/users/$id', params: { id } };
    if (kind === 'nodes') return { to: '/panel/nodes/$id', params: { id } };
    return { to: '/panel/servers/$id', params: { id } };
}

/**
 * The quick search of the administration, as on 1.x: Ctrl+K (⌘K) or the button of the top bar, for the root
 * administrators only (Ctrl+/ too, the shortcut of the panel's search). A server by its name, identifier, owner, address or domain; a person; a node.
 */
export default function AdminSearch() {
    const user = useCurrentUser();
    const [open, setOpen] = useState(false);
    const shortcut = useShortcut('mod+k', (event) => {
        event.preventDefault();
        setOpen(true);
    }, { when: user.rootAdmin });
    // The shortcut of the panel's own search too: the theme shows only this one to the root administrators.
    useShortcut('mod+/', (event) => {
        event.preventDefault();
        setOpen(true);
    }, { when: user.rootAdmin });
    if (!user.rootAdmin) return null;

    return (
        <>
            <button
                type='button'
                onClick={() => setOpen(true)}
                aria-keyshortcuts={shortcut.aria}
                title={`Admin search (${shortcut.label})`}
                aria-label='Admin search'
                className='madm:inline-flex madm:size-9 madm:items-center madm:justify-center madm:rounded-full madm:text-muted-foreground madm:transition madm:hover:bg-muted madm:hover:text-foreground'
            >
                <Search className='madm:size-4' aria-hidden />
            </button>
            {open && <SearchDialog onClose={() => setOpen(false)} />}
        </>
    );
}

function SearchDialog({ onClose }: { onClose: () => void }) {
    const navigate = usePanelNavigate();
    const [term, setTerm] = useState('');
    const [debounced, setDebounced] = useState('');
    const [active, setActive] = useState(0);

    useEffect(() => {
        const timer = window.setTimeout(() => setDebounced(term.trim()), 250);
        return () => window.clearTimeout(timer);
    }, [term]);

    const query = useQuery({
        queryKey: ['mi-admin', 'search', debounced],
        queryFn: ({ signal }) => search(debounced, signal),
        enabled: debounced.length >= 2,
        staleTime: 10_000,
    });
    const groups = debounced.length >= 2 ? (query.data ?? []) : [];
    const flat = groups.flatMap((group) => group.items.map((item) => ({ kind: group.kind, item })));

    useEffect(() => setActive(0), [debounced]);

    const go = (index: number) => {
        const entry = flat[index];
        if (!entry) return;
        onClose();
        void navigate(destination(entry.kind, entry.item));
    };

    const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActive((index) => Math.min(index + 1, Math.max(flat.length - 1, 0)));
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActive((index) => Math.max(index - 1, 0));
        } else if (event.key === 'Enter') {
            event.preventDefault();
            go(active);
        }
    };

    let position = -1;

    return (
        <Dialog open onClose={onClose} title='Admin search'>
            <Input
                autoFocus
                value={term}
                onChange={(event) => setTerm(event.currentTarget.value)}
                onKeyDown={onKeyDown}
                placeholder='A server, an IP:port, a domain, a user, a node…'
                aria-label='Search'
            />
            <div className='madm:mt-3 madm:max-h-[60vh] madm:overflow-y-auto'>
                {debounced.length < 2 ? (
                    <p className='madm:py-6 madm:text-center madm:text-sm madm:text-muted-foreground'>Type at least two characters.</p>
                ) : query.isLoading ? (
                    <p className='madm:py-6 madm:text-center madm:text-sm madm:text-muted-foreground'>Searching…</p>
                ) : query.isError ? (
                    <p className='madm:py-6 madm:text-center madm:text-sm madm:text-destructive'>The search failed.</p>
                ) : flat.length === 0 ? (
                    <p className='madm:py-6 madm:text-center madm:text-sm madm:text-muted-foreground'>Nothing found.</p>
                ) : (
                    groups.map((group) => {
                        const { label, icon: Icon } = GROUPS[group.kind];
                        return (
                            <div key={group.kind} className='madm:mb-3'>
                                <p className='madm:px-2 madm:pb-1 madm:text-xs madm:font-semibold madm:uppercase madm:tracking-wide madm:text-muted-foreground'>{label}</p>
                                {group.items.map((item) => {
                                    position += 1;
                                    const index = position;
                                    return (
                                        <button
                                            key={`${group.kind}-${item.id}`}
                                            type='button'
                                            onMouseEnter={() => setActive(index)}
                                            onClick={() => go(index)}
                                            className={cn(
                                                'madm:flex madm:w-full madm:items-center madm:gap-3 madm:rounded-lg madm:px-2 madm:py-2 madm:text-left',
                                                index === active && 'madm:bg-muted',
                                            )}
                                        >
                                            <Icon className='madm:size-4 madm:shrink-0 madm:text-muted-foreground' aria-hidden />
                                            <span className='madm:min-w-0 madm:flex-1'>
                                                <span className='madm:block madm:truncate madm:text-sm madm:font-medium'>{item.title}</span>
                                                {item.subtitle && <span className='madm:block madm:truncate madm:text-xs madm:text-muted-foreground'>{item.subtitle}</span>}
                                            </span>
                                            {item.badge && (
                                                <span className='madm:rounded-full madm:border madm:border-border madm:px-2 madm:py-0.5 madm:text-xs madm:text-muted-foreground'>
                                                    {BADGES[item.badge] ?? item.badge}
                                                </span>
                                            )}
                                        </button>
                                    );
                                })}
                            </div>
                        );
                    })
                )}
            </div>
        </Dialog>
    );
}
