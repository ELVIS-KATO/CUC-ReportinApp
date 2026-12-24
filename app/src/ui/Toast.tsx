import { Pressable, StyleSheet, Text, View } from 'react-native';
import Animated from 'react-native-reanimated';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius, elevation } from '../constants/theme';
import { useMotion } from '../hooks/use-motion';
import { useTheme } from '../lib/theme';
import type { ToastKind } from '../lib/toast-queue';
import { Icon } from './Icon';

type Props = {
  message: string;
  kind?: ToastKind;
  onDismiss?: () => void;
  actionLabel?: string;
  onAction?: () => void;
  testID?: string;
};

/**
 * One transient message (L30): solid raised surface, a status icon (never colour alone), the text and a
 * dismiss button of 44 px. Animates through useMotion. Shown by ToastProvider; do not mount it by hand.
 */
export function Toast({ message, kind = 'info', onDismiss, actionLabel, onAction, testID }: Props) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const motion = useMotion();
  const tone = { info: theme.link, success: theme.good, error: theme.danger }[kind];
  return (
    <Animated.View entering={motion.toast.entering} exiting={motion.toast.exiting} layout={motion.listInsert.layout} testID={testID}>
      <View style={[styles.toast, elevation(theme, 2), { backgroundColor: theme.surface3, borderColor: theme.border }]}>
        <Icon name={kind === 'success' ? 'check' : kind === 'error' ? 'alert' : 'announcements'} size={20} color={tone} />
        <Text style={[styles.text, { color: theme.text }]}>{message}</Text>
        {actionLabel && onAction ? (
          <Pressable accessibilityRole="button" onPress={onAction} style={styles.action}>
            <Text style={[styles.actionText, { color: theme.link }]}>{actionLabel}</Text>
          </Pressable>
        ) : null}
        {onDismiss ? (
          <Pressable accessibilityRole="button" accessibilityLabel={t('ui.dismiss')} onPress={onDismiss} style={styles.close}>
            <Icon name="close" size={16} color={theme.textSoft} />
          </Pressable>
        ) : null}
      </View>
    </Animated.View>
  );
}

const styles = StyleSheet.create({
  toast: {
    minHeight: 48,
    maxWidth: 560,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    borderRadius: Radius.control,
    borderWidth: 1,
    paddingLeft: 14,
    paddingRight: 4,
    paddingVertical: 4,
  },
  text: { flexShrink: 1, fontSize: FontSize.sm, fontFamily: Fonts.bodySemi },
  action: { minHeight: 44, paddingHorizontal: 8, justifyContent: 'center' },
  actionText: { fontSize: FontSize.sm, fontFamily: Fonts.bodyBold },
  close: { width: 44, height: 44, alignItems: 'center', justifyContent: 'center' },
});
