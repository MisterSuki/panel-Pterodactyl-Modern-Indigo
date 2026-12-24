import { PanelLink } from '@pterodactyl/sdk';
import { Activity } from 'lucide-react';

/** Above the list of servers: the way to the live list. */
export default function LiveServersLink() {
    return (
        <div className='madm:mb-4 madm:flex madm:justify-end'>
            <PanelLink destination={{ extension: 'mi-admin', screen: 'live-servers' }} className='madm:inline-flex madm:items-center madm:gap-1.5 madm:text-sm madm:font-medium madm:text-primary madm:hover:underline'>
                <Activity className='madm:size-4' /> Live servers and actions on several at once
            </PanelLink>
        </div>
    );
}
