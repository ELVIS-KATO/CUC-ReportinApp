import { useState, type ReactNode } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import Animated from 'react-native-reanimated';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize, Fonts, Radius, Spacing } from '../constants/theme';
import { useMotion } from '../hooks/use-motion';
import { useTheme } from '../lib/theme';
import { GlassCard } from './GlassCard';

type Props = {
  title: string;
  children: ReactNode;
  /** Filled/total field counts drive the completion badge; omit both to hide it. */
  done?: number;
  total?: number;
  defaultOpen?: boolean;
};

/** Collapsible glass section (spec 7.7) with a completion badge on the header. */
export function FormSection({ title, children, done, total, defaultOpen = true }: Props) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const motion = useMotion();
  const [open, setOpen] = useState(defaultOpen);
  const complete = done !== undefined && total !== undefined && total > 0 && done >= total;
  const showBadge = done !== undefined && total !== undefined && total > 0;

  return (
    <Animated.View layout={motion.card.layout}>
    <GlassCard style={styles.card}>
      <Pressable
        accessibilityRole="button"
        accessibilityState={{ expanded: open }}
        onPress={() => setOpen((v) => !v)}
        style={styles.header}
      >
        <Text style={[styles.title, { color: theme.text }]}>{title}</Text>
        {showBadge ? (
          <View style={[styles.badge, complete ? styles.badgeDone : { backgroundColor: theme.sectionBadge.bg, borderWidth: 1, borderColor: theme.sectionBadge.border }]}>
            <Text style={[styles.badgeText, { color: complete ? Colors.white : theme.sectionBadge.fg }]}>
              {t('forms.section_complete', { done, total })}
            </Text>
          </View>
        ) : null}
        <Text style={[styles.chevron, { color: theme.textSoft }]}>{open ? '▾' : '▸'}</Text>
      </Pressable>
      {open ? <Animated.View entering={motion.card.entering} exiting={motion.card.exiting} style={styles.body}>{children}</Animated.View> : null}
    </GlassCard>
    </Animated.View>
  );
}

const styles = StyleSheet.create({
  card: { marginBottom: Spacing(3) },
  header: { flexDirection: 'row', alignItems: 'center', minHeight: 44, gap: 10 },
  title: { fontSize: FontSize.lg, fontFamily: Fonts.heading, flex: 1 },
  badge: { borderRadius: Radius.pill, paddingHorizontal: 10, paddingVertical: 4 },
  badgeDone: { backgroundColor: Colors.success },
  badgeText: { fontSize: FontSize.xs, fontFamily: Fonts.bodySemi },
  chevron: { fontSize: FontSize.base },
  body: { marginTop: 8 },
});
