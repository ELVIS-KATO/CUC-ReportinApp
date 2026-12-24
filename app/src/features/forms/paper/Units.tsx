import { Image } from 'expo-image';
import { useMemo, type ReactNode } from 'react';
import { StyleSheet, Text, View, type TextStyle, type ViewStyle } from 'react-native';

import { Fonts, Paper } from '../../../constants/theme';
import { fontSizes, headerColumns, mmToPx, narrativeRuledLines, placeRow, printDateTime, sectionHeading, type PaperUnit } from './layout';
import { footerLine, metaLines, type PaperT } from './text';
import type { PaperColumn, PaperModel } from './types';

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

const ink: TextStyle = { color: Paper.ink, fontFamily: Fonts.body };

/** Styles that depend on the form's font size, made once per paper. */
function makeStyles(fs: PaperCtx['fs'], fontPt: number) {
  const rule = 1;
  return StyleSheet.create({
    text: { ...ink, fontSize: fs.base, lineHeight: fs.base * 1.3 },
    bold: { ...ink, fontFamily: Fonts.bodyBold, fontSize: fs.base, lineHeight: fs.base * 1.3 },
    small: { ...ink, color: Paper.muted, fontSize: fs.small, lineHeight: fs.small * 1.25 },
    head: { flexDirection: 'row', alignItems: 'center', gap: 8, borderBottomWidth: 2, borderBottomColor: Paper.letterRule, paddingBottom: 4, marginBottom: 6 },
    logo: { width: mmToPx(14), height: mmToPx(14) },
    heads: { flex: 1, alignItems: 'center' },
    conf: { ...ink, fontFamily: Fonts.bodyBold, fontSize: fs.base, textTransform: 'uppercase', letterSpacing: 0.5 },
    h1: { ...ink, fontFamily: Fonts.bodyBold, fontSize: fs.title, lineHeight: fs.title * 1.25, textAlign: 'center', textTransform: 'uppercase', marginTop: 3 },
    subtitle: { ...ink, fontFamily: Fonts.bodyBold, fontSize: fs.base, textAlign: 'center', marginBottom: 3 },
    tbRow: { flexDirection: 'row', flexWrap: 'wrap', marginVertical: 3 },
    tbItem: { width: '33.333%', flexDirection: 'row', alignItems: 'flex-end', paddingRight: 4, paddingVertical: 1 },
    dots: { flex: 1, minWidth: 40, height: fs.base * 1.1, borderBottomWidth: rule, borderStyle: 'dotted', borderColor: Paper.dots },
    meta: { marginTop: 2, marginBottom: 6 },
    h2: { ...ink, fontFamily: Fonts.bodyBold, fontSize: fs.section, lineHeight: fs.section * 1.3, textTransform: 'uppercase', marginTop: 9 },
    h2caption: { ...ink, fontFamily: Fonts.bodyBold, fontSize: fs.section, borderBottomWidth: 1, borderBottomColor: Paper.grid, marginTop: 9, paddingBottom: 1 },
    h3: { ...ink, fontFamily: Fonts.bodyBold, fontSize: fs.base, marginTop: 7 },
    office: { ...ink, fontFamily: Fonts.body, color: Paper.muted, fontSize: fs.small, textTransform: 'none' },
    instructions: { ...ink, fontStyle: 'italic', fontSize: fs.base, marginTop: 1 },
    gridRow: { flexDirection: 'row', borderTopWidth: rule, borderLeftWidth: rule, borderColor: Paper.grid },
    gridCell: { borderRightWidth: rule, borderColor: Paper.grid, paddingHorizontal: 3, paddingVertical: 2, justifyContent: 'flex-start' },
    closing: { borderBottomWidth: rule },
    th: { backgroundColor: Paper.cellHead, justifyContent: 'center' },
    thText: { ...ink, fontFamily: Fonts.bodyBold, fontSize: fs.base, lineHeight: fs.base * 1.3, textAlign: 'center' },
    cellDotted: { height: mmToPx(fontPt * 0.55) - 4, borderBottomWidth: rule, borderStyle: 'dotted', borderColor: Paper.dots },
    lineRow: { flexDirection: 'row', alignItems: 'flex-end', paddingVertical: 2, paddingRight: 4 },
    lineLabel: { width: '55%' },
    lineValue: { flex: 1, borderBottomWidth: rule, borderStyle: 'dotted', borderColor: Paper.dots, minHeight: fs.base * 1.3 },
    ruled: { height: mmToPx(fontPt * 0.6), borderBottomWidth: rule, borderStyle: 'dotted', borderColor: Paper.dots },
    signRow: { flexDirection: 'row', alignItems: 'flex-end', paddingVertical: 4 },
    footer: { position: 'absolute', left: 0, right: 0 },
  });
}
type Styles = ReturnType<typeof makeStyles>;

