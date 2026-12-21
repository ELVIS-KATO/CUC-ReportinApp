#!/usr/bin/env python3
"""Verify form-definition wording against the extracted source documents.

Every English label/title/heading in api/database/forms/*.json must appear,
whitespace- and case-normalised, in one of the docs/paper-forms/extracted/*.txt
files. Approved differences (decided headings, renumbering, documented typo
fixes) live in tools/verify_forms_exceptions.json — each exception must carry
a non-empty "reason".

Exit code 0 when everything matches or is excepted, 1 otherwise.
"""

import json
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
FORMS_DIR = ROOT / "api" / "database" / "forms"
SOURCES_DIR = ROOT / "docs" / "paper-forms" / "extracted"
EXCEPTIONS_FILE = ROOT / "tools" / "verify_forms_exceptions.json"


def normalise(text: str) -> str:
    # Whitespace and hyphens are layout artefacts in the extracts ("Evan-gelistic",
    # "L . PRIORITIES"); dropping them keeps the match wording-exact.
    return re.sub(r"[\s\-]+", "", text or "").lower()


def load_corpus() -> str:
    corpus = []
    for path in sorted(SOURCES_DIR.glob("*.txt")):
        corpus.append(path.read_text(encoding="utf-8", errors="replace"))
    return normalise(" ".join(corpus))


def collect_strings(node, out):
    """Collect every 'en' string under keys that carry printed wording.

    'message' values are generated check text (spec 9.4), not paper wording.
    """
    if isinstance(node, dict):
        for key, value in node.items():
            if key == "message":
                continue
            if key == "en" and isinstance(value, str):
                out.append(value)
            else:
                collect_strings(value, out)
    elif isinstance(node, list):
        for item in node:
            collect_strings(item, out)


def load_exceptions():
    if not EXCEPTIONS_FILE.exists():
        return {}
    data = json.loads(EXCEPTIONS_FILE.read_text(encoding="utf-8"))
    exceptions = {}
    for form_key, entries in data.items():
        for entry in entries:
            if "label" not in entry or not (entry.get("reason") or "").strip():
                raise SystemExit(
                    f"{EXCEPTIONS_FILE.name}: every exception needs a 'label' and a non-empty 'reason'"
                )
            exceptions.setdefault(form_key, {})[normalise(entry["label"])] = entry["reason"]
    return exceptions


def main() -> int:
    corpus = load_corpus()
    exceptions = load_exceptions()
    problems = []
    checked = excepted = 0

    for path in sorted(FORMS_DIR.glob("*.json")):
        form = json.loads(path.read_text(encoding="utf-8"))
        form_key = form.get("key", path.stem)
        strings = []
        collect_strings(form, strings)
        form_exceptions = exceptions.get(form_key, {})
        # Exceptions that name labels the file no longer contains.
        present = {normalise(s) for s in strings}
        for label in form_exceptions:
            if label not in present:
                problems.append(f"{form_key}: stale exception '{label}' — label no longer in the definition")

        for label in strings:
            norm = normalise(label)
            if not norm:
                continue
            checked += 1
            if norm in corpus:
                continue
            if norm in form_exceptions:
                excepted += 1
                continue
            problems.append(f"{form_key}: '{label}' not found in extracted sources")

    for problem in problems:
        print(f"FAIL {problem}")
    print(f"{checked} strings checked, {excepted} excepted, {len(problems)} problem(s)")
    return 1 if problems else 0


if __name__ == "__main__":
    sys.exit(main())
