/** The right-hand pane (docs/p5/DESIGN.md 4.1): the properties of the selected node, grouped, driven by the registry. */
import { ScrollView, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize } from '../../constants/theme';
import { useTheme } from '../../lib/theme';
import type { FormDefinition } from '../forms/types';
import type { Path } from './dnd/ops';
import { nodeInfo, nodeTitle } from './nodeInfo';
import { PropertyField, type FieldContext } from './PropertyField';
import { byGroup } from './properties';
import { setProp } from './setProp';

type Props = {
  definition: FormDefinition;
  selection: Path;
  onChange: (next: FormDefinition) => void;
  ctx: Omit<FieldContext, 'ownKey' | 'columnKeys'>;
  disabled?: boolean;
};

export function PropertyPanel({ definition, selection, onChange, ctx, disabled }: Props) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const info = nodeInfo(definition, selection);
  if (!info) {
    return <View style={styles.pad}><Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.nothing_selected')}</Text></View>;
  }
  const sectionNode = info.sectionPath ? (info.sectionPath.length ? nodeInfo(definition, info.sectionPath)?.node : undefined) : undefined;
  const columns = (info.kind === 'section' ? info.node.columns : sectionNode?.columns) as { key?: string }[] | undefined;
  const fieldCtx: FieldContext = {
    ...ctx,
    columnKeys: (columns ?? []).map((c) => c.key ?? '').filter(Boolean),
    ownKey: typeof info.node.key === 'string' ? info.node.key : undefined,
  };
  const heading = info.kind === 'document' ? t('builder.the_form') : nodeTitle(info.node);
  const typeText = info.kind === 'section' ? t(`layouts.${info.node.layout}`, { defaultValue: String(info.node.layout ?? '') })
    : info.kind === 'document' ? t('builder.document')
    : typeof info.node.type === 'string' ? t(`field_types.${info.node.type}`, { defaultValue: info.node.type }) : t(`builder.kind.${info.kind}`);

  return (
    <ScrollView contentContainerStyle={styles.pad} keyboardShouldPersistTaps="handled">
      <Text style={[styles.kind, { color: theme.textSoft }]}>{typeText}</Text>
      <Text style={[styles.title, { color: theme.text }]} numberOfLines={2}>{heading}</Text>
      {byGroup(info.props).map((g) => (
        <View key={g.group} style={styles.section}>
          <Text style={[styles.groupHead, { color: theme.accent, borderBottomColor: theme.border }]}>{t(`builder.group.${g.group}`)}</Text>
          {g.props.map((p) => (
            <PropertyField
              key={`${selection.join('/')}:${p.key}`}
              def={p}
              value={info.node[p.key]}
              ctx={fieldCtx}
              disabled={disabled || (info.kind === 'document' && p.key === 'key')}
              onChange={(v) => onChange(setProp(definition, selection, p.key, v))}
            />
          ))}
        </View>
      ))}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  pad: { padding: 16 },
  hint: { fontSize: FontSize.sm },
  kind: { fontSize: FontSize.xs, fontWeight: '700', textTransform: 'uppercase', letterSpacing: 0.5 },
  title: { fontSize: FontSize.lg, fontWeight: '800', marginTop: 2, marginBottom: 8 },
  section: { marginTop: 8 },
  groupHead: { fontSize: FontSize.sm, fontWeight: '800', paddingBottom: 4, marginBottom: 8, borderBottomWidth: 1 },
});
