/** D102: a phone attaches a PDF wherever it attaches a photo, and what it picks reaches the server. */
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { convertFormDataAsync } from '../node_modules/expo/src/winter/fetch/convertFormData';
import { pickFile } from '../src/features/files/pick';
import { filePart, partName } from '../src/lib/filePart';

const h = vi.hoisted(() => ({
  os: 'android',
  press: '',
  buttons: [] as string[],
  document: vi.fn(),
  camera: vi.fn(),
  library: vi.fn(),
  permission: vi.fn(),
}));

vi.mock('react-native', () => ({
  Platform: { get OS() { return h.os; } },
  Alert: {
    alert: (_t: string, _m: unknown, buttons: { text: string; onPress: () => void }[], opts: { onDismiss: () => void }) => {
      h.buttons = buttons.map((b) => b.text);
      const chosen = buttons.find((b) => b.text === h.press);
      if (chosen) chosen.onPress();
      else opts.onDismiss();
    },
  },
}));
vi.mock('../src/i18n', () => ({ default: { t: (k: string) => k } }));
vi.mock('../src/lib/api', () => ({
  ApiError: class extends Error {
    constructor(public status: number, public code: string, message: string) { super(message); }
  },
}));
vi.mock('../src/lib/image', () => ({ compressPhoto: async () => ({ uri: 'file:///cache/small.jpg' }) }));
vi.mock('../src/features/admin/upload', () => ({ pickFileWeb: async () => null }));
vi.mock('expo-document-picker', () => ({ getDocumentAsync: h.document }));
vi.mock('expo-image-picker', () => ({
  requestCameraPermissionsAsync: h.permission,
  launchCameraAsync: h.camera,
  launchImageLibraryAsync: h.library,
}));
vi.mock('expo-file-system', () => ({
  File: class {
    constructor(public uri: string) {}
    async bytes() { return new TextEncoder().encode(`content of ${this.uri}`); }
  },
}));

const options = { sources: ['camera', 'library', 'pdf'] as const, maxWidth: 1600, quality: 0.7 };
const pick = () => pickFile({ ...options, sources: [...options.sources] });
const pdf = (more: object = {}) => ({
  canceled: false,
  assets: [{ uri: 'file:///cache/a.pdf', name: 'Bank slip.pdf', mimeType: 'application/pdf', size: 1000, ...more }],
});

beforeEach(() => {
  h.os = 'android';
  h.press = 'common.choose_pdf';
  vi.clearAllMocks();
});

describe('the chooser on a phone', () => {
  it('offers camera, library and PDF; Android keeps to three buttons, iOS adds Cancel', async () => {
    h.press = '';
    expect(await pick()).toBeNull();
    expect(h.buttons).toEqual(['common.take_photo', 'common.choose_from_library', 'common.choose_pdf']);
    h.os = 'ios';
    await pick();
    expect(h.buttons).toEqual(['common.take_photo', 'common.choose_from_library', 'common.choose_pdf', 'common.cancel']);
  });

  it('takes a PDF as it is, copied where it can be read', async () => {
    h.document.mockResolvedValue(pdf());
    expect(await pick()).toEqual({ uri: 'file:///cache/a.pdf', name: 'Bank slip.pdf', type: 'application/pdf' });
    expect(h.document).toHaveBeenCalledWith({ type: 'application/pdf', copyToCacheDirectory: true, multiple: false });
  });

  it('knows a PDF by its name when the provider gives no type', async () => {
    h.document.mockResolvedValue(pdf({ mimeType: undefined }));
    expect(await pick()).toMatchObject({ type: 'application/pdf' });
  });

  it('refuses over 5 MB and anything but a PDF', async () => {
    h.document.mockResolvedValue(pdf({ size: 5 * 1024 * 1024 + 1 }));
    await expect(pick()).rejects.toMatchObject({ code: 'file_too_large' });
    h.document.mockResolvedValue(pdf({ mimeType: 'text/plain' }));
    await expect(pick()).rejects.toMatchObject({ code: 'invalid_file' });
  });

  it('a photo is compressed; a refused camera says so', async () => {
    h.press = 'common.choose_from_library';
    h.library.mockResolvedValue({ canceled: false, assets: [{ uri: 'file:///cache/big.jpg' }] });
    expect(await pick()).toEqual({ uri: 'file:///cache/small.jpg', name: 'small.jpg', type: 'image/jpeg' });
    h.press = 'common.take_photo';
    h.permission.mockResolvedValue({ granted: false });
    await expect(pick()).rejects.toMatchObject({ code: 'permission_denied' });
    expect(h.camera).not.toHaveBeenCalled();
  });

  it('a cancelled picker is no file', async () => {
    h.document.mockResolvedValue({ canceled: true, assets: null });
    expect(await pick()).toBeNull();
  });
});

/** What `expo/fetch` does with the body, run through its own converter. */
async function body(part: unknown): Promise<string> {
  const form = { entries: () => [['file', part]] } as unknown as FormData;
  return new TextDecoder().decode((await convertFormDataAsync(form, 'b')).body);
}

describe('the multipart part of a file on a phone', () => {
  it('expo/fetch refuses React Native’s { uri, name, type }', async () => {
    await expect(body({ uri: 'file:///cache/a.pdf', name: 'a.pdf', type: 'application/pdf' })).rejects.toThrow('Unsupported FormDataPart');
  });

  it('carries the name, the type and the file’s content', async () => {
    const sent = await body(await filePart({ uri: 'file:///cache/a.pdf', name: 'Bank slip (May).pdf', type: 'application/pdf' }));
    expect(sent).toContain('filename="Bank_slip_(May).pdf"');
    expect(sent).toContain('content-type: application/pdf');
    expect(sent).toContain('content of file:///cache/a.pdf');
  });

  it('keeps only characters the header leaves as they are', () => {
    expect(encodeURIComponent(partName('Lipoti y’ekkanisa 1/2.pdf'))).toBe(partName('Lipoti y’ekkanisa 1/2.pdf'));
  });
});
