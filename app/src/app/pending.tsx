import { router, useLocalSearchParams } from 'expo-router';
import { StyleSheet, Text } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts } from '../constants/theme';
import { useAuth } from '../lib/auth';
import { useTheme } from '../lib/theme';
import { GlassCard } from '../ui/GlassCard';
import { NeuButton } from '../ui/NeuButton';
import { Screen } from '../ui/Screen';

export default function Pending() {
  const { user, signOut, refresh } = useAuth();
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { fresh } = useLocalSearchParams<{ fresh?: string }>();

  return (
    <Screen style={styles.center}>
      <GlassCard style={styles.card}>
        <Text style={styles.icon}>⏳</Text>
        <Text style={[styles.heading, { color: theme.text }]}>
          {fresh ? t('auth.registered_title') : t('auth.pending_title')}
        </Text>
        <Text style={[styles.body, { color: theme.text }]}>{t('auth.pending_body')}</Text>
        <NeuButton
          title={t('states.try_again')}
          variant="secondary"
          onPress={async () => {
            await refresh();
            if (user?.status === 'approved') router.replace('/(app)/dashboard');
          }}
        />
        <NeuButton
          title={t('common.sign_out')}
          variant="secondary"
          onPress={async () => {
            await signOut();
            router.replace('/login');
          }}
        />
      </GlassCard>
    </Screen>
  );
}

const styles = StyleSheet.create({
  center: { justifyContent: 'center', alignItems: 'center' },
  card: { width: '100%', maxWidth: 420, alignItems: 'center' },
  icon: { fontSize: 44, marginBottom: 10 },
  heading: { fontSize: FontSize.xl, fontFamily: Fonts.heading, marginBottom: 8, textAlign: 'center' },
  body: { fontSize: FontSize.base, fontFamily: Fonts.body, textAlign: 'center', marginBottom: 18, lineHeight: 22 },
});
