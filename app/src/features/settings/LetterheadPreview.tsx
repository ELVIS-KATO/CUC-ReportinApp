import { Image } from 'expo-image';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Paper } from '../../constants/theme';
import { fillTokens, referencePrefix } from './model';

const DEFAULT_LOGO = require('../../../assets/brand/sda-logo.png');

/**
 * What the PDF prints at the top and bottom of a report: logo, conference name, letterhead lines,
 * the office-use label and the footer. Always on white paper (prints never use glass), with fixed
 * dark text, in both themes.
 */
export function LetterheadPreview({ values, slug, logoUrl }: {
  values: Record<string, string>; slug: string; logoUrl: string | null;
}) {
  const { t } = useTranslation();
  const org = { name: values['org.name'] ?? '', short_name: values['org.short_name'] ?? '' };
  const lines = ['org.letterhead.address', 'org.letterhead.phone', 'org.letterhead.email', 'org.letterhead.website']
    .map((k) => values[k]?.trim())
    .filter(Boolean) as string[];
  const office = fillTokens(values['pdf.office_use_label'] ?? '', org);
  const footer = fillTokens(values['pdf.footer_text'] ?? '', org);
  const prefix = referencePrefix(values['org.reference_prefix'] ?? '', org, slug);
  return (
    <View accessibilityLabel={t('settings.preview_title')} style={styles.paper}>
      <View style={styles.head}>
        <Image source={logoUrl ? { uri: logoUrl } : DEFAULT_LOGO} style={styles.logo} contentFit="contain" accessibilityLabel={t('settings.logo')} />
        <View style={{ flex: 1 }}>
          <Text style={styles.name}>{org.name || '—'}</Text>
          {lines.map((l, i) => <Text key={i} style={styles.line}>{l}</Text>)}
        </View>
      </View>
      <View style={styles.rule} />
      <Text style={styles.body}>{t('settings.preview_body')}</Text>
      {office ? <Text style={styles.office}>{office}</Text> : null}
      <View style={styles.rule} />
      <Text style={styles.footer}>
        {footer}{footer ? ' — ' : ''}{t('settings.preview_reference', { no: `${prefix || '—'}-2026-Q-…` })}
      </Text>
    </View>
  );
}

const INK = Paper.ink;
const styles = StyleSheet.create({
  paper: { backgroundColor: Paper.bg, borderColor: Paper.border, borderWidth: 1, padding: 16, borderRadius: 4, gap: 8 },
  head: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  logo: { width: 52, height: 52 },
  name: { color: INK, fontFamily: Fonts.heading, fontSize: FontSize.base },
  line: { color: Paper.muted, fontFamily: Fonts.body, fontSize: FontSize.xs, lineHeight: 16 },
  rule: { height: 1, backgroundColor: Paper.rule },
  body: { color: Paper.muted, fontFamily: Fonts.body, fontSize: FontSize.xs, paddingVertical: 8 },
  office: { color: INK, fontFamily: Fonts.bodySemi, fontSize: FontSize.xs },
  footer: { color: Paper.muted, fontFamily: Fonts.body, fontSize: 11 },
});
