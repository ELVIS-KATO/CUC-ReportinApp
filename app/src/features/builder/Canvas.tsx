/**
 * The centre pane (docs/p5/DESIGN.md 4.1): the form as a sheet of selectable blocks. A field shows its
 * real control, a grid shows its columns and rows. Each block has a drag handle and drop gaps, and the
 * selected one has the move, duplicate and remove buttons. The Preview tab shows the whole form through
 * the real renderer; this view is the one you build in.
 */
import { memo } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize } from '../../constants/theme';
import { useTheme } from '../../lib/theme';
import { FieldControl } from '../forms/renderer/FieldControl';
import type { FieldDef, FormDefinition } from '../forms/types';
import { label } from '../forms/types';
import type { BuilderActions } from './actions';
import type { ContainerKind } from './containers';
import { DragHandle, DropLine, useDropArea, useDropLine, useEmptyHover } from './dnd/DragLayer';
import { pathId, samePath, startsWith, type Path } from './dnd/ops';
import { ItemToolbar } from './ItemToolbar';
import { nodeTitle, sectionLists } from './nodeInfo';
import { sampleValue } from './sampleAnswers';

type Common = { definition: FormDefinition; selection: Path; actions: BuilderActions; readOnly: boolean };
const noop = () => undefined;

export function Canvas({ definition, selection, actions, readOnly }: Common) {
  const { theme } = useTheme();
  const { t } = useTranslation();
  const selected = selection.length === 0;
  const header = (definition.header ?? []) as unknown as Record<string, unknown>[];
  return (
    <View style={[styles.sheet, { backgroundColor: theme.surface1, borderColor: theme.border }]}>
      <Pressable
        accessibilityRole="button"
        accessibilityState={{ selected }}
        accessibilityLabel={t('builder.the_form')}
        onPress={() => actions.select([])}
        style={[styles.docHead, selected && { borderColor: theme.accent }, !selected && { borderColor: 'transparent' }]}
      >
        <Text style={[styles.docTitle, { color: theme.text }]}>{label(definition.title) || definition.key}</Text>
        {definition.subtitle ? <Text style={[styles.docSub, { color: theme.textSoft }]}>{label(definition.subtitle)}</Text> : null}
      </Pressable>
      {header.length > 0 ? (
        <View style={styles.block}>
          <Text style={[styles.label, { color: theme.textSoft }]}>{t('builder.header_items')}</Text>
          <ItemList list={['header']} items={header} kind="element" {...{ definition, selection, actions, readOnly }} />
        </View>
      ) : null}
      <ItemList list={['sections']} items={(definition.sections ?? []) as unknown as Record<string, unknown>[]} kind="section_list" {...{ definition, selection, actions, readOnly }} />
      {!readOnly ? (
        <Pressable accessibilityRole="button" onPress={() => actions.addTo(['sections'])} style={[styles.addBig, { borderColor: theme.borderStrong }]}>
          <Text style={[styles.addText, { color: theme.accent }]}>+ {t('builder.add_section')}</Text>
        </Pressable>
      ) : null}
    </View>
  );
}

type ListKind = ContainerKind | 'section_list';

function ItemList({ list, items, kind, ...common }: Common & { list: Path; items: Record<string, unknown>[]; kind: ListKind }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const emptyRef = useDropArea(list, 0, true);
  const emptyHover = useEmptyHover(list);
  return (
    <View>
      {items.map((item, i) => (
        <ItemBlock key={pathId([...list, i])} list={list} index={i} count={items.length} node={item} kind={kind} {...common} />
      ))}
      {items.length === 0 ? (
        <View ref={emptyRef} style={[styles.empty, { borderColor: emptyHover ? theme.accent : theme.border }]}>
          <Text style={[styles.emptyText, { color: theme.textSoft }]}>{t('builder.drop_here')}</Text>
        </View>
      ) : null}
      {items.length > 0 && !common.readOnly && kind !== 'section_list' ? (
        <Pressable accessibilityRole="button" onPress={() => common.actions.addTo(list)} style={styles.addRow}>
          <Text style={[styles.addText, { color: theme.accent }]}>+ {kind === 'section' ? t('builder.add_section') : t('admin.add_element')}</Text>
        </Pressable>
      ) : null}
    </View>
  );
}

