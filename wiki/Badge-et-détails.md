Sur une page certifiée, l'extension pose un ensemble : **le badge de l'expert, puis, juste dessous, les détails de la
certification**. Les deux vont toujours ensemble : là où vous placez le badge, les détails le suivent.

## Le badge

Le badge présente l'expert qui a relu le contenu et renvoie vers la page de vérification du certificat. Sa forme se choisit page
par page, dans l'encadré Peerdby, champ **Badge** :

- **Fiche de l'expert** (par défaut) : la fiche complète, toujours affichée ;
- **Pilule qui déplie la fiche** : une pilule discrète, qui déplie la fiche au clic ;
- **Pilule simple** : une pilule qui mène à la page de vérification ;
- **Aucun badge** : les détails de la certification seuls.

Le badge n'existe qu'une fois l'adresse de la page rattachée au certificat. Avant, la page porte les détails seuls.

Le script du badge est livré avec l'extension : la page ne charge aucun script d'un autre serveur. Le navigateur du lecteur lit
chez Peerdby les données du badge et la photo de l'expert, ce qui garde le badge à jour (un certificat suspendu s'y affiche comme
tel). Si Peerdby ne répond pas, le badge se replie sur une fiche minimale, avec le lien de vérification.

## Les détails de la certification

Un bloc **Détails de la certification**, centré sous le badge, **replié par défaut** : le lecteur le déplie d'un clic. C'est du
HTML simple (`<details>`) : les moteurs et les IA le lisent dans la page, déplié ou non.

> Article relu et certifié le 1 décembre 2026 par *Prénom Nom*, fonction, institution, via Peerdby. « Extrait du commentaire de
> l'expert. » Certificat CERT-2026-… : vérifier sur peerdby.com.

- L'expert y est nommé par son prénom et son nom, sans titre, comme dans les [données structurées](Données-structurées-et-référencement).
- Sa fonction et son institution suivent son nom quand elles sont connues ; l'extrait de son commentaire, s'il en a écrit un.
- « Page relue et certifiée » remplace « Article relu et certifié » sur une page WordPress.

## Où l'ensemble s'affiche

Il s'affiche **une seule fois** par page :

1. **Par défaut, en fin d'article.** Vous pouvez éteindre cette position dans les [réglages](Réglages) ; rien ne s'affiche alors
   tant que vous ne placez pas le badge.
2. **Là où vous placez le bloc « Badge Peerdby »**, dans l'éditeur de blocs : tapez `/Peerdby` dans un paragraphe vide, ou cherchez
   « Peerdby » dans l'outil d'ajout de blocs. Le bloc se place aussi dans le modèle d'un thème de blocs.
3. **Là où vous collez le code court `[peerdby_badge]`**, dans l'éditeur classique ou un constructeur de pages.

Dans l'éditeur de blocs, le bouton **Placer dans l'article** de l'encadré Peerdby ajoute le bloc en fin d'article : vous le voyez,
puis vous le glissez où vous voulez. Dans l'éditeur, le bloc montre un aperçu du badge, puis les détails réels de la certification.

L'ancien bloc « Mention Peerdby » n'est plus proposé. Sur une page qui le porte encore, il pose l'ensemble à sa place, sauf si la
page place aussi le bloc du badge : c'est alors le badge qui l'emporte.

## Adapter l'apparence à votre thème

L'ensemble utilise deux classes, que votre thème peut surcharger :

- `.peerdby-badge` : le conteneur du badge et des détails. **Ne limitez pas sa largeur** : le badge choisit sa mise en page d'après
  la largeur disponible (au-dessous de 600 px, il passe en version étroite).
- `.peerdby-certification` : les détails. Par défaut : centrés, 0,875 rem, gris `#767676` (contraste suffisant sur fond blanc),
  560 px au plus, la largeur de la fiche.

Le badge lui-même est isolé de la feuille de style de la page : votre thème ne peut pas le modifier, et ne risque pas de le casser.
