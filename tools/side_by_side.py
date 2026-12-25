#!/usr/bin/env python3
"""Write one side-by-side acceptance image (L119): paper original | app paper view | generated PDF.

Each column stacks its images top to bottom at one common width, under a caption. Only PyMuPDF is used
(a development tool, never a project dependency: `pip install pymupdf` in a local virtual environment).
Inputs may be PNG/JPG images or PDF files; a PDF adds every page, or only some pages with a suffix:
`file.pdf#3` (page 3) or `file.pdf#6-9` (pages 6 to 9), counted from 1.

Usage:
    python tools/side_by_side.py --out design/p4/land_q/side-by-side.png --title "land_q" \\
        --original design/p4/land_q/original-p1.png design/p4/land_q/original-p2.png \\
        --screen design/p4/land_q/paper-1440-light.png \\
        --pdf design/p4/land_q/pdf.pdf
    Options:
        --col-width PX     width of every column in the output (default 900)
        --gap PX           space between columns and between stacked images (default 24)
        --dpi N            resolution used to render PDF inputs (default 110)
        --caption-original / --caption-screen / --caption-pdf TEXT   override a column caption
        --note TEXT        one line printed under the title (for example the submission reference)
    A column with no inputs is drawn with the text "none". Exit code 0 on success, 2 on a bad argument.
"""

import argparse
import sys
from pathlib import Path

import pymupdf

TITLE_PT = 30
CAPTION_PT = 22
NOTE_PT = 16
MARGIN = 32


def load_images(specs, dpi):
    """Return a list of (label, pymupdf.Pixmap) for image files and PDF pages."""
    out = []
    for spec in specs or []:
        path, _, pages = spec.partition("#")
        p = Path(path)
        if not p.is_file():
            sys.exit(f"side_by_side: no such file: {path}")
        if p.suffix.lower() == ".pdf":
            doc = pymupdf.open(p)
            first, last = 1, doc.page_count
            if pages:
                a, _, b = pages.partition("-")
                first = int(a)
                last = int(b) if b else first
            if not (1 <= first <= last <= doc.page_count):
                sys.exit(f"side_by_side: {path} has {doc.page_count} pages, asked for {pages}")
            for n in range(first, last + 1):
                out.append((f"{p.name} p{n}", doc[n - 1].get_pixmap(dpi=dpi)))
            doc.close()
        else:
            out.append((p.name, pymupdf.Pixmap(str(p))))
    return out


def column_height(pixmaps, width, gap):
    return sum(pm.height * width / pm.width for _, pm in pixmaps) + gap * max(len(pixmaps) - 1, 0)


def main():
    ap = argparse.ArgumentParser(description="Paper original | paper view | PDF, side by side (PyMuPDF only).")
    ap.add_argument("--out", required=True)
    ap.add_argument("--title", required=True)
    ap.add_argument("--note", default="")
    ap.add_argument("--original", nargs="*", default=[])
    ap.add_argument("--screen", nargs="*", default=[])
    ap.add_argument("--pdf", nargs="*", default=[])
    ap.add_argument("--col-width", type=int, default=900)
    ap.add_argument("--gap", type=int, default=24)
    ap.add_argument("--dpi", type=int, default=110)
    ap.add_argument("--caption-original", default="Paper original")
    ap.add_argument("--caption-screen", default="App paper view")
    ap.add_argument("--caption-pdf", default="Generated PDF")
    args = ap.parse_args()

    columns = [
        (args.caption_original, load_images(args.original, args.dpi)),
        (args.caption_screen, load_images(args.screen, args.dpi)),
        (args.caption_pdf, load_images(args.pdf, args.dpi)),
    ]
    w, gap = args.col_width, args.gap
    head = MARGIN + TITLE_PT + 12 + (NOTE_PT + 10 if args.note else 0) + CAPTION_PT + 16
    body = max(column_height(px, w, gap) for _, px in columns) or 200
    width = MARGIN * 2 + w * 3 + gap * 2
    height = int(head + body + MARGIN)

    # One PDF page as the canvas, in points, rendered at 72 dpi so that 1 pt is 1 output pixel.
    doc = pymupdf.open()
    page = doc.new_page(width=width, height=height)
    page.draw_rect(page.rect, color=None, fill=(1, 1, 1))
    y = MARGIN
    page.insert_text((MARGIN, y + TITLE_PT), args.title, fontsize=TITLE_PT, fontname="hebo")
    y += TITLE_PT + 12
    if args.note:
        page.insert_text((MARGIN, y + NOTE_PT), args.note, fontsize=NOTE_PT, fontname="helv", color=(0.3, 0.3, 0.3))
        y += NOTE_PT + 10
    for i, (caption, pixmaps) in enumerate(columns):
        x = MARGIN + i * (w + gap)
        page.insert_text((x, y + CAPTION_PT), caption, fontsize=CAPTION_PT, fontname="hebo", color=(0.1, 0.2, 0.45))
        cy = head
        if not pixmaps:
            page.insert_text((x, cy + 40), "none", fontsize=CAPTION_PT, fontname="helv", color=(0.5, 0.5, 0.5))
        for _, pm in pixmaps:
            h = pm.height * w / pm.width
            r = pymupdf.Rect(x, cy, x + w, cy + h)
            page.insert_image(r, pixmap=pm)
            page.draw_rect(r, color=(0.75, 0.75, 0.75), width=1)
            cy += h + gap
        if i:
            sep = x - gap / 2
            page.draw_line((sep, head), (sep, height - MARGIN), color=(0.85, 0.85, 0.85), width=1)

    out = Path(args.out)
    out.parent.mkdir(parents=True, exist_ok=True)
    page.get_pixmap(dpi=72, alpha=False).save(str(out))
    doc.close()
    print(f"side_by_side: wrote {out} ({width} x {height} px)")


if __name__ == "__main__":
    main()
