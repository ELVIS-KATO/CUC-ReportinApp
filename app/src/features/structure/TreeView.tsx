import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts } from '../../constants/theme';
import { useTerms } from '../../i18n/useTerms';
import { useTheme } from '../../lib/theme';
import { EmptyState } from '../../ui/states';
import { Tag } from '../settings/parts';
import { pathTo, sameRef, type NodeRef, type TreeRow } from './model';
import type { StructureTree } from './api';

function Row({ row, selected, onSelect, onToggle, drill }: { row: TreeRow; selected: boolean; onSelect: () => void; onToggle?: () => void; drill?: boolean }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const terms = useTerms();
  const level = row.ref.kind === 'zone' ? terms.level(row.station ? 'station' : 'zone') : terms.level(row.ref.kind);
  const sub = row.typeKey ? terms.typeName(row.ref.kind === 'district' ? 'district' : 'church', row.typeKey, row.sub) : row.sub;
  const label = `${row.name}, ${level}${row.retired ? `, ${t('structure.retired')}` : ''}${row.retiresOn ? `, ${t('structure.retires_on', { date: row.retiresOn })}` : ''}`;
  return (
    <View style={[styles.row, { paddingLeft: 8 + row.depth * 20, backgroundColor: selected ? theme.hover : 'transparent', borderColor: theme.border }]}>
      {!drill ? (
        row.childCount > 0 ? (
          <Pressable
            onPress={onToggle}
            accessibilityRole="button"
            accessibilityLabel={t(row.expanded ? 'structure.collapse' : 'structure.expand', { name: row.name })}
            accessibilityState={{ expanded: row.expanded }}
            style={styles.chevron}
          >
            <Text style={{ color: theme.textSoft, fontSize: FontSize.base }}>{row.expanded ? '▾' : '▸'}</Text>
          </Pressable>
        ) : <View style={styles.chevron} />
      ) : null}
      <Pressable onPress={onSelect} accessibilityRole="button" accessibilityLabel={label} accessibilityState={{ selected }} style={styles.main}>
        <Text style={[styles.name, { color: row.retired ? theme.textSoft : theme.text }, row.retired && styles.struck]} numberOfLines={2}>{row.name}</Text>
        <Text style={[styles.sub, { color: theme.textSoft }]} numberOfLines={1}>
          {level}{sub ? ` · ${sub}` : ''}
        </Text>
      </Pressable>
      <View style={styles.tags}>
        {row.station ? <Tag label={terms.level('station')} tone="info" /> : null}
        {row.retired ? <Tag label={t('structure.retired')} tone="warn" /> : null}
        {row.retiresOn ? <Tag label={t('structure.retires_on', { date: row.retiresOn })} tone="warn" /> : null}
        {row.pendingMove ? <Tag label={t('structure.pending')} tone="info" /> : null}
        {row.unplaced ? <Tag label={t('structure.unplaced')} tone="warn" /> : null}
      </View>
      {drill ? <Text style={{ color: theme.textSoft, fontSize: FontSize.lg, paddingHorizontal: 6 }}>{row.childCount > 0 ? '›' : ''}</Text> : null}
    </View>
  );
}

/** Wide screens: the whole tree, branches opened with the chevrons. */
export function WideTree({ rows, selected, onSelect, onToggle }: { rows: TreeRow[]; selected: NodeRef | null; onSelect: (r: NodeRef) => void; onToggle: (key: string) => void }) {
  const { t } = useTranslation();
  if (rows.length === 0) return <EmptyState title={t('structure.empty')} hint={t('structure.empty_hint')} />;
  return (
    <View>
      {rows.map((row) => (
        <Row key={row.key} row={row} selected={sameRef(selected, row.ref)} onSelect={() => onSelect(row.ref)} onToggle={() => onToggle(row.key)} />
      ))}
    </View>
  );
}

/** Phones: one level at a time. A row with children opens them; "Details" opens the item itself. */
export function DrillList({ tree, rows, parent, onOpen, onDetail, onUp }: {
  tree: StructureTree | undefined; rows: TreeRow[]; parent: NodeRef | null;
  onOpen: (r: NodeRef | null) => void; onDetail: (r: NodeRef) => void; onUp: () => void;
}) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const trail = parent ? pathTo(tree, parent) : [];
  return (
    <View>
      {parent ? (
        <View style={styles.crumbs}>
          <Pressable onPress={onUp} accessibilityRole="button" accessibilityLabel={t('common.back')} style={styles.crumbBack}>
            <Text style={{ color: theme.link, fontFamily: Fonts.bodySemi, fontSize: FontSize.sm }}>‹ {t('common.back')}</Text>
          </Pressable>
          <Text style={[styles.sub, { color: theme.textSoft, flexShrink: 1 }]} numberOfLines={2}>
            {trail.map((r) => nameOf(tree, r)).join(' › ')}
          </Text>
          <Pressable onPress={() => onDetail(parent)} accessibilityRole="button" style={styles.crumbBack}>
            <Text style={{ color: theme.link, fontFamily: Fonts.bodySemi, fontSize: FontSize.sm }}>{t('structure.details')}</Text>
          </Pressable>
        </View>
      ) : null}
      {rows.length === 0 ? <EmptyState title={t('structure.empty_level')} /> : null}
      {rows.map((row) => (
        <View key={row.key} style={[styles.drillRow, { borderColor: theme.border }]}>
          <View style={{ flex: 1 }}>
            <Row row={row} selected={false} drill onSelect={() => (row.childCount > 0 ? onOpen(row.ref) : onDetail(row.ref))} />
          </View>
          {row.childCount > 0 ? (
            <Pressable onPress={() => onDetail(row.ref)} accessibilityRole="button" accessibilityLabel={t('structure.details_of', { name: row.name })} style={styles.detailBtn}>
              <Text style={{ color: theme.link, fontFamily: Fonts.bodySemi, fontSize: FontSize.xs }}>{t('structure.details')}</Text>
            </Pressable>
          ) : null}
        </View>
      ))}
    </View>
  );
}

function nameOf(tree: StructureTree | undefined, r: NodeRef): string {
  if (!tree) return '';
  if (r.kind === 'zone') return tree.zones.find((z) => z.id === r.id)?.name ?? '';
  for (const z of tree.zones) {
    for (const d of z.districts) {
      if (r.kind === 'district' && d.id === r.id) return d.name;
      if (r.kind === 'church') { const c = d.churches.find((x) => x.id === r.id); if (c) return c.name; }
    }
  }
  return '';
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', borderBottomWidth: StyleSheet.hairlineWidth, minHeight: 52, paddingRight: 6, gap: 4 },
  chevron: { width: 44, height: 44, alignItems: 'center', justifyContent: 'center' },
  main: { flex: 1, paddingVertical: 8, minHeight: 44, justifyContent: 'center' },
  name: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm },
  struck: { textDecorationLine: 'line-through' },
  sub: { fontFamily: Fonts.body, fontSize: FontSize.xs, marginTop: 1 },
  tags: { flexDirection: 'row', flexWrap: 'wrap', gap: 4, justifyContent: 'flex-end', maxWidth: 140 },
  crumbs: { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 8 },
  crumbBack: { minHeight: 44, justifyContent: 'center' },
  drillRow: { flexDirection: 'row', alignItems: 'center' },
  detailBtn: { minHeight: 44, paddingHorizontal: 8, justifyContent: 'center' },
});
