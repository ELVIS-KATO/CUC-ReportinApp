import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { describe, expect, it } from 'vitest';

/**
 * L29: text and fill colours come from the theme tokens, so dark mode works. The fixed light palette
 * (Colors.danger, navy, ...) does not change with the theme. This test ratchets: a file may use no
 * more of it than the count below, and the form-filling screens use none. Lower a number when you
 * move a file onto the tokens; never raise one. Brand areas that look the same in both themes (logo,
 * avatar disc) are the only reason to keep a use.
 */
const FIXED = /Colors\.(white|navy|teal|ink|inkSoft|mist|danger|success|warning)\b/g;

const BASELINE: Record<string, number> = {
  'app/(app)/admin/forms/[key].tsx': 18,
  'app/(app)/admin/forms/index.tsx': 2,
  'app/(app)/admin/index.tsx': 5,
  'app/(app)/admin/reference.tsx': 3,
  'app/(app)/admin/system.tsx': 2,
  'app/(app)/admin/teams.tsx': 3,
  'app/(app)/admin/users.tsx': 6,
  'app/(app)/approvals.tsx': 3,
  'app/(app)/backups.tsx': 1,
  'app/(app)/churches.tsx': 1,
  'app/(app)/profile.tsx': 15,
  'app/(app)/reports/[id].tsx': 2,
  'app/(app)/reports/church/[churchId].tsx': 5,
  'app/forgot-password.tsx': 1,
  'app/index.tsx': 1,
  'app/login.tsx': 2,
  'app/register.tsx': 2,
  'app/reset-password.tsx': 1,
  'features/admin/UserPicker.tsx': 1,
  'features/announcements/Inbox.tsx': 2,
  'features/gallery/sections.tsx': 2,
  'features/reports/GroupedReports.tsx': 1,
  'features/reports/PastorReports.tsx': 16,
  'features/reports/ReportChip.tsx': 2,
  'features/search/SearchBox.tsx': 1,
  'features/settings/LogoBlock.tsx': 1,
  'ui/Avatar.tsx': 2,
  'ui/BrandLogo.tsx': 1,
  'ui/LanguageToggle.tsx': 1,
};

function walk(dir: string, out: string[] = []): string[] {
  for (const name of readdirSync(dir)) {
    const full = join(dir, name);
    if (statSync(full).isDirectory()) walk(full, out);
    else if (/\.tsx?$/.test(name)) out.push(full);
  }
  return out;
}

describe('fixed palette in screens (L29)', () => {
  const src = join(__dirname, '..', 'src');
  const counts = new Map<string, number>();
  for (const file of walk(src)) {
    const rel = relative(src, file).split('\\').join('/');
    if (rel.startsWith('constants/')) continue;
    const n = (readFileSync(file, 'utf8').match(FIXED) ?? []).length;
    if (n > 0) counts.set(rel, n);
  }

  it('no file uses more of the fixed palette than its baseline', () => {
    const over = [...counts].filter(([f, n]) => n > (BASELINE[f] ?? 0)).map(([f, n]) => `${f}: ${n} > ${BASELINE[f] ?? 0}`);
    expect(over).toEqual([]);
  });

  it('the form-filling screens use none', () => {
    for (const f of ['app/(app)/forms/[id]/index.tsx', 'app/(app)/forms/[id]/preview.tsx', 'app/(app)/forms/index.tsx', 'features/forms/renderer/FormRenderer.tsx', 'features/forms/renderer/FieldControl.tsx', 'ui/FormSection.tsx']) {
      expect(counts.get(f) ?? 0, f).toBe(0);
    }
  });

  it('the baseline has no stale entries', () => {
    const stale = Object.keys(BASELINE).filter((f) => (counts.get(f) ?? 0) < (BASELINE[f] as number));
    expect(stale).toEqual([]);
  });
});
