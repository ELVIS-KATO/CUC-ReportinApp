/** Sorts an import answer into what the report shows: blocking issues, warnings, and rows the server dropped (design section 6). */
import type { ImportResult, ImportWarning, Issue } from './api';

export type ImportReport = { errors: Issue[]; warnings: Issue[]; dropped: ImportWarning[] };

export function importReport(result: Pick<ImportResult, 'issues' | 'warnings'>): ImportReport {
  const issues = result.issues ?? [];
  return {
    errors: issues.filter((i) => i.severity !== 'warning'),
    warnings: issues.filter((i) => i.severity === 'warning'),
    dropped: result.warnings ?? [],
  };
}

/** The file name the export endpoint gives: `<key>.v<n>.cucform.json`. */
export function exportFileName(key: string, version: number): string {
  return `${key}.v${version}.cucform.json`;
}
