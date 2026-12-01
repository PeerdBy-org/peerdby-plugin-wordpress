#!/usr/bin/env python3
"""Copie `badge.js` construit par le Registry dans le plugin, sans le modifier, et note sa provenance (D-13).

Usage : python3 tools/update-badge.py <chemin du dépôt Registry>

La copie doit avoir l'empreinte que le Registry publie (`badge.integrity.txt`) : sinon, rien n'est copié.
"""

from __future__ import annotations

import base64
import hashlib
import json
import subprocess
import sys
from datetime import datetime, timezone
from pathlib import Path

PLUGIN = Path(__file__).resolve().parent.parent


def sri(data: bytes) -> str:
    return "sha384-" + base64.b64encode(hashlib.sha384(data).digest()).decode()


def main() -> int:
    if len(sys.argv) != 2:
        print(__doc__, file=sys.stderr)
        return 2
    registry = Path(sys.argv[1]).resolve()
    dist = registry / "sdk" / "js" / "dist"
    source = dist / "badge.js"
    published = (dist / "badge.integrity.txt").read_text(encoding="utf-8").strip()
    data = source.read_bytes()
    if sri(data) != published:
        print(f"Empreinte différente de badge.integrity.txt : {sri(data)} != {published}", file=sys.stderr)
        return 1
    commit = subprocess.run(
        ["git", "-C", str(registry), "log", "-1", "--format=%H", "--", "sdk/js/badge.js"],
        capture_output=True,
        text=True,
        check=True,
    ).stdout.strip()
    version = (registry / "sdk" / "js" / "VERSION").read_text(encoding="utf-8").strip()
    (PLUGIN / "assets" / "badge.js").write_bytes(data)
    provenance = {
        "file": "assets/badge.js",
        "source": "Registry, sdk/js/dist/badge.js",
        "sdk_version": version,
        "registry_commit": commit,
        "integrity": published,
        "copied_at": datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"),
    }
    (PLUGIN / "assets" / "badge.provenance.json").write_text(
        json.dumps(provenance, indent=2, ensure_ascii=False) + "\n", encoding="utf-8"
    )
    print(f"badge.js {version} copié ({published}).")
    return 0


if __name__ == "__main__":
    sys.exit(main())
