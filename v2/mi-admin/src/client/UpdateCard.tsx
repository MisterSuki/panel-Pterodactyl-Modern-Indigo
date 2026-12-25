import { useState } from 'react';
import { Badge, Button, Card, httpErrorToHuman, toast } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { checkUpdate, getUpdate, keys, startUpdate } from './api';

/**
 * The block "Update" of 1.x at the top of the overview: the version of the theme against the one on GitHub, and one
 * button that updates the theme, its extensions and Pterodactyl, with the progress and the log of the update.
 */
export default function UpdateCard() {
    const client = useQueryClient();
    const [busy, setBusy] = useState<'start' | 'check' | null>(null);
    const query = useQuery({
        queryKey: keys.update,
        queryFn: getUpdate,
        // Followed every few seconds while an update is asked or runs.
        refetchInterval: (q) => (q.state.data?.updater.pending || q.state.data?.updater.state === 'running' ? 3000 : false),
    });
    const data = query.data;
    if (!data) {
        return null;
    }
    const { theme, updater } = data;
    const troubled = data.extensions.filter((extension) => extension.state !== 'on');
    const working = updater.pending || updater.state === 'running';

    const act = async (what: 'start' | 'check') => {
        setBusy(what);
        try {
            client.setQueryData(keys.update, what === 'start' ? await startUpdate() : await checkUpdate());
        } catch (error) {
            toast.error(httpErrorToHuman(error));
        } finally {
            setBusy(null);
        }
    };

    const badge = working ? (
        <Badge tone='warning' size='sm' variant='soft'>{updater.pending ? 'Update requested' : 'Update in progress'}</Badge>
    ) : !theme.known ? (
        <Badge tone='neutral' size='sm' variant='soft'>Unknown</Badge>
    ) : theme.upToDate ? (
        <Badge tone='success' size='sm' variant='soft'>Up to date</Badge>
    ) : (
        <Badge tone='info' size='sm' variant='soft'>Update available</Badge>
    );

    return (
        <Card title='Modern Indigo theme' className='madm:mb-6'>
            <div className='madm:flex madm:flex-wrap madm:items-center madm:justify-between madm:gap-4'>
                <div className='madm:min-w-0 madm:space-y-1'>
                    <div className='madm:flex madm:flex-wrap madm:items-center madm:gap-2'>{badge}</div>
                    <p className='madm:text-sm madm:text-muted-foreground'>
                        <span>Installed version</span> <code className='madm:font-mono madm:text-foreground'>{theme.installed ?? '?'}</code>
                        {' · '}
                        <span>Latest version</span> <code className='madm:font-mono madm:text-foreground'>{theme.latest ?? '?'}</code>
                        {' · '}
                        <span>Pterodactyl</span> <code className='madm:font-mono madm:text-foreground'>{data.panel}</code>
                    </p>
                    {theme.message && !theme.upToDate && (
                        <p className='madm:truncate madm:text-xs madm:text-muted-foreground' data-no-translate>
                            {theme.message}
                        </p>
                    )}
                </div>
                <div className='madm:flex madm:flex-wrap madm:gap-2'>
                    <Button.Text size='small' isLoading={busy === 'check'} disabled={working} onClick={() => act('check')}>
                        Check again
                    </Button.Text>
                    {updater.available && (
                        <Button size='small' isLoading={busy === 'start'} disabled={working} onClick={() => act('start')}>
                            Update now
                        </Button>
                    )}
                </div>
            </div>

            {troubled.length > 0 && (
                <div className='madm:mt-4 madm:rounded-xl madm:border madm:border-amber-400/30 madm:bg-amber-400/5 madm:p-3 madm:text-sm'>
                    <p className='madm:font-medium'>{troubled.some((extension) => extension.state !== 'warning') ? 'Some extensions of the theme are not running, so their pages are missing:' : 'Some extensions of the theme had an error:'}</p>
                    <ul className='madm:mt-2 madm:space-y-1'>
                        {troubled.map((extension) => (
                            <li key={extension.id}>
                                <code className='madm:font-mono madm:text-foreground' data-no-translate>
                                    {extension.id}
                                </code>{' '}
                                <span className='madm:text-amber-300'>
                                    {extension.state === 'missing' ? 'not installed' : extension.state === 'off' ? 'turned off' : extension.state === 'warning' ? 'running, last error' : 'stopped after an error'}
                                </span>
                                {extension.error && (
                                    <span className='madm:block madm:break-words madm:font-mono madm:text-xs madm:text-muted-foreground' data-no-translate>
                                        {extension.error}
                                    </span>
                                )}
                            </li>
                        ))}
                    </ul>
                    <p className='madm:mt-2 madm:text-muted-foreground'>{'Turn them on in Admin > Extensions, or run the update again.'}</p>
                </div>
            )}

            {!updater.available && (
                <div className='madm:mt-4 madm:text-sm madm:text-muted-foreground'>
                    <p>The update button needs the update service of the theme. Run this once as root on the panel server:</p>
                    <pre className='madm:mt-2 madm:overflow-x-auto madm:rounded-lg madm:bg-black/40 madm:p-3 madm:font-mono madm:text-xs madm:text-foreground'>
                        {theme.command}
                    </pre>
                </div>
            )}

            {(working || updater.state !== 'idle') && updater.log !== '' && (
                <div className='madm:mt-4'>
                    <p className='madm:mb-2 madm:text-sm'>
                        {updater.state === 'done' && !working ? (
                            <span className='madm:text-emerald-400'>The update is finished. Reload the page to use it.</span>
                        ) : updater.state === 'failed' && !working ? (
                            <span className='madm:text-red-400'>The update failed. Nothing is lost: the end of its log is below.</span>
                        ) : (
                            <span>The panel may be unavailable for a minute during the update.</span>
                        )}
                    </p>
                    <pre className='madm:max-h-64 madm:overflow-auto madm:rounded-lg madm:bg-black/40 madm:p-3 madm:font-mono madm:text-xs madm:text-muted-foreground'>
                        {updater.log}
                    </pre>
                </div>
            )}
        </Card>
    );
}
