import { Alert, Button, Card, CopyOnClick, Input, Select, httpErrorToHuman, toast } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { Server } from 'lucide-react';
import { useState } from 'react';
import { getDatabaseHost, makeDatabaseHostCommand } from '../api';
import { Field, useT } from '../shared';

/**
 * On the Database Hosts page: a command to run as root on the machine of the databases. It installs MariaDB, creates
 * the user, then adds the host here by itself.
 */
export default function DatabaseHostInstall() {
    const { t } = useT();
    const status = useQuery({ queryKey: ['mi-install', 'database-host'], queryFn: getDatabaseHost });
    const [open, setOpen] = useState(false);
    const [showOptions, setShowOptions] = useState(false);
    const [host, setHost] = useState({ name: 'MariaDB', node_id: null as number | null, db_host: '', db_user: 'pterodactyl' });
    const [command, setCommand] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const make = async () => {
        setBusy(true);
        try {
            setCommand((await makeDatabaseHostCommand(host)).command);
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
            <p className='minst:text-sm minst:text-muted-foreground'>{t('ui.database_help')}</p>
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
                            <Alert type='info'>{t('ui.command_help')}</Alert>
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
                                    <Input value={host.name} onChange={(event) => setHost({ ...host, name: event.currentTarget.value })} />
                                </Field>
                                <Field label={t('ui.node')}>
                                    <Select
                                        value={host.node_id === null ? '' : String(host.node_id)}
                                        onChange={(value) => setHost({ ...host, node_id: value === '' ? null : Number(value) })}
                                        options={[{ value: '', label: t('ui.no_node') }, ...(status.data?.nodes ?? []).map((node) => ({ value: String(node.id), label: node.name }))]}
                                    />
                                </Field>
                                <Field label={t('ui.db_host_command')}>
                                    <Input value={host.db_host} placeholder='203.0.113.42' onChange={(event) => setHost({ ...host, db_host: event.currentTarget.value })} />
                                </Field>
                                <Field label={t('ui.db_user')}>
                                    <Input value={host.db_user} onChange={(event) => setHost({ ...host, db_user: event.currentTarget.value })} />
                                </Field>
                            </div>
                            <Button type='submit' isLoading={busy} disabled={busy || host.name.trim() === '' || host.db_user.trim() === ''}>
                                {command === null ? t('ui.make_command') : t('ui.make_command_again')}
                            </Button>
                        </div>
                    )}
                </form>
            )}
        </Card>
    );
}
