#!/usr/bin/env python3
"""Construit l'archive installable du plugin : dist/peerdby-<version>.zip, dossier `peerdby/`.

Les fichiers de développement listés dans `.distignore` n'y entrent pas. Avant de construire, l'empreinte de la
copie de `badge.js` est comparée à sa provenance (D-13).
"""

from __future__ import annotations

import base64
import hashlib
import json
import re
import sys
import zipfile
from pathlib import Path

PLUGIN = Path(__file__).resolve().parent.parent


def ignored() -> set[str]:
    lines = (PLUGIN / ".distignore").read_text(encoding="utf-8").splitlines()
    return {line.strip() for line in lines if line.strip() and not line.startswith("#")}


def version() -> str:
    header = (PLUGIN / "peerdby.php").read_text(encoding="utf-8")
    match = re.search(r"^ \* Version:\s+(\S+)$", header, re.MULTILINE)
    if match is None:
        raise SystemExit("Version absente de l'en-tête de peerdby.php")
    return match.group(1)


def check_badge() -> None:
    provenance = json.loads((PLUGIN / "assets" / "badge.provenance.json").read_text(encoding="utf-8"))
    data = (PLUGIN / "assets" / "badge.js").read_bytes()
    actual = "sha384-" + base64.b64encode(hashlib.sha384(data).digest()).decode()
    if actual != provenance["integrity"]:
        raise SystemExit(f"assets/badge.js a été modifié : {actual} != {provenance['integrity']}")


def main() -> int:
    check_badge()
    skip = ignored()
    out_dir = PLUGIN / "dist"
    out_dir.mkdir(exist_ok=True)
    target = out_dir / f"peerdby-{version()}.zip"
    with zipfile.ZipFile(target, "w", zipfile.ZIP_DEFLATED) as archive:
        for path in sorted(PLUGIN.rglob("*")):
            relative = path.relative_to(PLUGIN)
            if relative.parts[0] in skip or not path.is_file():
                continue
            archive.write(path, Path("peerdby") / relative)
    print(target)
    return 0


if __name__ == "__main__":
    sys.exit(main())
