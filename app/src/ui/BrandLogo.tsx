import { Image } from 'expo-image';
import { StyleSheet } from 'react-native';

import { Colors } from '../constants/theme';
import { useConfig } from '../lib/ConfigProvider';

/**
 * Organisation logo: `organisation.logo_url` from GET /config; the bundled mark is only the
 * offline/first-run fallback of this build (L15). An explicit `uri` overrides both.
 */
const DEFAULT_LOGO = require('../../assets/brand/sda-logo.png');

export function BrandLogo({ size = 36, uri }: { size?: number; uri?: string | null }) {
  const { config, appName } = useConfig();
  const logo = uri ?? config.organisation.logo_url;
  return (
    <Image
      source={logo ? { uri: logo } : DEFAULT_LOGO}
      style={[styles.logo, { width: size, height: size, borderRadius: size * 0.18 }]}
      contentFit="contain"
      accessibilityLabel={appName}
    />
  );
}

const styles = StyleSheet.create({
  logo: { backgroundColor: Colors.white },
});
