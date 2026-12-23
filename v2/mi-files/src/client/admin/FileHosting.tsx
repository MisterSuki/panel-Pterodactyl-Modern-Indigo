import { Badge, Button, Card, Input, PageContentBlock, Select, Switch, bytesToString, http, toast, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { HardDrive, Search, Settings, Trash2, Users } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ADMIN, errorToast, getAdmin, keys, type AdminData } from '../api';

/** The file hosting in the administration: open it, its limits, the space of each user and every file, as on 1.x. */
export default function FileHosting(_: ScreenComponentProps) {
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [people, setPeople] = useState('');
    const [usersPage, setUsersPage] = useState(1);
    const params = { search, page, users: people, users_page: usersPage };
    const query = useQuery({ queryKey: [...keys.admin, params], queryFn: () => getAdmin(params), placeholderData: (previous) => previous });
    const data = query.data;

    const [config, setConfig] = useState<AdminData['config'] | null>(null);
    const [unit, setUnit] = useState<'MB' | 'GB'>('GB');
    const [quota, setQuota] = useState('1');
    const [busy, setBusy] = useState<string | null>(null);
    const [limits, setLimits] = useState<Record<number, string>>({});

    useEffect(() => {
        if (data && config === null) {
            setConfig(data.config);
            const gb = data.config.quota_mb % 1024 === 0;
            setUnit(gb ? 'GB' : 'MB');
            setQuota(String(gb ? data.config.quota_mb / 1024 : data.config.quota_mb));
        }
    }, [data, config]);

    const run = async (id: string, action: () => Promise<unknown>, done: string) => {
        setBusy(id);
        try {
            await action();
            toast.success(done);
            await query.refetch();
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(null);
        }
    };

    const save = () =>
        config &&
        run(
            'save',
            () => http.put(ADMIN, { ...config, quota_mb: Math.max(1, Math.round(parseFloat(quota.replace(',', '.')) * (unit === 'GB' ? 1024 : 1))) }),
            'The file hosting was saved.',
        );

    return (
        <PageContentBlock title='File hosting'>
            <div className='mfil:space-y-6'>
                <div className='mfil:grid mfil:gap-6 mfil:xl:grid-cols-2'>
                    <Card title='Settings' icon={Settings} loading={!config}>
                        {config && (
                            <div className='mfil:space-y-4'>
                                <Switch
                                    checked={config.enabled}
                                    onChange={(enabled) => setConfig({ ...config, enabled })}
                                    label='Open the file hosting'
                                    description='Every user gets "My files" in their account.'
                                />
                                <Switch
                                    checked={config.public}
                                    onChange={(value) => setConfig({ ...config, public: value })}
                                    label='Public links'
                                    description='Files and folders can be shared with a link anyone can open.'
                                />
                                <label className='mfil:block mfil:space-y-1'>
                                    <span className='mfil:text-sm mfil:font-medium'>Files accepted</span>
                                    <Select
                                        value={config.types}
                                        onChange={(value) => setConfig({ ...config, types: value === 'media' ? 'media' : 'all' })}
                                        options={[
                                            { value: 'all', label: 'Every file' },
                                            { value: 'media', label: 'Pictures, videos and sounds only' },
                                        ]}
                                    />
                                </label>
                                <div className='mfil:space-y-1'>
                                    <span className='mfil:text-sm mfil:font-medium'>Space of each user</span>
                                    <div className='mfil:flex mfil:gap-2'>
                                        <Input value={quota} inputMode='decimal' onChange={(e) => setQuota(e.target.value)} />
                                        <span className='mfil:w-28'>
                                            <Select value={unit} onChange={(v) => setUnit(v === 'MB' ? 'MB' : 'GB')} options={[{ value: 'MB', label: 'MB' }, { value: 'GB', label: 'GB' }]} />
                                        </span>
                                    </div>
                                </div>
                                {data && !data.converter && (
                                    <p className='mfil:text-xs mfil:text-muted-foreground'>The conversion of files needs ffmpeg on the panel machine (apt install ffmpeg).</p>
                                )}
                                <Button isLoading={busy === 'save'} disabled={busy !== null} onClick={save}>
                                    Save
                                </Button>
                            </div>
                        )}
                    </Card>

                    <Card title='Overview' icon={HardDrive} loading={!data}>
                        {data && (
                            <dl className='mfil:grid mfil:grid-cols-2 mfil:gap-4'>
                                {[
                                    ['Files', String(data.stats.count)],
                                    ['Space used', bytesToString(data.stats.size)],
                                    ['People with files', String(data.stats.users)],
                                    ['Free on the disk', data.stats.free === null ? '—' : bytesToString(data.stats.free)],
                                ].map(([label, value]) => (
                                    <div key={label} className='mfil:rounded-lg mfil:bg-muted mfil:p-3'>
                                        <dt className='mfil:text-xs mfil:text-muted-foreground'>{label}</dt>
                                        <dd className='mfil:text-lg mfil:font-semibold'>{value}</dd>
                                    </div>
                                ))}
                            </dl>
                        )}
                    </Card>
                </div>

                <Card title='Space of each user' icon={Users}>
                    <div className='mfil:space-y-3'>
                        <Input placeholder='Search a user' value={people} onChange={(e) => (setPeople(e.target.value), setUsersPage(1))} />
                        <p className='mfil:text-xs mfil:text-muted-foreground'>Empty: the space set above. In MB.</p>
                        {data?.users.data.map((user) => (
                            <div key={user.id} className='mfil:flex mfil:flex-wrap mfil:items-center mfil:gap-3 mfil:text-sm'>
                                <span className='mfil:min-w-40 mfil:flex-1'>
                                    <strong>{user.username}</strong> <small className='mfil:text-muted-foreground'>{user.email}</small>
                                </span>
                                <span className='mfil:text-muted-foreground'>
                                    {user.files} · {bytesToString(user.used)}
                                </span>
                                <span className='mfil:w-32'>
                                    <Input
                                        placeholder='Default'
                                        inputMode='numeric'
                                        value={limits[user.id] ?? (user.quota === null ? '' : String(Math.round(user.quota / 1048576)))}
                                        onChange={(e) => setLimits({ ...limits, [user.id]: e.target.value })}
                                    />
                                </span>
                                <Button.Text
                                    size='small'
                                    disabled={busy !== null}
                                    onClick={() => {
                                        const value = (limits[user.id] ?? '').trim();
                                        void run(`u${user.id}`, () => http.put(`${ADMIN}/users/${user.id}`, { quota_mb: value === '' ? null : parseInt(value, 10) }), `The space of ${user.username} was saved.`);
                                    }}
                                >
                                    Save
                                </Button.Text>
                            </div>
                        ))}
                        <Pager page={data?.users.page ?? 1} pages={data?.users.pages ?? 1} onPage={setUsersPage} />
                    </div>
                </Card>

                <Card title='Every file' icon={Search}>
                    <div className='mfil:space-y-3'>
                        <Input placeholder='Search a file or a user' value={search} onChange={(e) => (setSearch(e.target.value), setPage(1))} />
                        {data?.files.data.length === 0 && <p className='mfil:text-sm mfil:text-muted-foreground'>No file.</p>}
                        {data?.files.data.map((file) => (
                            <div key={file.id} className='mfil:flex mfil:flex-wrap mfil:items-center mfil:gap-3 mfil:text-sm'>
                                <a href={file.url} target='_blank' rel='noopener noreferrer' className='mfil:min-w-40 mfil:flex-1 mfil:truncate mfil:hover:underline'>
                                    {file.folder ? `${file.folder}/` : ''}
                                    {file.name}
                                </a>
                                <span className='mfil:text-muted-foreground'>{file.owner ?? '—'}</span>
                                <span className='mfil:text-muted-foreground'>{bytesToString(file.size)}</span>
                                <Badge tone={file.public ? 'success' : 'neutral'} size='sm' variant='soft'>
                                    {file.public ? 'Public' : 'Private'}
                                </Badge>
                                <Button.Danger
                                    size='small'
                                    disabled={busy !== null}
                                    onClick={() => window.confirm(`Remove ${file.name}?`) && void run(`f${file.id}`, () => http.delete(`${ADMIN}/files/${file.id}`), 'The file was removed.')}
                                >
                                    <Trash2 className='mfil:size-4' />
                                </Button.Danger>
                            </div>
                        ))}
                        <Pager page={data?.files.page ?? 1} pages={data?.files.pages ?? 1} onPage={setPage} />
                    </div>
                </Card>
            </div>
        </PageContentBlock>
    );
}

function Pager({ page, pages, onPage }: { page: number; pages: number; onPage: (page: number) => void }) {
    if (pages <= 1) return null;
    return (
        <div className='mfil:flex mfil:items-center mfil:justify-end mfil:gap-2 mfil:text-sm'>
            <Button.Text size='small' disabled={page <= 1} onClick={() => onPage(page - 1)}>
                Previous
            </Button.Text>
            <span>
                {page} / {pages}
            </span>
            <Button.Text size='small' disabled={page >= pages} onClick={() => onPage(page + 1)}>
                Next
            </Button.Text>
        </div>
    );
}
