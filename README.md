# EcoRide — Covoiturage

> Plateforme fullstack de covoiturage : trajets du quotidien en Île-de-France
> (domicile-travail, gare, aéroport) et longs trajets entre villes.
> Entièrement codée à la main en PHP / SQLite, sans framework.

🔗 **En ligne** : [https://moussa.alwaysdata.net](https://moussa.alwaysdata.net)

**Statut : bêta.** Le site est en test entre proches, sur code d'invitation : pas de
commission, le passager règle le conducteur directement. Tant que les testeurs n'ont
rien publié, la liste des trajets réels est vide ; le lien **« Essayer la démo »** du
bandeau montre le site rempli de trajets fictifs.

![Page d'accueil d'EcoRide](docs/capture-accueil.jpg)

![PHP](https://img.shields.io/badge/PHP-8.2+-777BB4?logo=php&logoColor=white)
![SQLite](https://img.shields.io/badge/SQLite-3-003B57?logo=sqlite&logoColor=white)
![Apache](https://img.shields.io/badge/Apache-2.4-D22128?logo=apache&logoColor=white)
![HTTPS](https://img.shields.io/badge/HTTPS-Let's%20Encrypt-3C8C7C)

---

## ✨ Fonctionnalités

- 🔍 **Recherche server-side** (URL partageable type `?depart=Paris&arrivee=Lyon&date=...`)
- 🚗 **CRUD complet** sur les trajets (publier, modifier, supprimer)
- 🎟️ **Réservations** avec transactions SQL atomiques (gestion des places dispo + condition de course)
- 💬 **Messagerie** entre passagers et conducteurs avec badge de notifications non lues
- ⭐ **Système d'avis** (note 1-5 + commentaire) après les trajets passés, avec calcul de note moyenne via `AVG()`
- 👥 **3 rôles utilisateurs** (passager / conducteur / admin) avec promotion explicite
- 👑 **Dashboard admin** avec stats agrégées (`COUNT`, `SUM`, `AVG`) et modération
- 📊 **Stats publiques** sur l'accueil avec **seuil intelligent** (preuve sociale chiffrée si plateforme mature, message qualitatif sinon)
- 📱 **Responsive complet** avec menu burger mobile
- 🗺️ **Trajets courts et longs** : prix au centime, suggestions de villes d'Île-de-France et des grandes villes, CO₂ estimé selon la durée et le véhicule
- 🔍 **Recherche complète** : nombre de passagers, aller-retour, inversion départ/arrivée
- ↻ **Trajets réguliers** : publier en une fois un trajet répété (jours choisis, jusqu'à 8 semaines)
- ✋ **Réservation sur demande** : le conducteur accepte ou refuse chaque passager, prévenu par e-mail ; réservation de plusieurs places
- 🪪 **Profils publics** : présentation, badge « E-mail vérifié », avis, trajets à venir (sans jamais afficher l'e-mail)
- 🧮 **Calculateur d'économies** sur l'accueil et **trajets populaires**
- 🔑 **Mot de passe oublié** par e-mail (jeton aléatoire haché, valable 1 h, usage unique) et **limite de 5 tentatives** de connexion
- ✉️ **Envoi d'e-mails par SMTP** avec page admin de diagnostic
- 💶 **Frais de service** de 15 % (minimum 0,30 €) affichés avant la réservation
- 🧪 **Mode démonstration isolé** : chaque visiteur peut l'ouvrir sans compte ; base fictive séparée et en lecture seule, aucune réservation, aucun e-mail (voir plus bas)
- ⚖️ **Pages légales** : CGU, politique de confidentialité RGPD, mentions légales, consentement à l'inscription
- 🔎 **SEO** : balise canonical, image Open Graph, données structurées, sitemap

![Liste des trajets](docs/capture-trajets.jpg)

## 🏗️ Architecture

```
EcoRide/
├── index.php, trajet.php, publier.php...    # Pages publiques + protégées
├── admin.php, debug.php                     # Pages admin
├── lib/
│   ├── init.php          # Bootstrap (sessions, env detection)
│   ├── db.php            # PDO + migrations idempotentes
│   ├── auth.php          # Auth + rôles (passager/conducteur/admin)
│   ├── trajets.php       # CRUD trajets + recherche
│   ├── reservations.php  # Réservations avec transactions SQL
│   ├── avis.php          # Système d'avis avec agrégats
│   ├── messages.php      # Messagerie avec CTE et JOIN
│   ├── admin.php         # Stats globales + actions admin
│   ├── csrf.php          # Protection CSRF (tokens + hash_equals)
│   ├── securite.php      # Limite de tentatives + réinitialisation du mot de passe
│   ├── mailer.php        # Client SMTP minimal (STARTTLS) + secours mail()
│   └── exemples.php      # Trajets d'exemple affichés quand aucun n'est publié
├── partials/
│   ├── header.php        # Header partagé (nav adaptative selon rôle)
│   └── footer.php        # Footer enrichi
├── api/
│   └── trajets.php       # Endpoint JSON
├── data/
│   ├── ecoride.sqlite    # BDD réelle (créée vide au 1er run, jamais dans le dépôt)
│   └── demo.sqlite       # BDD fictive de la démonstration (reconstruite chaque jour)
├── tests/                # Tests automatisés (ligne de commande uniquement)
└── assets/css/, assets/js/
```

## 🧪 Mode démonstration

Le lien « Essayer la démo » (`/demo.php`) fait passer **la session du visiteur** en démonstration.
Tant qu'il y reste :

- le site lit `data/demo.sqlite`, une base **séparée** qui ne contient que 8 conducteurs et
  16 trajets fictifs (Paris → Lyon, Île-de-France, Lille, Rouen…), tous étiquetés « Trajet fictif » ;
- cette base est ouverte en **lecture seule** (`PRAGMA query_only`) ;
- tout envoi de formulaire est refusé avant d'atteindre la base, les pages de compte sont fermées ;
- **aucun e-mail** ne part ;
- la vraie base n'est jamais ouverte : trajets fictifs et trajets réels ne peuvent pas se mélanger.

« Quitter la démo » revient au site normal ; un membre connecté retrouve son compte. Le code est dans `lib/demo.php`.

## 🔒 Sécurité

| Mesure | Implémentation |
|---|---|
| Mots de passe | `password_hash()` (bcrypt avec sel auto) + `password_verify()` |
| Sessions | `secure`, `httponly`, `samesite=Lax`, `session_regenerate_id` au login |
| Anti-injection SQL | Uniquement requêtes préparées PDO avec `:placeholders` |
| Anti-CSRF | Token aléatoire 64 hex en session, vérifié avec `hash_equals()` (anti-timing) |
| Defense in depth | Vérification user_id dans le `WHERE` SQL en plus du PHP |
| Atomicité | `beginTransaction()` / `commit()` / `rollBack()` sur les réservations |
| Listing dossiers | `Options -Indexes` dans `.htaccess` |
| Fichiers cachés | Bloqués via `<FilesMatch "^\.">` |
| BDD téléchargeable | Bloquée via `data/.htaccess` (`Require all denied`) |
| Logout | POST + CSRF (anti-déconnexion forcée par lien) |
| HTTPS | Let's Encrypt automatique (AlwaysData) |
| En-têtes HTTP | HSTS, Content-Security-Policy, X-Frame-Options, nosniff, Referrer-Policy |
| Force brute | Blocage 15 min après 5 échecs (e-mail ou IP hachée) |
| Réinitialisation | Jeton `random_bytes`, seul son hash SHA-256 est stocké, expiration 1 h |
| RGPD | Police auto-hébergée (aucun appel à Google), un seul cookie de session |
| Mode local | Activé seulement si la requête vient de la machine elle-même (un en-tête `Host: localhost` ne suffit pas) |
| Liens des e-mails | Construits avec l'adresse officielle du site, jamais avec le nom d'hôte reçu |
| Données | Aucun compte ni export dans le dépôt (`data/*.json` et `*.sqlite` ignorés) |
| Réservations simultanées | `UPDATE … WHERE places_dispo >= :places` dans la transaction, testé avec 8 demandes en parallèle |

Ces mesures réduisent les risques connus ; elles ne constituent pas un audit de sécurité externe.

## ✅ Tests

```bash
php tests/run.php                # 102 vérifications : inscription, connexion, réservations, messagerie, avis…
bash tests/http.sh               # 53 vérifications « comme un visiteur » : pages, CSRF, rôles, démonstration
node tests/calculateur.test.js   # calculateur d'économies sur des cas connus
```

Les tests utilisent une base **temporaire** (variable `ECORIDE_DB`) : la vraie base n'est jamais ouverte et aucun e-mail n'est envoyé.

## 🛠️ Stack technique

- **Backend** : PHP 8.2+ (procédural, pas de framework)
- **Base de données** : SQLite via PDO
- **Frontend** : HTML / CSS / JS vanilla (zéro framework, zéro npm)
- **Serveur web** : Apache 2.4 (avec `.htaccess` pour la config)
- **Hébergement** : AlwaysData (gratuit) avec HTTPS via Let's Encrypt
- **Dev local** : Laravel Herd

## 🚀 Installation locale

```bash
# 1. Cloner
git clone https://github.com/Moussa-data/covoiturage-ecoride.git
cd covoiturage-ecoride

# 2. Lancer le serveur PHP intégré
php -S localhost:8000

# 3. Ouvrir dans le navigateur
open http://localhost:8000
```

La BDD SQLite et le schéma sont créés **automatiquement** au premier accès (migrations idempotentes dans `lib/db.php`).
Elle démarre vide. Pour donner les droits d'administration au premier compte créé :

```bash
php -r '(new PDO("sqlite:data/ecoride.sqlite"))->exec("UPDATE users SET est_admin = 1 WHERE id = 1");'
```

## 🌐 Déploiement

Voir [DEPLOY.md](./DEPLOY.md) pour le guide pas-à-pas du déploiement sur AlwaysData (gratuit).

## 📚 Concepts SQL/PHP démontrés

- **Migrations idempotentes** : `ALTER TABLE ... ADD COLUMN` avec vérification préalable via `PRAGMA table_info()`
- **JOINs multiples** : `INNER JOIN users ON ... INNER JOIN trajets ON ...`
- **Sous-requêtes corrélées** : pour compter les réservations par trajet
- **CTE (`WITH ... AS`)** : pour structurer les requêtes complexes de la messagerie
- **Agrégats** : `COUNT(*)`, `AVG(note)`, `SUM(co2_economise_kg)`
- **Foreign keys + CASCADE** : `ON DELETE CASCADE` pour la cohérence
- **Contraintes** : `UNIQUE(user_id, trajet_id)`, `CHECK (note BETWEEN 1 AND 5)`
- **Transactions** : pour les réservations atomiques

## 🎯 Choix techniques

Le projet évite volontairement les frameworks (Symfony, Laravel), l'ORM et les outils de build,
pour maîtriser chaque brique : routage, sessions, SQL, sécurité, e-mails. Le code est commenté
pour être lisible et facile à reprendre.

## 📜 Licence

Code source visible à titre de portfolio. Tous droits réservés.

---

Conçu et développé par **[Moussa Wane Camara](https://moussa-wanecamara.netlify.app)**, développeur web fullstack freelance.
