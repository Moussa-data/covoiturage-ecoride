<?php
/**
 * lib/init.php — Initialisation centralisée
 *
 * À inclure tout en haut de chaque page PHP :
 *   require_once __DIR__ . '/lib/init.php';
 *
 * Pourquoi ce fichier ?
 *  - session_start() doit être appelée AVANT toute sortie HTML
 *  - on charge les libs partagées une seule fois (require_once)
 *  - on configure dev vs prod (display_errors, etc.)
 */


// =============================================================
// Détection environnement : DEV (local) vs PROD (en ligne)
// =============================================================
// On regarde le nom d'hôte. En local, c'est "ecoride.test" (Herd).
// En prod, c'est "*.alwaysdata.net" ou un vrai domaine.
$host = $_SERVER['HTTP_HOST'] ?? '';
$nomLocal = str_ends_with($host, '.test')
         || str_starts_with($host, 'localhost')
         || str_starts_with($host, '127.0.0.1');
// SÉCURITÉ : le nom d'hôte est envoyé par le visiteur, il peut donc mentir
// (« Host: localhost »). On ne se considère en local que si, EN PLUS, la
// requête vient vraiment de cette machine. Sinon un inconnu pourrait activer
// le mode local en ligne (erreurs affichées, lien de réinitialisation visible).
$depuisCetteMachine = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
                   || PHP_SAPI === 'cli';
$isProd = !($nomLocal && $depuisCetteMachine);
define('IS_PROD', $isProd);

// Adresse officielle du site en ligne. Les liens envoyés par e-mail
// (réinitialisation, vérification) sont construits avec elle, jamais avec
// le nom d'hôte reçu dans la requête.
const URL_SITE_PROD = 'https://moussa.alwaysdata.net';

/** Adresse de base du site : fixe en ligne, celle du navigateur en local. */
function urlSite(): string
{
  if (IS_PROD) {
    return URL_SITE_PROD;
  }
  return 'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}


// =============================================================
// Mode du site
// =============================================================
// BETA_MODE  true  → test entre amis : réservations actives, inscription sur
//                    code d'invitation, AUCUNE commission, le passager paie
//                    le conducteur en direct (rien ne transite par le site).
//            false → lancement public (paiement en ligne et commission,
//                    à mettre en place avant de passer ce cap).
// DEMO_MODE  n'est plus un réglage global : c'est le choix d'un visiteur
//            (lien « Essayer la démo »), mémorisé dans SA session. Il est
//            défini plus bas, juste après le démarrage de la session.
define('BETA_MODE', true);

// Adresse qui reçoit les signalements des testeurs
define('EMAIL_ADMIN', 'm.wanecamara@gmail.com');


// =============================================================
// Configuration des erreurs PHP
// =============================================================
if (IS_PROD) {
  // En PROD : on cache les erreurs aux visiteurs (sécurité)
  // mais on les LOGGE dans un fichier pour pouvoir debugger.
  ini_set('display_errors', '0');
  ini_set('log_errors', '1');
  ini_set('error_log', __DIR__ . '/../data/php-errors.log');
  error_reporting(E_ALL);
} else {
  // En DEV : on AFFICHE toutes les erreurs (visibles tout de suite)
  ini_set('display_errors', '1');
  error_reporting(E_ALL);
}


// =============================================================
// Cookie de session sécurisé en prod
// =============================================================
// secure=true → cookie envoyé UNIQUEMENT en HTTPS
// httponly=true → cookie inaccessible en JS (anti-XSS)
// samesite=Lax → protection contre certaines attaques CSRF
if (session_status() === PHP_SESSION_NONE) {
  session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'domain'   => '',
    'secure'   => IS_PROD,    // forcer HTTPS uniquement en prod
    'httponly' => true,
    'samesite' => 'Lax',
  ]);
  session_start();
}

// =============================================================
// Mode démonstration (par visiteur)
// =============================================================
// true  → ce visiteur regarde la démo : base de données SÉPARÉE et fictive
//         (data/demo.sqlite), en lecture seule, aucun e-mail, aucun compte.
// false → site normal (bêta), avec la vraie base.
// Les deux ne se mélangent jamais : voir lib/demo.php.
define('DEMO_MODE', !empty($_SESSION['mode_demo']));

// =============================================================
// Autoloader PSR-4 simple pour les classes du namespace EcoRide\
// =============================================================
// Quand on écrit `new EcoRide\Models\User(...)`, PHP cherche le fichier
// correspondant. Le standard PSR-4 dit : remplacer "\" par "/" et ajouter ".php".
// Donc EcoRide\Models\User → src/Models/User.php
//
// On évite Composer pour ne pas avoir de dépendance externe — un autoloader
// maison de 8 lignes suffit pour notre cas. Quand le projet grossira on
// passera à Composer (la commande "composer init" prend 2 minutes).
spl_autoload_register(function (string $class) {
  $prefix = 'EcoRide\\';
  if (strncmp($prefix, $class, strlen($prefix)) !== 0) {
    return; // pas notre namespace, on laisse les autres autoloaders gérer
  }
  $relative = substr($class, strlen($prefix));
  $file = __DIR__ . '/../src/' . str_replace('\\', '/', $relative) . '.php';
  if (file_exists($file)) {
    require $file;
  }
});


// Charge nos libs
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/trajets.php';
require_once __DIR__ . '/reservations.php';
require_once __DIR__ . '/avis.php';
require_once __DIR__ . '/messages.php';
require_once __DIR__ . '/admin.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/securite.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/profils.php';
require_once __DIR__ . '/beta.php';
require_once __DIR__ . '/demo.php';

// En démonstration : aucune écriture, aucune page de compte.
demoGarde();
