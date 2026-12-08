import { useRef, useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Dialog, Empty, Input, Label, Spinner, Table, TextArea, toast, useNavigationBlocker } from '@pterodactyl/sdk';
import { Download, File, FilePlus, Folder, FolderPlus, Pencil, Trash2, Upload } from 'lucide-react';
import { errorText, filesQuery, formatBytes, joinPath, siteApi, type FileEntry } from '../api';

const TEXT_EXT = /\.(html?|css|js|mjs|json|txt|md|xml|svg|txt|csv|ya?ml|toml|ini|map|webmanifest|htaccess)$/i;

interface Props {
    uuid: string;
    readOnly: boolean;
}

export default function FileBrowser({ uuid, readOnly }: Props) {
    const [dir, setDir] = useState('/');
    const [editing, setEditing] = useState<{ path: string; content: string; original: string; isNew: boolean } | null>(null);
    const [prompt, setPrompt] = useState<{ kind: 'folder' | 'file' | 'rename'; entry?: FileEntry } | null>(null);
    const [promptValue, setPromptValue] = useState('');
    const [deleting, setDeleting] = useState<FileEntry | null>(null);
    const [busy, setBusy] = useState(false);
    const uploadRef = useRef<HTMLInputElement>(null);
    const client = useQueryClient();
    const { data, isLoading, isFetching, error } = useQuery(filesQuery(uuid, dir));

    useNavigationBlocker(!!editing && editing.content !== editing.original, { message: 'Отменить несохранённые изменения?' });

    const refresh = () => client.invalidateQueries({ queryKey: ['ext-sites', 'files', uuid] });
    const run = async (fn: () => Promise<unknown>, ok?: string) => {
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

    const open = async (entry: FileEntry) => {
        const path = joinPath(dir, entry.name);
        if (entry.kind === 'dir') return setDir(path);
        if (entry.kind !== 'file') return;
        if (!TEXT_EXT.test(entry.name) && entry.size > 0) return siteApi.download(uuid, path).catch((e) => toast.error(errorText(e)));
        try {
            const res = await siteApi.readFile(uuid, path);
            setEditing({ path, content: res.content, original: res.content, isNew: false });
        } catch (e) {
            toast.error(errorText(e));
        }
    };

    const save = async () => {
        if (!editing) return;
        const ok = await run(() => siteApi.writeFile(uuid, editing.path, editing.content), 'Сохранено');
        if (ok) setEditing({ ...editing, original: editing.content, isNew: false });
    };

    const submitPrompt = async () => {
        const name = promptValue.trim();
        if (!prompt || !name || name.includes('/')) return toast.error('Введите имя без «/»');
        let ok = false;
        if (prompt.kind === 'folder') ok = await run(() => siteApi.mkdir(uuid, joinPath(dir, name)));
        if (prompt.kind === 'rename' && prompt.entry)
            ok = await run(() => siteApi.rename(uuid, joinPath(dir, prompt.entry!.name), joinPath(dir, name)));
        if (prompt.kind === 'file') {
            setEditing({ path: joinPath(dir, name), content: '', original: '', isNew: true });
            ok = true;
        }
        if (ok) setPrompt(null);
    };

    const crumbs = dir.split('/').filter(Boolean);

    return (
        <div className={'st:flex st:flex-col st:gap-3'}>
            <div className={'st:flex st:flex-wrap st:items-center st:justify-between st:gap-2'}>
                <nav className={'st:flex st:flex-wrap st:items-center st:gap-1 st:text-sm st:font-mono'} aria-label={'Путь'}>
                    <button type={'button'} className={'st:hover:underline'} onClick={() => setDir('/')}>
                        public
                    </button>
                    {crumbs.map((c, i) => (
                        <span key={i} className={'st:flex st:items-center st:gap-1'}>
                            <span className={'st:text-muted-foreground'}>/</span>
                            <button type={'button'} className={'st:hover:underline'} onClick={() => setDir('/' + crumbs.slice(0, i + 1).join('/'))}>
                                {c}
                            </button>
                        </span>
                    ))}
                    {isFetching && <Spinner size={'small'} />}
                </nav>
                {!readOnly && (
                    <div className={'st:flex st:flex-wrap st:gap-2'}>
                        <Button size={'small'} isSecondary onClick={() => (setPromptValue(''), setPrompt({ kind: 'folder' }))}>
                            <FolderPlus className={'st:size-4'} /> Папка
                        </Button>
                        <Button size={'small'} isSecondary onClick={() => (setPromptValue('index.html'), setPrompt({ kind: 'file' }))}>
                            <FilePlus className={'st:size-4'} /> Файл
                        </Button>
                        <Button size={'small'} isLoading={busy} onClick={() => uploadRef.current?.click()}>
                            <Upload className={'st:size-4'} /> Загрузить
                        </Button>
                        <input
                            ref={uploadRef}
                            type={'file'}
                            multiple
                            hidden
                            onChange={(e) => {
                                const files = e.target.files;
                                if (files?.length) void run(() => siteApi.upload(uuid, dir, files), `Загружено файлов: ${files.length}`);
                                e.target.value = '';
                            }}
                        />
                    </div>
                )}
            </div>

            {error ? (
                <p className={'st:text-sm st:text-destructive'}>{errorText(error)}</p>
            ) : isLoading ? (
                <Spinner centered />
            ) : (
                <Table<FileEntry>
                    rows={[...(dir !== '/' ? [{ name: '..', kind: 'dir', size: 0, mtime: 0, mode: '' } as FileEntry] : []), ...(data?.entries ?? [])]}
                    keyOf={(r) => r.name}
                    emptyState={
                        <Empty>
                            <p>Папка пуста</p>
                        </Empty>
                    }
                    columns={[
                        {
                            id: 'name',
                            label: 'Имя',
                            cell: (r) => (
                                <button
                                    type={'button'}
                                    className={'st:flex st:items-center st:gap-2 st:text-left st:hover:underline'}
                                    onClick={() => (r.name === '..' ? setDir('/' + crumbs.slice(0, -1).join('/')) : open(r))}
                                >
                                    {r.kind === 'dir' ? <Folder className={'st:size-4 st:shrink-0'} /> : <File className={'st:size-4 st:shrink-0'} />}
                                    <span className={'st:font-mono st:break-all'}>{r.name}</span>
                                    {r.kind === 'link' && <span className={'st:text-xs st:text-muted-foreground'}>(ссылка)</span>}
                                </button>
                            ),
                        },
                        { id: 'size', label: 'Размер', cell: (r) => (r.kind === 'file' ? formatBytes(r.size) : '') },
                        {
                            id: 'mtime',
                            label: 'Изменён',
                            cell: (r) => (r.mtime ? new Date(r.mtime * 1000).toLocaleString('ru-RU') : ''),
                            cellClassName: 'st:hidden st:md:table-cell',
                            headerClassName: 'st:hidden st:md:table-cell',
                        },
                        {
                            id: 'actions',
                            label: '',
                            cell: (r) =>
                                r.name === '..' ? null : (
                                    <div className={'st:flex st:justify-end st:gap-1'}>
                                        {r.kind === 'file' && (
                                            <Button size={'xsmall'} isSecondary aria-label={'Скачать'} title={'Скачать'}
                                                onClick={() => siteApi.download(uuid, joinPath(dir, r.name)).catch((e) => toast.error(errorText(e)))}>
                                                <Download className={'st:size-4'} />
                                            </Button>
                                        )}
                                        {!readOnly && (
                                            <>
                                                <Button size={'xsmall'} isSecondary aria-label={'Переименовать'} title={'Переименовать'}
                                                    onClick={() => (setPromptValue(r.name), setPrompt({ kind: 'rename', entry: r }))}>
                                                    <Pencil className={'st:size-4'} />
                                                </Button>
                                                <Button size={'xsmall'} color={'red'} isSecondary aria-label={'Удалить'} title={'Удалить'} onClick={() => setDeleting(r)}>
                                                    <Trash2 className={'st:size-4'} />
                                                </Button>
                                            </>
                                        )}
                                    </div>
                                ),
                        },
                    ]}
                />
            )}

            <Dialog
                open={!!prompt}
                onClose={() => setPrompt(null)}
                title={prompt?.kind === 'folder' ? 'Новая папка' : prompt?.kind === 'file' ? 'Новый файл' : 'Переименовать'}
            >
                <form onSubmit={(e) => (e.preventDefault(), void submitPrompt())} className={'st:flex st:flex-col st:gap-2'}>
                    <Label htmlFor={'st-name'}>Имя</Label>
                    <Input id={'st-name'} autoFocus value={promptValue} onChange={(e) => setPromptValue(e.target.value)} />
                </form>
                <Dialog.Footer>
                    <Button isSecondary onClick={() => setPrompt(null)}>Отмена</Button>
                    <Button isLoading={busy} onClick={() => void submitPrompt()}>OK</Button>
                </Dialog.Footer>
            </Dialog>

            <Dialog.Confirm
                open={!!deleting}
                onClose={() => setDeleting(null)}
                title={`Удалить «${deleting?.name}»?`}
                confirm={'Удалить'}
                pending={busy}
                onConfirmed={async () => {
                    if (deleting && (await run(() => siteApi.remove(uuid, [joinPath(dir, deleting.name)]), 'Удалено'))) setDeleting(null);
                }}
            >
                {deleting?.kind === 'dir' ? 'Папка будет удалена вместе со всем содержимым.' : 'Действие необратимо.'}
            </Dialog.Confirm>

            <Dialog
                open={!!editing}
                onClose={() => {
                    if (editing && editing.content !== editing.original && !window.confirm('Закрыть без сохранения?')) return;
                    setEditing(null);
                }}
                title={<span className={'st:font-mono'}>{editing?.path}</span>}
            >
                <TextArea
                    className={'st:font-mono st:text-xs st:min-h-[55vh] st:w-full st:box-border st:whitespace-pre st:overflow-auto'}
                    spellCheck={false}
                    wrap={'off'}
                    value={editing?.content ?? ''}
                    readOnly={readOnly}
                    onChange={(e) => editing && setEditing({ ...editing, content: e.target.value })}
                    onKeyDown={(e) => {
                        if ((e.ctrlKey || e.metaKey) && e.key === 's') {
                            e.preventDefault();
                            void save();
                        }
                    }}
                />
                <Dialog.Footer>
                    <Button isSecondary onClick={() => setEditing(null)}>Закрыть</Button>
                    {!readOnly && (
                        <Button isLoading={busy} disabled={!editing || (!editing.isNew && editing.content === editing.original)} onClick={() => void save()}>
                            Сохранить (Ctrl+S)
                        </Button>
                    )}
                </Dialog.Footer>
            </Dialog>
        </div>
    );
}
