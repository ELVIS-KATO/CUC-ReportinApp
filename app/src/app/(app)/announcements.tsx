import { useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize } from '../../constants/theme';
import { useAdminAnnouncements, useAdminMutation, useOrgDirectory } from '../../features/admin/api';
import { AnnouncementInbox } from '../../features/announcements/Inbox';
import { api } from '../../lib/api';
import { useAuth } from '../../lib/auth';
import { useTheme } from '../../lib/theme';
import { GlassCard } from '../../ui/GlassCard';
import { InlineMessage } from '../../ui/InlineMessage';
import { NeuButton } from '../../ui/NeuButton';
import { Chip } from '../../ui/Chip';
import { PageHeader } from '../../ui/PageHeader';
import { Screen } from '../../ui/Screen';
import { SegmentedControl } from '../../ui/SegmentedControl';
import { SkeletonBlock } from '../../ui/states';

/** Announcements hub: everyone's inbox; senders also get compose, sent and reminder tabs. */
export default function AnnouncementsScreen() {
  const { can } = useAuth();
  const { t } = useTranslation();
  const tabs = [
    { value: 'inbox', label: t('announcements.inbox'), show: true },
    { value: 'new', label: t('announcements.new'), show: can('announcements.send') },
    { value: 'sent', label: t('announcements.sent'), show: can('announcements.send') },
    { value: 'reminders', label: t('admin.reminders'), show: can('reminders.send') },
  ].filter((tb) => tb.show);
  const params = useLocalSearchParams<{ tab?: string }>();
  const [tab, setTab] = useState(() =>
    tabs.some((tb) => tb.value === params.tab) ? (params.tab as string) : 'inbox');

  return (
    <Screen>
      <PageHeader title={t('announcements.title')} description={t('announcements.description')} />
      {tabs.length > 1 ? (
        <>
          <SegmentedControl options={tabs} value={tab} onChange={setTab} />
          <View style={{ height: 12 }} />
        </>
      ) : null}
      {tab === 'inbox' ? <AnnouncementInbox /> : null}
      {tab === 'new' ? <ComposeTab /> : null}
      {tab === 'sent' ? <SentTab /> : null}
      {tab === 'reminders' ? <RemindersTab /> : null}
    </Screen>
  );
}

function ComposeTab() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const zones = useOrgDirectory().data ?? [];
  const [form, setForm] = useState({ title: '', body: '', audience: 'all' });
  const [zoneIds, setZoneIds] = useState<number[]>([]);
  const create = useAdminMutation((b: Record<string, unknown>) => api('admin/announcements', { method: 'POST', body: b }), ['admin-announcements']);
  const [err, setErr] = useState<string | null>(null);
  const [msg, setMsg] = useState<string | null>(null);

  const audience = form.audience === 'all' ? {} : form.audience === 'pastors'
    ? { roles: ['district_pastor', 'associate_pastor'] } : { zone_ids: zoneIds };

  const inputStyle = [styles.input, { color: theme.text, backgroundColor: theme.inputBg, borderColor: theme.borderStrong }];

  return (
    <GlassCard style={styles.card}>
      <TextInput value={form.title} onChangeText={(v) => setForm((f) => ({ ...f, title: v }))} placeholder={t('admin.announcement_title')} placeholderTextColor={theme.textSoft} style={inputStyle} accessibilityLabel={t('admin.announcement_title')} />
      <TextInput value={form.body} onChangeText={(v) => setForm((f) => ({ ...f, body: v }))} placeholder={t('admin.announcement_body')} placeholderTextColor={theme.textSoft} style={[inputStyle, { minHeight: 80 }]} multiline accessibilityLabel={t('admin.announcement_body')} />
      <SegmentedControl
        options={[{ value: 'all', label: t('admin.audience_all') }, { value: 'pastors', label: t('admin.audience_pastors') }, { value: 'zones', label: t('admin.audience_zones') }]}
        value={form.audience}
        onChange={(v) => setForm((f) => ({ ...f, audience: v }))}
      />
      {form.audience === 'zones' ? (
        <View style={[styles.chips, { marginTop: 8 }]}>
          {zones.map((z) => (
            <Chip key={z.id} label={z.name} selected={zoneIds.includes(z.id)} onPress={() => setZoneIds((c) => (c.includes(z.id) ? c.filter((x) => x !== z.id) : [...c, z.id]))} />
          ))}
        </View>
      ) : null}
      <View style={{ height: 10 }} />
      <NeuButton title={t('common.publish')} disabled={!form.title || !form.body} onPress={() => {
        setErr(null);
        create.mutateAsync({ title: form.title, body: form.body, audience, publish: true })
          .then(() => { setForm({ title: '', body: '', audience: 'all' }); setMsg(t('admin.published_done')); })
          .catch((e) => setErr(e.message));
      }} />
      {msg ? <InlineMessage kind="ok">{msg}</InlineMessage> : null}
      {err ? <InlineMessage kind="error">{err}</InlineMessage> : null}
    </GlassCard>
  );
}

