import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Badge, Button, Input, TitledGreyBox, toast, useCurrentServerUuid } from '@pterodactyl/sdk';
import { Tag } from 'lucide-react';
import { allocationNamesQuery, errorText, serverDomainApi, type AllocationName } from '../api';

/** Вкладка «Сеть»: имя (домен) аллокации меняется только с проверкой DNS. */
function NameRow({ uuid, allocation, canUpdate }: { uuid: string; allocation: AllocationName; canUpdate: boolean }) {
    const client = useQueryClient();
    const [value, setValue] = useState(allocation.alias ?? '');
    const [busy, setBusy] = useState<'save' | 'verify' | null>(null);
    const dirty = value.trim().toLowerCase() !== (allocation.alias ?? '').toLowerCase();

    const run = async (kind: 'save' | 'verify', fn: () => Promise<AllocationName>, ok: string) => {
        setBusy(kind);
        try {
            const row = await fn();
            setValue(row.alias ?? '');
            toast.success(ok);
            await client.invalidateQueries({ queryKey: ['ext-sites'] });
            await client.invalidateQueries({ queryKey: ['server'] });
        } catch (e) {
            toast.error(errorText(e));
        } finally {
            setBusy(null);
        }
    };

    return (
        <div className={'st:flex st:flex-wrap st:items-center st:gap-2 st:py-2 st:text-sm st:border-b st:border-border st:last:border-0'}>
            <span className={'st:w-52 st:whitespace-nowrap st:font-mono st:text-muted-foreground'}>
                {allocation.ip}:{allocation.port}
                {allocation.is_default && <span className={'st:ml-1 st:text-xs'}>(осн.)</span>}
            </span>
            <Input className={'st:min-w-48 st:flex-1'} value={value} disabled={!canUpdate} placeholder={'без имени (IP)'}
                aria-label={`Имя для порта ${allocation.port}`} onChange={(e) => setValue(e.currentTarget.value)}
                onKeyDown={(e) => e.key === 'Enter' && dirty && run('save', () => serverDomainApi.setAlias(uuid, allocation.id, value.trim()), 'Имя проверено и сохранено')} />
            {allocation.standard ? (
                <Badge tone={'neutral'} variant={'soft'} size={'sm'}>стандартное</Badge>
            ) : allocation.verified ? (
                <Badge tone={'success'} variant={'soft'} size={'sm'}>{allocation.source === 'baseline' ? 'было до проверок' : 'проверено'}</Badge>
            ) : (
                <Badge tone={'danger'} variant={'soft'} size={'sm'}>не проверено — запуск заблокирован</Badge>
            )}
            {canUpdate && dirty && (
                <Button size={'small'} isLoading={busy === 'save'}
                    onClick={() => run('save', () => serverDomainApi.setAlias(uuid, allocation.id, value.trim()), value.trim() ? 'Имя проверено и сохранено' : 'Имя сброшено на IP')}>
                    {value.trim() ? 'Проверить и сохранить' : 'Сбросить на IP'}
                </Button>
            )}
            {canUpdate && !dirty && !allocation.standard && !allocation.verified && (
                <Button size={'small'} isLoading={busy === 'verify'} onClick={() => run('verify', () => serverDomainApi.verifyAlias(uuid, allocation.id), 'Имя указывает на ноду')}>
                    Проверить
                </Button>
            )}
        </div>
    );
}

export default function AllocationNames() {
    const uuid = useCurrentServerUuid() ?? '';
    const { data } = useQuery(allocationNamesQuery(uuid));
    if (!data || data.allocations.length === 0) return null;
    const ips = [...new Set(data.allocations.flatMap((a) => a.expected_ips))];

    return (
        // слот стоит над страницей «Сеть», вне её контейнера — выравниваем по ширине контента
        <div className={'st:mx-auto st:mt-4 st:w-full st:max-w-[1200px] st:px-4 st:xl:px-0'}>
        <TitledGreyBox title={'Имена адресов'} icon={Tag}>
            <p className={'st:mb-2 st:text-xs st:text-muted-foreground'}>
                Своё имя (домен) вместо IP. Перед сохранением панель проверит, что A-запись указывает на {ips.join(' или ')}.
                Если имя сменили без проверки, сервер не запустится, пока его не проверят.
            </p>
            {data.allocations.map((a) => (
                <NameRow key={`${a.id}:${a.alias ?? ''}:${a.verified}`} uuid={uuid} allocation={a} canUpdate={data.can_update} />
            ))}
        </TitledGreyBox>
        </div>
    );
}
