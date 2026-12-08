import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Alert, Button, CopyOnClick, PageContentBlock, PanelLink, Spinner, TitledGreyBox, toast, type ScreenComponentProps } from '@pterodactyl/sdk';
import { ArrowLeft, ExternalLink, FolderOpen, KeyRound, ShieldCheck } from 'lucide-react';
import { errorText, formatBytes, siteApi, siteQuery } from '../api';
import { SslBadge, StatusBadge, siteUrl } from '../components/Badges';
import FileBrowser from '../components/FileBrowser';

function Row({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <div className={'st:flex st:flex-wrap st:items-center st:justify-between st:gap-2 st:py-1.5 st:text-sm'}>
            <span className={'st:text-muted-foreground'}>{label}</span>
            <span className={'st:font-mono st:break-all st:text-right'}>{children}</span>
        </div>
    );
}

export default function SiteScreen({ data: route }: ScreenComponentProps) {
    const uuid = String(route.params.site ?? '');
    const client = useQueryClient();
    const { data: site, isLoading, error } = useQuery(siteQuery(uuid));
    const [password, setPassword] = useState<string | null>(null);
    const [busy, setBusy] = useState<'sftp' | 'ssl' | null>(null);

    if (isLoading) return <Spinner centered />;
    if (error || !site) {
        return (
            <PageContentBlock title={'Сайт'}>
                <Alert type={'danger'}>{error ? errorText(error) : 'Сайт не найден'}</Alert>
            </PageContentBlock>
        );
    }

    const resetPassword = async () => {
        setBusy('sftp');
        try {
            setPassword((await siteApi.resetSftpPassword(uuid)).password);
        } catch (e) {
            toast.error(errorText(e));
        } finally {
            setBusy(null);
        }
    };

    const requestSsl = async () => {
        setBusy('ssl');
        try {
            await siteApi.requestSsl(uuid);
            toast.success('Запрос на сертификат отправлен');
            await client.invalidateQueries({ queryKey: ['ext-sites'] });
        } catch (e) {
            toast.error(errorText(e));
        } finally {
            setBusy(null);
        }
    };

    const ready = site.status === 'active' || site.status === 'suspended';
    const sftp = site.sftp;

    return (
        <PageContentBlock title={site.domain}>
            <div className={'st:flex st:flex-col st:gap-4'}>
                <div className={'st:flex st:flex-wrap st:items-center st:gap-3'}>
                    <PanelLink destination={{ extension: 'sites', screen: 'mine' }} className={'st:flex st:items-center st:gap-1 st:text-sm st:hover:underline'}>
                        <ArrowLeft className={'st:size-4'} /> Мои сайты
                    </PanelLink>
                    <h1 className={'st:text-xl st:font-semibold st:font-mono st:break-all'}>{site.domain}</h1>
                    <StatusBadge site={site} />
                    <SslBadge site={site} />
                    {ready && (
                        <a href={siteUrl(site)} target={'_blank'} rel={'noreferrer noopener'} className={'st:ml-auto st:flex st:items-center st:gap-1 st:text-sm st:hover:underline'}>
                            Открыть сайт <ExternalLink className={'st:size-4'} />
                        </a>
                    )}
                </div>

                {site.status === 'pending' && <Alert type={'info'}>Сайт создаётся на сервере, это займёт несколько секунд…</Alert>}
                {site.status === 'suspended' && <Alert type={'warning'}>Сайт приостановлен администратором: он отдаёт 503, файлы доступны только для чтения.</Alert>}
                {site.last_error && <Alert type={'danger'} title={'Последняя ошибка'}>{site.last_error}</Alert>}

                <div className={'st:grid st:gap-4 st:lg:grid-cols-2'}>
                    <TitledGreyBox title={'Сайт'} icon={ShieldCheck}>
                        <Row label={'Домен'}>{site.domain}</Row>
                        {site.aliases.length > 0 && <Row label={'Алиасы'}>{site.aliases.join(', ')}</Row>}
                        <Row label={'Занято'}>{formatBytes(site.disk_bytes)}</Row>
                        <Row label={'HTTPS'}>
                            <SslBadge site={site} />
                        </Row>
                        {ready && site.ssl !== 'active' && site.ssl !== 'unavailable' && (
                            <div className={'st:mt-2 st:flex st:flex-col st:gap-2'}>
                                <p className={'st:text-xs st:text-muted-foreground'}>
                                    Для сертификата Let's Encrypt домен{site.aliases.length ? ' и все алиасы' : ''} должны указывать (A-запись) на IP сервера.
                                </p>
                                <Button size={'small'} isLoading={busy === 'ssl'} disabled={site.ssl === 'pending'} onClick={requestSsl}>
                                    Выпустить сертификат
                                </Button>
                            </div>
                        )}
                    </TitledGreyBox>

                    <TitledGreyBox title={'SFTP'} icon={KeyRound}>
                        {sftp ? (
                            <>
                                <Row label={'Хост'}>
                                    <CopyOnClick text={sftp.host}>
                                        <span>{sftp.host}</span>
                                    </CopyOnClick>
                                </Row>
                                <Row label={'Порт'}>{sftp.port}</Row>
                                <Row label={'Логин'}>
                                    <CopyOnClick text={sftp.username}>
                                        <span>{sftp.username}</span>
                                    </CopyOnClick>
                                </Row>
                                <Row label={'Каталог'}>{sftp.path}</Row>
                                {password && (
                                    <Alert type={'success'} title={'Новый пароль — показывается один раз'} className={'st:mt-2'}>
                                        <CopyOnClick text={password} showInNotification={false}>
                                            <code className={'st:font-mono st:break-all'}>{password}</code>
                                        </CopyOnClick>
                                    </Alert>
                                )}
                                <Button size={'small'} className={'st:mt-2'} isSecondary isLoading={busy === 'sftp'} disabled={site.status !== 'active'} onClick={resetPassword}>
                                    {password ? 'Сгенерировать ещё раз' : 'Задать новый пароль'}
                                </Button>
                            </>
                        ) : (
                            <p className={'st:text-sm st:text-muted-foreground'}>Появится после создания сайта.</p>
                        )}
                    </TitledGreyBox>
                </div>

                <TitledGreyBox title={'Файлы'} icon={FolderOpen}>
                    {ready ? <FileBrowser uuid={uuid} readOnly={site.status === 'suspended'} /> : <p className={'st:text-sm st:text-muted-foreground'}>Появятся после создания сайта.</p>}
                </TitledGreyBox>
            </div>
        </PageContentBlock>
    );
}
