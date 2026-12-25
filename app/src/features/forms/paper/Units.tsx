import { Image } from 'expo-image';
import { useMemo, type ReactNode } from 'react';
import { Platform, StyleSheet, Text, View, type StyleProp, type TextStyle, type ViewStyle } from 'react-native';
import { SvgXml } from 'react-native-svg';

import { Fonts, Paper } from '../../../constants/theme';
import { TITLE_DOTS_EM, titleBlockRows, CELL_PAD_Y, CELL_WRAP_PAD_PX, LINE_ROW_PAD_Y, LINES_BOTTOM_PX, wholeText, LINES_TOP_PX, TABLE_BOTTOM_PX, collapse, firstRowTop, headerTop, signOffCellPx, wrapLike, wrapRuns, LETTER_SPACING_EM, LINE_HEIGHT, blockMetrics, dottedCellPx, spacingEm, crispQr, fontSizes, headerColumns, mmToPx, narrativeCharsPerLine, narrativeRuledLines, placeRow, qrSize, fitColumnPercents, printDateTime, sectionHeading, tableFontPt, type PaperUnit } from './layout';
import { footerLine, metaLines, type PaperT } from './text';
import type { BlockSize, PaperColumn, PaperModel, PaperTick, TableBlock } from './types';

const DEFAULT_LOGO = require('../../../../assets/brand/sda-logo.png');

/** Everything a unit needs to draw itself: sizes from the form's font, the print language and the content width. */
export type PaperCtx = {
  paper: PaperModel;
  t: PaperT;
  level: (level: 'zone' | 'station' | 'district' | 'church') => string;
  origin: string;
  width: number;
  fs: ReturnType<typeof fontSizes>;
  fontPt: number;
};

const sharesCache = new WeakMap<object, { width: number; font: number; shares: number[] }>();
/** Column shares of a table with a floor per column (fitColumnPercents), kept per table. */
function tableShares(table: TableBlock, ctx: PaperCtx): number[] {
  const font = fontSizes(tableFontPt(table, ctx.fontPt)).base;
  const hit = sharesCache.get(table);
  if (hit && hit.width === ctx.width && hit.font === font) return hit.shares;
  const shares = fitColumnPercents(table, ctx.width, font);
  sharesCache.set(table, { width: ctx.width, font, shares });
  return shares;
}

const sizedStyleCache = new Map<string, Styles>();
/** The block a unit belongs to, for its own size (8.3a, "Phase 4 round 3"): none for the letterhead and the warnings. */
function unitSize(unit: PaperUnit): BlockSize | undefined {
  switch (unit.kind) {
    case 'section_title': return unit.block;
    case 'table_header':
    case 'table_row':
    case 'table_totals': return unit.table;
    case 'line':
    case 'note': return unit.size;
    case 'narrative':
    case 'ruled_line':
    case 'sign_off': return unit.block;
    default: return undefined;
  }
}

/** The styles a unit draws with: its block's own `font_pt` and line pitch (a table's, a fitted church sheet's), else the page's. */
function unitStyles(unit: PaperUnit, ctx: PaperCtx, s: Styles): Styles {
  const own = unitSize(unit);
  if (!own) return s;
  const { pt, ratio } = blockMetrics(own, ctx.fontPt);
  if (pt === ctx.fontPt && ratio === LINE_HEIGHT) return s;
  const key = `${pt}|${ratio.toFixed(3)}`;
  let hit = sizedStyleCache.get(key);
  if (!hit) {
    hit = makeStyles(fontSizes(pt), pt, ratio);
    sizedStyleCache.set(key, hit);
  }
  return hit;
}

const ink: TextStyle = { color: Paper.ink, fontFamily: Fonts.body };

