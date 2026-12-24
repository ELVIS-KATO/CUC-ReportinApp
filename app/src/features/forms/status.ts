import type { DisplayStatus } from './types';

/** English fallback labels; colours come from `statusTone` in the theme (AA in both themes). */
const MAP: Record<DisplayStatus, { label: string }> = {
  draft: { label: 'Draft' },
  due_soon: { label: 'Due soon' },
  overdue: { label: 'Overdue' },
  submitted: { label: 'Submitted' },
  late: { label: 'Late' },
  returned: { label: 'Returned' },
  not_started: { label: 'Not started' },
};

export function statusBadge(status: DisplayStatus) {
  return MAP[status] ?? MAP.not_started;
}
