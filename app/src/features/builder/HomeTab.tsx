/**
 * The Home tab (D41, L149): the figures of this form that show on the owning department's Home. The IT
 * admin picks numeric fields, a chart kind, a label and how to total; the preview draws the same
 * `HomeStatCard` as the real Home. Fields of a giving section can never be chosen (D2). The statistics live
 * outside the version, so saving them is its own audited action and shows to the owner in the review.
 */
import { useMemo, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize } from '../../constants/theme';
import { ApiError } from '../../lib/api';
import { useTheme } from '../../lib/theme';
import { Combobox } from '../../ui/Combobox';
import { GlassCard } from '../../ui/GlassCard';
import { HomeStatCard } from '../../ui/HomeStatCard';
import { InlineMessage } from '../../ui/InlineMessage';
import { NeuButton } from '../../ui/NeuButton';
import { NeuInput } from '../../ui/NeuInput';
import { NeuSelect } from '../../ui/NeuSelect';
import { NeuToggle } from '../../ui/NeuToggle';
import { useToast } from '../../ui/ToastProvider';
import type { FormDefinition } from '../forms/types';
import { useHomeStats, type DesignFormDetail, type HomeCard, type HomeStat } from './api';
import {
  HOME_KINDS, HOME_TOTALS, MAX_HOME_STATS, homeFields, homeStatProblem, newHomeStat, normaliseStats, type HomeFieldOption,
} from './homeStats';

type Props = { formKey: string; detail: DesignFormDetail; definition: FormDefinition; readOnly: boolean };

