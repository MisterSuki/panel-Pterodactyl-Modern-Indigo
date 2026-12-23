import { Badge, Button, httpErrorToHuman, toast, useExtensionTranslation } from '@pterodactyl/sdk';
import { Check, FileText, Undo2, X } from 'lucide-react';
import { Fragment, useState, type ReactNode } from 'react';
import { changeAction, type FileChange } from './api';

export function useT() {
    return useExtensionTranslation('messages');
}

export function errorToast(error: unknown) {
    toast.error(httpErrorToHuman(error));
}

/** A label above a control. */
export function Field({ label, hint, children }: { label: string; hint?: ReactNode; children: ReactNode }) {
    return (
        <label className='mast:block mast:space-y-1'>
            <span className='mast:text-sm mast:font-medium'>{label}</span>
            {children}
            {hint && <span className='mast:block mast:text-xs mast:text-muted-foreground'>{hint}</span>}
        </label>
    );
}

// A small and safe Markdown for the answers of the AI: code blocks, lists, titles, `code` and **bold**. Everything is
// text for React (nothing is read as HTML), so an answer cannot put anything on the page.
function inline(text: string, key: string): ReactNode[] {
    return text.split(/(`[^`\n]+`|\*\*[^*\n]+\*\*)/g).map((part, index) => {
        if (part.length > 2 && part.startsWith('`') && part.endsWith('`')) {
            return (
                <code key={`${key}-${index}`} className='mast:rounded mast:bg-muted mast:px-1 mast:py-0.5 mast:text-[0.85em]'>
                    {part.slice(1, -1)}
                </code>
            );
        }
        if (part.length > 4 && part.startsWith('**') && part.endsWith('**')) {
            return (
                <strong key={`${key}-${index}`} className='mast:font-semibold'>
                    {part.slice(2, -2)}
                </strong>
            );
        }
        return part;
    });
}

const LIST = /^\s*([-*•]|\d+[.)])\s+/;

function blocks(text: string, key: string): ReactNode[] {
    const out: ReactNode[] = [];
    let paragraph: string[] = [];
    let list: { ordered: boolean; items: string[] } | null = null;

    const flushParagraph = () => {
        if (paragraph.length === 0) return;
        const n = out.length;
        out.push(
            <p key={`${key}-p${n}`} className='mast:my-1.5'>
                {paragraph.map((line, i) => (
                    <Fragment key={i}>
                        {i > 0 && <br />}
                        {inline(line, `${key}-p${n}-${i}`)}
                    </Fragment>
                ))}
            </p>,
        );
        paragraph = [];
    };
    const flushList = () => {
        if (!list) return;
        const n = out.length;
        const items = list.items.map((item, i) => <li key={i}>{inline(item, `${key}-l${n}-${i}`)}</li>);
        out.push(
            list.ordered ? (
                <ol key={`${key}-l${n}`} className='mast:my-1.5 mast:list-decimal mast:space-y-0.5 mast:pl-5'>
                    {items}
                </ol>
            ) : (
                <ul key={`${key}-l${n}`} className='mast:my-1.5 mast:list-disc mast:space-y-0.5 mast:pl-5'>
                    {items}
                </ul>
            ),
        );
        list = null;
    };

    for (const line of text.split('\n')) {
        const trimmed = line.trim();
        if (trimmed === '') {
            flushParagraph();
            flushList();
            continue;
        }
        const title = /^#{1,6}\s+(.*)$/.exec(trimmed);
        if (title) {
            flushParagraph();
            flushList();
            out.push(
                <p key={`${key}-h${out.length}`} className='mast:mt-3 mast:mb-1 mast:font-semibold'>
                    {inline(title[1], `${key}-h${out.length}`)}
                </p>,
            );
            continue;
        }
        const item = LIST.exec(line);
        if (item) {
            flushParagraph();
            const ordered = /\d/.test(item[1]);
            if (!list || list.ordered !== ordered) {
                flushList();
                list = { ordered, items: [] };
            }
            list.items.push(line.slice(item[0].length));
            continue;
        }
        if (list && /^\s{2,}/.test(line)) {
            // The rest of a list item, on the next line.
            list.items[list.items.length - 1] += ' ' + trimmed;
            continue;
        }
        flushList();
        paragraph.push(line);
    }
    flushParagraph();
    flushList();

    return out;
}

export function Markdown({ text }: { text: string }) {
    return (
        <div className='mast:text-sm mast:leading-relaxed mast:break-words'>
            {text.split('```').map((part, index) =>
                index % 2 === 1 ? (
                    <pre key={index} className='mast:my-2 mast:overflow-x-auto mast:rounded-lg mast:border mast:border-border mast:bg-muted mast:p-3 mast:text-xs mast:leading-5'>
                        <code>{part.replace(/^[A-Za-z0-9_+-]*\n/, '').replace(/\n$/, '')}</code>
                    </pre>
                ) : (
                    <Fragment key={index}>{blocks(part, String(index))}</Fragment>
                ),
            )}
        </div>
    );
}

const PREVIEW_LINES = 12;

