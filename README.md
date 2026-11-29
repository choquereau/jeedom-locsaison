# Location saisonnière (plugin Jeedom)

Identifiant du plugin : `locsaison`.

Le plugin lit les calendriers iCal d'un logement (Airbnb, Booking...) et en déduit son état : libre, en préparation, occupé. Il lance vos actions Jeedom avant l'arrivée, à l'arrivée et au départ des voyageurs.

La documentation d'utilisation est dans [docs/fr_FR/index.md](docs/fr_FR/index.md).

## Tester sans le Market

### 1. Jeedom de test en Docker

Sur une machine avec Docker (le VPS par exemple) :

```bash
docker compose -f tests/docker-compose.yml up -d
docker logs -f jeedom-locsaison-test
```

La première installation prend quelques minutes : attendre la ligne `All init complete`.

L'image utilisée est `jeedom/jeedom:4.6-http-bookworm` : malgré son nom, c'est elle qui embarque MariaDB. L'image `latest` n'en contient pas et s'arrête sur « Jeedom not configure, no common.config.php found ».

Jeedom n'écoute que sur `127.0.0.1:40080`, car le compte initial est `admin` / `admin`. Pour y accéder depuis votre poste :

```bash
ssh -L 40080:127.0.0.1:40080 ubuntu@votre-serveur
```

puis ouvrir <http://localhost:40080> et changer le mot de passe.

### 2. Copier le plugin dans le conteneur

```bash
./tests/deploy.sh
```

À relancer après chaque modification du code. Le script copie le dépôt dans `/var/www/html/plugins/locsaison` et donne les fichiers à `www-data`. Le dépôt n'est volontairement pas monté dans le conteneur : le script d'installation de Jeedom efface des fichiers sous `/var/www/html`.

### 3. Activer et essayer

1. Plugins → Gestion des plugins → Location saisonnière → Activer, et cocher « Mode développeur » dans sa configuration.
2. Plugins → Organisation → Location saisonnière → Ajouter un logement.
3. Onglet Séjours : « Générer demo.ics » (arrivée dans 10 min par exemple).
4. Onglet Logement : saisir `demo.ics` dans « Adresses iCal », puis « Tester les liens ».
5. Onglet Actions : ajouter une action par liste (une notification, ou le mot-clé `message`), puis « Tester ces actions ».
6. Sauvegarder. La préparation part aussitôt, l'arrivée et le départ suivent aux heures affichées dans l'onglet Séjours.

Les messages du plugin sont dans Analyse → Logs → `locsaison` (passer le niveau de log du plugin à Info ou Debug).

### 4. Tests automatiques

```bash
docker exec -u www-data jeedom-locsaison-test php /var/www/html/plugins/locsaison/tests/run.php
docker exec -u www-data jeedom-locsaison-test php /var/www/html/plugins/locsaison/tests/integration.php
```

- `run.php` vérifie la lecture iCal et la logique des séjours, sans Jeedom (il tourne aussi en local : `php tests/run.php`).
- `integration.php` crée un logement temporaire dans Jeedom, vérifie les commandes, les déclenchements, le test des liens et des actions, la tuile et l'alerte de calendrier non lu, puis le supprime. Il dure environ deux minutes.

## Installer sur une box (Luna...)

1. Faire une sauvegarde Jeedom.
2. Réglages → Système → Configuration → Mises à jour/Market : activer la source GitHub.
3. Plugins → Gestion des plugins → Plugins (ajout depuis une autre source) → GitHub :
   - ID logique du plugin : `locsaison`
   - Propriétaire du dépôt : `choquereau`
   - Nom du dépôt : `jeedom-locsaison`
   - Token : votre jeton d'accès GitHub (le dépôt est privé)
   - Branche/Version : `main`
4. Activer le plugin.

Autre possibilité : source « Fichier » avec une archive nommée `locsaison.zip` qui contient `plugin_info` à sa racine.

## Organisation du code

| Fichier | Rôle |
|---|---|
| `core/class/locsaisonIcal.class.php` | Lecture d'un fichier iCal |
| `core/class/locsaisonEngine.class.php` | Séjours, phases et événements à déclencher (sans dépendance à Jeedom) |
| `core/class/locsaison.class.php` | Équipement Jeedom : synchronisation, commandes, exécution des actions |
| `core/ajax/locsaison.ajax.php` | Appels de la page du plugin |
| `core/template/` | Tuile du dashboard et de la version mobile |
| `desktop/` | Page de configuration |
| `tests/` | Tests et environnement Docker |
