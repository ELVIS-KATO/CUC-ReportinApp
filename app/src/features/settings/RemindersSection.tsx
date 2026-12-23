import { useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts } from '../../constants/theme';
import { ApiError } from '../../lib/api';
import { useTheme } from '../../lib/theme';
import { GlassCard } from '../../ui/GlassCard';
import { NeuButton } from '../../ui/NeuButton';
import { NeuInput } from '../../ui/NeuInput';
import { parseReminderDays } from '../admin/reminderDays';
import { useSaveSettings, type AdminSettings } from './api';
import { Banner } from './parts';

/** Due date offset and reminder days: the phase 1 shortcut fields of `PUT /admin/settings`. */
export function RemindersSection({ settings }: { settings: AdminSettings['settings'] }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const save = useSaveSettings();
  const [offset, setOffset] = useState<string | null>(null);
  const [before, setBefore] = useState<string | null>(null);
  const [after, setAfter] = useState<string | null>(null);
  const [banner, setBanner] = useState<{ tone: 'ok' | 'error'; text: string } | null>(null);

  const offsetRaw = offset ?? String(settings.due_offset_days);
  const beforeRaw = before ?? String(settings.reminder_days_before?.[0] ?? '');
  const afterRaw = after ?? String(settings.reminder_days_after?.[0] ?? '');
  const b = parseReminderDays(beforeRaw);
  const a = parseReminderDays(afterRaw);
  const offsetOk = /^\d+$/.test(offsetRaw.trim());
  const valid = b !== null && a !== null && offsetOk;
  const dirty = offset !== null || before !== null || after !== null;

  return (
    <GlassCard style={styles.card}>
      <Text accessibilityRole="header" style={[styles.title, { color: theme.text }]}>{t('settings.groups.reminders')}</Text>
      <Text style={[styles.intro, { color: theme.textSoft }]}>{t('admin.reminder_window_hint')}</Text>
      <NeuInput label={t('admin.due_offset_placeholder')} value={offsetRaw} onChangeText={setOffset} keyboardType="number-pad" error={offsetOk ? undefined : t('settings.number_required')} />
      <NeuInput label={t('admin.reminder_days_before_placeholder')} value={beforeRaw} onChangeText={setBefore} keyboardType="number-pad" error={b === null ? t('admin.reminder_days_invalid') : undefined} />
      <NeuInput label={t('admin.reminder_days_after_placeholder')} value={afterRaw} onChangeText={setAfter} keyboardType="number-pad" error={a === null ? t('admin.reminder_days_invalid') : undefined} />
      {banner ? <Banner tone={banner.tone}>{banner.text}</Banner> : null}
      <View style={styles.actions}>
        <NeuButton
          title={t('common.save')}
          loading={save.isPending}
          disabled={!dirty || !valid}
          onPress={() => {
            setBanner(null);
            save.mutate(
              { due_offset_days: Number(offsetRaw), reminder_days_before: b ?? [], reminder_days_after: a ?? [] },
              {
                onSuccess: () => { setOffset(null); setBefore(null); setAfter(null); setBanner({ tone: 'ok', text: t('common.saved') }); },
                onError: (e) => setBanner({ tone: 'error', text: e instanceof ApiError ? e.message : t('settings.save_failed') }),
              },
            );
          }}
        />
      </View>
    </GlassCard>
  );
}

const styles = StyleSheet.create({
  card: { padding: 20 },
  title: { fontFamily: Fonts.headingSemi, fontSize: FontSize.lg, marginBottom: 6 },
  intro: { fontFamily: Fonts.body, fontSize: FontSize.sm, lineHeight: 20, marginBottom: 14 },
  actions: { flexDirection: 'row', gap: 8, marginTop: 8 },
});
