import { toast, httpErrorToHuman, useCurrentUser } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { UserRoundX } from 'lucide-react';
import { useState } from 'react';
import { getImpersonation, keys, stopImpersonation } from '../api';

/** In the top bar while an administrator uses the account of someone else: whose account, and the way back. */
export default function Impersonating() {
    const user = useCurrentUser();
    const query = useQuery({ queryKey: [...keys.impersonation, user.uuid], queryFn: getImpersonation, staleTime: 60_000 });
    const [busy, setBusy] = useState(false);
    if (!query.data?.active) return null;

    const back = async () => {
        setBusy(true);
        try {
            window.location.assign(await stopImpersonation());
        } catch (error) {
            toast.error(httpErrorToHuman(error));
            setBusy(false);
        }
    };

    return (
        <button
            type='button'
            disabled={busy}
            onClick={() => void back()}
            title={`Signed in as ${user.username} by ${query.data.admin}`}
            className='macc:inline-flex macc:items-center macc:gap-2 macc:rounded-full macc:bg-red-500/15 macc:px-3 macc:py-1 macc:text-xs macc:font-medium macc:text-red-400 macc:hover:bg-red-500/25'
        >
            <UserRoundX className='macc:size-4' />
            <span>
                {user.username} · <span>Back to my account</span>
            </span>
        </button>
    );
}
