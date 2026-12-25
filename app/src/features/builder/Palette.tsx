/**
 * The left pane's palette: section layouts and element types. A click adds after the selection (the
 * keyboard and click path), a drag puts it on a gap of the canvas or outline (docs/p5/DESIGN.md 4.2).
 */
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { GestureDetector } from 'react-native-gesture-handler';
import { useTranslation } from 'react-i18next';

import { FontSize } from '../../constants/theme';
import { useTheme } from '../../lib/theme';
import { LAYOUTS } from './containers';
import { useDragGesture, type DragPayload } from './dnd/DragLayer';
import type { PaletteItem } from './dnd/ops';
import { ELEMENT_TYPES } from './properties';

function Tile({ title, hint, item, onAdd }: { title: string; hint: string; item: PaletteItem; onAdd: (i: PaletteItem) => void }) {
  const { theme } = useTheme();
  const payload: DragPayload = { palette: item, label: title };
  const gesture = useDragGesture(payload);
  return (
    <GestureDetector gesture={gesture}>
      <View collapsable={false} style={styles.cell}>
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={`${title}. ${hint}`}
          onPress={() => onAdd(item)}
          style={({ hovered }: { hovered?: boolean }) => [styles.tile, { borderColor: theme.border, backgroundColor: hovered ? theme.hover : theme.surface1 }]}
        >
          <Text style={[styles.tileText, { color: theme.text }]} numberOfLines={1}>{title}</Text>
        </Pressable>
      </View>
    </GestureDetector>
  );
}

export function Palette({ onAdd, disabled }: { onAdd: (item: PaletteItem) => void; disabled?: boolean }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  if (disabled) return null;
  const hint = t('builder.palette_hint');
  return (
    <View>
      <Text style={[styles.head, { color: theme.accent }]}>{t('builder.palette_sections')}</Text>
      <View style={styles.grid}>
        {LAYOUTS.map((l) => <Tile key={l} title={t(`layouts.${l}`, { defaultValue: l })} hint={hint} item={{ section: l }} onAdd={onAdd} />)}
      </View>
      <Text style={[styles.head, { color: theme.accent }]}>{t('builder.palette_elements')}</Text>
      <View style={styles.grid}>
        {ELEMENT_TYPES.map((ty) => <Tile key={ty} title={t(`field_types.${ty}`, { defaultValue: ty })} hint={hint} item={{ element: ty }} onAdd={onAdd} />)}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  head: { fontSize: FontSize.xs, fontWeight: '800', textTransform: 'uppercase', letterSpacing: 0.5, marginTop: 12, marginBottom: 6 },
  cell: { width: '48%', flexGrow: 1 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  tile: { minHeight: 40, justifyContent: 'center', paddingHorizontal: 8, borderWidth: 1 },
  tileText: { fontSize: FontSize.sm, fontWeight: '600' },
});
