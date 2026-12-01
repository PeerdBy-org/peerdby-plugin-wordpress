## L'affichage n'attend jamais Peerdby

Une page ne fait aucun appel à Peerdby pendant son affichage. L'extension lit l'état des certificats depuis votre serveur, à trois
moments :

- à l'enregistrement d'un article lié ;
- à l'ouverture de son écran d'édition ;
- environ une fois par heure, par une tâche planifiée de WordPress (WP-Cron), par lots, les pages lues le plus anciennement
  d'abord. Une réponse inchangée ne coûte presque rien (`ETag`).

Si Peerdby demande de ralentir, l'extension attend le délai qu'il indique. Si Peerdby ne répond pas, la page garde le dernier état
connu pendant 24 heures, puis n'affiche plus rien.

Côté lecteur, seul le badge passe par le réseau : son script, livré avec l'extension, est chargé en différé, et lit chez Peerdby
les données du badge et la photo de l'expert. La petite feuille de style des détails n'est chargée que sur les pages certifiées.

## WP-Cron et les caches de pages

WP-Cron ne tourne qu'à l'occasion d'une visite que le cache de pages ne sert pas. Sur un site entièrement en cache et peu visité,
la relecture horaire peut prendre du retard. Faites alors tourner WP-Cron par une tâche du système, toutes les 5 à 15 minutes, avec
`define( 'DISABLE_WP_CRON', true );` dans `wp-config.php`.

## Les caches de pages vidés d'eux-mêmes

Quand ce que montre une page change (nouvel état du certificat, page déliée, 24 heures sans lecture réussie), l'extension la retire
du cache de ces extensions :

- LiteSpeed Cache ;
- WP Rocket ;
- W3 Total Cache ;
- WP Super Cache ;
- WP Fastest Cache ;
- Hummingbird ;
- Cache Enabler ;
- WP-Optimize ;
- SiteGround Speed Optimizer.

Un autre cache garde ses propres règles. Videz-le vous-même après un changement, comme le cache d'un CDN ou d'un hébergeur. Une
autre extension peut aussi écouter l'action `peerdby_state_changed`, déclenchée à chaque changement avec l'identifiant de la page.

Un changement des [réglages](Réglages) de l'extension ne vide aucune page.