function SentTab() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { data, isLoading } = useAdminAnnouncements();
  const publish = useAdminMutation((id: number) => api(`admin/announcements/${id}/publish`, { method: 'POST' }), ['admin-announcements']);
  const [err, setErr] = useState<string | null>(null);

  return (
    <>
      {isLoading ? <SkeletonBlock lines={3} /> : null}
      {(data ?? []).map((a) => (
        <GlassCard key={a.id} style={styles.row}>
          <View style={{ flex: 1 }}>
            <Text style={[styles.name, { color: theme.text }]}>{a.title}</Text>
            <Text style={[styles.meta, { color: theme.textSoft }]}>
              {a.published_at ? t('admin.published_on', { date: a.published_at.slice(0, 10) }) : t('status.draft').toLowerCase()} · {t('admin.reads', { count: a.reads_count })}
            </Text>
          </View>
          {!a.published_at ? (
            <Pressable onPress={() => publish.mutateAsync(a.id).catch((e) => setErr(e.message))} accessibilityRole="button" style={styles.publish}><Text style={[styles.ok, { color: theme.good }]}>{t('common.publish')}</Text></Pressable>
          ) : null}
        </GlassCard>
      ))}
      {err ? <InlineMessage kind="error">{err}</InlineMessage> : null}
    </>
  );
}

function RemindersTab() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [formKey, setFormKey] = useState('district_monthly');
  const [periodId, setPeriodId] = useState('');
  const send = useAdminMutation((b: { form_key: string; period_id: number }) => api<{ recipients: number }>('admin/reminders', { method: 'POST', body: b }), []);
  const [result, setResult] = useState<string | null>(null);
  const [err, setErr] = useState<string | null>(null);

  const inputStyle = [styles.input, { color: theme.text, backgroundColor: theme.inputBg, borderColor: theme.borderStrong }];

  return (
    <GlassCard style={styles.card}>
      <Text style={[styles.section, { color: theme.text }]}>{t('admin.remind_unsubmitted')}</Text>
      <TextInput value={formKey} onChangeText={setFormKey} placeholder={t('admin.form_key')} placeholderTextColor={theme.textSoft} style={inputStyle} autoCapitalize="none" accessibilityLabel={t('admin.form_key')} />
      <TextInput value={periodId} onChangeText={setPeriodId} placeholder={t('admin.period_id')} placeholderTextColor={theme.textSoft} style={inputStyle} keyboardType="number-pad" accessibilityLabel={t('admin.period_id')} />
      <NeuButton title={t('admin.send_reminders')} disabled={!formKey || !periodId || send.isPending} onPress={() => {
        setErr(null);
        send.mutateAsync({ form_key: formKey, period_id: Number(periodId) })
          .then((r) => setResult(t('admin.reminders_sent', { count: r.recipients })))
          .catch((e) => setErr(e.message));
      }} />
      {result ? <InlineMessage kind="ok">{result}</InlineMessage> : null}
      {err ? <InlineMessage kind="error">{err}</InlineMessage> : null}
    </GlassCard>
  );
}

const styles = StyleSheet.create({
  section: { fontWeight: '800', marginBottom: 8 },
  card: { padding: 14, marginBottom: 12 },
  input: {
    borderWidth: 1, borderRadius: 8, paddingHorizontal: 12,
    paddingVertical: 10, marginBottom: 10, minHeight: 48,
  },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  row: { marginBottom: 8, flexDirection: 'row', alignItems: 'center' },
  name: { fontWeight: '700' },
  meta: { fontSize: FontSize.sm, marginTop: 2 },
  ok: { fontWeight: '700' },
  publish: { minHeight: 44, justifyContent: 'center', marginTop: 4 },
});
