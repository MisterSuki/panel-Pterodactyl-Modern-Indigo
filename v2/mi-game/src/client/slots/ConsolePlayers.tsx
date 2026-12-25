import { Button, Card, type SlotComponentProps, type SlotData } from '@pterodactyl/sdk';
import { ExternalLink, Users } from 'lucide-react';
import { VIA, playersText, useFiveM, usePlayers } from '../api';

/** Above the console: the players on the server right now, and the txAdmin of a FiveM server, as on 1.x. */
export default function ConsolePlayers({ data }: SlotComponentProps<SlotData<'server.console.before'>>) {
    const uuid = data.attributes.uuid;
    const live = usePlayers(uuid, 5_000);
    const fivem = useFiveM(uuid);
    const players = live.data?.online && live.data.players !== null ? live.data : null;
    const txadmin = fivem.data?.is_fivem && fivem.data.txadmin.enabled && fivem.data.txadmin.url ? fivem.data.txadmin.url : null;
    if (!players && !txadmin) return null;

    return (
        <Card className='mgam:page-width mgam:mt-6 mgam:mb-4'>
            <div className='mgam:flex mgam:flex-wrap mgam:items-center mgam:justify-between mgam:gap-3'>
                {players ? (
                    <div className='mgam:flex mgam:items-center mgam:gap-3'>
                        <Users className='mgam:size-5 mgam:text-primary' />
                        <span>
                            <span className='mgam:block mgam:text-xs mgam:text-muted-foreground'>Players online</span>
                            <strong className='mgam:text-lg'>{playersText(players.players ?? 0, players.max_players)}</strong>
                            {players.via && <span className='mgam:ml-2 mgam:text-xs mgam:text-muted-foreground'>{VIA[players.via]}</span>}
                        </span>
                    </div>
                ) : (
                    <span />
                )}
                {txadmin && (
                    <Button size='small' isSecondary onClick={() => window.open(txadmin, '_blank', 'noopener')}>
                        <ExternalLink className='mgam:mr-2 mgam:size-4' /> txAdmin
                    </Button>
                )}
            </div>
        </Card>
    );
}
