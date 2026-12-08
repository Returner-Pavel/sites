import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
    Alert, Button, Checkbox, Dialog, Empty, Input, Label, NewButton, PageContentBlock, Select, Table, toast,
} from '@pterodactyl/sdk';
import { Ban, Play, RefreshCw, ShieldCheck, Pencil, Trash2 } from 'lucide-react';
import { adminApi, adminSitesQuery, errorText, formatBytes, ownersQuery, parseAliases, type Site } from '../api';
import { SslBadge, StatusBadge, siteUrl } from '../components/Badges';

function OwnerSelect({ value, onChange, initial }: { value: number | null; onChange: (id: number) => void; initial?: Site['owner'] }) {
    const [query, setQuery] = useState('');
    const { data = [] } = useQuery(ownersQuery(query));
    const options = data.map((u) => ({ value: u.id, label: `${u.username} — ${u.email}`, textLabel: u.username }));
    if (initial && value === initial.id && !options.some((o) => o.value === initial.id)) {
        options.unshift({ value: initial.id, label: `${initial.username} — ${initial.email}`, textLabel: initial.username ?? '' });
    }
    return (
        <Select
            id={'st-owner'}
            value={value}
            options={options}
            placeholder={'Выберите пользователя'}
            searchPlaceholder={'Логин или e-mail'}
            emptyMessage={'Никого не найдено'}
            onSearchChange={setQuery}
            onChange={(v) => onChange(Number(v))}
        />
    );
}

type Form = { mode: 'create' } | { mode: 'edit'; site: Site };

