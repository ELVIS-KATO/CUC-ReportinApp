/**
 * Paper view layout maths (L110). Pure, so Vitest can check it without a screen.
 *
 * The page is a fixed A4 sheet at CSS 96 dpi (794 x 1123 px portrait, 1123 x 794 landscape), never reflowed.
 * The viewer scales it to the width of the screen. The model's blocks are cut into "units" (a title, a table
 * header, one table row, one line item ...); each unit is measured on screen and `paginate` fills pages with them,
 * repeating table headers on every page like the PDF does (D9, D30).
 */
import { DEJAVU_BOLD, DEJAVU_REGULAR, INTER_BOLD, INTER_REGULAR } from './glyphs';
import type {
  BlockSize,
  LineItem,
  NarrativeBlock,
  PaperBlock,
  PaperCell,
  PaperColumn,
  PaperHeaderCell,
  PaperModel,
  PaperPageSpec,
  PaperRow,
  SectionTitleBlock,
  SignOffBlock,
  TableBlock,
} from './types';

export const CSS_DPI = 96;
export const PX_PER_MM = CSS_DPI / 25.4;
export const MIN_FONT_PT = 8;
/** Zoom range relative to the fit-to-width scale (pinch 1x to 4x, L110). */
export const MAX_ZOOM_FACTOR = 4;
/** A section with more rows than this may break across pages even when it asks to keep together (as the PDF). */
export const KEEP_TOGETHER_ROWS = 25;
/** Slack kept at the bottom of every page so a 1 px border never pushes a unit off it. */
export const PAGE_SLACK_PX = 2;
/** The bottom rule the last row of a table gets on its page (1 px), not in the row's measured height. */
export const CLOSING_RULE_PX = 1;

/** A table header stays with its first rows: the first `LEAD_ROWS` rows of a table or a line list never split (PaperPrint::LEAD_ROWS). */
export const LEAD_ROWS = 3;
/** The QR code's side in the PDF footer (PaperPrint::QR_MM). */
export const QR_MM = 14;
/** The PDF's line pitch: CSS 1.25 on DejaVu Sans's 1.28 em font height, so one line is 1.6 x the font size (8.3a, measured). */
export const LINE_HEIGHT = 1.6;
/**
 * The PDF sets its text in DejaVu Sans and the app in Inter. DejaVu is wider, by a different amount for each character
 * (advance widths of the two font files, glyphs.ts). Every text gets the letter spacing, in em, that makes Inter take
 * the width DejaVu takes for that very text, so it wraps where the PDF wraps (L129): `spacingEm`.
 * `LETTER_SPACING_EM` is the average, for text that is not measured one by one.
 */
export const LETTER_SPACING_EM = { regular: 0.0325, bold: 0.0826 } as const;
type CharClass = 'upper' | 'lower' | 'digit' | 'space' | 'other';
/** DejaVu Sans advance minus Inter advance, in em, per class (regular, bold): for the characters outside ASCII. */
const SPACING_BY_CLASS: Record<'regular' | 'bold', Record<CharClass, number>> = {
  regular: { upper: -0.0088, lower: 0.027, digit: 0.0433, space: 0.0366, other: 0.0137 },
  bold: { upper: 0.0537, lower: 0.073, digit: 0.0748, space: 0.1113, other: 0.0412 },
};
/** DejaVu Sans average advance in em per class (regular, bold): for the characters outside ASCII. */
const DEJAVU_EM: Record<'regular' | 'bold', Record<CharClass, number>> = {
  regular: { upper: 0.6727, lower: 0.5633, digit: 0.6362, space: 0.3179, other: 0.4357 },
  bold: { upper: 0.7549, lower: 0.6361, digit: 0.6958, space: 0.3481, other: 0.494 },
};

function charClass(ch: string): CharClass {
  if (ch === ' ') return 'space';
  if (ch >= '0' && ch <= '9') return 'digit';
  if (ch.toLowerCase() !== ch.toUpperCase()) return ch === ch.toUpperCase() ? 'upper' : 'lower';
  return 'other';
}

const asciiEm = (table: readonly number[], ch: string): number | null => {
  const code = ch.charCodeAt(0);
  return ch.length === 1 && code >= 32 && code <= 126 ? table[code - 32] / 1000 : null;
};

/** Width in em the PDF's DejaVu Sans gives this text (the font's own advances for ASCII, class averages for the rest). */
export function dejavuEm(text: string, bold: boolean): number {
  const table = bold ? DEJAVU_BOLD : DEJAVU_REGULAR;
  const avg = DEJAVU_EM[bold ? 'bold' : 'regular'];
  let sum = 0;
  for (const ch of text) sum += asciiEm(table, ch) ?? avg[charClass(ch)];
  return sum;
}

/**
 * The letter spacing (em) that makes Inter take the width DejaVu Sans takes for this very text: the difference of the
 * two fonts' advances, averaged over the characters. Empty text gets the average spacing.
 */
