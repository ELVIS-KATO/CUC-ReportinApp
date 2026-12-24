import { useCallback, useEffect, useState } from 'react';
import { Alert, Pressable, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize, Fonts, Radius, statusTone } from '../../constants/theme';
import { api, ApiError } from '../../lib/api';
import { useTheme } from '../../lib/theme';
import { GlassCard } from '../../ui/GlassCard';
import { PageHeader } from '../../ui/PageHeader';
import { Screen } from '../../ui/Screen';

type PendingRegistration = {
  id: number;
  name: string;
  email: string;
  phone: string;
  requested_at: string | null;
  district: string | null;
  zone: string | null;
  position: string | null;
  conflict: boolean;
  zone_type?: string | null;
  claims_zone_leadership?: boolean;
  zone_leadership_conflict?: boolean;
};

export default function Approvals() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const warnTone = statusTone('due_soon', theme);
  const [rows, setRows] = useState<PendingRegistration[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);

  const load = useCallback(async () => {
    setError(null);
    try {
      const data = await api<{ data: PendingRegistration[] }>('registrations');
      setRows(data.data);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t('approvals.load_failed'));
    }
  }, [t]);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- async load populates state
    load();
  }, [load]);

  async function decide(id: number, action: 'approve' | 'reject') {
    setBusyId(id);
    try {
      if (action === 'approve') {
        await api(`registrations/${id}/approve`, { method: 'POST' });
      } else {
        await api(`registrations/${id}/reject`, { method: 'POST', body: {} });
      }
      setRows((current) => current.filter((r) => r.id !== id));
    } catch (e) {
      const message = e instanceof ApiError ? e.message : t('approvals.action_failed');
      if (typeof Alert !== 'undefined' && Alert.alert) Alert.alert('Registration', message);
      setError(message);
      await load();
    } finally {
      setBusyId(null);
    }
  }

  return (
    <Screen>
      <View style={styles.page}>
        <PageHeader title={t('approvals.heading')} description={t('approvals.description')} />
        {error ? <Text accessibilityRole="alert" style={[styles.errorBanner, { color: theme.danger, backgroundColor: theme.dangerBg }]}>{error}</Text> : null}
        {rows.length === 0 && !error ? (
          <GlassCard>
            <Text style={[styles.empty, { color: theme.textSoft }]}>{t('approvals.empty')}</Text>
          </GlassCard>
        ) : null}
        {rows.map((r) => (
          <GlassCard key={r.id} style={styles.card}>
            <View style={styles.rowTop}>
              <Text style={[styles.name, { color: theme.text }]}>{r.name}</Text>
              {r.conflict ? <Text style={[styles.conflictBadge, { color: warnTone.fg, backgroundColor: warnTone.bg }]}>{t('approvals.conflict')}</Text> : null}
              {r.zone_leadership_conflict ? <Text style={[styles.conflictBadge, { color: warnTone.fg, backgroundColor: warnTone.bg }]}>{t('approvals.leadership_conflict')}</Text> : null}
            </View>
            <Text style={[styles.detail, { color: theme.text }]}>
              {r.position === 'district_pastor' ? t('auth.position_district_pastor') : t('auth.position_associate')} — {r.district} ({r.zone})
            </Text>
            {r.claims_zone_leadership ? (
              <Text style={[styles.detail, { color: theme.text }]}>
                {r.zone_type === 'station' ? t('approvals.claims_station_director') : t('approvals.claims_zone_leader')}
              </Text>
            ) : null}
            <Text style={[styles.detail, { color: theme.text }]}>
              {r.email} · {r.phone}
            </Text>
            {r.requested_at ? <Text style={[styles.detailSoft, { color: theme.textSoft }]}>{t('approvals.requested', { date: new Date(r.requested_at).toLocaleDateString() })}</Text> : null}
            <View style={styles.actions}>
              <Pressable
                accessibilityRole="button"
                disabled={busyId === r.id}
                onPress={() => decide(r.id, 'approve')}
                style={[styles.actionButton, styles.approveButton]}
              >
                <Text style={styles.actionTextLight}>{t('approvals.approve')}</Text>
              </Pressable>
              <Pressable
                accessibilityRole="button"
                disabled={busyId === r.id}
                onPress={() => decide(r.id, 'reject')}
                style={[styles.actionButton, styles.rejectButton]}
              >
                <Text style={styles.actionTextLight}>{t('approvals.reject')}</Text>
              </Pressable>
            </View>
          </GlassCard>
        ))}
      </View>
    </Screen>
  );
}

const styles = StyleSheet.create({
  page: { width: '100%', maxWidth: 880, alignSelf: 'center' },
  card: { marginBottom: 14 },
  rowTop: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8, flexWrap: 'wrap' },
  name: { fontSize: FontSize.base, fontFamily: Fonts.bodySemi },
  conflictBadge: {
    fontSize: FontSize.xs,
    fontWeight: '700',
    paddingHorizontal: 10,
    paddingVertical: 4,
    borderRadius: 999,
    overflow: 'hidden',
  },
  detail: { fontSize: FontSize.sm, fontFamily: Fonts.body, marginTop: 4 },
  detailSoft: { fontSize: FontSize.xs, fontFamily: Fonts.body, marginTop: 4 },
  actions: { flexDirection: 'row', gap: 10, marginTop: 12 },
  actionButton: {
    borderRadius: Radius.control,
    minHeight: 44,
    justifyContent: 'center',
    paddingHorizontal: 18,
    minWidth: 110,
    alignItems: 'center',
  },
  approveButton: { backgroundColor: Colors.success },
  rejectButton: { backgroundColor: Colors.danger },
  actionTextLight: { color: Colors.white, fontFamily: Fonts.bodySemi, fontSize: FontSize.sm },
  empty: { fontSize: FontSize.base, fontFamily: Fonts.body, textAlign: 'center' },
  errorBanner: {
    borderRadius: 12,
    padding: 10,
    marginBottom: 12,
    overflow: 'hidden',
  },
});
