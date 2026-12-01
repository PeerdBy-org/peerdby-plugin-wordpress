Un article ou une page se lie à **un** certificat Peerdby, depuis l'encadré **Peerdby** de l'écran d'édition : dans le panneau
latéral de l'éditeur de blocs, ou dans une boîte de l'éditeur classique.

## Lier

1. Dans le champ **Identifiant du certificat**, saisissez l'identifiant (`CERT-2026-…`), ou collez le lien de la page de
   vérification : l'extension en extrait l'identifiant.
2. Cliquez sur **Vérifier**, ou appuyez sur Entrée. L'extension lit aussitôt l'état du certificat chez Peerdby et l'affiche.
3. Enregistrez l'article.

Pour délier, videz le champ et enregistrez : les pièces Peerdby disparaissent de la page.

Seuls les types de contenu cochés dans les [réglages](Réglages) ont l'encadré : les articles et les pages, par défaut.

## Ce que l'encadré vous dit

| État | Sur la page | Ce que vous faites |
|---|---|---|
| **Certifié** | le badge et les détails de la certification, les données structurées | rien. Un changement du texte de la page peut suspendre le certificat. |
| **En attente de rattachement** | les détails et les données structurées ; le badge apparaîtra après le rattachement | publiez la page, puis rattachez son adresse sur la page du certificat, dans votre espace Peerdby. L'encadré donne l'adresse à copier et le lien vers le certificat. |
| **Page pas encore publiée** | rien | publiez : son adresse sera alors comparée à celle du certificat. |
| **Rattaché à une autre adresse** | rien | si la page a changé d'adresse, déclarez son déplacement sur la page du certificat. |
| **Suspendu** | rien | le motif est sur la page de vérification. |
| **Révoqué** | rien | — |
| **Identifiant inconnu** | rien | vérifiez l'identifiant. |
| **Peerdby ne répond pas** | le dernier état connu, pendant 24 heures au plus | rien : l'extension réessaie d'elle-même. Au-delà de 24 heures sans lecture réussie, plus rien n'est affiché. |

L'encadré montre aussi la date de la dernière lecture et l'issue du dernier contrôle de la page par Peerdby : contenu retrouvé, page
qui redirige ailleurs, texte publié qui s'écarte du texte signé, ou page illisible.

## Les avertissements

Quand le dernier contrôle d'une page échoue, ou que son certificat est suspendu ou révoqué, un avertissement s'affiche dans
l'administration de WordPress et dans l'éditeur de blocs, pour les personnes qui peuvent modifier cette page. Il disparaît de
lui-même quand la page redevient conforme ou n'est plus liée.

## À savoir

- Une page protégée par mot de passe ne montre rien de Peerdby tant qu'elle n'est pas déverrouillée : son contenu certifié n'y est
  pas visible.
- La liste d'articles, les extraits, les flux et l'API REST publique ne portent aucune pièce Peerdby : seule la page elle-même.