export function HomeTab({ formKey, detail, definition, readOnly }: Props) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const toast = useToast();
  const { preview, save } = useHomeStats(formKey);
  const [stats, setStats] = useState<HomeStat[]>(() => normaliseStats(detail.home_stats ?? []));
  const [changed, setChanged] = useState(false);
  const [cards, setCards] = useState<HomeCard[] | null>(null);
  const [error, setError] = useState<string | null>(null);

  // The draft's fields, then those of the published version (a statistic may still read a field the draft dropped).
  const fields = useMemo(() => {
    const out = new Map<string, HomeFieldOption>();
    for (const d of [definition, detail.published?.definition]) {
      if (!d) continue;
      for (const f of homeFields(d)) if (!out.has(f.value)) out.set(f.value, f);
    }
    return [...out.values()];
  }, [definition, detail.published?.definition]);
  const options = fields.map((f) => ({
    value: f.value,
    label: `${f.section} · ${f.label}`,
    hint: f.blocked ? t('builder.home.needs_total') : undefined,
    disabled: f.blocked !== null,
  }));

  const edit = (next: HomeStat[]) => { setStats(next); setChanged(true); setCards(null); setError(null); };
  const update = (i: number, patch: Partial<HomeStat>) => edit(stats.map((s, n) => (n === i ? { ...s, ...patch } : s)));
  const problem = homeStatProblem(stats, fields);

  const fail = (e: unknown) => {
    const where = e instanceof ApiError && e.details && typeof e.details === 'object' && 'index' in (e.details as object) ? ` (#${Number((e.details as { index: number }).index) + 1})` : '';
    setError(e instanceof ApiError ? `${t(`builder.home.err.${e.code}`, { defaultValue: e.message })}${where}` : t('builder.actions.failed'));
  };
  const runPreview = () => preview.mutate(normaliseStats(stats), { onSuccess: (r) => setCards(r.cards), onError: fail });
  const runSave = () => save.mutate(normaliseStats(stats), {
    onSuccess: (r) => { setStats(normaliseStats(r.stats)); setChanged(false); toast.success(t('builder.home.saved')); },
    onError: fail,
  });

  return (
    <View>
      <GlassCard style={styles.card}>
        <Text style={[styles.title, { color: theme.text }]}>{t('builder.home.title')}</Text>
        <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.home.hint')}</Text>
        <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.home.giving_note')}</Text>
        {readOnly ? null : (
          <Combobox
            label={t('builder.home.add_field')}
            value={null}
            options={options}
            placeholder={t('builder.home.pick_field')}
            disabled={stats.length >= MAX_HOME_STATS}
            onChange={(v) => { if (v) edit([...stats, newHomeStat(definition, v, stats.length + 1)]); }}
          />
        )}
      </GlassCard>

      {stats.length === 0 ? <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.home.none')}</Text> : null}
      {stats.map((s, i) => {
        const f = fields.find((x) => x.value === s.field_key);
        return (
          <GlassCard key={`${s.field_key}-${i}`} style={styles.card}>
            <Text style={[styles.name, { color: theme.text }]}>{f ? `${f.section} · ${f.label}` : s.field_key}</Text>
            <NeuToggle label={t('builder.home.show')} value={s.active} disabled={readOnly} onChange={(v) => update(i, { active: v })} />
            <NeuSelect
              label={t('builder.home.kind')}
              value={s.kind}
              options={HOME_KINDS.map((k) => ({ value: k, label: t(`builder.home.kinds.${k}`) }))}
              disabled={readOnly}
              onChange={(v) => update(i, { kind: v as HomeStat['kind'] })}
            />
            <NeuSelect
              label={t('builder.home.total')}
              value={s.total}
              options={HOME_TOTALS.map((k) => ({ value: k, label: t(`builder.home.totals.${k}`) }))}
              disabled={readOnly}
              onChange={(v) => update(i, { total: v as HomeStat['total'] })}
            />
            <NeuInput label={`${t('builder.home.label')} (${t('builder.english')})`} value={s.label.en} editable={!readOnly} onChangeText={(v) => update(i, { label: { ...s.label, en: v } })} />
            <NeuInput label={`${t('builder.home.label')} (${t('builder.luganda')})`} value={s.label.lg ?? ''} editable={!readOnly} onChangeText={(v) => update(i, { label: { ...s.label, lg: v } })} />
            {!readOnly ? (
              <View style={styles.buttons}>
                <NeuButton title={t('builder.home.move_up')} variant="secondary" size="sm" disabled={i === 0} onPress={() => edit(swap(stats, i, i - 1))} />
                <NeuButton title={t('builder.home.move_down')} variant="secondary" size="sm" disabled={i === stats.length - 1} onPress={() => edit(swap(stats, i, i + 1))} />
                <NeuButton title={t('common.delete')} variant="danger" size="sm" onPress={() => edit(stats.filter((_, n) => n !== i))} />
              </View>
            ) : null}
          </GlassCard>
        );
      })}

      {problem ? <InlineMessage kind="error">{`${t(`builder.home.err.${problem.code}`)}${problem.code === 'too_many' ? '' : ` (#${problem.index + 1})`}`}</InlineMessage> : null}
      {error ? <InlineMessage kind="error">{error}</InlineMessage> : null}
      <View style={styles.buttons}>
        <NeuButton title={t('builder.home.preview')} variant="secondary" onPress={runPreview} loading={preview.isPending} disabled={stats.length === 0 || problem !== null} />
        {!readOnly ? <NeuButton title={t('builder.home.save')} onPress={runSave} loading={save.isPending} disabled={!changed || problem !== null} /> : null}
      </View>

      {cards ? (
        <View style={styles.preview}>
          <Text style={[styles.title, { color: theme.text }]}>{t('builder.home.preview_title')}</Text>
          <View style={styles.grid}>{cards.map((c, i) => <HomeStatCard key={`${c.field_key}-${i}`} card={c} />)}</View>
        </View>
      ) : null}
    </View>
  );
}

function swap<T>(list: readonly T[], a: number, b: number): T[] {
  const out = [...list];
  [out[a], out[b]] = [out[b], out[a]];
  return out.map((x, i) => ({ ...(x as object), sort: i + 1 }) as T);
}

const styles = StyleSheet.create({
  card: { marginBottom: 12 },
  title: { fontSize: FontSize.base, fontWeight: '800', marginBottom: 2 },
  name: { fontSize: FontSize.sm, fontWeight: '800', marginBottom: 6 },
  hint: { fontSize: FontSize.sm, marginBottom: 8 },
  buttons: { flexDirection: 'row', gap: 8, marginVertical: 8, flexWrap: 'wrap' },
  preview: { marginTop: 8 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 16, alignItems: 'stretch' },
});
