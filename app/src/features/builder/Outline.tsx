/** The outline tree in the left pane: the form, its header items, sections and what each holds (docs/p5/DESIGN.md 4.1). */
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize } from '../../constants/theme';
import { useTheme } from '../../lib/theme';
import type { FormDefinition } from '../forms/types';
import type { BuilderActions } from './actions';
import { DragHandle, DropLine, useDropArea, useDropLine, useEmptyHover } from './dnd/DragLayer';
import { pathId, samePath, startsWith, type Path } from './dnd/ops';
import { ItemToolbar } from './ItemToolbar';
import { nodeTitle, sectionLists } from './nodeInfo';

type Common = { definition: FormDefinition; selection: Path; actions: BuilderActions; readOnly: boolean };

export function Outline({ definition, selection, actions, readOnly }: Common) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const header = (definition.header ?? []) as unknown as Record<string, unknown>[];
  return (
    <View accessibilityRole="list" accessibilityLabel={t('builder.outline')}>
      <Pressable
        accessibilityRole="button"
        accessibilityState={{ selected: selection.length === 0 }}
        onPress={() => actions.select([])}
        style={[styles.row, selection.length === 0 && { backgroundColor: theme.hover }]}
      >
        <Text style={[styles.title, { color: theme.text, fontWeight: '800' }]} numberOfLines={1}>{t('builder.the_form')}</Text>
      </Pressable>
      <Text style={[styles.group, { color: theme.textSoft }]}>{t('builder.header_items')}</Text>
      <OutlineList list={['header']} items={header} depth={1} kindLabel="element" {...{ definition, selection, actions, readOnly }} />
      <Text style={[styles.group, { color: theme.textSoft }]}>{t('builder.sections')}</Text>
      <OutlineList list={['sections']} items={(definition.sections ?? []) as unknown as Record<string, unknown>[]} depth={0} kindLabel="section" {...{ definition, selection, actions, readOnly }} />
    </View>
  );
}

function OutlineList({ list, items, depth, kindLabel, ...common }: Common & { list: Path; items: Record<string, unknown>[]; depth: number; kindLabel: string }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const emptyRef = useDropArea(list, 0, true);
  const emptyHover = useEmptyHover(list);
  const sections = kindLabel === 'section';
  return (
    <View>
      {items.map((item, i) => (
        <OutlineRow key={pathId([...list, i])} list={list} index={i} count={items.length} node={item} depth={depth} sections={sections} {...common} />
      ))}
      {items.length === 0 ? (
        <View ref={emptyRef} style={[styles.empty, { marginLeft: 12 + depth * 14, borderColor: emptyHover ? theme.accent : theme.border }]}>
          <Text style={[styles.emptyText, { color: theme.textSoft }]}>{t('builder.empty_list')}</Text>
        </View>
      ) : null}
      {!common.readOnly ? (
        <Pressable accessibilityRole="button" onPress={() => common.actions.addTo(list)} style={[styles.add, { marginLeft: 12 + depth * 14 }]}>
          <Text style={[styles.addText, { color: theme.accent }]}>+ {sections ? t('builder.add_section') : t('admin.add_element')}</Text>
        </Pressable>
      ) : null}
    </View>
  );
}

function OutlineRow({ list, index, count, node, depth, sections, definition, selection, actions, readOnly }: Common & { list: Path; index: number; count: number; node: Record<string, unknown>; depth: number; sections: boolean }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const path: Path = [...list, index];
  const selected = samePath(selection, path);
  const inside = !selected && startsWith(selection, path);
  const ref = useDropArea(list, index);
  const line = useDropLine(list, index, count);
  const title = nodeTitle(node);
  const letter = typeof node.letter === 'string' && node.letter ? `${node.letter}. ` : '';
  return (
    <View>
      {line.before ? <DropLine /> : null}
      <View ref={ref} collapsable={false} style={[styles.row, { paddingLeft: depth * 14 }, selected && { backgroundColor: theme.hover }, inside && { backgroundColor: theme.surface1 }]}>
        {!readOnly ? <DragHandle payload={{ from: { list, index }, label: title }} accessibilityLabel={t('builder.drag', { name: title })} /> : null}
        <Pressable accessibilityRole="button" accessibilityState={{ selected }} onPress={() => actions.select(path)} style={styles.titleHit}>
          <Text style={[styles.title, { color: theme.text }]} numberOfLines={1}>{letter}{title}</Text>
          {sections && typeof node.layout === 'string' ? <Text style={[styles.kind, { color: theme.textSoft }]}>{t(`layouts.${node.layout}`, { defaultValue: node.layout })}</Text> : typeof node.type === 'string' ? <Text style={[styles.kind, { color: theme.textSoft }]}>{t(`field_types.${node.type}`, { defaultValue: node.type })}</Text> : null}
        </Pressable>
      </View>
      {selected && !readOnly ? <View style={{ paddingLeft: depth * 14 + 8 }}><ItemToolbar definition={definition} item={{ list, index }} actions={actions} compact /></View> : null}
      {line.after ? <DropLine /> : null}
      {sections ? (
        <View>
          {sectionLists(node).map((c) => (
            <OutlineList
              key={c.key}
              list={[...path, c.key]}
              items={c.items}
              depth={depth + 1}
              kindLabel={c.kind === 'section' ? 'section' : 'element'}
              {...{ definition, selection, actions, readOnly }}
            />
          ))}
        </View>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', minHeight: 36 },
  titleHit: { flex: 1, minHeight: 36, justifyContent: 'center', paddingRight: 8 },
  title: { fontSize: FontSize.sm, fontWeight: '600' },
  kind: { fontSize: FontSize.xs },
  group: { fontSize: FontSize.xs, fontWeight: '800', textTransform: 'uppercase', letterSpacing: 0.5, marginTop: 12, marginBottom: 4 },
  empty: { borderWidth: 1, borderStyle: 'dashed', padding: 6, marginVertical: 2 },
  emptyText: { fontSize: FontSize.xs },
  add: { minHeight: 32, justifyContent: 'center' },
  addText: { fontSize: FontSize.xs, fontWeight: '700' },
});
