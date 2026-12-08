import { http } from '@pterodactyl/sdk';
import { queryOptions } from '@tanstack/react-query';

const CLIENT = '/api/client/extensions/sites';
const ADMIN = '/api/admin/extensions/sites';

export type SslState = 'none' | 'pending' | 'active' | 'stale' | 'error' | 'unavailable';
export type SiteStatus = 'pending' | 'active' | 'error' | 'suspended';

export interface Site {
    uuid: string;
    domain: string;
    aliases: string[];
    status: SiteStatus;
    ssl: SslState;
    disk_bytes: number;
    last_error: string | null;
    sftp_username: string | null;
    created_at: string | null;
    owner?: { id: number; username: string | null; email: string | null };
    sftp?: { host: string | null; port: number | null; username: string; path: string } | null;
}

export interface FileEntry {
    name: string;
    kind: 'dir' | 'file' | 'link';
    size: number;
    mtime: number;
    mode: string;
}

export interface OwnerOption {
    id: number;
    username: string;
    email: string;
}

/** Текст ошибки из ответа панели (формат errors[].detail) или валидации Laravel. */
export function errorText(error: unknown): string {
    const response = (error as { response?: { status?: number; data?: any } })?.response;
    const data = response?.data;
    if (data?.errors && Array.isArray(data.errors)) {
        const text = data.errors.map((e: any) => e.detail).filter(Boolean).join('; ');
        if (text) return text;
    }
    if (response?.status === 404) return 'Не найдено (или нет доступа).';
    if (data?.errors && typeof data.errors === 'object') return Object.values(data.errors).flat().join('; ');
    if (data?.message) return String(data.message);
    return error instanceof Error ? error.message : 'Неизвестная ошибка';
}

export function isBusy(site: Site): boolean {
    return site.status === 'pending' || site.ssl === 'pending';
}

export function formatBytes(bytes: number): string {
    if (bytes < 1024) return `${bytes} Б`;
    const units = ['КБ', 'МБ', 'ГБ'];
    let value = bytes / 1024;
    let i = 0;
    while (value >= 1024 && i < units.length - 1) {
        value /= 1024;
        i++;
    }
    return `${value.toFixed(value < 10 ? 1 : 0)} ${units[i]}`;
}

export const joinPath = (dir: string, name: string) => `${dir.replace(/\/+$/, '')}/${name}`;

// ---- client (владелец сайта)

export const mySitesQuery = () =>
    queryOptions({
        queryKey: ['ext-sites', 'mine'],
        queryFn: async () => (await http.get<{ data: Site[] }>(`${CLIENT}/sites`)).data.data,
        refetchInterval: (q) => (q.state.data?.some(isBusy) ? 3000 : false),
    });

export const siteQuery = (uuid: string) =>
    queryOptions({
        queryKey: ['ext-sites', 'site', uuid],
        queryFn: async () => (await http.get<{ data: Site }>(`${CLIENT}/sites/${uuid}`)).data.data,
        refetchInterval: (q) => (q.state.data && isBusy(q.state.data) ? 3000 : false),
    });

export const filesQuery = (uuid: string, path: string) =>
    queryOptions({
        queryKey: ['ext-sites', 'files', uuid, path],
        queryFn: async () =>
            (await http.get<{ path: string; entries: FileEntry[] }>(`${CLIENT}/sites/${uuid}/files`, { params: { path } })).data,
    });