export function spacingEm(text: string | null | undefined, bold = false): number {
  if (!text) return bold ? LETTER_SPACING_EM.bold : LETTER_SPACING_EM.regular;
  const dj = bold ? DEJAVU_BOLD : DEJAVU_REGULAR;
  const inter = bold ? INTER_BOLD : INTER_REGULAR;
  const byClass = SPACING_BY_CLASS[bold ? 'bold' : 'regular'];
  let sum = 0;
  let n = 0;
  for (const ch of text) {
    const d = asciiEm(dj, ch);
    const i = asciiEm(inter, ch);
    sum += d !== null && i !== null ? d - i : byClass[charClass(ch)];
    n++;
  }
  return n === 0 ? 0 : sum / n;
}

/** What a table cell loses of its width to padding and rule: 3 px each side and the 0.6 pt rule (ColumnFit::WRAP_PAD_PT = 5.1 pt). */
export const CELL_WRAP_PAD_PX = (5.1 * CSS_DPI) / 72;

/** White space the PDF breaks at: every space but the no-break ones (U+00A0, U+202F, U+2007), which dompdf keeps whole. */
const BREAKING_SPACE = /[^\S\u00A0\u202F\u2007]+/;

/**
 * Breaks a text into the lines the PDF breaks it into, with DejaVu Sans's own advances (the same greedy fit as the PDF's
 * column fit): words stay whole when they fit, a word wider than the cell breaks at letters. The lines are joined with
 * "\n" and drawn without further wrapping, so a narrow header word breaks where the PDF breaks it (L129, L140).
 */
export function wrapLike(text: string, widthPx: number, fontPx: number, bold = false): string {
  if (!(widthPx > 0) || !text) return text;
  return wrapRuns([{ text, px: fontPx }], widthPx, bold).map((line) => line.map((p) => p.text).join('')).join('\n');
}

/** A stretch of text at one font size (px), part of a line that has runs of several sizes. */
export type TextRun = { text: string; px: number };

/**
 * Props of a pre-broken text: the lines are cut inside words, so a screen reader gets the text as the paper has it (WCAG AA,
 * R4-5), not the pieces. Only set when the cut changed the text.
 */
export function wholeText(original: string | null | undefined, broken: string): { accessibilityLabel?: string } {
  return original && broken !== original ? { accessibilityLabel: original } : {};
}

/**
 * `wrapLike` for a text that prints in runs of different sizes (a name, then a smaller note), as ColumnFit::linesOfRuns: a run
 * that starts with no space continues the word before it, a space takes the width of the size of the word's first piece.
 * Returns the lines, each as the runs on it.
 */
export function wrapRuns(runs: readonly TextRun[], widthPx: number, bold = false): TextRun[][] {
  const adv = (r: TextRun) => dejavuEm(r.text.replace(/\u00AD/g, ''), bold) * r.px;
  // Paragraphs of words; a word is a list of atoms (the dompdf break points: after a run of hyphens or a soft hyphen); an atom, a list of runs.
  const paragraphs: TextRun[][][][] = [[]];
  let open = false;
  let atom: TextRun[] | null = null;
  const close = () => { atom = null; };
  for (const run of runs) {
    run.text.split('\n').forEach((part, k) => {
      if (k > 0) {
        paragraphs.push([]);
        open = false;
        close();
      }
      const words = paragraphs[paragraphs.length - 1];
      part.split(BREAKING_SPACE).forEach((word, w) => {
        if (word === '') {
          open = false;
          close();
          return;
        }
        if (!(w === 0 && open && words.length > 0)) {
          words.push([]);
          close();
        }
        const atoms = words[words.length - 1];
        for (const seg of word.match(/[^-\u00AD]*(?:-+|\u00AD+)|[^-\u00AD]+/g) ?? [word]) {
          if (atom === null) {
            atom = [];
            atoms.push(atom);
          }
          atom.push({ text: seg, px: run.px });
          if (/[-\u00AD]$/.test(seg)) close();
        }
        open = true;
      });
    });
  }

  const out: TextRun[][] = [];
  const push = (line: TextRun[], text: string, px: number) => {
    const last = line[line.length - 1];
    if (last && last.px === px) last.text += text;
    else line.push({ text, px });
  };
  for (const words of paragraphs) {
    let line: TextRun[] = [];
    let used = 0;
    // True while the last thing on the line is a soft hyphen: where the line breaks there, the hyphen is drawn (as the PDF does).
    let endsShy = false;
    const newLine = () => {
      const last = line[line.length - 1];
      if (endsShy && last) last.text = last.text.replace(/\u00AD$/, '-');
      endsShy = false;
      out.push(line);
      line = [];
      used = 0;
    };
    for (const atoms of words) {
      atoms.forEach((pieces, k) => {
        const gap = k === 0 && used > 0 ? dejavuEm(' ', bold) * pieces[0].px : 0;
        const w = pieces.reduce((a, r) => a + adv(r), 0);
        const tail = pieces[pieces.length - 1];
        const shy = /\u00AD$/.test(tail.text);
        // A piece fits with its trailing soft hyphen drawn; one the line does not break at takes no room (ColumnFit::linesOfRuns).
        const fit = w + (shy ? dejavuEm('-', bold) * tail.px : 0);
        if (used > 0 && used + gap + fit <= widthPx) {
          if (gap > 0) push(line, ' ', pieces[0].px);
          for (const r of pieces) push(line, r.text, r.px);
          used += gap + w;
          endsShy = shy;
          return;
        }
        if (used > 0) newLine();
        if (fit <= widthPx) {
          for (const r of pieces) push(line, r.text, r.px);
          used = w;
          endsShy = shy;
          return;
        }
        endsShy = false;
        // Wider than the cell: breaks at letters.
        for (const r of pieces) {
          for (const letter of r.text) {
            const lw = adv({ text: letter, px: r.px });
            if (used > 0 && used + lw > widthPx) newLine();
            push(line, letter, r.px);
            used += lw;
          }
        }
      });
    }
    out.push(line);
  }
  return out;
}

