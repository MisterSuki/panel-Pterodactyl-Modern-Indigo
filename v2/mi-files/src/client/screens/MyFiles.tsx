import { Alert, Badge, Button, Card, Checkbox, Input, PageContentBlock, Select, bytesToString, toast, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { ChevronRight, Copy, Download, File, FileAudio, FileVideo, Folder, FolderPlus, Image, Link2, Pencil, RefreshCw, Share2, Trash2, Upload, X } from 'lucide-react';
import { useMemo, useRef, useState, type DragEvent } from 'react';
import {
    bulk,
    convert,
    deleteFile,
    errorToast,
    getConversions,
    getFiles,
    keys,
    shareFolder,
    targets,
    updateFile,
    uploadFile,
    within,
    type HostedFile,
} from '../api';

interface Sending {
    id: number;
    name: string;
    size: number;
    sent: number;
    error: string | null;
    signal: { cancelled: boolean };
}

const KIND_ICON = { image: Image, video: FileVideo, audio: FileAudio, other: File };

const copy = (text: string) =>
    navigator.clipboard.writeText(text).then(
        () => toast.success('Link copied.'),
        () => toast.error('The link could not be copied.'),
    );

/** "My files": the files of the person kept on the panel, in folders, with links to share them, as on 1.x. */
export default function MyFiles(_: ScreenComponentProps) {
    const query = useQuery({ queryKey: keys.files, queryFn: getFiles, retry: false });
    const files = query.data?.data ?? [];
    const meta = query.data?.meta;

    const [folder, setFolder] = useState('');
    const [extra, setExtra] = useState<string[]>([]);
    const [selected, setSelected] = useState<string[]>([]);
    const [sending, setSending] = useState<Sending[]>([]);
    const [renaming, setRenaming] = useState<{ uuid: string; name: string } | null>(null);
    const [moveTo, setMoveTo] = useState('');
    const [busy, setBusy] = useState(false);
    const [dragging, setDragging] = useState(false);
    const input = useRef<HTMLInputElement>(null);
    const counter = useRef(0);

    const conversions = useQuery({
        queryKey: keys.conversions,
        queryFn: getConversions,
        enabled: !!meta?.converter,
        refetchInterval: (q) => (q.state.data?.some((c) => c.state === 'queued' || c.state === 'running') ? 2000 : false),
    });

    // Every folder: those of the files, and the new ones not holding a file yet.
    const folders = useMemo(() => {
        const all = new Set<string>(extra);
        for (const file of files) {
            const parts = file.folder.split('/').filter(Boolean);
            for (let i = 1; i <= parts.length; i++) all.add(parts.slice(0, i).join('/'));
        }
        return [...all].sort((a, b) => a.localeCompare(b, undefined, { sensitivity: 'base', numeric: true }));
    }, [files, extra]);

    const children = folders.filter((f) => f !== folder && within(f, folder) && !f.slice(folder ? folder.length + 1 : 0).includes('/'));
    const here = files.filter((file) => file.folder === folder);
    const share = meta?.shares.find((s) => s.folder === folder);
    const crumbs = folder === '' ? [] : folder.split('/');

    const refresh = () => query.refetch();

    const run = async (action: () => Promise<unknown>, done?: string) => {
        setBusy(true);
        try {
            await action();
            if (done) toast.success(done);
            await refresh();
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(false);
        }
    };

    const send = async (list: FileList | File[]) => {
        if (!meta) return;
        const target = folder;
        const items = Array.from(list).map((file) => ({ file, row: { id: ++counter.current, name: file.name, size: file.size, sent: 0, error: null, signal: { cancelled: false } } as Sending }));
        setSending((rows) => [...rows, ...items.map((i) => i.row)]);
        for (const { file, row } of items) {
            if (row.signal.cancelled) continue;
            try {
                await uploadFile(file, target, meta.chunk, (sent) => setSending((rows) => rows.map((r) => (r.id === row.id ? { ...r, sent } : r))), row.signal);
                setSending((rows) => rows.filter((r) => r.id !== row.id));
            } catch (error) {
                if (row.signal.cancelled) continue;
                const message = (error as { response?: { data?: { errors?: { detail?: string }[] } } }).response?.data?.errors?.[0]?.detail ?? 'The file could not be sent.';
                setSending((rows) => rows.map((r) => (r.id === row.id ? { ...r, error: message } : r)));
            }
            await refresh();
        }
    };

    const drop = (event: DragEvent) => {
        event.preventDefault();
        setDragging(false);
        if (event.dataTransfer.files.length) void send(event.dataTransfer.files);
    };

    const newFolder = () => {
        const name = window.prompt('Name of the new folder');
        const clean = name?.trim().replace(/[\\/]+/g, '-');
        if (!clean) return;
        const path = folder ? `${folder}/${clean}` : clean;
        setExtra((list) => [...list, path]);
        setFolder(path);
    };

    const toggle = (uuid: string) => setSelected((list) => (list.includes(uuid) ? list.filter((u) => u !== uuid) : [...list, uuid]));

    const bulkAction = (action: 'delete' | 'public' | 'private' | 'move') => {
        if (action === 'delete' && !window.confirm(`Delete ${selected.length} file(s)? This cannot be undone.`)) return;
        void run(() => bulk(action, selected, moveTo), action === 'delete' ? 'The files were deleted.' : 'The files were updated.').then(() => setSelected([]));
    };

    if (query.isError) {
        return (
            <PageContentBlock title='My files'>
                <Alert type='warning'>The file hosting is not open. The administration can open it in Admin &gt; File hosting.</Alert>
            </PageContentBlock>
        );
    }

    const percent = meta ? Math.min(100, Math.round((meta.used / Math.max(1, meta.quota)) * 100)) : 0;

    return (
        <PageContentBlock title='My files'>
            <div className='mfil:space-y-6' onDragOver={(e) => (e.preventDefault(), setDragging(true))} onDragLeave={() => setDragging(false)} onDrop={drop}>
                <Card loading={!meta}>
                    {meta && (
                        <div className='mfil:flex mfil:flex-wrap mfil:items-center mfil:gap-4'>
                            <div className='mfil:min-w-56 mfil:flex-1'>
                                <div className='mfil:flex mfil:justify-between mfil:text-sm'>
                                    <span>Space used</span>
                                    <span className='mfil:text-muted-foreground'>
                                        {bytesToString(meta.used)} / {bytesToString(meta.quota)}
                                    </span>
                                </div>
                                <div className='mfil:mt-2 mfil:h-2 mfil:overflow-hidden mfil:rounded-full mfil:bg-muted'>
                                    <div className={`mfil:h-full ${percent > 90 ? 'mfil:bg-red-500' : 'mfil:bg-primary'}`} style={{ width: `${percent}%` }} />
                                </div>
                                {meta.media_only && <p className='mfil:mt-2 mfil:text-xs mfil:text-muted-foreground'>Only pictures, videos and sounds can be sent here.</p>}
                            </div>
                            <Button onClick={() => input.current?.click()}>
                                <Upload className='mfil:size-4' /> Send files
                            </Button>
                            <Button.Text onClick={newFolder}>
                                <FolderPlus className='mfil:size-4' /> New folder
                            </Button.Text>
                            <input ref={input} type='file' multiple hidden onChange={(e) => (e.target.files && void send(e.target.files), (e.target.value = ''))} />
                        </div>
                    )}
                </Card>

                {dragging && <Alert type='info'>Drop the files to send them into {folder || 'My files'}.</Alert>}

                {sending.length > 0 && (
                    <Card title='Sending'>
                        <div className='mfil:space-y-3'>
                            {sending.map((row) => (
                                <div key={row.id} className='mfil:space-y-1'>
                                    <div className='mfil:flex mfil:items-center mfil:justify-between mfil:gap-2 mfil:text-sm'>
                                        <span className='mfil:truncate'>{row.name}</span>
                                        <span className='mfil:flex mfil:items-center mfil:gap-2 mfil:text-muted-foreground'>
                                            {row.error ? <span className='mfil:text-red-400'>{row.error}</span> : `${Math.round((row.sent / Math.max(1, row.size)) * 100)} %`}
                                            <button
                                                type='button'
                                                aria-label='Cancel'
                                                onClick={() => ((row.signal.cancelled = true), setSending((rows) => rows.filter((r) => r.id !== row.id)))}
                                            >
                                                <X className='mfil:size-4' />
                                            </button>
                                        </span>
                                    </div>
                                    {!row.error && (
                                        <div className='mfil:h-1.5 mfil:overflow-hidden mfil:rounded-full mfil:bg-muted'>
                                            <div className='mfil:h-full mfil:bg-primary' style={{ width: `${(row.sent / Math.max(1, row.size)) * 100}%` }} />
                                        </div>
                                    )}
                                </div>
                            ))}
                        </div>
                    </Card>
                )}

                <Card
                    title={
                        <nav className='mfil:flex mfil:flex-wrap mfil:items-center mfil:gap-1 mfil:text-base mfil:font-semibold'>
                            <button type='button' className='mfil:hover:underline' onClick={() => setFolder('')}>
                                My files
                            </button>
                            {crumbs.map((part, i) => (
                                <span key={i} className='mfil:flex mfil:items-center mfil:gap-1'>
                                    <ChevronRight className='mfil:size-4 mfil:text-muted-foreground' />
                                    <button type='button' className='mfil:hover:underline' onClick={() => setFolder(crumbs.slice(0, i + 1).join('/'))}>
                                        {part}
                                    </button>
                                </span>
                            ))}
                        </nav>
                    }
                    actions={
                        folder !== '' && meta?.public_allowed ? (
                            share ? (
                                <div className='mfil:flex mfil:gap-2'>
                                    <Button.Text size='small' onClick={() => void copy(share.url)}>
                                        <Link2 className='mfil:size-4' /> Copy the link of the folder
                                    </Button.Text>
                                    <Button.Text size='small' disabled={busy} onClick={() => void run(() => shareFolder(folder, false), 'The folder is no longer shared.')}>
                                        Stop sharing
                                    </Button.Text>
                                </div>
                            ) : (
                                <Button.Text size='small' disabled={busy} onClick={() => void run(() => shareFolder(folder, true), 'The folder is shared: copy its link.')}>
                                    <Share2 className='mfil:size-4' /> Share this folder
                                </Button.Text>
                            )
                        ) : undefined
                    }
                >
                    {selected.length > 0 && (
                        <div className='mfil:mb-4 mfil:flex mfil:flex-wrap mfil:items-center mfil:gap-2 mfil:rounded-lg mfil:bg-muted mfil:p-3 mfil:text-sm'>
                            <span>{selected.length} selected</span>
                            {meta?.public_allowed && (
                                <>
                                    <Button.Text size='small' disabled={busy} onClick={() => bulkAction('public')}>
                                        Make public
                                    </Button.Text>
                                    <Button.Text size='small' disabled={busy} onClick={() => bulkAction('private')}>
                                        Make private
                                    </Button.Text>
                                </>
                            )}
                            <span className='mfil:w-48'>
                                <Select value={moveTo} onChange={(v) => setMoveTo(String(v ?? ''))} options={[{ value: '', label: 'My files (top)' }, ...folders.map((f) => ({ value: f, label: f }))]} />
                            </span>
                            <Button.Text size='small' disabled={busy} onClick={() => bulkAction('move')}>
                                Move
                            </Button.Text>
                            <Button.Danger size='small' disabled={busy} onClick={() => bulkAction('delete')}>
                                <Trash2 className='mfil:size-4' /> Delete
                            </Button.Danger>
                            <Button.Text size='small' onClick={() => setSelected([])}>
                                Clear selection
                            </Button.Text>
                        </div>
                    )}

                    {children.length > 0 && (
                        <div className='mfil:mb-4 mfil:grid mfil:gap-3 mfil:sm:grid-cols-2 mfil:lg:grid-cols-4'>
                            {children.map((path) => {
                                const inside = files.filter((f) => within(f.folder, path));
                                return (
                                    <button
                                        key={path}
                                        type='button'
                                        onClick={() => setFolder(path)}
                                        className='mfil:flex mfil:items-center mfil:gap-3 mfil:rounded-lg mfil:border mfil:border-border mfil:p-3 mfil:text-left mfil:hover:bg-muted'
                                    >
                                        <Folder className='mfil:size-6 mfil:text-primary' />
                                        <span className='mfil:min-w-0'>
                                            <strong className='mfil:block mfil:truncate'>{path.split('/').pop()}</strong>
                                            <small className='mfil:text-muted-foreground'>
                                                {inside.length} {inside.length === 1 ? 'file' : 'files'} · {bytesToString(inside.reduce((s, f) => s + f.size, 0))}
                                            </small>
                                        </span>
                                        {meta?.shares.some((s) => s.folder === path) && (
                                            <Badge tone='info' size='sm' variant='soft'>
                                                Shared
                                            </Badge>
                                        )}
                                    </button>
                                );
                            })}
                        </div>
                    )}

                    {here.length === 0 && children.length === 0 ? (
                        <p className='mfil:py-8 mfil:text-center mfil:text-sm mfil:text-muted-foreground'>No file here yet: send some, or drop them on this page.</p>
                    ) : (
                        <div className='mfil:grid mfil:gap-3 mfil:sm:grid-cols-2 mfil:lg:grid-cols-3 mfil:xl:grid-cols-4'>
                            {here.map((file) => (
                                <FileCard
                                    key={file.uuid}
                                    file={file}
                                    selected={selected.includes(file.uuid)}
                                    onSelect={() => toggle(file.uuid)}
                                    renaming={renaming?.uuid === file.uuid ? renaming.name : null}
                                    onRename={(name) => setRenaming(name === null ? null : { uuid: file.uuid, name })}
                                    onSave={() => renaming && void run(() => updateFile(file.uuid, { name: renaming.name }), 'The file was renamed.').then(() => setRenaming(null))}
                                    publicAllowed={!!meta?.public_allowed}
                                    onPublic={(value) => void run(() => updateFile(file.uuid, { public: value }))}
                                    formats={targets(file.mime, !!meta?.converter)}
                                    onConvert={(format) => void run(() => convert(file.uuid, format), 'The conversion started: the new file appears next to this one.').then(() => conversions.refetch())}
                                    onDelete={() => window.confirm(`Delete ${file.name}?`) && void run(() => deleteFile(file.uuid), 'The file was deleted.')}
                                    busy={busy}
                                />
                            ))}
                        </div>
                    )}
                </Card>

                {meta?.converter && (conversions.data?.length ?? 0) > 0 && (
                    <Card title='Conversions' icon={RefreshCw}>
                        <div className='mfil:space-y-2'>
                            {conversions.data!.map((c) => (
                                <div key={c.id} className='mfil:flex mfil:items-center mfil:justify-between mfil:gap-3 mfil:text-sm'>
                                    <span className='mfil:truncate'>
                                        {c.name} → {c.format.toUpperCase()}
                                    </span>
                                    {c.state === 'failed' ? (
                                        <span className='mfil:text-red-400' title={c.error ?? ''}>
                                            {c.error ?? 'The conversion failed.'}
                                        </span>
                                    ) : c.state === 'done' ? (
                                        <Badge tone='success' size='sm' variant='soft'>
                                            Done
                                        </Badge>
                                    ) : (
                                        <span className='mfil:text-muted-foreground'>{c.state === 'queued' ? 'Waiting…' : `${c.progress} %`}</span>
                                    )}
                                </div>
                            ))}
                        </div>
                    </Card>
                )}
            </div>
        </PageContentBlock>
    );
}

interface FileCardProps {
    file: HostedFile;
    selected: boolean;
    onSelect: () => void;
    renaming: string | null;
    onRename: (name: string | null) => void;
    onSave: () => void;
    publicAllowed: boolean;
    onPublic: (value: boolean) => void;
    formats: string[];
    onConvert: (format: string) => void;
    onDelete: () => void;
    busy: boolean;
}

function FileCard({ file, selected, onSelect, renaming, onRename, onSave, publicAllowed, onPublic, formats, onConvert, onDelete, busy }: FileCardProps) {
    const Icon = KIND_ICON[file.kind];
    return (
        <div className={`mfil:overflow-hidden mfil:rounded-lg mfil:border ${selected ? 'mfil:border-primary' : 'mfil:border-border'}`}>
            <a href={file.url} target='_blank' rel='noopener noreferrer' className='mfil:relative mfil:flex mfil:aspect-video mfil:items-center mfil:justify-center mfil:bg-muted'>
                {file.inline && file.kind === 'image' ? (
                    <img src={file.url} alt={file.name} loading='lazy' className='mfil:size-full mfil:object-cover' />
                ) : file.inline && file.kind === 'video' ? (
                    <video src={`${file.url}#t=0.5`} preload='metadata' muted playsInline className='mfil:size-full mfil:object-cover' />
                ) : (
                    <Icon className='mfil:size-10 mfil:text-muted-foreground' />
                )}
            </a>
            <div className='mfil:space-y-2 mfil:p-3'>
                <div className='mfil:flex mfil:items-start mfil:gap-2'>
                    <Checkbox checked={selected} onChange={onSelect} />
                    {renaming !== null ? (
                        <div className='mfil:flex mfil:flex-1 mfil:gap-1'>
                            <Input value={renaming} autoFocus maxLength={180} onChange={(e) => onRename(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && onSave()} />
                            <Button size='small' disabled={busy || renaming.trim() === ''} onClick={onSave}>
                                OK
                            </Button>
                        </div>
                    ) : (
                        <div className='mfil:min-w-0 mfil:flex-1'>
                            <strong className='mfil:block mfil:truncate mfil:text-sm' title={file.name}>
                                {file.name}
                            </strong>
                            <small className='mfil:text-muted-foreground'>
                                {bytesToString(file.size)} · {file.views} {file.views === 1 ? 'view' : 'views'}
                            </small>
                        </div>
                    )}
                </div>
                <div className='mfil:flex mfil:flex-wrap mfil:items-center mfil:gap-1'>
                    <Badge tone={file.public ? 'success' : 'neutral'} size='sm' variant='soft'>
                        {file.public ? 'Public' : 'Private'}
                    </Badge>
                    <span className='mfil:flex-1' />
                    <IconButton label='Copy the link' onClick={() => void copy(file.url)} icon={Copy} />
                    <a href={`${file.url}?dl=1`} aria-label='Download' title='Download' className='mfil:rounded mfil:p-1 mfil:hover:bg-muted'>
                        <Download className='mfil:size-4' />
                    </a>
                    <IconButton label='Rename' onClick={() => onRename(renaming === null ? file.name : null)} icon={Pencil} />
                    <IconButton label='Delete' onClick={onDelete} icon={Trash2} />
                </div>
                {(publicAllowed || formats.length > 0) && (
                    <div className='mfil:flex mfil:flex-wrap mfil:gap-2'>
                        {publicAllowed && (
                            <Button.Text size='small' disabled={busy} onClick={() => onPublic(!file.public)}>
                                {file.public ? 'Make private' : 'Make public'}
                            </Button.Text>
                        )}
                        {formats.length > 0 && (
                            <span className='mfil:w-36'>
                                <Select
                                    value=''
                                    onChange={(v) => v && onConvert(String(v))}
                                    options={[{ value: '', label: 'Convert to…' }, ...formats.map((f) => ({ value: f, label: f.toUpperCase() }))]}
                                />
                            </span>
                        )}
                    </div>
                )}
            </div>
        </div>
    );
}

function IconButton({ label, onClick, icon: Icon }: { label: string; onClick: () => void; icon: typeof Copy }) {
    return (
        <button type='button' aria-label={label} title={label} onClick={onClick} className='mfil:rounded mfil:p-1 mfil:hover:bg-muted'>
            <Icon className='mfil:size-4' />
        </button>
    );
}
