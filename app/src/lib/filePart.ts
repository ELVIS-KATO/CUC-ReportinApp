/**
 * A file as a part of a multipart body. On a phone the global `fetch` is `expo/fetch` (Expo SDK 58), which
 * reads a part's bytes and refuses React Native's `{ uri, name, type }`, so the file is read from the device
 * with `expo-file-system`. A browser `File` goes as it is.
 */
export type FileToSend = File | { uri: string; name: string; type: string };

/** `expo/fetch` percent-encodes the name into the header, so only characters it leaves alone are kept. */
export function partName(name: string): string {
  return name.replace(/[^A-Za-z0-9\-_.!~*'()]+/g, '_');
}

export async function filePart(file: FileToSend): Promise<Blob> {
  if (!('uri' in file)) return file;
  const { File: StoredFile } = await import('expo-file-system');
  const stored = new StoredFile(file.uri);
  // The shape `expo/fetch` reads: the headers from `name` and `type`, the content from `bytes()`.
  return { name: partName(file.name), type: file.type, bytes: () => stored.bytes() } as unknown as Blob;
}
