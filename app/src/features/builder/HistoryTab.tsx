/**
 * The History tab (docs/p5/DESIGN.md 4.1, D45): every version of the form with its state and checksum, the
 * owner's approvals (append-only), and the requests about the form. Nothing here can be edited or deleted:
 * a published version is never changed (L106). Read-only, so it also works on a phone (L153).
 */
import { Link } from 'expo-router';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize } from '../../constants/theme';
import { useTheme } from '../../lib/theme';
import { GlassCard } from '../../ui/GlassCard';
import type { DesignFormDetail } from './api';
import { StateBadge } from './StateBadge';

const day = (iso: string | null | undefined) => (iso ? iso.slice(0, 10) : '');

export function HistoryTab({ detail }: { detail: DesignFormDetail }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const versions = detail.versions ?? [];
  const approvals = detail.approvals ?? [];
  const requests = detail.requests ?? [];
  return (
    <View>
      <GlassCard style={styles.card}>
        <Text style={[styles.title, { color: theme.text }]}>{t('builder.hist.versions')}</Text>
        {versions.length === 0 ? <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.hist.no_versions')}</Text> : null}
        {versions.map((v) => (
          <View key={v.version} style={[styles.row, { borderColor: theme.border }]}>
            <View style={styles.head}>
              <Text style={[styles.name, { color: theme.text }]}>{t('builder.hist.version', { v: v.version })}</Text>
              <StateBadge state={v.state} />
            </View>
            <Text style={[styles.meta, { color: theme.textSoft }]}>
              {v.published_at ? t('builder.hist.published_on', { date: day(v.published_at) }) : v.submitted_at ? t('builder.hist.submitted_on', { date: day(v.submitted_at), name: v.submitted_by?.name ?? '' }) : t('builder.hist.not_published')}
              {v.created_by ? ` · ${t('builder.hist.by', { name: v.created_by.name })}` : ''}
              {v.applies_from ? ` · ${t('builder.hist.applies_from', { date: v.applies_from })}` : ''}
            </Text>
            {v.checksum ? <Text style={[styles.mono, { color: theme.textSoft }]} selectable>{v.checksum.slice(0, 16)}</Text> : null}
          </View>
        ))}
      </GlassCard>

      <GlassCard style={styles.card}>
        <Text style={[styles.title, { color: theme.text }]}>{t('builder.hist.approvals')}</Text>
        <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.hist.approvals_hint')}</Text>
        {approvals.length === 0 ? <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.hist.no_approvals')}</Text> : null}
        {approvals.map((a) => (
          <View key={a.id} style={[styles.row, { borderColor: theme.border }]}>
            <Text style={[styles.name, { color: a.decision === 'approved' ? theme.good : theme.warnText }]}>
              {t(`builder.hist.decision.${a.decision}`)} · {t('builder.hist.version', { v: a.version })}
            </Text>
            <Text style={[styles.meta, { color: theme.textSoft }]}>
              {a.decided_by.name} · {a.unit.name} · {day(a.decided_at)}
              {a.decision === 'approved' ? ` · ${a.applies_to_current_period ? t('builder.hist.applies_current') : t('builder.hist.applies_next')}` : ''}
              {a.decision === 'approved' && !a.current ? ` · ${t('builder.hist.stale')}` : ''}
            </Text>
            {a.note ? <Text style={[styles.meta, { color: theme.text }]}>{a.note}</Text> : null}
          </View>
        ))}
      </GlassCard>

      <GlassCard style={styles.card}>
        <Text style={[styles.title, { color: theme.text }]}>{t('builder.hist.requests')}</Text>
        {requests.length === 0 ? <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.hist.no_requests')}</Text> : null}
        {requests.map((r) => (
          <View key={r.id} style={[styles.row, { borderColor: theme.border }]}>
            <Text style={[styles.name, { color: theme.text }]}>#{r.id} {r.title}</Text>
            <Text style={[styles.meta, { color: theme.textSoft }]}>
              {t(`builder.req.kind.${r.kind}`)} · {t(`builder.req.status.${r.status}`)} · {r.unit.name} · {day(r.created_at)}
            </Text>
          </View>
        ))}
      </GlassCard>

      <Link href={'/(app)/admin/system' as never} style={[styles.link, { color: theme.link }]}>{t('builder.hist.audit_link')}</Link>
    </View>
  );
}

const styles = StyleSheet.create({
  card: { marginBottom: 12 },
  title: { fontSize: FontSize.base, fontWeight: '800', marginBottom: 4 },
  hint: { fontSize: FontSize.sm, marginBottom: 6 },
  row: { borderTopWidth: 1, paddingVertical: 8 },
  head: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 },
  name: { fontSize: FontSize.sm, fontWeight: '800' },
  meta: { fontSize: FontSize.sm, marginTop: 2 },
  mono: { fontFamily: 'monospace', fontSize: FontSize.xs, marginTop: 2 },
  link: { fontSize: FontSize.sm, fontWeight: '700', paddingVertical: 8 },
});
