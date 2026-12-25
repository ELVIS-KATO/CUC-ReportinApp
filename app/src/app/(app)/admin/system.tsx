import { useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Platform, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize } from '../../../constants/theme';
import { useAuditLogs, type AuditLogRow, type CsvPreviewRow } from '../../../features/admin/api';
import { AuditDetail } from '../../../features/admin/AuditDetail';
import { pickFileWeb, postFile } from '../../../features/admin/upload';
import { importRowMessages } from '../../../features/structure/model';
import { api } from '../../../lib/api';
import { useAuth } from '../../../lib/auth';
import { useTheme } from '../../../lib/theme';
import { GlassCard } from '../../../ui/GlassCard';
import { Modal } from '../../../ui/Modal';
import { NeuButton } from '../../../ui/NeuButton';
import { Screen } from '../../../ui/Screen';
import { SegmentedControl } from '../../../ui/SegmentedControl';
import { SkeletonBlock } from '../../../ui/states';

export default function AdminSystem() {
  const { can } = useAuth();
  const { t } = useTranslation();
  const { theme } = useTheme();
  const TABS = [
    { value: 'audit', label: t('admin.audit_log'), perm: 'audit.view' },
    { value: 'import', label: t('admin.church_import'), perm: 'settings.manage' },
    { value: 'support', label: t('admin.purge_title'), perm: 'data.purge' },
  ];
  const tabs = TABS.filter((tb) => can(tb.perm));
  const params = useLocalSearchParams<{ tab?: string }>();
  const [tab, setTab] = useState(() =>
    tabs.some((tb) => tb.value === params.tab) ? (params.tab as string) : (tabs[0]?.value ?? 'audit'));

  return (
    <Screen>
      <Text style={[styles.title, { color: theme.text }]}>{t('admin.system_title')}</Text>
      <SegmentedControl options={tabs} value={tab} onChange={setTab} />
      <View style={{ height: 12 }} />
      {tab === 'audit' ? <AuditTab /> : null}
      {tab === 'import' ? <ImportTab /> : null}
      {tab === 'support' ? <SupportTab /> : null}
    </Screen>
  );
}

function AuditTab() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [action, setAction] = useState('');
  const [page, setPage] = useState(1);
  const { data, isLoading } = useAuditLogs({ action: action || undefined, page });
  const [open, setOpen] = useState<AuditLogRow | null>(null);

  return (
    <>
      <TextInput
        value={action}
        onChangeText={(v) => { setAction(v); setPage(1); }}
        placeholder={t('admin.audit_filter_placeholder')}
        placeholderTextColor={theme.textSoft}
        style={[styles.input, { color: theme.text, backgroundColor: theme.inputBg, borderColor: theme.glassBorder }]}
        accessibilityLabel={t('admin.audit_filter_placeholder')}
      />
      {isLoading ? <SkeletonBlock lines={5} /> : null}
      {(data?.data ?? []).map((l) => (
        <Pressable key={l.id} accessibilityRole="button" accessibilityLabel={`${l.action}: ${t('builder.audit.open')}`} onPress={() => setOpen(l)}>
          <GlassCard style={styles.row}>
            <Text style={[styles.name, { color: theme.text }]}>{l.action}</Text>
            <Text style={[styles.meta, { color: theme.textSoft }]}>{l.user?.name ?? t('admin.system_actor')}{l.subject_type ? ` · ${l.subject_type}#${l.subject_id}` : ''} · {l.created_at}</Text>
          </GlassCard>
        </Pressable>
      ))}
      <AuditDetail row={open} onClose={() => setOpen(null)} />
      <View style={styles.btnRow}>
        <NeuButton title={t('common.prev')} disabled={page <= 1} onPress={() => setPage((p) => p - 1)} />
        <Text style={[styles.meta, { color: theme.textSoft }]}>{t('common.page_x_of_y', { page, total: data?.meta?.last_page ?? 1 })}</Text>
        <NeuButton title={t('common.next')} disabled={page >= (data?.meta?.last_page ?? 1)} onPress={() => setPage((p) => p + 1)} />
      </View>
    </>
  );
}

