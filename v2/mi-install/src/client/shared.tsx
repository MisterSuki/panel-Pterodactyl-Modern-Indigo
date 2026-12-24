import { Alert, Badge, Input, Select, useExtensionTranslation } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useEffect, useRef, type ReactNode } from 'react';
import { getKey, type SshForm, type TaskStatus } from './api';

export function useT() {
    return useExtensionTranslation('messages');
}

export function Field({ label, children }: { label: string; children: ReactNode }) {
    return (
        <label className='minst:block minst:space-y-1.5'>
            <span className='minst:block minst:text-sm minst:font-medium'>{label}</span>
            {children}
        </label>
    );
}

export const emptySsh: SshForm = { host: '', port: 22, user: 'root', method: 'password', password: '' };

/** Where the machine is and how the panel signs in: a password used once, or the key of the panel. */
export function SshFields({ value, onChange }: { value: SshForm; onChange: (value: SshForm) => void }) {
    const { t } = useT();
    const key = useQuery({ queryKey: ['mi-install', 'key'], queryFn: getKey, enabled: value.method === 'key', staleTime: Infinity });
    const set = (patch: Partial<SshForm>) => onChange({ ...value, ...patch });

    return (
        <div className='minst:space-y-4'>
            <div className='minst:grid minst:gap-4 minst:sm:grid-cols-[1fr_8rem_10rem]'>
                <Field label={t('ui.host')}>
                    <Input value={value.host} placeholder='203.0.113.42' onChange={(event) => set({ host: event.currentTarget.value })} />
                </Field>
                <Field label={t('ui.port')}>
                    <Input type='number' value={String(value.port)} onChange={(event) => set({ port: Number(event.currentTarget.value) || 22 })} />
                </Field>
                <Field label={t('ui.user')}>
                    <Input value={value.user} onChange={(event) => set({ user: event.currentTarget.value })} />
                </Field>
            </div>
            <Field label={t('ui.method')}>
                <Select
                    value={value.method}
                    onChange={(method) => set({ method: method === 'key' ? 'key' : 'password' })}
                    options={[
                        { value: 'password', label: t('ui.with_password') },
                        { value: 'key', label: t('ui.with_key') },
                    ]}
                />
            </Field>
            {value.method === 'password' ? (
                <Field label={t('ui.password')}>
                    <Input type='password' autoComplete='off' value={value.password} onChange={(event) => set({ password: event.currentTarget.value })} />
                </Field>
            ) : (
                <div className='minst:space-y-1.5'>
                    <p className='minst:text-sm minst:text-muted-foreground'>{t('ui.key_help')}</p>
                    <code className='minst:block minst:break-all minst:rounded-md minst:bg-muted minst:p-3 minst:text-xs'>{key.data ?? '…'}</code>
                </div>
            )}
        </div>
    );
}

/** Where an installation is, with the last lines the machine wrote, followed live. */
export function TaskLog({ status }: { status: TaskStatus }) {
    const { t } = useT();
    const box = useRef<HTMLPreElement>(null);
    useEffect(() => {
        if (box.current) box.current.scrollTop = box.current.scrollHeight;
    }, [status.log]);
    if (status.state === 'idle') return null;

    return (
        <div className='minst:space-y-3'>
            <div className='minst:flex minst:flex-wrap minst:items-center minst:gap-2 minst:text-sm'>
                {status.state === 'running' && <Badge tone='info' variant='soft'>{t('ui.running')}</Badge>}
                {status.state === 'done' && <Badge tone='success' variant='soft'>{t('ui.done')}</Badge>}
                {status.state === 'failed' && <Badge tone='danger' variant='soft'>{t('ui.failed')}</Badge>}
                {status.fingerprint && <span className='minst:text-xs minst:text-muted-foreground'>{t('ui.fingerprint', { value: status.fingerprint })}</span>}
            </div>
            {status.state === 'failed' && status.message && <Alert type='danger'>{status.message}</Alert>}
            {status.log !== '' && (
                <pre ref={box} aria-label={t('ui.log')} className='minst:max-h-96 minst:overflow-auto minst:whitespace-pre-wrap minst:break-all minst:rounded-md minst:bg-black minst:p-3 minst:font-mono minst:text-xs minst:text-white'>
                    {status.log}
                </pre>
            )}
        </div>
    );
}
