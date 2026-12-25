/**
 * The buttons that do what a drag does (WCAG 2.5.7): move up, move down, move to another section,
 * duplicate and remove. Shown on the selected row of the canvas and the outline.
 */
import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize } from '../../constants/theme';
import { useTheme } from '../../lib/theme';
import { Overlay } from '../../ui/Overlay';
import type { FormDefinition } from '../forms/types';
import type { BuilderActions } from './actions';
import { listAt, moveToSection, type ItemRef, type Path } from './dnd/ops';
import { nodeTitle } from './nodeInfo';

type Props = { definition: FormDefinition; item: ItemRef; actions: BuilderActions; compact?: boolean };

type Target = { path: Path; title: string; depth: number };

/** Every section (top level and inside blocks) the item could be moved into. */
function sectionTargets(def: FormDefinition, item: ItemRef): Target[] {
  const out: Target[] = [];
  const walk = (list: Path, depth: number) => {
    (listAt(def, list) ?? []).forEach((s, i) => {
      const path = [...list, i];
      if (moveToSection(def, item, path)) out.push({ path, title: nodeTitle(s as Record<string, unknown>), depth });
      walk([...path, 'block_sections'], depth + 1);
    });
  };
  walk(['sections'], 0);
  return out;
}

export function ItemToolbar({ definition, item, actions, compact }: Props) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [moving, setMoving] = useState(false);
  const list = listAt(definition, item.list) ?? [];
  const btn = (label: string, glyph: string, onPress: () => void, disabled = false, danger = false) => (
    <Pressable
      key={label}
      accessibilityRole="button"
      accessibilityLabel={label}
      accessibilityState={{ disabled }}
      disabled={disabled}
      onPress={onPress}
      style={[styles.btn, compact && styles.btnCompact, disabled && { opacity: 0.35 }]}
      hitSlop={compact ? 6 : 0}
    >
      <Text style={[styles.glyph, { color: danger ? theme.danger : theme.accent }]}>{glyph}</Text>
    </Pressable>
  );
  const targets = moving ? sectionTargets(definition, item) : [];
  return (
    <View style={styles.row}>
      {btn(t('admin.move_up'), '↑', () => actions.move(item, -1), item.index === 0)}
      {btn(t('admin.move_down'), '↓', () => actions.move(item, 1), item.index >= list.length - 1)}
      {btn(t('builder.move_to'), '⇥', () => setMoving(true))}
      {btn(t('builder.duplicate'), '⧉', () => actions.duplicate(item))}
      {btn(t('common.remove'), '✕', () => actions.remove(item), false, true)}
      <Overlay visible={moving} onClose={() => setMoving(false)} variant="dialog" title={t('builder.move_to')}>
        {targets.length === 0 ? <Text style={[styles.empty, { color: theme.textSoft }]}>{t('builder.no_target')}</Text> : null}
        {targets.map((tg) => (
          <Pressable
            key={tg.path.join('/')}
            accessibilityRole="button"
            onPress={() => { actions.moveToSection(item, tg.path); setMoving(false); }}
            style={[styles.target, { paddingLeft: 12 + tg.depth * 16 }]}
          >
            <Text style={[styles.targetText, { color: theme.text }]}>{tg.title}</Text>
          </Pressable>
        ))}
      </Overlay>
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center' },
  btn: { minWidth: 44, minHeight: 44, alignItems: 'center', justifyContent: 'center' },
  btnCompact: { minWidth: 32, minHeight: 32 },
  glyph: { fontSize: 18, fontWeight: '700' },
  empty: { fontSize: FontSize.sm },
  target: { minHeight: 44, justifyContent: 'center', paddingRight: 12 },
  targetText: { fontSize: FontSize.base, fontWeight: '600' },
});
