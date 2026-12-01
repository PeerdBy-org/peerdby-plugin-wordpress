## Réglages → Peerdby

Réservés aux administrateurs du site.

| Réglage | Par défaut | Effet |
|---|---|---|
| **Types de contenu** : Articles, Pages | les deux | Les types de contenu qui ont l'encadré Peerdby et peuvent porter une certification. |
| **Positions par défaut** : « Poser le badge et ses détails de certification en fin de contenu, quand une page ne les place pas » | allumé | Éteignez-le pour un thème qui place le bloc « Badge Peerdby » dans ses modèles : rien ne s'affiche alors sur une page qui ne le place pas. |
| **Version Markdown** : « Servir une version Markdown de chaque page liée, à son adresse suivie de .md » | éteint | Voir [Données structurées et référencement](Données-structurées-et-référencement). À laisser éteinte si une autre extension sert déjà vos pages en Markdown. |

Un changement de ces réglages ne vide pas le cache de vos pages : videz-le ensuite si votre site en a un.

## Page par page

Dans l'encadré Peerdby de chaque article ou page :

- **Identifiant du certificat** : voir [Lier un article](Lier-un-article) ;
- **Badge** : la forme du badge, voir [Badge et détails](Badge-et-détails).

## Politique de confidentialité

L'extension propose un texte à reprendre dans votre politique de confidentialité, dans **Réglages → Confidentialité**, guide de
WordPress. Il décrit ce que la page et votre serveur échangent avec Peerdby : voir [Confidentialité](Confidentialité).

## Pour les essais de Peerdby

Trois constantes du fichier `wp-config.php` font viser à l'extension une autre instance de Peerdby que la production. Elles servent
aux essais que Peerdby mène avec un éditeur ; un site en production n'en a pas besoin.

- `PEERDBY_ORIGIN` : l'origine visée, en `https` (schéma, hôte et port seulement).
- `PEERDBY_HTTP_AUTH` : `identifiant:mot de passe`, si cette instance demande une authentification. Envoyés à cette origine
  seulement, jamais affichés.
- `PEERDBY_CA_FILE` : en développement local, le fichier de l'autorité de certification.

L'encadré Peerdby indique alors l'origine visée.
