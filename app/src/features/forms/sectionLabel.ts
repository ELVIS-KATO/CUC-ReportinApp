/**
 * Section headings as the paper prints them (L107, API_CONTRACT Phase 4): the letter is stored apart
 * from the title and drawn as "A. TITLE", unless the title as shown (a saved translation) already
 * starts with the letter.
 */
import { label, type SectionDef } from './types';

type Titled = Pick<SectionDef, 'letter' | 'title'>;

function startsWithLetter(text: string, letter: string): boolean {
  return text.startsWith(`${letter}.`) || text.startsWith(`${letter} `);
}

/** "A. GENERAL INFORMATION"; the plain title when the section has no letter. */
export function sectionHeadingText(section: Titled): string {
  const title = label(section.title);
  const letter = section.letter ?? '';
  if (letter === '' || startsWithLetter(title, letter)) return title;
  return title === '' ? `${letter}.` : `${letter}. ${title}`;
}

/** The title without a leading "A. " that is the section's own letter (never strips anything else). */
function bareTitle(section: Titled): string {
  const title = label(section.title);
  const letter = section.letter ?? '';
  if (letter !== '' && title.startsWith(`${letter}. `)) return title.slice(letter.length + 2);
  return title;
}

/** A real section letter is one or two characters ("A", "N", "IV"); an internal id such as "GRID" or "DECL" is not one. */
export function validLetter(letter: string | null | undefined): string {
  const l = (letter ?? '').trim();
  return /^[A-Za-z0-9]{1,2}$/.test(l) ? l : '';
}

const CONNECTORS = new Set(['and', 'of', 'the', 'for', 'to', 'in', 'on', 'a', '&']);

/** The first words of the title, never ending on a connector ("PASTORAL MINISTRY AND" becomes "PASTORAL MINISTRY"). */
function shortTitle(section: Titled, words: number): string {
  const all = bareTitle(section).split(/\s+/).filter(Boolean);
  const cut = all.slice(0, words);
  while (cut.length > 1 && cut.length < all.length && CONNECTORS.has(cut[cut.length - 1].toLowerCase())) cut.pop();
  return cut.join(' ');
}

/**
 * The "Next: ..." text on the phone bar: the letter (when it is a real letter) and the first words of the
 * title; without a letter the short title alone. Never the internal id. Empty when the section has neither;
 * the caller then names it by its place (`stepName`).
 */
export function nextSectionLabel(section: Pick<SectionDef, 'letter' | 'title'>, _index?: number, words = 3): string {
  return `${validLetter(section.letter)} ${shortTitle(section, words)}`.trim();
}

export type StepName =
  | { kind: 'letter'; text: string }
  | { kind: 'title'; text: string }
  | { kind: 'sign_off' }
  | { kind: 'preview' }
  | { kind: 'number'; n: number };

/**
 * What the stepper line calls a step: its letter; else its short title; else, on the last step, "Sign-off" (the declaration; the report is
 * sent from Preview, not here) or "Preview"; else its number. `index` is 0-based.
 */
export function stepName(section: Pick<SectionDef, 'letter' | 'title' | 'layout'>, index: number, total: number): StepName {
  const letter = validLetter(section.letter);
  if (letter !== '') return { kind: 'letter', text: letter };
  const title = shortTitle(section, 3);
  if (title !== '') return { kind: 'title', text: title };
  if (index === total - 1) return section.layout === 'sign_off' ? { kind: 'sign_off' } : { kind: 'preview' };
  return { kind: 'number', n: index + 1 };
}
