L'extension échange avec Peerdby (peerdby.com) de deux façons. Elle ne dépose aucun cookie et n'enregistre rien sur vos visiteurs.

## Depuis votre serveur

Pour chaque page liée, à l'enregistrement, à l'ouverture de l'éditeur et environ une fois par heure, votre serveur demande l'état
du certificat (`https://www.peerdby.com/api/public/kit/{certificat}`). Il envoie :

- l'identifiant du certificat ;
- la version de l'extension, dans son en-tête `User-Agent` (`Peerdby-WordPress/X.Y.Z`) ;
- l'adresse de la page, si elle est publiée.

Aucune donnée sur vos visiteurs.

## Depuis le navigateur de vos visiteurs

Sur une page qui montre le badge, le navigateur du visiteur lit chez Peerdby les données du badge et la photo de l'expert. Peerdby
reçoit alors l'adresse IP du visiteur et l'adresse de votre site, comme pour toute ressource chargée depuis un autre site. Ces
requêtes partent sans cookie et sans référent.

## Votre politique de confidentialité

L'extension propose un texte à reprendre, dans **Réglages → Confidentialité** :

> Ce site utilise l'extension Peerdby pour afficher la certification de certaines de ses pages par un expert.
>
> Sur une page certifiée, votre navigateur charge les données du badge Peerdby et la photo de l'expert depuis les serveurs de
> Peerdby (peerdby.com). Peerdby reçoit alors votre adresse IP et l'adresse de ce site.
>
> Le serveur de ce site interroge aussi Peerdby, environ une fois par heure, sur l'état des certificats de ses pages. Ces requêtes
> ne portent aucune donnée sur les visiteurs.
>
> Politique de confidentialité de Peerdby : https://www.peerdby.com/confidentialite

## Les conditions de Peerdby

- Conditions d'utilisation : <https://www.peerdby.com/cgu>
- Politique de confidentialité : <https://www.peerdby.com/confidentialite>

## À la désinstallation

La suppression de l'extension efface tout ce qu'elle a enregistré dans WordPress (voir [Installation](Installation)).