export const siteApi = {
    resetSftpPassword: async (uuid: string) =>
        (await http.post<{ data: { username: string; host: string | null; port: number | null; password: string } }>(
            `${CLIENT}/sites/${uuid}/sftp-password`,
        )).data.data,
    requestSsl: async (uuid: string) => (await http.post(`${CLIENT}/sites/${uuid}/ssl`)).data,
    readFile: async (uuid: string, path: string) =>
        (await http.get<{ path: string; content: string }>(`${CLIENT}/sites/${uuid}/files/contents`, { params: { path } })).data,
    writeFile: async (uuid: string, path: string, content: string) =>
        (await http.post(`${CLIENT}/sites/${uuid}/files/write`, { path, content })).data,
    mkdir: async (uuid: string, path: string) => (await http.post(`${CLIENT}/sites/${uuid}/files/folder`, { path })).data,
    rename: async (uuid: string, from: string, to: string) =>
        (await http.post(`${CLIENT}/sites/${uuid}/files/rename`, { from, to })).data,
    remove: async (uuid: string, paths: string[]) => (await http.post(`${CLIENT}/sites/${uuid}/files/delete`, { paths })).data,
    upload: async (uuid: string, directory: string, files: FileList | File[]) => {
        const form = new FormData();
        form.append('directory', directory);
        Array.from(files).forEach((f) => form.append('files[]', f));
        return (await http.post(`${CLIENT}/sites/${uuid}/files/upload`, form)).data;
    },
    download: async (uuid: string, path: string) => {
        const res = await http.get<Blob>(`${CLIENT}/sites/${uuid}/files/download`, { params: { path }, responseType: 'blob' });
        const url = URL.createObjectURL(res.data);
        const a = document.createElement('a');
        a.href = url;
        a.download = path.split('/').pop() || 'file';
        a.click();
        setTimeout(() => URL.revokeObjectURL(url), 10_000);
    },
};

// ---- admin

export const adminSitesQuery = () =>
    queryOptions({
        queryKey: ['ext-sites', 'admin'],
        queryFn: async () => (await http.get<{ data: Site[] }>(`${ADMIN}/sites`)).data.data,
        refetchInterval: (q) => (q.state.data?.some(isBusy) ? 3000 : false),
    });

export const ownersQuery = (query: string) =>
    queryOptions({
        queryKey: ['ext-sites', 'owners', query],
        queryFn: async () => (await http.get<{ data: OwnerOption[] }>(`${ADMIN}/users`, { params: { query } })).data.data,
        staleTime: 30_000,
    });

export const adminApi = {
    create: async (body: { domain: string; aliases: string[]; user_id: number; ssl: boolean }) =>
        (await http.post<{ data: Site }>(`${ADMIN}/sites`, body)).data.data,
    update: async (uuid: string, body: { aliases?: string[]; user_id?: number }) =>
        (await http.patch<{ data: Site }>(`${ADMIN}/sites/${uuid}`, body)).data.data,
    provision: async (uuid: string) => (await http.post(`${ADMIN}/sites/${uuid}/provision`)).data,
    ssl: async (uuid: string) => (await http.post(`${ADMIN}/sites/${uuid}/ssl`)).data,
    suspend: async (uuid: string, suspended: boolean) => (await http.post(`${ADMIN}/sites/${uuid}/suspend`, { suspended })).data,
    destroy: async (uuid: string) => (await http.delete(`${ADMIN}/sites/${uuid}`)).data,
};

export interface LocalLimitState {
    ip: string;
    limit: number;
    default_limit: number;
    custom: boolean;
    used: number;
    allocations: { id: number; ip: string; port: number; is_default: boolean }[];
    website: boolean;
}

export const localLimitQuery = (serverId: number) =>
    queryOptions({
        queryKey: ['ext-sites', 'admin', 'local', serverId],
        queryFn: async () => (await http.get<{ data: LocalLimitState }>(`${ADMIN}/servers/${serverId}/local`)).data.data,
    });

export const localLimitApi = {
    set: async (serverId: number, limit: number | null) =>
        (await http.put<{ data: LocalLimitState }>(`${ADMIN}/servers/${serverId}/local`, { limit })).data.data,
};

export const parseAliases = (text: string) =>
    text
        .split(/[\s,;]+/)
        .map((s) => s.trim().toLowerCase())
        .filter(Boolean);

// ---- серверы панели (тег WebSite): домен, сертификат, HTTP/HTTPS; имена аллокаций

const server = (uuid: string) => `/api/client/servers/${uuid}/extensions/sites`;

