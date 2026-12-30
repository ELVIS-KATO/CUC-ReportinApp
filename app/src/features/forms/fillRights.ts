/**
 * Whether the person may fill this report (L348, G1), so a reader of a returned one gets the read view. The server's
 * `can.fill` decides when it is sent; without it, the report's subject against the person's own postings. Pure.
 */
import { isReader } from '../../lib/reading';
import { postedChurches } from '../treasury/live/church';
import type { Submission } from './types';

type Filler = {
  roles: readonly string[];
  reading_conference?: { name: string } | null;
  postings?: { district: { id: number } }[];
  zone_leaderships?: { zone: { id: number }; type?: string }[];
  all_postings?: { post_type: string; church?: { id: number; name: string } | null }[];
};
type Report = Pick<Submission, 'can' | 'subject' | 'district_id' | 'zone_id'> & { definition?: { filler?: string } };

export function mayFillReport(user: Filler | null | undefined, report: Report): boolean {
  if (typeof report.can?.fill === 'boolean') return report.can.fill;
  if (!user || isReader(user)) return false;
  const type = report.subject?.type ?? (report.district_id ? 'district' : 'zone');
  const church = report.subject?.church?.id ?? report.subject?.id;
  const ownChurch = type === 'church' && postedChurches(user).some((c) => c.id === church);
  if (type === 'church' && report.definition?.filler === 'treasury') return ownChurch;
  // A delegation's scope is not in `/me`: the server refuses what it does not cover.
  if (user.roles.includes('delegated_user')) return true;
  if (type === 'zone') return (user.zone_leaderships ?? []).some((z) => z.type !== 'station' && z.zone.id === report.zone_id);
  return ownChurch || (user.postings ?? []).some((p) => p.district.id === report.district_id);
}
