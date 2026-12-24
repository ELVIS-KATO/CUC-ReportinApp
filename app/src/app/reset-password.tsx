import { Link, router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { StyleSheet, Text } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize, Fonts } from '../constants/theme';
import { api, ApiError } from '../lib/api';
import { isValidPassword, passwordErrorText, passwordRuleText } from '../lib/passwordRule';
import { useTheme } from '../lib/theme';
import { GlassCard } from '../ui/GlassCard';
import { NeuButton } from '../ui/NeuButton';
import { NeuInput } from '../ui/NeuInput';
import { Screen } from '../ui/Screen';

const first = (v: string | string[] | undefined) => (Array.isArray(v) ? v[0] : v) ?? '';

/** Public screen reached from the emailed link: /reset-password?token=…&email=… */
export default function ResetPassword() {
  const params = useLocalSearchParams<{ token?: string; email?: string }>();
  const token = first(params.token);
  const email = first(params.email);
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [password, setPassword] = useState('');
  const [confirm, setConfirm] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});
  const [busy, setBusy] = useState(false);
  const [linkExpired, setLinkExpired] = useState(false);

  const linkOk = token !== '' && email !== '';

  async function submit() {
    setError(null);
    setFieldErrors({});
    setLinkExpired(false);
    setBusy(true);
    try {
      await api('auth/reset-password', {
        method: 'POST',
        auth: false,
        body: { email, token, password, password_confirmation: confirm },
      });
      router.replace({ pathname: '/login', params: { reset: '1' } } as never);
    } catch (e) {
      if (e instanceof ApiError) {
        setError(e.message);
        setLinkExpired(e.code === 'invalid_reset_token');
        if (e.fields) setFieldErrors(e.fields);
      } else setError(t('common.error_generic'));
    } finally {
      setBusy(false);
    }
  }

  return (
    <Screen style={styles.center}>
      <GlassCard style={styles.card}>
        <Text accessibilityRole="header" style={[styles.heading, { color: theme.text }]}>{t('auth.reset_title')}</Text>
        {linkOk ? (
          <>
            <Text style={[styles.body, { color: theme.textSoft }]}>{t('auth.reset_body', { email })}</Text>
            {error ? <Text accessibilityRole="alert" style={[styles.errorBanner, { color: theme.danger, backgroundColor: theme.dangerBg }]}>{error}</Text> : null}
            {linkExpired ? (
              <Link href={'/forgot-password' as never} style={[styles.link, { color: theme.link }]} accessibilityRole="link">
                {t('auth.reset_request_new')}
              </Link>
            ) : null}
            <NeuInput
              label={t('common.new_password')}
              accessibilityLabel={t('common.new_password')}
              secureTextEntry
              autoComplete="new-password"
              value={password}
              onChangeText={setPassword}
              error={fieldErrors.password?.[0] ?? passwordErrorText(password, t)}
              hint={passwordRuleText(t)}
            />
            <NeuInput
              label={t('common.confirm_password')}
              accessibilityLabel={t('common.confirm_password')}
              secureTextEntry
              autoComplete="new-password"
              value={confirm}
              onChangeText={setConfirm}
              error={confirm && password !== confirm ? t('auth.passwords_mismatch') : fieldErrors.password_confirmation?.[0]}
              onSubmitEditing={() => isValidPassword(password) && password === confirm && void submit()}
            />
            <NeuButton
              title={t('auth.reset_submit')}
              onPress={() => void submit()}
              loading={busy}
              disabled={!isValidPassword(password) || password !== confirm}
            />
          </>
        ) : (
          <>
            <Text accessibilityRole="alert" style={[styles.errorBanner, { color: theme.danger, backgroundColor: theme.dangerBg }]}>{t('auth.reset_invalid_link')}</Text>
            <Link href={'/forgot-password' as never} style={[styles.link, { color: theme.link }]} accessibilityRole="link">
              {t('auth.reset_request_new')}
            </Link>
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
