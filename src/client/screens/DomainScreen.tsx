import { useEffect, useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
    Alert, Badge, Button, Dialog, FileInput, Input, Label, Select, ServerContentBlock, Spinner, Switch, TextArea, TitledGreyBox, toast,
    useCurrentServerUuid, type ScreenComponentProps,
} from '@pterodactyl/sdk';
import { ExternalLink, FileKey, Globe, Lock, Network } from 'lucide-react';
import { errorText, serverDomainApi, serverDomainQuery, type ServerDomainState } from '../api';

const date = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('ru-RU') : '—');

function Step({ n, title, done, children, icon }: { n: number; title: string; done: boolean; children: React.ReactNode; icon: typeof Globe }) {
    return (
        <TitledGreyBox
            title={
                <span className={'st:flex st:items-center st:gap-2'}>
                    <span>{n}. {title}</span>
                    {done && <Badge tone={'success'} variant={'soft'} size={'sm'}>готово</Badge>}
                </span>
            }
            icon={icon}
        >
            {children}
        </TitledGreyBox>
    );
}

/** Порт на локальном IP ноды: снаружи недоступен, сайт открывается только через nginx. */
function LocalPort({ data, busy, onClaim }: { data: ServerDomainState; busy: boolean; onClaim: () => void }) {
    const { ip, used, limit } = data.local;
    if (limit === 0 && used === 0) return null;
    const primaryLocal = !!data.allocations.find((a) => a.is_default)?.local;

    return (
        <div className={'st:flex st:flex-wrap st:items-center st:gap-2 st:border-t st:border-border st:pt-3'}>
            <div className={'st:flex st:min-w-0 st:flex-1 st:flex-col st:gap-0.5'}>
                <span className={'st:font-medium'}>Локальный порт</span>
                <span className={'st:text-muted-foreground'}>
                    Порт на внутреннем адресе <span className={'st:font-mono'}>{ip}</span>: снаружи закрыт, сайт открывается только через nginx.
                    Становится основным — после получения перезапустите сервер. Использовано {used} из {limit}.
                </span>
            </div>
            {primaryLocal && <Badge tone={'success'} variant={'soft'} size={'sm'}>основной порт локальный</Badge>}
            <Button size={'small'} isSecondary isLoading={busy} disabled={used >= limit} onClick={onClaim}>
                <Network className={'st:size-4'} /> Получить локальный порт
            </Button>
        </div>
    );
}

