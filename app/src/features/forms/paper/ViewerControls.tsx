import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius } from '../../../constants/theme';
import { useTheme } from '../../../lib/theme';

export type ZoomControlsProps = {
  /** "100%" style label of the current zoom. */
  label: string;
  onFit: () => void;
  onActual?: () => void;
  onIn: () => void;
  onOut: () => void;
  canIn: boolean;
  canOut: boolean;
};

/** Zoom buttons of the paper view: fit, 100%, minus, plus. Work with a keyboard and a screen reader as well as a pinch. */
export function ZoomControls({ label, onFit, onActual, onIn, onOut, canIn, canOut }: ZoomControlsProps) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  return (
    <View style={styles.row} accessibilityRole="toolbar" accessibilityLabel={t('paper.zoom')}>
      <Btn title={t('paper.fit')} onPress={onFit} />
      {onActual ? <Btn title="100%" onPress={onActual} /> : null}
      <Btn title="−" a11y={t('paper.zoom_out')} onPress={onOut} disabled={!canOut} narrow />
      <Text style={[styles.label, { color: theme.textSoft }]} accessibilityLiveRegion="polite">{label}</Text>
      <Btn title="+" a11y={t('paper.zoom_in')} onPress={onIn} disabled={!canIn} narrow />
    </View>
  );
}

function Btn({ title, onPress, a11y, disabled, narrow }: { title: string; onPress: () => void; a11y?: string; disabled?: boolean; narrow?: boolean }) {
  const { theme } = useTheme();
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={a11y ?? title}
      accessibilityState={{ disabled: !!disabled }}
      disabled={disabled}
      onPress={onPress}
      style={[styles.btn, narrow ? styles.narrow : null, { backgroundColor: theme.inputBg, borderColor: theme.borderStrong, opacity: disabled ? 0.45 : 1 }]}
    >
      <Text style={[styles.btnText, { color: theme.text }]}>{title}</Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', gap: 8, flexWrap: 'wrap' },
  btn: { minHeight: 44, minWidth: 44, paddingHorizontal: 14, borderRadius: Radius.control, borderWidth: 1, alignItems: 'center', justifyContent: 'center' },
  narrow: { paddingHorizontal: 0 },
  btnText: { fontFamily: Fonts.bodySemi, fontSize: FontSize.base },
  label: { minWidth: 48, textAlign: 'center', fontFamily: Fonts.body, fontSize: FontSize.sm },
});
