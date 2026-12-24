import { Card, PageContentBlock, PanelLink, type PanelDestination, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { ChevronRight, ShieldCheck } from 'lucide-react';
import { getStaffMe, keys } from '../api';

const PAGES: { permission: string; label: string; help: string; destination: PanelDestination }[] = [
    { permission: 'tickets.view', label: 'Support tickets', help: 'Read and answer the tickets of the people.', destination: { extension: 'mi-support', screen: 'staff-tickets' } },
    { permission: 'shop.view', label: 'Shop offers', help: 'The offers and their categories.', destination: { extension: 'mi-shop', screen: 'staff-offers' } },
    { permission: 'shop.view', label: 'Shop orders', help: 'The orders and their payments.', destination: { extension: 'mi-shop', screen: 'staff-orders' } },
    { permission: 'shop.view', label: 'Credit', help: 'The credit of the people.', destination: { extension: 'mi-shop', screen: 'staff-credit' } },
    { permission: 'shop.manage', label: 'Offer generator', help: 'Make several offers at once.', destination: { extension: 'mi-shop', screen: 'staff-generator' } },
];

/** The page of the staff: what their role opens to them. */
export default function StaffHome(_props: ScreenComponentProps) {
    const query = useQuery({ queryKey: keys.staffMe, queryFn: getStaffMe });
    const permissions = query.data?.permissions ?? [];
    const pages = PAGES.filter((page) => permissions.includes(page.permission));

    return (
        <PageContentBlock title='Staff'>
            <Card title={query.data?.role ? `Staff — ${query.data.role}` : 'Staff'} icon={ShieldCheck} loading={query.isLoading}>
                {pages.length === 0 && !query.isLoading ? (
                    <p className='macc:text-sm macc:text-muted-foreground'>Your account has no staff role.</p>
                ) : (
                    <div className='macc:divide-y macc:divide-border'>
                        {pages.map((page) => (
                            <PanelLink key={page.label} destination={page.destination} className='macc:flex macc:items-center macc:justify-between macc:gap-3 macc:py-3 macc:hover:text-primary'>
                                <span>
                                    <strong className='macc:block'>{page.label}</strong>
                                    <small className='macc:text-muted-foreground'>{page.help}</small>
                                </span>
                                <ChevronRight className='macc:size-4' />
                            </PanelLink>
                        ))}
                    </div>
                )}
            </Card>
        </PageContentBlock>
    );
}
