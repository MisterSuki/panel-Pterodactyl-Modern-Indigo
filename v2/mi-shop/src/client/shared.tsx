import { Badge, Button, Dialog, http, httpErrorToHuman, toast, useExtensionTranslation } from '@pterodactyl/sdk';
import { useState } from 'react';
import { CLIENT, type OrderStatus } from './api';

export function useT() {
    return useExtensionTranslation('messages');
}

export function errorToast(error: unknown) {
    toast.error(httpErrorToHuman(error));
}

const STATUS_TONE: Record<OrderStatus, 'success' | 'warning' | 'danger' | 'info' | 'neutral'> = {
    active: 'success',
    provisioning: 'info',
    expired: 'warning',
    failed: 'danger',
    cancelled: 'neutral',
};

export function StatusBadge({ status }: { status: OrderStatus }) {
    const { t } = useT();
    return (
        <Badge tone={STATUS_TONE[status]} size='sm' variant='soft'>
            {t(`ui.status.${status}`)}
        </Badge>
    );
}

/**
 * Asks how to pay what the credit does not cover, then sends the person to the provider. Only what is missing is asked:
 * the panel works it out from the price and the credit.
 */
export function PayDialog({
    open,
    onClose,
    providers,
    title,
    body,
    payload,
}: {
    open: boolean;
    onClose: () => void;
    providers: { code: string; label: string }[];
    title: string;
    body: React.ReactNode;
    payload: Record<string, number>;
}) {
    const { t } = useT();
    const [busy, setBusy] = useState<string | null>(null);

    const pay = async (provider: string) => {
        setBusy(provider);
        try {
            const { data } = await http.post(`${CLIENT}/topup`, { provider, ...payload });
            window.location.assign(data.url);
        } catch (error) {
            errorToast(error);
            setBusy(null);
        }
    };

    return (
        <Dialog open={open} onClose={onClose} title={title}>
            <div className='mshop:space-y-4'>
                <div className='mshop:text-sm mshop:text-muted-foreground'>{body}</div>
                {providers.length === 0 ? (
                    <p className='mshop:text-sm mshop:text-destructive'>{t('ui.pay.none')}</p>
                ) : (
                    <div className='mshop:flex mshop:flex-wrap mshop:gap-2'>
                        {providers.map((provider) => (
                            <Button key={provider.code} isLoading={busy === provider.code} disabled={busy !== null} onClick={() => pay(provider.code)}>
                                {t('ui.pay.with', { provider: provider.label })}
                            </Button>
                        ))}
                    </div>
                )}
            </div>
        </Dialog>
    );
}
