import { Inter_400Regular, Inter_500Medium, Inter_600SemiBold, Inter_700Bold } from '@expo-google-fonts/inter';
import {
  PlusJakartaSans_600SemiBold,
  PlusJakartaSans_700Bold,
  PlusJakartaSans_800ExtraBold,
} from '@expo-google-fonts/plus-jakarta-sans';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { useFonts } from 'expo-font';
import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { useEffect } from 'react';

import i18n from '../i18n';
import { AuthProvider, useAuth } from '../lib/auth';
import { ConfigProvider } from '../lib/ConfigProvider';
import { getLocalPreferences } from '../lib/preferences';
import { ThemeProvider, useTheme } from '../lib/theme';
import { ToastProvider } from '../ui/ToastProvider';
import { WebGlobalStyles } from '../ui/WebGlobalStyles';

const queryClient = new QueryClient({
  defaultOptions: {
    queries: { staleTime: 30_000, retry: 1, refetchOnWindowFocus: true },
  },
});

/** Keeps i18next aligned with the device choice pre-login and the account's language after it. */
function LanguageSync() {
  const { user } = useAuth();
  useEffect(() => {
    void getLocalPreferences().then((prefs) => {
      if (prefs.language) void i18n.changeLanguage(prefs.language);
    });
  }, []);
  useEffect(() => {
    if (user?.language) void i18n.changeLanguage(user.language);
  }, [user?.language]);
  return null;
}

function ThemedStatusBar() {
  const { resolved } = useTheme();
  return <StatusBar style={resolved === 'dark' ? 'light' : 'dark'} />;
}

export default function RootLayout() {
  // Bundled fonts only (spec 7.1) — the google-fonts packages embed .ttf assets,
  // so the app makes zero runtime font requests.
  const [fontsLoaded] = useFonts({
    PlusJakartaSans_600SemiBold,
    PlusJakartaSans_700Bold,
    PlusJakartaSans_800ExtraBold,
    Inter_400Regular,
    Inter_500Medium,
    Inter_600SemiBold,
    Inter_700Bold,
  });

  if (!fontsLoaded) return null;

  return (
    <QueryClientProvider client={queryClient}>
      <AuthProvider>
        <ConfigProvider>
        <ThemeProvider>
          <LanguageSync />
          <WebGlobalStyles />
          <ToastProvider>
          <ThemedStatusBar />
          <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: 'transparent' } }}>
            <Stack.Screen name="index" />
            <Stack.Screen name="login" />
            <Stack.Screen name="register" />
            <Stack.Screen name="forgot-password" />
            <Stack.Screen name="reset-password" />
            <Stack.Screen name="pending" />
            {/* D76: cannot be swiped away; the only way out is a new password or signing out. */}
            <Stack.Screen name="change-password" options={{ gestureEnabled: false }} />
            <Stack.Screen name="(app)" />
          </Stack>
          </ToastProvider>
        </ThemeProvider>
        </ConfigProvider>
      </AuthProvider>
    </QueryClientProvider>
  );
}