function DiffLines({ text, sign, all }: { text: string; sign: '-' | '+'; all: boolean }) {
    if (text === '') return null;
    const lines = text.split('\n');
    return (
        <>
            {(all ? lines : lines.slice(0, PREVIEW_LINES)).map((line, index) => (
                <div key={index} className={'mast:whitespace-pre-wrap mast:break-all mast:px-2 ' + (sign === '-' ? 'mast:bg-red-500/10 mast:text-red-600 mast:dark:text-red-300' : 'mast:bg-green-500/10 mast:text-green-700 mast:dark:text-green-300')}>
                    <span className='mast:mr-2 mast:select-none mast:opacity-60'>{sign}</span>
                    {line || ' '}
                </div>
            ))}
        </>
    );
}

/**
 * A change of a file prepared by the assistant: what it changes (lines removed in red, added in green), and the
 * buttons to apply it, refuse it, or put the file back as it was.
 */
export function ChangeCard({ uuid, change, onChange }: { uuid: string; change: FileChange; onChange: (change: FileChange) => void }) {
    const { t } = useT();
    const [busy, setBusy] = useState(false);
    const [askForce, setAskForce] = useState(false);
    const [all, setAll] = useState(false);
    const long = change.hunks.some((hunk) => hunk.removed.split('\n').length > PREVIEW_LINES || hunk.added.split('\n').length > PREVIEW_LINES);

    const run = async (action: 'apply' | 'revert' | 'dismiss', force = false) => {
        setBusy(true);
        try {
            onChange(await changeAction(uuid, change.id, action, force));
            setAskForce(false);
            if (action === 'apply') toast.success(t('ui.change.applied_toast', { path: change.path }));
            if (action === 'revert') toast.success(t('ui.change.reverted_toast', { path: change.path }));
        } catch (error) {
            const status = (error as { response?: { status?: number } })?.response?.status;
            if (status === 409 && action === 'revert') {
                setAskForce(true);
            } else {
                errorToast(error);
            }
        } finally {
            setBusy(false);
        }
    };

    const tone = change.state === 'applied' ? 'success' : change.state === 'proposed' ? 'info' : 'neutral';

    return (
        <div className='mast:overflow-hidden mast:rounded-lg mast:border mast:border-border'>
            <div className='mast:flex mast:items-start mast:gap-2 mast:border-b mast:border-border mast:px-3 mast:py-2'>
                <FileText className='mast:mt-0.5 mast:size-4 mast:shrink-0 mast:text-muted-foreground' />
                <div className='mast:min-w-0 mast:flex-1'>
                    <p className='mast:break-all mast:font-mono mast:text-xs'>
                        {change.path} {change.created && <Badge size='sm' variant='soft' tone='accent'>{t('ui.change.new_file')}</Badge>}
                    </p>
                    {change.summary && <p className='mast:text-sm mast:text-muted-foreground'>{change.summary}</p>}
                </div>
                <Badge size='sm' variant='soft' tone={tone}>
                    {t(`ui.change.state.${change.state}`)}
                </Badge>
            </div>
            <div className='mast:max-h-96 mast:overflow-auto mast:py-1 mast:font-mono mast:text-xs'>
                {change.hunks.map((hunk, index) => (
                    <div key={index} className={index > 0 ? 'mast:mt-1 mast:border-t mast:border-border mast:pt-1' : ''}>
                        <DiffLines text={hunk.removed} sign='-' all={all} />
                        <DiffLines text={hunk.added} sign='+' all={all} />
                    </div>
                ))}
            </div>
            {long && (
                <button type='button' className='mast:w-full mast:border-t mast:border-border mast:py-1 mast:text-xs mast:text-muted-foreground mast:hover:text-foreground' onClick={() => setAll((value) => !value)}>
                    {all ? t('ui.change.less') : t('ui.change.more')}
                </button>
            )}
            <div className='mast:flex mast:flex-wrap mast:items-center mast:gap-2 mast:border-t mast:border-border mast:px-3 mast:py-2'>
                {change.state === 'proposed' && (
                    <>
                        <Button size='small' isLoading={busy} onClick={() => run('apply')}>
                            <Check className='mast:size-4' /> {t('ui.change.apply')}
                        </Button>
                        <Button.Text size='small' disabled={busy} onClick={() => run('dismiss')}>
                            <X className='mast:size-4' /> {t('ui.change.dismiss')}
                        </Button.Text>
                    </>
                )}
                {change.state === 'applied' && !askForce && (
                    <Button.Text size='small' isLoading={busy} onClick={() => run('revert')}>
                        <Undo2 className='mast:size-4' /> {t('ui.change.revert')}
                    </Button.Text>
                )}
                {askForce && (
                    <>
                        <span className='mast:text-xs mast:text-muted-foreground'>{t('ui.change.changed_since')}</span>
                        <Button.Danger size='small' isLoading={busy} onClick={() => run('revert', true)}>
                            {t('ui.change.revert_anyway')}
                        </Button.Danger>
                        <Button.Text size='small' onClick={() => setAskForce(false)}>
                            {t('ui.cancel')}
                        </Button.Text>
                    </>
                )}
            </div>
        </div>
    );
}
