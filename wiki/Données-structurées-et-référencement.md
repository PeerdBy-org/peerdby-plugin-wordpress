L'extension rend la certification lisible par les machines, sans rien promettre de plus : Peerdby ne promet aucun gain de
classement. Elle donne aux moteurs et aux IA une information exacte, vérifiable et à jour.

## Le bloc JSON-LD de Peerdby

En pied de page, un bloc `<script type="application/ld+json">`, tel que Peerdby le produit pour ce certificat :

- la page relue (`WebPage`, identifiant `…#peerdby-review`), avec son relecteur (`reviewedBy`) et sa certification (`subjectOf`) ;
- l'expert (`Person`) : son prénom et son nom, sa fonction ;
- la certification (`Certification`) : son identifiant, sa date, son adresse de vérification ;
- Peerdby (`Organization`).

Il n'est posé que si le badge ou les détails s'affichent sur la page. L'extension ne le modifie pas : Peerdby contrôle, sur la page
publiée, qu'il dit toujours la même chose.

## Avec Yoast SEO, Rank Math ou All in One SEO

Ces extensions décrivent déjà la page dans leur propre JSON-LD. L'extension Peerdby **en tient compte et n'y écrase rien** : sur la
page qu'elles décrivent (`WebPage`), elle ajoute deux références vers le bloc Peerdby :

- `reviewedBy` : l'expert qui a relu la page ;
- `subjectOf` : la certification, ajoutée à un `subjectOf` déjà présent sans le remplacer.

Une page dont le graphe déclare déjà un relecteur reste telle quelle : la certification y garde son propre bloc. Les autres
extensions SEO ne sont pas reliées ; le bloc Peerdby s'y ajoute sans conflit.

## Les en-têtes HTTP

La réponse d'une page certifiée porte :

- `X-PeerdBy-Status` : l'état du certificat (`active`, ou `pending_url` avant le rattachement) ;
- `X-PeerdBy-CertId` : l'identifiant du certificat ;
- `X-PeerdBy-Verify` : l'adresse de sa page de vérification ;
- `Link: <adresse de la page.md>; rel="alternate"; type="text/markdown"`, si la version Markdown est servie.

Un cache qui sert des fichiers statiques peut perdre ces en-têtes ; le badge, les détails et le JSON-LD, eux, restent dans la page.

## La version Markdown

En option (voir [Réglages](Réglages)), chaque page liée a une version Markdown, pensée pour les IA : son titre, la phrase de
certification, puis son contenu.

- Adresse : celle de la page suivie de `.md` (`https://exemple.fr/mon-article.md`) ; avec les permaliens simples,
  `?p=123&peerdby_format=md`.
- Annoncée par l'en-tête `Link` et par un `<link rel="alternate" type="text/markdown">` dans la page.
- Servie seulement pour une page publique : publiée, sans mot de passe, avec un certificat qui l'autorise ; sinon, `404`.

Laissez-la éteinte si une autre extension sert déjà vos pages en Markdown.