export default function AdminSites() {
    const client = useQueryClient();
    const { data = [], isLoading, isFetching, error } = useQuery(adminSitesQuery());
    const [form, setForm] = useState<Form | null>(null);
    const [domain, setDomain] = useState('');
    const [aliases, setAliases] = useState('');
    const [owner, setOwner] = useState<number | null>(null);
    const [ssl, setSsl] = useState(true);
    const [busy, setBusy] = useState(false);
    const [deleting, setDeleting] = useState<Site | null>(null);

    const refresh = () => client.invalidateQueries({ queryKey: ['ext-sites'] });
    const act = async (fn: () => Promise<unknown>, ok?: string) => {
        setBusy(true);
        try {
            await fn();
            if (ok) toast.success(ok);
            await refresh();
            return true;
        } catch (e) {
            toast.error(errorText(e));
            return false;
        } finally {
            setBusy(false);
        }
    };

    const openCreate = () => {
        setDomain('');
        setAliases('');
        setOwner(null);
        setSsl(true);
        setForm({ mode: 'create' });
    };
    const openEdit = (site: Site) => {
        setAliases(site.aliases.join(', '));
        setOwner(site.owner?.id ?? null);
        setForm({ mode: 'edit', site });
    };

    const submit = async () => {
        if (!form) return;
        if (owner === null) return toast.error('Выберите владельца');
        const ok =
            form.mode === 'create'
                ? await act(() => adminApi.create({ domain: domain.trim(), aliases: parseAliases(aliases), user_id: owner, ssl }), 'Сайт создаётся')
                : await act(() => adminApi.update(form.site.uuid, { aliases: parseAliases(aliases), user_id: owner }), 'Сохранено');
        if (ok) setForm(null);
    };

    return (
        <PageContentBlock title={'Сайты'}>
            <div className={'st:flex st:flex-col st:gap-4'}>
                <div className={'st:flex st:flex-wrap st:items-center st:justify-between st:gap-2'}>
                    <div>
                        <h1 className={'st:text-xl st:font-semibold'}>Сайты</h1>
                        <p className={'st:text-sm st:text-muted-foreground'}>
                            Статические сайты на этом сервере: каталог, nginx, сертификат Let's Encrypt и SFTP для владельца.
                        </p>
                    </div>
                    <NewButton onClick={openCreate}>Новый сайт</NewButton>
                </div>

                {error && <Alert type={'danger'}>{errorText(error)}</Alert>}

                <Table<Site>
                    rows={data}
                    isFetching={isLoading || isFetching}
                    keyOf={(s) => s.uuid}
                    emptyState={
                        <Empty>
                            <p>Сайтов пока нет.</p>
                        </Empty>
                    }
                    columns={[
                        {
                            id: 'domain',
                            label: 'Домен',
                            sortValue: (s) => s.domain,
                            cell: (s) => (
                                <div className={'st:flex st:flex-col'}>
                                    <a href={siteUrl(s)} target={'_blank'} rel={'noreferrer noopener'} className={'st:font-mono st:hover:underline st:break-all'}>
                                        {s.domain}
                                    </a>
                                    {s.aliases.length > 0 && <span className={'st:text-xs st:text-muted-foreground st:break-all'}>{s.aliases.join(', ')}</span>}
                                    {s.last_error && <span className={'st:text-xs st:text-destructive st:break-all'}>{s.last_error}</span>}
                                </div>
                            ),
                        },
                        { id: 'owner', label: 'Владелец', sortValue: (s) => s.owner?.username ?? '', cell: (s) => s.owner?.username ?? '—' },
                        {
                            id: 'state',
                            label: 'Состояние',
                            cell: (s) => (
                                <div className={'st:flex st:flex-wrap st:gap-1'}>
                                    <StatusBadge site={s} />
                                    <SslBadge site={s} />
                                </div>
                            ),
                        },
                        { id: 'disk', label: 'Диск', sortValue: (s) => s.disk_bytes, cell: (s) => formatBytes(s.disk_bytes) },
                        {
                            id: 'actions',
                            label: '',
                            cell: (s) => (
                                <div className={'st:flex st:justify-end st:gap-1'}>
                                    <Button size={'xsmall'} isSecondary title={'Изменить'} aria-label={'Изменить'} onClick={() => openEdit(s)}>
                                        <Pencil className={'st:size-4'} />
                                    </Button>
                                    {s.status === 'error' && (
                                        <Button size={'xsmall'} isSecondary title={'Повторить создание'} aria-label={'Повторить создание'} disabled={busy}
                                            onClick={() => act(() => adminApi.provision(s.uuid), 'Запущено')}>
                                            <RefreshCw className={'st:size-4'} />
                                        </Button>
                                    )}
                                    {s.status === 'active' && !['active', 'pending', 'unavailable'].includes(s.ssl) && (
                                        <Button size={'xsmall'} isSecondary title={'Выпустить SSL'} aria-label={'Выпустить SSL'} disabled={busy}
                                            onClick={() => act(() => adminApi.ssl(s.uuid), 'Выпуск сертификата запущен')}>
                                            <ShieldCheck className={'st:size-4'} />
                                        </Button>
                                    )}
                                    {(s.status === 'active' || s.status === 'suspended') && (
                                        <Button size={'xsmall'} isSecondary title={s.status === 'suspended' ? 'Возобновить' : 'Приостановить'}
                                            aria-label={s.status === 'suspended' ? 'Возобновить' : 'Приостановить'} disabled={busy}
                                            onClick={() => act(() => adminApi.suspend(s.uuid, s.status !== 'suspended'))}>
                                            {s.status === 'suspended' ? <Play className={'st:size-4'} /> : <Ban className={'st:size-4'} />}
                                        </Button>
                                    )}
                                    <Button size={'xsmall'} color={'red'} isSecondary title={'Удалить'} aria-label={'Удалить'} onClick={() => setDeleting(s)}>
                                        <Trash2 className={'st:size-4'} />
                                    </Button>
                                </div>
                            ),
                        },
                    ]}
                />
            </div>

            <Dialog open={!!form} onClose={() => setForm(null)} title={form?.mode === 'edit' ? `Сайт ${form.site.domain}` : 'Новый сайт'}>
                <form className={'st:flex st:flex-col st:gap-3 st:min-w-[min(90vw,480px)]'} onSubmit={(e) => (e.preventDefault(), void submit())}>
                    {form?.mode === 'create' && (
                        <div className={'st:flex st:flex-col st:gap-1'}>
                            <Label htmlFor={'st-domain'}>Домен</Label>
                            <Input id={'st-domain'} autoFocus placeholder={'example.ru'} value={domain} onChange={(e) => setDomain(e.target.value)} />
                        </div>
                    )}
                    <div className={'st:flex st:flex-col st:gap-1'}>
                        <Label htmlFor={'st-aliases'}>Алиасы (через запятую)</Label>
                        <Input id={'st-aliases'} placeholder={'www.example.ru'} value={aliases} onChange={(e) => setAliases(e.target.value)} />
                    </div>
                    <div className={'st:flex st:flex-col st:gap-1'}>
                        <Label htmlFor={'st-owner'}>Владелец</Label>
                        <OwnerSelect value={owner} onChange={setOwner} initial={form?.mode === 'edit' ? form.site.owner : undefined} />
                    </div>
                    {form?.mode === 'create' && (
                        <label className={'st:flex st:items-center st:gap-2 st:text-sm'}>
                            <Checkbox checked={ssl} onChange={setSsl} />
                            Сразу выпустить сертификат (домен уже должен указывать на этот сервер)
                        </label>
                    )}
                </form>
                <Dialog.Footer>
                    <Button isSecondary onClick={() => setForm(null)}>Отмена</Button>
                    <Button isLoading={busy} onClick={() => void submit()}>{form?.mode === 'edit' ? 'Сохранить' : 'Создать'}</Button>
                </Dialog.Footer>
            </Dialog>

            <Dialog.Confirm
                open={!!deleting}
                onClose={() => setDeleting(null)}
                title={`Удалить сайт ${deleting?.domain}?`}
                confirm={'Удалить'}
                pending={busy}
                onConfirmed={async () => {
                    if (deleting && (await act(() => adminApi.destroy(deleting.uuid), 'Сайт удалён'))) setDeleting(null);
                }}
            >
                nginx-конфиг и системный пользователь будут удалены, сайт перестанет открываться. Файлы не стираются — они переносятся в
                корзину на сервере (каталог .trash), их можно восстановить вручную.
            </Dialog.Confirm>
        </PageContentBlock>
    );
}
