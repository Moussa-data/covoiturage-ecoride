<?php
/**
 * asset('/assets/css/style.css') → '/assets/css/style.css?v=1763736491'
 * Le numéro = date de modification du fichier. Dès qu'on envoie une nouvelle
 * version, le lien change et les navigateurs retéléchargent le fichier
 * (sinon ils gardent l'ancien en cache pendant 30 jours).
 */
if (!function_exists('asset')) {
  function asset(string $chemin): string
  {
    $fichier = dirname(__DIR__) . $chemin;
    return $chemin . (is_file($fichier) ? '?v=' . filemtime($fichier) : '');
  }
}

/**
 * partials/header.php
 *
 * En-tête partagé. On peut passer ces variables AVANT l'include :
 *   - $pageTitle  : le titre de l'onglet du navigateur
 *   - $activePage : la page active dans la nav (mise en surbrillance)
 *
 * Le header charge init.php pour s'assurer que la session est démarrée
 * et qu'on a accès à currentUser() pour personnaliser la nav.
 */

require_once __DIR__ . '/../lib/init.php';
noterVisite();

$pageTitle  = $pageTitle  ?? 'EcoRide — Covoiturage écologique';
$activePage = $activePage ?? 'accueil';
$user       = currentUser(); // null si pas connecté
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <?php
    // Adresse "officielle" de la page (sans paramètres parasites), pour Google
    // et pour les aperçus de partage. Seul trajet.php garde son ?id=.
    $siteUrl   = 'https://moussa.alwaysdata.net';
    $chemin    = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
    $canonical = $siteUrl . $chemin;
    if ($chemin === '/trajet.php' && isset($_GET['id'])) {
      $canonical .= '?id=' . (int) $_GET['id'];
    }
    $metaDescription = $metaDescription ?? 'EcoRide : covoiturage au quotidien en Île-de-France et pour vos longs trajets. Partagez les frais et réduisez vos émissions de CO₂.';
  ?>
  <title><?= htmlspecialchars($pageTitle) ?></title>
  <meta name="description" content="<?= htmlspecialchars($metaDescription) ?>" />
  <link rel="canonical" href="<?= htmlspecialchars($canonical) ?>" />

  <!-- Favicon SVG inline (menthe, cohérent avec le logo) -->
  <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'><path d='M12 2C9 5 6 8 6 12a6 6 0 0 0 12 0c0-4-3-7-6-10z' fill='%232DD4A7'/></svg>" />

  <!-- Open Graph (aperçu lors du partage sur WhatsApp, LinkedIn, Slack…) -->
  <meta property="og:site_name" content="EcoRide" />
  <meta property="og:title" content="<?= htmlspecialchars($pageTitle) ?>" />
  <meta property="og:description" content="<?= htmlspecialchars($metaDescription) ?>" />
  <meta property="og:type" content="website" />
  <meta property="og:url" content="<?= htmlspecialchars($canonical) ?>" />
  <meta property="og:image" content="<?= $siteUrl ?>/assets/img/og-ecoride.png" />
  <meta property="og:image:width" content="1200" />
  <meta property="og:image:height" content="630" />
  <meta property="og:locale" content="fr_FR" />

  <!-- Twitter / X -->
  <meta name="twitter:card" content="summary_large_image" />
  <meta name="twitter:title" content="<?= htmlspecialchars($pageTitle) ?>" />
  <meta name="twitter:description" content="<?= htmlspecialchars($metaDescription) ?>" />
  <meta name="twitter:image" content="<?= $siteUrl ?>/assets/img/og-ecoride.png" />

  <!-- Données structurées : aident Google à comprendre ce qu'est le site -->
  <script type="application/ld+json">
  {
    "@context": "https://schema.org",
    "@type": "WebSite",
    "name": "EcoRide",
    "url": "https://moussa.alwaysdata.net/",
    "inLanguage": "fr-FR",
    "description": "Covoiturage au quotidien en Île-de-France et pour les longs trajets.",
    "potentialAction": {
      "@type": "SearchAction",
      "target": "https://moussa.alwaysdata.net/?arrivee={search_term_string}",
      "query-input": "required name=search_term_string"
    }
  }
  </script>

  <!-- Police Archivo hébergée sur le site (aucun appel à Google : meilleur pour le RGPD) -->
  <link rel="preload" href="/assets/fonts/archivo-variable.woff2" as="font" type="font/woff2" crossorigin />

  <link rel="stylesheet" href="<?= asset('/assets/css/style.css') ?>" />
