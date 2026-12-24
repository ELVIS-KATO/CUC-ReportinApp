import type { ReactNode } from 'react';
import { ScrollView, StyleSheet, View, useWindowDimensions, type StyleProp, type ViewStyle } from 'react-native';

import { Breakpoint, MaxContentWidth } from '../constants/theme';
import { useTheme } from '../lib/theme';

/** Responsive size class from the window width: phone < 768 <= tablet < 1200 <= desktop. */
export function useBreakpoint() {
  const { width } = useWindowDimensions();
  const desktop = width >= Breakpoint.desktop;
  const tablet = width >= Breakpoint.tablet;
  return { width, desktop, tablet, phone: !tablet };
}

/**
 * Page container: a flat tinted page background (no animated decoration) with a
 * centred, max-width content column. Padding grows with the screen.
 */
export function Screen({ children, scroll = true, style }: { children: ReactNode; scroll?: boolean; style?: StyleProp<ViewStyle> }) {
  const { theme } = useTheme();
  const { phone, desktop } = useBreakpoint();
  const pad = phone ? 16 : desktop ? 32 : 24;
  const column: StyleProp<ViewStyle> = [styles.column, { padding: pad }, style];

  return (
    <View style={[styles.root, { backgroundColor: theme.page }]} {...({ dataSet: { printFlow: '1' } } as object)}>
      {scroll ? (
        <ScrollView contentContainerStyle={styles.scroll} keyboardShouldPersistTaps="handled" {...({ dataSet: { printFlow: '1' } } as object)}>
          <View style={column}>{children}</View>
        </ScrollView>
      ) : (
        <View style={column}>{children}</View>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1 },
  scroll: { flexGrow: 1 },
  column: { flexGrow: 1, width: '100%', maxWidth: MaxContentWidth, alignSelf: 'center' },
});
