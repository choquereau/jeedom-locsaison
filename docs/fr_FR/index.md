# Location saisonnière

Ce plugin pilote un logement loué en courte durée à partir de ses calendriers de réservation. Il ne dépend d'aucun matériel : il lit les calendriers iCal fournis par Airbnb, Booking ou tout autre site, et met ces informations à disposition de Jeedom.

## Créer un logement

Plugins → Organisation → Location saisonnière → Ajouter.

### Calendriers

- **Adresses iCal** : une adresse par ligne. Sur Airbnb, le lien se trouve dans le calendrier de l'annonce, rubrique de synchronisation des calendriers, « Exporter le calendrier ». Vous pouvez indiquer plusieurs sites pour un même logement : deux réservations aux mêmes dates ne sont comptées qu'une fois.
- **Libellés à ignorer** : les événements dont le titre contient l'un de ces textes ne sont pas des séjours. Par défaut `Airbnb (Not available)`, qui correspond aux jours bloqués sur Airbnb. Séparez plusieurs textes par un point-virgule.

### Horaires

Les calendriers ne donnent que des dates. Le plugin applique donc :

- l'**heure d'arrivée** au premier jour du séjour (15:00 par défaut) ;
- l'**heure de départ** au dernier jour (11:00 par défaut) ;
- la **préparation avant l'arrivée**, en heures (3 par défaut) : moment où les actions de préparation sont lancées. Si un autre séjour se termine entre-temps, la préparation attend son départ.

## Actions

Trois listes d'actions, dans l'onglet Actions :

| Moment | Exemple d'usage |
|---|---|
| Avant l'arrivée | Remettre le chauffage en confort, allumer le chauffe-eau |
| À l'arrivée | Allumer une lumière d'accueil, prévenir par notification |
| Au départ | Passer le chauffage en éco, prévenir la personne chargée du ménage |

Chaque action est une commande Jeedom ou un mot-clé (scénario, message, variable...).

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

Chaque série d'actions n'est lancée qu'une fois par séjour.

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
| Dernière synchronisation, Synchronisation OK | État de la lecture des calendriers |
| Rafraîchir | Relit les calendriers immédiatement |

Ces commandes peuvent servir de déclencheur ou de condition dans vos scénarios.

## Onglet Séjours

Il liste les séjours connus avec leurs heures de préparation, d'arrivée et de départ, et permet de relancer une synchronisation.

Le bloc « Calendrier de démonstration » crée un faux séjour de quelques minutes dans le fichier `demo.ics`. Saisissez `demo.ics` à la place d'une adresse iCal pour vérifier vos actions sans attendre une vraie réservation.

## Comportement dans les cas particuliers

- **Calendrier injoignable** : le dernier calendrier lu est conservé, la commande « Synchronisation OK » passe à 0 et un avertissement est écrit dans le log.
- **Première synchronisation pendant un séjour** : rien n'est lancé pour ce séjour, sauf ses actions de départ le moment venu.
- **Réservation de dernière minute** : si l'heure de préparation ou d'arrivée est déjà passée quand la réservation apparaît, les actions correspondantes sont lancées aussitôt.
- **Réservation annulée ou repoussée après la préparation** : les actions de départ sont lancées. Une réservation qui disparaît du calendrier doit être absente de deux synchronisations de suite avant d'être considérée comme annulée.
- **Séjour commencé qui disparaît du calendrier** : il reste en cours jusqu'à l'heure de départ connue. Certains sites retirent en effet la réservation le matin du départ.
- **Séjour prolongé** : le départ suit la nouvelle date.
- **Jeedom arrêté au moment d'un départ** : les actions de départ sont lancées au redémarrage.

## Configuration du plugin

Plugins → Gestion des plugins → Location saisonnière : l'intervalle de synchronisation des calendriers (30 minutes par défaut, 5 au minimum). L'état des séjours est réévalué chaque minute, sans accès réseau.

## Limites connues

- Booking exporte toutes ses indisponibilités avec le même titre : un jour bloqué à la main sur Booking est vu comme un séjour.
- Le plugin ne gère pas les codes d'accès des serrures.
