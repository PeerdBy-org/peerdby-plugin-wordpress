#!/usr/bin/env python3
"""Versions du plugin : numéro, journal, commit et tag (README.md, « Publier une version »).

CHANGELOG.md (Keep a Changelog) est la source : la section Changelog du readme.txt et les notes de la version GitHub en sont
tirées. git-cliff y écrit chaque nouvelle version d'après les messages de commit (cliff.toml) ; sa commande vient de la
variable GIT_CLIFF, que pose le Makefile.

  version             numéro de la version, après accord de ses trois emplacements
  check vX.Y.Z        (CI) le tag, les trois emplacements, CHANGELOG.md, le readme.txt et badge.js s'accordent
  notes X.Y.Z         notes de la version GitHub, tirées de CHANGELOG.md
  readme              reprend dans le readme.txt la section de CHANGELOG.md de la version courante
  prepare [X.Y.Z]     nouveau numéro et section de CHANGELOG.md et du readme.txt ; rien n'est commité
  tag [--trailer T]   commit « chore(release): vX.Y.Z », puis tag annoté ; rien n'est poussé
"""

from __future__ import annotations

import base64
import hashlib
import json
import os
import re
import shlex
import subprocess
import sys
import urllib.request
from pathlib import Path

PLUGIN = Path(__file__).resolve().parent.parent
MAIN = PLUGIN / "peerdby.php"
README = PLUGIN / "readme.txt"
CHANGELOG = PLUGIN / "CHANGELOG.md"
RELEASE_FILES = ("peerdby.php", "readme.txt", "CHANGELOG.md")
# D-13 : la copie de badge.js doit être celle que sert la production.
PRODUCTION_BADGE_INTEGRITY = "https://www.peerdby.com/trust/badge.integrity.txt"

SEMVER = re.compile(r"(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)")
HEADER_VERSION = re.compile(r"^( \* Version:\s+)(\S+)$", re.MULTILINE)
CONSTANT = re.compile(r"^(define\( 'PEERDBY_PLUGIN_VERSION', ')([^']+)(' \);)$", re.MULTILINE)
STABLE_TAG = re.compile(r"^(Stable tag:\s*)(\S+)$", re.MULTILINE)
SECTION = re.compile(
    r"^## \[(?P<version>[^\]]+)\](?:\((?P<url>[^)]*)\))?(?: - (?P<date>\d{4}-\d{2}-\d{2}))?[ \t]*$", re.MULTILINE
)
README_HEADING = "== Changelog =="
README_BLOCK = re.compile(r"^= (?P<version>[^=\n]+?) =[ \t]*$", re.MULTILINE)


class ReleaseError(Exception):
    """Une version ne peut pas être publiée en l'état."""


def read(path: Path) -> str:
    return path.read_text(encoding="utf-8")


def write(path: Path, text: str) -> None:
    path.write_text(text, encoding="utf-8")


def git(*args: str, check: bool = True) -> str:
    result = subprocess.run(["git", *args], cwd=PLUGIN, capture_output=True, text=True)
    if check and result.returncode != 0:
        raise ReleaseError(f"git {' '.join(args)} : {result.stderr.strip()}")
    return result.stdout.strip() if result.returncode == 0 else ""


def git_cliff(*args: str) -> str:
    command = os.environ.get("GIT_CLIFF", "")
    if not command:
        raise ReleaseError("GIT_CLIFF n'est pas défini : passez par make (make changelog, make release).")
    result = subprocess.run([*shlex.split(command), *args], cwd=PLUGIN, capture_output=True, text=True)
    if result.returncode != 0:
        raise ReleaseError(f"git-cliff : {result.stderr.strip()}")
    return result.stdout.strip()


def as_tuple(version: str) -> tuple[int, int, int]:
    match = SEMVER.fullmatch(version)
    if match is None:
        raise ReleaseError(f"Numéro de version invalide : {version} (attendu : X.Y.Z)")
    return int(match.group(1)), int(match.group(2)), int(match.group(3))


def current_version() -> str:
    main = read(MAIN)
    places = {
        "en-tête de peerdby.php": (HEADER_VERSION, main),
        "constante PEERDBY_PLUGIN_VERSION": (CONSTANT, main),
        "Stable tag du readme.txt": (STABLE_TAG, read(README)),
    }
    found = {}
    for label, (pattern, text) in places.items():
        matches = list(pattern.finditer(text))
        if len(matches) != 1:
            raise ReleaseError(f"{label} : {len(matches)} numéro(s) de version trouvé(s), un attendu")
        found[label] = matches[0].group(2)
    if len(set(found.values())) != 1:
        raise ReleaseError("Les numéros de version ne s'accordent pas : " + ", ".join(f"{k} = {v}" for k, v in found.items()))
    version = next(iter(found.values()))
    as_tuple(version)
    return version


