import { Redirect, router } from 'expo-router';
import { useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize, Fonts } from '../constants/theme';
import { api, ApiError } from '../lib/api';
import { useAuth } from '../lib/auth';
import { useConfig } from '../lib/ConfigProvider';
import { formatDateTime } from '../lib/format';
import { homeFor } from '../lib/session';
import { isValidPassword, passwordErrorText, passwordRuleText } from '../lib/passwordRule';
import { useTheme } from '../lib/theme';
import { BrandLogo } from '../ui/BrandLogo';
import { GlassCard } from '../ui/GlassCard';
import { LanguageToggle } from '../ui/LanguageToggle';
import { NeuButton } from '../ui/NeuButton';
import { NeuInput } from '../ui/NeuInput';
import { Screen } from '../ui/Screen';
import { ThemeToggle } from '../ui/ThemeToggle';

/** Server codes this screen words itself (so Luganda works); anything else shows the server message. */
const KNOWN_ERRORS = ['current_password_wrong', 'password_unchanged', 'too_many_requests'] as const;

/**
 * "Choose a new password" (D76). The IT admin set a temporary password; until the user replaces
 * it the API answers nothing else, so this screen cannot be skipped: the only ways out are a new
 * password or signing out.
 */
export default function ChangePasswordScreen() {
  const { user, loading, refresh, signOut } = useAuth();
  const { t, i18n } = useTranslation();
  const { appName } = useConfig();
  const { theme } = useTheme();
  const [current, setCurrent] = useState('');
  const [next, setNext] = useState('');
  const [confirm, setConfirm] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});
  const [busy, setBusy] = useState(false);

  if (loading) return null;
  // Nothing to change (signed out, or already done): go where the account belongs.
  if (!user || !user.must_change_password) return <Redirect href={homeFor(user) as never} />;

  const mismatch = confirm !== '' && next !== confirm;
  const canSubmit = !busy && current !== '' && isValidPassword(next) && next === confirm;

  const submit = async () => {
    if (!canSubmit) return;
    setBusy(true);
    setError(null);
    setFieldErrors({});
    try {
      await api('auth/password', { method: 'POST', body: { current_password: current, password: next, password_confirmation: confirm } });
      // The refreshed profile clears the flag; the guard above then opens the app.
      await refresh();
    } catch (e) {
      if (e instanceof ApiError) {
        const known = KNOWN_ERRORS.find((code) => code === e.code);
        setError(known ? t(`auth.change_password_error.${known}`) : e.message);
        if (e.fields) setFieldErrors(e.fields);
      } else {
        setError(t('common.error_generic'));
      }
    } finally {
      setBusy(false);
    }
  };

  const leave = async () => {
    await signOut();
    router.replace('/login');
  };

  const expires = user.password_temporary_until ? formatDateTime(user.password_temporary_until, i18n.language) : '';

  return (
    <Screen style={styles.center}>
      <View style={styles.toggles}>
        <LanguageToggle />
        <ThemeToggle />
      </View>
      <View style={styles.logoBar}>
        <BrandLogo size={56} />
        <Text style={[styles.brand, { color: theme.text }]}>{appName}</Text>
      </View>

      <GlassCard style={styles.card}>
        <Text accessibilityRole="header" style={[styles.heading, { color: theme.text }]}>{t('auth.change_password_title')}</Text>
        <Text style={[styles.body, { color: theme.textSoft }]}>{t('auth.change_password_body')}</Text>
        <Text style={[styles.account, { color: theme.text }]}>{t('auth.change_password_signed_in_as', { name: user.name })}</Text>
        {expires ? <Text style={[styles.body, { color: theme.textSoft }]}>{t('auth.change_password_expires', { date: expires })}</Text> : null}
        {error ? <Text accessibilityRole="alert" style={styles.errorBanner}>{error}</Text> : null}

        <NeuInput
          label={t('auth.change_password_current')}
          accessibilityLabel={t('auth.change_password_current')}
          secureTextEntry
          autoComplete="current-password"
          autoCapitalize="none"
          value={current}
          onChangeText={setCurrent}
          error={fieldErrors.current_password?.[0]}
        />
        <NeuInput
          label={t('common.new_password')}
          accessibilityLabel={t('common.new_password')}
          secureTextEntry
          autoComplete="new-password"
          autoCapitalize="none"
          value={next}
          onChangeText={setNext}
          error={fieldErrors.password?.[0] ?? passwordErrorText(next, t)}
          hint={passwordRuleText(t)}
        />
        <Text style={[styles.hint, { color: theme.textSoft }]}>{t('auth.change_password_different')}</Text>
        <NeuInput
          label={t('common.confirm_password')}
          accessibilityLabel={t('common.confirm_password')}
          secureTextEntry
          autoComplete="new-password"
          autoCapitalize="none"
          value={confirm}
          onChangeText={setConfirm}
          error={mismatch ? t('auth.passwords_mismatch') : fieldErrors.password_confirmation?.[0]}
          onSubmitEditing={() => void submit()}
        />
        <NeuButton title={t('auth.change_password_submit')} onPress={() => void submit()} loading={busy} disabled={!canSubmit} />
        <View style={styles.gap} />
        <NeuButton title={t('common.sign_out')} variant="secondary" onPress={() => void leave()} disabled={busy} />
      </GlassCard>
    </Screen>
  );
}

const styles = StyleSheet.create({
  center: { justifyContent: 'center', alignItems: 'center' },
  toggles: { position: 'absolute', top: 16, right: 16, flexDirection: 'row' },
  logoBar: { alignItems: 'center', marginBottom: 20, marginTop: 48 },
  brand: { fontSize: FontSize.lg, fontFamily: Fonts.headingExtra, marginTop: 10 },
  card: { width: '100%', maxWidth: 440 },
  heading: { fontSize: FontSize.lg, fontFamily: Fonts.heading, marginBottom: 8 },
  body: { fontSize: FontSize.sm, fontFamily: Fonts.body, lineHeight: 20, marginBottom: 12 },
  account: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi, marginBottom: 12 },
  hint: { fontSize: FontSize.xs, fontFamily: Fonts.body, marginTop: -8, marginBottom: 12, lineHeight: 18 },
  gap: { height: 10 },
  errorBanner: {
    color: Colors.danger,
    backgroundColor: 'rgba(179, 38, 30, 0.08)',
    borderRadius: 12,
    padding: 10,
    marginBottom: 12,
    overflow: 'hidden',
    fontFamily: Fonts.body,
  },
});
