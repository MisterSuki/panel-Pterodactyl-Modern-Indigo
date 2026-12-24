import { http } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { shopBase, type Kind } from '../api';

export interface Lookups {
    currency: string;
    eggs: { id: number; name: string; kind: Kind; required: string[]; offers: number }[];
    locations: { id: number; name: string; description: string | null }[];
    categories: { id: number; name: string; position: number; offers: number }[];
    webhooks: { stripe: string; sumup: string };
}

export const lookupsKey = ['mi-shop', 'admin', 'lookups'] as const;

export function useLookups() {
    return useQuery({ queryKey: lookupsKey, queryFn: async (): Promise<Lookups> => (await http.get(`${shopBase()}/lookups`)).data });
}

/** A label above a control. */
export function Field({ label, hint, children }: { label: string; hint?: React.ReactNode; children: React.ReactNode }) {
    return (
        <label className='mshop:block mshop:space-y-1'>
            <span className='mshop:text-sm mshop:font-medium'>{label}</span>
            {children}
            {hint && <span className='mshop:block mshop:text-xs mshop:text-muted-foreground'>{hint}</span>}
        </label>
    );
}

/** A plain table with the panel's colours. */
export function SimpleTable({ head, children }: { head: React.ReactNode[]; children: React.ReactNode }) {
    return (
        <div className='mshop:overflow-x-auto'>
            <table className='mshop:w-full mshop:text-left mshop:text-sm'>
                <thead className='mshop:text-xs mshop:uppercase mshop:text-muted-foreground'>
                    <tr>
                        {head.map((cell, index) => (
                            <th key={index} className='mshop:px-3 mshop:py-2 mshop:font-medium'>
                                {cell}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className='mshop:divide-y mshop:divide-border'>{children}</tbody>
            </table>
        </div>
    );
}

export const cell = 'mshop:px-3 mshop:py-2 mshop:align-middle';
