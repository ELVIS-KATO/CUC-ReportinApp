import { Platform, type TextStyle, type ViewStyle } from 'react-native';

import { FontSize, Fonts, Radius, type Theme } from '../constants/theme';

/**
 * Shared OpenMRS O3 / Carbon input look: label above, hairline border that
 * darkens on hover/focus, 2px focus ring (visible on web keyboard focus),
 * red border plus message on error. One place so every control matches.
 */
export function fieldBox(theme: Theme, state: { focused?: boolean; error?: boolean; disabled?: boolean }): ViewStyle {
  const web = Platform.OS === 'web'
    ? ({ outlineStyle: 'solid', outlineWidth: state.focused ? 2 : 0, outlineColor: theme.link, outlineOffset: 1 } as unknown as ViewStyle)
    : null;
  return {
    minHeight: 48,
    borderRadius: Radius.control,
    borderWidth: state.focused || state.error ? 2 : 1,
    borderColor: state.error ? theme.danger : state.focused ? theme.link : theme.borderStrong,
    backgroundColor: state.disabled ? theme.hover : theme.inputBg,
    paddingHorizontal: 14,
    opacity: state.disabled ? 0.6 : 1,
    ...web,
  };
}

export function labelStyle(theme: Theme): TextStyle {
  return { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi, color: theme.text, marginBottom: 6 };
}

export function helperStyle(theme: Theme): TextStyle {
  return { fontSize: FontSize.xs, lineHeight: 16, fontFamily: Fonts.body, color: theme.textSoft, marginTop: 4 };
}

export function errorStyle(theme: Theme): TextStyle {
  return { fontSize: FontSize.xs, lineHeight: 16, fontFamily: Fonts.bodySemi, color: theme.danger, marginTop: 4 };
}
