import { useState } from 'react';
import { Button, Card, toast } from '@pterodactyl/sdk';
import { saveLanguage } from './api';
import { currentLanguage, setVisitorLanguage } from './translator';

const CHOICES = [
    { code: 'fr', label: 'Français' },
    { code: 'en', label: 'English' },
];

/** The languages as two buttons, the one in use highlighted. Their names stay in their own language. */
function Choices({ onPick, busy }: { onPick: (code: string) => void; busy?: string | null }) {
    const current = currentLanguage();

    return (
        <div className='mlang:flex mlang:flex-wrap mlang:gap-2' data-no-translate>
            {CHOICES.map((choice) => (
                <Button
                    key={choice.code}
                    size='small'
                    isSecondary={choice.code !== current}
                    isLoading={busy === choice.code}
                    onClick={() => choice.code !== current && onPick(choice.code)}
                    aria-pressed={choice.code === current}
                >
                    {choice.label}
                </Button>
            ))}
        </div>
    );
}

/** On the account page, as on 1.x: the language of the panel for this account. */
export function AccountLanguage() {
    const [busy, setBusy] = useState<string | null>(null);

    const pick = async (code: string) => {
        setBusy(code);
        try {
            await saveLanguage(code);
            // The visitor choice follows, so the sign-in page keeps it after signing out.
            setVisitorLanguage(code);
        } catch {
            toast.error('Unable to change the language');
            setBusy(null);
        }
    };

    return (
        <Card title='Language'>
            <div className='mlang:flex mlang:flex-wrap mlang:items-center mlang:justify-between mlang:gap-3'>
                <p className='mlang:text-sm mlang:text-muted-foreground'>Choose the language of the panel.</p>
                <Choices onPick={pick} busy={busy} />
            </div>
        </Card>
    );
}

/** Under the sign-in form: the language of a visitor, kept in their browser. */
export function LoginLanguage() {
    return (
        <div className='mlang:mx-auto mlang:mt-4 mlang:flex mlang:w-full mlang:max-w-md mlang:justify-center mlang:px-4'>
            <Choices onPick={setVisitorLanguage} />
        </div>
    );
}
