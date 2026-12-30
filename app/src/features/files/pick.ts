/**
 * Choosing a file to attach, one path for the report attachments, the paper scans and the announcements.
 * On the web it is the file dialog. On a phone it is a photo (camera or library, compressed there) or,
 * since D102, a PDF from the phone's files, which goes as it is. The caller sends it (online only).
 */
import { Alert, Platform } from 'react-native';

import i18n from '../../i18n';
import { ApiError } from '../../lib/api';
import { deviceSize } from '../../lib/filePart';
import { compressPhoto } from '../../lib/image';
import { pickFileWeb } from '../admin/upload';
import { ATTACHMENT_TYPES, attachmentProblem } from './rules';

/** A file on the phone: where it is, and what to tell the server. */
export type DeviceFile = { uri: string; name: string; type: string };
export type PickedFile = File | DeviceFile;

export type Source = 'camera' | 'library' | 'pdf';

export type PickOptions = {
  /** Where a phone may take the file from, in the order offered. */
  sources: Source[];
  /** How far a photo is compressed on the phone. */
  maxWidth: number;
  quality: number;
};

const SOURCE_LABEL: Record<Source, string> = {
  camera: 'common.take_photo',
  library: 'common.choose_from_library',
  pdf: 'common.choose_pdf',
};

/** The chooser. Android shows at most three buttons: with three sources, Back or a tap outside cancels. */
function chooseSource(sources: Source[]): Promise<Source | null> {
  return new Promise((resolve) => {
    const buttons: { text: string; style?: 'cancel'; onPress: () => void }[] = sources.map((s) => ({
      text: i18n.t(SOURCE_LABEL[s]),
      onPress: () => resolve(s),
    }));
    if (Platform.OS !== 'android' || buttons.length < 3) {
      buttons.push({ text: i18n.t('common.cancel'), style: 'cancel', onPress: () => resolve(null) });
    }
    Alert.alert(i18n.t('common.attach_file_title'), undefined, buttons, { cancelable: true, onDismiss: () => resolve(null) });
  });
}

function refuse(problem: 'type' | 'size'): ApiError {
  const code = problem === 'type' ? 'invalid_file' : 'file_too_large';
  return new ApiError(422, code, i18n.t(`announcements.err.${code}`));
}

async function pickPdf(): Promise<DeviceFile | null> {
  const DocumentPicker = await import('expo-document-picker');
  const result = await DocumentPicker.getDocumentAsync({ type: 'application/pdf', copyToCacheDirectory: true, multiple: false });
  const asset = result.canceled ? undefined : result.assets[0];
  if (!asset) return null;
  // Not every file provider names the type; the name then decides. The server checks the content again.
  const type = asset.mimeType ?? (/\.pdf$/i.test(asset.name) ? 'application/pdf' : '');
  const problem = type === 'application/pdf' ? attachmentProblem({ type, size: asset.size ?? (await deviceSize(asset.uri)) }) : 'type';
  if (problem) throw refuse(problem);
  return { uri: asset.uri, name: asset.name, type };
}

async function pickPhoto(source: 'camera' | 'library', maxWidth: number, quality: number): Promise<DeviceFile | null> {
  const ImagePicker = await import('expo-image-picker');
  const options = { mediaTypes: ['images'] as 'images'[], quality: 0.8, allowsEditing: false };
  if (source === 'camera') {
    const permission = await ImagePicker.requestCameraPermissionsAsync();
    if (!permission.granted) throw new ApiError(0, 'permission_denied', i18n.t('builder.err.permission_denied'));
  }
  const result = source === 'camera' ? await ImagePicker.launchCameraAsync(options) : await ImagePicker.launchImageLibraryAsync(options);
  if (result.canceled || !result.assets[0]) return null;
  const photo = await compressPhoto(result.assets[0].uri, maxWidth, quality, result.assets[0].width);
  const problem = attachmentProblem({ type: 'image/jpeg', size: await deviceSize(photo.uri) });
  if (problem) throw refuse(problem);
  return { uri: photo.uri, name: photo.uri.split('/').pop() ?? 'photo.jpg', type: 'image/jpeg' };
}

/** The chosen file, or null when nothing was chosen. Throws `invalid_file`, `file_too_large`, `permission_denied`. */
export async function pickFile({ sources, maxWidth, quality }: PickOptions): Promise<PickedFile | null> {
  if (Platform.OS === 'web') {
    const file = await pickFileWeb(ATTACHMENT_TYPES);
    if (!file) return null;
    const problem = attachmentProblem(file);
    if (problem) throw refuse(problem);
    return file;
  }
  const source = await chooseSource(sources);
  if (source === null) return null;
  return source === 'pdf' ? pickPdf() : pickPhoto(source, maxWidth, quality);
}
