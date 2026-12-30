import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api } from '../../lib/api';
import { postFile } from '../admin/upload';
import { pickFile, type PickedFile } from '../files/pick';
import {
  createFields, multipartFields, updateFields,
  type ComposeState, type InboxAnnouncement, type SentAnnouncement, type SentAction,
} from './model';

/** The inbox page: the server sends Laravel's flat paginator; `meta` is read too, should it move there. */
type InboxPage = { data: InboxAnnouncement[]; current_page?: number; last_page?: number; meta?: { current_page: number; last_page: number } };

export function useInbox() {
  return useInfiniteQuery({
    queryKey: ['announcements', 'inbox'],
    initialPageParam: 1,
    queryFn: ({ pageParam }) => api<InboxPage>(`announcements?page=${pageParam}`),
    getNextPageParam: (last, pages) => {
      const lastPage = last.meta?.last_page ?? last.last_page ?? 1;
      return pages.length < lastPage ? pages.length + 1 : undefined;
    },
  });
}

/** L203.5: one announcement, in the inbox item's shape; 404 when it is gone or hidden from the reader. */
export function useAnnouncement(id: number | undefined) {
  return useQuery({
    queryKey: ['announcements', 'one', id],
    queryFn: () => api<InboxAnnouncement>(`announcements/${id}`),
    enabled: id !== undefined,
    retry: false,
  });
}

export function useMarkAnnouncementRead() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => api(`announcements/${id}/read`, { method: 'POST' }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['announcements'] }),
  });
}

export function useSent(page: number) {
  return useQuery({
    queryKey: ['admin-announcements', page],
    queryFn: () => api<{ data: SentAnnouncement[]; meta: { current_page: number; last_page: number; total: number } }>(`admin/announcements?page=${page}`),
  });
}

/** A chosen file and the name to show for it. */
export type Picked = { file: PickedFile; name: string };

/** Picks the attachment (a photo from the library or a PDF on a phone); null when cancelled. */
export async function pickAttachment(): Promise<Picked | null> {
  const file = await pickFile({ sources: ['library', 'pdf'], maxWidth: 2000, quality: 0.75 });
  return file ? { file, name: file.name } : null;
}

const useRefresh = () => {
  const qc = useQueryClient();
  return () => {
    void qc.invalidateQueries({ queryKey: ['admin-announcements'] });
    void qc.invalidateQueries({ queryKey: ['announcements'] });
    void qc.invalidateQueries({ queryKey: ['notifications'] });
  };
};

export function useCreateAnnouncement() {
  const refresh = useRefresh();
  return useMutation({
    mutationFn: (v: { state: ComposeState; publish: boolean; attachment: Picked | null }) => {
      const fields = createFields(v.state, v.publish);
      return v.attachment
        ? postFile('admin/announcements', 'attachment', v.attachment.file, multipartFields(fields))
        : api('admin/announcements', { method: 'POST', body: fields });
    },
    onSuccess: refresh,
  });
}

export function useUpdateAnnouncement() {
  const refresh = useRefresh();
  return useMutation({
    mutationFn: (v: { row: SentAnnouncement; state: ComposeState; attachment: Picked | null; removeAttachment: boolean }) => {
      const fields = updateFields(v.state, v.row, v.removeAttachment && !v.attachment);
      const path = `admin/announcements/${v.row.id}`;
      // With a file, PHP reads multipart only on POST, so the method travels in the body.
      return v.attachment
        ? postFile(path, 'attachment', v.attachment.file, { ...multipartFields(fields), _method: 'PUT' })
        : api(path, { method: 'PUT', body: fields });
    },
    onSuccess: refresh,
  });
}

export function useSentAction() {
  const refresh = useRefresh();
  return useMutation({
    mutationFn: ({ id, action }: { id: number; action: Exclude<SentAction, 'edit'> }) => (action === 'delete'
      ? api(`admin/announcements/${id}`, { method: 'DELETE' })
      : api(`admin/announcements/${id}/${action}`, { method: 'POST' })),
    onSuccess: refresh,
  });
}