export interface ServerDomain {
    domain: string;
    verified: boolean;
    verified_at: string | null;
    verified_ips: string[];
    mode: 'http' | 'https';
    cert: 'none' | 'upload' | 'le';
    cert_names: string[];
    cert_not_after: string | null;
    cert_valid: boolean;
    le_pending: boolean;
    upstream: string | null;
    direct: boolean;
    allocation_id: number | null;
    last_error: string | null;
}

export interface SiteAllocation {
    id: number;
    ip: string;
    alias: string | null;
    port: number;
    is_default?: boolean;
    public?: boolean;
    local?: boolean;
}

export interface ServerDomainState {
    domain: ServerDomain | null;
    allocation: SiteAllocation;
    allocations: SiteAllocation[];
    expected_ips: string[];
    le_supported: boolean;
    local: { ip: string; used: number; limit: number };
}

export interface AllocationName {
    id: number;
    ip: string;
    port: number;
    alias: string | null;
    standard: boolean;
    verified: boolean;
    verified_at: string | null;
    source: 'verified' | 'baseline' | null;
    is_default: boolean;
    expected_ips: string[];
}

export const serverDomainQuery = (uuid: string) =>
    queryOptions({
        queryKey: ['ext-sites', 'server-domain', uuid],
        queryFn: async () => (await http.get<{ data: ServerDomainState }>(`${server(uuid)}/domain`)).data.data,
        refetchInterval: (q) => (q.state.data?.domain?.le_pending ? 3000 : false),
    });

export const allocationNamesQuery = (uuid: string) =>
    queryOptions({
        queryKey: ['ext-sites', 'aliases', uuid],
        queryFn: async () =>
            (await http.get<{ data: { allocations: AllocationName[]; can_update: boolean } }>(`${server(uuid)}/aliases`)).data.data,
    });

export const startGateQuery = (uuid: string) =>
    queryOptions({
        queryKey: ['ext-sites', 'gate', uuid],
        queryFn: async () => (await http.get<{ data: { blocked: string | null } }>(`${server(uuid)}/gate`)).data.data,
        refetchInterval: 30_000,
    });

export const serverDomainApi = {
    set: async (uuid: string, domain: string, allocation_id: number | null) =>
        (await http.post<{ data: ServerDomainState }>(`${server(uuid)}/domain`, { domain, allocation_id })).data.data,
    allocation: async (uuid: string, allocation_id: number | null) =>
        (await http.post<{ data: ServerDomainState }>(`${server(uuid)}/domain/allocation`, { allocation_id })).data.data,
    verify: async (uuid: string) => (await http.post<{ data: ServerDomainState }>(`${server(uuid)}/domain/verify`)).data.data,
    uploadCertificate: async (uuid: string, cert: string | File, key: string | File) => {
        const form = new FormData();
        form.append(typeof cert === 'string' ? 'cert' : 'cert_file', cert);
        form.append(typeof key === 'string' ? 'key' : 'key_file', key);
        return (await http.post<{ data: ServerDomainState }>(`${server(uuid)}/domain/certificate`, form)).data.data;
    },
    letsEncrypt: async (uuid: string) => (await http.post<{ data: ServerDomainState }>(`${server(uuid)}/domain/letsencrypt`)).data.data,
    mode: async (uuid: string, mode: 'http' | 'https') =>
        (await http.post<{ data: ServerDomainState }>(`${server(uuid)}/domain/mode`, { mode })).data.data,
    localPort: async (uuid: string) =>
        (await http.post<{ data: ServerDomainState }>(`${server(uuid)}/domain/local-port`)).data.data,
    remove: async (uuid: string) => (await http.delete<{ data: ServerDomainState }>(`${server(uuid)}/domain`)).data.data,
    setAlias: async (uuid: string, allocation: number, alias: string) =>
        (await http.post<{ data: AllocationName }>(`${server(uuid)}/aliases/${allocation}`, { alias })).data.data,
    verifyAlias: async (uuid: string, allocation: number) =>
        (await http.post<{ data: AllocationName }>(`${server(uuid)}/aliases/${allocation}/verify`)).data.data,
};
