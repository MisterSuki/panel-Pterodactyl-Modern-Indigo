import { PanelLink, useCurrentUser } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { ShieldCheck } from 'lucide-react';
import { getStaffMe, keys } from '../api';

/** In the top bar, for someone with a staff role (a root administrator has the admin area). */
export default function StaffLink() {
    const user = useCurrentUser();
    const query = useQuery({ queryKey: keys.staffMe, queryFn: getStaffMe, enabled: !user.rootAdmin, staleTime: 300_000 });
    if (user.rootAdmin || (query.data?.permissions ?? []).length === 0) return null;

    return (
        <PanelLink
            destination={{ extension: 'mi-account', screen: 'staff' }}
            className='macc:inline-flex macc:items-center macc:gap-1.5 macc:rounded-full macc:px-3 macc:py-1.5 macc:text-sm macc:font-medium macc:text-muted-foreground macc:transition macc:hover:bg-muted macc:hover:text-foreground'
        >
            <ShieldCheck className='macc:size-4' aria-hidden />
            <span>Staff</span>
        </PanelLink>
    );
}
