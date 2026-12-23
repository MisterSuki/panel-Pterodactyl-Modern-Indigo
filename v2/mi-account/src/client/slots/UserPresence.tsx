import { Badge, Button, toast, httpErrorToHuman, useCurrentUser, type SlotComponentProps, type SlotData } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { LogIn } from 'lucide-react';
import { useState } from 'react';
import { ago, getUserPresence, keys, pageName, startImpersonation } from '../api';

/** On the page of a user in the administration: where they are right now, and "Sign in as this user". */
export default function UserPresence({ data }: SlotComponentProps<SlotData<'panel.users.detail.actions'>>) {
    const attributes = data.resource.attributes;
    const me = useCurrentUser();
    const query = useQuery({ queryKey: keys.user(attributes.id), queryFn: () => getUserPresence(attributes.id), refetchInterval: 15_000 });
    const [busy, setBusy] = useState(false);
    const presence = query.data;
    const canOpen = !attributes.root_admin && attributes.uuid !== me.uuid;

    const open = async () => {
        if (!window.confirm(`Sign in as ${attributes.username}? You will see the panel as they do, and can come back with the button of the top bar.`)) return;
        setBusy(true);
        try {
            window.location.assign(await startImpersonation(attributes.id));
        } catch (error) {
            toast.error(httpErrorToHuman(error));
            setBusy(false);
        }
    };

    return (
        <div className='macc:mb-4 macc:flex macc:flex-wrap macc:items-center macc:gap-3 macc:text-sm'>
            {presence &&
                (presence.online ? (
                    <Badge tone='success' size='sm' variant='soft'>
                        <span>Online</span>
                        {' · '}
                        <span>{pageName(presence.page, presence.server)}</span>
                        {presence.server ? ` · ${presence.server}` : ''}
                        {' · '}
                        {ago(presence.seconds ?? 0)}
                    </Badge>
                ) : (
                    <Badge tone='neutral' size='sm' variant='soft'>
                        {presence.seconds === null ? 'Never seen' : `Seen ${ago(presence.seconds)} ago`}
                    </Badge>
                ))}
            {canOpen && (
                <Button.Text size='small' isLoading={busy} disabled={busy} onClick={() => void open()}>
                    <LogIn className='macc:mr-1 macc:size-4' /> Sign in as this user
                </Button.Text>
            )}
        </div>
    );
}
