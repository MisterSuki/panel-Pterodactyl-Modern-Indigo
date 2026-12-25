import { Alert, Button, Card, CopyOnClick, Input, Select, httpErrorToHuman, toast } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { Terminal } from 'lucide-react';
import { useState } from 'react';
import { getNodeOptions, makeNodeCommand } from '../api';
import { Field, useT } from '../shared';

/**
 * On the Nodes page: a command to run as root on a new machine. It installs Docker and Wings, creates the node here
 * with the address, memory and disk of the machine, adds the ports of the servers, then starts Wings.
 */
export default function NodeInstall() {
    const { t } = useT();
    const [open, setOpen] = useState(false);
    const [showOptions, setShowOptions] = useState(false);
    const options = useQuery({ queryKey: ['mi-install', 'node-options'], queryFn: getNodeOptions, enabled: open });
    const [node, setNode] = useState({ name: 'Node', location_id: null as number | null, fqdn: '', ports: '25565-25600' });
    const [command, setCommand] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const make = async () => {
        setBusy(true);
        try {
            setCommand((await makeNodeCommand(node)).command);
        } catch (error) {
            toast.error(httpErrorToHuman(error));
        } finally {
            setBusy(false);
        }
    };

    return (
        <Card
            title={t('ui.node_title')}
            icon={Terminal}
            className='minst:mb-6'
            actions={
                open ? (
                    <Button.Text size='small' onClick={() => setOpen(false)}>
                        {t('ui.hide_form')}
                    </Button.Text>
                ) : (
                    <Button
                        size='small'
                        isLoading={busy}
                        onClick={() => {
                            setOpen(true);
                            void make();
                        }}
                    >
                        {t('ui.make_command')}
                    </Button>
                )
            }
        >
            <p className='minst:text-sm minst:text-muted-foreground'>{t('ui.node_help')}</p>
            {open && (
                <form
                    className='minst:mt-4 minst:space-y-4'
                    onSubmit={(event) => {
                        event.preventDefault();
                        void make();
                    }}
                >
                    {command !== null && (
                        <div className='minst:space-y-3'>
                            <Alert type='info'>{t('ui.node_command_help')}</Alert>
                            <CopyOnClick text={command}>
                                <code className='minst:block minst:cursor-pointer minst:break-all minst:rounded-md minst:bg-muted minst:p-3 minst:text-xs' data-no-translate>
                                    {command}
                                </code>
                            </CopyOnClick>
                        </div>
                    )}
                    <Button.Text size='small' type='button' onClick={() => setShowOptions(!showOptions)}>
                        {showOptions ? t('ui.hide_options') : t('ui.show_options')}
                    </Button.Text>
                    {showOptions && (
                        <div className='minst:space-y-4'>
                            <div className='minst:grid minst:gap-4 minst:sm:grid-cols-2'>
                                <Field label={t('ui.name')}>
                                    <Input value={node.name} onChange={(event) => setNode({ ...node, name: event.currentTarget.value })} />
                                </Field>
                                <Field label={t('ui.location')}>
                                    <Select
                                        value={node.location_id === null ? '' : String(node.location_id)}
                                        onChange={(value) => setNode({ ...node, location_id: value === '' ? null : Number(value) })}
                                        options={[
                                            { value: '', label: t('ui.location_auto') },
                                            ...(options.data?.locations ?? []).map((location) => ({ value: String(location.id), label: location.name })),
                                        ]}
                                    />
                                </Field>
                                <Field label={t('ui.fqdn')}>
                                    <Input value={node.fqdn} placeholder='node1.monsite.fr' onChange={(event) => setNode({ ...node, fqdn: event.currentTarget.value })} />
                                </Field>
                                <Field label={t('ui.ports')}>
                                    <Input value={node.ports} placeholder='25565-25600' onChange={(event) => setNode({ ...node, ports: event.currentTarget.value })} />
                                </Field>
                            </div>
                            <p className='minst:text-xs minst:text-muted-foreground'>{t('ui.fqdn_help')}</p>
                            <Button type='submit' isLoading={busy} disabled={busy || node.name.trim() === ''}>
                                {command === null ? t('ui.make_command') : t('ui.make_command_again')}
                            </Button>
                        </div>
                    )}
                </form>
            )}
        </Card>
    );
}
