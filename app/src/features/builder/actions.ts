/** The commands the canvas, outline and palette share: what the screen offers to change the definition. */
import type { ItemRef, PaletteItem, Path } from './dnd/ops';

export type BuilderActions = {
  select: (path: Path) => void;
  /** One step up or down inside the list (the keyboard and click path of a drag). */
  move: (ref: ItemRef, delta: -1 | 1) => void;
  moveToSection: (ref: ItemRef, sectionPath: Path) => void;
  duplicate: (ref: ItemRef) => void;
  remove: (ref: ItemRef) => void;
  /** Click on a palette item: insert after the selection. */
  addFromPalette: (item: PaletteItem) => void;
  /** The "+ Add" button at the end of a list. */
  addTo: (list: Path) => void;
};
