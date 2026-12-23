import { Alert, Badge, Button, Card, Input, ServerContentBlock, type ScreenComponentProps } from '@pterodactyl/sdk';
import { ExternalLink, KeyRound, Mail as MailIcon, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { DnsRecord } from '../api';
import { Field, RecordsTable, SimpleTable, cell, useServerPage, useT } from '../shared';

interface Page {
    available: boolean;
    online: boolean;
    hostname: string;
    webmail: string | null;
    max: number;
    quota_mb: number;
    candidate: string | null;
    domain: { hostname: string; dkim_ready: boolean; records: (DnsRecord & { priority: number | null; status: string | null })[] } | null;
    boxes: { id: number; address: string; quota_mb: number; used_bytes: number; created_at: string | null }[];
}

/** The email of a site: turning it on for its own domain, the DNS records, and the mailboxes. */
export default function Mail(_props: ScreenComponentProps) {
    const { t, locale } = useT();
    const { data, query, busy, send } = useServerPage<Page>('/mail');
    const [local, setLocal] = useState('');
    const [password, setPassword] = useState('');
    const [checked, setChecked] = useState(false);

    const records = data?.domain?.records ?? [];
    const size = (bytes: number) => `${(bytes / 1024 / 1024).toLocaleString(locale, { maximumFractionDigits: 1 })} MB`;

    return (
        <ServerContentBlock title={t('ui.mail.title')}>
            {query.isError && <Alert type='danger'>{t('ui.load_failed')}</Alert>}
            <div className='mweb:space-y-6'>
                <Card
                    title={t('ui.mail.title')}
                    icon={MailIcon}
                    loading={query.isLoading}
                    actions={
                        data?.webmail && (
                            <a href={data.webmail} target='_blank' rel='noreferrer' className='mweb:inline-flex mweb:items-center mweb:gap-1 mweb:text-sm mweb:text-primary'>
                                {t('ui.mail.webmail')} <ExternalLink className='mweb:size-3.5' />
                            </a>
                        )
                    }
                >
                    {data &&
                        (!data.available ? (
                            <p className='mweb:text-sm mweb:text-muted-foreground'>{t('ui.mail.unavailable')}</p>
                        ) : !data.domain ? (
                            <div className='mweb:space-y-3'>
                                <p className='mweb:text-sm mweb:text-muted-foreground'>{data.candidate ? t('ui.mail.enable_help', { domain: data.candidate }) : t('ui.mail.need_domain')}</p>
                                {data.candidate && (
                                    <Button isLoading={busy === 'enable'} onClick={() => send('enable', 'post', '/enable')}>
                                        {t('ui.mail.enable')}
                                    </Button>
                                )}
                            </div>
                        ) : (
                            <div className='mweb:space-y-4'>
                                {!data.online && <Alert type='warning'>{t('ui.mail.offline')}</Alert>}
                                <div className='mweb:flex mweb:flex-wrap mweb:items-center mweb:gap-2'>
                                    <code className='mweb:font-semibold'>@{data.domain.hostname}</code>
                                    <span className='mweb:text-sm mweb:text-muted-foreground'>{t('ui.mail.servers', { host: data.hostname })}</span>
                                    <span className='mweb:flex-1' />
                                    <Button
                                        size='xsmall'
                                        isSecondary
                                        isLoading={busy === 'check'}
                                        onClick={async () => {
                                            if (await send('check', 'post', '/check')) {
                                                setChecked(true);
                                            }
                                        }}
                                    >
                                        {t('ui.check')}
                                    </Button>
                                    <Button.Danger
                                        size='xsmall'
                                        isSecondary
                                        isLoading={busy === 'disable'}
                                        onClick={() => window.confirm(t('ui.mail.disable_confirm')) && send('disable', 'post', '/disable')}
                                    >
                                        {t('ui.mail.disable')}
                                    </Button.Danger>
                                </div>
                                <p className='mweb:text-sm mweb:text-muted-foreground'>{t('ui.mail.records_help')}</p>
                                <RecordsTable records={records} status={checked} />
                                {!data.domain.dkim_ready && <p className='mweb:text-xs mweb:text-muted-foreground'>{t('ui.mail.dkim_pending')}</p>}
                            </div>
                        ))}
                </Card>

                {data?.domain && (
                    <Card title={t('ui.mail.boxes')} icon={KeyRound} actions={<Badge size='sm' tone='neutral'>{`${data.boxes.length} / ${data.max}`}</Badge>}>
                        <div className='mweb:space-y-4'>
                            {data.boxes.length < data.max && (
                                <div className='mweb:grid mweb:items-end mweb:gap-3 md:mweb:grid-cols-[1fr_1fr_auto]'>
                                    <Field label={t('ui.mail.address')}>
                                        <div className='mweb:flex mweb:items-center mweb:gap-1'>
                                            <Input value={local} placeholder='contact' onChange={(event) => setLocal(event.target.value.toLowerCase())} />
                                            <span className='mweb:text-sm mweb:text-muted-foreground'>@{data.domain.hostname}</span>
                                        </div>
                                    </Field>
                                    <Field label={t('ui.mail.password')}>
                                        <Input type='password' value={password} autoComplete='new-password' onChange={(event) => setPassword(event.target.value)} />
                                    </Field>
                                    <Button
                                        isLoading={busy === 'box'}
                                        disabled={local.trim() === '' || password.length < 8}
                                        onClick={async () => {
                                            if (await send('box', 'post', '/boxes', { local, password }, t('ui.mail.created'))) {
                                                setLocal('');
                                                setPassword('');
                                            }
                                        }}
                                    >
                                        {t('ui.add')}
                                    </Button>
                                </div>
                            )}
                            {data.boxes.length > 0 && (
                                <SimpleTable head={[t('ui.mail.address'), t('ui.mail.used'), '']}>
                                    {data.boxes.map((box) => (
                                        <tr key={box.id}>
                                            <td className={cell}>
                                                <code>{box.address}</code>
                                            </td>
                                            <td className={cell}>
                                                {size(box.used_bytes)} / {box.quota_mb.toLocaleString(locale)} MB
                                            </td>
                                            <td className={cell + ' mweb:space-x-2 mweb:text-right mweb:whitespace-nowrap'}>
                                                <Button.Text
                                                    size='xsmall'
                                                    isLoading={busy === `pw-${box.id}`}
                                                    onClick={() => {
                                                        const next = window.prompt(t('ui.mail.new_password', { address: box.address }));
                                                        if (next) {
                                                            void send(`pw-${box.id}`, 'post', `/boxes/${box.id}/password`, { password: next }, t('ui.mail.password_changed'));
                                                        }
                                                    }}
                                                >
                                                    {t('ui.mail.change_password')}
                                                </Button.Text>
                                                <Button.Danger
                                                    size='xsmall'
                                                    isSecondary
                                                    isLoading={busy === `del-${box.id}`}
                                                    onClick={() => window.confirm(t('ui.mail.delete_confirm', { address: box.address })) && send(`del-${box.id}`, 'delete', `/boxes/${box.id}`)}
                                                >
                                                    <Trash2 className='mweb:size-4' />
                                                </Button.Danger>
                                            </td>
                                        </tr>
                                    ))}
                                </SimpleTable>
                            )}
                        </div>
                    </Card>
                )}
            </div>
        </ServerContentBlock>
    );
}
