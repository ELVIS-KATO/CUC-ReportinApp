import { useQuery } from '@tanstack/react-query';

import { api } from '../../lib/api';

export type StaffPosting = { post_type: string; position: string; target: string | null };
export type StaffMember = {
  id: number;
  name: string;
  /** Role keys; names come from the terms (`role.<key>`). */
  roles: string[];
  postings: StaffPosting[];
  phone: string | null;
  email: string | null;
};

/** `GET /staff?search=` (staff.view): approved staff of the caller's conference, by name. Read-only. */
export function useStaff(search: string, enabled = true) {
  const term = search.trim();
  return useQuery({
    queryKey: ['staff', term],
    queryFn: () => api<{ data: StaffMember[] }>(`staff${term ? `?search=${encodeURIComponent(term)}` : ''}`),
    select: (d) => d.data,
    enabled,
  });
}

/** A phone number reduced to what `tel:` accepts. */
export function telHref(phone: string): string {
  return `tel:${phone.replace(/[^\d+]/g, '')}`;
}
