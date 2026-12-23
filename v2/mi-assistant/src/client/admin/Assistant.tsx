import { Alert, Badge, Button, Card, PageContentBlock, http, toast, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { Sparkles } from 'lucide-react';
import { useState } from 'react';
import { ADMIN, keys, type AdminInfo } from '../api';
import { errorToast, useT } from '../shared';

/** What the administration sees of the AI assistant (the settings are on the form of the extension), and a test. */
export default function AdminAssistant(_props: ScreenComponentProps) {
    const { t } = useT();
    const info = useQuery({ queryKey: keys.admin, queryFn: async (): Promise<AdminInfo> => (await http.get(ADMIN)).data });
    const [testing, setTesting] = useState(false);

    const test = async () => {
        setTesting(true);
        try {
            const answer: string = (await http.post(`${ADMIN}/test`)).data.answer;
            toast.success(t('ui.admin.test_ok', { answer }));
        } catch (error) {
            errorToast(error);
        } finally {
            setTesting(false);
        }
    };

    const data = info.data;
    const row = (label: string, value: React.ReactNode) => (
        <div className='mast:flex mast:items-center mast:justify-between mast:gap-3 mast:py-2'>
            <span className='mast:text-sm mast:text-muted-foreground'>{label}</span>
            <span className='mast:text-sm'>{value}</span>
        </div>
    );

    return (
        <PageContentBlock title={t('ui.admin.title')}>
            <Card
                title={t('ui.admin.title')}
                icon={Sparkles}
                loading={info.isLoading}
                actions={
                    <Button size='small' isLoading={testing} disabled={!data?.has_key} onClick={() => void test()}>
                        {t('ui.admin.test')}
                    </Button>
                }
            >
                <p className='mast:mb-4 mast:text-sm mast:text-muted-foreground'>{t('ui.admin.subtitle')}</p>
                {info.isError && <Alert type='danger'>{t('ui.load_failed')}</Alert>}
                {data && !data.has_key && <Alert type='warning'>{t('ui.admin.no_key')}</Alert>}
                {data && (
                    <div className='mast:divide-y mast:divide-border'>
                        {row(
                            t('ui.admin.state'),
                            <Badge size='sm' variant='soft' tone={data.enabled && data.has_key ? 'success' : 'neutral'}>
                                {data.enabled && data.has_key ? t('ui.admin.on') : t('ui.admin.off')}
                            </Badge>,
                        )}
                        {row(t('ui.admin.model'), <code>{data.model}</code>)}
                        {row(t('ui.admin.audience'), t(`ui.admin.audiences.${data.audience}`))}
                        {row(t('ui.admin.daily'), data.daily === 0 ? t('ui.admin.unlimited') : data.daily)}
                        {row(t('ui.admin.claude_links'), data.claude_links)}
                    </div>
                )}
            </Card>
        </PageContentBlock>
    );
}
