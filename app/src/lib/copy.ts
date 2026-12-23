import { Platform, Share } from 'react-native';

/**
 * Copy text for the user. Web uses the clipboard; native has no clipboard module in the
 * app (no extra library), so it opens the system share sheet, which has a Copy action.
 * Returns true when the text was placed on the clipboard (web) or the sheet was shown.
 */
export async function copyText(text: string): Promise<boolean> {
  try {
    if (Platform.OS === 'web') {
      if (typeof navigator !== 'undefined' && navigator.clipboard) {
        await navigator.clipboard.writeText(text);
        return true;
      }
      return false;
    }
    await Share.share({ message: text });
    return true;
  } catch {
    return false;
  }
}
