/**
 * A card on Home for the owner's side of the builder (D4, D27): form requests and the versions waiting for
 * approval. It sits on Home, not in the menu, so the menus fixed by L23 and D39 stay as decided.
 */
import { useRouter } from 'expo-router';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize } from '../../constants/theme';
import { useAuth } from '../../lib/auth';
import { useTheme } from '../../lib/theme';
import { GlassCard } from '../../ui/GlassCard';
import { useReviews } from './api';

export function RequestsLink() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { can } = useAuth();
  const router = useRouter();
  const allowed = can('forms.request');
  const reviews = useReviews(allowed);
  if (!allowed) return null;
  const waiting = reviews.data?.length ?? 0;
  return (
    <Pressable accessibilityRole="link" accessibilityLabel={t('builder.req.title')} onPress={() => router.push('/(app)/requests/forms' as never)}>
      <GlassCard style={styles.card}>
        <View style={styles.row}>
          <View style={{ flex: 1 }}>
            <Text style={[styles.title, { color: theme.text }]}>{t('builder.req.title')}</Text>
            <Text style={[styles.hint, { color: waiting > 0 ? theme.warnText : theme.textSoft }]}>
              {waiting > 0 ? t('builder.req.home_waiting', { count: waiting }) : t('builder.req.home_hint')}
            </Text>
          </View>
          <Text style={[styles.arrow, { color: theme.link }]}>›</Text>
        </View>
      </GlassCard>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  card: { marginBottom: 16 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  title: { fontSize: FontSize.base, fontWeight: '800' },
  hint: { fontSize: FontSize.sm, marginTop: 2 },
  arrow: { fontSize: 24, fontWeight: '800' },
});
