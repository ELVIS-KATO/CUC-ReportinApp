import { useRouter } from 'expo-router';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize } from '../../../../constants/theme';
import { RequestCard } from '../../../../features/requests/RequestCard';
import { useFormRequests, useReviews } from '../../../../features/requests/api';
import { useAuth } from '../../../../lib/auth';
import { useTheme } from '../../../../lib/theme';
import { GlassCard } from '../../../../ui/GlassCard';
import { NeuButton } from '../../../../ui/NeuButton';
import { PageHeader } from '../../../../ui/PageHeader';
import { Screen } from '../../../../ui/Screen';
import { EmptyState, ErrorState, SkeletonBlock } from '../../../../ui/states';

/** A department's or office's form requests, and the versions waiting for its approval (D4, D27, L141). */
export default function FormRequests() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { can } = useAuth();
  const router = useRouter();
  const allowed = can('forms.request');
  const requests = useFormRequests();
  const reviews = useReviews();

  if (!allowed) {
    return <Screen><EmptyState title={t('admin.no_access')} hint={t('builder.req.no_access_hint')} /></Screen>;
  }

  return (
    <Screen>
      <PageHeader
        title={t('builder.req.title')}
        description={t('builder.req.description')}
        actions={<NeuButton title={t('builder.req.new')} onPress={() => router.push('/(app)/requests/forms/new' as never)} />}
      />

      <Text style={[styles.section, { color: theme.text }]}>{t('builder.req.waiting')}</Text>
      {reviews.isLoading ? <SkeletonBlock lines={2} /> : null}
      {reviews.isError ? <ErrorState message={t('builder.req.load_failed')} onRetry={() => reviews.refetch()} /> : null}
      {reviews.data?.length === 0 ? <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.req.nothing_waiting')}</Text> : null}
      {reviews.data?.map((r) => (
        <Pressable key={r.version_id} accessibilityRole="button" accessibilityLabel={`${r.form.name}: ${t('builder.review.open')}`} onPress={() => router.push(`/(app)/reviews/forms/${r.version_id}` as never)}>
          <GlassCard style={styles.card}>
            <Text style={[styles.name, { color: theme.text }]}>{r.form.name} · {t('builder.hist.version', { v: r.version })}</Text>
            <Text style={[styles.hint, { color: theme.textSoft }]}>
              {r.request ? `${r.request.title} · ` : ''}{r.submitted_at ? t('builder.hist.submitted_on', { date: r.submitted_at.slice(0, 10), name: r.submitted_by?.name ?? '' }) : ''}
            </Text>
            <Text style={[styles.hint, { color: r.approval?.current ? theme.good : theme.warnText, fontWeight: '700' }]}>
              {r.approval?.current ? t('builder.review.approved_waiting') : t('builder.review.needs_decision')}
            </Text>
          </GlassCard>
        </Pressable>
      ))}

      <Text style={[styles.section, { color: theme.text, marginTop: 16 }]}>{t('builder.req.yours')}</Text>
      {requests.isLoading ? <SkeletonBlock lines={4} /> : null}
      {requests.isError ? <ErrorState message={t('builder.req.load_failed')} onRetry={() => requests.refetch()} /> : null}
      {requests.data?.length === 0 ? <EmptyState title={t('builder.req.none')} hint={t('builder.req.none_hint')} /> : null}
      {requests.data?.map((r) => <RequestCard key={r.id} request={r} />)}
      <View style={{ height: 24 }} />
    </Screen>
  );
}

const styles = StyleSheet.create({
  section: { fontSize: FontSize.base, fontWeight: '800', marginBottom: 8 },
  card: { marginBottom: 10 },
  name: { fontSize: FontSize.base, fontWeight: '800' },
  hint: { fontSize: FontSize.sm, marginTop: 2 },
});