</head>
<body>

  <?php if (DEMO_MODE): ?>
    <!-- Bandeau de démonstration : visible sur toutes les pages -->
    <div class="demo-banner" role="note">
      <div class="container">
        <strong>Démonstration.</strong>
        Conducteurs, trajets et prix sont fictifs. Aucune réservation, aucun compte, aucun e-mail.
        <a href="/demo.php?quitter=1" rel="nofollow">Quitter la démo</a>
        <?php if (!empty($_SESSION['demo_message'])): ?>
          <span class="demo-message" role="status"><?= htmlspecialchars($_SESSION['demo_message']) ?></span>
          <?php unset($_SESSION['demo_message']); ?>
        <?php endif; ?>
      </div>
    </div>
  <?php elseif (BETA_MODE): ?>
    <!-- Bandeau de la phase de test entre amis -->
    <div class="demo-banner beta-banner" role="note">
      <div class="container">
        <strong>Version bêta.</strong>
        EcoRide est en test entre proches : la participation se règle directement au conducteur.
        <a href="/signaler.php?page=<?= urlencode($_SERVER['REQUEST_URI'] ?? '/') ?>">Signaler un problème</a>
        · <a href="/demo.php" rel="nofollow">Essayer la démo</a>
        · <a href="/demande-demo.php">Demander une démo</a>
      </div>
    </div>
  <?php endif; ?>

  <header class="site-header">
    <div class="container header-inner">

      <a href="/" class="logo" aria-label="Accueil EcoRide">
        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <path d="M12 2C9 5 6 8 6 12a6 6 0 0 0 12 0c0-4-3-7-6-10z" fill="currentColor"/>
        </svg>
        <span>EcoRide</span>
      </a>

      <!-- Bouton menu burger (visible uniquement sur mobile) -->
      <button type="button" class="burger" id="burgerBtn" aria-label="Ouvrir le menu" aria-expanded="false">
        <span></span><span></span><span></span>
      </button>

      <?php $estConducteur = $user !== null && !empty($user['est_conducteur']); ?>

      <!--
        Navigation principale (visible par tous) :
        - Accueil
        - Rechercher (= page d'accueil aussi)
        - Publier (uniquement si conducteur)
        - À propos
        Tout ce qui est "Mon compte" est regroupé dans le dropdown à droite.
      -->
      <nav class="main-nav" aria-label="Navigation principale">
        <ul>
          <li><a href="/" class="<?= $activePage === 'accueil' ? 'active' : '' ?>">Accueil</a></li>
          <?php if ($estConducteur): ?>
            <li><a href="/publier.php" class="<?= $activePage === 'publier' ? 'active' : '' ?>">Publier un trajet</a></li>
          <?php endif; ?>
          <li><a href="/comment-ca-marche.php" class="<?= $activePage === 'comment' ? 'active' : '' ?>">Comment ça marche</a></li>
          <li><a href="/a-propos.php" class="<?= $activePage === 'a-propos' ? 'active' : '' ?>">À propos</a></li>
        </ul>
      </nav>

      <div class="auth-buttons">
        <?php if ($user !== null): ?>
          <?php $unread = getUnreadCount($user['id']); ?>

          <!--
            Menu utilisateur déroulant.
            Le pattern : un <details>/<summary> en CSS pur (pas besoin de JS),
            qui s'ouvre au clic et affiche les liens du compte.
          -->
          <details class="user-menu">
            <summary class="user-menu-trigger" aria-haspopup="menu">
              <span class="user-avatar"><?= strtoupper(mb_substr($user['nom'], 0, 1)) ?></span>
              <span class="user-name"><?= htmlspecialchars($user['nom']) ?></span>
              <?php if ($unread > 0): ?>
                <span class="nav-badge"><?= $unread ?></span>
              <?php endif; ?>
              <svg class="user-menu-chevron" width="12" height="12" viewBox="0 0 12 12" aria-hidden="true">
                <path d="M3 4.5l3 3 3-3" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
              </svg>
            </summary>

            <div class="user-menu-dropdown" role="menu">
              <div class="user-menu-header">
                <strong><?= htmlspecialchars($user['nom']) ?></strong>
                <span><?= htmlspecialchars($user['email']) ?></span>
              </div>

              <ul class="user-menu-list">
                <?php if ($estConducteur): ?>
                  <li><a href="/mes-trajets.php" class="<?= $activePage === 'mes-trajets' ? 'active' : '' ?>">🚗 Mes trajets</a></li>
                <?php endif; ?>
                <li><a href="/mes-reservations.php" class="<?= $activePage === 'mes-reservations' ? 'active' : '' ?>">🎟️ Mes réservations</a></li>
                <li>
                  <a href="/messagerie.php" class="<?= $activePage === 'messagerie' ? 'active' : '' ?>">
                    💬 Messagerie
                    <?php if ($unread > 0): ?><span class="nav-badge"><?= $unread ?></span><?php endif; ?>
                  </a>
                </li>
                <li><a href="/profil.php" class="<?= $activePage === 'profil' ? 'active' : '' ?>">⚙️ Profil</a></li>
                <?php if (!empty($user['est_admin'])): ?>
                  <li><a href="/admin.php" class="nav-admin <?= $activePage === 'admin' ? 'active' : '' ?>">👑 Admin</a></li>
                <?php endif; ?>
                <?php if (!$estConducteur): ?>
                  <li><a href="/devenir-conducteur.php" class="user-menu-cta">🚗 Devenir conducteur</a></li>
                <?php endif; ?>
              </ul>

              <div class="user-menu-footer">
                <form method="POST" action="/deconnexion.php" class="inline-form" style="width:100%;">
                  <?= csrfField() ?>
                  <button type="submit" class="user-menu-logout">Déconnexion</button>
                </form>
              </div>
            </div>
          </details>
        <?php else: ?>
          <a href="/connexion.php" class="btn btn-ghost">Se connecter</a>
          <a href="/inscription.php" class="btn btn-primary">S'inscrire</a>
        <?php endif; ?>
      </div>
    </div>
  </header>
