import { Link } from 'expo-router';
import { useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize, Fonts } from '../constants/theme';
import { api, ApiError } from '../lib/api';
import { useTheme } from '../lib/theme';
import { GlassCard } from '../ui/GlassCard';
import { NeuButton } from '../ui/NeuButton';
import { NeuInput } from '../ui/NeuInput';
import { Screen } from '../ui/Screen';

/** Public screen: asks the API to email a reset link. The reply is always neutral (no account enumeration). */
export default function ForgotPassword() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [email, setEmail] = useState('');
  const [sent, setSent] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function submit() {
    setError(null);
    setBusy(true);
    try {
      await api('auth/forgot-password', { method: 'POST', auth: false, body: { email: email.trim() } });
      setSent(true);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t('common.error_generic'));
    } finally {
      setBusy(false);
    }
  }

  return (
    <Screen style={styles.center}>
      <GlassCard style={styles.card}>
        <Text accessibilityRole="header" style={[styles.heading, { color: theme.text }]}>{t('auth.forgot_title')}</Text>
        {sent ? (
          <View accessibilityLiveRegion="polite">
            <Text style={[styles.body, { color: theme.text }]}>{t('auth.forgot_sent')}</Text>
          </View>
        ) : (
          <>
            <Text style={[styles.body, { color: theme.textSoft }]}>{t('auth.forgot_body')}</Text>
            {error ? <Text accessibilityRole="alert" style={styles.errorBanner}>{error}</Text> : null}
            <NeuInput
              label={t('common.email')}
              accessibilityLabel={t('common.email')}
              autoCapitalize="none"
              autoCorrect={false}
              autoComplete="email"
              keyboardType="email-address"
              value={email}
              onChangeText={setEmail}
              onSubmitEditing={() => email.includes('@') && void submit()}
            />
            <NeuButton title={t('auth.forgot_submit')} onPress={() => void submit()} loading={busy} disabled={!email.includes('@')} />
          </>
        )}
        <Link href={'/login' as never} style={[styles.link, { color: theme.link }]} accessibilityRole="link">
          {t('auth.forgot_back')}
        </Link>
      </GlassCard>
    </Screen>
  );
}

const styles = StyleSheet.create({
  center: { justifyContent: 'center', alignItems: 'center' },
  card: { width: '100%', maxWidth: 420 },
  heading: { fontSize: FontSize.lg, fontFamily: Fonts.heading, marginBottom: 8 },
  body: { fontSize: FontSize.sm, fontFamily: Fonts.body, lineHeight: 20, marginBottom: 16 },
  errorBanner: {
    color: Colors.danger,
    backgroundColor: 'rgba(179, 38, 30, 0.08)',
    borderRadius: 12,
    padding: 10,
    marginBottom: 12,
    overflow: 'hidden',
    fontFamily: Fonts.body,
  },
  link: {
    color: Colors.teal,
    textAlign: 'center',
    marginTop: 14,
    fontSize: FontSize.sm,
    fontFamily: Fonts.bodySemi,
    paddingVertical: 12,
  },
});
