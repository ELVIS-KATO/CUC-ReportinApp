import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize, Fonts } from '../../constants/theme';
import { downloadExport } from '../../features/reports/download';
import { api, ApiError } from '../../lib/api';
import { useTheme } from '../../lib/theme';
import { GlassCard } from '../../ui/GlassCard';
import { NeuButton } from '../../ui/NeuButton';
import { Screen } from '../../ui/Screen';
import { EmptyState, ErrorState, OfflineBanner, SkeletonBlock } from '../../ui/states';

type Backup = {
  id: number;
  path: string;
  size: number;
  created_at: string | null;
  downloaded_at: string | null;
};

/** Backups — list, run now, download (perm backups.manage; menu hides it otherwise). */
export default function BackupsScreen() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const qc = useQueryClient();
  const { data, isLoading, error, refetch } = useQuery({
    queryKey: ['backups'],
    queryFn: () => api<{ data: Backup[] }>('backups'),
    select: (d) => ({
      data: d.data,
      stale: d.data.length === 0 ||
        (d.data[0].created_at != null && Date.now() - new Date(d.data[0].created_at).getTime() > 7 * 86_400_000),
    }),
  });
  const run = useMutation({
    mutationFn: () => api<{ backup: Backup }>('backups', { method: 'POST', body: {} }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['backups'] }),
  });

  const backups = data?.data ?? [];
  const stale = data?.stale ?? false;

  return (
    <Screen>
      <Text style={[styles.title, { color: theme.text }]}>{t('backups.title')}</Text>

      {stale && !isLoading ? (
        <GlassCard style={[styles.warn, { borderColor: theme.warnBorder }]}>
          <Text style={styles.warnText}>
            {backups.length === 0 ? t('backups.none_ever') : t('backups.stale')}
          </Text>
        </GlassCard>
      ) : null}

      <View style={styles.actions}>
        <NeuButton title={run.isPending ? t('backups.backing_up') : t('backups.take_backup')} disabled={run.isPending} onPress={() => run.mutate()} />
      </View>
      {run.isError ? <ErrorState message={run.error.message} /> : null}

      {error instanceof ApiError && error.status === 0 ? <OfflineBanner /> : null}
      {isLoading ? <SkeletonBlock lines={5} /> : null}
      {error && !(error instanceof ApiError && error.status === 0) ? (
        <ErrorState message={error.message} onRetry={() => void refetch()} />
      ) : null}
      {!isLoading && !error && backups.length === 0 ? (
        <EmptyState title={t('backups.empty')} hint={t('backups.empty_hint')} />
      ) : null}

      {backups.map((b) => (
        <GlassCard key={b.id} style={styles.row}>
          <View style={{ flex: 1 }}>
            <Text style={[styles.name, { color: theme.text }]}>{b.path.split('/').pop()}</Text>
            <Text style={[styles.meta, { color: theme.textSoft }]}>
              {b.created_at?.slice(0, 16).replace('T', ' ') ?? ''} · {(b.size / 1024 / 1024).toFixed(2)} MB
              {b.downloaded_at ? ` · ${t('backups.downloaded', { date: b.downloaded_at.slice(0, 10) })}` : ''}
            </Text>
          </View>
          <NeuButton
            title={t('backups.download')}
            variant="secondary"
            onPress={() => void downloadExport(`backups/${b.id}/download`, b.path.split('/').pop() ?? 'backup.sql.gz')}
          />
        </GlassCard>
      ))}
    </Screen>
  );
}

const styles = StyleSheet.create({
  title: { fontSize: FontSize.lg, fontFamily: Fonts.headingExtra, marginBottom: 12 },
  warn: { marginBottom: 12 },
  warnText: { color: Colors.warning, fontFamily: Fonts.bodySemi },
  actions: { flexDirection: 'row', gap: 10, marginBottom: 12 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 10 },
  name: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm },
  meta: { fontSize: FontSize.xs, fontFamily: Fonts.body, marginTop: 2 },
});
