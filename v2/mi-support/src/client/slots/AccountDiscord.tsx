import { Button, Card, http, toast, usePanelLocation } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useRef, useState } from 'react';
import { CLIENT, getDiscord, keys } from '../api';
import { errorToast, useT } from '../shared';
import { DiscordMark } from './LoginDiscord';

const ERRORS = ['disabled', 'cancelled', 'failed', 'taken'];

/** On the account page: the Discord account linked, to link one or to unlink it. */
export default function AccountDiscord() {
    const { t } = useT();
    const client = useQueryClient();
    const query = useQuery({ queryKey: keys.discord, queryFn: getDiscord });
    const location = usePanelLocation();
    const search = (location.search ?? {}) as Record<string, unknown>;
    const code = typeof search.discord === 'string' ? search.discord : null;
    const shown = useRef(false);
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        if (!code || shown.current) {
            return;
        }
        shown.current = true;
        if (code === 'linked') {
            toast.success(t('ui.codes.linked'));
        } else if (ERRORS.includes(code)) {
            toast.error(t(`ui.codes.${code}`));
        }
    }, [code, t]);

    const data = query.data;
    if (!data || (!data.available && !data.linked)) {
        return null;
    }

    const unlink = async () => {
        setBusy(true);
        try {
            await http.delete(`${CLIENT}/discord`);
            toast.success(t('ui.account.unlinked'));
            await client.invalidateQueries({ queryKey: keys.discord });
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(false);
        }
    };

    return (
        <Card title={t('ui.account.title')}>
            <div className='msup:flex msup:flex-wrap msup:items-center msup:justify-between msup:gap-3'>
                <p className='msup:text-sm msup:text-muted-foreground'>{data.linked ? t('ui.account.linked', { name: data.username ?? '?' }) : t('ui.account.not_linked')}</p>
                {data.linked ? (
                    <Button.Danger size='small' isSecondary isLoading={busy} onClick={unlink}>
                        {t('ui.account.unlink')}
                    </Button.Danger>
                ) : (
                    <Button size='small' onClick={() => window.location.assign('/discord/login')}>
                        <DiscordMark />
                        {t('ui.account.link')}
                    </Button>
                )}
            </div>
        </Card>
    );
}
