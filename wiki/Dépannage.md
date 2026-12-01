## Rien ne s'affiche sur la page

Commencez par l'encadré Peerdby de l'article : il dit pourquoi (voir [Lier un article](Lier-un-article)).

- **En attente de rattachement** : les détails s'affichent, pas le badge. Rattachez l'adresse de la page dans votre espace Peerdby.
- **Rattaché à une autre adresse** : la page a changé d'adresse ; déclarez son déplacement sur la page du certificat.
- **Suspendu ou révoqué** : rien n'est affiché, volontairement.
- **Aucune lecture réussie depuis plus de 24 heures** : l'extension n'arrive plus à joindre Peerdby. Vérifiez que votre serveur
  peut joindre `https://www.peerdby.com`, et que WP-Cron tourne (voir [Cache et performances](Cache-et-performances)).
- **Le type de contenu n'est pas coché** dans les [réglages](Réglages).
- **La position par défaut est éteinte**, et la page ne place pas le bloc « Badge Peerdby ».
- **La page est protégée par mot de passe** : rien ne s'affiche avant son déverrouillage.

## La page montre un état passé

Un cache de pages sert encore l'ancienne version. L'extension vide d'elle-même les caches les plus courants ; videz les autres, et
celui de votre CDN, à la main. Ouvrir l'article dans l'éditeur force aussi une relecture immédiate de l'état.

## Le badge ne s'affiche pas, ou seulement en fiche minimale

Le badge est dessiné par le navigateur du visiteur, qui lit ses données chez Peerdby.

- Ouvrez les outils de développement du navigateur, onglet Réseau : la requête `…/api/public/badge/CERT-…` doit répondre `200`.
- Si votre site a une politique de sécurité du contenu (`Content-Security-Policy`), elle doit autoriser `https://www.peerdby.com` en
  `connect-src` (les données du badge) et en `img-src` (la photo de l'expert).
- Un bloqueur de publicité peut bloquer le badge : les détails de la certification, eux, restent dans la page.

Si Peerdby ne répond pas, le badge se replie sur une fiche minimale, avec le lien de vérification : c'est voulu.

## L'éditeur ne montre pas le badge

Dans l'éditeur de blocs, le badge reste un aperçu fixe : il n'est dessiné que sur la page publiée. Les détails de la certification,
eux, s'affichent sous l'aperçu. Si la page ne place pas encore le bloc « Badge Peerdby », cliquez sur **Placer dans l'article** dans
l'encadré Peerdby. Pour voir le badge réel, utilisez **Aperçu** sur un article publié.

## Le pied de la fiche du badge passe sur deux lignes

Le badge choisit sa mise en page d'après la largeur dont il dispose : au-dessous de 600 px, il passe en version étroite. Si votre
thème limite la largeur de `.peerdby-badge`, retirez cette limite (voir [Badge et détails](Badge-et-détails)).

## Signaler un problème

Ouvrez un ticket dans le dépôt GitHub de l'extension, avec la version de l'extension, celle de WordPress, l'identifiant du
certificat et le message de l'encadré Peerdby.
