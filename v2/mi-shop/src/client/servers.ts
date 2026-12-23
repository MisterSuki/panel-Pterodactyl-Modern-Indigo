import { useQuery } from '@tanstack/react-query';
import { getShopServers, serversQueryKey } from './api';

/** The servers the person bought in the shop, shared by the dashboard and the "Resources" page of a server. */
export function useShopServers() {
    return useQuery({ queryKey: serversQueryKey, queryFn: getShopServers, staleTime: 60_000, retry: false });
}
