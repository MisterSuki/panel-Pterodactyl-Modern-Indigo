import { Alert, Badge, Button, Card, Input, Select, ServerContentBlock, http, useServerResources, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { Activity, Download, ExternalLink, Globe, Layers, MonitorPlay, RefreshCw, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { DnsRecord } from '../api';
import { Field, RecordsTable, useServerPage, useT } from '../shared';

interface Domain {
    id: number;
    hostname: string;
    own: boolean;
    www: boolean;
    ready: boolean;
    ssl: string;
    ssl_error: string | null;
    url: string | null;
    records: DnsRecord[];
}

interface Install {
    state: string;
    app: string;
    step: string;
    url: string | null;
    admin_url: string | null;
}

interface Page {
    php: boolean;
    agent: boolean;
    url: string | null;
    preview: string | null;
    max: number;
    zones: { id: number; domain: string }[];
    domains: Domain[];
    apps: { id: string; name: string; account: boolean }[];
    install: Install | null;
}

interface Kinds {
    current: number;
    image: string;
    kinds: { id: number; name: string; key: string; versions: { label: string; image: string }[] }[];
}

interface Monitor {
    url: string | null;
    state: string;
    status_code: number | null;
    response_ms: number | null;
    average_ms: number | null;
    last_error: string | null;
    last_checked_at: string | null;
    ssl_expires_at: string | null;
    uptime_24h: number | null;
    uptime_7d: number | null;
}

const LOCALES = ['fr_FR', 'en_US', 'de_DE', 'es_ES', 'it_IT', 'pt_PT', 'nl_NL'];
const SSL_TONE: Record<string, 'success' | 'warning' | 'danger'> = { active: 'success', pending: 'warning', failed: 'danger' };
const MONITOR_TONE: Record<string, 'success' | 'danger' | 'neutral'> = { up: 'success', down: 'danger' };

/** The "Website" page: domains and HTTPS, kind and version, one-click CMS, and the watch of the site. */
export default function Website(_props: ScreenComponentProps) {
    const { t, locale } = useT();
    const page = useServerPage<Page>('/web');
    const { data, busy, send, base } = page;
    const [hostname, setHostname] = useState('');
    const [sub, setSub] = useState('');
    const [zone, setZone] = useState('');

    const running = data?.install?.state === 'running';
    useQuery({
        queryKey: [...page.key, 'status'],
        queryFn: async () => {
            const { data: status } = await http.get(`${base}/status`);
            if (status.install?.state !== 'running') {
                await page.query.refetch();
            }
            return status;
        },
        enabled: running,
        refetchInterval: 4000,
    });

    const zoneId = zone || String(data?.zones[0]?.id ?? '');

    return (
        <ServerContentBlock title={t('ui.web.title')}>
            {page.query.isError && <Alert type='danger'>{t('ui.load_failed')}</Alert>}
            <div className='mweb:space-y-6'>
                <Card
                    title={t('ui.web.domains')}
                    icon={Globe}
                    loading={page.query.isLoading}
                    actions={
                        data?.url && (
                            <a href={data.url} target='_blank' rel='noreferrer' className='mweb:inline-flex mweb:items-center mweb:gap-1 mweb:text-sm mweb:text-primary'>
                                {t('ui.web.open')} <ExternalLink className='mweb:size-3.5' />
                            </a>
                        )
                    }
                >
                    {data && (
                        <div className='mweb:space-y-4'>
                            {!data.agent && <Alert type='warning'>{t('ui.web.agent_offline')}</Alert>}
                            {data.domains.length === 0 && data.preview && (
                                <p className='mweb:text-sm mweb:text-muted-foreground'>
                                    {t('ui.web.preview')} <code>{data.preview}</code>
                                </p>
                            )}
                            {data.domains.map((domain) => (
                                <div key={domain.id} className='mweb:space-y-3 mweb:rounded-lg mweb:border mweb:border-border mweb:p-4'>
                                    <div className='mweb:flex mweb:flex-wrap mweb:items-center mweb:gap-2'>
                                        {domain.url ? (
                                            <a href={domain.url} target='_blank' rel='noreferrer' className='mweb:font-semibold mweb:text-primary'>
                                                {domain.hostname}
                                            </a>
                                        ) : (
                                            <code className='mweb:font-semibold'>{domain.hostname}</code>
                                        )}
                                        {domain.www && <Badge size='sm' tone='neutral'>www</Badge>}
                                        <Badge size='sm' variant='soft' tone={domain.ready ? 'success' : 'warning'}>
                                            {domain.ready ? t('ui.web.dns_ok') : t('ui.web.dns_waiting')}
                                        </Badge>
                                        {domain.ready && (
                                            <Badge size='sm' variant='soft' tone={SSL_TONE[domain.ssl] ?? 'warning'}>
                                                {t(`ui.web.ssl.${domain.ssl}`)}
                                            </Badge>
                                        )}
                                        <span className='mweb:flex-1' />
                                        {!domain.ready && (
                                            <Button size='xsmall' isSecondary isLoading={busy === `check-${domain.id}`} onClick={() => send(`check-${domain.id}`, 'post', `/domains/${domain.id}/check`, undefined, t('ui.web.dns_found'))}>
                                                {t('ui.check')}
                                            </Button>
                                        )}
                                        <Button.Danger size='xsmall' isSecondary isLoading={busy === `del-${domain.id}`} onClick={() => send(`del-${domain.id}`, 'delete', `/domains/${domain.id}`)}>
                                            <Trash2 className='mweb:size-4' />
                                        </Button.Danger>
                                    </div>
                                    {domain.ssl === 'failed' && domain.ssl_error && <p className='mweb:text-xs mweb:text-destructive'>{domain.ssl_error}</p>}
                                    {domain.own && !domain.ready && <RecordsTable records={domain.records} />}
                                </div>
                            ))}
                            {data.domains.length < data.max && (
                                <div className='mweb:grid mweb:gap-4 mweb:md:grid-cols-2'>
                                    <div className='mweb:flex mweb:items-end mweb:gap-2'>
                                        <div className='mweb:flex-1'>
                                            <Field label={t('ui.web.own_domain')}>
                                                <Input value={hostname} placeholder='monsite.fr' onChange={(event) => setHostname(event.target.value)} />
                                            </Field>
                                        </div>
                                        <Button
                                            isLoading={busy === 'own'}
                                            disabled={hostname.trim() === ''}
                                            onClick={async () => {
                                                if (await send('own', 'post', '/domains', { hostname })) {
                                                    setHostname('');
                                                }
                                            }}
                                        >
                                            {t('ui.add')}
                                        </Button>
                                    </div>
                                    {data.zones.length > 0 && (
                                        <div className='mweb:flex mweb:items-end mweb:gap-2'>
                                            <div className='mweb:flex-1'>
                                                <Field label={t('ui.web.free_subdomain')}>
                                                    <Input value={sub} placeholder='monsite' onChange={(event) => setSub(event.target.value.toLowerCase())} />
                                                </Field>
                                            </div>
                                            <div className='mweb:w-40'>
                                                <Select value={zoneId} onChange={(value) => setZone(String(value))} options={data.zones.map((item) => ({ value: String(item.id), label: `.${item.domain}` }))} />
                                            </div>
                                            <Button
                                                isLoading={busy === 'sub'}
                                                disabled={sub.trim() === ''}
                                                onClick={async () => {
                                                    if (await send('sub', 'post', '/subdomains', { name: sub, domain_id: Number(zoneId) })) {
                                                        setSub('');
                                                    }
                                                }}
                                            >
                                                {t('ui.add')}
                                            </Button>
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>
                    )}
                </Card>

                <PreviewCard url={data?.url ?? null} temporary={data?.preview ?? null} uuid={page.uuid} />
                <KindCard />
                {data?.php && <InstallCard page={data} busy={busy} send={send} locale={locale} />}
                <MonitorCard />
            </div>
        </ServerContentBlock>
    );
}

function KindCard() {
    const { t } = useT();
    const { data, query, busy, send } = useServerPage<Kinds>('/web/kind');
    const [egg, setEgg] = useState('');
    const [image, setImage] = useState('');
    const chosen = data?.kinds.find((kind) => String(kind.id) === (egg || String(data.current)));
    const version = image || (chosen && chosen.id === data?.current ? data.image : chosen?.versions[0]?.image) || '';
    const changesKind = chosen !== undefined && chosen.id !== data?.current;

    return (
        <Card title={t('ui.web.kind')} icon={Layers} loading={query.isLoading}>
            {data && (
                <div className='mweb:space-y-3'>
                    <div className='mweb:grid mweb:items-end mweb:gap-3 mweb:md:grid-cols-[1fr_1fr_auto]'>
                        <Field label={t('ui.web.kind')}>
                            <Select
                                value={String(chosen?.id ?? '')}
                                onChange={(value) => {
                                    setEgg(String(value));
                                    setImage('');
                                }}
                                options={data.kinds.map((kind) => ({ value: String(kind.id), label: kind.name }))}
                            />
                        </Field>
                        <Field label={t('ui.web.version')}>
                            <Select value={version} onChange={(value) => setImage(String(value))} options={(chosen?.versions ?? []).map((item) => ({ value: item.image, label: item.label }))} />
                        </Field>
                        <Button
                            isLoading={busy === 'kind'}
                            disabled={!chosen || (!changesKind && version === data.image)}
                            onClick={() => send('kind', 'post', '', { egg: chosen?.id, image: version || null }, t('ui.web.kind_changed'))}
                        >
                            {t('ui.apply')}
                        </Button>
                    </div>
                    {changesKind && <Alert type='warning'>{t('ui.web.kind_warning')}</Alert>}
                </div>
            )}
        </Card>
    );
}

interface InstallProps {
    page: Page;
    busy: string | null;
    send: (id: string, method: 'post' | 'delete', url: string, body?: unknown, success?: string) => Promise<boolean>;
    locale: string;
}

function InstallCard({ page, busy, send, locale }: InstallProps) {
    const { t } = useT();
    const [app, setApp] = useState(page.apps[0]?.id ?? 'wordpress');
    const [form, setForm] = useState({ title: '', admin_user: '', admin_password: '', admin_email: '' });
    const [lang, setLang] = useState(locale.startsWith('fr') ? 'fr_FR' : 'en_US');
    const account = page.apps.find((item) => item.id === app)?.account ?? false;
    const install = page.install;
    const set = (key: keyof typeof form) => (event: React.ChangeEvent<HTMLInputElement>) => setForm({ ...form, [key]: event.target.value });

    return (
        <Card title={t('ui.install.title')} icon={Download}>
            <div className='mweb:space-y-4'>
                {install && (
                    <Alert type={install.state === 'done' ? 'success' : install.state === 'failed' ? 'danger' : 'info'}>
                        <div className='mweb:space-y-1'>
                            <p>
                                <strong>{page.apps.find((item) => item.id === install.app)?.name ?? t('ui.install.uninstall')}</strong> — {t(`ui.install.states.${install.state}`)}
                            </p>
                            {install.step && <p className='mweb:text-xs'>{install.step}</p>}
                            {install.admin_url && (
                                <a href={install.admin_url} target='_blank' rel='noreferrer' className='mweb:text-sm mweb:underline'>
                                    {t('ui.install.admin')}
                                </a>
                            )}
                        </div>
                    </Alert>
                )}
                <p className='mweb:text-sm mweb:text-muted-foreground'>{t('ui.install.help')}</p>
                <div className='mweb:grid mweb:gap-3 mweb:md:grid-cols-2'>
                    <Field label={t('ui.install.app')}>
                        <Select value={app} onChange={(value) => setApp(String(value))} options={page.apps.map((item) => ({ value: item.id, label: item.name }))} />
                    </Field>
                    <Field label={t('ui.install.locale')}>
                        <Select value={lang} onChange={(value) => setLang(String(value))} options={LOCALES.map((item) => ({ value: item, label: item }))} />
                    </Field>
                    {account && (
                        <>
                            <Field label={t('ui.install.site_title')}>
                                <Input value={form.title} maxLength={100} onChange={set('title')} />
                            </Field>
                            <Field label={t('ui.install.admin_user')}>
                                <Input value={form.admin_user} maxLength={40} autoComplete='off' onChange={set('admin_user')} />
                            </Field>
                            <Field label={t('ui.install.admin_password')} hint={t('ui.install.password_hint')}>
                                <Input type='password' value={form.admin_password} autoComplete='new-password' onChange={set('admin_password')} />
                            </Field>
                            <Field label={t('ui.install.admin_email')}>
                                <Input type='email' value={form.admin_email} onChange={set('admin_email')} />
                            </Field>
                        </>
                    )}
                </div>
                {app === 'whmcs' && <Alert type='info'>{t('ui.install.whmcs')}</Alert>}
                <div className='mweb:flex mweb:flex-wrap mweb:gap-2'>
                    <Button
                        isLoading={busy === 'install'}
                        disabled={install?.state === 'running'}
                        onClick={async () => {
                            if (await send('install', 'post', '/install', { app, locale: lang, ...(account ? form : {}) }, t('ui.install.started'))) {
                                setForm({ ...form, admin_password: '' });
                            }
                        }}
                    >
                        {t('ui.install.start')}
                    </Button>
                    {install && install.app !== 'uninstall' && install.state !== 'running' && (
                        <Button.Danger
                            isSecondary
                            isLoading={busy === 'uninstall'}
                            onClick={() => window.confirm(t('ui.install.uninstall_confirm')) && send('uninstall', 'post', '/uninstall', undefined, t('ui.install.started'))}
                        >
                            {t('ui.install.uninstall')}
                        </Button.Danger>
                    )}
                </div>
            </div>
        </Card>
    );
}

function MonitorCard() {
    const { t, locale } = useT();
    const { data, query } = useServerPage<Monitor>('/web/monitor');
    const percent = (value: number | null) => (value === null ? '—' : `${value.toLocaleString(locale)} %`);

    return (
        <Card title={t('ui.monitor.title')} icon={Activity} loading={query.isLoading}>
            {data &&
                (data.url === null ? (
                    <p className='mweb:text-sm mweb:text-muted-foreground'>{t('ui.monitor.no_domain')}</p>
                ) : (
                    <div className='mweb:space-y-3'>
                        <div className='mweb:flex mweb:flex-wrap mweb:items-center mweb:gap-2'>
                            <Badge variant='soft' tone={MONITOR_TONE[data.state] ?? 'neutral'}>
                                {t(`ui.monitor.states.${data.state}`)}
                            </Badge>
                            <code className='mweb:text-sm'>{data.url}</code>
                        </div>
                        <dl className='mweb:grid mweb:grid-cols-2 mweb:gap-3 mweb:text-sm mweb:md:grid-cols-4'>
                            <Stat label={t('ui.monitor.uptime_24h')} value={percent(data.uptime_24h)} />
                            <Stat label={t('ui.monitor.uptime_7d')} value={percent(data.uptime_7d)} />
                            <Stat label={t('ui.monitor.response')} value={data.average_ms !== null ? `${data.average_ms} ms` : '—'} />
                            <Stat label={t('ui.monitor.certificate')} value={data.ssl_expires_at ? new Date(data.ssl_expires_at).toLocaleDateString(locale) : '—'} />
                        </dl>
                        {data.state === 'down' && data.last_error && <p className='mweb:text-xs mweb:text-destructive'>{t(`ui.monitor.reasons.${data.last_error}`, { defaultValue: data.last_error })}</p>}
                        <p className='mweb:text-xs mweb:text-muted-foreground'>{t('ui.monitor.help')}</p>
                    </div>
                ))}
        </Card>
    );
}

function Stat({ label, value }: { label: string; value: string }) {
    return (
        <div className='mweb:rounded-lg mweb:border mweb:border-border mweb:p-3'>
            <dt className='mweb:text-xs mweb:text-muted-foreground'>{label}</dt>
            <dd className='mweb:mt-1 mweb:font-semibold'>{value}</dd>
        </div>
    );
}

/**
 * The site shown in the page, as on 1.x. A page of the panel in HTTPS cannot show a site in plain HTTP (the browser
 * blocks it): that one opens in a new tab. The number in the address of the frame makes the browser ask the site
 * again, instead of showing the copy it keeps.
 */
export function PreviewCard({ url, temporary, uuid }: { url: string | null; temporary: string | null; uuid: string }) {
    const { t } = useT();
    const state = useServerResources(uuid, (resources) => resources.attributes.current_state);
    const [version, setVersion] = useState(() => Date.now());
    const address = url || temporary;
    if (!address) return null;

    const running = state.data === 'running';
    const blocked = window.location.protocol === 'https:' && address.startsWith('http://');
    const framed = running && !blocked;

    return (
        <Card
            title={t('ui.web.preview_title')}
            icon={MonitorPlay}
            actions={
                running && (
                    <div className='mweb:flex mweb:items-center mweb:gap-2'>
                        {framed && (
                            <Button size='xsmall' isSecondary onClick={() => setVersion(Date.now())}>
                                <RefreshCw className='mweb:mr-1.5 mweb:size-3.5' /> {t('ui.web.preview_reload')}
                            </Button>
                        )}
                        <a href={address} target='_blank' rel='noreferrer' className='mweb:inline-flex mweb:items-center mweb:gap-1 mweb:text-sm mweb:text-primary'>
                            {t('ui.web.preview_open')} <ExternalLink className='mweb:size-3.5' />
                        </a>
                    </div>
                )
            }
        >
            <p className='mweb:mb-3 mweb:text-xs mweb:text-muted-foreground mweb:break-all'>
                {!running ? t('ui.web.preview_stopped') : blocked ? t('ui.web.preview_http') : temporary && !url ? t('ui.web.preview_temporary') : address}
            </p>
            {framed && (
                <iframe
                    key={version}
                    src={`${address.replace(/\/$/, '')}/?preview=${version}`}
                    title={t('ui.web.preview_title')}
                    sandbox='allow-scripts allow-same-origin allow-forms'
                    className='mweb:block mweb:w-full mweb:rounded-lg mweb:border mweb:border-border mweb:bg-white'
                    style={{ height: 480 }}
                />
            )}
        </Card>
    );
}
