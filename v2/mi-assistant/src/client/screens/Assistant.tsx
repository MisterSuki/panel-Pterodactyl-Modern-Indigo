import { Alert, Button, Card, ServerContentBlock, TextArea, useCurrentServerUuid, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Bot, History, RotateCcw, Send, Sparkles, User } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { ask, getChanges, getInfo, keys, type FileChange, type Message } from '../api';
import { ChangeCard, Markdown, errorToast, useT } from '../shared';

interface Turn extends Message {
    changes?: FileChange[];
}

const SUGGESTIONS = ['crash', 'errors', 'lag', 'config'] as const;

/**
 * The AI assistant of the server: the person asks, it reads the console and the files, answers, and prepares changes
 * of files the person applies (or puts back) with a click.
 */
export default function Assistant(_props: ScreenComponentProps) {
    const { t } = useT();
    const uuid = useCurrentServerUuid() ?? '';
    const client = useQueryClient();
    const info = useQuery({ queryKey: keys.info(uuid), queryFn: () => getInfo(uuid), enabled: uuid !== '' });
    const history = useQuery({ queryKey: keys.changes(uuid), queryFn: () => getChanges(uuid), enabled: uuid !== '' && info.data?.files === true });
    const [turns, setTurns] = useState<Turn[]>([]);
    const [text, setText] = useState('');
    const [busy, setBusy] = useState(false);
    const [showHistory, setShowHistory] = useState(false);
    const end = useRef<HTMLDivElement>(null);

    useEffect(() => end.current?.scrollIntoView({ behavior: 'smooth', block: 'end' }), [turns.length, busy]);

    const send = async (question: string) => {
        const content = question.trim();
        if (content === '' || busy) return;
        const next: Turn[] = [...turns, { role: 'user', content }];
        setTurns(next);
        setText('');
        setBusy(true);
        try {
            const answer = await ask(uuid, next.map(({ role, content }) => ({ role, content })));
            setTurns([...next, { role: 'assistant', content: answer.answer, changes: answer.changes }]);
            client.setQueryData(keys.info(uuid), (old: typeof info.data) => (old ? { ...old, remaining: answer.remaining } : old));
            if (answer.changes.length > 0) void client.invalidateQueries({ queryKey: keys.changes(uuid) });
        } catch (error) {
            // The question stays in the box, to send it again.
            setTurns(turns);
            setText(content);
            errorToast(error);
        } finally {
            setBusy(false);
        }
    };

    const updateChange = (updated: FileChange) => {
        setTurns((list) => list.map((turn) => (turn.changes ? { ...turn, changes: turn.changes.map((change) => (change.id === updated.id ? updated : change)) } : turn)));
        client.setQueryData(keys.changes(uuid), (old: FileChange[] | undefined) => old?.map((change) => (change.id === updated.id ? updated : change)));
    };

    if (info.isLoading) {
        return <ServerContentBlock title={t('ui.assistant.title')}>{null}</ServerContentBlock>;
    }
    if (!info.data?.enabled) {
        return (
            <ServerContentBlock title={t('ui.assistant.title')}>
                <Alert type='info'>{t('ui.assistant.disabled')}</Alert>
            </ServerContentBlock>
        );
    }
    const remaining = info.data.remaining;

    return (
        <ServerContentBlock title={t('ui.assistant.title')}>
            <div className='mast:space-y-6'>
                <Card
                    title={t('ui.assistant.title')}
                    icon={Sparkles}
                    actions={
                        turns.length > 0 && (
                            <Button.Text size='small' disabled={busy} onClick={() => setTurns([])}>
                                <RotateCcw className='mast:mr-1 mast:size-4' />
                                {t('ui.assistant.new_chat')}
                            </Button.Text>
                        )
                    }
                >
                    <p className='mast:mb-4 mast:text-sm mast:text-muted-foreground'>{t('ui.assistant.subtitle')}</p>
                    {turns.length === 0 && (
                        <div className='mast:mb-4 mast:flex mast:flex-wrap mast:gap-2'>
                            {SUGGESTIONS.map((key) => (
                                <Button.Text key={key} size='small' disabled={busy} onClick={() => void send(t(`ui.assistant.suggestions.${key}`))}>
                                    {t(`ui.assistant.suggestions.${key}`)}
                                </Button.Text>
                            ))}
                        </div>
                    )}
                    <div className='mast:space-y-4'>
                        {turns.map((turn, index) => (
                            <div key={index} className='mast:flex mast:gap-3'>
                                <span className={'mast:mt-0.5 mast:flex mast:size-7 mast:shrink-0 mast:items-center mast:justify-center mast:rounded-full ' + (turn.role === 'user' ? 'mast:bg-muted' : 'mast:bg-primary/15 mast:text-primary')}>
                                    {turn.role === 'user' ? <User className='mast:size-4' /> : <Bot className='mast:size-4' />}
                                </span>
                                <div className='mast:min-w-0 mast:flex-1 mast:space-y-3'>
                                    {turn.role === 'user' ? <p className='mast:whitespace-pre-wrap mast:text-sm'>{turn.content}</p> : <Markdown text={turn.content} />}
                                    {turn.changes?.map((change) => <ChangeCard key={change.id} uuid={uuid} change={change} onChange={updateChange} />)}
                                </div>
                            </div>
                        ))}
                        {busy && (
                            <div className='mast:flex mast:items-center mast:gap-3 mast:text-sm mast:text-muted-foreground'>
                                <span className='mast:flex mast:size-7 mast:items-center mast:justify-center mast:rounded-full mast:bg-primary/15 mast:text-primary'>
                                    <Bot className='mast:size-4 mast:animate-pulse' />
                                </span>
                                {t('ui.assistant.thinking')}
                            </div>
                        )}
                        <div ref={end} />
                    </div>
                    <form
                        className='mast:mt-4 mast:space-y-2'
                        onSubmit={(event) => {
                            event.preventDefault();
                            void send(text);
                        }}
                    >
                        <TextArea
                            rows={3}
                            value={text}
                            maxLength={4000}
                            placeholder={t('ui.assistant.placeholder')}
                            disabled={busy || remaining === 0}
                            onChange={(event) => setText(event.target.value)}
                            onKeyDown={(event) => {
                                if (event.key === 'Enter' && !event.shiftKey) {
                                    event.preventDefault();
                                    void send(text);
                                }
                            }}
                        />
                        <div className='mast:flex mast:flex-wrap mast:items-center mast:justify-between mast:gap-2'>
                            <span className='mast:text-xs mast:text-muted-foreground'>
                                {remaining === null ? t('ui.assistant.privacy') : t('ui.assistant.remaining', { count: remaining })}
                            </span>
                            <Button type='submit' size='small' isLoading={busy} disabled={text.trim() === '' || remaining === 0}>
                                <Send className='mast:mr-1 mast:size-4' />
                                {t('ui.assistant.send')}
                            </Button>
                        </div>
                    </form>
                </Card>

                {info.data.files && (history.data?.length ?? 0) > 0 && (
                    <Card
                        title={t('ui.history.title')}
                        icon={History}
                        actions={
                            <Button.Text size='small' onClick={() => setShowHistory((value) => !value)}>
                                {showHistory ? t('ui.history.hide') : t('ui.history.show', { count: history.data?.length ?? 0 })}
                            </Button.Text>
                        }
                    >
                        <p className='mast:text-sm mast:text-muted-foreground'>{t('ui.history.subtitle')}</p>
                        {showHistory && (
                            <div className='mast:mt-4 mast:space-y-3'>
                                {history.data?.map((change) => <ChangeCard key={change.id} uuid={uuid} change={change} onChange={updateChange} />)}
                            </div>
                        )}
                    </Card>
                )}
            </div>
        </ServerContentBlock>
    );
}