function ImportTab() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [rows, setRows] = useState<CsvPreviewRow[] | null>(null);
  const [stats, setStats] = useState<string | null>(null);
  const [err, setErr] = useState<string | null>(null);
  const [file, setFile] = useState<File | null>(null);
  const [busy, setBusy] = useState(false);

  const pick = async () => {
    const f = await pickFileWeb('.csv,text/csv');
    if (!f) return;
    setFile(f);
    setStats(null);
    setErr(null);
    setBusy(true);
    try {
      const res = await postFile<{ rows: CsvPreviewRow[] }>('admin/churches/import', 'file', f, { dry_run: '1' });
      setRows(res.rows);
    } catch (e) {
      setErr(e instanceof Error ? e.message : t('admin.preview_failed'));
    } finally {
      setBusy(false);
    }
  };

  const commit = async () => {
    if (!file) return;
    setBusy(true);
    try {
      const res = await postFile<{ stats: { created: number; updated: number; skipped: number } }>('admin/churches/import', 'file', file, { dry_run: '0' });
      setStats(t('admin.import_stats', res.stats));
      setRows(null);
      setFile(null);
    } catch (e) {
      setErr(e instanceof Error ? e.message : t('admin.import_failed'));
    } finally {
      setBusy(false);
    }
  };

  return (
    <GlassCard style={styles.card}>
      <Text style={[styles.section, { color: theme.text }]}>{t('admin.church_import')}</Text>
      <Text style={[styles.meta, { color: theme.textSoft }]}>{t('admin.import_columns_hint')}</Text>
      <View style={styles.btnRow}>
        <NeuButton title={busy ? t('admin.checking') : t('admin.choose_csv')} onPress={() => void pick()} disabled={busy || Platform.OS !== 'web'} />
        {rows ? <NeuButton title={t('admin.commit_rows', { count: rows.filter((r) => r.ok).length })} onPress={() => void commit()} disabled={busy} /> : null}
      </View>
      {Platform.OS !== 'web' ? <Text style={[styles.meta, { color: theme.textSoft }]}>{t('admin.csv_web_only')}</Text> : null}
      {stats ? <Text style={styles.ok}>{stats}</Text> : null}
      {err ? <Text style={styles.error}>{err}</Text> : null}
      {(rows ?? []).map((r) => (
        <View key={r.line} style={styles.csvRow}>
          <Text style={[styles.meta, { flex: 3, color: theme.textSoft }]}>{r.line}. {r.church_name} {r.district ? `(${r.district})` : ''}</Text>
          <Text style={[styles.meta, { flex: 2 }, r.ok ? styles.ok : styles.error]}>
            {r.ok ? r.action : importRowMessages(r, (k) => t(k)).join(' ')}
          </Text>
        </View>
      ))}
    </GlassCard>
  );
}

function SupportTab() {
  const { can } = useAuth();
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [purge, setPurge] = useState<{ type: string; id: string } | null>(null);
  const [confirm, setConfirm] = useState('');
  const [msg, setMsg] = useState<string | null>(null);
  const [err, setErr] = useState<string | null>(null);

  const inputStyle = [styles.input, { color: theme.text, backgroundColor: theme.inputBg, borderColor: theme.glassBorder }];

  return (
    <>
      {can('data.purge') ? (
        <GlassCard style={styles.card}>
          <Text style={[styles.section, { color: theme.text }]}>{t('admin.purge_title')}</Text>
          <Text style={[styles.meta, { color: theme.textSoft }]}>{t('admin.purge_hint')}</Text>
          <View style={styles.btnRow}>
            {(['users', 'submissions', 'churches'] as const).map((type) => (
              <Pressable key={type} onPress={() => setPurge({ type, id: '' })} style={[styles.chip, { borderColor: theme.glassBorder }]} accessibilityRole="button">
                <Text style={[styles.chipText, { color: theme.textSoft }]}>{t(`admin.purge_${type}`)}</Text>
              </Pressable>
            ))}
          </View>
        </GlassCard>
      ) : null}
      {msg ? <Text style={styles.ok}>{msg}</Text> : null}
      {err ? <Text style={styles.error}>{err}</Text> : null}
      <Modal visible={purge !== null} title={t('admin.purge_modal_title', { type: purge?.type })} onClose={() => { setPurge(null); setConfirm(''); }}>
        <TextInput value={purge?.id ?? ''} onChangeText={(v) => setPurge((p) => p && { ...p, id: v })} placeholder={t('admin.purge_id_placeholder')} placeholderTextColor={theme.textSoft} style={inputStyle} keyboardType="number-pad" />
        <TextInput value={confirm} onChangeText={setConfirm} placeholder={t('admin.purge_confirm_placeholder')} placeholderTextColor={theme.textSoft} style={inputStyle} autoCapitalize="characters" />
        <NeuButton title={t('admin.purge_forever')} disabled={confirm !== 'PERMANENTLY DELETE' || !purge?.id} onPress={() => {
          setErr(null);
          api('admin/purge', { method: 'POST', body: { type: purge!.type, id: Number(purge!.id), confirm } })
            .then(() => { setMsg(t('admin.purged')); setPurge(null); setConfirm(''); })
            .catch((e) => setErr(e.message));
        }} />
      </Modal>
    </>
  );
}

const styles = StyleSheet.create({
  title: { fontSize: FontSize.xl, fontWeight: '800', marginBottom: 10 },
  section: { fontWeight: '800', marginBottom: 6 },
  card: { padding: 14, marginBottom: 12 },
  input: {
    borderWidth: 1, borderRadius: 12, paddingHorizontal: 12,
    paddingVertical: 10, marginBottom: 8,
  },
  row: { marginBottom: 8 },
  csvRow: { flexDirection: 'row', gap: 8, paddingVertical: 4 },
  name: { fontWeight: '700' },
  meta: { fontSize: FontSize.sm },
  btnRow: { flexDirection: 'row', gap: 12, marginTop: 10, alignItems: 'center' },
  chip: { minHeight: 44, justifyContent: 'center', borderWidth: 1, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 6 },
  chipText: { fontSize: FontSize.xs, fontWeight: '600' },
  ok: { color: Colors.teal, fontWeight: '700', marginTop: 8 },
  error: { color: Colors.danger, marginTop: 8 },
});
