import { Alert, Button, Input, httpErrorToHuman, usePanelLocation, useSiteSettings } from '@pterodactyl/sdk';
import { Fingerprint, UserPlus } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { captchaToken, loginWithPasskey, passkeyError, passkeysSupported, register, type RegisterValues } from '../api';

const EMPTY: RegisterValues = { username: '', email: '', name_first: '', name_last: '', password: '', password_confirmation: '' };

const FIELDS: { key: keyof RegisterValues; label: string; type: string; auto: string }[] = [
    { key: 'username', label: 'Username', type: 'text', auto: 'username' },
    { key: 'email', label: 'Email', type: 'email', auto: 'email' },
    { key: 'name_first', label: 'First name', type: 'text', auto: 'given-name' },
    { key: 'name_last', label: 'Last name', type: 'text', auto: 'family-name' },
    { key: 'password', label: 'Password', type: 'password', auto: 'new-password' },
    { key: 'password_confirmation', label: 'Confirm password', type: 'password', auto: 'new-password' },
];

/** Under the login form: "Sign in with a passkey" and "Create an account", as on 1.x. */
export function makeLoginExtras(passkeys: boolean, registration: boolean) {
    return function LoginExtras() {
        const location = usePanelLocation();
        const search = (location.search ?? {}) as Record<string, unknown>;
        const asked = search.register !== undefined || location.pathname.replace(/\/+$/, '').endsWith('/register');
        const recaptcha = useSiteSettings().recaptcha;
        const [open, setOpen] = useState(asked);
        const [values, setValues] = useState<RegisterValues>(EMPTY);
        const [busy, setBusy] = useState<'passkey' | 'register' | null>(null);
        const [error, setError] = useState<string | null>(null);

        const canPasskey = passkeys && passkeysSupported();
        if (!canPasskey && !registration) return null;

        const finish = (data: { complete: boolean; intended?: string }) => window.location.assign(data.intended || '/');

        const passkey = async () => {
            setBusy('passkey');
            setError(null);
            try {
                finish(await loginWithPasskey());
            } catch (e) {
                setError(passkeyError(e) ?? httpErrorToHuman(e));
                setBusy(null);
            }
        };

        const submit = async (event: FormEvent) => {
            event.preventDefault();
            setBusy('register');
            setError(null);
            try {
                const token = recaptcha.enabled ? await captchaToken(recaptcha.siteKey) : null;
                finish(await register(values, token));
            } catch (e) {
                setError(e instanceof Error && !('response' in e) ? e.message : httpErrorToHuman(e));
                setBusy(null);
            }
        };

        return (
            <div className={`macc:mx-auto macc:mt-4 macc:w-full macc:space-y-3 macc:px-4 ${open ? 'macc:max-w-2xl' : 'macc:max-w-md'}`}>
                {error && <Alert type='danger'>{error}</Alert>}
                {canPasskey && !open && (
                    <Button className='macc:w-full' isSecondary isLoading={busy === 'passkey'} disabled={busy !== null} onClick={() => void passkey()}>
                        <Fingerprint className='macc:mr-2 macc:size-4' />
                        Sign in with a passkey
                    </Button>
                )}
                {registration && !open && (
                    <p className='macc:text-center macc:text-sm macc:text-muted-foreground'>
                        No account yet?{' '}
                        <button type='button' className='macc:font-medium macc:text-primary macc:hover:underline' onClick={() => setOpen(true)}>
                            Create an account
                        </button>
                    </p>
                )}
                {registration && open && (
                    <form onSubmit={(e) => void submit(e)} className='macc:space-y-3 macc:rounded-lg macc:border macc:border-border macc:bg-card macc:p-4 macc:text-card-foreground macc:shadow-lg'>
                        <h2 className='macc:flex macc:items-center macc:gap-2 macc:font-semibold'>
                            <UserPlus className='macc:size-4' /> Create an account
                        </h2>
                        <div className='macc:grid macc:gap-3 macc:sm:grid-cols-2'>
                            {FIELDS.map((field) => (
                                <label key={field.key} className='macc:block macc:space-y-1'>
                                    <span className='macc:text-sm macc:font-medium'>{field.label}</span>
                                    <Input
                                        type={field.type}
                                        autoComplete={field.auto}
                                        required
                                        value={values[field.key]}
                                        onChange={(e) => setValues({ ...values, [field.key]: e.target.value })}
                                    />
                                </label>
                            ))}
                        </div>
                        <div className='macc:flex macc:gap-2'>
                            <Button type='submit' className='macc:flex-1' isLoading={busy === 'register'} disabled={busy !== null}>
                                Create my account
                            </Button>
                            <Button.Text type='button' onClick={() => (setOpen(false), setError(null))}>
                                Cancel
                            </Button.Text>
                        </div>
                    </form>
                )}
            </div>
        );
    };
}
