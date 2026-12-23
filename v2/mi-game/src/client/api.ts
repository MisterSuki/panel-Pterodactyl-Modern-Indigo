import { http, httpErrorToHuman, toast } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';

export const serverApi = (uuid: string) => `/api/client/servers/${uuid}/extensions/mi-game`;

export type Range = '24h' | '7d' | '30d';

export const keys = {
    players: (uuid: string) => ['mi-game', 'players', uuid] as const,
    fivem: (uuid: string) => ['mi-game', 'fivem', uuid] as const,
    playersHistory: (uuid: string, range: Range) => ['mi-game', 'players-history', uuid, range] as const,
    resourcesHistory: (uuid: string, range: Range) => ['mi-game', 'resources-history', uuid, range] as const,
    plan: (uuid: string) => ['mi-game', 'backup-plan', uuid] as const,
};

export const errorToast = (error: unknown) => toast.error(httpErrorToHuman(error));

export interface LivePlayers {
    online: boolean;
    players: number | null;
    max_players: number | null;
    via: 'steam' | 'minecraft' | 'bedrock' | 'fivem' | null;
    at: string;
}

export interface FiveM {
    is_fivem: boolean;
    online: boolean;
    players: number | null;
    max_players: number | null;
    txadmin: { enabled: boolean; url: string | null; port: number | null; port_allocated: boolean };
}

/** The players on a server right now, asked again every few seconds while it is shown. */
export const usePlayers = (uuid: string, every: number, enabled = true) =>
    useQuery({
        queryKey: keys.players(uuid),
        queryFn: async (): Promise<LivePlayers> => (await http.get(`${serverApi(uuid)}/players`)).data,
        enabled: enabled && Boolean(uuid),
        refetchInterval: every,
        refetchIntervalInBackground: false,
        retry: false,
    });

export const useFiveM = (uuid: string) =>
    useQuery({
        queryKey: keys.fivem(uuid),
        queryFn: async (): Promise<FiveM> => (await http.get(`${serverApi(uuid)}/fivem`)).data,
        enabled: Boolean(uuid),
        staleTime: 60_000,
        retry: false,
    });

export interface PlayersHistory {
    range: Range;
    samples: number;
    peak: number;
    average: number;
    max_players: number | null;
    points: { at: string; players: number | null; peak: number | null }[];
    hours: (number | null)[];
    timezone: string;
}

export interface ResourcesHistory {
    range: Range;
    samples: number;
    cpu: { average: number; peak: number; limit: number };
    memory: { average: number; peak: number; limit: number };
    disk: { used: number; limit: number };
    uptime: number;
    points: { at: string; cpu: number | null; cpu_peak: number | null; memory: number | null; memory_peak: number | null }[];
}

export const getPlayersHistory = async (uuid: string, range: Range): Promise<PlayersHistory> =>
    (await http.get(`${serverApi(uuid)}/players-history`, { params: { range } })).data;

export const getResourcesHistory = async (uuid: string, range: Range): Promise<ResourcesHistory> =>
    (await http.get(`${serverApi(uuid)}/resources-history`, { params: { range } })).data;

export type Frequency = '6h' | '12h' | '24h' | '7d';

export interface BackupPlan {
    enabled: boolean;
    frequency: Frequency;
    hour: number | null;
    keep: number;
    ignored: string | null;
    next_run_at: string | null;
    last_run_at: string | null;
    last_error: string | null;
}

export interface PlanResponse {
    plan: BackupPlan | null;
    limit: number;
}

export interface PlanValues {
    enabled: boolean;
    frequency: Frequency;
    hour: number | null;
    keep: number;
    ignored: string;
}

export const getPlan = async (uuid: string): Promise<PlanResponse> => (await http.get(`${serverApi(uuid)}/backup-plan`)).data;
export const savePlan = async (uuid: string, values: PlanValues): Promise<PlanResponse> => (await http.put(`${serverApi(uuid)}/backup-plan`, values)).data;
export const deletePlan = async (uuid: string): Promise<PlanResponse> => (await http.delete(`${serverApi(uuid)}/backup-plan`)).data;

/** "3 / 20", or "3" when the game does not say how many it takes. */
export const playersText = (players: number, max: number | null) => (max ? `${players} / ${max}` : String(players));

/** Megabytes in words. */
export const mb = (value: number) => (value >= 1024 ? `${(value / 1024).toFixed(1)} GB` : `${Math.round(value)} MB`);

export const VIA: Record<string, string> = { steam: 'Steam query', minecraft: 'Minecraft Java', bedrock: 'Minecraft Bedrock', fivem: 'FiveM' };
