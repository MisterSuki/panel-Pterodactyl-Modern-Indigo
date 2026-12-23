import { Alert, Badge, Button, Card, Input, PageContentBlock, Select, type ScreenComponentProps } from '@pterodactyl/sdk';
import { Globe, Plus, Server, Settings2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Field, SimpleTable, cell, useAdminPage, useT } from '../shared';

interface Agent {
    online: boolean;
    version?: string;
    at?: number;
}

interface Page {
    eggs: { id: number; name: string }[];
    email: string;
    max_domains: number;
    nodes: { id: number; name: string; fqdn: string; agent: Agent | null }[];
    domains: { id: number; hostname: string; server: string | null; identifier: string | null; own: boolean; ready: boolean; ssl: string; ssl_error: string | null }[];
}

const SSL_TONE: Record<string, 'success' | 'warning' | 'danger'> = { active: 'success', pending: 'warning', failed: 'danger' };

/** The websites: their eggs, the web agent of each node, every domain, and making a site for someone. */
export default function Websites(_props: ScreenComponentProps) {
    const { t } = useT();
    const { data, query, busy, send, refetch } = useAdminPage<Page>('/websites');
    const [settings, setSettings] = useState({ email: '', max_domains: '3' });
    const [site, setSite] = useState({ name: '', user: '', memory: '512', disk: '2048', cpu: '100', node_id: '' });

    useEffect(() => {
        if (data) {
            setSettings({ email: data.email, max_domains: String(data.max_domains) });
        }
    }, [data]);

    return (
        <PageContentBlock title={t('ui.admin.websites')}>
            {query.isError && <Alert type='danger'>{t('ui.load_failed')}</Alert>}
            <div className='mweb:space-y-6'>
                <Card
                    title={t('ui.admin.eggs')}
                    icon={Server}
                    loading={query.isLoading}
                    actions={
                        <Button
                            size='small'
                            isSecondary
                            isLoading={busy === 'eggs'}
                            onClick={async () => {
                                if (await send('eggs', 'post', '/eggs', undefined, t('ui.admin.eggs_done'), true)) {
                                    void refetch();
                                }
                            }}
                        >
                            {data?.eggs.length ? t('ui.admin.eggs_update') : t('ui.admin.eggs_install')}
                        </Button>
                    }
                >
                    {data && (
                        <div className='mweb:space-y-3'>
                            {data.eggs.length === 0 ? (
                                <p className='mweb:text-sm mweb:text-muted-foreground'>{t('ui.admin.eggs_none')}</p>
                            ) : (
                                <div className='mweb:flex mweb:flex-wrap mweb:gap-2'>
                                    {data.eggs.map((egg) => (
                                        <Badge key={egg.id} tone='accent' variant='soft'>
                                            {egg.name}
                                        </Badge>
                                    ))}
                                </div>
                            )}
                            <SimpleTable head={[t('ui.admin.node'), t('ui.admin.agent'), '']}>
                                {data.nodes.map((node) => (
                                    <tr key={node.id}>
                                        <td className={cell}>
                                            {node.name} <span className='mweb:text-xs mweb:text-muted-foreground'>{node.fqdn}</span>
                                        </td>
                                        <td className={cell}>
                                            <Badge size='sm' variant='soft' tone={node.agent?.online ? 'success' : 'neutral'}>
                                                {node.agent?.online ? t('ui.admin.agent_online', { version: node.agent.version ?? '?' }) : t('ui.admin.agent_offline')}
                                            </Badge>
                                        </td>
                                        <td className={cell} />
                                    </tr>
                                ))}
                            </SimpleTable>
                            <p className='mweb:text-xs mweb:text-muted-foreground'>{t('ui.admin.agent_help')}</p>
                        </div>
                    )}
                </Card>

                {data && (
                    <Card title={t('ui.admin.new_site')} icon={Plus}>
                        <div className='mweb:grid mweb:gap-3 mweb:md:grid-cols-3'>
                            <Field label={t('ui.admin.site_name')}>
                                <Input value={site.name} maxLength={60} onChange={(event) => setSite({ ...site, name: event.target.value })} />
                            </Field>
                            <Field label={t('ui.admin.owner')} hint={t('ui.admin.owner_help')}>
                                <Input value={site.user} onChange={(event) => setSite({ ...site, user: event.target.value })} />
                            </Field>
                            <Field label={t('ui.admin.node')}>
                                <Select value={site.node_id} onChange={(value) => setSite({ ...site, node_id: String(value) })} options={[{ value: '', label: t('ui.admin.any_node') }, ...data.nodes.map((node) => ({ value: String(node.id), label: node.name }))]} />
                            </Field>
                            <Field label={t('ui.admin.memory')}>
                                <Input type='number' min={64} value={site.memory} onChange={(event) => setSite({ ...site, memory: event.target.value })} />
                            </Field>
                            <Field label={t('ui.admin.disk')}>
                                <Input type='number' min={64} value={site.disk} onChange={(event) => setSite({ ...site, disk: event.target.value })} />
                            </Field>
                            <Field label={t('ui.admin.cpu')}>
                                <Input type='number' min={0} value={site.cpu} onChange={(event) => setSite({ ...site, cpu: event.target.value })} />
                            </Field>
                        </div>
                        <Button
                            className='mweb:mt-4'
                            isLoading={busy === 'create'}
                            disabled={data.eggs.length === 0 || site.name.trim() === '' || site.user.trim() === ''}
                            onClick={async () => {
                                const created = await send<{ identifier: string; owner: string }>(
                                    'create',
                                    'post',
                                    '',
                                    { ...site, memory: Number(site.memory), disk: Number(site.disk), cpu: Number(site.cpu), node_id: site.node_id === '' ? null : Number(site.node_id) },
                                    undefined,
                                    true,
                                );
                                if (created) {
                                    window.alert(t('ui.admin.site_created', { identifier: created.identifier, owner: created.owner }));
                                    setSite({ ...site, name: '', user: '' });
                                    void refetch();
                                }
                            }}
                        >
                            {t('ui.admin.create_site')}
                        </Button>
                    </Card>
                )}

                {data && (
                    <Card title={t('ui.admin.settings')} icon={Settings2}>
                        <div className='mweb:grid mweb:items-end mweb:gap-3 mweb:md:grid-cols-[1fr_10rem_auto]'>
                            <Field label={t('ui.admin.acme_email')} hint={t('ui.admin.acme_email_help')}>
                                <Input type='email' value={settings.email} onChange={(event) => setSettings({ ...settings, email: event.target.value })} />
                            </Field>
                            <Field label={t('ui.admin.max_domains')}>
                                <Input type='number' min={1} max={50} value={settings.max_domains} onChange={(event) => setSettings({ ...settings, max_domains: event.target.value })} />
                            </Field>
                            <Button isLoading={busy === 'settings'} onClick={() => send('settings', 'post', '/settings', { email: settings.email, max_domains: Number(settings.max_domains) }, t('ui.saved'))}>
                                {t('ui.save')}
                            </Button>
                        </div>
                    </Card>
                )}

                {data && data.domains.length > 0 && (
                    <Card title={t('ui.admin.all_domains')} icon={Globe}>
                        <SimpleTable head={[t('ui.admin.domain'), t('ui.admin.server'), t('ui.admin.state')]}>
                            {data.domains.map((domain) => (
                                <tr key={domain.id}>
                                    <td className={cell}>
                                        <code>{domain.hostname}</code>
                                    </td>
                                    <td className={cell}>{domain.server ?? '—'}</td>
                                    <td className={cell}>
                                        {domain.ready ? (
                                            <Badge size='sm' variant='soft' tone={SSL_TONE[domain.ssl] ?? 'warning'}>
                                                {t(`ui.web.ssl.${domain.ssl}`)}
                                            </Badge>
                                        ) : (
                                            <Badge size='sm' variant='soft' tone='warning'>
                                                {t('ui.web.dns_waiting')}
                                            </Badge>
                                        )}
                                        {domain.ssl_error && <p className='mweb:text-xs mweb:text-destructive'>{domain.ssl_error}</p>}
                                    </td>
                                </tr>
                            ))}
                        </SimpleTable>
                    </Card>
                )}
            </div>
        </PageContentBlock>
    );
}
