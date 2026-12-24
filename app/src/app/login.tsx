import { Link, router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize, Fonts } from '../constants/theme';
import { ApiError } from '../lib/api';
import { useAuth } from '../lib/auth';
import { useConfig } from '../lib/ConfigProvider';
import { takeReturnTo } from '../lib/return-to';
import { homeFor } from '../lib/session';
import { useTheme } from '../lib/theme';
import { BrandLogo } from '../ui/BrandLogo';
import { GlassCard } from '../ui/GlassCard';
import { LanguageToggle } from '../ui/LanguageToggle';
import { NeuButton } from '../ui/NeuButton';
import { NeuInput } from '../ui/NeuInput';
import { Screen } from '../ui/Screen';
import { ThemeToggle } from '../ui/ThemeToggle';

export default function Login() {
  const { signIn } = useAuth();
  const { reset } = useLocalSearchParams<{ reset?: string }>();
  const { t } = useTranslation();
  const { appName, config } = useConfig();
  const { theme } = useTheme();
  const [identifier, setIdentifier] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function submit() {
    setError(null);
    setBusy(true);
    try {
      const user = await signIn(identifier.trim(), password);
      const home = homeFor(user);
      // A visitor sent here from a verify link (D13) goes back to it, once the account may use the app.
      const back = home === '/(app)/dashboard' ? takeReturnTo() : null;
      router.replace((back ?? home) as never);
    } catch (e) {
      if (e instanceof ApiError && e.code === 'temporary_password_expired') setError(t('auth.temporary_password_expired'));
      else setError(e instanceof ApiError ? e.message : t('common.error_generic'));
    } finally {
      setBusy(false);
    }
  }

  return (
    <Screen style={styles.center}>
      <View style={styles.toggles}>
        <LanguageToggle />
        <ThemeToggle />
      </View>
      <View style={styles.logoBar}>
        <BrandLogo size={72} />
        <Text style={[styles.brand, { color: theme.text }]}>{appName}</Text>
        {config.organisation.name ? <Text style={[styles.brandSub, { color: theme.textSoft }]}>{config.organisation.name}</Text> : null}
      </View>

      <GlassCard style={styles.card}>
        <Text style={[styles.heading, { color: theme.text }]}>{t('auth.login_title', { app: appName })}</Text>
        {reset === '1' && !error ? <Text accessibilityRole="alert" style={[styles.successBanner, { color: theme.accent, backgroundColor: theme.infoBg }]}>{t('auth.reset_success')}</Text> : null}
        {error ? <Text style={[styles.errorBanner, { color: theme.danger, backgroundColor: theme.dangerBg }]}>{error}</Text> : null}
        <NeuInput
          label={t('auth.identifier_label')}
          placeholder={t('auth.identifier_placeholder')}
          autoCapitalize="none"
          autoCorrect={false}
          keyboardType="email-address"
          value={identifier}
          onChangeText={setIdentifier}
        />
        <NeuInput label={t('common.password')} secureTextEntry value={password} onChangeText={setPassword} onSubmitEditing={submit} />
        <NeuButton title={busy ? t('auth.signing_in') : t('common.sign_in')} onPress={submit} loading={busy} disabled={!identifier.trim() || !password} />
        <Link href={'/forgot-password' as never} style={[styles.link, { color: theme.link }]} accessibilityRole="link">
          {t('auth.forgot_link')}
        </Link>
        <Link href="/register" style={[styles.link, { color: theme.link }]}>
          {t('auth.need_account')}
        </Link>
      </GlassCard>
    </Screen>
  );
}

const styles = StyleSheet.create({
  center: { justifyContent: 'center', alignItems: 'center' },
  toggles: { position: 'absolute', top: 16, right: 16, flexDirection: 'row' },
  logoBar: { alignItems: 'center', marginBottom: 24 },
  brand: { fontSize: FontSize.xl, fontFamily: Fonts.headingExtra, color: Colors.navy, marginTop: 12 },
  brandSub: { fontSize: FontSize.sm, fontFamily: Fonts.body, marginTop: 2 },
  card: { width: '100%', maxWidth: 420 },
  heading: { fontSize: FontSize.lg, fontFamily: Fonts.heading, marginBottom: 16 },
  errorBanner: {
    borderRadius: 12,
    padding: 10,
    marginBottom: 12,
    overflow: 'hidden',
    fontFamily: Fonts.body,
  },
  successBanner: {
    borderRadius: 12,
    padding: 10,
    marginBottom: 12,
    overflow: 'hidden',
    fontFamily: Fonts.body,
  },
  link: { color: Colors.teal, textAlign: 'center', marginTop: 6, paddingVertical: 12, fontSize: FontSize.sm, fontFamily: Fonts.bodySemi },
});
