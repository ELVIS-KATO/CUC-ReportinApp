import { useState } from 'react';
import { Platform, StyleSheet, Text, View } from 'react-native';
import { Image } from 'expo-image';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize, Fonts, Radius } from '../../constants/theme';
import { useTheme } from '../../lib/theme';
import { NeuButton } from '../../ui/NeuButton';
import { pickFileWeb } from '../admin/upload';
import { useRemoveLogo, useUploadLogo } from './api';
import { logoProblem } from './model';
import { Banner } from './parts';

const DEFAULT_LOGO = require('../../../assets/brand/sda-logo.png');
export function LogoBlock({ logoUrl }: { logoUrl: string | null }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const upload = useUploadLogo();
  const remove = useRemoveLogo();
  const [msg, setMsg] = useState<{ tone: 'ok' | 'error'; text: string } | null>(null);

  const choose = async () => {
    setMsg(null);
    const file = await pickFileWeb('image/png,image/jpeg,image/webp');
    if (!file) return;
    const problem = logoProblem(file);
    if (problem) { setMsg({ tone: 'error', text: t(problem === 'type' ? 'settings.logo_type' : 'settings.logo_size') }); return; }
    upload.mutate(file, {
      onSuccess: () => setMsg({ tone: 'ok', text: t('admin.logo_updated') }),
      onError: (e) => setMsg({ tone: 'error', text: e.message }),
    });
  };

  return (
    <View style={styles.wrap}>
      <Text style={[styles.label, { color: theme.text }]}>{t('settings.logo')}</Text>
      <View style={styles.row}>
        <Image source={logoUrl ? { uri: logoUrl } : DEFAULT_LOGO} style={[styles.logo, { borderColor: theme.border }]} contentFit="contain" accessibilityLabel={t('settings.logo')} />
        <View style={styles.buttons}>
          {Platform.OS === 'web' ? <NeuButton title={t('admin.upload_logo')} variant="secondary" onPress={() => void choose()} loading={upload.isPending} /> : null}
          {logoUrl ? <NeuButton title={t('settings.logo_remove')} variant="ghost" onPress={() => remove.mutate(undefined, { onSuccess: () => setMsg({ tone: 'ok', text: t('settings.logo_removed') }), onError: (e) => setMsg({ tone: 'error', text: e.message }) })} loading={remove.isPending} /> : null}
        </View>
      </View>
      <Text style={[styles.help, { color: theme.textSoft }]}>{t('settings.logo_help')}</Text>
      {Platform.OS === 'web' ? null : <Text style={[styles.help, { color: theme.textSoft }]}>{t('settings.logo_web_only')}</Text>}
      {msg ? <Banner tone={msg.tone}>{msg.text}</Banner> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { marginBottom: 16 },
  label: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm, marginBottom: 6 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 16, flexWrap: 'wrap' },
  logo: { width: 72, height: 72, borderWidth: 1, borderRadius: Radius.control, backgroundColor: Colors.white },
  buttons: { flexDirection: 'row', gap: 8, flexWrap: 'wrap' },
  help: { fontFamily: Fonts.body, fontSize: FontSize.xs, marginTop: 6 },
});
