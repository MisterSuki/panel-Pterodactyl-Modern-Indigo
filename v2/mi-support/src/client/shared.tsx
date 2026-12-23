import { Badge, Button, Switch, TextArea, cn, http, httpErrorToHuman, toast, useExtensionTranslation } from '@pterodactyl/sdk';
import { useEffect, useRef, useState } from 'react';
import type { Message, Priority, TicketStatus } from './api';

export function useT() {
    return useExtensionTranslation('messages');
}

export function errorToast(error: unknown) {
    toast.error(httpErrorToHuman(error));
}

export function dateTime(value: string, locale: string): string {
    return new Date(value).toLocaleString(locale, { dateStyle: 'medium', timeStyle: 'short' });
}

const STATUS_TONE: Record<TicketStatus, 'warning' | 'success' | 'neutral'> = { open: 'warning', answered: 'success', closed: 'neutral' };
const PRIORITY_TONE: Record<Priority, 'neutral' | 'info' | 'warning' | 'danger'> = { low: 'neutral', normal: 'info', high: 'warning', urgent: 'danger' };

export function StatusBadge({ status }: { status: TicketStatus }) {
    const { t } = useT();
    return (
        <Badge tone={STATUS_TONE[status]} size='sm' variant='soft'>
            {t(`ui.status.${status}`)}
        </Badge>
    );
}

export function PriorityBadge({ priority }: { priority: Priority }) {
    const { t } = useT();
    return (
        <Badge tone={PRIORITY_TONE[priority]} size='sm' variant='solid'>
            {t(`ui.priorities.${priority}`)}
        </Badge>
    );
}

/** A label above a control. */
export function Field({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <label className='msup:block msup:space-y-1'>
            <span className='msup:text-sm msup:font-medium'>{label}</span>
            {children}
        </label>
    );
}

/**
 * The messages of a ticket, kept up to date: every few seconds the page asks for the messages after the last one it
 * has, so an answer shows without reloading.
 */
export function useConversation(base: string, initial: Message[] | undefined, onStatus: (status: TicketStatus) => void) {
    const [messages, setMessages] = useState<Message[]>([]);
    const last = useRef(0);
    const status = useRef(onStatus);
    status.current = onStatus;

    useEffect(() => {
        if (initial) {
            setMessages(initial);
            last.current = initial.at(-1)?.id ?? 0;
        }
    }, [initial]);

    useEffect(() => {
        if (!initial) {
            return;
        }
        let stopped = false;
        const poll = async () => {
            if (document.hidden) {
                return;
            }
            try {
                const { data } = await http.get(`${base}/messages`, { params: { after: last.current } });
                if (stopped) {
                    return;
                }
                status.current(data.status);
                if (data.messages.length > 0) {
                    append(data.messages);
                }
            } catch {
                // The next round tries again.
            }
        };
        const timer = window.setInterval(poll, 4000);
        return () => {
            stopped = true;
            window.clearInterval(timer);
        };
    }, [base, initial]);

    const append = (more: Message[]) => {
        setMessages((current) => {
            const known = new Set(current.map((message) => message.id));
            const next = [...current, ...more.filter((message) => !known.has(message.id))];
            last.current = Math.max(last.current, ...next.map((message) => message.id));
            return next;
        });
    };

    return { messages, append };
}

export function MessageList({ messages, staffView }: { messages: Message[]; staffView: boolean }) {
    const { t, locale } = useT();
    const end = useRef<HTMLDivElement>(null);

    useEffect(() => {
        end.current?.scrollIntoView?.({ block: 'nearest' });
    }, [messages.length]);

    return (
        <div className='msup:space-y-3'>
            {messages.map((message) => {
                const right = staffView ? message.staff : message.mine;
                return (
                    <div key={message.id} className={cn('msup:flex', right ? 'msup:justify-end' : 'msup:justify-start')}>
                        <div
                            className={cn(
                                'msup:max-w-[85%] msup:rounded-lg msup:border msup:px-4 msup:py-3',
                                message.internal
                                    ? 'msup:border-warning/50 msup:bg-warning/10'
                                    : message.staff
                                      ? 'msup:border-primary/40 msup:bg-primary/10'
                                      : 'msup:border-border msup:bg-card',
                            )}
                        >
                            <div className='msup:mb-1 msup:flex msup:flex-wrap msup:items-center msup:gap-2 msup:text-xs msup:text-muted-foreground'>
                                <span className='msup:font-semibold msup:text-foreground'>{message.mine && !staffView ? t('ui.you') : message.author}</span>
                                {message.staff && !message.internal && <Badge tone='accent' size='sm'>{t('ui.staff')}</Badge>}
                                {message.internal && <Badge tone='warning' size='sm'>{t('ui.note')}</Badge>}
                                <span>{dateTime(message.at, locale)}</span>
                            </div>
                            <div className='msup:whitespace-pre-wrap msup:break-words msup:text-sm'>{message.body}</div>
                        </div>
                    </div>
                );
            })}
            <div ref={end} />
        </div>
    );
}

/** The box to write an answer; the staff can also write an internal note. */
export function Composer({ base, onSent, allowInternal = false, max = 5000 }: { base: string; onSent: (message: Message) => void; allowInternal?: boolean; max?: number }) {
    const { t } = useT();
    const [body, setBody] = useState('');
    const [internal, setInternal] = useState(false);
    const [busy, setBusy] = useState(false);

    const send = async () => {
        if (body.trim() === '') {
            return;
        }
        setBusy(true);
        try {
            const { data } = await http.post(`${base}/messages`, allowInternal ? { message: body, internal } : { message: body });
            onSent(data);
            setBody('');
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className='msup:space-y-2'>
            <TextArea
                rows={4}
                value={body}
                maxLength={max}
                placeholder={t('ui.write')}
                onChange={(event) => setBody(event.target.value)}
                onKeyDown={(event) => {
                    if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
                        event.preventDefault();
                        void send();
                    }
                }}
            />
            <div className='msup:flex msup:flex-wrap msup:items-center msup:justify-between msup:gap-3'>
                {allowInternal ? <Switch checked={internal} onChange={setInternal} label={t('ui.admin.internal')} /> : <span />}
                <Button isLoading={busy} disabled={body.trim() === ''} onClick={send}>
                    {t('ui.send')}
                </Button>
            </div>
        </div>
    );
}