/**
 * Cell padding above and below as the app draws it: the PDF's 2 px, less the 0.2 px by which the app's 1 px rule is
 * thicker than the PDF's 0.6 pt (0.8 px) one, so a row is as tall as the PDF's (8.3a, measured).
 */
export const CELL_PAD_Y = 1.9;
/**
 * Padding above and below a line-items row: the PDF's value rule is 0.4 pt (0.53 px) and the app's is 1 px, so the row gives the
 * rest of the PDF's row height back as 0.15 px less padding than a table cell (8.3a, measured).
 */
export const LINE_ROW_PAD_Y = CELL_PAD_Y - 0.15;
/** CSS margin collapse of a block's top margin `a` after one of `b` above it (the PDF's title lines): what the larger needs beyond the smaller, never negative. */
export const collapse = (a: number, b: number): number => Math.max(a, b) - b;
/** The room for a sign-off cell's text: `share` of the body width less the cell's 6 px of padding (SheetFit). */
export const signOffCellPx = (bodyWidthPx: number, share: number): number => share * bodyWidthPx - 6;
/** The height of a dotted (empty) table cell: round(0.55 x f, 1) mm as the PDF, exact (no rounding to whole px). */
export const dottedCellPx = (fontPt: number): number => (Math.round(fontPt * 5.5) / 10) * PX_PER_MM;

/** The PDF's table has 2 px above it and 6 px below it; a line-items table 1 px above and 5 px below (8.3a, measured). */
export const TABLE_TOP_PX = 2;
export const TABLE_BOTTOM_PX = 6;
export const LINES_TOP_PX = 1;
export const LINES_BOTTOM_PX = 5;
/** The top margin of a table header: none when it starts a page or follows a section title (the margins collapse, as in the PDF). */
export const headerTop = (pageTop: boolean, afterTitle: boolean): number => (pageTop || afterTitle ? 0 : TABLE_TOP_PX);
/** The top margin of a table's first row when it has no header unit (a title above it collapses it). */
export const firstRowTop = (first: boolean, afterTitle: boolean): number => (first && !afterTitle ? TABLE_TOP_PX : 0);

/** A height changes the layout only past this many px (measuring jitter below it must not re-paginate). */
export const HEIGHT_EPSILON = 0.01;
export const sameHeight = (a: number | undefined, b: number): boolean => a !== undefined && Math.abs(a - b) < HEIGHT_EPSILON;

/**
 * The height of a measured element as drawn, undone from the sheet's zoom: its box height over its scale (box width over
 * offset width). React Native Web's layout event rounds heights to whole px, which adds up to several px over 20 to 30 units
 * (L129); the element's own box does not. `fallback` (the event's height) when the box cannot be read.
 */
export function exactBoxHeight(el: unknown, fallback: number): number {
  const box = el as { getBoundingClientRect?: () => { width: number; height: number }; offsetWidth?: number } | null;
  if (!box?.getBoundingClientRect || !box.offsetWidth) return fallback;
  const r = box.getBoundingClientRect();
  const scale = r.width / box.offsetWidth;
  return scale > 0 ? r.height / scale : fallback;
}

export const mmToPx = (mm: number): number => Math.round(mm * PX_PER_MM);
export const ptToPx = (pt: number): number => (pt * CSS_DPI) / 72;

/** The page in CSS px for an orientation (A4: 794 x 1123 portrait). */
export function pagePx(page: Pick<PaperPageSpec, 'orientation'> & Partial<Pick<PaperPageSpec, 'width_mm' | 'height_mm'>>): { width: number; height: number } {
  const landscape = page.orientation === 'landscape';
  const w = page.width_mm ?? (landscape ? 297 : 210);
  const h = page.height_mm ?? (landscape ? 210 : 297);
  return { width: mmToPx(w), height: mmToPx(h) };
}

export function marginsPx(page: Pick<PaperPageSpec, 'margins_mm'>): { top: number; right: number; bottom: number; left: number } {
  const m = page.margins_mm;
  return { top: mmToPx(m.top), right: mmToPx(m.right), bottom: mmToPx(m.bottom), left: mmToPx(m.left) };
}