export function usePaperStyles(ctx: Pick<PaperCtx, 'fs' | 'fontPt'>): Styles {
  return useMemo(() => makeStyles(ctx.fs, ctx.fontPt), [ctx.fs, ctx.fontPt]);
}

function Dots({ s, width }: { s: Styles; width?: number }) {
  return <View style={[s.dots, width ? { flex: 0, width } : null]} />;
}

function alignStyle(column: PaperColumn | undefined): TextStyle {
  return { textAlign: column?.align ?? 'left' };
}

/** One unit of the paper. `closing` closes a table with its bottom rule when nothing of that table follows on the page. */
export function UnitView({ unit, ctx, s, closing = false }: { unit: PaperUnit; ctx: PaperCtx; s: Styles; closing?: boolean }): ReactNode {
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
            <View style={s.tbRow}>
              {paper.title_block.map((it, i) => (
                <View key={i} style={s.tbItem}>
                  <Text style={s.bold}>{it.label}: </Text>
                  {it.value !== null && it.value !== '' ? <Text style={[s.text, { flexShrink: 1 }]}>{it.value}</Text> : <Dots s={s} />}
                </View>
              ))}
            </View>
          ) : null}
          <View style={s.meta}>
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
      const cols = headerColumns(unit.table.columns, unit.table.header_rows);
      return (
        <View style={s.gridRow}>
          {cols.map((c, i) => (
            <View key={i} style={[s.gridCell, s.th, { width: `${c.percent}%`, padding: 0, paddingHorizontal: 0, paddingVertical: 0 }]}>
              {c.children.length === 0 ? (
                <View style={{ flex: 1, justifyContent: 'center', paddingHorizontal: 3, paddingVertical: 2 }}>
                  <Text style={s.thText}>{c.text}</Text>
                </View>
              ) : (
                <>
                  <View style={{ borderBottomWidth: 1, borderColor: Paper.grid, paddingHorizontal: 3, paddingVertical: 2 }}>
                    <Text style={s.thText}>{c.text}</Text>
                  </View>
                  <View style={{ flexDirection: 'row', flex: 1 }}>
                    {c.children.map((k, j) => (
                      <View
                        key={j}
                        style={[{ width: `${(k.percent / c.percent) * 100}%`, paddingHorizontal: 3, paddingVertical: 2, justifyContent: 'center' }, j < c.children.length - 1 ? { borderRightWidth: 1, borderColor: Paper.grid } : null]}
                      >
                        <Text style={s.thText}>{k.text}</Text>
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
      const placed = placeRow(cells, unit.table.columns);
      const totals = unit.kind === 'table_totals';
      return (
        <View style={[s.gridRow, closing ? s.closing : null]}>
          {placed.map((p, i) => {
            const col = unit.table.columns[p.start];
            const kind = p.cell.kind;
            const bg: ViewStyle | null = kind === 'heading' ? { backgroundColor: Paper.cellHeading } : kind === 'calc' ? { backgroundColor: Paper.cellCalc } : null;
            return (
              <View key={i} style={[s.gridCell, bg, { width: `${p.percent}%` }]}>
                {kind === 'dotted' ? (
                  <View style={s.cellDotted} />
                ) : (
                  <Text style={[totals || kind === 'heading' ? s.bold : s.text, kind === 'heading' ? { textAlign: 'left' } : alignStyle(col)]}>{p.cell.text ?? ''}</Text>
                )}
              </View>
            );
          })}
        </View>
      );
    }

    case 'line': {
      const { item } = unit;
      if (item.heading) {
        return <Text style={[s.bold, { paddingTop: 5 }]}>{item.no ? `${item.no}. ` : ''}{item.label}</Text>;
      }
      return (
        <View style={s.lineRow}>
          <Text style={[s.text, s.lineLabel]}>{item.no ? `${item.no}. ` : ''}{item.label}{item.label !== '' ? ':' : ''}</Text>
          <View style={s.lineValue}>{item.value !== null && item.value !== '' ? <Text style={s.text}>{item.value}</Text> : null}</View>
        </View>
      );
    }

    case 'narrative': {
      const b = unit.block;
      const chars = Math.max(30, Math.floor(ctx.width / (ctx.fs.base * 0.5)));
      const ruled = narrativeRuledLines(b, chars);
      return (
        <View style={{ marginVertical: 3 }}>
          <Text style={s.bold}>{b.label}</Text>
          {b.text ? <Text style={[s.text, { marginVertical: 2 }]}>{b.text}</Text> : null}
          {Array.from({ length: ruled }, (_, i) => <View key={i} style={s.ruled} />)}
        </View>
      );
    }

    case 'note':
      return <Text style={[s.text, { marginVertical: 3 }]}>{unit.text}</Text>;

    case 'sign_off':
      return (
        <View style={{ marginVertical: 6 }}>
          {unit.block.entries.map((e, i) => (
            <View key={i} style={s.signRow}>
              <Text style={[s.bold, { width: '34%' }]}>{e.label}</Text>
              <View style={{ width: '38%', flexDirection: 'row', alignItems: 'flex-end', paddingRight: 6 }}>
                <Text style={s.text}>{t('paper.name')}: </Text>
                {e.name ? <Text style={[s.text, { flexShrink: 1 }]}>{e.name} <Text style={s.small}>({t('paper.confirmed')})</Text></Text> : <Dots s={s} />}
              </View>
              <View style={{ width: '28%', flexDirection: 'row', alignItems: 'flex-end' }}>
                <Text style={s.text}>{t('paper.date')}: </Text>
                {e.at ? <Text style={s.text}>{printDateTime(e.at)}</Text> : <Dots s={s} />}
              </View>
            </View>
          ))}
        </View>
      );

    case 'warnings':
      return (
        <View style={{ marginTop: 8 }}>
          <Text style={[s.bold, { fontSize: ctx.fs.small }]}>{t('paper.warnings')}</Text>
          {unit.warnings.map((w) => (
            <Text key={w.id} style={s.small}>• {w.message}{w.note ? ` — ${w.note}` : ''}</Text>
          ))}
        </View>
      );
  }
}

/** The footer of every page: the configured wording, reference, version, verify link and the Edited badge (D50). Never "late". */
export function PaperFooter({ ctx, s, bottom, left, right }: { ctx: PaperCtx; s: Styles; bottom: number; left: number; right: number }) {
  const edited = ctx.paper.footer.edited;
  return (
    <View style={[s.footer, { bottom, left, right }]}>
      <Text style={s.small}>
        {footerLine(ctx.paper, ctx.t, ctx.origin)}
        {edited ? <Text style={{ fontFamily: Fonts.bodyBold }}>{'  '}[{ctx.t('paper.edited_badge')}]</Text> : null}
      </Text>
    </View>
  );
}
