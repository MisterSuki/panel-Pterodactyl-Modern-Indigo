import { Button, Card, Input, fromNow, toast } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { Fingerprint, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { addPasskey, deletePasskey, deviceName, errorToast, getPasskeys, keys, passkeysSupported } from '../api';

/** The passkeys of the account, on the account page: sign in with the face, a finger or a PIN instead of a password. */
export function makePasskeysCard(enabled: boolean) {
    return function PasskeysCard() {
        const query = useQuery({ queryKey: keys.passkeys, queryFn: getPasskeys, enabled });
        const [name, setName] = useState(() => (typeof navigator === 'undefined' ? 'Passkey' : deviceName()));
        const [busy, setBusy] = useState<string | null>(null);
        if (!enabled) return null;

        const run = async (id: string, action: () => Promise<unknown>, done: string) => {
            setBusy(id);
            try {
                await action();
                toast.success(done);
                await query.refetch();
            } catch (error) {
                errorToast(error);
            } finally {
                setBusy(null);
            }
        };

        return (
            <Card title='Passkeys' icon={Fingerprint} loading={query.isLoading}>
                <div className='macc:space-y-4'>
                    <p className='macc:text-sm macc:text-muted-foreground'>
                        Sign in with Face ID, Touch ID, Windows Hello, your phone or a security key, without a password.
                    </p>
                    {(query.data ?? []).map((passkey) => (
                        <div key={passkey.id} className='macc:flex macc:items-center macc:justify-between macc:gap-3 macc:text-sm'>
                            <span className='macc:min-w-0'>
                                <strong className='macc:block macc:truncate'>{passkey.name}</strong>
                                <small className='macc:text-muted-foreground'>
                                    {passkey.last_used_at ? <>Last used {fromNow(passkey.last_used_at)}</> : 'Never used'}
                                </small>
                            </span>
                            <Button.Danger
                                size='small'
                                disabled={busy !== null}
                                onClick={() => window.confirm(`Remove the passkey "${passkey.name}"?`) && void run(`d${passkey.id}`, () => deletePasskey(passkey.id), 'The passkey was removed.')}
                            >
                                <Trash2 className='macc:size-4' />
                            </Button.Danger>
                        </div>
                    ))}
                    {passkeysSupported() ? (
                        <div className='macc:flex macc:gap-2'>
                            <Input value={name} maxLength={64} onChange={(e) => setName(e.target.value)} aria-label='Name of the passkey' />
                            <Button isLoading={busy === 'add'} disabled={busy !== null} onClick={() => void run('add', () => addPasskey(name.trim() || 'Passkey'), 'The passkey was added.')}>
                                Add a passkey
                            </Button>
                        </div>
                    ) : (
                        <p className='macc:text-xs macc:text-muted-foreground'>This browser cannot use passkeys here (they need HTTPS).</p>
                    )}
                </div>
            </Card>
        );
    };
}
