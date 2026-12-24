import type { ReactNode } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';

import { FontSize, Fonts, Radius, elevation } from '../constants/theme';
import { useTheme } from '../lib/theme';
import { Icon, type IconName } from './Icon';

type Props = {
  title: string;
  /** Second line (a count, a date, a status in words). */
  subtitle?: string;
  icon?: IconName;
  /** Right-hand slot: a badge or a figure. */
  trailing?: ReactNode;
  /** Pressable when set (adds the button role and the chevron). */
  onPress?: () => void;
  selected?: boolean;
  disabled?: boolean;
  accessibilityLabel?: string;
  testID?: string;
};

/**
 * Tile card (L30): a solid raised-by-one card that opens something (a report, a church, a form).
 * At least 72 px tall, 44 px touch target, text on a solid fill (AA), never glass (L27).
 */
export function TileCard({ title, subtitle, icon, trailing, onPress, selected, disabled, accessibilityLabel, testID }: Props) {
  const { theme } = useTheme();
  const body = (
    <>
      {icon ? (
        <View style={[styles.icon, { backgroundColor: theme.hover }]}>
          <Icon name={icon} size={22} color={theme.accent} />
        </View>
      ) : null}
      <View style={styles.texts}>
        <Text style={[styles.title, { color: theme.text }]} numberOfLines={2}>{title}</Text>
        {subtitle ? <Text style={[styles.subtitle, { color: theme.textSoft }]} numberOfLines={2}>{subtitle}</Text> : null}
      </View>
      {trailing}
      {onPress ? <Icon name="chevron-right" size={18} color={theme.textSoft} /> : null}
    </>
  );
  const style = [
    styles.tile,
    elevation(theme, 1),
    { backgroundColor: theme.surface1, borderColor: selected ? theme.accent : theme.border, borderWidth: selected ? 2 : 1 },
    disabled && styles.dim,
  ];
  if (!onPress) return <View testID={testID} style={style}>{body}</View>;
  return (
    <Pressable
      testID={testID}
      accessibilityRole="button"
      accessibilityLabel={accessibilityLabel ?? (subtitle ? `${title}, ${subtitle}` : title)}
      accessibilityState={{ selected: !!selected, disabled: !!disabled }}
      disabled={disabled}
      onPress={onPress}
      style={({ pressed, hovered }: { pressed: boolean; hovered?: boolean }) => [style, hovered && { backgroundColor: theme.hover }, pressed && styles.pressed]}
    >
      {body}
    </Pressable>
  );
}

const styles = StyleSheet.create({
  tile: { minHeight: 72, flexDirection: 'row', alignItems: 'center', gap: 14, borderRadius: Radius.tile, padding: 14 },
  icon: { width: 44, height: 44, borderRadius: Radius.control, alignItems: 'center', justifyContent: 'center' },
  texts: { flex: 1 },
  title: { fontSize: FontSize.base, fontFamily: Fonts.heading },
  subtitle: { fontSize: FontSize.sm, fontFamily: Fonts.body, marginTop: 2 },
  pressed: { opacity: 0.88 },
  dim: { opacity: 0.5 },
});
