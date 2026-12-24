import { type TextStyle, type ViewStyle } from 'react-native';

import { FontSize, Fonts, Radius, type Theme } from '../constants/theme';

/**
 * Shared underline input look (L25, OpenMRS O3 / Carbon): label above, a filled field with only a
 * bottom border that thickens from 1px to 2px on focus, red on error. The web focus ring comes
 * from the one global `:focus-visible` rule (lib/print-css), so no outline is set here.
 * One place so every control matches.
 */
export function fieldBox(theme: Theme, state: { focused?: boolean; error?: boolean; disabled?: boolean }): ViewStyle {
  const thick = state.focused || state.error;
  return {
    minHeight: 48,
    borderTopLeftRadius: Radius.control,
    borderTopRightRadius: Radius.control,
    borderBottomLeftRadius: 0,
    borderBottomRightRadius: 0,
    borderWidth: 0,
    borderBottomWidth: thick ? 2 : 1,
    borderBottomColor: state.error ? theme.danger : state.focused ? theme.link : theme.borderStrong,
    backgroundColor: state.disabled ? theme.hover : theme.field,
    paddingHorizontal: 14,
    opacity: state.disabled ? 0.6 : 1,
  };
}

/**
 * Web markers (data-field / data-field-input): the field container shows the keyboard focus ring
 * once (lib/print-css) and the inner input drops its own outline. Ignored on native.
 */
export const FIELD_PROPS = { dataSet: { field: '1' } } as object;
export const FIELD_INPUT_PROPS = { dataSet: { fieldInput: '1' } } as object;

export function labelStyle(theme: Theme): TextStyle {
  return { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi, color: theme.text, marginBottom: 6 };
}

export function helperStyle(theme: Theme): TextStyle {
  return { fontSize: FontSize.xs, lineHeight: 16, fontFamily: Fonts.body, color: theme.textSoft, marginTop: 4 };
}

export function errorStyle(theme: Theme): TextStyle {
  return { fontSize: FontSize.xs, lineHeight: 16, fontFamily: Fonts.bodySemi, color: theme.danger, marginTop: 4 };
}
