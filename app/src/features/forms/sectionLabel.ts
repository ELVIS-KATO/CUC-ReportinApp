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

/**
 * The "Next: ..." text on the phone bar: the letter (when there is one) and the first words of the
 * title. Never the internal id. Empty when the section has neither; the caller then names it by number.
 */
export function nextSectionLabel(section: Pick<SectionDef, 'letter' | 'title'>, _index?: number, words = 3): string {
  const prefix = section.letter ?? '';
  const short = bareTitle(section).split(/\s+/).filter(Boolean).slice(0, words).join(' ');
  return `${prefix} ${short}`.trim();
}
