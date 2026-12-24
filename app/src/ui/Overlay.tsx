import { useEffect, useState, type ReactNode } from 'react';
import { Modal as RnModal, Pressable, StyleSheet, Text, View, type StyleProp, type ViewStyle } from 'react-native';
import Animated from 'react-native-reanimated';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius, elevation } from '../constants/theme';
import { useMotion } from '../hooks/use-motion';
import { useTheme } from '../lib/theme';
import { GlassSurface } from './GlassSurface';

type Props = {
  visible: boolean;
  onClose: () => void;
  /** 'dialog' is centred, 'sheet' is anchored to the bottom edge. */
  variant: 'dialog' | 'sheet';
  title?: string;
  children: ReactNode;
  /** Extra style for the panel (e.g. max height of a list sheet). */
  panelStyle?: StyleProp<ViewStyle>;
};

/**
 * Shared frame for every dialog and sheet (L26, L28): a scrim, a glass panel and the
 * Reanimated open/close motion through `useMotion()`. The RN Modal itself never animates
 * (animationType none) so reduce motion is honoured in one place; the Modal stays mounted
 * for the length of the exit animation.
 *
 * The scrim click-catcher is a sibling behind the panel, never its parent: on web a Pressable
 * is a <button>, and nesting the panel's own buttons in it is invalid markup.
 */
export function Overlay({ visible, onClose, variant, title, children, panelStyle }: Props) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const motion = useMotion();
  const [shown, setShown] = useState(visible);
  if (visible && !shown) setShown(true);
  const exitMs = motion.ms(variant === 'sheet' ? 'sheet' : 'dialog');
  useEffect(() => {
    if (visible || !shown) return undefined;
    const id = setTimeout(() => setShown(false), exitMs);
    return () => clearTimeout(id);
  }, [visible, shown, exitMs]);

  const preset = variant === 'sheet' ? motion.sheet : motion.dialog;
  const sheet = variant === 'sheet';

  return (
    <RnModal visible={visible || shown} transparent animationType={motion.modalAnimation} onRequestClose={onClose}>
      <View pointerEvents={visible ? 'auto' : 'none'} style={[styles.root, sheet ? styles.rootSheet : styles.rootDialog]} {...({ dataSet: { overlayRoot: '1' } } as object)}>
        {visible ? (
          <Animated.View
            entering={motion.backdrop.entering}
            exiting={motion.backdrop.exiting}
            style={[StyleSheet.absoluteFill, { backgroundColor: theme.scrim }]}
          >
            <Pressable
              style={StyleSheet.absoluteFill}
              onPress={onClose}
              accessibilityRole="button"
              accessibilityLabel={t('common.close')}
            />
          </Animated.View>
        ) : null}
        {visible ? (
          <Animated.View
            entering={preset.entering}
            exiting={preset.exiting}
            style={sheet ? styles.wrapSheet : styles.wrapDialog}
            onStartShouldSetResponder={() => true}
          >
            <GlassSurface
              level="raised"
              style={[
                styles.panel,
                sheet ? styles.panelSheet : null,
                elevation(theme, 3),
                panelStyle,
              ]}
            >
              {sheet ? <View style={[styles.handle, { backgroundColor: theme.handle }]} /> : null}
              {title ? <Text accessibilityRole="header" style={[styles.title, { color: theme.text }]}>{title}</Text> : null}
              {children}
            </GlassSurface>
          </Animated.View>
        ) : null}
      </View>
    </RnModal>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1 },
  rootDialog: { alignItems: 'center', justifyContent: 'center', padding: 20 },
  rootSheet: { justifyContent: 'flex-end' },
  wrapDialog: { width: '100%', maxWidth: 480, zIndex: 1, elevation: 4 },
  wrapSheet: { width: '100%', zIndex: 1, elevation: 4 },
  panel: { borderRadius: Radius.card, padding: 20, overflow: 'hidden' },
  panelSheet: { borderBottomLeftRadius: 0, borderBottomRightRadius: 0, paddingTop: 12, paddingBottom: 28 },
  handle: { alignSelf: 'center', width: 44, height: 5, borderRadius: Radius.pill, marginBottom: 10 },
  title: { fontSize: FontSize.lg, fontFamily: Fonts.heading, marginBottom: 12 },
});
