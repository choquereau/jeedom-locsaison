# Location saisonnière

Ce plugin pilote un logement loué en courte durée à partir de ses calendriers de réservation. Il ne dépend d'aucun matériel : il lit les calendriers iCal fournis par Airbnb, Booking ou tout autre site, et met ces informations à disposition de Jeedom.

## Mise en route

1. Plugins → Organisation → Location saisonnière → Ajouter.
2. Onglet Logement : collez le lien d'export du calendrier et cliquez sur « Tester les liens ». Vos réservations doivent apparaître.
3. Réglez l'heure d'arrivée, l'heure de départ et le délai de préparation.
4. Onglet Actions : ajoutez ce que Jeedom doit faire avant l'arrivée, à l'arrivée et au départ, puis vérifiez chaque liste avec « Tester ces actions ».
5. Sauvegardez. L'onglet Séjours montre ce que le plugin a prévu.

L'onglet Aide du logement reprend ces étapes et donne des exemples d'actions.

## Calendriers

- **Adresses iCal** : une adresse par ligne. Vous pouvez indiquer plusieurs sites pour un même logement : deux réservations aux mêmes dates ne sont comptées qu'une fois.
- **Tester les liens** : lit les calendriers avec les réglages affichés, sans rien enregistrer ni déclencher. Chaque adresse donne soit le nombre d'événements lus, soit une erreur explicite (lien refusé, site injoignable, adresse qui n'est pas un calendrier).
- **Libellés à ignorer** : les événements dont le titre contient l'un de ces textes ne sont pas des séjours. Par défaut `Airbnb (Not available)`, qui correspond aux jours bloqués sur Airbnb. Séparez plusieurs textes par un point-virgule.

![Onglet Logement après un test des liens](../images/fr_FR/logement.png)

### Où trouver le lien

**Airbnb** : ouvrez le calendrier de l'annonce en mode hôte, allez dans les réglages de disponibilité, puis dans la partie consacrée à la synchronisation des calendriers et choisissez d'exporter le calendrier. Le lien se termine par `.ics` suivi d'une clé.

**Booking.com** : dans l'extranet, ouvrez le calendrier (menu Tarifs et disponibilités, ou Calendrier et tarifs selon la version), cliquez sur « Synchroniser les calendriers », puis sur l'export du calendrier.

Les intitulés de ces sites changent parfois. Ce lien donne accès à vos réservations : ne le partagez pas.

## Horaires

Les calendriers ne donnent que des dates. Le plugin applique donc :

- l'**heure d'arrivée** au premier jour du séjour (15:00 par défaut) ;
- l'**heure de départ** au dernier jour (11:00 par défaut) ;
- la **préparation avant l'arrivée**, en heures (3 par défaut) : moment où les actions de préparation sont lancées. Si un autre séjour se termine entre-temps, la préparation attend son départ.

## Actions

Quatre listes d'actions, dans l'onglet Actions :

| Liste | Exemple d'usage |
|---|---|
| Avant l'arrivée | Remettre le chauffage en confort, allumer le chauffe-eau |
| À l'arrivée | Allumer une lumière d'accueil, prévenir par notification |
| Au départ | Passer le chauffage en éco, prévenir la personne chargée du ménage |
| Si le calendrier n'est plus lu | Vous prévenir par notification |

Chaque action est une commande Jeedom ou un mot-clé (scénario, message, variable...). Les trois premières listes sont lancées une seule fois par séjour.

« Tester ces actions » lance tout de suite les actions affichées, même non sauvegardées, avec le prochain séjour connu ou une réservation d'exemple. Ce test ne compte pas comme un déclenchement : le séjour réel lancera ses actions normalement.

Dans les options d'une action (titre, message...), ces textes sont remplacés :

| Texte | Remplacé par |
|---|---|
| `#logement#` | Nom du logement |
| `#arrivee#` | Date et heure d'arrivée |
| `#depart#` | Date et heure de départ |
| `#nuits#` | Nombre de nuits |
| `#reservation#` | Titre de la réservation dans le calendrier |
| `#code#` | Code de réservation Airbnb, s'il figure dans le calendrier |
| `#tel4#` | Quatre derniers chiffres du téléphone du voyageur, s'ils figurent dans le calendrier |
| `#derniere_synchro#` | Date de la dernière lecture réussie du calendrier |
| `#declencheur#` | Nom du déclencheur supplémentaire en cours |

![Onglet Actions avec deux déclencheurs supplémentaires](../images/fr_FR/actions.png)

## Déclencheurs supplémentaires