/** Font sizes of the paper in px: base from `font_pt` (never below 8 pt), small = base - 2 pt (at least 6 pt). */
export function fontSizes(fontPt: number): { base: number; small: number; title: number; section: number } {
  const pt = Math.max(MIN_FONT_PT, fontPt || 10);
  return { base: ptToPx(pt), small: ptToPx(Math.max(6, pt - 2)), title: ptToPx(pt + 3), section: ptToPx(pt + 1) };
}

/** The print size of a table: its own `font_pt` when the PDF printed it smaller (never under 8), else the page's. */
export function tableFontPt(table: Pick<TableBlock, 'font_pt'>, pageFontPt: number): number {
  const own = Number(table.font_pt);
  return Math.max(MIN_FONT_PT, own > 0 ? own : pageFontPt || 10);
}

/**
 * The size a block prints at: its own `font_pt` (never under 8) else the page's, and its line pitch as a multiple of that
 * size (`line_pt` / `font_pt`: 1.6 normally, 1.28 on a tightened church sheet), else LINE_HEIGHT.
 */
export function blockMetrics(block: BlockSize | undefined, pageFontPt: number): { pt: number; ratio: number } {
  const pt = tableFontPt(block ?? {}, pageFontPt);
  const own = Number(block?.font_pt);
  const line = Number(block?.line_pt);
  const ratio = line > 0 && own > 0 ? line / Math.max(MIN_FONT_PT, own) : LINE_HEIGHT;
  return { pt, ratio };
}

/** Characters a line of narrative text holds in the PDF: max(30, floor(body width in mm / (0.19 x f))). */
export function narrativeCharsPerLine(bodyWidthPx: number, fontPt: number): number {
  const mm = bodyWidthPx / PX_PER_MM;
  return Math.max(30, Math.floor(mm / (0.19 * Math.max(MIN_FONT_PT, fontPt || 10))));
}

/** Scale that fits the page into `available` px of width. Never enlarges past 100%: the page stays A4 on a big screen. */
export function fitScale(available: number, pageWidth: number): number {
  if (!(available > 0) || !(pageWidth > 0)) return 1;
  return Math.min(1, available / pageWidth);
}

export function clampZoom(zoom: number, fit: number): number {
  return Math.min(fit * MAX_ZOOM_FACTOR, Math.max(fit, zoom));
}

/** One step of the zoom buttons (a quarter more or less), kept inside the range. */
export function stepZoom(current: number, direction: 1 | -1, fit: number): number {
  const next = direction === 1 ? current * 1.25 : current / 1.25;
  return clampZoom(Math.round(next * 1000) / 1000, fit);
}

/** Keeps the zoomed page covering the viewport: offsets are 0 or negative, 0 when the page is smaller than the view. */
export function clampOffset(offset: number, viewport: number, content: number): number {
  const min = Math.min(0, viewport - content);
  return Math.min(0, Math.max(min, offset));
}

/** New offset after changing the scale so the point (focal) of the viewport stays under the finger. */
export function zoomOffset(offset: number, focal: number, fromScale: number, toScale: number): number {
  return focal - ((focal - offset) * toScale) / fromScale;
}

/** Share of the table width of each column, in percent (the PDF uses the same weights). */
export function columnPercents(columns: PaperColumn[]): number[] {
  const weights = columns.map((c) => Math.max(0.01, Number(c.width) || 1));
  const total = weights.reduce((a, b) => a + b, 0) || 1;
  return weights.map((w) => (w / total) * 100);
}

/** Cell padding and rule as the PDF's column fit takes them: 7 pt (ColumnFit::PAD_PT), in px. */
const CELL_PAD_PX = ptToPx(7);

