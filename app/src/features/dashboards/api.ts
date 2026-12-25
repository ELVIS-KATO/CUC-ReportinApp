import { useQuery } from '@tanstack/react-query';

import { api } from '../../lib/api';
import type { HomeCard } from '../builder/api';

export type Dashboard = {
  role_view: 'district' | 'zone' | 'conference' | 'department' | 'delegated';
  context?: {
    period: { id: number; label: string } | null;
    zone: { id: number; code: string; name: string } | null;
    periods: { id: number; label: string }[];
    zones: { id: number; code: string; name: string }[];
  };
  period_summaries: {
    form_key: string; form_title: string; period_label: string; due_on: string;
    expected: number; submitted: number; late: number; overdue: number;
  }[];
  kpis: { key: string; label: string; value: number | null; previous: number | null; unit: string | null; spark?: number[] }[];
  districts?: { id: number; name: string; submitted: number; expected: number; overdue: number }[];

  membership_trend?: { period_id: number; label: string; value: number }[];
  trend?: { period_id: number; label: string; membership: number; baptisms: number }[];
  submission_status?: {
    form_key: string; form_title: string; period_label: string; due_on: string;
    expected: number; on_time: number; late: number; missing: number;
    by_zone: { zone_id: number; code: string; name: string; expected: number; on_time: number; late: number; missing: number }[];
    by_form?: { form_key: string; form_title: string; expected: number; on_time: number; late: number; missing: number }[];
    spark?: number[];
  };
  tithe_by_zone?: { zone_id: number; code: string; name: string; received: number; remitted: number }[];
  membership_by_zone?: { zone_id: number; code: string; name: string; membership: number; share_pct: number }[];
  tithe_by_church?: { church_id: number; name: string; received: number; remitted: number }[];
  membership_by_church?: { church_id: number; name: string; membership: number }[];
  /** D41: the department's chosen Home statistics, only for role_view 'department'. */
  home_stats?: HomeCard[];
};

export function useDashboard(params?: { period?: number; zone?: number; scope?: 'district' | 'zone' }) {
  const qs = new URLSearchParams();
  if (params?.period) qs.set('period', String(params.period));
  if (params?.zone) qs.set('zone', String(params.zone));
  if (params?.scope) qs.set('scope', params.scope);
  const path = qs.size ? `dashboard?${qs.toString()}` : 'dashboard';
  return useQuery({
    queryKey: ['dashboard', params?.period ?? null, params?.zone ?? null, params?.scope ?? null],
    queryFn: () => api<Dashboard>(path),
  });
}
