import type { ConfigContext, ExpoConfig } from 'expo/config';

import brand from './brand.json';

/**
 * Expo config. Build-time brand values (native app name, slug, URL scheme, splash colours) come from
 * `brand.json`, which each deployment fills in: they cannot change at run time, so they are build
 * configuration, not database settings (L15). Names shown inside the app come from `GET /config`.
 */
export default ({ config }: ConfigContext): ExpoConfig => ({
  ...config,
  name: brand.name,
  slug: brand.slug,
  version: '1.0.0',
  // Both orientations (L33): landscape paper forms suggest turning the phone (ui/RotateHint).
  orientation: 'default',
  icon: './assets/images/icon.png',
  scheme: brand.scheme,
  userInterfaceStyle: 'automatic',
  ios: {
    icon: './assets/expo.icon',
  },
  android: {
    adaptiveIcon: {
      backgroundColor: brand.adaptiveIconBackgroundColor,
      foregroundImage: './assets/images/android-icon-foreground.png',
      backgroundImage: './assets/images/android-icon-background.png',
      monochromeImage: './assets/images/android-icon-monochrome.png',
    },
    predictiveBackGestureEnabled: false,
  },
  web: {
    output: 'single',
    favicon: './assets/images/favicon.png',
  },
  plugins: [
    'expo-router',
    [
      'expo-splash-screen',
      {
        backgroundColor: brand.splashBackgroundColor,
        image: './assets/images/splash-icon.png',
        imageWidth: 76,
      },
    ],
    'expo-secure-store',
    'expo-sharing',
    'expo-localization',
  ],
  experiments: {
    typedRoutes: true,
    reactCompiler: true,
  },
  extra: {
    ...config.extra,
    router: {
      asyncRoutes: true,
    },
    // Local/dev override so a build can point at a non-default API host
    // (e.g. E2E_API_BASE_URL=http://127.0.0.1:8001/api/v1 npx expo export).
    ...(process.env.E2E_API_BASE_URL ? { apiBaseUrl: process.env.E2E_API_BASE_URL } : {}),
  },
});
