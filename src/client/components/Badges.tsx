import { Badge } from '@pterodactyl/sdk';

type Tone = 'neutral' | 'success' | 'warning' | 'danger' | 'info';
import type { Site, SiteStatus, SslState } from '../api';

const STATUS: Record<SiteStatus, [string, Tone]> = {
    pending: ['Создаётся…', 'warning'],
    active: ['Работает', 'success'],
    error: ['Ошибка', 'danger'],
    suspended: ['Приостановлен', 'neutral'],
};

const SSL: Record<SslState, [string, Tone]> = {
    none: ['Без SSL', 'neutral'],
    pending: ['SSL выпускается…', 'warning'],
    active: ['HTTPS', 'success'],
    stale: ['SSL устарел', 'warning'],
    error: ['Ошибка SSL', 'danger'],
    unavailable: ['SSL недоступен', 'neutral'],
};

export function StatusBadge({ site }: { site: Site }) {
    const [label, tone] = STATUS[site.status] ?? [site.status, 'neutral'];
    return (
        <Badge tone={tone} variant={'soft'} size={'sm'}>
            {label}
        </Badge>
    );
}

export function SslBadge({ site }: { site: Site }) {
    const [label, tone] = SSL[site.ssl] ?? [site.ssl, 'neutral'];
    return (
        <Badge tone={tone} variant={'soft'} size={'sm'}>
            {label}
        </Badge>
    );
}

export function siteUrl(site: Site): string {
    return `${site.ssl === 'active' ? 'https' : 'http'}://${site.domain}/`;
}
