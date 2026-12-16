#!/usr/bin/env bash
# Envoie une version de l'extension au SVN de WordPress.org (spec plugin-wordpress, D-12 ; décision du 01/12).
#
# Usage : tools/wordpress-org.sh <archive peerdby-X.Y.Z.zip> <X.Y.Z>
# Lancé par la CI (release.yml, job wordpress-org) après la publication de la version GitHub, avec SVN_USERNAME et SVN_PASSWORD
# (secrets de l'environnement GitHub « wordpress-org »). SVN_URL ne sert qu'aux essais (un dépôt file://).
#
#   trunk/          = le contenu exact de l'archive, celle de la version GitHub : fichiers ajoutés, modifiés et retirés ;
#   tags/X.Y.Z/     = copie de trunk ; un numéro déjà présent est refusé, jamais remplacé ;
#   assets/         = le dossier .wordpress-org/ du dépôt, s'il existe (icône, bannière, captures de la page du répertoire).
#
# Sans identifiants, ou tant que WordPress.org n'a pas accepté l'extension (pas encore de dépôt SVN), rien n'est envoyé : un
# avertissement le dit, sans faire échouer la version GitHub. Le mot de passe passe par l'entrée standard de svn, jamais par sa
# ligne de commande, et n'est pas gardé (--no-auth-cache). Si l'extension a la confirmation des versions de WordPress.org, la
# version attend ensuite d'être confirmée par courriel.

set -euo pipefail

archive="${1:?archive peerdby-X.Y.Z.zip attendue}"
version="${2:?numéro X.Y.Z attendu}"
url="${SVN_URL:-https://plugins.svn.wordpress.org/peerdby}"
# Chemin absolu, ou vide sans dossier : le script se place ensuite dans la copie de travail du SVN, où un chemin relatif ne
# désigne plus rien (v0.1.3 : les images y restaient non versionnées, jamais envoyées).
assets=""
if [ -d "${ASSETS_DIR:-.wordpress-org}" ]; then
	assets="$(cd "${ASSETS_DIR:-.wordpress-org}" && pwd)"
fi
svn_opts=(--non-interactive --no-auth-cache)

warn() {
	echo "::warning title=WordPress.org::$1"
}

if [[ ! "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
	echo "::error::numéro de version invalide : $version" >&2
	exit 1
fi
if [ -z "${SVN_USERNAME:-}" ] || [ -z "${SVN_PASSWORD:-}" ]; then
	warn "Identifiants SVN absents (environnement wordpress-org) : la version $version n'est pas envoyée à WordPress.org."
	exit 0
fi
if ! svn info "${svn_opts[@]}" "$url" >/dev/null 2>&1; then
	warn "Le dépôt $url n'existe pas encore, l'extension n'est pas encore acceptée : la version $version n'est pas envoyée."
	exit 0
fi
if svn info "${svn_opts[@]}" "$url/tags/$version" >/dev/null 2>&1; then
	echo "::error::tags/$version existe déjà sur WordPress.org : un numéro de version ne sert qu'une fois." >&2
	exit 1
fi

work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
python3 -I -m zipfile -e "$archive" "$work/archive"
if [ ! -f "$work/archive/peerdby/peerdby.php" ]; then
	echo "::error::$archive ne contient pas peerdby/peerdby.php" >&2
	exit 1
fi

svn checkout "${svn_opts[@]}" --quiet --depth immediates "$url" "$work/svn"
svn update "${svn_opts[@]}" --quiet --set-depth infinity "$work/svn/trunk"
rsync --recursive --checksum --delete --exclude .svn "$work/archive/peerdby/" "$work/svn/trunk/"
if [ -n "$assets" ]; then
	svn update "${svn_opts[@]}" --quiet --set-depth infinity "$work/svn/assets"
	rsync --recursive --checksum --delete --exclude .svn "$assets/" "$work/svn/assets/"
fi

cd "$work/svn"
svn add --quiet --force --parents --depth infinity trunk
if [ -n "$assets" ]; then
	svn add --quiet --force --parents --depth infinity assets
	# Sans type, le navigateur télécharge l'image au lieu de l'afficher sur la page du répertoire.
	while IFS= read -r -d '' image; do
		case "$image" in
			*.png) svn propset --quiet svn:mime-type image/png "$image" ;;
			*.jpg | *.jpeg) svn propset --quiet svn:mime-type image/jpeg "$image" ;;
			*.gif) svn propset --quiet svn:mime-type image/gif "$image" ;;
			*.svg) svn propset --quiet svn:mime-type image/svg+xml "$image" ;;
		esac
	done < <(find assets -type f ! -path '*/.svn/*' -print0)
fi
# Un fichier retiré de l'archive sort aussi de trunk.
svn status | awk '/^!/ { sub(/^!       /, ""); print }' | while IFS= read -r missing; do
	svn delete --quiet "$missing"
done
svn copy --quiet trunk "tags/$version"
svn status
printf '%s' "$SVN_PASSWORD" | svn commit "${svn_opts[@]}" --quiet --username "$SVN_USERNAME" --password-from-stdin \
	--message "Version $version"
echo "Version $version envoyée à WordPress.org : trunk et tags/$version."