export default function DomainScreen(_: ScreenComponentProps) {
    const uuid = useCurrentServerUuid() ?? '';
    const client = useQueryClient();
    const { data, isLoading, error } = useQuery(serverDomainQuery(uuid));
    const [domain, setDomain] = useState('');
    const [editing, setEditing] = useState(false);
    const [busy, setBusy] = useState<string | null>(null);
    const [certText, setCertText] = useState('');
    const [keyText, setKeyText] = useState('');
    const [certFile, setCertFile] = useState<File | null>(null);
    const [keyFile, setKeyFile] = useState<File | null>(null);
    const [removing, setRemoving] = useState(false);
    const [allocationId, setAllocationId] = useState<number | null>(null);

    useEffect(() => setDomain(data?.domain?.domain ?? ''), [data?.domain?.domain]);
    useEffect(() => setAllocationId(data?.allocation.id ?? null), [data?.allocation.id]);

    if (isLoading) return <Spinner centered />;
    if (error || !data) {
        return (
            <ServerContentBlock title={'Домен'}>
                <Alert type={'danger'}>{errorText(error)}</Alert>
            </ServerContentBlock>
        );
    }

    const d = data.domain;
    const port = data.allocation.port;
    const direct = data.allocation.public !== false && (d?.direct ?? true);
    const portOptions = data.allocations.map((a) => ({
        value: a.id,
        label: `${a.alias || a.ip}:${a.port}${a.is_default ? ' (основной)' : ''}${a.local ? ' — локальный' : a.public ? '' : ' — внутренний'}`,
        textLabel: `${a.alias || a.ip}:${a.port}`,
    }));
    const portSelect = data.allocations.length > 1 && (
        <div className={'st:flex st:min-w-56 st:flex-col st:gap-1'}>
            <Label htmlFor={'st-port'}>Порт сайта</Label>
            <Select id={'st-port'} value={allocationId ?? data.allocation.id} options={portOptions}
                onChange={(v) => {
                    const id = Number(v);
                    setAllocationId(id);
                    if (d && !editing) act('port', () => serverDomainApi.allocation(uuid, id), 'Порт сайта изменён');
                }} />
        </div>
    );

    const act = async (name: string, fn: () => Promise<ServerDomainState>, success?: string) => {
        setBusy(name);
        try {
            client.setQueryData(serverDomainQuery(uuid).queryKey, await fn());
            if (success) toast.success(success);
            return true;
        } catch (e) {
            toast.error(errorText(e));
            await client.invalidateQueries({ queryKey: serverDomainQuery(uuid).queryKey });
            return false;
        } finally {
            setBusy(null);
        }
    };

    const saveDomain = async () => {
        if (await act('set', () => serverDomainApi.set(uuid, domain.trim(), allocationId), 'Домен сохранён — теперь проверьте DNS')) setEditing(false);
    };

    const upload = async () => {
        const cert = certFile ?? certText;
        const key = keyFile ?? keyText;
        if (!cert || !key) {
            toast.error('Нужны и сертификат, и ключ');
            return;
        }
        if (await act('cert', () => serverDomainApi.uploadCertificate(uuid, cert, key), 'Сертификат принят')) {
            setCertText('');
            setKeyText('');
            setCertFile(null);
            setKeyFile(null);
        }
    };

    const url = d ? (d.mode === 'https' ? `https://${d.domain}/` : direct ? `http://${d.domain}:${port}/` : `http://${d.domain}/`) : null;
    const showDomainForm = !d || editing;

    return (
        <ServerContentBlock title={'Домен'}>
            <div className={'st:flex st:flex-col st:gap-4'}>
                <div className={'st:flex st:flex-wrap st:items-center st:gap-3'}>
                    <h1 className={'st:text-xl st:font-semibold'}>Домен сайта</h1>
                    {d && (
                        <Badge tone={d.mode === 'https' ? 'success' : 'info'} variant={'soft'} size={'sm'}>
                            {d.mode === 'https' ? 'HTTPS через nginx' : 'HTTP напрямую'}
                        </Badge>
                    )}
                    {url && d?.verified && (
                        <a href={url} target={'_blank'} rel={'noreferrer noopener'} className={'st:ml-auto st:flex st:items-center st:gap-1 st:text-sm st:font-mono st:hover:underline'}>
                            {url} <ExternalLink className={'st:size-4'} />
                        </a>
                    )}
                </div>

                {d?.last_error && <Alert type={'danger'} title={'Последняя ошибка'}>{d.last_error}</Alert>}

                <Step n={1} title={'Домен и DNS'} done={!!d?.verified} icon={Globe}>
                    <div className={'st:flex st:flex-col st:gap-3 st:text-sm'}>
                        <p className={'st:text-muted-foreground'}>
                            Создайте у регистратора A-запись домена на <b className={'st:font-mono'}>{data.expected_ips.join(' или ') || '—'}</b> (IP ноды) и удалите AAAA-записи, если они есть.
                        </p>
                        {showDomainForm ? (
                            <div className={'st:flex st:flex-wrap st:items-end st:gap-2'}>
                                <div className={'st:flex st:min-w-56 st:flex-1 st:flex-col st:gap-1'}>
                                    <Label htmlFor={'st-domain'}>Домен</Label>
                                    <Input id={'st-domain'} value={domain} placeholder={'mysite.ru'} onChange={(e) => setDomain(e.currentTarget.value)}
                                        onKeyDown={(e) => e.key === 'Enter' && saveDomain()} />
                                </div>
                                <Button isLoading={busy === 'set'} disabled={!domain.trim()} onClick={saveDomain}>Сохранить</Button>
                                {portSelect}
                                {editing && <Button isSecondary onClick={() => { setEditing(false); setDomain(d?.domain ?? ''); }}>Отмена</Button>}
                            </div>
                        ) : (
                            <div className={'st:flex st:flex-wrap st:items-center st:gap-2'}>
                                <span className={'st:font-mono st:text-base st:break-all'}>{d!.domain}</span>
                                <Badge tone={d!.verified ? 'success' : 'warning'} variant={'soft'} size={'sm'}>
                                    {d!.verified ? `указывает на ноду (${d!.verified_ips.join(', ')})` : 'DNS не проверен'}
                                </Badge>
                                <div className={'st:ml-auto st:flex st:gap-2'}>
                                    <Button size={'small'} isLoading={busy === 'verify'} onClick={() => act('verify', () => serverDomainApi.verify(uuid), 'Домен указывает на ноду')}>
                                        {d!.verified ? 'Проверить ещё раз' : 'Проверить DNS'}
                                    </Button>
                                    <Button size={'small'} isSecondary onClick={() => setEditing(true)}>Сменить</Button>
                                    <Button size={'small'} isSecondary color={'red'} onClick={() => setRemoving(true)}>Убрать</Button>
                                </div>
                                {portSelect && <div className={'st:w-full'}>{portSelect}</div>}
                            </div>
                        )}
                        <LocalPort data={data} busy={busy === 'local'}
                            onClaim={() => act('local', () => serverDomainApi.localPort(uuid), 'Локальный порт выдан и стал основным — перезапустите сервер')} />
                    </div>
                </Step>

                <Step n={2} title={'Сертификат'} done={!!d?.cert_valid} icon={FileKey}>
                    {!d?.verified ? (
                        <p className={'st:text-sm st:text-muted-foreground'}>Станет доступно после проверки DNS.</p>
                    ) : (
                        <div className={'st:flex st:flex-col st:gap-3 st:text-sm'}>
                            {d.cert !== 'none' ? (
                                <div className={'st:flex st:flex-wrap st:items-center st:gap-2'}>
                                    <Badge tone={d.cert_valid ? 'success' : 'danger'} variant={'soft'} size={'sm'}>
                                        {d.cert_valid ? 'действует' : 'истёк'}
                                    </Badge>
                                    <span>{d.cert === 'le' ? "Let's Encrypt (продлевается автоматически)" : 'загруженный'}</span>
                                    <span className={'st:text-muted-foreground'}>до {date(d.cert_not_after)}</span>
                                    <span className={'st:font-mono st:text-xs st:text-muted-foreground st:break-all'}>{d.cert_names.join(', ')}</span>
                                </div>
                            ) : (
                                <p className={'st:text-muted-foreground'}>Сертификата пока нет.</p>
                            )}

                            {data.le_supported && (
                                <div className={'st:flex st:flex-wrap st:items-center st:gap-2'}>
                                    <Button size={'small'} isLoading={busy === 'le' || d.le_pending} disabled={d.le_pending}
                                        onClick={() => act('le', () => serverDomainApi.letsEncrypt(uuid), "Выпуск Let's Encrypt запущен")}>
                                        {d.cert === 'le' ? "Перевыпустить Let's Encrypt" : "Выпустить бесплатный Let's Encrypt"}
                                    </Button>
                                    {d.le_pending && <span className={'st:text-muted-foreground'}>выпускается…</span>}
                                </div>
                            )}

                            <details className={'st:rounded st:border st:border-border st:p-3'} open={d.cert === 'none' && !data.le_supported}>
                                <summary className={'st:cursor-pointer st:font-medium'}>Загрузить свой сертификат</summary>
                                <div className={'st:mt-3 st:grid st:gap-3 st:lg:grid-cols-2'}>
                                    <div className={'st:flex st:flex-col st:gap-1'}>
                                        <Label htmlFor={'st-cert'}>Сертификат с цепочкой (PEM: .crt / .pem)</Label>
                                        <FileInput id={'st-cert-file'} accept={'.pem,.crt,.cer,.txt'} onChange={(e) => setCertFile(e.currentTarget.files?.[0] ?? null)} />
                                        <TextArea id={'st-cert'} rows={6} spellCheck={false} className={'st:font-mono st:text-xs'} disabled={!!certFile}
                                            placeholder={'-----BEGIN CERTIFICATE-----\n...'} value={certText} onChange={(e) => setCertText(e.currentTarget.value)} />
                                    </div>
                                    <div className={'st:flex st:flex-col st:gap-1'}>
                                        <Label htmlFor={'st-key'}>Закрытый ключ без пароля (PEM: .key / .pem)</Label>
                                        <FileInput id={'st-key-file'} accept={'.pem,.key,.txt'} onChange={(e) => setKeyFile(e.currentTarget.files?.[0] ?? null)} />
                                        <TextArea id={'st-key'} rows={6} spellCheck={false} className={'st:font-mono st:text-xs'} disabled={!!keyFile}
                                            placeholder={'-----BEGIN PRIVATE KEY-----\n...'} value={keyText} onChange={(e) => setKeyText(e.currentTarget.value)} />
                                    </div>
                                </div>
                                <p className={'st:mt-2 st:text-xs st:text-muted-foreground'}>
                                    Панель проверит, что сертификат выпущен на {d.domain}, ключ к нему подходит и срок не истёк.
                                </p>
                                <Button size={'small'} className={'st:mt-2'} isLoading={busy === 'cert'} onClick={upload}>Загрузить и проверить</Button>
                            </details>
                        </div>
                    )}
                </Step>

                <Step n={3} title={'Режим'} done={d?.mode === 'https'} icon={Lock}>
                    {!d?.verified ? (
                        <p className={'st:text-sm st:text-muted-foreground'}>Станет доступно после проверки DNS.</p>
                    ) : (
                        <div className={'st:flex st:flex-col st:gap-3 st:text-sm'}>
                            <Switch
                                checked={d.mode === 'https'}
                                disabled={busy === 'mode' || (d.mode === 'http' && !d.cert_valid)}
                                onChange={(on) => act('mode', () => serverDomainApi.mode(uuid, on ? 'https' : 'http'), on ? 'HTTPS включён' : 'Переключено на HTTP')}
                                label={'HTTPS'}
                                description={d.mode === 'https'
                                    ? `https://${d.domain}/ — nginx на 443 с сертификатом проксирует на порт ${port} сервера.`
                                    : d.cert_valid
                                        ? 'Включите, чтобы сайт открывался по https://домену/ без порта.'
                                        : 'Нужен действующий сертификат (шаг 2).'}
                            />
                            <p className={'st:text-muted-foreground'}>
                                {d.mode === 'https'
                                    ? 'Приложение по-прежнему слушает обычный HTTP на своём порту — TLS делает nginx.'
                                    : direct
                                        ? `Сейчас HTTP: сайт доступен напрямую на http://${d.domain}:${port}/ — nginx не участвует (http://${d.domain}/ перенаправит на порт).`
                                        : `Сейчас HTTP: порт ${port} внутренний и снаружи недоступен, поэтому http://${d.domain}/ проксирует nginx.`}
                            </p>
                        </div>
                    )}
                </Step>
            </div>

            <Dialog.Confirm
                open={removing}
                onClose={() => setRemoving(false)}
                title={`Убрать домен ${d?.domain ?? ''}?`}
                confirm={'Убрать'}
                pending={busy === 'remove'}
                onConfirmed={async () => {
                    if (await act('remove', () => serverDomainApi.remove(uuid), 'Домен убран')) setRemoving(false);
                }}
            >
                nginx-конфиг и сертификат этого домена будут удалены. Сам сервер продолжит работать на своём порту.
            </Dialog.Confirm>
        </ServerContentBlock>
    );
}
