import { Link, useRouter } from 'expo-router';
import { useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize } from '../../../../constants/theme';
import {
  useCreateForm,
  useDesignForms,
  useTemplates,
  type DesignFormSummary,
} from '../../../../features/builder/api';
import { useAuth } from '../../../../lib/auth';
import { useTheme } from '../../../../lib/theme';
import { GlassCard } from '../../../../ui/GlassCard';
import { Modal } from '../../../../ui/Modal';
import { NeuButton } from '../../../../ui/NeuButton';
import { NeuInput } from '../../../../ui/NeuInput';
import { Screen } from '../../../../ui/Screen';
import { SegmentedControl } from '../../../../ui/SegmentedControl';
import { EmptyState, ErrorState, SkeletonBlock } from '../../../../ui/states';

/** Form builder — forms the signed-in designer may edit, with New form from template. */
export default function DesignForms() {
  const { can } = useAuth();
  const { t } = useTranslation();
  const { theme } = useTheme();
  const router = useRouter();
  const forms = useDesignForms();
  const templates = useTemplates();
  const create = useCreateForm();
  const [creating, setCreating] = useState(false);
  const [form, setForm] = useState({ key: '', title: '', cycle: 'quarterly', template: 'starter_departmental_q' });
  const [error, setError] = useState<string | null>(null);

  if (!can('forms.design')) {
    return (
      <Screen>
        <EmptyState title={t('admin.no_access')} hint={t('admin.builder_no_access_hint')} />
      </Screen>
    );
  }

  const open = () => {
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
      });
      setCreating(false);
      router.push(`/(app)/admin/forms/${detail.key}` as never);
    } catch (e) {
      setError(e instanceof Error ? e.message : t('admin.create_form_failed'));
    }
  };

  return (
    <Screen>
      <View style={styles.header}>
        <Text style={[styles.title, { color: theme.text }]}>{t('admin.builder_title')}</Text>
        <NeuButton title={t('admin.new_form')} onPress={open} />
      </View>
      {forms.isLoading ? <SkeletonBlock lines={4} /> : null}
      {forms.isError ? <ErrorState message={t('admin.load_forms_failed')} onRetry={() => forms.refetch()} /> : null}
      {forms.data?.length === 0 ? <EmptyState title={t('admin.no_designable_forms')} /> : null}
      {forms.data?.map((f: DesignFormSummary) => (
        <Link key={f.key} href={`/(app)/admin/forms/${f.key}` as never} asChild>
          <Pressable accessibilityRole="button">
            <GlassCard style={styles.card}>
              <View style={styles.cardRow}>
                <View style={{ flex: 1 }}>
                  <Text style={[styles.name, { color: theme.text }]}>{f.name}</Text>
                  <Text style={[styles.hint, { color: theme.textSoft }]}>
                    {f.key} · {f.cycle} · {f.department ?? t('admin.conference_wide')}
                  </Text>
                </View>
                <View style={styles.badges}>
                  {f.draft_version ? <Text style={styles.draftBadge}>{t('admin.draft_v', { v: f.draft_version })}</Text> : null}
                  <Text style={[styles.versionBadge, { color: theme.textSoft }]}>
                    {f.published_version ? `v${f.published_version}` : t('admin.unpublished')}
                  </Text>
                </View>
              </View>
            </GlassCard>
          </Pressable>
        </Link>
      ))}

      <Modal visible={creating} onClose={() => setCreating(false)} title={t('admin.new_form')}>
        <ScrollView>
          <NeuInput label={t('admin.form_key_label')} value={form.key} onChangeText={(key) => setForm({ ...form, key })} autoCapitalize="none" />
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
          {error ? <Text style={styles.error}>{error}</Text> : null}
          <NeuButton title={t('admin.create_form')} onPress={submit} loading={create.isPending} disabled={!form.key.trim() || !form.title.trim()} />
        </ScrollView>
      </Modal>
    </Screen>
  );
}

const styles = StyleSheet.create({
  header: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 12 },
  title: { fontSize: FontSize.xl, fontWeight: '800' },
  card: { marginBottom: 10 },
  cardRow: { flexDirection: 'row', alignItems: 'center' },
  name: { fontSize: FontSize.base, fontWeight: '700' },
  hint: { fontSize: FontSize.sm, marginTop: 2 },
  badges: { alignItems: 'flex-end', gap: 4 },
  draftBadge: { fontSize: FontSize.xs, color: Colors.teal, fontWeight: '700' },
  versionBadge: { fontSize: FontSize.xs },
  fieldLabel: { fontSize: FontSize.sm, marginTop: 12, marginBottom: 6 },
  error: { color: Colors.danger, marginVertical: 8 },
});
