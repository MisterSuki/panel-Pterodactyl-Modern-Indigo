import { Alert, Button, useOpenLoginCheckpoint, usePanelLocation } from '@pterodactyl/sdk';
import { useEffect, useRef } from 'react';
import { useT } from '../shared';

const CODES = ['disabled', 'cancelled', 'failed', 'taken', 'admin_link', 'other_discord', 'no_account', 'no_email'];

/**
 * Under the login form: the "Sign in with Discord" button, the reason a Discord sign in did not work, and the hand over
 * to the two-factor page when the account has it.
 */
export function makeLoginDiscord(enabled: boolean) {
    return function LoginDiscord() {
        const { t } = useT();
        const location = usePanelLocation();
        const search = (location.search ?? {}) as Record<string, unknown>;
        const code = typeof search.discord === 'string' ? search.discord : null;
        const token = typeof search.token === 'string' ? search.token : null;
        const openCheckpoint = useOpenLoginCheckpoint();
        const opened = useRef(false);

        useEffect(() => {
            if (code === 'checkpoint' && token && !opened.current) {
                opened.current = true;
                void openCheckpoint(token);
            }
        }, [code, token, openCheckpoint]);

        if (!enabled && !(code && CODES.includes(code))) {
            return null;
        }

        return (
            <div className='msup:mx-auto msup:mt-4 msup:w-full msup:max-w-md msup:space-y-3 msup:px-4'>
                {code && CODES.includes(code) && <Alert type='warning'>{t(`ui.codes.${code}`)}</Alert>}
                {enabled && (
                    <>
                        <div className='msup:flex msup:items-center msup:gap-3 msup:text-xs msup:uppercase msup:text-muted-foreground'>
                            <span className='msup:h-px msup:flex-1 msup:bg-border' />
                            {t('ui.login.or')}
                            <span className='msup:h-px msup:flex-1 msup:bg-border' />
                        </div>
                        <Button className='msup:w-full' isSecondary onClick={() => window.location.assign('/discord/login')}>
                            <DiscordMark />
                            {t('ui.login.button')}
                        </Button>
                    </>
                )}
            </div>
        );
    };
}

export function DiscordMark() {
    return (
        <svg viewBox='0 0 24 24' aria-hidden='true' className='msup:mr-2 msup:size-4' fill='currentColor'>
            <path d='M20.32 4.37A19.8 19.8 0 0 0 15.4 2.8a13.7 13.7 0 0 0-.63 1.3 18.4 18.4 0 0 0-5.5 0 12.6 12.6 0 0 0-.64-1.3 19.7 19.7 0 0 0-4.92 1.53C.6 9.05-.24 13.6.18 18.1a19.9 19.9 0 0 0 6.03 3.05c.49-.66.92-1.36 1.3-2.1a12.9 12.9 0 0 1-2.05-.98l.5-.39a14.2 14.2 0 0 0 12.12 0l.5.39c-.65.39-1.34.72-2.05.99.37.73.81 1.43 1.3 2.09a19.8 19.8 0 0 0 6.03-3.05c.5-5.22-.84-9.73-3.54-13.73ZM8.02 15.33c-1.18 0-2.15-1.08-2.15-2.42 0-1.33.95-2.42 2.15-2.42 1.21 0 2.17 1.1 2.15 2.42 0 1.34-.95 2.42-2.15 2.42Zm7.96 0c-1.18 0-2.15-1.08-2.15-2.42 0-1.33.95-2.42 2.15-2.42 1.21 0 2.17 1.1 2.15 2.42 0 1.34-.94 2.42-2.15 2.42Z' />
        </svg>
    );
}
