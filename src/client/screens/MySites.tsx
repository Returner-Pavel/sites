import { useQuery } from '@tanstack/react-query';
import { Empty, PageContentBlock, PanelLink, Spinner, TitledGreyBox } from '@pterodactyl/sdk';
import { Globe } from 'lucide-react';
import { errorText, formatBytes, mySitesQuery } from '../api';
import { SslBadge, StatusBadge } from '../components/Badges';

export default function MySites() {
    const { data, isLoading, error } = useQuery(mySitesQuery());

    return (
        <PageContentBlock title={'Сайты'}>
            <TitledGreyBox title={'Мои сайты'} icon={Globe}>
                {isLoading ? (
                    <Spinner centered />
                ) : error ? (
                    <p className={'st:text-sm st:text-destructive'}>{errorText(error)}</p>
                ) : !data?.length ? (
                    <Empty>
                        <p>У вас пока нет сайтов. Их создаёт администратор панели.</p>
                    </Empty>
                ) : (
                    <ul className={'st:flex st:flex-col st:gap-2'}>
                        {data.map((site) => (
                            <li key={site.uuid}>
                                <PanelLink
                                    destination={{ extension: 'sites', screen: 'site', params: { site: site.uuid } }}
                                    className={'st:flex st:flex-wrap st:items-center st:gap-3 st:rounded-md st:border st:border-border st:p-3 st:hover:bg-accent'}
                                >
                                    <Globe className={'st:size-5 st:shrink-0'} />
                                    <span className={'st:font-medium st:font-mono st:break-all'}>{site.domain}</span>
                                    <StatusBadge site={site} />
                                    <SslBadge site={site} />
                                    <span className={'st:ml-auto st:text-sm st:text-muted-foreground'}>{formatBytes(site.disk_bytes)}</span>
                                </PanelLink>
                            </li>
                        ))}
                    </ul>
                )}
            </TitledGreyBox>
        </PageContentBlock>
    );
}