def set_version(version: str) -> None:
    main = HEADER_VERSION.sub(lambda m: m.group(1) + version, read(MAIN), count=1)
    write(MAIN, CONSTANT.sub(lambda m: m.group(1) + version + m.group(3), main, count=1))
    write(README, STABLE_TAG.sub(lambda m: m.group(1) + version, read(README), count=1))


def changelog_section(version: str) -> tuple[str, str]:
    """Adresse et contenu de la section d'une version de CHANGELOG.md, qui doit être datée et non vide."""
    text = read(CHANGELOG)
    headings = list(SECTION.finditer(text))
    for index, heading in enumerate(headings):
        if heading.group("version") != version:
            continue
        end = headings[index + 1].start() if index + 1 < len(headings) else len(text)
        body = text[heading.end() : end].strip()
        if not heading.group("date"):
            raise ReleaseError(f"CHANGELOG.md : la section {version} n'est pas datée")
        if not re.search(r"^### .+$", body, re.MULTILINE) or not re.search(r"^- .+$", body, re.MULTILINE):
            raise ReleaseError(f"CHANGELOG.md : la section {version} est vide")
        return heading.group("url") or "", body
    raise ReleaseError(f"CHANGELOG.md n'a pas de section pour {version}")


def readme_block(version: str) -> str:
    """La section d'une version au format du readme.txt : `= X.Y.Z =`, puis `* Groupe: entrée`."""
    _, body = changelog_section(version)
    lines = [f"= {version} ="]
    group = ""
    for line in body.splitlines():
        if line.startswith("### "):
            group = line[4:].strip()
        elif line.startswith("- "):
            lines.append(f"* {group}: {line[2:].strip()}" if group else f"* {line[2:].strip()}")
        elif line.startswith("  ") and line.strip() and len(lines) > 1:
            lines[-1] += " " + line.strip()
    return "\n".join(lines)


def readme_blocks(text: str) -> tuple[str, list[tuple[str, str]], str]:
    """Le readme.txt coupé autour de sa section Changelog : avant, versions (numéro, texte), après."""
    start = text.find(README_HEADING)
    if start < 0:
        raise ReleaseError(f"readme.txt n'a pas de section {README_HEADING}")
    before = text[: start + len(README_HEADING)]
    rest = text[start + len(README_HEADING) :]
    following = re.search(r"^== ", rest, re.MULTILINE)
    section, after = (rest[: following.start()], rest[following.start() :]) if following else (rest, "")
    headings = list(README_BLOCK.finditer(section))
    blocks = []
    for index, heading in enumerate(headings):
        end = headings[index + 1].start() if index + 1 < len(headings) else len(section)
        blocks.append((heading.group("version").strip(), section[heading.start() : end].strip()))
    return before, blocks, after


def update_readme(version: str) -> None:
    before, blocks, after = readme_blocks(read(README))
    block = readme_block(version)
    if any(number == version for number, _ in blocks):
        blocks = [(number, block if number == version else text) for number, text in blocks]
    else:
        blocks.insert(0, (version, block))
    changelog = "\n\n".join(text for _, text in blocks)
    write(README, f"{before}\n\n{changelog}\n" + (f"\n{after}" if after else ""))


def check_badge() -> None:
    provenance = json.loads(read(PLUGIN / "assets" / "badge.provenance.json"))
    data = (PLUGIN / "assets" / "badge.js").read_bytes()
    copy = "sha384-" + base64.b64encode(hashlib.sha384(data).digest()).decode()
    if copy != provenance["integrity"]:
        raise ReleaseError(f"assets/badge.js ne correspond plus à sa provenance : {copy}")
    request = urllib.request.Request(PRODUCTION_BADGE_INTEGRITY, headers={"User-Agent": "peerdby-plugin-release"})
    try:
        with urllib.request.urlopen(request, timeout=20) as response:
            served = response.read(1024).decode("ascii", "replace").strip()
    except OSError as error:
        raise ReleaseError(f"Empreinte de badge.js en production illisible ({PRODUCTION_BADGE_INTEGRITY}) : {error}") from error
    if served != copy:
        raise ReleaseError(f"La production sert un autre badge.js ({served}) : make badge REGISTRY=…, puis une nouvelle version")


def check(tag: str) -> None:
    version = current_version()
    if tag != f"v{version}":
        raise ReleaseError(f"Le tag {tag} ne correspond pas à la version du plugin, {version}")
    expected = readme_block(version)
    _, blocks, _ = readme_blocks(read(README))
    if dict(blocks).get(version) != expected:
        raise ReleaseError(f"readme.txt : la section {version} ne reprend pas CHANGELOG.md (python3 tools/release.py readme)")
    check_badge()


def notes(version: str) -> str:
    url, body = changelog_section(version)
    return body + (f"\n\n**Full changelog**: {url}" if url else "") + "\n"


