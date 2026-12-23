import { useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize } from '../../../constants/theme';
import { useAdminMutation, useCurrencies, useSettings, useTargets } from '../../../features/admin/api';
import { parseReminderDays } from '../../../features/admin/reminderDays';
import { pickFileWeb, postFile } from '../../../features/admin/upload';
import { api } from '../../../lib/api';
import { useTerms } from '../../../i18n/useTerms';
import { useAuth } from '../../../lib/auth';
import { useTheme } from '../../../lib/theme';
import { GlassCard } from '../../../ui/GlassCard';
import { NeuButton } from '../../../ui/NeuButton';
import { NeuInput } from '../../../ui/NeuInput';
import { Screen } from '../../../ui/Screen';
import { SegmentedControl } from '../../../ui/SegmentedControl';
import { SkeletonBlock } from '../../../ui/states';

export default function AdminReference() {
  const { can } = useAuth();
  const { t } = useTranslation();
  const { theme } = useTheme();
  const TABS = [
    { value: 'settings', label: t('admin.settings') },
    { value: 'currencies', label: t('admin.currencies') },
    { value: 'targets', label: t('admin.targets') },
  ];
  const tabs = TABS.filter((tb) =>
    tb.value === 'settings' ? can('settings.manage') : tb.value === 'currencies' ? can('currencies.manage') : can('targets.manage'));
  const params = useLocalSearchParams<{ tab?: string }>();
  const [tab, setTab] = useState(() =>
    tabs.some((tb) => tb.value === params.tab) ? (params.tab as string) : (tabs[0]?.value ?? 'settings'));

  return (
    <Screen>
      <Text style={[styles.title, { color: theme.text }]}>{t('admin.reference_title')}</Text>
      <SegmentedControl options={tabs} value={tab} onChange={setTab} />
      <View style={{ height: 12 }} />
      {tab === 'settings' ? <SettingsTab /> : null}
      {tab === 'currencies' ? <CurrenciesTab /> : null}
      {tab === 'targets' ? <TargetsTab /> : null}
    </Screen>
  );
}

function SettingsTab() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { data, refetch } = useSettings();
  const [name, setName] = useState<string | null>(null);
  const [offset, setOffset] = useState<string | null>(null);
  const [remindBefore, setRemindBefore] = useState<string | null>(null);
  const [remindAfter, setRemindAfter] = useState<string | null>(null);
  const save = useAdminMutation((b: Record<string, unknown>) => api('admin/settings', { method: 'PUT', body: b }), ['admin-settings']);
  const [err, setErr] = useState<string | null>(null);
  const [msg, setMsg] = useState<string | null>(null);

  if (!data) return <SkeletonBlock lines={4} />;
  const inputStyle = [styles.input, { color: theme.text, backgroundColor: theme.inputBg, borderColor: theme.glassBorder }];
  const beforeRaw = remindBefore ?? String((data.reminder_days_before ?? [])[0] ?? '');
  const afterRaw = remindAfter ?? String((data.reminder_days_after ?? [])[0] ?? '');
  const before = parseReminderDays(beforeRaw);
  const after = parseReminderDays(afterRaw);
  return (
    <GlassCard style={styles.card}>
      <Text style={[styles.section, { color: theme.text }]}>{t('common.conference')}</Text>
      <TextInput value={name ?? data.name} onChangeText={setName} placeholder={t('admin.conference_name')} placeholderTextColor={theme.textSoft} style={inputStyle} accessibilityLabel={t('admin.conference_name')} />
      <TextInput value={offset ?? String(data.due_offset_days)} onChangeText={setOffset} placeholder={t('admin.due_offset_placeholder')} placeholderTextColor={theme.textSoft} style={inputStyle} keyboardType="number-pad" accessibilityLabel={t('admin.due_offset_placeholder')} />
      <Text style={[styles.meta, { color: theme.textSoft }]}>{t('admin.reminder_window_hint')}</Text>
      <NeuInput label={t('admin.reminder_days_before_placeholder')} value={beforeRaw} onChangeText={setRemindBefore} keyboardType="number-pad" error={before === null ? t('admin.reminder_days_invalid') : undefined} />
      <NeuInput label={t('admin.reminder_days_after_placeholder')} value={afterRaw} onChangeText={setRemindAfter} keyboardType="number-pad" error={after === null ? t('admin.reminder_days_invalid') : undefined} />
      <Text style={[styles.meta, { color: theme.textSoft }]}>{t('admin.language_currency', { language: data.default_language, currency: data.default_currency })}</Text>
      <View style={styles.btnRow}>
        <NeuButton title={t('common.save')} onPress={() => {
          setErr(null);
          setMsg(null);
          // The server keeps one value per side (the window ends); blank = none on that side.
          if (before === null || after === null) { setErr(t('admin.reminder_days_invalid')); return; }
          save.mutateAsync({
            name: name ?? data.name,
            due_offset_days: Number(offset ?? data.due_offset_days),
            reminder_days_before: before,
            reminder_days_after: after,
          })
            .then(() => setMsg(t('common.saved'))).catch((e) => setErr(e.message));
        }} />
        <NeuButton title={t('admin.upload_logo')} onPress={async () => {
          const file = await pickFileWeb('.png,.svg');
          if (!file) return;
          postFile<{ logo_url: string }>('admin/settings/logo', 'logo', file)
            .then(() => { setMsg(t('admin.logo_updated')); void refetch(); })
            .catch((e) => setErr(e.message));
        }} />
      </View>
      {msg ? <Text style={styles.ok}>{msg}</Text> : null}
      {err ? <Text style={styles.error}>{err}</Text> : null}
    </GlassCard>
  );
}

