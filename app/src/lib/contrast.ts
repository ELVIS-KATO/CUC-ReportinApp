/**
 * WCAG 2.x contrast helpers (pure). Colours may be #rgb, #rrggbb, #rrggbbaa or rgb()/rgba().
 * Used by the theme tests and by anything that needs to check a text/surface pair.
 */
export type Rgba = { r: number; g: number; b: number; a: number };

export function parseColor(input: string): Rgba {
  const s = input.trim().toLowerCase();
  if (s.startsWith('#')) {
    let h = s.slice(1);
    if (h.length === 3 || h.length === 4) h = h.split('').map((c) => c + c).join('');
    if (h.length !== 6 && h.length !== 8) throw new Error(`Unsupported colour: ${input}`);
    return {
      r: parseInt(h.slice(0, 2), 16),
      g: parseInt(h.slice(2, 4), 16),
      b: parseInt(h.slice(4, 6), 16),
      a: h.length === 8 ? parseInt(h.slice(6, 8), 16) / 255 : 1,
    };
  }
  const m = /^rgba?\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)\s*(?:,\s*([\d.]+)\s*)?\)$/.exec(s);
  if (!m) throw new Error(`Unsupported colour: ${input}`);
  return { r: Number(m[1]), g: Number(m[2]), b: Number(m[3]), a: m[4] === undefined ? 1 : Number(m[4]) };
}

/** `top` painted over an opaque `bottom`. */
export function compositeOver(top: string, bottom: string): Rgba {
  const t = parseColor(top);
  const b = parseColor(bottom);
  return {
    r: t.r * t.a + b.r * (1 - t.a),
    g: t.g * t.a + b.g * (1 - t.a),
    b: t.b * t.a + b.b * (1 - t.a),
    a: 1,
  };
}

function channel(v: number): number {
  const c = v / 255;
  return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
}

export function luminance(c: Rgba): number {
  return 0.2126 * channel(c.r) + 0.7152 * channel(c.g) + 0.0722 * channel(c.b);
}

export function contrastRgba(a: Rgba, b: Rgba): number {
  const la = luminance(a);
  const lb = luminance(b);
  return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
}

/** Contrast of `fg` on `bg`; either may be translucent, `under` is what `bg` sits on (default white). */
export function contrast(fg: string, bg: string, under = '#ffffff'): number {
  const base = compositeOver(bg, under);
  const top = compositeOver(fg, `rgb(${base.r},${base.g},${base.b})`);
  return contrastRgba(top, base);
}
