import { Alert, Badge, Button, Card, Input, Select, ServerContentBlock, type ScreenComponentProps } from '@pterodactyl/sdk';
import { Globe, Link2, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { DnsRecord } from '../api';
import { Field, RecordsTable, SimpleTable, cell, useServerPage, useT } from '../shared';

interface Page {
    limit: number;
    used: number;
    domains: { id: number; domain: string }[];
    allocations: { id: number; address: string; primary: boolean }[];
    custom: { enabled: boolean; max: number; data: { id: number; hostname: string; allocation_id: number | null; notes: string | null; verified: boolean; records: DnsRecord[] }[] };
    data: { id: number; name: string; domain: string; fqdn: string; allocation_id: number | null; notes: string | null; records: number }[];
}

/** The subdomains of a server under the domains of the panel, and its own domains. */
export default function Subdomains(_props: ScreenComponentProps) {
    const { t } = useT();
    const { data, query, busy, send } = useServerPage<Page>('/subdomains');
    const [name, setName] = useState('');
    const [zone, setZone] = useState('');
    const [port, setPort] = useState('');
    const [hostname, setHostname] = useState('');
    const [customPort, setCustomPort] = useState('');

    const ports = (data?.allocations ?? []).map((item) => ({ value: String(item.id), label: item.address + (item.primary ? ` (${t('ui.primary')})` : '') }));
    const primary = String(data?.allocations.find((item) => item.primary)?.id ?? '');
    const zoneId = zone || String(data?.domains[0]?.id ?? '');

    return (
        <ServerContentBlock title={t('ui.subdomains.title')}>
            {query.isError && <Alert type='danger'>{t('ui.load_failed')}</Alert>}
            <div className='mweb:space-y-6'>
                <Card title={t('ui.subdomains.title')} icon={Globe} loading={query.isLoading} actions={data && <Badge tone='neutral' size='sm'>{`${data.used} / ${data.limit}`}</Badge>}>
                    {data && (
                        <div className='mweb:space-y-4'>
                            {data.domains.length === 0 ? (
                                <p className='mweb:text-sm mweb:text-muted-foreground'>{t('ui.subdomains.no_zone')}</p>
                            ) : data.used >= data.limit ? (
                                <p className='mweb:text-sm mweb:text-muted-foreground'>{data.limit === 0 ? t('ui.subdomains.none_allowed') : t('ui.subdomains.full')}</p>
                            ) : (
                                <div className='mweb:grid mweb:items-end mweb:gap-3 md:mweb:grid-cols-[1fr_12rem_12rem_auto]'>
                                    <Field label={t('ui.subdomains.name')}>
                                        <Input value={name} maxLength={63} placeholder='play' onChange={(event) => setName(event.target.value.toLowerCase())} />
                                    </Field>
                                    <Field label={t('ui.subdomains.domain')}>
                                        <Select value={zoneId} onChange={(value) => setZone(String(value))} options={data.domains.map((item) => ({ value: String(item.id), label: `.${item.domain}` }))} />
                                    </Field>
                                    <Field label={t('ui.subdomains.port')}>
                                        <Select value={port || primary} onChange={(value) => setPort(String(value))} options={ports} />
                                    </Field>
                                    <Button
                                        isLoading={busy === 'create'}
                                        disabled={name.trim() === ''}
                                        onClick={async () => {
                                            if (await send('create', 'post', '', { name, domain_id: Number(zoneId), allocation_id: Number(port || primary) || null }, t('ui.subdomains.created'))) {
                                                setName('');
                                            }
                                        }}
                                    >
                                        {t('ui.add')}
                                    </Button>
                                </div>
                            )}
                            {data.data.length > 0 && (
                                <SimpleTable head={[t('ui.subdomains.address'), t('ui.subdomains.port'), '']}>
                                    {data.data.map((item) => (
                                        <tr key={item.id}>
                                            <td className={cell}>
                                                <code>{item.fqdn}</code>
                                            </td>
                                            <td className={cell}>
                                                <div className='mweb:w-48'>
                                                    <Select
                                                        value={String(item.allocation_id ?? '')}
                                                        onChange={(value) => send(`port-${item.id}`, 'post', `/${item.id}`, { allocation_id: Number(value) || null })}
                                                        options={[{ value: '', label: t('ui.subdomains.no_port') }, ...ports]}
                                                    />
                                                </div>
                                            </td>
                                            <td className={cell + ' mweb:text-right'}>
                                                <Button.Danger size='xsmall' isSecondary isLoading={busy === `del-${item.id}`} onClick={() => send(`del-${item.id}`, 'delete', `/${item.id}`)}>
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

                {data?.custom.enabled && (
                    <Card title={t('ui.custom.title')} icon={Link2}>
                        <div className='mweb:space-y-4'>
                            <p className='mweb:text-sm mweb:text-muted-foreground'>{t('ui.custom.help')}</p>
                            {data.custom.data.length < data.custom.max && (
                                <div className='mweb:grid mweb:items-end mweb:gap-3 md:mweb:grid-cols-[1fr_12rem_auto]'>
                                    <Field label={t('ui.custom.hostname')}>
                                        <Input value={hostname} placeholder='play.example.com' onChange={(event) => setHostname(event.target.value)} />
                                    </Field>
                                    <Field label={t('ui.subdomains.port')}>
                                        <Select value={customPort || primary} onChange={(value) => setCustomPort(String(value))} options={ports} />
                                    </Field>
                                    <Button
                                        isLoading={busy === 'custom'}
                                        disabled={hostname.trim() === ''}
                                        onClick={async () => {
                                            if (await send('custom', 'post', '/custom', { hostname, allocation_id: Number(customPort || primary) || null })) {
                                                setHostname('');
                                            }
                                        }}
                                    >
                                        {t('ui.add')}
                                    </Button>
                                </div>
                            )}
                            {data.custom.data.map((domain) => (
                                <div key={domain.id} className='mweb:space-y-3 mweb:rounded-lg mweb:border mweb:border-border mweb:p-4'>
                                    <div className='mweb:flex mweb:flex-wrap mweb:items-center mweb:gap-3'>
                                        <code className='mweb:font-semibold'>{domain.hostname}</code>
                                        <Badge tone={domain.verified ? 'success' : 'warning'} size='sm' variant='soft'>
                                            {domain.verified ? t('ui.custom.verified') : t('ui.custom.waiting')}
                                        </Badge>
                                        <span className='mweb:flex-1' />
                                        <Button size='xsmall' isSecondary isLoading={busy === `verify-${domain.id}`} onClick={() => send(`verify-${domain.id}`, 'post', `/custom/${domain.id}/verify`)}>
                                            {t('ui.check')}
                                        </Button>
                                        <Button.Danger size='xsmall' isSecondary isLoading={busy === `cdel-${domain.id}`} onClick={() => send(`cdel-${domain.id}`, 'delete', `/custom/${domain.id}`)}>
                                            <Trash2 className='mweb:size-4' />
                                        </Button.Danger>
                                    </div>
                                    {!domain.verified && domain.records.length > 0 && <RecordsTable records={domain.records} />}
                                </div>
                            ))}
                        </div>
                    </Card>
                )}
            </div>
        </ServerContentBlock>
    );
}
