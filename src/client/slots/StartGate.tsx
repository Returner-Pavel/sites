import { useQuery } from '@tanstack/react-query';
import { Alert, useCurrentServerUuid } from '@pterodactyl/sdk';
import { startGateQuery } from '../api';

/** Консоль: почему сервер не запустится (непроверенное имя аллокации). */
export default function StartGate() {
    const uuid = useCurrentServerUuid() ?? '';
    const { data } = useQuery(startGateQuery(uuid));
    if (!data?.blocked) return null;

    return (
        <Alert type={'danger'} className={'st:mb-4'}>
            {data.blocked}
        </Alert>
    );
}