def changed_files() -> list[str]:
    # Pas de `git()` ici : son strip() mangerait l'espace de tête du statut (« M ») et décalerait le premier chemin.
    result = subprocess.run(["git", "status", "--porcelain"], cwd=PLUGIN, capture_output=True, text=True, check=True)
    return sorted({line[3:] for line in result.stdout.splitlines() if line})


def tag_exists(name: str) -> bool:
    return bool(git("rev-parse", "--quiet", "--verify", f"refs/tags/{name}", check=False))


def preflight() -> None:
    git("rev-parse", "--verify", "HEAD")
    branch = git("branch", "--show-current")
    if branch != "main":
        raise ReleaseError(f"Une version se publie depuis main (branche courante : {branch or 'aucune'})")
    if git("rev-parse", "--quiet", "--verify", "refs/remotes/origin/main", check=False):
        behind = git("rev-list", "--count", "HEAD..origin/main")
        if behind != "0":
            raise ReleaseError(f"main a {behind} commit(s) de retard sur origin/main : git pull --ff-only")


def prepare(requested: str | None) -> None:
    preflight()
    if changed_files():
        raise ReleaseError("L'arbre de travail doit être propre : commitez ou remisez vos changements")
    current = current_version()
    released = bool(git("tag", "--list", "v[0-9]*"))
    version = requested or git_cliff("--bumped-version").removeprefix("v")
    if not requested and released and version == current:
        raise ReleaseError(f"Rien à publier : aucun changement visible des utilisateurs depuis la version {current}")
    if tag_exists(f"v{version}"):
        raise ReleaseError(f"Le tag v{version} existe déjà : un numéro ne sert qu'une fois")
    if as_tuple(version) < as_tuple(current) or (released and version == current):
        raise ReleaseError(f"La version {version} doit suivre la version courante, {current}")
    if any(heading.group("version") == version for heading in SECTION.finditer(read(CHANGELOG))):
        raise ReleaseError(f"CHANGELOG.md a déjà une section {version} : make release-tag")
    if not re.search(r"^### ", git_cliff("--unreleased", "--tag", f"v{version}", "--strip", "all"), re.MULTILINE):
        raise ReleaseError("Rien à publier : aucun commit feat, fix, perf, revert, security ni incompatible depuis ce tag")
    set_version(version)
    git_cliff("--unreleased", "--tag", f"v{version}", "--prepend", "CHANGELOG.md")
    changelog_section(version)
    update_readme(version)
    print(f"Version {version} préparée : peerdby.php, readme.txt et CHANGELOG.md. Rien n'est commité.")


def tag(trailers: list[str]) -> None:
    preflight()
    version = current_version()
    name = f"v{version}"
    if tag_exists(name):
        raise ReleaseError(f"Le tag {name} existe déjà : un numéro ne sert qu'une fois")
    update_readme(version)
    check(name)
    changed = changed_files()
    others = [path for path in changed if path not in RELEASE_FILES]
    if others:
        raise ReleaseError("Une version ne change que " + ", ".join(RELEASE_FILES) + " ; aussi modifiés : " + ", ".join(others))
    if changed:
        git("add", *RELEASE_FILES)
        git("commit", "--quiet", "-m", f"chore(release): {name}" + ("\n\n" + "\n".join(trailers) if trailers else ""))
    # `verbatim` : les titres `### Added` des notes commencent par `#`, que git retirerait comme des commentaires.
    git("tag", "--annotate", "--cleanup=verbatim", name, "-m", f"Peerdby {version}\n\n{notes(version)}")
    print(f"Tag {name} posé sur {git('rev-parse', '--short', 'HEAD')}. Rien n'est poussé ; dans l'ordre, sur accord :")
    print("  git push origin main")
    print(f"  git push origin refs/tags/{name}")
    print("La CI (release.yml) publie alors la version GitHub, avec l'archive et son empreinte.")


def main(argv: list[str]) -> int:
    command, args = (argv[0], argv[1:]) if argv else ("", [])
    try:
        if command == "version" and not args:
            print(current_version())
        elif command == "check" and len(args) == 1:
            check(args[0])
            print(f"{args[0]} : numéros de version, CHANGELOG.md, readme.txt et badge.js s'accordent.")
        elif command == "notes" and len(args) == 1:
            sys.stdout.write(notes(args[0]))
        elif command == "readme" and not args:
            update_readme(current_version())
        elif command == "prepare" and len(args) <= 1:
            prepare(args[0] if args else None)
        elif command == "tag" and len(args) in (0, 2) and (not args or args[0] == "--trailer"):
            tag(args[1:])
        else:
            print(__doc__, file=sys.stderr)
            return 2
    except ReleaseError as error:
        print(f"Erreur : {error}", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
