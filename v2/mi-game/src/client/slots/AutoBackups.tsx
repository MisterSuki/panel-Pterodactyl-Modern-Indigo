import { Alert, Button, Card, Input, Select, Switch, TextArea, fromNow, toast, useCurrentServerUuid, useServerPermission } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { CalendarClock } from 'lucide-react';
import { useEffect, useState } from 'react';
import { deletePlan, errorToast, getPlan, keys, savePlan, type Frequency, type PlanValues } from '../api';

const FREQUENCIES: { value: Frequency; label: string }[] = [
    { value: '6h', label: 'Every 6 hours' },
    { value: '12h', label: 'Every 12 hours' },
    { value: '24h', label: 'Every day' },
    { value: '7d', label: 'Every week' },
];

const HOURS = Array.from({ length: 24 }, (_, h) => ({ value: String(h), label: `${String(h).padStart(2, '0')}:00` }));

/** On the Backups page: the automatic backups of the server, as on 1.x. */
export default function AutoBackups() {
    const uuid = useCurrentServerUuid() ?? '';
    const canRead = useServerPermission('backup.read');
    const canEdit = useServerPermission('backup.create');
    const client = useQueryClient();
    const query = useQuery({ queryKey: keys.plan(uuid), queryFn: () => getPlan(uuid), enabled: Boolean(uuid) && canRead });
    const [values, setValues] = useState<PlanValues | null>(null);
    const [busy, setBusy] = useState<'save' | 'delete' | null>(null);

    const plan = query.data?.plan ?? null;
    const limit = query.data?.limit ?? 0;

    useEffect(() => {
        if (!query.data) return;
        const p = query.data.plan;
        setValues({
            enabled: p?.enabled ?? true,
            frequency: p?.frequency ?? '24h',
            hour: p?.hour ?? 4,
            keep: p?.keep ?? Math.max(1, Math.min(3, query.data.limit)),
            ignored: p?.ignored ?? '',
        });
    }, [query.data]);

    if (!canRead || !query.data || !values) return null;

    const daily = values.frequency === '24h' || values.frequency === '7d';
    const run = async (kind: 'save' | 'delete') => {
        setBusy(kind);
        try {
            const data = kind === 'save' ? await savePlan(uuid, { ...values, hour: daily ? values.hour : null }) : await deletePlan(uuid);
            client.setQueryData(keys.plan(uuid), data);
            toast.success(kind === 'save' ? 'The automatic backups were saved.' : 'The automatic backups were removed.');
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(null);
        }
    };

    return (
        <Card title='Automatic backups' icon={CalendarClock} className='mgam:page-width mgam:mt-6 mgam:mb-6'>
            <p className='mgam:mb-4 mgam:text-sm mgam:text-muted-foreground'>The panel backs the server up by itself, and removes the oldest ones.</p>
            {limit < 1 ? (
                <Alert type='warning'>Backups cannot be created for this server because its backup limit is 0.</Alert>
            ) : (
                <div className='mgam:space-y-4'>
                    {plan?.last_error && <Alert type='danger'>{plan.last_error}</Alert>}
                    {plan && (
                        <div className='mgam:flex mgam:flex-wrap mgam:gap-x-6 mgam:gap-y-1 mgam:text-sm'>
                            <span>
                                <span className='mgam:text-muted-foreground'>Next backup</span>{' '}
                                <strong>{plan.next_run_at ? new Date(plan.next_run_at).toLocaleString() : '—'}</strong>
                            </span>
                            {plan.last_run_at && (
                                <span>
                                    <span className='mgam:text-muted-foreground'>Last backup</span> <strong>{fromNow(plan.last_run_at)}</strong>
                                </span>
                            )}
                        </div>
                    )}
                    <div className='mgam:grid mgam:gap-4 mgam:sm:grid-cols-3'>
                        <label className='mgam:block mgam:space-y-1'>
                            <span className='mgam:text-sm mgam:font-medium'>Frequency</span>
                            <Select value={values.frequency} disabled={!canEdit} onChange={(v) => setValues({ ...values, frequency: v as Frequency })} options={FREQUENCIES} />
                        </label>
                        {daily && (
                            <label className='mgam:block mgam:space-y-1'>
                                <span className='mgam:text-sm mgam:font-medium'>Time of the day</span>
                                <Select value={String(values.hour ?? 4)} disabled={!canEdit} onChange={(v) => setValues({ ...values, hour: Number(v) })} options={HOURS} />
                            </label>
                        )}
                        <label className='mgam:block mgam:space-y-1'>
                            <span className='mgam:text-sm mgam:font-medium'>Backups to keep</span>
                            <Input
                                type='number'
                                min={1}
                                max={limit}
                                disabled={!canEdit}
                                value={values.keep}
                                onChange={(e) => setValues({ ...values, keep: Math.max(1, Math.min(limit, Number(e.target.value) || 1)) })}
                            />
                        </label>
                    </div>
                    <p className='mgam:text-xs mgam:text-muted-foreground'>
                        When there are more, the oldest automatic ones are deleted. Backups made by hand and locked backups are never deleted.
                    </p>
                    <label className='mgam:block mgam:space-y-1'>
                        <span className='mgam:text-sm mgam:font-medium'>Ignored Files & Directories</span>
                        <TextArea rows={3} disabled={!canEdit} value={values.ignored} onChange={(e) => setValues({ ...values, ignored: e.target.value })} />
                        <span className='mgam:text-xs mgam:text-muted-foreground'>One path per line. Leave blank to use the .pteroignore file of the server if there is one.</span>
                    </label>
                    {canEdit && (
                        <div className='mgam:flex mgam:flex-wrap mgam:items-center mgam:justify-between mgam:gap-3'>
                            <label className='mgam:flex mgam:items-center mgam:gap-2 mgam:text-sm'>
                                <Switch checked={values.enabled} onChange={(enabled) => setValues({ ...values, enabled })} />
                                Enabled
                            </label>
                            <div className='mgam:flex mgam:gap-2'>
                                {plan && (
                                    <Button.Danger isSecondary disabled={busy !== null} isLoading={busy === 'delete'} onClick={() => void run('delete')}>
                                        Remove
                                    </Button.Danger>
                                )}
                                <Button disabled={busy !== null} isLoading={busy === 'save'} onClick={() => void run('save')}>
                                    Save
                                </Button>
                            </div>
                        </div>
                    )}
                </div>
            )}
        </Card>
    );
}
