## Prérequis

- WordPress 7.1 ou plus récent.
- PHP 7.4 ou plus récent.
- Un certificat Peerdby, commandé depuis votre espace éditeur sur [peerdby.com](https://www.peerdby.com).

## Télécharger

Chaque version est publiée dans les [versions GitHub](https://github.com/PeerdBy-org/peerdby-plugin-wordpress/releases) du dépôt :

- `peerdby-X.Y.Z.zip`, l'archive à installer ;
- `peerdby-X.Y.Z.zip.sha256`, son empreinte. Pour vérifier l'archive : `sha256sum --check peerdby-X.Y.Z.zip.sha256`.

Les notes de chaque version reprennent son [journal des modifications](https://github.com/PeerdBy-org/peerdby-plugin-wordpress/blob/main/CHANGELOG.md).

## Installer

1. Dans l'administration de WordPress : **Extensions → Ajouter une extension → Téléverser une extension**.
2. Choisissez `peerdby-X.Y.Z.zip`, puis **Installer maintenant**.
3. **Activer l'extension**.

L'extension est prête : il reste à [lier vos articles](Lier-un-article) à leur certificat, et, si besoin, à ajuster ses
[réglages](Réglages).

## Mettre à jour

Même chemin : téléversez la nouvelle archive. WordPress propose de remplacer l'extension installée ; acceptez. Vos liaisons et vos
réglages sont gardés.

Si le site a un cache de pages qui n'est pas vidé de lui-même, videz-le après la mise à jour (voir
[Cache et performances](Cache-et-performances)).

## Désinstaller

**Désactiver**, puis **Supprimer** l'extension. La suppression efface ce qu'elle a enregistré : la liaison de chaque page à son
certificat, la forme du badge, l'état lu chez Peerdby, ses réglages et sa tâche planifiée. Le texte de vos articles n'est pas
touché ; un bloc Peerdby resté dans un article n'affiche plus rien.

Sur un réseau multisite, chaque site garde ses propres liaisons et réglages, et la suppression les efface tous.
