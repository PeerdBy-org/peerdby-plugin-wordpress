# Peerdby pour WordPress

L'extension affiche, sur vos articles et vos pages, la certification [Peerdby](https://www.peerdby.com) de leur contenu, et la
retire d'elle-même si le certificat est suspendu ou révoqué.

- **Le badge** de l'expert qui a relu le contenu, en fiche ou en pilule, choisi page par page.
- **Les détails de la certification**, sous le badge, repliables : lisibles par les lecteurs, les moteurs et les IA.
- **Les données structurées** (JSON-LD) de Peerdby, reliées sans rien écraser au graphe de Yoast SEO, Rank Math ou All in One SEO,
  et des en-têtes HTTP `X-PeerdBy-*`.
- **Une version Markdown** de chaque page liée, en option.
- **L'état du certificat dans l'éditeur**, et des avertissements quand un contrôle de la page échoue.

**Le mode d'emploi est dans [le wiki](https://github.com/PeerdBy-org/peerdby-plugin-wordpress/wiki)** : installation, liaison d'un
article, badge et détails, données structurées, réglages, cache, confidentialité, dépannage.

## Installer

Prérequis : WordPress 7.1 ou plus récent, PHP 7.4 ou plus récent, et un certificat Peerdby.

1. Téléchargez `peerdby-X.Y.Z.zip` dans les [versions](https://github.com/PeerdBy-org/peerdby-plugin-wordpress/releases) du
   dépôt ; `peerdby-X.Y.Z.zip.sha256` donne son empreinte.
2. Dans WordPress : **Extensions → Ajouter une extension → Téléverser une extension**, puis **Activer**.
3. Liez vos articles à leur certificat depuis l'encadré **Peerdby** de l'écran d'édition.

Les changements de chaque version sont dans [`CHANGELOG.md`](CHANGELOG.md).

## Développement

Tout passe par `make`, en conteneur (podman) : le poste n'a pas besoin de PHP.

| Cible | Ce qu'elle fait |
|---|---|
| `make vendor` | installe les outils de développement (Composer) |
| `make lint`, `make stan` | WordPress Coding Standards et compatibilité PHP ; PHPStan |
| `make test` | tests PHPUnit, avec la suite de tests de WordPress (base MariaDB d'essai) |
| `make up` | WordPress d'essai sur `http://localhost:8091`, l'extension montée en lecture seule |
| `make check` | Plugin Check, l'outil de l'équipe de revue de WordPress.org, sur le contenu exact de l'archive : tous ses contrôles, statiques et à l'exécution |
| `make zip` | archive installable, dans `dist/` |
| `make i18n` | modèle de traduction (`.pot`) et mise à jour du français (`.po`), à importer sur translate.wordpress.org |
| `make badge REGISTRY=…` | copie `badge.js` du Registry, sans le modifier, et note sa provenance |
| `make changelog`, `make release`, `make release-tag` | journal des versions et publication : voir plus bas |

`make down` efface le WordPress et la base d'essai, contenus compris.

## La CI

- `.github/workflows/release.yml` : à la poussée d'un tag `vX.Y.Z`, elle refait les contrôles du poste (normes, PHPStan, tests,
  Plugin Check complet sur l'archive), puis publie la version GitHub avec l'archive, son empreinte et ses notes. Lancée à la main sur une
  branche (Actions → release → Run workflow), c'est une répétition : les mêmes contrôles, sans rien publier.
- `.github/workflows/wiki.yml` : à chaque poussée sur `main` qui touche `wiki/`, elle publie ce dossier dans le wiki du dépôt. Le
  wiki se rédige donc ici, jamais sur GitHub.

## Messages de commit

Ils suivent [Conventional Commits](https://www.conventionalcommits.org/fr/v1.0.0/), en anglais : ils font le journal public des
versions (`CHANGELOG.md`, la section Changelog du `readme.txt`, les notes de chaque version GitHub).

| Message | Rubrique du journal |
|---|---|
| `feat: …` | Added |
| `perf: …`, `revert: …` | Changed |
| `fix: …` | Fixed |
| portée `security` : `fix(security): …` | Security |
| `docs`, `test`, `ci`, `build`, `chore`, `refactor`, `style` | aucune |

Un changement incompatible porte `!` (`feat!: …`) ou un pied `BREAKING CHANGE: …` ; il entre dans le journal, marqué « Breaking ».

## Publier une version

1. `make changelog` : la prochaine version et son journal, d'après les commits depuis le dernier tag.
2. `make release`, ou `make release VERSION=x.y.z` : numéro de version (en-tête, constante, `Stable tag`), nouvelle section de
   `CHANGELOG.md` et du `readme.txt`, puis contrôles (normes, PHPStan, tests, archive et Plugin Check). Rien n'est commité.
3. Relire la nouvelle section de `CHANGELOG.md`, la retoucher au besoin.
4. `make release-tag` : reprend la section dans le `readme.txt`, commite `chore(release): vX.Y.Z` et pose le tag annoté. Rien
   n'est poussé.
5. Pousser `main`, puis le tag seul : `git push origin main`, puis `git push origin refs/tags/vX.Y.Z`.

Le tag déclenche `release.yml` : il publie la version GitHub, puis l'envoie à WordPress.org. Un numéro de version ne sert
qu'une fois.

## WordPress.org

L'extension est destinée au répertoire de WordPress.org, sous l'identifiant `peerdby` et le compte `peerdby`.

1. **Première soumission, à la main** : l'archive d'une version GitHub, envoyée depuis
   <https://wordpress.org/plugins/developers/add/> avec le compte `peerdby`, puis la revue de l'équipe de WordPress.org.
2. **Une fois l'extension acceptée** :
   - dans le profil WordPress.org du compte (Account & Security), générer un mot de passe SVN ;
   - dans GitHub, l'environnement `wordpress-org` (réservé aux tags `v*`, avec un relecteur obligatoire), y poser les secrets
     `SVN_USERNAME` (`peerdby`) et `SVN_PASSWORD` ; ils ne servent qu'au job `wordpress-org` ;
   - sur WordPress.org, activer la confirmation des versions : une version envoyée attend qu'on la confirme avant d'être
     distribuée aux sites ;
   - envoyer la version acceptée : Actions → release → Run workflow, sur son tag ;
   - sur translate.wordpress.org, demander les droits de relecture du français (« Project Translation Editor ») et y
     importer `languages/peerdby-fr_FR.po`. L'archive ne livre aucune traduction : WordPress.org les distribue aux sites.
3. **Ensuite, chaque tag `vX.Y.Z`** envoie la version au SVN de WordPress.org, après la version GitHub et avec la même archive,
   une fois le job `wordpress-org` approuvé par un relecteur de l'environnement : `trunk`, puis `tags/X.Y.Z`
   (`tools/wordpress-org.sh`). Avant l'acceptation de l'extension, ce job est à refuser : il n'aurait aucun dépôt SVN où
   envoyer. Les images de la page du répertoire (icône, bannière, captures) se
   rangent dans `.wordpress-org/`, publié dans `assets`. L'icône reprend le logo carré teal de Peerdby : `icon.svg`, avec les
   PNG de 128 et 256 px que WordPress.org exige en secours. La bannière (`banner-772x250.png`, plus `banner-1544x500.png`
   pour les écrans haute densité) centre le logo teal sur un fond du même teal, avec le nom « Peerdby » rendu en Georgia,
   la police du logo. Le script ne remplace jamais une version publiée : une image changée part avec la version suivante.

## Licence

GPL-2.0-or-later (fichier `LICENSE`).
