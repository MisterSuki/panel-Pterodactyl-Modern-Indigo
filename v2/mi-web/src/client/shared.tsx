import { Badge, Button, http, httpErrorToHuman, toast, useCurrentServerUuid, useExtensionTranslation } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Copy } from 'lucide-react';
import { useState } from 'react';
import type { DnsRecord } from './api';
import { ADMIN, serverApi } from './api';

export function useT() {
    return useExtensionTranslation('messages');
}

export function errorToast(error: unknown) {
    toast.error(httpErrorToHuman(error));
}

/** A label above a control. */
export function Field({ label, hint, children }: { label: string; hint?: React.ReactNode; children: React.ReactNode }) {
    return (
        <label className='mweb:block mweb:space-y-1'>
            <span className='mweb:text-sm mweb:font-medium'>{label}</span>
            {children}
            {hint && <span className='mweb:block mweb:text-xs mweb:text-muted-foreground'>{hint}</span>}
        </label>
    );
}

export const cell = 'mweb:px-3 mweb:py-2 mweb:align-middle';

/** A plain table with the panel's colours. */
export function SimpleTable({ head, children }: { head: React.ReactNode[]; children: React.ReactNode }) {
    return (
        <div className='mweb:overflow-x-auto'>
            <table className='mweb:w-full mweb:text-left mweb:text-sm'>
                <thead className='mweb:text-xs mweb:uppercase mweb:text-muted-foreground'>
                    <tr>
                        {head.map((item, index) => (
                            <th key={index} className='mweb:px-3 mweb:py-2 mweb:font-medium'>
                                {item}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className='mweb:divide-y mweb:divide-border'>{children}</tbody>
            </table>
        </div>
    );
}

export function CopyButton({ value }: { value: string }) {
    const { t } = useT();
    return (
        <Button.Text size='xsmall' aria-label={t('ui.copy')} onClick={() => navigator.clipboard?.writeText(value).then(() => toast.success(t('ui.copied')))}>
            <Copy className='mweb:size-3.5' />
        </Button.Text>
    );
}

/** The DNS records a person has to create at their registrar. */
export function RecordsTable({ records, status }: { records: (DnsRecord & { status?: string | null; priority?: number | null })[]; status?: boolean }) {
    const { t } = useT();
    return (
        <SimpleTable head={[t('ui.dns.type'), t('ui.dns.name'), t('ui.dns.value'), ...(status ? [t('ui.dns.state')] : [])]}>
            {records.map((record, index) => (
                <tr key={index}>
                    <td className={cell}>
                        <code>{record.type}</code>
                    </td>
                    <td className={cell}>
                        <span className='mweb:inline-flex mweb:items-center mweb:gap-1 mweb:break-all'>
                            <code>{record.name}</code>
                            <CopyButton value={record.name} />
                        </span>
                    </td>
                    <td className={cell}>
                        <span className='mweb:inline-flex mweb:items-center mweb:gap-1 mweb:break-all'>
                            <code className='mweb:max-w-md mweb:truncate'>
                                {record.priority != null ? `${record.priority} ` : ''}
                                {record.content || '…'}
                            </code>
                            {record.content && <CopyButton value={record.content} />}
                        </span>
                    </td>
                    {status && (
                        <td className={cell}>
                            <RecordState state={record.status ?? null} />
                        </td>
                    )}
                </tr>
            ))}
        </SimpleTable>
    );
}

const STATE_TONE: Record<string, 'success' | 'warning' | 'danger' | 'neutral' | 'info'> = { ok: 'success', missing: 'warning', wrong: 'danger', unknown: 'neutral', pending: 'info' };

export function RecordState({ state }: { state: string | null }) {
    const { t } = useT();
    if (!state) {
        return <span className='mweb:text-muted-foreground'>—</span>;
    }
    return (
        <Badge tone={STATE_TONE[state] ?? 'neutral'} size='sm' variant='soft'>
            {t(`ui.dns.states.${state}`)}
        </Badge>
    );
}

/**
 * The data of a page of a server, and a way to send a change that answers with the new data. Every action of these
 * pages answers with the whole page, so one call refreshes everything.
 */
export function useServerPage<T>(path: string) {
    const uuid = useCurrentServerUuid() ?? '';
    const client = useQueryClient();
    const base = `${serverApi(uuid)}${path}`;
    const key = ['mi-web', uuid, path];
    const query = useQuery({ queryKey: key, queryFn: async (): Promise<T> => (await http.get(base)).data, enabled: uuid !== '' });
    const [busy, setBusy] = useState<string | null>(null);

    const send = async (id: string, method: 'post' | 'delete', url: string, body?: unknown, success?: string): Promise<boolean> => {
        setBusy(id);
        try {
            const { data } = method === 'post' ? await http.post(`${base}${url}`, body) : await http.delete(`${base}${url}`, { data: body });
            client.setQueryData(key, data);
            if (success) {
                toast.success(success);
            }
            return true;
        } catch (error) {
            errorToast(error);
            return false;
        } finally {
            setBusy(null);
        }
    };

    return { uuid, base, query, data: query.data, busy, send, key };
}

/** The same as useServerPage, for the admin pages. */
export function useAdminPage<T>(path: string) {
    const client = useQueryClient();
    const base = `${ADMIN}${path}`;
    const key = ['mi-web', 'admin', path];
    const query = useQuery({ queryKey: key, queryFn: async (): Promise<T> => (await http.get(base)).data });
    const [busy, setBusy] = useState<string | null>(null);

    const send = async <R = T,>(id: string, method: 'post' | 'delete', url: string, body?: unknown, success?: string, keep = false): Promise<R | null> => {
        setBusy(id);
        try {
            const { data } = method === 'post' ? await http.post(`${base}${url}`, body) : await http.delete(`${base}${url}`, { data: body });
            if (!keep) {
                client.setQueryData(key, data);
            }
            if (success) {
                toast.success(success);
            }
            return data as R;
        } catch (error) {
            errorToast(error);
            return null;
        } finally {
            setBusy(null);
        }
    };

    return { base, query, data: query.data, busy, send, refetch: query.refetch };
}
