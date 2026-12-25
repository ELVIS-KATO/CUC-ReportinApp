import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize } from '../../constants/theme';
import { useTheme } from '../../lib/theme';
import type { BuilderState } from './api';

/** The builder's state pill: draft, in review, published or retired. Text and a border, so it reads in both themes. */
export function StateBadge({ state }: { state: BuilderState | string }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const colour = state === 'published' ? theme.good : state === 'in_review' ? theme.accent : state === 'retired' ? theme.textSoft : theme.warnText;
  return (
    <View style={[styles.pill, { borderColor: colour }]}>
      <Text style={[styles.text, { color: colour }]}>{t(`builder.state.${state}`, { defaultValue: String(state) })}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  pill: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 4 },
  text: { fontSize: FontSize.xs, fontWeight: '800' },
});
