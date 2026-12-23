import type { ReactNode } from 'react';
import { StyleSheet, Text, View } from 'react-native';

import { Fonts, Type } from '../constants/theme';
import { useTheme } from '../lib/theme';
import { useBreakpoint } from './Screen';

/**
 * Large page title with a one-line description (home-dashboard-insights.png).
 * `actions` sit on the right on tablet/PC and wrap below on phones.
 */
export function PageHeader({ title, description, actions }: { title: string; description?: string; actions?: ReactNode }) {
  const { theme } = useTheme();
  const { phone } = useBreakpoint();
  const size = phone ? Type.pageTitleSmall : Type.pageTitle;
  return (
    <View style={[styles.wrap, phone && styles.wrapPhone]}>
      <View style={styles.text}>
        <Text accessibilityRole="header" style={[styles.title, size, { color: theme.text }]}>{title}</Text>
        {description ? <Text style={[styles.desc, { color: theme.textSoft }]}>{description}</Text> : null}
      </View>
      {actions ? <View style={styles.actions}>{actions}</View> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { flexDirection: 'row', alignItems: 'flex-end', justifyContent: 'space-between', gap: 16, marginBottom: 20 },
  wrapPhone: { flexDirection: 'column', alignItems: 'stretch', gap: 12, marginBottom: 16 },
  text: { flexShrink: 1 },
  title: { fontFamily: Fonts.headingExtra },
  desc: { fontSize: 15, lineHeight: 22, fontFamily: Fonts.body, marginTop: 6, maxWidth: 720 },
  actions: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, alignItems: 'center' },
});
