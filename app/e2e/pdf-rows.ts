import zlib from 'node:zlib';

/**
 * The table rows of every page of a PDF made by the API's PDF writer (dompdf): a row is a vertical rule of the table's left edge, drawn
 * as `x y0 m x y1 l S` in the grid colour (0.2 grey); a header row is one whose range holds the middle of a header fill (0.941 grey). Read from the
 * page's content stream, so an acceptance run can compare the app's paper view with the PDF it downloaded (L129).
 */
export type PdfPageRows = { rows: number; headers: number };

const GRID = '0.200 0.200 0.200 RG';
const HEADER_FILL = '0.941 0.941 0.941 rg';
const MIN_RULE = 3;

/** The rows of one content stream. */
export function rowsOfContent(content: string): PdfPageRows {
  let grid = false;
  const fills: number[] = [];
  const rules: { x: number; y0: number; y1: number }[] = [];
  let headerFill = false;
  for (const line of content.split('\n')) {
    const t = line.trim();
    if (t.endsWith(' RG')) grid = t === GRID;
    else if (t.endsWith(' rg')) headerFill = t === HEADER_FILL;
    else if (headerFill && t.endsWith(' re f')) {
      const [, y, , h] = t.split(' ').map(Number);
      fills.push(y + h / 2);
    }
    else if (grid && / m [\d.]+ [\d.]+ l S$/.test(t)) {
      const [x0, y0, , x1, y1] = t.split(' ').map(Number);
      if (Math.abs(x0 - x1) < 0.01 && Math.abs(y0 - y1) > MIN_RULE) rules.push({ x: x0, y0: Math.min(y0, y1), y1: Math.max(y0, y1) });
    }
  }
  if (rules.length === 0) return { rows: 0, headers: 0 };
  // The table's left edge: the smallest x; one rule per row there. Several tables on a page share it.
  const left = Math.min(...rules.map((r) => r.x));
  const edge = rules.filter((r) => Math.abs(r.x - left) < 1);
  const isHeader = (r: { y0: number; y1: number }) => fills.some((y) => y > r.y0 && y < r.y1);
  const headers = edge.filter(isHeader).length;
  return { rows: edge.length - headers, headers };
}

/** Rows per page of the PDF bytes, in page order. */
export function pdfRowsPerPage(pdf: Buffer): PdfPageRows[] {
  const text = pdf.toString('latin1');
  const objects = new Map<number, string>();
  for (const m of text.matchAll(/(\d+) 0 obj([\s\S]*?)endobj/g)) objects.set(Number(m[1]), m[2]);
  const stream = (n: number): string => {
    const body = objects.get(n) ?? '';
    const at = body.indexOf('stream');
    if (at < 0) return '';
    const raw = Buffer.from(body.slice(at + 7), 'latin1');
    // The writer ends a stream with a line break before `endstream`; trim until the data inflates.
    for (let cut = 0; cut < 8; cut++) {
      try {
        return zlib.inflateSync(raw.subarray(0, raw.length - cut)).toString('latin1');
      } catch {
        /* try a shorter slice */
      }
    }
    return '';
  };
  const pages: number[] = [];
  const walk = (n: number) => {
    const body = objects.get(n) ?? '';
    if (/\/Type\s*\/Pages\b/.test(body)) for (const k of /\/Kids\s*\[([^\]]*)\]/.exec(body)?.[1].matchAll(/(\d+) 0 R/g) ?? []) walk(Number(k[1]));
    else if (/\/Type\s*\/Page\b/.test(body)) pages.push(n);
  };
  const root = [...objects].find(([, b]) => /\/Type\s*\/Pages\b/.test(b) && !/\/Parent/.test(b));
  if (root) walk(root[0]);
  return pages.map((n) => {
    const body = objects.get(n) ?? '';
    const refs = /\/Contents\s*\[([^\]]*)\]/.exec(body)?.[1] ?? /\/Contents\s*(\d+ 0 R)/.exec(body)?.[1] ?? '';
    const content = [...refs.matchAll(/(\d+) 0 R/g)].map((r) => stream(Number(r[1]))).join('\n');
    return rowsOfContent(content);
  });
}
