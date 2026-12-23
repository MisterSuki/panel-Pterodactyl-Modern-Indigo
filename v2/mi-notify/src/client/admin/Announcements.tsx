import { Badge, Button, Card, Checkbox, Input, PageContentBlock, Select, Switch, TextArea, http, toast, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { CalendarClock, Megaphone, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ADMIN, errorToast, getAdmin, keys, when, type Kind } from '../api';

const KINDS: { value: Kind; label: string }[] = [
    { value: 'info', label: 'Information' },
    { value: 'maintenance', label: 'Maintenance' },
    { value: 'update', label: 'Panel update' },
    { value: 'warning', label: 'Notice' },
    { value: 'danger', label: 'Incident' },
    { value: 'success', label: 'Resolved' },
];

const TONE: Record<string, 'info' | 'warning' | 'danger' | 'success' | 'neutral'> = {
    info: 'info',
    maintenance: 'warning',
    update: 'info',
    warning: 'warning',
    danger: 'danger',
    success: 'success',
    active: 'warning',
    upcoming: 'info',
    over: 'neutral',
};

/** "YYYY-MM-DDTHH:mm" in local time, for the date fields. */
const local = (date: Date) => new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16);

/** The announcements to every user and the maintenances of the status page, as on 1.x. */
export default function Announcements(_: ScreenComponentProps) {
    const query = useQuery({ queryKey: keys.admin, queryFn: getAdmin });
    const data = query.data;
    const [busy, setBusy] = useState<string | null>(null);

    const [kind, setKind] = useState<Kind>('info');
    const [title, setTitle] = useState('');
    const [body, setBody] = useState('');
    const [url, setUrl] = useState('');
    const [isPublic, setPublic] = useState(false);

    const [mTitle, setMTitle] = useState('');
    const [mBody, setMBody] = useState('');
    const [start, setStart] = useState(() => local(new Date()));
    const [end, setEnd] = useState(() => local(new Date(Date.now() + 3600_000)));
    const [components, setComponents] = useState<string[]>(['panel']);
    const [notify, setNotify] = useState(true);

    const run = async (id: string, action: () => Promise<unknown>, done: string, after?: () => void) => {
        setBusy(id);
        try {
            await action();
            toast.success(done);
            after?.();
            await query.refetch();
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(null);
        }
    };

    const send = () =>
        run('send', () => http.post(`${ADMIN}/announcements`, { kind, title, body: body || null, url: url || null, public: isPublic }), 'The announcement was sent to every user.', () => {
            setTitle('');
            setBody('');
            setUrl('');
        });

    const plan = () =>
        run(
            'plan',
            () => http.post(`${ADMIN}/maintenances`, { title: mTitle, body: mBody || null, starts_at: start, ends_at: end, components, notify }),
            'The maintenance was saved: the status page shows it.',
            () => {
                setMTitle('');
                setMBody('');
            },
        );

    return (
        <PageContentBlock title='Announcements'>
            <div className='mntf:grid mntf:gap-6 mntf:xl:grid-cols-2'>
                <Card title='New announcement' icon={Megaphone}>
                    <div className='mntf:space-y-4'>
                        <p className='mntf:text-sm mntf:text-muted-foreground'>It shows in the bell of every user, and on their phones.</p>
                        <label className='mntf:block mntf:space-y-1'>
                            <span className='mntf:text-sm mntf:font-medium'>Type</span>
                            <Select value={kind} onChange={(value) => setKind(value as Kind)} options={KINDS} />
                        </label>
                        <label className='mntf:block mntf:space-y-1'>
                            <span className='mntf:text-sm mntf:font-medium'>Title</span>
                            <Input value={title} maxLength={191} onChange={(event) => setTitle(event.target.value)} />
                        </label>
                        <label className='mntf:block mntf:space-y-1'>
                            <span className='mntf:text-sm mntf:font-medium'>Message</span>
                            <TextArea value={body} maxLength={2000} rows={3} onChange={(event) => setBody(event.target.value)} />
                        </label>
                        <label className='mntf:block mntf:space-y-1'>
                            <span className='mntf:text-sm mntf:font-medium'>Link (optional)</span>
                            <Input value={url} placeholder='/server/… or https://…' onChange={(event) => setUrl(event.target.value)} />
                        </label>
                        <Switch checked={isPublic} onChange={setPublic} label='Also on the public status page' />
                        <Button isLoading={busy === 'send'} disabled={busy !== null || title.trim() === ''} onClick={send}>
                            Send to every user
                        </Button>
                    </div>
                </Card>

                <Card title='Plan a maintenance' icon={CalendarClock} loading={!data}>
                    {data && (
                        <div className='mntf:space-y-4'>
                            <p className='mntf:text-sm mntf:text-muted-foreground'>The status page shows it, and what it concerns shows "Maintenance" instead of a failure while it runs.</p>
                            <label className='mntf:block mntf:space-y-1'>
                                <span className='mntf:text-sm mntf:font-medium'>Title</span>
                                <Input value={mTitle} maxLength={191} onChange={(event) => setMTitle(event.target.value)} />
                            </label>
                            <label className='mntf:block mntf:space-y-1'>
                                <span className='mntf:text-sm mntf:font-medium'>Message</span>
                                <TextArea value={mBody} maxLength={2000} rows={2} onChange={(event) => setMBody(event.target.value)} />
                            </label>
                            <div className='mntf:grid mntf:gap-4 mntf:sm:grid-cols-2'>
                                <label className='mntf:block mntf:space-y-1'>
                                    <span className='mntf:text-sm mntf:font-medium'>Maintenance start</span>
                                    <Input type='datetime-local' value={start} onChange={(event) => setStart(event.target.value)} />
                                </label>
                                <label className='mntf:block mntf:space-y-1'>
                                    <span className='mntf:text-sm mntf:font-medium'>Maintenance end</span>
                                    <Input type='datetime-local' value={end} onChange={(event) => setEnd(event.target.value)} />
                                </label>
                            </div>
                            <div className='mntf:space-y-2'>
                                <span className='mntf:text-sm mntf:font-medium'>Concerns</span>
                                <div className='mntf:flex mntf:flex-wrap mntf:gap-x-4 mntf:gap-y-2'>
                                    {Object.entries(data.components).map(([key, label]) => (
                                        <label key={key} className='mntf:flex mntf:items-center mntf:gap-2 mntf:text-sm'>
                                            <Checkbox
                                                checked={components.includes(key)}
                                                onChange={() => setComponents((list) => (list.includes(key) ? list.filter((item) => item !== key) : [...list, key]))}
                                            />
                                            <span data-no-translate>{label}</span>
                                        </label>
                                    ))}
                                </div>
                            </div>
                            <Switch checked={notify} onChange={setNotify} label='Tell every user in the bell' />
                            <Button isLoading={busy === 'plan'} disabled={busy !== null || mTitle.trim() === '' || components.length === 0} onClick={plan}>
                                Save the maintenance
                            </Button>
                        </div>
                    )}
                </Card>

                <Card title='Maintenances' loading={!data}>
                    {data && data.maintenances.length === 0 && <p className='mntf:text-sm mntf:text-muted-foreground'>No maintenance in the last 30 days.</p>}
                    <ul className='mntf:divide-y mntf:divide-white/5'>
                        {data?.maintenances.map((item) => (
                            <li key={item.id} className='mntf:flex mntf:flex-wrap mntf:items-center mntf:gap-3 mntf:py-3'>
                                <Badge tone={TONE[item.state]} size='sm' variant='soft'>
                                    {item.state === 'active' ? 'In progress' : item.state === 'upcoming' ? 'Planned' : 'Over'}
                                </Badge>
                                <span className='mntf:min-w-0 mntf:flex-1'>
                                    <span className='mntf:block mntf:text-sm mntf:font-medium' data-no-translate>
                                        {item.title}
                                    </span>
                                    <span className='mntf:block mntf:text-xs mntf:text-muted-foreground' data-no-translate>
                                        {new Date(item.starts_at).toLocaleString()} → {new Date(item.ends_at).toLocaleString()}
                                    </span>
                                </span>
                                {item.state !== 'over' && (
                                    <Button.Text size='small' disabled={busy !== null} onClick={() => run(`end-${item.id}`, () => http.post(`${ADMIN}/maintenances/${item.id}/end`), 'The maintenance is over.')}>
                                        {item.state === 'active' ? 'End now' : 'Cancel'}
                                    </Button.Text>
                                )}
                                <Button.Text size='small' aria-label='Remove' disabled={busy !== null} onClick={() => run(`del-${item.id}`, () => http.delete(`${ADMIN}/maintenances/${item.id}`), 'The maintenance was removed.')}>
                                    <Trash2 className='mntf:size-4' />
                                </Button.Text>
                            </li>
                        ))}
                    </ul>
                </Card>

                <Card title='Sent announcements' loading={!data}>
                    {data && data.announcements.length === 0 && <p className='mntf:text-sm mntf:text-muted-foreground'>No announcement yet.</p>}
                    <ul className='mntf:divide-y mntf:divide-white/5'>
                        {data?.announcements.map((item) => (
                            <li key={item.id} className='mntf:flex mntf:items-start mntf:gap-3 mntf:py-3'>
                                <Badge tone={TONE[item.kind] ?? 'neutral'} size='sm' variant='soft'>
                                    {KINDS.find((kindItem) => kindItem.value === item.kind)?.label ?? item.kind}
                                </Badge>
                                <span className='mntf:min-w-0 mntf:flex-1'>
                                    <span className='mntf:block mntf:text-sm mntf:font-medium' data-no-translate>
                                        {item.title}
                                    </span>
                                    {item.body && (
                                        <span className='mntf:block mntf:text-xs mntf:whitespace-pre-line mntf:text-muted-foreground' data-no-translate>
                                            {item.body}
                                        </span>
                                    )}
                                    <span className='mntf:block mntf:text-[11px] mntf:text-muted-foreground/70'>
                                        {when(item.created_at)}
                                        {item.public ? ' · public' : ''}
                                    </span>
                                </span>
                                <Button.Text size='small' aria-label='Remove' disabled={busy !== null} onClick={() => run(`ann-${item.id}`, () => http.delete(`${ADMIN}/announcements/${item.id}`), 'The announcement was removed.')}>
                                    <Trash2 className='mntf:size-4' />
                                </Button.Text>
                            </li>
                        ))}
                    </ul>
                </Card>
            </div>
        </PageContentBlock>
    );
}
