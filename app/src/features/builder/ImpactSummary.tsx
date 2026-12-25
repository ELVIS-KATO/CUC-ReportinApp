/** The D45 counts in words: when a version starts and what happens to open drafts, returned and sent reports. */
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize } from '../../constants/theme';
import { useTheme } from '../../lib/theme';
import type { Impact } from './api';
import { impactSummary } from './impact';

export function ImpactSummaryView({ impact, appliesToCurrentPeriod }: { impact: Impact; appliesToCurrentPeriod: boolean }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const s = impactSummary(impact, appliesToCurrentPeriod);
  const line = (text: string, key: string) => <Text key={key} style={[styles.line, { color: theme.text }]}>{text}</Text>;
  return (
    <View accessibilityLabel={t('builder.impact.title')}>
      {s.kind === 'first' ? line(t('builder.impact.first'), 'first') : null}
      {s.kind === 'next_period' ? [
        line(s.starts ? t('builder.impact.starts_next', { period: s.starts.label }) : t('builder.impact.starts_next_unknown'), 'a'),
        line(t('builder.impact.drafts_stay', { count: s.draftsStay, period: s.current?.label ?? '' }), 'b'),
        line(t('builder.impact.reports_unchanged', { count: s.reportsUnchanged }), 'c'),
      ] : null}
      {s.kind === 'current_period' ? [
        line(t('builder.impact.starts_current', { period: s.starts?.label ?? '' }), 'a'),
        line(t('builder.impact.drafts_moved', { count: s.draftsMoved }), 'b'),
        line(t('builder.impact.returned_stay', { count: s.returnedStay }), 'c'),
        line(t('builder.impact.reports_unchanged', { count: s.reportsUnchanged }), 'd'),
      ] : null}
    </View>
  );
}

const styles = StyleSheet.create({
  line: { fontSize: FontSize.sm, marginVertical: 2 },
});