/** Styles that depend on the form's font size, made once per paper. */
function makeStyles(fs: PaperCtx['fs'], fontPt: number, lh: number = LINE_HEIGHT) {
  const rule = 1;
  // Inter is narrower than the PDF's DejaVu Sans: spacing to match its wrapping (layout.ts).
  const reg = (size: number): TextStyle => ({ ...ink, fontSize: size, lineHeight: size * lh, letterSpacing: size * LETTER_SPACING_EM.regular });
  const bld = (size: number): TextStyle => ({ ...ink, fontFamily: Fonts.bodyBold, fontSize: size, lineHeight: size * lh, letterSpacing: size * LETTER_SPACING_EM.bold });
  return StyleSheet.create({
    text: reg(fs.base),
    bold: bld(fs.base),
    small: { ...reg(fs.small), color: Paper.muted },
    smallBold: bld(fs.small),
    head: { flexDirection: 'row', alignItems: 'center', gap: 8, borderBottomWidth: 2, borderBottomColor: Paper.letterRule, paddingBottom: 4, marginBottom: 6 },
    logo: { width: mmToPx(14), height: mmToPx(14) },
    heads: { flex: 1, alignItems: 'center' },
    conf: { ...bld(fs.base), textTransform: 'uppercase', letterSpacing: 0.5 },
    h1: { ...bld(fs.title), textAlign: 'center', textTransform: 'uppercase', marginTop: 2, marginBottom: 1 },
    subtitle: { ...bld(fs.base), textAlign: 'center', marginBottom: 3 },
    tbTable: { marginBottom: 4 },
    tbRow: { flexDirection: 'row' },
    tbItem: { flexDirection: 'row', alignItems: 'flex-end', paddingRight: 4, paddingVertical: 1 },
    dots: { flex: 1, minWidth: 40, height: fs.base * 1.1, borderBottomWidth: rule, borderStyle: 'dotted', borderColor: Paper.dots },
    meta: { marginBottom: 6 },
    h2: { ...bld(fs.section), textTransform: 'uppercase', marginTop: 9, marginBottom: 3 },
    h2caption: { ...bld(fs.section), textTransform: 'uppercase', borderBottomWidth: 1, borderBottomColor: Paper.grid, marginTop: 9, marginBottom: 3, paddingBottom: 1 },
    h3: { ...bld(fs.base), marginTop: 7, marginBottom: 2 },
    office: { ...reg(fs.small), color: Paper.muted, textTransform: 'none' },
    instructions: { ...reg(fs.base), fontStyle: 'italic', marginBottom: 3 },
    gridRow: { flexDirection: 'row', borderTopWidth: rule, borderLeftWidth: rule, borderColor: Paper.grid },
    gridCell: { borderRightWidth: rule, borderColor: Paper.grid, paddingHorizontal: 3, paddingVertical: CELL_PAD_Y, justifyContent: 'flex-start' },
    closing: { borderBottomWidth: rule },
    th: { backgroundColor: Paper.cellHead, justifyContent: 'center' },
    thText: { ...bld(fs.base), textAlign: 'center' },
    // An empty row of a table is blank on the PDF (td.dotted has a height and no rule): only the height is kept.
    cellDotted: { height: dottedCellPx(fontPt) },
    lineRow: { flexDirection: 'row', alignItems: 'flex-end', paddingVertical: LINE_ROW_PAD_Y, paddingRight: 4 },
    lineLabel: { width: '55%' },
    lineValue: { flex: 1, borderBottomWidth: rule, borderStyle: 'dotted', borderColor: Paper.dots, minHeight: fs.base * lh },
    // A filled value's rule is 0.4 pt #999 on the PDF (.val). Only the colour differs: the layout width stays the 1 px of an empty row at any device pixel ratio (R5-4), so the row height does not depend on how the browser snaps a thin border.
    lineValueFilled: { borderColor: '#999999' },
    ruled: { height: mmToPx(Math.round(fontPt * 6) / 10), borderBottomWidth: rule, borderStyle: 'dotted', borderColor: Paper.dots },
    signRow: { flexDirection: 'row', alignItems: 'flex-end', paddingTop: 4, paddingBottom: 2 },
    footer: { position: 'absolute', left: 0, right: 0, flexDirection: 'row', alignItems: 'flex-end', gap: 8 },
    tickRow: { flexDirection: 'row', flexWrap: 'wrap', columnGap: 10, rowGap: 2 },
    tick: { flexDirection: 'row', alignItems: 'center', gap: 4 },
    box: { width: fs.base * 0.85, height: fs.base * 0.85, borderWidth: 1, borderColor: Paper.ink, alignItems: 'center', justifyContent: 'center' },
    boxMark: { fontFamily: Fonts.bodyBold, fontSize: fs.base * 0.8, lineHeight: fs.base * 0.85, color: Paper.ink, textAlign: 'center' },
  });
}
type Styles = ReturnType<typeof makeStyles>;

export function usePaperStyles(ctx: Pick<PaperCtx, 'fs' | 'fontPt'>): Styles {
  return useMemo(() => makeStyles(ctx.fs, ctx.fontPt), [ctx.fs, ctx.fontPt]);
}