function CurrenciesTab() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { data, isLoading } = useCurrencies();
  const [form, setForm] = useState({ code: '', name: '', symbol: '', decimals: '0' });
  const create = useAdminMutation((b: Record<string, unknown>) => api('admin/currencies', { method: 'POST', body: b }), ['admin-currencies']);
  const update = useAdminMutation((b: { id: number } & Record<string, unknown>) => api(`admin/currencies/${b.id}`, { method: 'PUT', body: b }), ['admin-currencies']);
  const [err, setErr] = useState<string | null>(null);
  const set = (k: string, v: string) => setForm((f) => ({ ...f, [k]: v }));

  const inputStyle = [styles.input, { color: theme.text, backgroundColor: theme.inputBg, borderColor: theme.glassBorder }];

  return (
    <>
      <View style={styles.inline}>
        <TextInput value={form.code} onChangeText={(v) => set('code', v)} placeholder={t('admin.currency_code')} placeholderTextColor={theme.textSoft} style={[inputStyle, { flex: 1 }]} autoCapitalize="characters" />
        <TextInput value={form.name} onChangeText={(v) => set('name', v)} placeholder={t('common.name')} placeholderTextColor={theme.textSoft} style={[inputStyle, { flex: 2 }]} />
        <TextInput value={form.symbol} onChangeText={(v) => set('symbol', v)} placeholder={t('admin.currency_symbol')} placeholderTextColor={theme.textSoft} style={[inputStyle, { flex: 1 }]} />
        <NeuButton title={t('common.add')} onPress={() => {
          setErr(null);
          create.mutateAsync({ code: form.code.toUpperCase(), name: form.name, symbol: form.symbol, decimals: Number(form.decimals) })
            .then(() => setForm({ code: '', name: '', symbol: '', decimals: '0' })).catch((e) => setErr(e.message));
        }} />
      </View>
      {err ? <Text style={styles.error}>{err}</Text> : null}
      {isLoading ? <SkeletonBlock lines={3} /> : null}
      {(data ?? []).map((c) => (
        <GlassCard key={c.id} style={styles.row}>
          <View style={{ flex: 1 }}>
            <Text style={[styles.name, { color: theme.text }]}>{c.code} — {c.name}</Text>
            <Text style={[styles.meta, { color: theme.textSoft }]}>{c.symbol}{c.is_default ? ` · ${t('admin.default_flag')}` : ''}{!c.active ? ` · ${t('common.inactive')}` : ''}</Text>
          </View>
          {!c.is_default ? (
            <View style={styles.btnRow}>
              <Pressable onPress={() => update.mutateAsync({ id: c.id, is_default: true }).catch((e) => setErr(e.message))} accessibilityRole="button" accessibilityLabel={t('admin.make_default')}><Text style={styles.link}>{t('admin.make_default')}</Text></Pressable>
              <Pressable onPress={() => update.mutateAsync({ id: c.id, active: false }).catch((e) => setErr(e.message))} accessibilityRole="button" accessibilityLabel={t('admin.deactivate')}><Text style={styles.error}>{t('admin.deactivate')}</Text></Pressable>
            </View>
          ) : null}
        </GlassCard>
      ))}
    </>
  );
}

