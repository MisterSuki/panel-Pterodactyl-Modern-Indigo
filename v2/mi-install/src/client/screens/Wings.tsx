import { Button, Card, httpErrorToHuman, toast, useCurrentResource, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Download } from 'lucide-react';
import { useState } from 'react';
import { getWings, startWings } from '../api';
import { SshFields, TaskLog, emptySsh, useT } from '../shared';

/** The "Install Wings" tab of a node, as on 1.x: the panel installs Docker and Wings on its machine over SSH. */
export default function Wings({ data }: ScreenComponentProps) {
    const { t } = useT();
    const resource = useCurrentResource();
    const node = Number(data.params.id ?? (resource?.kind === 'admin.node' ? resource.resource.attributes.id : 0));
    const fqdn = resource?.kind === 'admin.node' ? String(resource.resource.attributes.fqdn ?? '') : '';
    const client = useQueryClient();
    const key = ['mi-install', 'wings', node];
    const status = useQuery({
        queryKey: key,
        queryFn: () => getWings(node),
        enabled: node > 0,
        refetchInterval: (query) => (query.state.data?.state === 'running' ? 2000 : false),
    });
    const [form, setForm] = useState({ ...emptySsh, host: fqdn });
    const [busy, setBusy] = useState(false);
    const running = status.data?.state === 'running';

    const start = async () => {
        setBusy(true);
        try {
            client.setQueryData(key, await startWings(node, form));
            setForm((current) => ({ ...current, password: '' }));
        } catch (error) {
            toast.error(httpErrorToHuman(error));
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className='minst:space-y-6'>
            <Card title={t('ui.wings_title')} icon={Download}>
                <p className='minst:mb-4 minst:text-sm minst:text-muted-foreground'>{t('ui.wings_help')}</p>
                {!running && (
                    <form
                        className='minst:space-y-4'
                        onSubmit={(event) => {
                            event.preventDefault();
                            void start();
                        }}
                    >
                        <SshFields value={form} onChange={setForm} />
                        <Button type='submit' isLoading={busy} disabled={busy || form.host.trim() === '' || (form.method === 'password' && form.password === '')}>
                            {status.data?.state === 'idle' || !status.data ? t('ui.start') : t('ui.again')}
                        </Button>
                    </form>
                )}
            </Card>
            {status.data && status.data.state !== 'idle' && (
                <Card title={t('ui.log')}>
                    <TaskLog status={status.data} />
                </Card>
            )}
        </div>
    );
}