Les trois listes ci-dessus couvrent la préparation, l'arrivée et le départ. Pour agir à un autre moment, ajoutez un déclencheur dans l'onglet Actions : un nom, un délai (minutes, heures ou jours), un moment (avant ou après l'arrivée, avant ou après le départ) et ses propres actions.

| Exemple | Réglage |
|---|---|
| Allumer le chauffe-eau plus tôt que le chauffage | 6 heures avant l'arrivée |
| Message de bienvenue | 30 minutes après l'arrivée |
| Rappel de l'heure de départ | 2 heures avant le départ |
| Prévenir la personne chargée du ménage | 30 minutes après le départ |

Règles :

- Chaque déclencheur est lancé une seule fois par séjour. L'onglet Séjours indique son heure prévue pour chaque réservation, avec une coche quand il est passé.
- Un déclencheur « avant l'arrivée » attend le départ du séjour précédent, comme la préparation.
- Un déclencheur ajouté alors que son heure est déjà passée pour un séjour n'est pas rattrapé pour ce séjour. Utilisez « Tester » pour lancer ses actions à la main.
- « Après le départ » est limité à 24 heures. Si Jeedom était arrêté et que l'heure est dépassée de plus de 12 heures, le déclencheur est abandonné pour ce séjour.
- Si l'arrivée est repoussée, les déclencheurs « avant l'arrivée » déjà lancés seront relancés à la nouvelle date.
- La variable `#declencheur#` contient le nom du déclencheur.

## Onglet Séjours

Il liste les séjours connus avec leurs heures de préparation, d'arrivée et de départ, l'heure prévue de chaque déclencheur supplémentaire, et permet de relancer une lecture des calendriers.

![Onglet Séjours](../images/fr_FR/sejours.png)

## Tuile du dashboard

![Tuile du logement](../images/fr_FR/tuile.png)

La tuile du logement affiche sa phase (Libre, Préparation, Occupé), la prochaine arrivée et le prochain départ, et signale un calendrier qui n'est plus lu. Pour retrouver l'affichage standard par commandes, décochez le template de widget dans la configuration avancée de l'équipement.

## Commandes

| Commande | Contenu |
|---|---|
| Phase | `libre`, `preparation` ou `occupe` |
| Occupé | 1 pendant un séjour |
| Préparation | 1 entre le début de la préparation et l'arrivée |
| Prochaine arrivée | Date et heure de la prochaine arrivée |
| Prochain départ | Départ du séjour en cours, sinon du prochain séjour |
| Heures avant arrivée | Délai avant la prochaine arrivée, -1 s'il n'y en a pas |
| Nuits | Durée du séjour en cours, sinon du prochain |
| Arrivée aujourd'hui / Départ aujourd'hui | 1 si une arrivée ou un départ a lieu ce jour |
| Réservation, Code réservation, Téléphone | Informations du séjour en cours, sinon du prochain |
| Dernière synchronisation, Synchronisation OK | État de la dernière lecture des calendriers |
| Calendrier non lu | 1 quand aucune lecture n'a réussi depuis le délai d'alerte |
| Rafraîchir | Relit les calendriers immédiatement |

Ces commandes peuvent servir de déclencheur ou de condition dans vos scénarios.

## Surveillance du calendrier

Si un calendrier ne peut plus être lu, le dernier calendrier connu est conservé et le plugin continue de fonctionner avec. Au-delà du délai d'alerte (6 heures par défaut) :

- un message est ajouté au centre de messages de Jeedom ;
- les actions de la liste « Si le calendrier n'est plus lu » sont lancées, une seule fois ;
- la commande « Calendrier non lu » passe à 1 et la tuile l'indique.

La page Analyse → Santé de Jeedom affiche aussi l'état de lecture de chaque logement.

## Comportement dans les cas particuliers

- **Première synchronisation pendant un séjour** : rien n'est lancé pour ce séjour, sauf ses actions de départ le moment venu.
- **Réservation de dernière minute** : si l'heure de préparation ou d'arrivée est déjà passée quand la réservation apparaît, les actions correspondantes sont lancées aussitôt.
- **Réservation annulée ou repoussée après la préparation** : les actions de départ sont lancées. Une réservation qui disparaît du calendrier doit être absente de deux lectures de suite avant d'être considérée comme annulée.
- **Séjour commencé qui disparaît du calendrier** : il reste en cours jusqu'à l'heure de départ connue. Certains sites retirent en effet la réservation le matin du départ.
- **Séjour prolongé** : le départ suit la nouvelle date.
- **Jeedom arrêté au moment d'un départ** : les actions de départ sont lancées au redémarrage.
- **Précision** : l'état des séjours est réévalué chaque minute, une action peut donc partir avec une minute de décalage.

## Données personnelles

- Le plugin lit les calendriers directement depuis votre Jeedom. Il n'envoie aucune donnée à son auteur ni à un tiers.
- Il conserve dans Jeedom, pour chaque séjour : les dates, le titre de la réservation et, quand le calendrier les fournit, le code de réservation et les quatre derniers chiffres du téléphone du voyageur. Un séjour est oublié deux jours après le départ.
- Ces informations ne sortent de Jeedom que par les actions que vous configurez vous-même, par exemple une notification qui utilise `#code#` ou `#tel4#`.
- Les adresses iCal sont enregistrées dans la configuration du logement, donc aussi dans vos sauvegardes Jeedom. Elles donnent accès à vos réservations : ne les partagez pas, et régénérez-les sur le site de réservation en cas de doute.
- Le plugin n'écrit que dans son propre dossier et dans son journal.

## Configuration du plugin

Plugins → Gestion des plugins → Location saisonnière :

- **Lecture des calendriers toutes les** : 30 minutes par défaut, 5 au minimum.
- **Alerter si un calendrier n'est plus lu depuis** : 6 heures par défaut, 0 pour désactiver.
- **Mode développeur** : affiche dans l'onglet Séjours un outil qui crée un faux séjour de quelques minutes (`demo.ics`), pour observer les déclenchements.

## Compatibilité

Jeedom 4.4 ou plus récent. Le plugin n'a ni dépendance ni démon.

## Limites connues

- Booking exporte toutes ses indisponibilités avec le même titre : un jour bloqué à la main sur Booking est vu comme un séjour.
- Le plugin ne gère pas les codes d'accès des serrures.
