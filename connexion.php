<?php
/**
 * connexion.php — Page de connexion
 */
require_once __DIR__ . '/lib/init.php';

if (isLoggedIn()) {
  header('Location: /');
  exit;
}

$valeurs = ['email' => ''];
$erreurGenerale = '';

// Protection CSRF : un envoi sans jeton valide (page restée ouverte trop
// longtemps, ou formulaire envoyé depuis un autre site) n'est pas traité.
$pageExpiree = $_SERVER['REQUEST_METHOD'] === 'POST' && !csrfVerify($_POST['csrf_token'] ?? null);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$pageExpiree) {
  $valeurs['email'] = trim($_POST['email'] ?? '');
  $motDePasse       = $_POST['mot_de_passe'] ?? '';

  if ($valeurs['email'] === '' || $motDePasse === '') {
    $erreurGenerale = 'Email et mot de passe requis.';
  } elseif (connexionBloquee($valeurs['email'])) {
    // Trop d'échecs récents : on ne vérifie même pas le mot de passe
    $erreurGenerale = 'Trop de tentatives de connexion. Réessayez dans ' . BLOCAGE_MINUTES . ' minutes, ou réinitialisez votre mot de passe.';
  } elseif (loginUser($valeurs['email'], $motDePasse)) {
    effacerEchecsConnexion($valeurs['email']);
    // Login réussi : on redirige vers la page initialement demandée si on en a une
    $redirect = $_SESSION['redirect_after_login'] ?? '/';
    unset($_SESSION['redirect_after_login']);
    // On ne redirige que vers une page de CE site : un chemin qui commence
    // par un seul « / » (« //autre-site.fr » enverrait le membre ailleurs).
    if (!is_string($redirect) || !preg_match('#^/(?![/\\\\])#', $redirect)) {
      $redirect = '/';
    }
    header('Location: ' . $redirect);
    exit;
  } else {
    // Message générique pour ne pas révéler si l'email existe ou pas (sécurité)
    enregistrerEchecConnexion($valeurs['email']);
    $erreurGenerale = 'Email ou mot de passe incorrect.';
  }
}

$pageTitle  = 'Connexion — EcoRide';
$activePage = '';
include __DIR__ . '/partials/header.php';
?>

<main class="container auth-page">
  <div class="auth-card">
    <h1>Connexion</h1>
    <p class="auth-subtitle">Bon retour parmi nous 👋</p>

    <?php if ($erreurGenerale !== ''): ?>
      <div class="form-banner form-banner-error">
        ⚠️ <?= htmlspecialchars($erreurGenerale) ?>
      </div>
    <?php endif; ?>

    <?php if (!empty($pageExpiree)): ?>
      <div class="form-banner form-banner-error" role="alert">
        ⚠️ La page a expiré. Vérifiez vos informations puis envoyez de nouveau.
      </div>
    <?php endif; ?>

    <form method="POST" action="" class="auth-form" novalidate>
      <?= csrfField() ?>

      <div class="form-field">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="<?= htmlspecialchars($valeurs['email']) ?>" placeholder="vous@email.com" autofocus />
      </div>

      <div class="form-field">
        <label for="mot_de_passe">Mot de passe</label>
        <input type="password" id="mot_de_passe" name="mot_de_passe" />
        <a href="/mot-de-passe-oublie.php" class="lien-mdp-oublie">Mot de passe oublié ?</a>
      </div>

      <button type="submit" class="btn btn-primary btn-auth">Se connecter</button>
    </form>

    <p class="auth-switch">
      Pas encore de compte ? <a href="/inscription.php">Inscrivez-vous</a>
    </p>
  </div>
</main>

<?php include __DIR__ . '/partials/footer.php'; ?>