function TargetsTab() {
  const { t } = useTranslation();
  const terms = useTerms();
  const { theme } = useTheme();
  const { data, isLoading } = useTargets();
  const [form, setForm] = useState({ form_key: 'church_tithe_q', field_key: '', scope_type: 'conference', year: String(new Date().getFullYear()), quarter: '', value: '' });
  const create = useAdminMutation((b: Record<string, unknown>) => api('admin/targets', { method: 'POST', body: b }), ['admin-targets']);
  const remove = useAdminMutation((id: number) => api(`admin/targets/${id}`, { method: 'DELETE' }), ['admin-targets']);
  const [err, setErr] = useState<string | null>(null);
  const set = (k: string, v: string) => setForm((f) => ({ ...f, [k]: v }));

  const inputStyle = [styles.input, { color: theme.text, backgroundColor: theme.inputBg, borderColor: theme.glassBorder }];

  return (
    <>
      <View style={styles.inline}>
        <TextInput value={form.form_key} onChangeText={(v) => set('form_key', v)} placeholder="form_key" placeholderTextColor={theme.textSoft} style={[inputStyle, { flex: 1.4 }]} autoCapitalize="none" />
        <TextInput value={form.field_key} onChangeText={(v) => set('field_key', v)} placeholder="field_key" placeholderTextColor={theme.textSoft} style={[inputStyle, { flex: 1.4 }]} autoCapitalize="none" />
      </View>
      <View style={styles.inline}>
        <SegmentedControl
          options={[{ value: 'conference', label: t('common.conference') }, { value: 'zone', label: terms.level('zone') }, { value: 'district', label: terms.level('district') }]}
          value={form.scope_type}
          onChange={(v) => set('scope_type', v)}
        />
      </View>
      <View style={styles.inline}>
        <TextInput value={form.year} onChangeText={(v) => set('year', v)} placeholder={t('common.year')} placeholderTextColor={theme.textSoft} style={[inputStyle, { flex: 1 }]} keyboardType="number-pad" />
        <TextInput value={form.quarter} onChangeText={(v) => set('quarter', v)} placeholder={t('common.quarter_short')} placeholderTextColor={theme.textSoft} style={[inputStyle, { flex: 1 }]} keyboardType="number-pad" />
        <TextInput value={form.value} onChangeText={(v) => set('value', v)} placeholder={t('common.value')} placeholderTextColor={theme.textSoft} style={[inputStyle, { flex: 1.4 }]} keyboardType="number-pad" />
        <NeuButton title={t('common.add')} onPress={() => {
          setErr(null);
          create.mutateAsync({ form_key: form.form_key, field_key: form.field_key, scope_type: form.scope_type, year: Number(form.year), quarter: form.quarter ? Number(form.quarter) : undefined, value: Number(form.value) })
            .then(() => setForm((f) => ({ ...f, field_key: '', value: '' }))).catch((e) => setErr(e.message));
        }} />
      </View>
      {err ? <Text style={styles.error}>{err}</Text> : null}
      {isLoading ? <SkeletonBlock lines={3} /> : null}
      {(data ?? []).map((tg) => (
        <GlassCard key={tg.id} style={styles.row}>
          <View style={{ flex: 1 }}>
            <Text style={[styles.name, { color: theme.text }]}>{tg.field_key} = {tg.value}</Text>
            <Text style={[styles.meta, { color: theme.textSoft }]}>{t(`common.${tg.scope_type}`, tg.scope_type)}{tg.scope_id ? ` #${tg.scope_id}` : ''} · {tg.year}{tg.quarter ? ` Q${tg.quarter}` : ''}</Text>
          </View>
          <Pressable onPress={() => remove.mutateAsync(tg.id).catch((e) => setErr(e.message))} accessibilityRole="button" accessibilityLabel={t('common.delete')}><Text style={styles.error}>{t('common.delete')}</Text></Pressable>
        </GlassCard>
      ))}
    </>
  );
}

const styles = StyleSheet.create({
  title: { fontSize: FontSize.xl, fontWeight: '800', marginBottom: 10 },
  section: { fontWeight: '800', marginBottom: 8 },
  card: { padding: 14 },
  inline: { flexDirection: 'row', gap: 8, alignItems: 'center', marginBottom: 8 },
  input: {
    borderWidth: 1, borderRadius: 12, paddingHorizontal: 12,
    paddingVertical: 10,
  },
  row: { marginBottom: 8, flexDirection: 'row', alignItems: 'center' },
  name: { fontWeight: '700' },
  meta: { fontSize: FontSize.sm, marginTop: 2 },
  btnRow: { flexDirection: 'row', gap: 14, marginTop: 10, alignItems: 'center' },
  link: { color: Colors.teal, fontWeight: '700' },
  ok: { color: Colors.teal, fontWeight: '700', marginTop: 8 },
  error: { color: Colors.danger },
});
