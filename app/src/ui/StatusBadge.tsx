import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius, statusTone, type StatusKey } from '../constants/theme';
import type { DisplayStatus } from '../features/forms/types';
import { statusBadge } from '../features/forms/status';
import { useTheme } from '../lib/theme';

/** Generic pill: tinted fill, hairline border, a leading dot and the label (never colour alone). */
export function StatusPill({ tone, label }: { tone: StatusKey; label: string }) {
  const { theme } = useTheme();
  const c = statusTone(tone, theme);
  return (
    <View style={[styles.badge, { backgroundColor: c.bg, borderColor: c.border }]}>
      <View style={[styles.dot, { backgroundColor: c.fg }]} />
      <Text style={[styles.text, { color: c.fg }]} numberOfLines={1}>{label}</Text>
    </View>
  );
}

/** Submission status pill for the in-app screens (D53: never used in printed or exported reports). */
export function StatusBadge({ status }: { status: DisplayStatus }) {
  const { t } = useTranslation();
  const meta = statusBadge(status);
  return <StatusPill tone={status as StatusKey} label={t(`status.${status}`, meta.label)} />;
}

const styles = StyleSheet.create({
  badge: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    borderRadius: Radius.pill,
    borderWidth: 1,
    paddingHorizontal: 10,
    paddingVertical: 3,
    alignSelf: 'flex-start',
  },
  dot: { width: 6, height: 6, borderRadius: 3 },
  text: { fontSize: FontSize.xs, fontFamily: Fonts.bodySemi },
});
