import { Alert, Button, Card, Input, PageContentBlock, Select, Switch, TextArea, httpErrorToHuman, toast, useExtensionTranslation, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ExternalLink, House, ListChecks, MessageCircleQuestion, Plus, Trash2, Type } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { getPage, pageKey, resetPage, savePage, type Content, type Page } from '../api';

function Field({ label, hint, children }: { label: string; hint?: string; children: ReactNode }) {
    return (
        <label className='mland:block mland:space-y-1.5'>
            <span className='mland:block mland:text-sm mland:font-medium'>{label}</span>
            {children}
            {hint && <span className='mland:block mland:text-xs mland:text-muted-foreground'>{hint}</span>}
        </label>
    );
}

const TEXTS: { key: keyof Content; long?: boolean }[] = [
    { key: 'title' },
    { key: 'subtitle', long: true },
    { key: 'features_title' },
    { key: 'games_title' },
    { key: 'offers_title' },
    { key: 'faq_title' },
    { key: 'about_title' },
    { key: 'about_text', long: true },
    { key: 'footer_text' },
];

/** Admin > Home page, as on 1.x: the page visitors see before signing in, its texts, its blocks and its questions. */
export default function HomePage(_props: ScreenComponentProps) {
    const { t } = useExtensionTranslation('messages');
    const client = useQueryClient();
    const query = useQuery({ queryKey: pageKey, queryFn: getPage });
    const [enabled, setEnabled] = useState(true);
    const [content, setContent] = useState<Content | null>(null);
    const [busy, setBusy] = useState<'save' | 'reset' | null>(null);

    useEffect(() => {
        if (query.data) {
            setEnabled(query.data.enabled);
            setContent(query.data.content);
        }
    }, [query.data]);

    const run = async (kind: 'save' | 'reset', action: () => Promise<Page>, done: string) => {
        setBusy(kind);
        try {
            client.setQueryData(pageKey, await action());
            toast.success(done);
        } catch (error) {
            toast.error(httpErrorToHuman(error));
        } finally {
            setBusy(null);
        }
    };

    const set = <K extends keyof Content>(key: K, value: Content[K]) => setContent((current) => (current ? { ...current, [key]: value } : current));
    const data = query.data;

    return (
        <PageContentBlock title={t('title')}>
            {query.isError && <Alert type='danger'>{t('load_failed')}</Alert>}
            {data && content && (
                <form
                    className='mland:space-y-6'
                    onSubmit={(event) => {
                        event.preventDefault();
                        void run('save', () => savePage(enabled, content), t('saved'));
                    }}
                >
                    <Card
                        title={t('title')}
                        icon={House}
                        actions={
                            <a href={data.url} target='_blank' rel='noreferrer' className='mland:inline-flex mland:items-center mland:gap-1 mland:text-sm mland:text-primary'>
                                {t('open')} <ExternalLink className='mland:size-3.5' aria-hidden />
                            </a>
                        }
                    >
                        <p className='mland:mb-4 mland:text-sm mland:text-muted-foreground'>{t('help')}</p>
                        <div className='mland:space-y-3'>
                            <Switch checked={enabled} onChange={setEnabled} label={t('enabled')} description={t('enabled_help')} />
                            <Switch checked={content.show_offers} onChange={(value) => set('show_offers', value)} label={t('show_offers')} description={t('show_offers_help')} />
                            <Switch checked={content.show_stats} onChange={(value) => set('show_stats', value)} label={t('show_stats')} />
                        </div>
                        {!data.registration && <p className='mland:mt-4 mland:text-xs mland:text-muted-foreground'>{t('no_registration')}</p>}
                    </Card>

                    <Card title={t('texts')} icon={Type}>
                        <div className='mland:grid mland:gap-4 mland:md:grid-cols-2'>
                            {TEXTS.map(({ key, long }) => (
                                <div key={key} className={long ? 'mland:md:col-span-2' : undefined}>
                                    <Field label={t(`fields.${key}`)}>
                                        {long ? (
                                            <TextArea rows={key === 'about_text' ? 5 : 2} value={String(content[key])} onChange={(event) => set(key, event.target.value as never)} />
                                        ) : (
                                            <Input value={String(content[key])} onChange={(event) => set(key, event.currentTarget.value as never)} />
                                        )}
                                    </Field>
                                </div>
                            ))}
                        </div>
                    </Card>

                    <Card
                        title={t('features')}
                        icon={ListChecks}
                        actions={
                            content.features.length < data.max_features && (
                                <Button.Text size='small' onClick={() => set('features', [...content.features, { icon: 'star', title: '', text: '' }])}>
                                    <Plus className='mland:mr-1 mland:size-4' aria-hidden />
                                    {t('add')}
                                </Button.Text>
                            )
                        }
                    >
                        <div className='mland:space-y-3'>
                            {content.features.length === 0 && <p className='mland:text-sm mland:text-muted-foreground'>{t('no_features')}</p>}
                            {content.features.map((feature, index) => {
                                const change = (patch: Partial<typeof feature>) => set('features', content.features.map((item, i) => (i === index ? { ...item, ...patch } : item)));
                                return (
                                    <div key={index} className='mland:grid mland:gap-3 mland:rounded-lg mland:border mland:border-border mland:p-3 mland:md:grid-cols-[10rem_1fr_auto]'>
                                        <Select value={feature.icon} onChange={(value) => change({ icon: String(value) })} options={data.icons.map((icon) => ({ value: icon, label: t(`icons.${icon}`) }))} />
                                        <div className='mland:space-y-2'>
                                            <Input value={feature.title} placeholder={t('feature_title')} onChange={(event) => change({ title: event.currentTarget.value })} />
                                            <TextArea rows={2} value={feature.text} placeholder={t('feature_text')} onChange={(event) => change({ text: event.target.value })} />
                                        </div>
                                        <Button.Text size='small' aria-label={t('remove')} onClick={() => set('features', content.features.filter((_, i) => i !== index))}>
                                            <Trash2 className='mland:size-4' aria-hidden />
                                        </Button.Text>
                                    </div>
                                );
                            })}
                        </div>
                    </Card>

                    <Card
                        title={t('faq')}
                        icon={MessageCircleQuestion}
                        actions={
                            content.faq.length < data.max_faq && (
                                <Button.Text size='small' onClick={() => set('faq', [...content.faq, { q: '', a: '' }])}>
                                    <Plus className='mland:mr-1 mland:size-4' aria-hidden />
                                    {t('add')}
                                </Button.Text>
                            )
                        }
                    >
                        <div className='mland:space-y-3'>
                            {content.faq.length === 0 && <p className='mland:text-sm mland:text-muted-foreground'>{t('no_faq')}</p>}
                            {content.faq.map((item, index) => {
                                const change = (patch: Partial<typeof item>) => set('faq', content.faq.map((entry, i) => (i === index ? { ...entry, ...patch } : entry)));
                                return (
                                    <div key={index} className='mland:flex mland:gap-3 mland:rounded-lg mland:border mland:border-border mland:p-3'>
                                        <div className='mland:flex-1 mland:space-y-2'>
                                            <Input value={item.q} placeholder={t('question')} onChange={(event) => change({ q: event.currentTarget.value })} />
                                            <TextArea rows={2} value={item.a} placeholder={t('answer')} onChange={(event) => change({ a: event.target.value })} />
                                        </div>
                                        <Button.Text size='small' aria-label={t('remove')} onClick={() => set('faq', content.faq.filter((_, i) => i !== index))}>
                                            <Trash2 className='mland:size-4' aria-hidden />
                                        </Button.Text>
                                    </div>
                                );
                            })}
                        </div>
                    </Card>

                    <div className='mland:flex mland:flex-wrap mland:justify-end mland:gap-2'>
                        <Button.Text
                            disabled={busy !== null}
                            isLoading={busy === 'reset'}
                            onClick={() => window.confirm(t('reset_confirm')) && void run('reset', resetPage, t('reset_done'))}
                        >
                            {t('reset')}
                        </Button.Text>
                        <Button type='submit' disabled={busy !== null} isLoading={busy === 'save'}>
                            {t('save')}
                        </Button>
                    </div>
                </form>
            )}
        </PageContentBlock>
    );
}