function Dots({ s, width }: { s: Styles; width?: number }) {
  return <View style={[s.dots, width ? { flex: 0, width } : null]} />;
}

/** A checkbox group as the paper has it: every option with its own box, ticked or empty (D9). */
function Ticks({ ticks, s, t, bold = false }: { ticks: PaperTick[]; s: Styles; t: PaperT; bold?: boolean }) {
  return (
    <View style={s.tickRow}>
      {ticks.map((tk, i) => (
        <View key={i} style={s.tick} accessibilityLabel={`${tk.label}: ${t(tk.ticked ? 'paper.ticked' : 'paper.not_ticked')}`}>
          <View style={s.box}>{tk.ticked ? <Text style={s.boxMark}>✓</Text> : null}</View>
          <Text style={bold ? s.bold : s.text}>{tk.label}</Text>
        </View>
      ))}
    </View>
  );
}

/** A text style with the letter spacing that gives this very text the width the PDF's DejaVu Sans gives it (layout.ts `spacingEm`). */
function spaced(style: TextStyle, text: string | null | undefined, bold = false): StyleProp<TextStyle> {
  const size = StyleSheet.flatten(style)?.fontSize ?? 0;
  return [style, { letterSpacing: size * spacingEm(text, bold) }];
}

/** A cell's text broken where the PDF breaks it, for a cell `percent` of the table wide; drawn with no wrapping of its own. */
function cellText(text: string | null | undefined, percent: number, ctx: PaperCtx, fontPx: number, bold: boolean): string {
  // The table is its width less the 1 px rule at its left edge.
  return wrapLike(text ?? '', ((ctx.width - 1) * percent) / 100 - CELL_WRAP_PAD_PX, fontPx, bold);
}
const NO_WRAP: TextStyle = Platform.OS === 'web' ? ({ whiteSpace: 'pre' } as TextStyle) : {};

/**
 * A text the paper cuts inside words. On the web the visible pieces are hidden from assistive technology and from selection, and
 * a visually hidden (clipped, not display:none) copy of the whole text takes their place, so find-in-page and copy get whole
 * words ('Previous', 'Quarter'), as a reader of the paper expects (R4-5). On native the label carries the whole text.
 */
function PreBroken({ text, broken, style }: { text: string | null | undefined; broken: string; style: StyleProp<TextStyle> }) {
  const whole = wholeText(text, broken);
  if (Platform.OS !== 'web' || !whole.accessibilityLabel) return <Text style={style} {...whole}>{broken}</Text>;
  return (
    <Text style={style}>
      <Text aria-hidden style={HIDDEN_PIECES}>{broken}</Text>
      <Text style={VISUALLY_HIDDEN}>{whole.accessibilityLabel}</Text>
    </Text>
  );
}
const HIDDEN_PIECES = (Platform.OS === 'web' ? { userSelect: 'none' } : {}) as TextStyle;
const VISUALLY_HIDDEN = (Platform.OS === 'web'
  ? { position: 'absolute', width: 1, height: 1, margin: -1, padding: 0, borderWidth: 0, overflow: 'hidden', clip: 'rect(0, 0, 0, 0)', whiteSpace: 'nowrap' }
  : {}) as TextStyle;

function alignStyle(column: PaperColumn | undefined): TextStyle {
  return { textAlign: column?.align ?? 'left' };
}

