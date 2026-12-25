import { Link, useRouter } from 'expo-router';
import { useMemo, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize } from '../../../../constants/theme';
import {
  useCreateForm,
  useDesignForms,
  useDesignRequests,
  useRequestDecision,
  useTemplates,
  type DesignFormSummary,
  type FormRequest,
} from '../../../../features/builder/api';
import { ImportDialog } from '../../../../features/builder/ImportDialog';
import { StateBadge } from '../../../../features/builder/StateBadge';
import { ApiError } from '../../../../lib/api';
import { useAuth } from '../../../../lib/auth';
import { useTheme } from '../../../../lib/theme';
import { GlassCard } from '../../../../ui/GlassCard';
import { InlineMessage } from '../../../../ui/InlineMessage';
import { Modal } from '../../../../ui/Modal';
import { NeuButton } from '../../../../ui/NeuButton';
import { NeuInput } from '../../../../ui/NeuInput';
import { Screen } from '../../../../ui/Screen';
import { SegmentedControl } from '../../../../ui/SegmentedControl';
import { EmptyState, ErrorState, SkeletonBlock } from '../../../../ui/states';

type Filter = 'all' | 'draft' | 'in_review' | 'published' | 'retired';

/** Form builder: the forms the IT admin may edit with their state, the owners' requests, New form and Import. */
export default function DesignForms() {
  const { can } = useAuth();
  const { t } = useTranslation();
  const { theme } = useTheme();
  const router = useRouter();
  const forms = useDesignForms();
  const templates = useTemplates();
  const requests = useDesignRequests();
  const decision = useRequestDecision();
  const create = useCreateForm();
  const [creating, setCreating] = useState(false);
  const [importing, setImporting] = useState(false);
  const [filter, setFilter] = useState<Filter>('all');
  const [fromRequest, setFromRequest] = useState<FormRequest | null>(null);
  const [declining, setDeclining] = useState<FormRequest | null>(null);
  const [note, setNote] = useState('');
  const [form, setForm] = useState({ key: '', title: '', cycle: 'quarterly', template: 'starter_departmental_q' });
  const [error, setError] = useState<string | null>(null);

  const shown = useMemo(
    () => (forms.data ?? []).filter((f) => filter === 'all' || (f.state ?? (f.draft_version ? 'draft' : 'published')) === filter),
    [forms.data, filter],
  );
  const inbox = (requests.data ?? []).filter((r) => r.status === 'open' || r.status === 'building');

  if (!can('forms.design')) {
    return (
      <Screen>
        <EmptyState title={t('admin.no_access')} hint={t('admin.builder_no_access_hint')} />
      </Screen>
    );
  }

  const open = (req: FormRequest | null) => {
    setFromRequest(req);
    setForm((f) => ({ ...f, title: req?.title ?? '', key: '' }));
    setCreating(true);
    setError(null);
  };

  const submit = async () => {
    setError(null);
    try {
      const detail = await create.mutateAsync({
        key: form.key.trim(),
        title: form.title.trim(),
        cycle: form.cycle,
        subject_level: 'district',
        template: form.template === 'blank' ? undefined : form.template,
        ...(fromRequest ? { request_id: fromRequest.id } : {}),
      });
      setCreating(false);
      router.push(`/(app)/admin/forms/${detail.key}` as never);
    } catch (e) {
      setError(e instanceof ApiError ? t(`builder.err.${e.code}`, { defaultValue: e.message }) : e instanceof Error ? e.message : t('admin.create_form_failed'));
    }
  };

  const decline = () => {
    if (!declining) return;
    decision.decline.mutate({ id: declining.id, note: note.trim() }, { onSuccess: () => { setDeclining(null); setNote(''); } });
  };

  const filters: { value: Filter; label: string }[] = [
    { value: 'all', label: t('common.all') },
    { value: 'draft', label: t('builder.state.draft') },
    { value: 'in_review', label: t('builder.state.in_review') },
    { value: 'published', label: t('builder.state.published') },
    { value: 'retired', label: t('builder.state.retired') },
  ];

  return (
    <Screen>
      <View style={styles.header}>
        <Text accessibilityRole="header" style={[styles.title, { color: theme.text }]}>{t('admin.builder_title')}</Text>
        <View style={styles.headerButtons}>
          <NeuButton title={t('builder.io.import_new')} variant="secondary" onPress={() => setImporting(true)} />
          <NeuButton title={t('admin.new_form')} onPress={() => open(null)} />
        </View>
      </View>

      {inbox.length > 0 ? (
        <View style={styles.inbox}>
          <Text style={[styles.section, { color: theme.text }]}>{t('builder.req.inbox', { count: inbox.length })}</Text>
          {inbox.map((r) => (
            <GlassCard key={r.id} style={styles.card}>
              <Text style={[styles.name, { color: theme.text }]}>#{r.id} {r.title}</Text>
              <Text style={[styles.hint, { color: theme.textSoft }]}>
                {t(`builder.req.kind.${r.kind}`)} · {r.unit.name}{r.form ? ` · ${r.form.name}` : ''} · {t(`builder.req.status.${r.status}`)} · {t('builder.req.scans', { count: r.files.length })}
              </Text>
              {r.details ? <Text style={[styles.details, { color: theme.text }]} numberOfLines={3}>{r.details}</Text> : null}
              <View style={styles.rowButtons}>
                {r.status === 'open' ? <NeuButton title={t('builder.req.accept')} size="sm" onPress={() => decision.accept.mutate(r.id)} loading={decision.accept.isPending} /> : null}
                {r.kind === 'new' ? <NeuButton title={t('builder.req.create_form')} size="sm" variant="secondary" onPress={() => open(r)} /> : null}
                {r.form ? <NeuButton title={t('builder.req.open_form')} size="sm" variant="secondary" onPress={() => router.push(`/(app)/admin/forms/${r.form!.key}` as never)} /> : null}
                <NeuButton title={t('builder.req.decline')} size="sm" variant="ghost" onPress={() => { setDeclining(r); setNote(''); }} />
              </View>
            </GlassCard>
          ))}
        </View>
      ) : null}

      <SegmentedControl options={filters} value={filter} onChange={(v) => setFilter(v as Filter)} accessibilityLabel={t('builder.filter_state')} />
      <View style={{ height: 12 }} />
      {forms.isLoading ? <SkeletonBlock lines={4} /> : null}
      {forms.isError ? <ErrorState message={t('admin.load_forms_failed')} onRetry={() => forms.refetch()} /> : null}
      {forms.data && shown.length === 0 ? <EmptyState title={t('admin.no_designable_forms')} /> : null}
      {shown.map((f: DesignFormSummary) => (
        <Link key={f.key} href={`/(app)/admin/forms/${f.key}` as never} asChild>
          <Pressable accessibilityRole="button">
            <GlassCard style={styles.card}>
              <View style={styles.cardRow}>
                <View style={{ flex: 1 }}>
                  <Text style={[styles.name, { color: theme.text }]}>{f.name}</Text>
                  <Text style={[styles.hint, { color: theme.textSoft }]}>
                    {f.key} · {f.cycle} · {f.department ?? t('admin.conference_wide')}
                  </Text>
                  {f.approval ? (
                    <Text style={[styles.hint, { color: f.approval.decision === 'approved' && f.approval.current ? theme.good : theme.warnText }]}>
                      {t(`builder.hist.decision.${f.approval.decision}`)} · {f.approval.by_unit.name}
                    </Text>
                  ) : null}
                </View>
                <View style={styles.badges}>
                  <StateBadge state={f.state ?? (f.draft_version ? 'draft' : 'published')} />
                  <Text style={[styles.versionBadge, { color: theme.textSoft }]}>
                    {f.draft_version ? `${t('admin.draft_v', { v: f.draft_version })} · ` : ''}{f.published_version ? `v${f.published_version}` : t('admin.unpublished')}
                  </Text>
                </View>
              </View>
            </GlassCard>
          </Pressable>
        </Link>
      ))}

      <Modal visible={creating} onClose={() => setCreating(false)} title={t('admin.new_form')}>
        <ScrollView>
          {fromRequest ? <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.req.creating_for', { id: fromRequest.id, unit: fromRequest.unit.name })}</Text> : null}
          <NeuInput label={t('admin.form_key_label')} value={form.key} onChangeText={(key) => setForm({ ...form, key: key.replace(/[^a-z0-9_]/g, '') })} autoCapitalize="none" />
          <NeuInput label={t('admin.form_title_label')} value={form.title} onChangeText={(title) => setForm({ ...form, title })} />
          <Text style={[styles.fieldLabel, { color: theme.textSoft }]}>{t('admin.cycle')}</Text>
          <SegmentedControl
            options={[
              { value: 'weekly', label: t('admin.cycle_weekly') }, { value: 'monthly', label: t('admin.cycle_monthly') },
              { value: 'quarterly', label: t('admin.cycle_quarterly') },
              { value: 'biannual', label: t('admin.cycle_biannual') }, { value: 'annual', label: t('admin.cycle_annual') },
            ]}
            value={form.cycle}
            onChange={(cycle) => setForm({ ...form, cycle })}
          />
          <Text style={[styles.fieldLabel, { color: theme.textSoft }]}>{t('admin.start_from')}</Text>
          <SegmentedControl
            options={[
              { value: 'starter_departmental_q', label: t('admin.starter_template') },
              { value: 'blank', label: t('admin.blank') },
            ]}
            value={form.template}
            onChange={(template) => setForm({ ...form, template })}
          />
          {templates.data?.length ? (
            <Text style={[styles.hint, { color: theme.textSoft }]}>{templates.data.find((tp) => tp.key === form.template)?.description}</Text>
          ) : null}
          {error ? <InlineMessage kind="error">{error}</InlineMessage> : null}
          <NeuButton title={t('admin.create_form')} onPress={submit} loading={create.isPending} disabled={!form.key.trim() || !form.title.trim()} />
        </ScrollView>
      </Modal>

      <Modal visible={declining !== null} onClose={() => setDeclining(null)} title={t('builder.req.decline')}>
        <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.req.decline_hint')}</Text>
        <NeuInput label={t('builder.req.decline_note')} variant="multiline" value={note} onChangeText={setNote} maxLength={2000} />
        {decision.decline.isError ? <InlineMessage kind="error">{t('builder.actions.failed')}</InlineMessage> : null}
        <NeuButton title={t('builder.req.decline')} variant="danger" onPress={decline} loading={decision.decline.isPending} disabled={note.trim() === ''} />
      </Modal>

      <ImportDialog visible={importing} onClose={() => setImporting(false)} mode="new" onOpen={(key) => router.push(`/(app)/admin/forms/${key}` as never)} />
    </Screen>
  );
}

const styles = StyleSheet.create({
  header: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 12, flexWrap: 'wrap', gap: 8 },
  headerButtons: { flexDirection: 'row', gap: 8, flexWrap: 'wrap' },
  title: { fontSize: FontSize.xl, fontWeight: '800' },
  section: { fontSize: FontSize.base, fontWeight: '800', marginBottom: 8 },
  inbox: { marginBottom: 12 },
  card: { marginBottom: 10 },
  cardRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  name: { fontSize: FontSize.base, fontWeight: '700' },
  hint: { fontSize: FontSize.sm, marginTop: 2 },
  details: { fontSize: FontSize.sm, marginTop: 6 },
  rowButtons: { flexDirection: 'row', gap: 8, marginTop: 8, flexWrap: 'wrap' },
  badges: { alignItems: 'flex-end', gap: 4 },
  versionBadge: { fontSize: FontSize.xs },
  fieldLabel: { fontSize: FontSize.sm, marginTop: 12, marginBottom: 6 },
});
