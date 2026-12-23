import { Alert, Badge, Button, Card, Checkbox, Input, PageContentBlock, http, toast, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Bot, Copy, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { CLIENT, getLinks, keys, type ClaudeLink } from '../api';
import { Field, errorToast, useT } from '../shared';

const date = (value: string | null, locale: string) => (value ? new Date(value).toLocaleString(locale, { dateStyle: 'medium', timeStyle: 'short' }) : '—');

/** The links that connect the Claude app to the servers of the person (an MCP connector). */
export default function Claude(_props: ScreenComponentProps) {
    const { t, locale } = useT();
    const client = useQueryClient();
    const links = useQuery({ queryKey: keys.claude, queryFn: getLinks });
    const [name, setName] = useState('Claude');
    const [readOnly, setReadOnly] = useState(false);
    const [busy, setBusy] = useState<string | null>(null);
    const [created, setCreated] = useState<ClaudeLink | null>(null);

    const create = async () => {
        setBusy('create');
        try {
            const link: ClaudeLink = (await http.post(`${CLIENT}/claude`, { name: name.trim(), read_only: readOnly })).data.data;
            setCreated(link);
            await client.invalidateQueries({ queryKey: keys.claude });
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(null);
        }
    };

    const remove = async (link: ClaudeLink) => {
        if (!window.confirm(t('ui.claude.delete_confirm', { name: link.name }))) return;
        setBusy(`delete-${link.id}`);
        try {
            await http.delete(`${CLIENT}/claude/${link.id}`);
            if (created?.id === link.id) setCreated(null);
            await client.invalidateQueries({ queryKey: keys.claude });
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(null);
        }
    };

    return (
        <PageContentBlock title={t('ui.claude.title')}>
            <div className='mast:space-y-6'>
                <Card title={t('ui.claude.title')} icon={Bot}>
                    <p className='mast:mb-3 mast:text-sm mast:text-muted-foreground'>{t('ui.claude.subtitle')}</p>
                    <ol className='mast:mb-4 mast:list-decimal mast:space-y-1 mast:pl-5 mast:text-sm'>
                        <li>{t('ui.claude.step1')}</li>
                        <li>{t('ui.claude.step2')}</li>
                        <li>{t('ui.claude.step3')}</li>
                    </ol>
                    {created?.url && (
                        <Alert type='success'>
                            <p className='mast:mb-2 mast:text-sm'>{t('ui.claude.created')}</p>
                            <div className='mast:flex mast:items-center mast:gap-2'>
                                <code className='mast:min-w-0 mast:flex-1 mast:break-all mast:rounded mast:bg-muted mast:px-2 mast:py-1 mast:text-xs'>{created.url}</code>
                                <Button.Text size='small' onClick={() => navigator.clipboard?.writeText(created.url ?? '').then(() => toast.success(t('ui.copied')))}>
                                    <Copy className='mast:size-4' />
                                </Button.Text>
                            </div>
                        </Alert>
                    )}
                    <div className='mast:mt-4 mast:grid mast:gap-3 sm:mast:grid-cols-[1fr_auto_auto] sm:mast:items-end'>
                        <Field label={t('ui.claude.name')}>
                            <Input value={name} maxLength={60} onChange={(event) => setName(event.target.value)} />
                        </Field>
                        <label className='mast:inline-flex mast:items-center mast:gap-2 mast:pb-2 mast:text-sm'>
                            <Checkbox checked={readOnly} onChange={() => setReadOnly((value) => !value)} />
                            {t('ui.claude.read_only')}
                        </label>
                        <Button isLoading={busy === 'create'} disabled={name.trim() === ''} onClick={() => void create()}>
                            <Plus className='mast:mr-1 mast:size-4' />
                            {t('ui.claude.create')}
                        </Button>
                    </div>
                </Card>

                <Card title={t('ui.claude.links')} loading={links.isLoading}>
                    {links.isError && <Alert type='danger'>{t('ui.load_failed')}</Alert>}
                    {links.data?.length === 0 && <p className='mast:text-sm mast:text-muted-foreground'>{t('ui.claude.none')}</p>}
                    <div className='mast:divide-y mast:divide-border'>
                        {links.data?.map((link) => (
                            <div key={link.id} className='mast:flex mast:flex-wrap mast:items-center mast:gap-3 mast:py-3'>
                                <span className='mast:min-w-0 mast:flex-1'>
                                    <span className='mast:block mast:font-medium'>
                                        {link.name}{' '}
                                        <Badge size='sm' variant='soft' tone={link.read_only ? 'neutral' : 'accent'}>
                                            {link.read_only ? t('ui.claude.read_only_badge') : t('ui.claude.full_badge')}
                                        </Badge>
                                    </span>
                                    <span className='mast:block mast:text-xs mast:text-muted-foreground'>
                                        {t('ui.claude.created_at', { date: date(link.created_at, locale) })} · {t('ui.claude.used_at', { date: date(link.last_used_at, locale) })}
                                    </span>
                                </span>
                                <Button.Danger size='small' isLoading={busy === `delete-${link.id}`} onClick={() => void remove(link)}>
                                    <Trash2 className='mast:size-4' />
                                </Button.Danger>
                            </div>
                        ))}
                    </div>
                </Card>
            </div>
        </PageContentBlock>
    );
}
