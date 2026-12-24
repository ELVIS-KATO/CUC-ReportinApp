import { router, useLocalSearchParams } from 'expo-router';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts } from '../../../constants/theme';
import { useVerify } from '../../../features/forms/paper/api';
import { printDateTime } from '../../../features/forms/paper/layout';
import { PaperViewer } from '../../../features/forms/paper/PaperViewer';
import { isPlausibleToken, verifyState } from '../../../features/forms/paper/verify';
import { useTheme } from '../../../lib/theme';
import { GlassCard } from '../../../ui/GlassCard';
import { NeuButton } from '../../../ui/NeuButton';
import { Screen } from '../../../ui/Screen';
import { ErrorState, OfflineBanner, SkeletonBlock } from '../../../ui/states';

/**
 * Verify page (D13, L112): the QR code or link on a printed report opens here. Needs sign-in (the shell sends a
 * signed-out visitor to sign in and back). It shows "Verified copy" with the reference, version and sent date and the
 * paper of that exact version, only to someone who may see the report; anyone else, and any unknown code, gets the
 * same plain "not available to you".
 */
export default function VerifyScreen() {
  const { token } = useLocalSearchParams<{ token: string }>();
  const { t } = useTranslation();
  const { theme } = useTheme();
  const plausible = isPlausibleToken(token);
  const query = useVerify(plausible ? token : undefined);
  const state = plausible ? verifyState({ data: query.data, error: query.error, isLoading: query.isLoading }) : ({ kind: 'not_available' } as const);

  if (state.kind === 'loading') return <Screen><SkeletonBlock height={240} /></Screen>;
  if (state.kind === 'offline') return <Screen><OfflineBanner /></Screen>;
  if (state.kind === 'error') return <Screen><ErrorState message={state.message} onRetry={() => void query.refetch()} /></Screen>;
  if (state.kind === 'not_available') {
    return (
      <Screen>
        <GlassCard>
          <Text style={[styles.title, { color: theme.text }]}>{t('verify.not_available_title')}</Text>
          <Text style={[styles.text, { color: theme.textSoft }]}>{t('verify.not_available')}</Text>
          <NeuButton title={t('verify.back_home')} variant="secondary" onPress={() => router.replace('/(app)/dashboard' as never)} />
        </GlassCard>
      </Screen>
    );
  }

  const v = query.data!.verify;
  const paper = query.data!.paper;
  return (
    <Screen>
      <GlassCard style={{ marginBottom: 12 }}>
        <Text style={[styles.badge, { color: theme.good }]} accessibilityRole="header">✓ {t('verify.verified_copy')}</Text>
        <Text style={[styles.title, { color: theme.text }]}>{v.form.name}</Text>
        <View style={styles.facts}>
          <Fact label={t('verify.reference')} value={v.reference_no ?? '—'} />
          <Fact label={t('verify.version')} value={String(v.revision)} />
          <Fact label={t('verify.sent')} value={printDateTime(v.sent_at) ?? '—'} />
          {v.period ? <Fact label={t('verify.period')} value={v.period} /> : null}
          {v.subject ? <Fact label={t('verify.subject')} value={v.subject} /> : null}
        </View>
        {state.kind === 'verified' && !state.latest ? (
          <View style={[styles.notice, { borderColor: theme.warnBorder }]} accessibilityRole="alert">
            <Text style={[styles.noticeText, { color: theme.warnText }]}>
              {t('verify.not_latest', { version: state.version, latest: state.latestVersion })}
            </Text>
          </View>
        ) : null}
        <NeuButton title={t('verify.open_report')} variant="secondary" onPress={() => router.push(`/(app)/reports/${v.submission_id}` as never)} />
      </GlassCard>
      <PaperViewer paper={paper} />
    </Screen>
  );
}

function Fact({ label, value }: { label: string; value: string }) {
  const { theme } = useTheme();
  return (
    <View style={styles.fact}>
      <Text style={[styles.factLabel, { color: theme.textSoft }]}>{label}</Text>
      <Text style={[styles.factValue, { color: theme.text }]}>{value}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  badge: { fontFamily: Fonts.heading, fontSize: FontSize.base },
  title: { fontFamily: Fonts.headingExtra, fontSize: FontSize.lg, marginVertical: 6 },
  text: { fontFamily: Fonts.body, fontSize: FontSize.sm, marginBottom: 12 },
  facts: { flexDirection: 'row', flexWrap: 'wrap', gap: 16, marginBottom: 10 },
  fact: { minWidth: 120 },
  factLabel: { fontFamily: Fonts.body, fontSize: FontSize.xs },
  factValue: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm },
  notice: { borderWidth: 1, borderRadius: 8, padding: 10, marginBottom: 10 },
  noticeText: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm },
});
