import { router } from 'expo-router';
import { useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts } from '../../constants/theme';
import { useTheme } from '../../lib/theme';
import { GlassCard } from '../../ui/GlassCard';
import { NeuButton } from '../../ui/NeuButton';
import { NeuInput } from '../../ui/NeuInput';
import { ErrorState, SkeletonBlock } from '../../ui/states';
import { Banner, Tag } from '../settings/parts';
import { useStructureTypes, useStructureWrite, type StructureType } from './api';
import { HistoryDialog } from './HistoryDialog';
import { isTypeKey, suggestTypeKey } from './model';
import { dialogStyles, ErrorLine, errorText } from './parts';

/** Church types and district types: add, rename, retire, restore. Luganda names live on the Terminology screen. */
export function TypesPanel({ onNotice }: { onNotice: (m: string) => void }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  return (
    <View>
      <Banner tone="info">{t('structure.types_luganda')}</Banner>
      <View style={styles.linkRow}>
        <NeuButton title={t('structure.open_terminology')} variant="secondary" onPress={() => router.push('/(app)/admin/terminology' as never)} />
      </View>
      <TypeSection level="church" title={t('structure.church_types')} onNotice={onNotice} />
      <TypeSection level="district" title={t('structure.district_types')} hint={t('structure.district_types_hint')} onNotice={onNotice} />
      <Text style={[styles.hint, { color: theme.textSoft }]}>{t('structure.types_keys_note')}</Text>
    </View>
  );
}

