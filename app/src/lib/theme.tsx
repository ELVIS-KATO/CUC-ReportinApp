import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';

import { DarkTheme, LightTheme, type Theme } from '../constants/theme';
import { useColorScheme } from '../hooks/use-color-scheme';
import { usePrinting } from '../hooks/use-printing';
import { useAuth } from './auth';
import { detectLiteLook } from './lite-look';
import { getLocalPreferences, pushPreferences, setLocalPreferences, type ThemeMode } from './preferences';

type ThemeState = {
  /** What the user picked: light, dark or follow-the-OS. */
  mode: ThemeMode;
  /** The theme actually in force after resolving "system". */
  resolved: 'light' | 'dark';
  /** Token set for the resolved theme (spec 7.1). */
  theme: Theme;
  /** "Lite look" — solid surfaces instead of glass/blur (spec 7.9). */
  liteLook: boolean;
  setMode: (mode: ThemeMode) => void;
  setLiteLook: (on: boolean) => void;
};

const ThemeContext = createContext<ThemeState | null>(null);

export function ThemeProvider({ children }: { children: ReactNode }) {
  const { user } = useAuth();
  const systemScheme = useColorScheme();
  const [mode, setModeState] = useState<ThemeMode>('system');
  // Default: auto-detected (low-memory phone); a saved device or account choice wins.
  const [liteLook, setLiteLookState] = useState<boolean>(() => detectLiteLook());

  // Pre-login: whatever this device last chose.
  useEffect(() => {
    void getLocalPreferences().then((prefs) => {
      if (prefs.theme) setModeState(prefs.theme);
      if (prefs.lite_look !== undefined) setLiteLookState(prefs.lite_look);
    });
  }, []);

  // Post-login: the account's saved preferences win over the device copy.
  // Render-phase adjustment (React's recommended alternative to syncing props in an effect).
  // Normalise to null first — `user?.theme` is `undefined` while logged out and
  // must compare equal across renders or the adjustment never settles.
  const userTheme = user?.theme ?? null;
  const userLite = user?.lite_look ?? null;
  const [seenPrefs, setSeenPrefs] = useState<{ theme: ThemeMode | null; lite: boolean | null } | null>(null);
  if (seenPrefs === null || userTheme !== seenPrefs.theme || userLite !== seenPrefs.lite) {
    setSeenPrefs({ theme: userTheme, lite: userLite });
    if (userTheme) setModeState(userTheme);
    if (userLite !== null) setLiteLookState(userLite);
  }

  const setMode = useCallback(
    (next: ThemeMode) => {
      setModeState(next);
      void setLocalPreferences({ theme: next });
      if (user) void pushPreferences({ theme: next }).catch(() => undefined);
    },
    [user],
  );

  const setLiteLook = useCallback(
    (on: boolean) => {
      setLiteLookState(on);
      void setLocalPreferences({ lite_look: on });
      if (user) void pushPreferences({ lite_look: on }).catch(() => undefined);
    },
    [user],
  );

  const printing = usePrinting();
  const resolved: 'light' | 'dark' = printing ? 'light' : mode === 'system' ? (systemScheme === 'dark' ? 'dark' : 'light') : mode;

  const value = useMemo<ThemeState>(
    () => ({
      mode,
      resolved,
      theme: resolved === 'dark' ? DarkTheme : LightTheme,
      liteLook,
      setMode,
      setLiteLook,
    }),
    [mode, resolved, liteLook, setMode, setLiteLook],
  );

  return <ThemeContext.Provider value={value}>{children}</ThemeContext.Provider>;
}

export function useTheme(): ThemeState {
  const ctx = useContext(ThemeContext);
  if (!ctx) throw new Error('useTheme must be used inside ThemeProvider');
  return ctx;
}
