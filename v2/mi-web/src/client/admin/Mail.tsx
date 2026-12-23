import { Alert, Badge, Button, Card, Input, PageContentBlock, type ScreenComponentProps } from '@pterodactyl/sdk';
import { KeyRound, Mail as MailIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { CopyButton, Field, useAdminPage, useT } from '../shared';

interface Page {
    hostname: string;
    webmail: string;
    max_boxes: number;
    quota_mb: number;
    has_token: boolean;
    agent: { online: boolean; version?: string; running?: boolean; certificate?: boolean; outbound_25?: boolean; ip?: string; errors?: string[] } | null;
    domains: number;
    boxes: number;
    agent_url: string;
}

/** The mail server: its names, the limits of the sites, its agent and its key. */
export default function Mail(_props: ScreenComponentProps) {
    const { t } = useT();
    const { data, query, busy, send, refetch } = useAdminPage<Page>('/mail');
    const [form, setForm] = useState({ hostname: '', webmail: '', max_boxes: '5', quota_mb: '1024' });
    const [token, setToken] = useState<string | null>(null);

    useEffect(() => {
        if (data) {
            setForm({ hostname: data.hostname, webmail: data.webmail, max_boxes: String(data.max_boxes), quota_mb: String(data.quota_mb) });
        }
    }, [data]);

    const agent = data?.agent;

    return (
        <PageContentBlock title={t('ui.admin.mail')}>
            {query.isError && <Alert type='danger'>{t('ui.load_failed')}</Alert>}
            <div className='mweb:space-y-6'>
                <Card title={t('ui.admin.mail')} icon={MailIcon} loading={query.isLoading} actions={data && <Badge size='sm' tone='neutral'>{t('ui.admin.mail_counts', { domains: data.domains, boxes: data.boxes })}</Badge>}>
                    {data && (
                        <div className='mweb:grid mweb:gap-3 md:mweb:grid-cols-2'>
                            <Field label={t('ui.admin.mail_hostname')} hint={t('ui.admin.mail_hostname_help')}>
                                <Input value={form.hostname} placeholder='mail.monsite.fr' onChange={(event) => setForm({ ...form, hostname: event.target.value })} />
                            </Field>
                            <Field label={t('ui.admin.mail_webmail')}>
                                <Input value={form.webmail} placeholder='webmail.monsite.fr' onChange={(event) => setForm({ ...form, webmail: event.target.value })} />
                            </Field>
                            <Field label={t('ui.admin.mail_max_boxes')}>
                                <Input type='number' min={1} max={100} value={form.max_boxes} onChange={(event) => setForm({ ...form, max_boxes: event.target.value })} />
                            </Field>
                            <Field label={t('ui.admin.mail_quota')}>
                                <Input type='number' min={50} value={form.quota_mb} onChange={(event) => setForm({ ...form, quota_mb: event.target.value })} />
                            </Field>
                            <div className='md:mweb:col-span-2'>
                                <Button isLoading={busy === 'settings'} onClick={() => send('settings', 'post', '/settings', { ...form, max_boxes: Number(form.max_boxes), quota_mb: Number(form.quota_mb) }, t('ui.saved'))}>
                                    {t('ui.save')}
                                </Button>
                            </div>
                        </div>
                    )}
                </Card>

                {data && (
                    <Card title={t('ui.admin.mail_agent')} icon={KeyRound}>
                        <div className='mweb:space-y-3 mweb:text-sm'>
                            <div className='mweb:flex mweb:flex-wrap mweb:gap-2'>
                                <Badge variant='soft' tone={agent?.online ? 'success' : 'neutral'}>
                                    {agent?.online ? t('ui.admin.agent_online', { version: agent.version ?? '?' }) : t('ui.admin.agent_offline')}
                                </Badge>
                                {agent?.online && (
                                    <>
                                        <Badge variant='soft' tone={agent.certificate ? 'success' : 'warning'}>
                                            {agent.certificate ? t('ui.admin.mail_cert_ok') : t('ui.admin.mail_cert_missing')}
                                        </Badge>
                                        {agent.outbound_25 === false && (
                                            <Badge variant='soft' tone='danger'>
                                                {t('ui.admin.mail_port25')}
                                            </Badge>
                                        )}
                                    </>
                                )}
                            </div>
                            {(agent?.errors ?? []).map((error, index) => (
                                <p key={index} className='mweb:text-xs mweb:text-destructive'>
                                    {error}
                                </p>
                            ))}
                            <p className='mweb:text-muted-foreground'>{t('ui.admin.mail_agent_help')}</p>
                            <p>
                                <code>{data.agent_url}</code> <CopyButton value={data.agent_url} />
                            </p>
                            {token && (
                                <Alert type='warning'>
                                    <p>{t('ui.admin.token_once')}</p>
                                    <p className='mweb:mt-1 mweb:break-all'>
                                        <code>{token}</code> <CopyButton value={token} />
                                    </p>
                                </Alert>
                            )}
                            <Button
                                isSecondary
                                isLoading={busy === 'token'}
                                onClick={async () => {
                                    if (data.has_token && !window.confirm(t('ui.admin.token_confirm'))) {
                                        return;
                                    }
                                    const answer = await send<{ token: string }>('token', 'post', '/token', undefined, undefined, true);
                                    if (answer) {
                                        setToken(answer.token);
                                        void refetch();
                                    }
                                }}
                            >
                                {data.has_token ? t('ui.admin.token_new') : t('ui.admin.token_create')}
                            </Button>
                        </div>
                    </Card>
                )}
            </div>
        </PageContentBlock>
    );
}
