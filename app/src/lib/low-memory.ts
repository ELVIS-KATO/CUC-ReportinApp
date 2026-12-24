/** Pure rule: a phone with 3 GB of memory or less gets the solid look. Unknown memory means a capable device. */
export function isLowMemory(totalMemory: number | null | undefined): boolean {
  return totalMemory != null && totalMemory > 0 && totalMemory <= 3 * 1024 * 1024 * 1024;
}
