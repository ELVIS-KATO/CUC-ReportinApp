import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api } from '../../lib/api';

export type AppNotification = {
  id: number;
  type: string;
  title: string;
  body: string | null;
  data: { submission_id?: number; delegation_id?: number; [k: string]: unknown } | null;
  read_at: string | null;
  created_at: string;
};

/**
 * Where a notification opens. Report notifications open the report; a granted delegation
 * (D67, sent to the officer who asked) opens Reports, where the district's reports now show
 * who may fill them. Officers have no delegation screen of their own.
 */
export function notificationHref(n: Pick<AppNotification, 'type' | 'data'>): string | null {
  const sid = n.data?.submission_id;
  if (sid) return `/(app)/reports/${sid}`;
  if (n.type === 'delegation_granted') return '/(app)/reports';
  return null;
}

export function useNotifications(unreadOnly = false) {
  return useQuery({
    queryKey: ['notifications', unreadOnly],
    queryFn: () =>
      api<{ data: AppNotification[] }>(`notifications${unreadOnly ? '?unread_only=1' : ''}`),
    select: (d) => d.data,
  });
}

export function useUnreadCount() {
  return useQuery({
    queryKey: ['notifications', 'unread-count'],
    queryFn: () => api<{ unread: number }>('notifications/unread-count'),
    select: (d) => d.unread,
    refetchInterval: 60_000,
    refetchOnWindowFocus: true,
  });
}

export function useMarkRead() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => api(`notifications/${id}/read`, { method: 'POST', body: {} }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['notifications'] }),
  });
}

export function useMarkAllRead() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: () => api('notifications/read-all', { method: 'POST', body: {} }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['notifications'] }),
  });
}
