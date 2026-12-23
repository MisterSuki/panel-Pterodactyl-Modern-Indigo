import { Alert, Badge, Button, Card, PageContentBlock, http, toast, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { Bot, Copy } from 'lucide-react';
import { useState } from 'react';
import { ADMIN, keys } from '../api';
import { errorToast, useT } from '../shared';

interface DiscordAdmin {
    login: boolean;
    register: boolean;
    bot: boolean;
    redirect_url: string;
    interactions_url: string;
    invite_url: string | null;
    linked: number;
    me: string | null;
}

/** Where the Discord sign in and the bot stand, the addresses to give Discord, and the commands of the bot. */
export default function Discord(_props: ScreenComponentProps) {
    const { t } = useT();
    const query = useQuery({ queryKey: [...keys.admin, 'discord'], queryFn: async (): Promise<DiscordAdmin> => (await http.get(`${ADMIN}/discord`)).data });
    const [busy, setBusy] = useState<string | null>(null);
    const data = query.data;

    const run = async (action: 'commands' | 'test') => {
        setBusy(action);
        try {
            const { data: result } = await http.post(`${ADMIN}/discord/${action}`);
            toast.success(action === 'commands' ? t('ui.discord.registered', { count: result.count }) : t('ui.discord.test_sent'));
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(null);
        }
    };

    return (
        <PageContentBlock title={t('ui.discord.title')}>
            <Card title={t('ui.discord.title')} icon={Bot} loading={query.isLoading}>
                {data && (
                    <div className='msup:space-y-6'>
                        <div className='msup:flex msup:flex-wrap msup:gap-6 msup:text-sm'>
                            <span className='msup:flex msup:items-center msup:gap-2'>
                                {t('ui.discord.login')}
                                <Badge tone={data.login ? 'success' : 'neutral'} size='sm'>
                                    {data.login ? t('ui.discord.on') : t('ui.discord.off')}
                                </Badge>
                            </span>
                            <span className='msup:flex msup:items-center msup:gap-2'>
                                {t('ui.discord.bot')}
                                <Badge tone={data.bot ? 'success' : 'warning'} size='sm'>
                                    {data.bot ? t('ui.discord.ready') : t('ui.discord.not_ready')}
                                </Badge>
                            </span>
                            <span className='msup:text-muted-foreground'>{t('ui.discord.linked', { count: data.linked })}</span>
                        </div>
                        <Alert type='info'>{t('ui.discord.settings')}</Alert>
                        <Address label={t('ui.discord.redirect')} value={data.redirect_url} />
                        <Address label={t('ui.discord.interactions')} value={data.interactions_url} />
                        <p className='msup:text-sm msup:text-muted-foreground'>{t('ui.discord.commands')}</p>
                        <p className='msup:text-sm'>{data.me ? t('ui.discord.me', { name: data.me }) : t('ui.discord.me_none')}</p>
                        <div className='msup:flex msup:flex-wrap msup:gap-2'>
                            <Button isLoading={busy === 'commands'} disabled={!data.bot || busy !== null} onClick={() => run('commands')}>
                                {t('ui.discord.register')}
                            </Button>
                            <Button isSecondary isLoading={busy === 'test'} disabled={!data.bot || !data.me || busy !== null} onClick={() => run('test')}>
                                {t('ui.discord.test')}
                            </Button>
                            {data.invite_url && (
                                <a href={data.invite_url} target='_blank' rel='noreferrer' className='msup:self-center msup:text-sm msup:text-primary'>
                                    {t('ui.discord.invite')}
                                </a>
                            )}
                        </div>
                    </div>
                )}
            </Card>
        </PageContentBlock>
    );
}

function Address({ label, value }: { label: string; value: string }) {
    const { t } = useT();
    return (
        <div className='msup:space-y-1'>
            <div className='msup:text-sm msup:font-medium'>{label}</div>
            <div className='msup:flex msup:items-center msup:gap-2'>
                <code className='msup:flex-1 msup:truncate msup:rounded msup:border msup:border-border msup:bg-muted/40 msup:px-3 msup:py-2 msup:text-xs'>{value}</code>
                <Button.Text
                    size='small'
                    aria-label={t('ui.discord.copy')}
                    onClick={() => navigator.clipboard?.writeText(value).then(() => toast.success(t('ui.discord.copied')))}
                >
                    <Copy className='msup:size-4' />
                </Button.Text>
            </div>
        </div>
    );
}
