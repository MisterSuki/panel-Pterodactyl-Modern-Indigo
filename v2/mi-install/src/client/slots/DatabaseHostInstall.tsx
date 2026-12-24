import { Button, Card, Input, PanelLink, Select, httpErrorToHuman, toast } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Server } from 'lucide-react';
import { useState } from 'react';
import { getDatabaseHost, startDatabaseHost } from '../api';
import { Field, SshFields, TaskLog, emptySsh, useT } from '../shared';

const key = ['mi-install', 'database-host'];

/** On the Database Hosts page, as on 1.x: makes a MariaDB host on a machine over SSH, then adds it here. */
export default function DatabaseHostInstall() {
    const { t } = useT();
    const client = useQueryClient();
    const status = useQuery({ queryKey: key, queryFn: getDatabaseHost, refetchInterval: (query) => (query.state.data?.state === 'running' ? 2000 : false) });
    const [open, setOpen] = useState(false);
    const [ssh, setSsh] = useState(emptySsh);
    const [host, setHost] = useState({ name: 'MariaDB', node_id: null as number | null, db_host: '', db_user: 'pterodactyl' });
    const [busy, setBusy] = useState(false);
    const data = status.data;
    const running = data?.state === 'running';
    const shown = open || running || (data !== undefined && data.state !== 'idle');

    const start = async () => {
        setBusy(true);
        try {
            client.setQueryData(key, { ...(await startDatabaseHost({ ...ssh, ...host })), nodes: data?.nodes });
            setSsh((current) => ({ ...current, password: '' }));
            void client.invalidateQueries();
        } catch (error) {
            toast.error(httpErrorToHuman(error));
        } finally {
            setBusy(false);
        }
    };

    return (
        <Card
            title={t('ui.database_title')}
            icon={Server}
            className='minst:mb-6'
            actions={
                !running && (
                    <Button.Text size='small' onClick={() => setOpen(!shown)}>
                        {shown ? t('ui.hide_form') : t('ui.show_form')}
                    </Button.Text>
                )
            }
        >
            <p className='minst:text-sm minst:text-muted-foreground'>{t('ui.database_help')}</p>
            {shown && (
                <div className='minst:mt-4 minst:space-y-6'>
                    {!running && (
                        <form
                            className='minst:space-y-4'
                            onSubmit={(event) => {
                                event.preventDefault();
                                void start();
                            }}
                        >
                            <SshFields value={ssh} onChange={setSsh} />
                            <div className='minst:grid minst:gap-4 minst:sm:grid-cols-2'>
                                <Field label={t('ui.name')}>
                                    <Input value={host.name} onChange={(event) => setHost({ ...host, name: event.currentTarget.value })} />
                                </Field>
                                <Field label={t('ui.node')}>
                                    <Select
                                        value={host.node_id === null ? '' : String(host.node_id)}
                                        onChange={(value) => setHost({ ...host, node_id: value === '' ? null : Number(value) })}
                                        options={[{ value: '', label: t('ui.no_node') }, ...(data?.nodes ?? []).map((node) => ({ value: String(node.id), label: node.name }))]}
                                    />
                                </Field>
                                <Field label={t('ui.db_host')}>
                                    <Input value={host.db_host} placeholder={ssh.host} onChange={(event) => setHost({ ...host, db_host: event.currentTarget.value })} />
                                </Field>
                                <Field label={t('ui.db_user')}>
                                    <Input value={host.db_user} onChange={(event) => setHost({ ...host, db_user: event.currentTarget.value })} />
                                </Field>
                            </div>
                            <Button type='submit' isLoading={busy} disabled={busy || ssh.host.trim() === '' || (ssh.method === 'password' && ssh.password === '')}>
                                {data?.state === 'idle' || !data ? t('ui.start') : t('ui.again')}
                            </Button>
                        </form>
                    )}
                    {data && <TaskLog status={data} />}
                    {data?.state === 'done' && data.host_id && (
                        <PanelLink destination={{ to: '/panel/databases/$id', params: { id: String(data.host_id) } }} className='minst:text-sm minst:text-primary'>
                            {t('ui.open_host')}
                        </PanelLink>
                    )}
                </div>
            )}
        </Card>
    );
}
