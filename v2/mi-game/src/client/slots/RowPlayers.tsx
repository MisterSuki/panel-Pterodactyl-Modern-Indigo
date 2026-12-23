import { Badge, useServerResources, type SlotComponentProps, type SlotData } from '@pterodactyl/sdk';
import { Users } from 'lucide-react';
import { playersText, usePlayers } from '../api';

/** On a card of the server list: the players on a running game server, asked every 20 seconds, as on 1.x. */
export default function RowPlayers({ data }: SlotComponentProps<SlotData<'dashboard.serverRow.metrics.after'>>) {
    const uuid = data.attributes.uuid;
    const state = useServerResources(uuid, (resources) => resources.attributes.current_state);
    const live = usePlayers(uuid, 20_000, state.data === 'running');
    if (state.data !== 'running' || !live.data?.online || live.data.players === null) return null;

    return (
        // The badge of the panel is a plain span: inline-flex keeps the icon and the count on one line, in the card.
        <div className='mgam:mt-3 mgam:flex'>
            <Badge tone='neutral' size='sm' variant='soft' className='mgam:inline-flex mgam:items-center mgam:gap-1'>
                <Users className='mgam:size-3 mgam:shrink-0' aria-hidden />
                {playersText(live.data.players, live.data.max_players)}
            </Badge>
        </div>
    );
}
