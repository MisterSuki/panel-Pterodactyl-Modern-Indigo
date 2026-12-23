import { Badge, Card, PanelLink } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { Radio } from 'lucide-react';
import { ago, getOnline, keys, pageName } from '../api';

/** "Actifs maintenant" on the overview of the administration: who is on the panel, and where. */
export default function OnlineNow() {
    const query = useQuery({ queryKey: keys.online, queryFn: getOnline, refetchInterval: 15_000 });
    const people = query.data ?? [];

    return (
        <Card title={`Active now (${people.length})`} icon={Radio} loading={query.isLoading} className='macc:mt-6'>
            {people.length === 0 ? (
                <p className='macc:text-sm macc:text-muted-foreground'>Nobody is on the panel right now.</p>
            ) : (
                <div className='macc:grid macc:gap-2 macc:sm:grid-cols-2 macc:xl:grid-cols-3'>
                    {people.map((person) => (
                        <PanelLink
                            key={person.id}
                            destination={{ to: '/panel/users/$id', params: { id: String(person.id) } }}
                            className='macc:flex macc:items-center macc:gap-3 macc:rounded-lg macc:border macc:border-border macc:p-2 macc:hover:bg-muted'
                        >
                            {person.avatar ? (
                                <img src={person.avatar} alt='' className='macc:size-8 macc:rounded-full' />
                            ) : (
                                <span className='macc:flex macc:size-8 macc:items-center macc:justify-center macc:rounded-full macc:bg-muted macc:font-semibold'>
                                    {person.username.slice(0, 1).toUpperCase()}
                                </span>
                            )}
                            <span className='macc:min-w-0 macc:flex-1'>
                                <strong className='macc:flex macc:items-center macc:gap-1 macc:truncate macc:text-sm'>
                                    {person.username}
                                    {person.admin && (
                                        <Badge tone='info' size='sm' variant='soft'>
                                            Admin
                                        </Badge>
                                    )}
                                </strong>
                                <small className='macc:block macc:truncate macc:text-muted-foreground'>
                                    {pageName(person.page, person.server)}
                                    {person.server ? ` · ${person.server}` : ''}
                                </small>
                            </span>
                            <small className='macc:text-muted-foreground'>{ago(person.seconds)}</small>
                        </PanelLink>
                    ))}
                </div>
            )}
        </Card>
    );
}