/** One unit of the paper. `closing` closes a table with its bottom rule when nothing of that table follows on the page. */
export function UnitView({ unit, ctx, s: base, closing = false, pageTop = false, afterTitle = false }: { unit: PaperUnit; ctx: PaperCtx; s: Styles; closing?: boolean; pageTop?: boolean; afterTitle?: boolean }): ReactNode {
  const s = unitStyles(unit, ctx, base);
  const { paper, t } = ctx;
  switch (unit.kind) {
    case 'page_break':
      return null;

    case 'head': {
      const lh = paper.letterhead;
      const lines = metaLines(paper, t, ctx.level);
      return (
        <View>
          <View style={s.head}>
            <Image source={lh.logo_url ? { uri: lh.logo_url } : DEFAULT_LOGO} style={s.logo} contentFit="contain" accessibilityLabel={lh.conference} />
            <View style={s.heads}>
              <Text style={s.conf}>{lh.conference}</Text>
              {lh.lines.map((l, i) => <Text key={i} style={[s.small, { textAlign: 'center' }]}>{l}</Text>)}
            </View>
            <View style={s.logo} />
          </View>
          <Text style={s.h1} accessibilityRole="header">{paper.title}</Text>
          {paper.subtitle ? <Text style={s.subtitle}>{paper.subtitle}</Text> : null}
          {paper.title_block.length > 0 ? (
            <View style={[s.tbTable, { marginTop: collapse(3, paper.subtitle ? 3 : 1) }]}>
              {titleBlockRows(paper.title_block, ctx.fs.base).map((row, r) => (
                <View key={r} style={s.tbRow}>
                  {row.map(({ item, percent }, i) => (
                    <View key={i} style={[s.tbItem, { width: `${percent}%` }]}>
                      {item.value !== null && item.value !== '' ? (
                        // The label and the value flow as one text, as in the PDF's table cell: a value that does not fit goes to the next line whole.
                        <Text style={[s.text, { flexShrink: 1 }]}>
                          <Text style={[s.bold, spaced(s.bold, `${item.label}:`, true)]}>{item.label}:</Text>
                          <Text style={spaced(s.text, ` ${item.value}`)}> {item.value}</Text>
                        </Text>
                      ) : (
                        <>
                          <Text style={[spaced(s.bold, `${item.label}: `, true), NO_WRAP]}>{item.label}: </Text>
                          <Dots s={s} width={TITLE_DOTS_EM * ctx.fs.base} />
                        </>
                      )}
                    </View>
                  ))}
                </View>
              ))}
            </View>
          ) : null}
          <View style={[s.meta, { marginTop: paper.title_block.length > 0 ? 0 : collapse(2, paper.subtitle ? 3 : 1) }]}>
            {lines.map((line, i) => (
              <Text key={i} style={s.small}>
                {line.map((part, j) => (
                  <Text key={j}>
                    {part.label !== '' ? <Text style={{ fontFamily: Fonts.bodyBold }}>{part.label}: </Text> : null}
                    {part.value}
                    {j < line.length - 1 ? '  ·  ' : ''}
                  </Text>
                ))}
              </Text>
            ))}
          </View>
        </View>
      );
    }

    case 'section_title': {
      const b = unit.block;
      const heading = sectionHeading(b);
      const office = b.review_panel && paper.letterhead.office_use_label ? paper.letterhead.office_use_label : null;
      return (
        <View>
          {heading !== '' ? (
            <Text style={b.caption ? s.h2caption : b.block ? s.h3 : s.h2} accessibilityRole="header">
              {heading}
              {office ? <Text style={s.office}>{'  '}{office}</Text> : null}
            </Text>
          ) : null}
          {b.instructions ? <Text style={s.instructions}>{b.instructions}</Text> : null}
        </View>
      );
    }

    case 'table_header': {
      const cols = headerColumns(unit.table.columns, unit.table.header_rows, tableShares(unit.table, ctx));
      const thPx = StyleSheet.flatten(s.thText)?.fontSize ?? 0;
      return (
        <View style={[s.gridRow, { marginTop: headerTop(pageTop, afterTitle) }]} {...({ dataSet: { paperHeaderRow: '1' } } as object)}>
          {cols.map((c, i) => (
            <View key={i} style={[s.gridCell, s.th, { width: `${c.percent}%`, padding: 0, paddingHorizontal: 0, paddingVertical: 0 }]}>
              {c.children.length === 0 ? (
                <View style={{ flex: 1, justifyContent: 'center', paddingHorizontal: 3, paddingVertical: CELL_PAD_Y }}>
                  <PreBroken text={c.text} broken={cellText(c.text, c.percent, ctx, thPx, true)} style={[spaced(s.thText, c.text, true), NO_WRAP]} />
                </View>
              ) : (
                <>
                  <View style={{ borderBottomWidth: 1, borderColor: Paper.grid, paddingHorizontal: 3, paddingVertical: CELL_PAD_Y }}>
                    <PreBroken text={c.text} broken={cellText(c.text, c.percent, ctx, thPx, true)} style={[spaced(s.thText, c.text, true), NO_WRAP]} />
                  </View>
                  <View style={{ flexDirection: 'row', flex: 1 }}>
                    {c.children.map((k, j) => (
                      <View
                        key={j}
                        style={[{ width: `${(k.percent / c.percent) * 100}%`, paddingHorizontal: 3, paddingVertical: CELL_PAD_Y, justifyContent: 'center' }, j < c.children.length - 1 ? { borderRightWidth: 1, borderColor: Paper.grid } : null]}
                      >
                        <PreBroken text={k.text} broken={cellText(k.text, k.percent, ctx, thPx, true)} style={[spaced(s.thText, k.text, true), NO_WRAP]} />
                      </View>
                    ))}
                  </View>
                </>
              )}
            </View>
          ))}
        </View>
      );
    }

    case 'table_row':
    case 'table_totals': {
      const cells = unit.kind === 'table_row' ? unit.row.cells : unit.cells;
      const placed = placeRow(cells, unit.table.columns, tableShares(unit.table, ctx));
      const totals = unit.kind === 'table_totals';
      const outer: ViewStyle = { marginTop: firstRowTop(unit.first, afterTitle), marginBottom: unit.last ? TABLE_BOTTOM_PX : 0 };
      return (
        <View style={outer}>
          <View style={[s.gridRow, closing ? s.closing : null]} {...({ dataSet: { paperRow: '1' } } as object)}>
            {placed.map((p, i) => {
              const col = unit.table.columns[p.start];
              const kind = p.cell.kind;
              const bg: ViewStyle | null = kind === 'heading' ? { backgroundColor: Paper.cellHeading } : kind === 'calc' ? { backgroundColor: Paper.cellCalc } : null;
              return (
                <View key={i} style={[s.gridCell, bg, { width: `${p.percent}%` }]}>
                  {kind === 'dotted' ? (
                    <View style={s.cellDotted} />
                  ) : p.cell.ticks && p.cell.ticks.length > 0 ? (
                    <Ticks ticks={p.cell.ticks} s={s} t={t} />
                  ) : (
                    <PreBroken text={p.cell.text} broken={cellText(p.cell.text, p.percent, ctx, StyleSheet.flatten(s.text)?.fontSize ?? 0, totals || kind === 'heading')} style={[spaced(totals || kind === 'heading' ? s.bold : s.text, p.cell.text, totals || kind === 'heading'), NO_WRAP, kind === 'heading' ? { textAlign: 'left' } : alignStyle(col)]} />
                  )}
                </View>
              );
            })}
          </View>
        </View>
      );
    }

    case 'line': {
      const { item } = unit;
      if (item.heading) {
        return <Text style={[s.bold, { paddingTop: 5, marginTop: unit.first ? LINES_TOP_PX : 0, marginBottom: unit.last ? LINES_BOTTOM_PX : 0 }]}>{item.no ? `${item.no}. ` : ''}{item.label}</Text>;
      }
            return (
        <View style={[s.lineRow, { marginTop: unit.first ? LINES_TOP_PX : 0, marginBottom: unit.last ? LINES_BOTTOM_PX : 0 }]}>
          <Text style={[s.text, s.lineLabel]}>{item.no ? `${item.no}. ` : ''}{item.label}{item.label !== '' ? ':' : ''}</Text>
          <View style={[s.lineValue, item.value !== null && item.value !== '' ? s.lineValueFilled : null]}>
            {item.ticks && item.ticks.length > 0 ? <Ticks ticks={item.ticks} s={s} t={t} /> : item.value !== null && item.value !== '' ? <Text style={s.text}>{item.value}</Text> : null}
          </View>
        </View>
      );
    }

    case 'narrative': {
      const b = unit.block;
      const split = unit.ruled !== undefined;
      const ruled = split ? unit.ruled ?? 0 : narrativeRuledLines(b, narrativeCharsPerLine(ctx.width, blockMetrics(b, ctx.fontPt).pt));
      return (
        <View style={{ marginTop: 3, marginBottom: split && ruled > 0 ? 0 : 6 }}>
          <Text style={spaced(s.bold, b.label, true)}>{b.label}</Text>
          {b.text ? <Text style={[spaced(s.text, b.text), { marginVertical: 2 }]}>{b.text}</Text> : null}
          {split ? null : Array.from({ length: ruled }, (_, i) => <View key={i} style={s.ruled} />)}
        </View>
      );
    }

    case 'ruled_line':
      return <View style={[s.ruled, { marginBottom: unit.last ? 6 : 0 }]} />;

    case 'note':
      // The form's own instructions read in italics under the title block; its footnote closes the report.
      return <Text style={[s.text, { marginTop: 3, marginBottom: 5 }, unit.role === 'instructions' ? { fontStyle: 'italic' } : null]}>{unit.text}</Text>;

    case 'sign_off': {
      const small = StyleSheet.flatten(s.small)?.fontSize ?? 0;
      const base = StyleSheet.flatten(s.text)?.fontSize ?? 0;
      return (
        <View style={{ marginTop: 6, marginBottom: 8 }}>
          {unit.block.entries.map((e, i) => {
            const label = wrapLike(e.label, signOffCellPx(ctx.width, 0.34), base, true);
            const dateText = e.at ? `${t('paper.date')}: ${printDateTime(e.at)}` : '';
            const date = wrapLike(dateText, signOffCellPx(ctx.width, 0.28), base);
            const nameText = e.name ? `${t('paper.name')}: ${e.name}` : '';
            const note = `(${t('paper.confirmed')})`;
            // The name and its smaller note break as the PDF breaks them (SheetFit::linesOfRuns), line by line.
            const nameLines = e.name ? wrapRuns([{ text: nameText, px: base }, { text: ` ${note}`, px: small }], signOffCellPx(ctx.width, 0.38), false) : [];
            return (
              <View key={i} style={s.signRow}>
                <PreBroken text={e.label} broken={label} style={[spaced(s.bold, e.label, true), NO_WRAP, { width: '34%', paddingRight: 6 }]} />
                <View style={{ width: '38%', paddingRight: 6 }}>
                  {e.name ? (
                    <Text style={[spaced(s.text, nameText), NO_WRAP]} accessibilityLabel={Platform.OS === 'web' ? undefined : `${nameText} ${note}`}>
                      <Text aria-hidden={Platform.OS === 'web' ? true : undefined} style={HIDDEN_PIECES}>
                        {nameLines.map((line, k) => (
                          <Text key={k}>
                            {k > 0 ? '\n' : ''}
                            {line.map((r, j) => (r.px === small && small !== base ? <Text key={j} style={spaced(s.small, note)}>{r.text}</Text> : <Text key={j}>{r.text}</Text>))}
                          </Text>
                        ))}
                      </Text>
                      {Platform.OS === 'web' ? <Text style={VISUALLY_HIDDEN}>{`${nameText} ${note}`}</Text> : null}
                    </Text>
                  ) : (
                    <View style={{ flexDirection: 'row', alignItems: 'flex-end' }}>
                      <Text style={[s.text, { flexShrink: 0 }]}>{t('paper.name')}: </Text>
                      <Dots s={s} />
                    </View>
                  )}
                </View>
                <View style={{ width: '28%' }}>
                  {e.at ? (
                    <PreBroken text={dateText} broken={date} style={[spaced(s.text, dateText), NO_WRAP]} />
                  ) : (
                    <View style={{ flexDirection: 'row', alignItems: 'flex-end' }}>
                      <Text style={[s.text, { flexShrink: 0 }]}>{t('paper.date')}: </Text>
                      <Dots s={s} />
                    </View>
                  )}
                </View>
              </View>
            );
          })}
        </View>
      );
    }

    case 'warnings_title':
      // The PDF's `.warn` block: the bold heading, 8 px above it.
      return <Text style={[s.smallBold, { marginTop: 8 }]}>{t('paper.warnings')}</Text>;

    case 'warning':
      return (
        <Text style={s.small}>
          • {unit.warning.message}
          {unit.warning.note ? <Text>{' — '}<Text style={{ fontStyle: 'italic' }}>{unit.warning.note}</Text></Text> : null}
        </Text>
      );
  }
}

/**
 * The footer of every page: the configured wording, reference, version, verify link and the Edited badge (D50),
 * and the verify QR code at the left like the PDF (D86; drawn from the server's SVG, left out when the model has none). Never "late".
 */
export function PaperFooter({ ctx, s, bottom, left, right }: { ctx: PaperCtx; s: Styles; bottom: number; left: number; right: number }) {
  const edited = ctx.paper.footer.edited;
  const qr = ctx.paper.qr;
  const size = qr ? qrSize() : 0;
  return (
    <View style={[s.footer, { bottom, left, right }]}>
      {qr && size > 0 ? (
        <View accessibilityRole="image" accessibilityLabel={ctx.t('paper.qr_label', { url: qr.url })} style={{ width: size, height: size, backgroundColor: Paper.bg, flexShrink: 0 }}>
          <SvgXml xml={crispQr(qr.svg)} width={size} height={size} />
        </View>
      ) : null}
      <Text style={[s.small, { flex: 1 }]}>
        {footerLine(ctx.paper, ctx.t, ctx.origin)}
        {edited ? <Text style={{ fontFamily: Fonts.bodyBold }}>{'  '}[{ctx.t('paper.edited_badge')}]</Text> : null}
      </Text>
    </View>
  );
}
