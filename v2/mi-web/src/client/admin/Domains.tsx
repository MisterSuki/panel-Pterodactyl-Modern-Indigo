import { Alert, Badge, Button, Card, Input, PageContentBlock, Select, Switch, TextArea, type ScreenComponentProps } from '@pterodactyl/sdk';
import { Globe, ListChecks, Settings2, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Field, SimpleTable, cell, useAdminPage, useT } from '../shared';

interface Template {
    service: string;
    protocol: string;
    priority: number;
    weight: number;
}

interface Page {
    zones: { id: number; domain: string; provider: string; available: boolean; subdomains: number; set: string[] }[];
    providers: { id: string; name: string; fields: string[] }[];
    blacklist: string;
    templates: Template[];
    default_limit: number;
    custom_domains: boolean;
    limits: { server_id: number; name: string | null; limit: number }[];
    subdomains: { id: number; fqdn: string; server: string | null; records: number }[];
    custom: { id: number; hostname: string; server: string | null; verified: boolean }[];
}

const SECRET_FIELDS = ['token', 'key'];

/** The domains of the panel, the rules of the subdomains, and every subdomain and own domain. */
export default function Domains(_props: ScreenComponentProps) {
    const { t } = useT();
    const { data, query, busy, send } = useAdminPage<Page>('/domains');
    const [editing, setEditing] = useState<number | 'new' | null>(null);
    const [zone, setZone] = useState<Record<string, string>>({ provider: 'cloudflare' });
    const [settings, setSettings] = useState({ blacklist: '', templates: '[]', default_limit: '1', custom_domains: false });
    const [limit, setLimit] = useState({ server: '', limit: '' });

    useEffect(() => {
        if (data) {
            setSettings({ blacklist: data.blacklist, templates: JSON.stringify(data.templates, null, 2), default_limit: String(data.default_limit), custom_domains: data.custom_domains });
        }
    }, [data]);

    const provider = data?.providers.find((item) => item.id === zone.provider);
    const current = typeof editing === 'number' ? data?.zones.find((item) => item.id === editing) : undefined;

    const saveZone = async () => {
        const url = editing === 'new' ? '/zones' : `/zones/${editing}`;
        if (await send(`zone`, 'post', url, zone, t('ui.saved'))) {
            setEditing(null);
            setZone({ provider: 'cloudflare' });
        }
    };

    return (
        <PageContentBlock title={t('ui.admin.domains')}>
            {query.isError && <Alert type='danger'>{t('ui.load_failed')}</Alert>}
            <div className='mweb:space-y-6'>
                <Card
                    title={t('ui.admin.zones')}
                    icon={Globe}
                    loading={query.isLoading}
                    actions={
                        <Button size='small' onClick={() => { setEditing('new'); setZone({ provider: 'cloudflare' }); }}>
                            {t('ui.add')}
                        </Button>
                    }
                >
                    {data && (
                        <div className='mweb:space-y-4'>
                            {editing !== null && (
                                <div className='mweb:grid mweb:gap-3 mweb:rounded-lg mweb:border mweb:border-border mweb:p-4 mweb:md:grid-cols-2'>
                                    {editing === 'new' && (
                                        <Field label={t('ui.admin.domain')}>
                                            <Input value={zone.domain ?? ''} placeholder='monsite.fr' onChange={(event) => setZone({ ...zone, domain: event.target.value })} />
                                        </Field>
                                    )}
                                    <Field label={t('ui.admin.provider')}>
                                        <Select value={zone.provider} onChange={(value) => setZone({ ...zone, provider: String(value) })} options={data.providers.map((item) => ({ value: item.id, label: item.name }))} />
                                    </Field>
                                    {provider?.fields.map((field) => (
                                        <Field key={field} label={t(`ui.admin.fields.${field}`)} hint={current?.set.includes(field) ? t('ui.admin.keep_secret') : undefined}>
                                            <Input
                                                type={SECRET_FIELDS.includes(field) ? 'password' : 'text'}
                                                autoComplete='off'
                                                value={zone[field] ?? ''}
                                                onChange={(event) => setZone({ ...zone, [field]: event.target.value })}
                                            />
                                        </Field>
                                    ))}
                                    <div className='mweb:flex mweb:items-end mweb:gap-2 mweb:md:col-span-2'>
                                        <Button isLoading={busy === 'zone'} onClick={saveZone}>
                                            {t('ui.admin.save_and_test')}
                                        </Button>
                                        <Button.Text onClick={() => setEditing(null)}>{t('ui.cancel')}</Button.Text>
                                    </div>
                                </div>
                            )}
                            {data.zones.length === 0 ? (
                                <p className='mweb:text-sm mweb:text-muted-foreground'>{t('ui.admin.no_zones')}</p>
                            ) : (
                                <SimpleTable head={[t('ui.admin.domain'), t('ui.admin.provider'), t('ui.admin.subdomains'), '']}>
                                    {data.zones.map((item) => (
                                        <tr key={item.id}>
                                            <td className={cell}>
                                                <code>{item.domain}</code>
                                            </td>
                                            <td className={cell}>{data.providers.find((p) => p.id === item.provider)?.name ?? item.provider}</td>
                                            <td className={cell}>{item.subdomains}</td>
                                            <td className={cell + ' mweb:space-x-2 mweb:text-right mweb:whitespace-nowrap'}>
                                                <Switch checked={item.available} onChange={() => send(`toggle-${item.id}`, 'post', `/zones/${item.id}/toggle`)} label={t('ui.admin.available')} />
                                                <Button.Text size='xsmall' isLoading={busy === `test-${item.id}`} onClick={() => send(`test-${item.id}`, 'post', `/zones/${item.id}/test`, undefined, t('ui.admin.test_ok'), true)}>
                                                    {t('ui.admin.test')}
                                                </Button.Text>
                                                <Button.Text size='xsmall' onClick={() => { setEditing(item.id); setZone({ provider: item.provider }); }}>
                                                    {t('ui.edit')}
                                                </Button.Text>
                                                <Button.Danger size='xsmall' isSecondary isLoading={busy === `zdel-${item.id}`} onClick={() => window.confirm(t('ui.admin.delete_zone')) && send(`zdel-${item.id}`, 'delete', `/zones/${item.id}`)}>
                                                    <Trash2 className='mweb:size-4' />
                                                </Button.Danger>
                                            </td>
                                        </tr>
                                    ))}
                                </SimpleTable>
                            )}
                        </div>
                    )}
                </Card>

                {data && (
                    <Card title={t('ui.admin.rules')} icon={Settings2}>
                        <div className='mweb:grid mweb:gap-4 mweb:md:grid-cols-2'>
                            <Field label={t('ui.admin.default_limit')} hint={t('ui.admin.default_limit_help')}>
                                <Input type='number' min={0} max={100} value={settings.default_limit} onChange={(event) => setSettings({ ...settings, default_limit: event.target.value })} />
                            </Field>
                            <div className='mweb:pt-6'>
                                <Switch checked={settings.custom_domains} onChange={(checked) => setSettings({ ...settings, custom_domains: checked })} label={t('ui.admin.custom_domains')} />
                            </div>
                            <Field label={t('ui.admin.blacklist')} hint={t('ui.admin.blacklist_help')}>
                                <TextArea rows={6} value={settings.blacklist} onChange={(event) => setSettings({ ...settings, blacklist: event.target.value })} />
                            </Field>
                            <Field label={t('ui.admin.templates')} hint={t('ui.admin.templates_help')}>
                                <TextArea rows={6} className='mweb:font-mono mweb:text-xs' value={settings.templates} onChange={(event) => setSettings({ ...settings, templates: event.target.value })} />
                            </Field>
                            <div className='mweb:md:col-span-2'>
                                <Button
                                    isLoading={busy === 'settings'}
                                    onClick={() => {
                                        let templates: unknown;
                                        try {
                                            templates = JSON.parse(settings.templates || '[]');
                                        } catch {
                                            window.alert(t('ui.admin.templates_invalid'));
                                            return;
                                        }
                                        void send('settings', 'post', '/settings', { ...settings, default_limit: Number(settings.default_limit), templates }, t('ui.saved'));
                                    }}
                                >
                                    {t('ui.save')}
                                </Button>
                            </div>
                        </div>
                        <div className='mweb:mt-6 mweb:space-y-3 mweb:border-t mweb:border-border mweb:pt-4'>
                            <p className='mweb:text-sm mweb:font-medium'>{t('ui.admin.server_limits')}</p>
                            <div className='mweb:grid mweb:items-end mweb:gap-3 mweb:md:grid-cols-[1fr_8rem_auto]'>
                                <Field label={t('ui.admin.server')}>
                                    <Input value={limit.server} placeholder='a1b2c3d4' onChange={(event) => setLimit({ ...limit, server: event.target.value })} />
                                </Field>
                                <Field label={t('ui.admin.limit')}>
                                    <Input type='number' min={0} max={100} value={limit.limit} onChange={(event) => setLimit({ ...limit, limit: event.target.value })} />
                                </Field>
                                <Button
                                    isSecondary
                                    isLoading={busy === 'limit'}
                                    disabled={limit.server.trim() === ''}
                                    onClick={() => send('limit', 'post', '/limits', { server: limit.server, limit: limit.limit === '' ? null : Number(limit.limit) }, t('ui.saved'))}
                                >
                                    {t('ui.save')}
                                </Button>
                            </div>
                            {data.limits.length > 0 && (
                                <div className='mweb:flex mweb:flex-wrap mweb:gap-2'>
                                    {data.limits.map((item) => (
                                        <Badge key={item.server_id} size='sm' tone='neutral'>{`${item.name ?? item.server_id} : ${item.limit}`}</Badge>
                                    ))}
                                </div>
                            )}
                        </div>
                    </Card>
                )}

                {data && (
                    <Card title={t('ui.admin.in_use')} icon={ListChecks}>
                        <SimpleTable head={[t('ui.admin.address'), t('ui.admin.server'), '']}>
                            {data.subdomains.map((item) => (
                                <tr key={`s${item.id}`}>
                                    <td className={cell}>
                                        <code>{item.fqdn}</code>
                                    </td>
                                    <td className={cell}>{item.server ?? '—'}</td>
                                    <td className={cell + ' mweb:text-right'}>
                                        <Button.Danger
                                            size='xsmall'
                                            isSecondary
                                            isLoading={busy === `sdel-${item.id}`}
                                            onClick={(event: React.MouseEvent) => window.confirm(t('ui.admin.delete_subdomain')) && send(`sdel-${item.id}`, 'delete', `/subdomains/${item.id}`, { force: event.shiftKey })}
                                        >
                                            <Trash2 className='mweb:size-4' />
                                        </Button.Danger>
                                    </td>
                                </tr>
                            ))}
                            {data.custom.map((item) => (
                                <tr key={`c${item.id}`}>
                                    <td className={cell}>
                                        <code>{item.hostname}</code>{' '}
                                        <Badge size='sm' variant='soft' tone={item.verified ? 'success' : 'warning'}>
                                            {item.verified ? t('ui.custom.verified') : t('ui.custom.waiting')}
                                        </Badge>
                                    </td>
                                    <td className={cell}>{item.server ?? '—'}</td>
                                    <td className={cell + ' mweb:text-right'}>
                                        <Button.Danger size='xsmall' isSecondary isLoading={busy === `cdel-${item.id}`} onClick={() => send(`cdel-${item.id}`, 'delete', `/custom/${item.id}`)}>
                                            <Trash2 className='mweb:size-4' />
                                        </Button.Danger>
                                    </td>
                                </tr>
                            ))}
                        </SimpleTable>
                        <p className='mweb:mt-2 mweb:text-xs mweb:text-muted-foreground'>{t('ui.admin.force_help')}</p>
                    </Card>
                )}
            </div>
        </PageContentBlock>
    );
}
