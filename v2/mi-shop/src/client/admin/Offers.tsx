import { Alert, Badge, Button, Card, Checkbox, Dialog, Input, PageContentBlock, Select, Switch, TextArea, http, toast, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { FolderTree, Plus, Store } from 'lucide-react';
import { useState } from 'react';
import { shopBase } from '../api';
import { money, parseCents, size } from '../format';
import { errorToast, useT } from '../shared';
import { Field, SimpleTable, cell, useLookups, type Lookups } from './common';

interface AdminOffer {
    id: number;
    name: string;
    description: string | null;
    price_cents: number;
    duration_days: number;
    egg_id: number;
    egg: string | null;
    location_id: number;
    location: string | null;
    category_id: number | null;
    category: string | null;
    memory: number;
    disk: number;
    cpu: number;
    database_limit: number;
    allocation_limit: number;
    backup_limit: number;
    stock: number | null;
    position: number;
    environment: string;
    enabled: boolean;
    featured: boolean;
}

const offersKey = ['mi-shop', 'admin', 'offers'] as const;

export default function OffersScreen(_: ScreenComponentProps) {
    const { t, locale } = useT();
    const client = useQueryClient();
    const lookups = useLookups();
    const offers = useQuery({ queryKey: offersKey, queryFn: async (): Promise<AdminOffer[]> => (await http.get(`${shopBase()}/offers`)).data.offers });
    const [editing, setEditing] = useState<AdminOffer | 'new' | null>(null);
    const [selected, setSelected] = useState<number[]>([]);
    const [deleting, setDeleting] = useState(false);
    const [busy, setBusy] = useState(false);
    const refresh = () => client.invalidateQueries({ queryKey: ['mi-shop', 'admin'] });

    const bulk = async (action: string, clean = false) => {
        setBusy(true);
        try {
            const { data } = await http.post(`${shopBase()}/offers/bulk`, { offers: selected, action, clean_categories: clean });
            toast.success(t('ui.admin.bulk_done', { count: data.count }));
            setSelected([]);
            setDeleting(false);
            await refresh();
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(false);
        }
    };

    const list = offers.data ?? [];
    const currency = lookups.data?.currency ?? 'EUR';
    const allSelected = list.length > 0 && selected.length === list.length;

    return (
        <PageContentBlock title={t('ui.admin.offers')}>
            <div className='mshop:space-y-6'>
                <Card
                    title={t('ui.admin.offers')}
                    icon={Store}
                    loading={offers.isLoading}
                    actions={
                        <Button size='small' onClick={() => setEditing('new')}>
                            <Plus className='mshop:mr-1 mshop:inline mshop:size-4' aria-hidden />
                            {t('ui.admin.new_offer')}
                        </Button>
                    }
                >
                    {selected.length > 0 && (
                        <div className='mshop:mb-3 mshop:flex mshop:flex-wrap mshop:items-center mshop:gap-2 mshop:rounded-lg mshop:bg-muted mshop:p-2 mshop:text-sm'>
                            <span className='mshop:mr-2'>{t('ui.admin.selected', { count: selected.length })}</span>
                            <Button size='xsmall' isSecondary disabled={busy} onClick={() => bulk('enable')}>
                                {t('ui.admin.enable')}
                            </Button>
                            <Button size='xsmall' isSecondary disabled={busy} onClick={() => bulk('disable')}>
                                {t('ui.admin.disable')}
                            </Button>
                            <Button size='xsmall' isSecondary disabled={busy} onClick={() => bulk('feature')}>
                                {t('ui.admin.feature')}
                            </Button>
                            <Button size='xsmall' isSecondary disabled={busy} onClick={() => bulk('unfeature')}>
                                {t('ui.admin.unfeature')}
                            </Button>
                            <Button.Danger size='xsmall' disabled={busy} onClick={() => setDeleting(true)}>
                                {t('ui.admin.delete')}
                            </Button.Danger>
                        </div>
                    )}
                    {list.length === 0 ? (
                        <p className='mshop:text-sm mshop:text-muted-foreground'>{t('ui.admin.no_offers')}</p>
                    ) : (
                        <SimpleTable
                            head={[
                                <Checkbox
                                    key='all'
                                    aria-label={t('ui.admin.select_all')}
                                    checked={allSelected}
                                    onChange={(checked) => setSelected(checked ? list.map((offer) => offer.id) : [])}
                                />,
                                t('ui.admin.name'),
                                t('ui.admin.game'),
                                t('ui.admin.price'),
                                t('ui.admin.resources'),
                                t('ui.admin.state'),
                                '',
                            ]}
                        >
                            {list.map((offer) => (
                                <tr key={offer.id}>
                                    <td className={cell}>
                                        <Checkbox
                                            aria-label={offer.name}
                                            checked={selected.includes(offer.id)}
                                            onChange={(checked) =>
                                                setSelected(checked ? [...selected, offer.id] : selected.filter((id) => id !== offer.id))
                                            }
                                        />
                                    </td>
                                    <td className={cell}>
                                        <div className='mshop:font-medium'>{offer.name}</div>
                                        <div className='mshop:text-xs mshop:text-muted-foreground'>{offer.category ?? '—'}</div>
                                    </td>
                                    <td className={cell}>
                                        {offer.egg}
                                        <div className='mshop:text-xs mshop:text-muted-foreground'>{offer.location}</div>
                                    </td>
                                    <td className={cell}>
                                        {money(offer.price_cents, currency, locale)}
                                        <div className='mshop:text-xs mshop:text-muted-foreground'>{t('ui.offers.days', { days: offer.duration_days })}</div>
                                    </td>
                                    <td className={cell}>
                                        {size(offer.memory)} · {size(offer.disk)} · {offer.cpu}%
                                    </td>
                                    <td className={cell}>
                                        <div className='mshop:flex mshop:flex-wrap mshop:gap-1'>
                                            <Badge tone={offer.enabled ? 'success' : 'neutral'} size='sm'>
                                                {offer.enabled ? t('ui.admin.on_sale') : t('ui.admin.hidden')}
                                            </Badge>
                                            {offer.featured && (
                                                <Badge tone='accent' size='sm'>
                                                    {t('ui.offers.popular')}
                                                </Badge>
                                            )}
                                        </div>
                                    </td>
                                    <td className={`${cell} mshop:text-right`}>
                                        <Button.Text size='small' onClick={() => setEditing(offer)}>
                                            {t('ui.admin.edit')}
                                        </Button.Text>
                                    </td>
                                </tr>
                            ))}
                        </SimpleTable>
                    )}
                </Card>
                {lookups.data && <Categories lookups={lookups.data} onChange={refresh} />}
            </div>
            {editing !== null && lookups.data && (
                <OfferDialog offer={editing === 'new' ? null : editing} lookups={lookups.data} onClose={() => setEditing(null)} onSaved={refresh} />
            )}
            <DeleteDialog open={deleting} count={selected.length} busy={busy} onClose={() => setDeleting(false)} onConfirm={(clean) => bulk('delete', clean)} />
        </PageContentBlock>
    );
}

function DeleteDialog({ open, count, busy, onClose, onConfirm }: { open: boolean; count: number; busy: boolean; onClose: () => void; onConfirm: (clean: boolean) => void }) {
    const { t } = useT();
    const [clean, setClean] = useState(true);
    return (
        <Dialog.Confirm open={open} onClose={onClose} title={t('ui.admin.delete_title', { count })} confirm={t('ui.admin.delete')} pending={busy} onConfirmed={() => onConfirm(clean)}>
            <div className='mshop:space-y-3'>
                <p>{t('ui.admin.delete_body')}</p>
                <Switch checked={clean} onChange={setClean} label={t('ui.admin.clean_categories')} />
            </div>
        </Dialog.Confirm>
    );
}

function OfferDialog({ offer, lookups, onClose, onSaved }: { offer: AdminOffer | null; lookups: Lookups; onClose: () => void; onSaved: () => void }) {
    const { t } = useT();
    const [form, setForm] = useState(() => ({
        name: offer?.name ?? '',
        description: offer?.description ?? '',
        price: offer ? String(offer.price_cents / 100) : '9.99',
        duration_days: String(offer?.duration_days ?? 30),
        egg_id: offer?.egg_id ?? lookups.eggs[0]?.id ?? null,
        location_id: offer?.location_id ?? lookups.locations[0]?.id ?? null,
        category_id: offer?.category_id ?? 0,
        memory: String(offer?.memory ?? 2048),
        disk: String(offer?.disk ?? 10240),
        cpu: String(offer?.cpu ?? 100),
        database_limit: String(offer?.database_limit ?? 1),
        allocation_limit: String(offer?.allocation_limit ?? 0),
        backup_limit: String(offer?.backup_limit ?? 1),
        stock: offer?.stock === null || offer?.stock === undefined ? '' : String(offer.stock),
        position: String(offer?.position ?? 0),
        environment: offer?.environment ?? '',
        enabled: offer?.enabled ?? true,
        featured: offer?.featured ?? false,
    }));
    const [busy, setBusy] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const set = (patch: Partial<typeof form>) => setForm({ ...form, ...patch });
    const egg = lookups.eggs.find((item) => item.id === form.egg_id);
    const int = (value: string) => (value.trim() === '' ? null : Number.parseInt(value, 10));

    const save = async () => {
        setBusy(true);
        try {
            const payload = {
                name: form.name,
                description: form.description || null,
                price_cents: parseCents(form.price),
                duration_days: int(form.duration_days),
                egg_id: form.egg_id,
                location_id: form.location_id,
                category_id: form.category_id || null,
                memory: int(form.memory),
                disk: int(form.disk),
                cpu: int(form.cpu),
                database_limit: int(form.database_limit),
                allocation_limit: int(form.allocation_limit),
                backup_limit: int(form.backup_limit),
                stock: int(form.stock),
                position: int(form.position),
                environment: form.environment,
                enabled: form.enabled,
                featured: form.featured,
            };
            if (offer) await http.put(`${shopBase()}/offers/${offer.id}`, payload);
            else await http.post(`${shopBase()}/offers`, payload);
            toast.success(t('ui.admin.saved'));
            onSaved();
            onClose();
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(false);
        }
    };

    const remove = async () => {
        if (!offer) return;
        setBusy(true);
        try {
            await http.delete(`${shopBase()}/offers/${offer.id}`);
            onSaved();
            onClose();
        } catch (error) {
            errorToast(error);
            setBusy(false);
        }
    };

    const number = (key: keyof typeof form, label: string, hint?: string) => (
        <Field label={label} hint={hint}>
            <Input inputMode='numeric' value={String(form[key])} onChange={(event) => set({ [key]: event.target.value } as Partial<typeof form>)} />
        </Field>
    );

    return (
        <Dialog open onClose={onClose} title={offer ? t('ui.admin.edit_offer') : t('ui.admin.new_offer')}>
            <div className='mshop:max-h-[70vh] mshop:space-y-4 mshop:overflow-y-auto mshop:pr-1'>
                <Field label={t('ui.admin.name')}>
                    <Input value={form.name} maxLength={80} onChange={(event) => set({ name: event.target.value })} />
                </Field>
                <Field label={t('ui.admin.description')}>
                    <TextArea rows={2} value={form.description} onChange={(event) => set({ description: event.target.value })} />
                </Field>
                <div className='mshop:grid mshop:gap-3 mshop:sm:grid-cols-2'>
                    <Field label={t('ui.admin.price_with', { currency: lookups.currency })}>
                        <Input inputMode='decimal' value={form.price} onChange={(event) => set({ price: event.target.value })} />
                    </Field>
                    {number('duration_days', t('ui.admin.duration'))}
                    <Field label={t('ui.admin.game')}>
                        <Select value={form.egg_id} onChange={(value) => set({ egg_id: Number(value) })} options={lookups.eggs.map((item) => ({ value: item.id, label: item.name }))} />
                    </Field>
                    <Field label={t('ui.admin.location')}>
                        <Select
                            value={form.location_id}
                            onChange={(value) => set({ location_id: Number(value) })}
                            options={lookups.locations.map((item) => ({ value: item.id, label: item.name }))}
                        />
                    </Field>
                    <Field label={t('ui.admin.category')}>
                        <Select
                            value={form.category_id}
                            onChange={(value) => set({ category_id: Number(value) })}
                            options={[{ value: 0, label: t('ui.admin.no_category') }, ...lookups.categories.map((item) => ({ value: item.id, label: item.name }))]}
                        />
                    </Field>
                    {number('position', t('ui.admin.position'))}
                    {number('memory', t('ui.admin.memory_mb'))}
                    {number('disk', t('ui.admin.disk_mb'))}
                    {number('cpu', t('ui.admin.cpu_pct'), t('ui.admin.cpu_hint'))}
                    {number('database_limit', t('ui.resources.database'))}
                    {number('backup_limit', t('ui.resources.backup'))}
                    {number('allocation_limit', t('ui.admin.extra_ports'))}
                    {number('stock', t('ui.admin.stock'), t('ui.admin.stock_hint'))}
                </div>
                <Field label={t('ui.admin.variables')} hint={t('ui.admin.variables_hint')}>
                    <TextArea rows={3} value={form.environment} onChange={(event) => set({ environment: event.target.value })} />
                </Field>
                {egg && egg.required.length > 0 && <Alert type='info'>{t('ui.admin.required_variables', { names: egg.required.join(', ') })}</Alert>}
                <div className='mshop:flex mshop:flex-wrap mshop:gap-6'>
                    <Switch checked={form.enabled} onChange={(enabled) => set({ enabled })} label={t('ui.admin.on_sale')} />
                    <Switch checked={form.featured} onChange={(featured) => set({ featured })} label={t('ui.offers.popular')} />
                </div>
                <div className='mshop:flex mshop:justify-between mshop:gap-2 mshop:pt-2'>
                    {offer ? (
                        <Button.Danger isSecondary disabled={busy} onClick={() => setDeleting(true)}>
                            {t('ui.admin.delete')}
                        </Button.Danger>
                    ) : (
                        <span />
                    )}
                    <Button isLoading={busy} onClick={save}>
                        {t('ui.admin.save')}
                    </Button>
                </div>
            </div>
            <Dialog.Confirm
                open={deleting}
                onClose={() => setDeleting(false)}
                title={t('ui.admin.delete_title', { count: 1 })}
                confirm={t('ui.admin.delete')}
                pending={busy}
                onConfirmed={remove}
            >
                {t('ui.admin.delete_body')}
            </Dialog.Confirm>
        </Dialog>
    );
}

function Categories({ lookups, onChange }: { lookups: Lookups; onChange: () => void }) {
    const { t } = useT();
    const [name, setName] = useState('');
    const [busy, setBusy] = useState(false);

    const run = async (request: () => Promise<unknown>) => {
        setBusy(true);
        try {
            await request();
            onChange();
        } catch (error) {
            errorToast(error);
        } finally {
            setBusy(false);
        }
    };

    return (
        <Card title={t('ui.admin.categories')} icon={FolderTree}>
            <div className='mshop:space-y-3'>
                {lookups.categories.map((category) => (
                    <CategoryRow key={category.id} category={category} busy={busy} run={run} />
                ))}
                <div className='mshop:flex mshop:gap-2'>
                    <Input placeholder={t('ui.admin.new_category')} value={name} maxLength={60} onChange={(event) => setName(event.target.value)} />
                    <Button
                        disabled={!name.trim() || busy}
                        onClick={() =>
                            run(async () => {
                                await http.post(`${shopBase()}/categories`, { name, position: lookups.categories.length + 1 });
                                setName('');
                            })
                        }
                    >
                        {t('ui.admin.add')}
                    </Button>
                </div>
            </div>
        </Card>
    );
}

function CategoryRow({ category, busy, run }: { category: Lookups['categories'][number]; busy: boolean; run: (request: () => Promise<unknown>) => void }) {
    const { t } = useT();
    const [name, setName] = useState(category.name);
    const [position, setPosition] = useState(String(category.position));
    return (
        <div className='mshop:flex mshop:flex-wrap mshop:items-center mshop:gap-2'>
            <Input className='mshop:min-w-40 mshop:flex-1' value={name} maxLength={60} onChange={(event) => setName(event.target.value)} />
            <Input className='mshop:w-20' inputMode='numeric' aria-label={t('ui.admin.position')} value={position} onChange={(event) => setPosition(event.target.value)} />
            <span className='mshop:text-xs mshop:text-muted-foreground'>{t('ui.admin.offer_count', { count: category.offers })}</span>
            <Button size='small' isSecondary disabled={busy} onClick={() => run(() => http.put(`${shopBase()}/categories/${category.id}`, { name, position: Number(position) || 0 }))}>
                {t('ui.admin.save')}
            </Button>
            <Button.Danger size='small' isSecondary disabled={busy} onClick={() => run(() => http.delete(`${shopBase()}/categories/${category.id}`))}>
                {t('ui.admin.delete')}
            </Button.Danger>
        </div>
    );
}