const ItemBlock = memo(function ItemBlock({ list, index, count, node, kind, definition, selection, actions, readOnly }: Common & { list: Path; index: number; count: number; node: Record<string, unknown>; kind: ListKind }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const path: Path = [...list, index];
  const selected = samePath(selection, path);
  const within = startsWith(selection, path) && !selected;
  const ref = useDropArea(list, index);
  const line = useDropLine(list, index, count);
  const title = nodeTitle(node);
  const isSection = kind === 'section_list' || kind === 'section';
  const border = selected ? theme.accent : within ? theme.borderStrong : theme.border;

  return (
    <View>
      {line.before ? <DropLine /> : null}
      <View ref={ref} collapsable={false} style={[isSection ? styles.section : styles.item, { borderColor: border, borderWidth: selected ? 2 : 1, backgroundColor: isSection ? theme.surface0 : theme.surface1 }]}>
        <View style={styles.head}>
          {!readOnly ? <DragHandle payload={{ from: { list, index }, label: title }} accessibilityLabel={t('builder.drag', { name: title })} /> : null}
          <Pressable accessibilityRole="button" accessibilityState={{ selected }} accessibilityLabel={title} onPress={() => actions.select(path)} style={styles.headHit}>
            {isSection ? (
              <>
                <Text style={[styles.sectionTitle, { color: theme.accent }]} numberOfLines={1}>
                  {typeof node.letter === 'string' && node.letter ? `${node.letter}. ` : ''}{title}
                </Text>
                <Text style={[styles.meta, { color: theme.textSoft }]}>{t(`layouts.${node.layout}`, { defaultValue: String(node.layout ?? '') })} · {node.key as string}</Text>
              </>
            ) : (
              <ItemPreview node={node} kind={kind as ContainerKind} />
            )}
          </Pressable>
        </View>
        {selected && !readOnly ? <View style={styles.toolbar}><ItemToolbar definition={definition} item={{ list, index }} actions={actions} /></View> : null}
        {isSection ? (
          <View style={styles.body}>
            {sectionLists(node).map((c) => (
              <View key={c.key}>
                {sectionLists(node).length > 1 ? <Text style={[styles.label, { color: theme.textSoft }]}>{t(`builder.container.${c.key}`, { defaultValue: c.key })}</Text> : null}
                <ItemList list={[...path, c.key]} items={c.items} kind={c.kind} {...{ definition, selection, actions, readOnly }} />
              </View>
            ))}
          </View>
        ) : null}
      </View>
      {line.after ? <DropLine /> : null}
    </View>
  );
});

/** What one element looks like on the canvas: its real control (inert), or a compact line for a column, row or entry. */
function ItemPreview({ node, kind }: { node: Record<string, unknown>; kind: ContainerKind }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const type = node.type as string | undefined;
  if (kind === 'element') {
    if (type === 'blank') return <Text style={[styles.meta, { color: theme.textSoft }]}>— {t('field_types.blank')} —</Text>;
    if (type === 'heading') return <Text style={[styles.heading, { color: theme.text }]}>{nodeTitle(node)}</Text>;
    if (type === 'static_text') return <Text style={[styles.meta, { color: theme.text }]}>{label(node.text as never) || nodeTitle(node)}</Text>;
    const field = node as unknown as FieldDef;
    return (
      <View>
        <Text style={[styles.fieldLabel, { color: theme.text }]}>
          {(node.no ? `${node.no as string}. ` : '') + nodeTitle(node)}{node.required ? <Text style={{ color: theme.danger }}> *</Text> : null}
        </Text>
        <View pointerEvents="none" accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
          <FieldControl field={field} value={field.calc ? undefined : sampleValue(field)} onChange={noop} readOnly={!!field.calc || type === 'calculated' || type === 'auto'} compact />
        </View>
        {field.calc ? <Text style={[styles.meta, { color: theme.textSoft }]}>= {field.calc}</Text> : null}
      </View>
    );
  }
  if (kind === 'entry') return <Text style={[styles.fieldLabel, { color: theme.text }]}>{t(`builder.value.${String(node.role)}`, { defaultValue: String(node.role) })} · {label(node.label as never)}</Text>;
  const extra = kind === 'column' && type ? t(`field_types.${type}`, { defaultValue: type }) : kind === 'matrix_row' ? t('builder.kind.matrix_row') : t('builder.kind.table_column');
  return (
    <View style={styles.inline}>
      <Text style={[styles.fieldLabel, { color: theme.text }]} numberOfLines={1}>{nodeTitle(node)}</Text>
      <Text style={[styles.meta, { color: theme.textSoft }]}>{extra}{node.total ? ` · Σ` : ''}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  sheet: { borderWidth: 1, padding: 20, maxWidth: 820, alignSelf: 'center', width: '100%' },
  docHead: { borderWidth: 2, padding: 10, marginBottom: 14 },
  docTitle: { fontSize: FontSize.xl, fontWeight: '800' },
  docSub: { fontSize: FontSize.sm, marginTop: 2 },
  block: { marginBottom: 12 },
  label: { fontSize: FontSize.xs, fontWeight: '800', textTransform: 'uppercase', letterSpacing: 0.5, marginVertical: 4 },
  section: { marginBottom: 12, padding: 6 },
  item: { marginBottom: 6, paddingRight: 4 },
  head: { flexDirection: 'row', alignItems: 'center' },
  headHit: { flex: 1, minHeight: 44, justifyContent: 'center', paddingVertical: 4 },
  body: { paddingLeft: 12, paddingBottom: 6 },
  toolbar: { alignItems: 'flex-end', paddingBottom: 4 },
  sectionTitle: { fontSize: FontSize.base, fontWeight: '800' },
  meta: { fontSize: FontSize.xs },
  heading: { fontSize: FontSize.base, fontWeight: '700' },
  fieldLabel: { fontSize: FontSize.sm, fontWeight: '600', marginBottom: 2 },
  inline: { flexDirection: 'row', alignItems: 'baseline', gap: 10 },
  empty: { borderWidth: 1, borderStyle: 'dashed', padding: 14, alignItems: 'center', marginVertical: 4 },
  emptyText: { fontSize: FontSize.sm },
  addRow: { minHeight: 36, justifyContent: 'center', paddingLeft: 8 },
  addBig: { minHeight: 48, borderWidth: 1, borderStyle: 'dashed', alignItems: 'center', justifyContent: 'center' },
  addText: { fontSize: FontSize.sm, fontWeight: '700' },
});