function TypeSection({ level, title, hint, onNotice }: { level: 'church' | 'district'; title: string; hint?: string; onNotice: (m: string) => void }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const q = useStructureTypes(level, true);
  const write = useStructureWrite();
  const [adding, setAdding] = useState(false);
  const [key, setKey] = useState('');
  const [keyTouched, setKeyTouched] = useState(false);
  const [name, setName] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [history, setHistory] = useState<StructureType | null>(null);
  const [editing, setEditing] = useState<{ id: number; name: string } | null>(null);
  const [retiring, setRetiring] = useState<StructureType | null>(null);

  const types = q.data ?? [];
  const keyValue = keyTouched ? key : suggestTypeKey(name);
  const addValid = name.trim() !== '' && isTypeKey(keyValue);

  const create = () => {
    setError(null);
    write.createType.mutate({ level, key: keyValue, name: name.trim(), sort: types.length ? Math.max(...types.map((x) => x.sort)) + 1 : 1 }, {
      onSuccess: () => { onNotice(t('structure.type_added', { name: name.trim() })); setAdding(false); setName(''); setKey(''); setKeyTouched(false); },
      onError: (e) => setError(errorText(t, e)),
    });
  };

  const rename = () => {
    if (!editing) return;
    setError(null);
    write.updateType.mutate({ id: editing.id, name: editing.name.trim() }, {
      onSuccess: () => { onNotice(t('structure.saved')); setEditing(null); },
      onError: (e) => setError(errorText(t, e)),
    });
  };

  return (
    <GlassCard style={styles.card}>
      <View style={styles.headRow}>
        <Text accessibilityRole="header" style={[styles.title, { color: theme.text }]}>{title}</Text>
        <NeuButton title={t('structure.add_type')} variant="secondary" onPress={() => setAdding((v) => !v)} />
      </View>
      {hint ? <Text style={[styles.hint, { color: theme.textSoft }]}>{hint}</Text> : null}
      {q.isLoading ? <SkeletonBlock lines={3} /> : null}
      {q.error ? <ErrorState message={q.error.message} onRetry={() => void q.refetch()} /> : null}
      {q.data && types.length === 0 && !hint ? <Text style={[styles.hint, { color: theme.textSoft }]}>{t('structure.no_types')}</Text> : null}

      {adding ? (
        <View style={[styles.addBox, { borderColor: theme.border }]}>
          <NeuInput label={t('structure.type_name_en')} value={name} onChangeText={setName} maxLength={100} />
          <NeuInput
            label={t('structure.type_key')}
            value={keyValue}
            onChangeText={(v) => { setKey(v.toLowerCase()); setKeyTouched(true); }}
            autoCapitalize="none"
            maxLength={16}
            helper={t('structure.type_key_help')}
            error={keyValue !== '' && !isTypeKey(keyValue) ? t('structure.type_key_invalid') : undefined}
          />
          <ErrorLine>{error}</ErrorLine>
          <View style={dialogStyles.buttons}>
            <NeuButton title={t('common.cancel')} variant="secondary" onPress={() => setAdding(false)} />
            <NeuButton title={t('common.save')} onPress={create} disabled={!addValid || write.createType.isPending} loading={write.createType.isPending} />
          </View>
        </View>
      ) : null}

      {types.map((ty) => {
        const retired = !!ty.retired_on;
        const isEditing = editing?.id === ty.id;
        return (
          <View key={ty.id} style={[styles.typeRow, { borderColor: theme.border }]}>
            <View style={{ flex: 1, minWidth: 200 }}>
              {isEditing ? (
                <NeuInput label={t('structure.type_name_en')} value={editing.name} onChangeText={(v) => setEditing({ id: ty.id, name: v })} maxLength={100} />
              ) : (
                <Text style={[styles.name, { color: retired ? theme.textSoft : theme.text }]}>{ty.name}</Text>
              )}
              <Text style={[styles.hint, { color: theme.textSoft, marginTop: 0 }]}>
                {ty.key} · {t('structure.in_use', { count: ty.in_use })}
              </Text>
            </View>
            {retired ? <Tag label={t('structure.retired_on', { date: ty.retired_on })} tone="warn" /> : null}
            <View style={styles.typeActions}>
              {isEditing ? (
                <>
                  <NeuButton title={t('common.save')} onPress={rename} disabled={editing.name.trim() === '' || write.updateType.isPending} />
                  <NeuButton title={t('common.cancel')} variant="secondary" onPress={() => setEditing(null)} />
                </>
              ) : (
                <>
                  <NeuButton title={t('structure.rename')} variant="secondary" onPress={() => { setError(null); setEditing({ id: ty.id, name: ty.name }); }} />
                  {retired ? (
                    <NeuButton title={t('structure.restore')} variant="secondary" onPress={() => write.restore.mutate({ kind: 'type', id: ty.id }, { onSuccess: () => onNotice(t('structure.restored_done', { name: ty.name })), onError: (e) => setError(errorText(t, e)) })} />
                  ) : (
                    <NeuButton title={t('structure.retire')} variant="secondary" onPress={() => { setError(null); setRetiring(ty); }} />
                  )}
                  <NeuButton title={t('structure.history')} variant="ghost" onPress={() => setHistory(ty)} />
                </>
              )}
            </View>
            {retiring?.id === ty.id ? (
              <View style={[styles.confirmBox, { borderColor: theme.warn }]}>
                <Text style={[styles.hint, { color: theme.text, marginTop: 0 }]}>{t('structure.retire_type_confirm', { name: ty.name, count: ty.in_use })}</Text>
                <View style={dialogStyles.buttons}>
                  <NeuButton title={t('common.cancel')} variant="secondary" onPress={() => setRetiring(null)} />
                  <NeuButton
                    title={t('structure.confirm_retire')}
                    variant="danger"
                    loading={write.retireType.isPending}
                    onPress={() => write.retireType.mutate(ty.id, {
                      onSuccess: () => { setRetiring(null); onNotice(t('structure.retired_done', { name: ty.name, date: t('structure.today') })); },
                      onError: (e) => { setRetiring(null); setError(errorText(t, e)); },
                    })}
                  />
                </View>
              </View>
            ) : null}
          </View>
        );
      })}
      {!adding ? <ErrorLine>{error}</ErrorLine> : null}
      {history ? <HistoryDialog kind="type" item={history} onClose={() => setHistory(null)} /> : null}
    </GlassCard>
  );
}

const styles = StyleSheet.create({
  linkRow: { flexDirection: 'row', marginBottom: 14 },
  card: { marginBottom: 16 },
  headRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 10, flexWrap: 'wrap' },
  title: { fontFamily: Fonts.headingSemi, fontSize: FontSize.lg },
  hint: { fontFamily: Fonts.body, fontSize: FontSize.sm, marginTop: 4, marginBottom: 6 },
  name: { fontFamily: Fonts.bodySemi, fontSize: FontSize.base },
  addBox: { borderWidth: 1, borderRadius: 8, padding: 12, marginVertical: 10 },
  typeRow: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 10, borderTopWidth: StyleSheet.hairlineWidth, paddingVertical: 10 },
  confirmBox: { width: '100%', borderWidth: 1, borderRadius: 8, padding: 10 },
  typeActions: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
});
