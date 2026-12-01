L'extension **Peerdby pour WordPress** affiche, sur vos articles et vos pages, la certification [Peerdby](https://www.peerdby.com) de leur contenu :
le badge de l'expert qui l'a relu, les détails de la certification, et des données structurées pour les moteurs de recherche et les IA.

Elle suit l'état du certificat. Une page certifiée montre sa certification ; un certificat suspendu ou révoqué disparaît de la page de lui-même.

## Pour qui

- **Les éditeurs** qui font certifier leurs articles par un expert sur Peerdby et les publient sous WordPress.
- **Les rédacteurs** qui lient un article à son certificat, dans l'éditeur de blocs comme dans l'éditeur classique.
- **Les administrateurs** du site, qui choisissent les types de contenu concernés, la position par défaut et la version Markdown.
- **Les lecteurs**, qui voient qui a relu l'article et peuvent vérifier le certificat.
- **Les moteurs de recherche et les IA**, qui lisent la certification dans le HTML de la page, ses données structurées et sa version Markdown.

## Ce que l'extension pose sur une page certifiée

| Pièce | Où | Pour qui |
|---|---|---|
| Le badge de l'expert, en fiche ou en pilule | en fin d'article, ou là où vous placez le bloc « Badge Peerdby » | les lecteurs |
| Les détails de la certification, repliables | juste sous le badge | les lecteurs, les moteurs, les IA |
| Les données structurées (JSON-LD) | en pied de page, reliées au graphe de Yoast SEO, Rank Math ou All in One SEO | les moteurs, les IA |
| Les en-têtes HTTP `X-PeerdBy-*` | dans la réponse de la page | les robots |
| Une version Markdown, en option | à l'adresse de la page suivie de `.md` | les IA |

## Comment ça marche

1. Vous commandez la certification d'un article sur Peerdby. Un expert le relit et signe le texte.
2. Dans WordPress, vous liez l'article à son certificat : son identifiant `CERT-…`, ou le lien de sa page de vérification.
3. L'extension lit l'état du certificat chez Peerdby, depuis votre serveur : à l'enregistrement de l'article, à l'ouverture de
   l'éditeur, puis environ une fois par heure. L'affichage d'une page n'attend jamais Peerdby.
4. Selon cet état, elle pose ou retire les pièces sur la page. Peerdby, de son côté, contrôle que la page publiée porte bien le
   texte certifié.

## Sommaire

- [Installation](Installation)
- [Lier un article](Lier-un-article)
- [Badge et détails](Badge-et-détails)
- [Données structurées et référencement](Données-structurées-et-référencement)
- [Réglages](Réglages)
- [Cache et performances](Cache-et-performances)
- [Confidentialité](Confidentialité)
- [Dépannage](Dépannage)

Ce wiki est publié par la CI du dépôt, depuis le dossier `wiki/` : une modification se fait dans le dépôt, pas ici.
