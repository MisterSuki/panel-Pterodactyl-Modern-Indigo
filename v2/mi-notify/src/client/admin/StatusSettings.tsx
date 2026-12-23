import { Button, Card, Input, PageContentBlock, Switch, http, toast, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { Activity, ExternalLink } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ADMIN, errorToast, getAdmin, keys, type StatusConfig } from '../api';

/** The public status page of the panel (/status), as on 1.x: open or not, its title, what it shows. */
export default function StatusSettings(_: ScreenComponentProps) {
    const query = useQuery({ queryKey: keys.admin, queryFn: getAdmin });
    const [config, setConfig] = useState<StatusConfig | null>(null);
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        if (query.data) setConfig(query.data.status);
    }, [query.data]);

    const save = async () => {
        if (!config) return;
        setBusy(true);
        try {
            await http.put(`${ADMIN}/status`, config);
            toast.success('The status page was saved.');
            await query.refetch();
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(false);
        }
    };

    const set = <K extends keyof StatusConfig>(key: K, value: StatusConfig[K]) => setConfig((current) => (current ? { ...current, [key]: value } : current));

    return (
        <PageContentBlock title='Status page'>
            <Card title='Status page' icon={Activity} loading={!config}>
                {config && (
                    <div className='mntf:max-w-xl mntf:space-y-5'>
                        <p className='mntf:text-sm mntf:text-muted-foreground'>
                            A public page, without an account, that shows whether the panel and the nodes answer, their availability over the last days, the maintenances and the public announcements.
                        </p>
                        <Switch checked={config.enabled} onChange={(value) => set('enabled', value)} label='Open the status page' />
                        <label className='mntf:block mntf:space-y-1'>
                            <span className='mntf:text-sm mntf:font-medium'>Title</span>
                            <Input value={config.title} maxLength={80} placeholder='The name of the panel' onChange={(event) => set('title', event.target.value)} />
                        </label>
                        <Switch checked={config.show_nodes} onChange={(value) => set('show_nodes', value)} label='Show the nodes of the game servers' />
                        <Switch checked={config.show_vps} onChange={(value) => set('show_vps', value)} label='Show the Proxmox nodes of the VPS' />
                        <div className='mntf:flex mntf:flex-wrap mntf:items-center mntf:gap-3'>
                            <Button isLoading={busy} disabled={busy} onClick={save}>
                                Save
                            </Button>
                            {query.data?.status.enabled && (
                                <a href='/status' target='_blank' rel='noreferrer' className='mntf:flex mntf:items-center mntf:gap-1 mntf:text-sm mntf:text-primary'>
                                    <span>Open the page</span>
                                    <ExternalLink className='mntf:size-3.5' />
                                </a>
                            )}
                        </div>
                    </div>
                )}
            </Card>
        </PageContentBlock>
    );
}
