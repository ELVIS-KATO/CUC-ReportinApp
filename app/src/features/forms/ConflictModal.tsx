import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius } from '../../constants/theme';
import { useTheme } from '../../lib/theme';
import { Modal } from '../../ui/Modal';
import { fieldLabelForPath } from './fieldLabel';
import type { FormDefinition } from './types';
import { NeuButton } from '../../ui/NeuButton';

/** One path both people changed (409 draft_conflict, D66). */
export type DraftConflict = {
  path: string;
  theirs: unknown;
  mine: unknown;
  by: { id: number; name: string | null } | null;
  at: string;
};

export type ConflictChoice = 'theirs' | 'mine';

const show = (v: unknown) => (v === null || v === undefined || v === '' ? '—' : typeof v === 'object' ? JSON.stringify(v) : String(v));

/** Asks, per field, whether to keep the other person's value or your own. */
export function ConflictModal({
  conflicts,
  definition,
  onResolve,
  onClose,
}: {
  conflicts: DraftConflict[] | null;
  definition?: Pick<FormDefinition, 'sections'> | null;
  onResolve: (choices: Record<string, ConflictChoice>) => void;
  onClose: () => void;
}) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [choices, setChoices] = useState<Record<string, ConflictChoice>>({});
  const list = conflicts ?? [];
  const choose = (path: string, c: ConflictChoice) => setChoices((s) => ({ ...s, [path]: c }));
  const complete = list.length > 0 && list.every((c) => choices[c.path]);

  return (
    <Modal visible={conflicts !== null} title={t('fill.conflict_title')} onClose={onClose}>
      <Text style={[styles.hint, { color: theme.textSoft }]}>{t('fill.conflict_hint')}</Text>
      {list.map((c) => (
        <View key={c.path} style={[styles.row, { borderColor: theme.glassBorder }]}>
          <Text style={[styles.path, { color: theme.text }]}>{fieldLabelForPath(definition, c.path)}</Text>
          {(['theirs', 'mine'] as const).map((k) => {
            const on = choices[c.path] === k;
            return (
              <Pressable
                key={k}
                accessibilityRole="radio"
                accessibilityState={{ selected: on }}
                onPress={() => choose(c.path, k)}
                style={[styles.option, { borderColor: on ? theme.accent : theme.glassBorder, backgroundColor: theme.inputBg }]}
              >
                <Text style={[styles.optLabel, { color: theme.textSoft }]}>
                  {k === 'theirs' ? t('fill.conflict_theirs', { name: c.by?.name ?? t('fill.conflict_someone') }) : t('fill.conflict_mine')}
                </Text>
                <Text style={[styles.optValue, { color: theme.text }]}>{show(k === 'theirs' ? c.theirs : c.mine)}</Text>
              </Pressable>
            );
          })}
        </View>
      ))}
      <NeuButton title={t('fill.conflict_apply')} disabled={!complete} onPress={() => { onResolve(choices); setChoices({}); }} />
    </Modal>
  );
}

const styles = StyleSheet.create({
  hint: { fontSize: FontSize.sm, fontFamily: Fonts.body, marginBottom: 10 },
  row: { borderBottomWidth: 1, paddingVertical: 8, gap: 6 },
  path: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm },
  option: { borderWidth: 1.5, borderRadius: Radius.control, padding: 10 },
  optLabel: { fontSize: FontSize.xs, fontFamily: Fonts.body },
  optValue: { fontSize: FontSize.base, fontFamily: Fonts.body },
});
