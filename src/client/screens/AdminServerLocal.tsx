import { useEffect, useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
    Alert, Badge, Button, Label, NumberInput, Spinner, TitledGreyBox, toast, useCurrentResource, type ScreenComponentProps,
} from '@pterodactyl/sdk';
import { Network } from 'lucide-react';
import { errorText, localLimitApi, localLimitQuery } from '../api';

/** Вкладка «Сайты» в админке сервера: сколько локальных портов сервер может получить сам. */
export default function AdminServerLocal(_: ScreenComponentProps) {
    const current = useCurrentResource();
    const serverId = current?.kind === 'admin.server' ? current.resource.attributes.id : 0;
    const client = useQueryClient();
    const { data, isLoading, error } = useQuery({ ...localLimitQuery(serverId), enabled: serverId > 0 });
    const [limit, setLimit] = useState<number | null>(null);
    const [busy, setBusy] = useState(false);

    useEffect(() => setLimit(data?.limit ?? null), [data?.limit]);

    if (isLoading) return <Spinner centered />;
    if (error || !data) return <Alert type={'danger'}>{errorText(error)}</Alert>;

    const save = async (value: number | null) => {
        setBusy(true);
        try {
            client.setQueryData(localLimitQuery(serverId).queryKey, await localLimitApi.set(serverId, value));
            toast.success(value === null ? 'Лимит сброшен на значение по умолчанию' : 'Лимит сохранён');
        } catch (e) {
            toast.error(errorText(e));
        } finally {
            setBusy(false);
        }
    };

    return (
        <TitledGreyBox title={'Локальные порты'} icon={Network}>
            <div className={'st:flex st:flex-col st:gap-4 st:text-sm'}>
                <p className={'st:text-muted-foreground'}>
                    Кнопка «Получить локальный порт» на вкладке «Домен» создаёт серверу порт на <span className={'st:font-mono'}>{data.ip}</span> и делает его основным.
                    Снаружи такой порт закрыт — сайт доступен только через nginx. Лимит аллокаций из Build на эти порты не влияет.
                </p>
                {!data.website && (
                    <Alert type={'warning'}>У egg этого сервера нет тега WebSite — вкладки «Домен» у него нет, кнопка недоступна.</Alert>
                )}
                <div className={'st:flex st:flex-wrap st:items-end st:gap-2'}>
                    <div className={'st:flex st:w-48 st:flex-col st:gap-1'}>
                        <Label htmlFor={'st-local-limit'}>Лимит локальных портов</Label>
                        <NumberInput id={'st-local-limit'} min={0} max={100} value={limit} onValueChange={(v) => setLimit(v)} />
                    </div>
                    <Button isLoading={busy} disabled={limit === null || limit === data.limit && data.custom} onClick={() => limit !== null && save(limit)}>
                        Сохранить
                    </Button>
                    {data.custom && (
                        <Button isSecondary disabled={busy} onClick={() => save(null)}>По умолчанию ({data.default_limit})</Button>
                    )}
                </div>
                <div className={'st:flex st:flex-wrap st:items-center st:gap-2'}>
                    <span>Использовано {data.used} из {data.limit}{data.custom ? '' : ' (по умолчанию)'}:</span>
                    {data.allocations.length === 0 && <span className={'st:text-muted-foreground'}>нет</span>}
                    {data.allocations.map((a) => (
                        <Badge key={a.id} tone={a.is_default ? 'success' : 'neutral'} variant={'soft'} size={'sm'}>
                            <span className={'st:font-mono'}>{a.ip}:{a.port}</span>{a.is_default ? ' — основной' : ''}
                        </Badge>
                    ))}
                </div>
            </div>
        </TitledGreyBox>
    );
}
