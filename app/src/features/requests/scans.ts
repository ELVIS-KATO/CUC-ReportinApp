/**
 * Paper scans on a request (D4, L148): a camera or file picker, then the upload. A director on a phone
 * photographs the paper form; on a computer a file is chosen. Photos are compressed on the phone; a PDF
 * goes as it is. Online only, like every attachment.
 */
import { Alert, Platform } from 'react-native';

import i18n from '../../i18n';
import { ApiError } from '../../lib/api';
import { pickFileWeb, postFile } from '../admin/upload';
import type { RequestFile } from '../builder/api';
import { SCAN_TYPES, scanProblem } from './scanRules';

export { MAX_SCANS, scanProblem } from './scanRules';

function chooseSource(): Promise<'camera' | 'library' | 'cancel'> {
  return new Promise((resolve) => {
    Alert.alert(
      i18n.t('common.attach_photo_title'),
      undefined,
      [
        { text: i18n.t('common.take_photo'), onPress: () => resolve('camera') },
        { text: i18n.t('common.choose_from_library'), onPress: () => resolve('library') },
        { text: i18n.t('common.cancel'), style: 'cancel', onPress: () => resolve('cancel') },
      ],
      { cancelable: true, onDismiss: () => resolve('cancel') },
    );
  });
}

/** Picks a scan and uploads it to the request. Throws `cancelled` when nothing was chosen. */
export async function pickAndUploadScan(requestId: number): Promise<RequestFile> {
  const path = `form-requests/${requestId}/files`;
  if (Platform.OS === 'web') {
    const file = await pickFileWeb(SCAN_TYPES);
    if (!file) throw new ApiError(0, 'cancelled', 'No file chosen');
    const problem = scanProblem(file);
    if (problem) throw new ApiError(422, problem === 'type' ? 'invalid_file' : 'file_too_large', 'File not accepted');
    return (await postFile<{ file: RequestFile }>(path, 'file', file)).file;
  }

  // eslint-disable-next-line @typescript-eslint/no-require-imports
  const ImagePicker = require('expo-image-picker') as typeof import('expo-image-picker');
  const source = await chooseSource();
  if (source === 'cancel') throw new ApiError(0, 'cancelled', 'No source chosen');
  const options = { mediaTypes: ['images'] as 'images'[], quality: 0.8, allowsEditing: false };
  let result;
  if (source === 'camera') {
    const perm = await ImagePicker.requestCameraPermissionsAsync();
    if (!perm.granted) throw new ApiError(0, 'permission_denied', 'Camera permission denied');
    result = await ImagePicker.launchCameraAsync(options);
  } else {
    result = await ImagePicker.launchImageLibraryAsync(options);
  }
  if (result.canceled || !result.assets[0]) throw new ApiError(0, 'cancelled', 'No photo chosen');
  // eslint-disable-next-line @typescript-eslint/no-require-imports
  const Manipulator = require('expo-image-manipulator') as typeof import('expo-image-manipulator');
  // A page of paper is read at 2000 px; the 5 MB limit is kept with room to spare.
  const photo = await Manipulator.manipulateAsync(result.assets[0].uri, [{ resize: { width: 2000 } }], { compress: 0.75, format: Manipulator.SaveFormat.JPEG });
  const name = photo.uri.split('/').pop() ?? 'scan.jpg';
  return (await postFile<{ file: RequestFile }>(path, 'file', { uri: photo.uri, name, type: 'image/jpeg' })).file;
}