/** A figure ("-12.5%", "(1,200)", "Shs 500,000" with a no-break space) is held whole, whatever hyphen it holds. */
const FIGURE = /^[-+(]?[\p{Sc}A-Za-z]{0,4}[\u00A0\u202F\u2007]?[-+(]?[\d.,]+%?\)?$/u;

/**
 * Width in px that the longest unbreakable piece of these texts needs, the pieces ColumnFit::longestWord finds: a text breaks at
 * breaking spaces and after runs of hyphens or soft hyphens, never at a no-break space; a figure is one piece.
 */
export function minWidthPx(texts: readonly (string | null)[], fontPx: number, bold = false): number {
  let longest = 0;
  for (const text of texts) {
    if (!text) continue;
    for (const word of text.split(BREAKING_SPACE)) {
      const pieces = FIGURE.test(word) ? [word] : (word.match(/[^-\u00AD]*(?:-+|\u00AD+)|[^-\u00AD]+/g) ?? [word]);
      // A piece keeps the hyphens it ends with, and a soft hyphen it ends with is drawn where the line breaks there.
      for (const piece of pieces) longest = Math.max(longest, dejavuEm(piece.replace(/\u00AD+$/, '-').replace(/\u00AD/g, ''), bold));
    }
  }
  if (longest === 0) return 0;
  return Math.ceil(longest * fontPx) + CELL_PAD_PX;
}

/**
 * The column shares of one table with a floor per column (R10): a figure or a name never breaks in the middle
 * of a word. Columns under their floor get it; the rest share what is left by their weights. When the floors
 * together do not fit the table, the model's own fitted weights stay.
 */
export function fitColumnPercents(
  table: Pick<TableBlock, 'columns' | 'rows' | 'totals'> & Partial<Pick<TableBlock, 'header_rows'>>,
  widthPx: number,
  fontPx: number,
): number[] {
  const base = columnPercents(table.columns);
  const n = base.length;
  if (n === 0 || widthPx <= 0) return base;
  const texts: string[][] = Array.from({ length: n }, () => []);
  const collect = (cells: PaperCell[], bold: boolean) => {
    let col = 0;
    for (const cell of cells) {
      const span = Math.max(1, cell.colspan ?? 1);
      if (span === 1 && col < n && cell.kind !== 'dotted' && !cell.ticks && cell.text) texts[col].push(bold || cell.kind === 'heading' ? `\u0000${cell.text}` : cell.text);
      col += span;
    }
  };
  for (const row of table.rows) collect(row.cells, false);
  if (table.totals) collect(table.totals.cells, true);
  // A column is never narrower than its longest header word (8.4): the header is bold, one cell of one column.
  const headWords: string[][] = Array.from({ length: n }, () => []);
  const occupied: boolean[][] = [];
  (table.header_rows ?? []).forEach((cells, r) => {
    let col = 0;
    for (const cell of cells) {
      while (occupied[r]?.[col]) col++;
      const span = Math.max(1, cell.colspan ?? 1);
      const rowspan = Math.max(1, cell.rowspan ?? 1);
      for (let rr = r; rr < r + rowspan; rr++) {
        occupied[rr] ??= [];
        for (let c = col; c < col + span; c++) occupied[rr][c] = true;
      }
      if (span === 1 && col < n && cell.text) headWords[col].push(cell.text);
      col += span;
    }
  });
  const mins = texts.map((list, i) => {
    const bold = list.filter((x) => x.startsWith('\u0000')).map((x) => x.slice(1));
    const reg = list.filter((x) => !x.startsWith('\u0000'));
    return (Math.max(minWidthPx(reg, fontPx), minWidthPx([...bold, ...headWords[i]], fontPx, true)) / widthPx) * 100;
  });
  const sumMin = mins.reduce((a, b) => a + b, 0);
  // The floors do not fit the page: keep the weights the model fitted (ColumnFit), which the PDF prints with.
  if (sumMin >= 100) return base;
  const out = [...base];
  const locked = new Array<boolean>(n).fill(false);
  for (let pass = 0; pass <= n; pass++) {
    const pool = 100 - mins.reduce((a, m, i) => a + (locked[i] ? m : 0), 0);
    const weight = base.reduce((a, w, i) => a + (locked[i] ? 0 : w), 0) || 1;
    let changed = false;
    for (let i = 0; i < n; i++) {
      if (locked[i]) {
        out[i] = mins[i];
        continue;
      }
      out[i] = (base[i] / weight) * pool;
      if (out[i] < mins[i]) {
        locked[i] = true;
        changed = true;
      }
    }
    if (!changed) break;
  }
  return out;
}

export type PlacedCell<T> = { cell: T; start: number; colspan: number; rowspan: number; percent: number };

/** Places cells left to right on the column grid; `occupied` marks columns taken by a rowspan of an earlier row. */
function place<T extends { colspan?: number; rowspan?: number }>(
  cells: T[],
  percents: number[],
  row: number,
  occupied: boolean[][],
): PlacedCell<T>[] {
  const n = percents.length;
  const out: PlacedCell<T>[] = [];
  let col = 0;
  for (const cell of cells) {
    while (occupied[row]?.[col]) col++;
    const span = Math.max(1, Math.min(cell.colspan ?? 1, Math.max(1, n - col)));
    const rowspan = Math.max(1, cell.rowspan ?? 1);
    for (let r = row; r < row + rowspan; r++) {
      occupied[r] ??= [];
      for (let c = col; c < col + span; c++) occupied[r][c] = true;
    }
    out.push({ cell, start: col, colspan: span, rowspan, percent: percents.slice(col, col + span).reduce((a, b) => a + b, 0) });
    col += span;
  }
  return out;
}

/** Cells of a data, heading, dotted or totals row on the column grid. */
export function placeRow(cells: PaperCell[], columns: PaperColumn[], percents?: number[]): PlacedCell<PaperCell>[] {
  return place(cells, percents ?? columnPercents(columns), 0, []);
}

export type HeaderCol = { text: string; percent: number; rowspan: number; children: { text: string; percent: number }[] };

/**
 * The header as top-level cells; a grouped header (colspan on the first row) holds the second row's cells under it.
 * A cell that spans both rows ("rowspan 2") has no children and is drawn as tall as the whole header.
 */
export function headerColumns(columns: PaperColumn[], headerRows: PaperHeaderCell[][], shares?: number[]): HeaderCol[] {
  if (headerRows.length === 0) return [];
  const percents = shares ?? columnPercents(columns);
  const occupied: boolean[][] = [];
  const placed = headerRows.map((cells, r) => place(cells, percents, r, occupied));
  const top: (HeaderCol & { start: number; colspan: number })[] = placed[0].map((p) => ({
    text: p.cell.text, percent: p.percent, rowspan: p.rowspan, children: [], start: p.start, colspan: p.colspan,
  }));
  for (const p of placed.slice(1).flat()) {
    const parent = top.find((t) => t.rowspan === 1 && p.start >= t.start && p.start < t.start + t.colspan);
    if (parent) parent.children.push({ text: p.cell.text, percent: p.percent });
    else top.push({ text: p.cell.text, percent: p.percent, rowspan: 1, children: [], start: p.start, colspan: p.colspan });
  }
  return top.sort((a, b) => a.start - b.start).map(({ text, percent, rowspan, children }) => ({ text, percent, rowspan, children }));
}

/** The empty title-block value is 20 no-break spaces of dots in the PDF: 20 x DejaVu's space advance. */
export const TITLE_DOTS_EM = 20 * 0.3179;

/**
 * The title block in rows of three, each column as wide as its widest item needs, like the PDF's auto-layout table
 * (which never wraps an item that fits in a line): the percentages are the items' natural widths, scaled to the row.
 */
export function titleBlockRows(items: PaperModel['title_block'], fontPx: number): { item: PaperModel['title_block'][number]; percent: number }[][] {
  const rows: PaperModel['title_block'][number][][] = [];
  for (let i = 0; i < items.length; i += 3) rows.push(items.slice(i, i + 3));
  const natural = (it: PaperModel['title_block'][number]): number =>
    (dejavuEm(`${it.label}: `, true) + (it.value !== null && it.value !== '' ? dejavuEm(it.value, false) : TITLE_DOTS_EM)) * fontPx + 4;
  const cols = Math.min(3, items.length);
  const colWidth = Array.from({ length: cols }, (_, c) => Math.max(...rows.map((r) => (r[c] ? natural(r[c]) : 0))));
  const total = colWidth.reduce((a, b) => a + b, 0) || 1;
  return rows.map((row) => row.map((item, c) => ({ item, percent: (colWidth[c] / total) * 100 })));
}

export const countDotted = (rows: PaperRow[]): number => rows.filter((r) => r.kind === 'dotted').length;

/** How many ruled lines a narrative still shows after its text (the paper gives `lines`; the text takes some). */
export function narrativeRuledLines(block: Pick<NarrativeBlock, 'text' | 'lines'>, charsPerLine: number): number {
  if (block.text === null || block.text === '') return Math.max(0, block.lines);
  const used = Math.max(1, Math.ceil(block.text.length / Math.max(10, charsPerLine))) + (block.text.match(/\n/g)?.length ?? 0);
  return Math.max(0, block.lines - used);
}

// ---------------------------------------------------------------- units

export type PaperUnit =
  | { kind: 'head' }
  | { kind: 'section_title'; block: SectionTitleBlock; keepWithNext: true; sectionStart: true; keepGroup: boolean }
  | { kind: 'table_header'; table: TableBlock; tableId: number; keepWithNext: true }
  | { kind: 'table_row'; table: TableBlock; tableId: number; row: PaperRow; headerUnit: number | null; first: boolean; last: boolean; keepWithNext: boolean }
  | { kind: 'table_totals'; table: TableBlock; tableId: number; cells: PaperCell[]; headerUnit: number | null; first: boolean; last: true; keepWithNext: boolean }
  | { kind: 'line'; item: LineItem; size?: BlockSize; first: boolean; last: boolean; keepWithNext: boolean }
  /** The label and text of a narrative; with `ruled` set, its ruled lines follow as `ruled_line` units (the PDF breaks between them). */
  | { kind: 'narrative'; block: NarrativeBlock; ruled?: number }
  | { kind: 'ruled_line'; block: NarrativeBlock; last: boolean; keepWithNext: boolean }
  | { kind: 'note'; text: string; size?: BlockSize; role?: 'instructions' | 'footnote' | null }
  | { kind: 'sign_off'; block: SignOffBlock }
  /** The acknowledged-warnings heading and one unit per item: the PDF's `<ul>` breaks between the items (R4-1). */
  | { kind: 'warnings_title'; keepWithNext: true }
  | { kind: 'warning'; warning: PaperModel['warnings'][number] }
  | { kind: 'page_break' };

const sectionRows = (blocks: PaperBlock[]): number =>
  blocks.reduce((n, b) => {
    if (b.kind === 'table') return n + b.rows.length;
    if (b.kind === 'lines') return n + b.items.length;
    if (b.kind === 'narrative') return n + b.lines;
    return n;
  }, 0);

/**
 * Cuts the model into units, in paper order: the letterhead and title block first, then every block as rows,
 * the acknowledged warnings last. A table with a header row gets one header unit that every page of the table repeats.
 */
export function buildUnits(paper: Pick<PaperModel, 'blocks' | 'warnings'> & Partial<Pick<PaperModel, 'page'>>): PaperUnit[] {
  const units: PaperUnit[] = [{ kind: 'head' }];
  let tableId = 0;
  const blocks = paper.blocks;
  blocks.forEach((block, index) => {
    switch (block.kind) {
      case 'page_break':
        units.push({ kind: 'page_break' });
        break;
      case 'section_title': {
        if (block.page_break_before && units.length > 1 && units[units.length - 1].kind !== 'page_break') units.push({ kind: 'page_break' });
        // The section's blocks run to the next title or page break (the PDF groups them the same way).
        let end = index + 1;
        while (end < blocks.length && blocks[end].kind !== 'section_title' && blocks[end].kind !== 'page_break') end++;
        const keepGroup = !!block.keep_together && sectionRows(blocks.slice(index + 1, end)) <= KEEP_TOGETHER_ROWS;
        units.push({ kind: 'section_title', block, keepWithNext: true, sectionStart: true, keepGroup });
        break;
      }
      case 'table': {
        const id = tableId++;
        let headerUnit: number | null = null;
        if (block.header_rows.length > 0) {
          headerUnit = units.length;
          units.push({ kind: 'table_header', table: block, tableId: id, keepWithNext: true });
        }
        const n = block.rows.length;
        block.rows.forEach((row, i) => {
          const last = i === n - 1 && !block.totals;
          // The PDF's rules (L129): a heading row and the row before a total never end a page, and the header stays
          // with the first three rows. A table never chains on to the block after it.
          const keepWithNext = !last && (i < LEAD_ROWS - 1 || row.kind === 'heading' || (!!block.totals && i === n - 1));
          units.push({ kind: 'table_row', table: block, tableId: id, row, headerUnit, first: headerUnit === null && i === 0, last, keepWithNext });
        });
        if (block.totals) units.push({ kind: 'table_totals', table: block, tableId: id, cells: block.totals.cells, headerUnit, first: headerUnit === null && n === 0, last: true, keepWithNext: false });
        break;
      }
      case 'lines':
        block.items.forEach((item, i) => {
          const last = i === block.items.length - 1;
          units.push({ kind: 'line', item, size: { font_pt: block.font_pt, line_pt: block.line_pt }, first: i === 0, last, keepWithNext: !last && (!!item.heading || i < LEAD_ROWS - 1) });
        });
        break;
      case 'narrative': {
        // The PDF's narrative is a block of lines and breaks between them (8.3a): one unit for the label and text, one per ruled line.
        if (!paper.page) {
          units.push({ kind: 'narrative', block });
          break;
        }
        const body = pagePx(paper.page).width - marginsPx(paper.page).left - marginsPx(paper.page).right;
        const ruled = narrativeRuledLines(block, narrativeCharsPerLine(body, blockMetrics(block, Math.max(MIN_FONT_PT, paper.page.font_pt || 10)).pt));
        units.push({ kind: 'narrative', block, ruled });
        for (let i = 0; i < ruled; i++) units.push({ kind: 'ruled_line', block, last: i === ruled - 1, keepWithNext: false });
        break;
      }
      case 'note':
        units.push({ kind: 'note', text: block.text, size: { font_pt: block.font_pt, line_pt: block.line_pt }, role: block.role ?? null });
        break;
      case 'sign_off':
        units.push({ kind: 'sign_off', block });
        break;
    }
  });
  // A sign-off never starts a page alone: the last row or item before it moves with it (the PDF's keep rule, 8.3a).
  // A sign-off section with its own title stays with the section before it: the unit before that title moves too.
  const keepLast = (at: number) => {
    const before = units[at];
    if (before && (before.kind === 'table_row' || before.kind === 'table_totals' || before.kind === 'line' || before.kind === 'narrative' || before.kind === 'ruled_line' || before.kind === 'note')) {
      (before as { keepWithNext?: boolean }).keepWithNext = true;
      // The PDF moves the whole run of a narrative's ruled lines to the page of the sign-off after it, and leaves its label behind (8.3a, measured on land_q).
      for (let k = at; before.kind === 'ruled_line' && k > 0 && units[k - 1].kind === 'ruled_line'; k--) (units[k - 1] as { keepWithNext?: boolean }).keepWithNext = true;
    }
  };
  units.forEach((u, i) => {
    if (u.kind !== 'sign_off' || i === 0) return;
    keepLast(i - 1);
    if (units[i - 1].kind === 'section_title') keepLast(i - 2);
  });
  if (paper.warnings.length > 0) {
    units.push({ kind: 'warnings_title', keepWithNext: true });
    for (const warning of paper.warnings) units.push({ kind: 'warning', warning });
  }
  return units;
}

// ---------------------------------------------------------------- pagination

export type PaperPageLayout = {
  /** Header units to draw first on a page that continues a table (headers repeat on every page). */
  repeat: number[];
  /** Unit indexes on this page, in order. */
  units: number[];
};

const isRow = (u: PaperUnit): boolean => u.kind === 'table_row' || u.kind === 'table_totals';
/** The last row of a table, which closes it with a rule. */
const closesTable = (u: PaperUnit): boolean => isRow(u) && (u as { last: boolean }).last;

/**
 * Fills pages with measured units. Rules, as the PDF:
 * - a `page_break` unit starts a new page (and is not drawn);
 * - a title and a table header stay with the unit after them;
 * - a section that asks to keep together and fits one page does not start where it would be split;
 * - a table that continues on a new page starts with its header again, unless it has `repeat_header: false` (header printed once)
 *   or the header and one row do not fit a page;
 * - a sign-off never starts a page alone: the row or item before it moves with it;
 * - a unit taller than a page sits alone and is clipped by the page.
 *
 * `heights[i]` is the measured height of `units[i]` in px; `pageHeight` is the room between the margins.
 */
export function paginate(units: PaperUnit[], heights: number[], pageHeight: number): PaperPageLayout[] {
  const limit = pageHeight - PAGE_SLACK_PX;
  const pages: PaperPageLayout[] = [];
  let page: PaperPageLayout = { repeat: [], units: [] };
  let used = 0;
  const flush = () => {
    if (page.units.length > 0) pages.push(page);
    page = { repeat: [], units: [] };
    used = 0;
  };
  const start = (i: number) => {
    const u = units[i];
    const h = (u.kind === 'table_row' || u.kind === 'table_totals') && u.headerUnit !== null ? u.headerUnit : null;
    // A header that leaves no room for the row after it is not repeated (R7): else every sheet holds the header and one row.
    const once = h !== null && (units[h] as { table?: TableBlock }).table?.repeat_header === false;
    if (h !== null && !once && h !== i && (heights[h] ?? 0) + (heights[i] ?? 0) <= limit) {
      page.repeat = [h];
      used = heights[h] ?? 0;
    }
  };

  for (let i = 0; i < units.length; i++) {
    const u = units[i];
    if (u.kind === 'page_break') {
      flush();
      continue;
    }
    const h = heights[i] ?? 0;
    // What has to travel together from here: the chain of keep-with-next units and the unit after it.
    let need = h;
    let j = i;
    while ((units[j] as { keepWithNext?: boolean }).keepWithNext && j + 1 < units.length && units[j + 1].kind !== 'page_break') {
      j++;
      need += heights[j] ?? 0;
    }
    // A section that asks to be kept whole.
    if (u.kind === 'section_title' && u.keepGroup) {
      let total = 0;
      for (let k = i; k < units.length; k++) {
        if (k > i && (units[k].kind === 'section_title' || units[k].kind === 'page_break')) break;
        total += heights[k] ?? 0;
      }
      if (total <= limit) need = Math.max(need, total);
    }
    if (page.units.length === 0) start(i);
    // The 1 px rule that closes a table is drawn after the measuring (the measure box has no `closing`): the check counts it for
    // every closing row of the chain, and for the last row too when it is not the table's own last (it ends the page then).
    let rules = 0;
    for (let k = i; k <= j; k++) if (closesTable(units[k])) rules++;
    if (isRow(units[j]) && !closesTable(units[j])) rules++;
    const closes = rules * CLOSING_RULE_PX;
    if (page.units.length > 0 && used + need + closes > limit) {
      flush();
      start(i);
    }
    page.units.push(i);
    used += h + (closesTable(u) ? CLOSING_RULE_PX : 0);
  }
  flush();
  if (pages.length === 0) pages.push({ repeat: [], units: [] });
  return pages;
}

/** The room for units on a page: the page height less its top and bottom margins. */
export function contentHeight(page: PaperPageSpec): number {
  const px = pagePx(page);
  const m = marginsPx(page);
  return px.height - m.top - m.bottom;
}

/**
 * The QR code's side in the footer at the sheet's 100 % scale: always the PDF's 14 mm (PaperPrint::QR_MM, L134), the
 * smallest size that scans. The model's bottom margin is already at least 18 mm, which holds it with its quiet zone.
 */
export function qrSize(): number {
  return mmToPx(QR_MM);
}

/** The server's SVG with crisp edges, so the modules stay sharp at any scale (a blurred edge fails to decode). */
export function crispQr(svg: string): string {
  return /shape-rendering=/.test(svg) ? svg : svg.replace(/<svg\b/, '<svg shape-rendering="crispEdges"');
}

/** "30/11/2026 14:05" from an ISO 8601 time that is already in conference time (the model sends it so). */
export function printDateTime(iso: string | null | undefined): string | null {
  if (!iso) return null;
  const m = /^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/.exec(iso);
  if (!m) return iso;
  return `${m[3]}/${m[2]}/${m[1]}${m[4] ? ` ${m[4]}:${m[5]}` : ''}`;
}

export const printDate = (iso: string | null | undefined): string | null => printDateTime(iso)?.slice(0, 10) ?? null;

/** "A. TITLE" as the paper prints it. */
export function sectionHeading(block: Pick<SectionTitleBlock, 'letter' | 'title'>): string {
  const letter = block.letter ?? '';
  const title = block.title ?? '';
  if (letter === '') return title;
  return title === '' ? `${letter}.` : `${letter}. ${title}`;
}
