<?php
/**
 * inscription.php — Création d'un compte
 */
require_once __DIR__ . '/lib/init.php';

// Si déjà connecté, pas la peine d'afficher l'inscription
if (isLoggedIn()) {
  header('Location: /');
  exit;
}

// Le code peut arriver par le lien d'invitation : /inscription.php?code=ECO-XXXX-XXXX
$valeurs = ['nom' => '', 'email' => '', 'code' => normaliserCodeInvitation((string) ($_GET['code'] ?? ''))];
$erreurs = [];

// Protection CSRF : un envoi sans jeton valide (page restée ouverte trop
// longtemps, ou formulaire envoyé depuis un autre site) n'est pas traité.
$pageExpiree = $_SERVER['REQUEST_METHOD'] === 'POST' && !csrfVerify($_POST['csrf_token'] ?? null);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$pageExpiree) {
  $valeurs['nom']   = trim($_POST['nom']   ?? '');
  $valeurs['email'] = trim($_POST['email'] ?? '');
  $valeurs['code']  = normaliserCodeInvitation((string) ($_POST['code'] ?? ''));
  $motDePasse       = $_POST['mot_de_passe'] ?? '';
  $confirmation     = $_POST['confirmation'] ?? '';

  $cguAcceptees     = isset($_POST['cgu']);

  // Acceptation des CGU obligatoire, vérifiée côté serveur (la case
  // "required" du formulaire peut être contournée). On vérifie AVANT
  // registerUser(), sinon le compte serait créé quand même.
  // Pendant la bêta, l'inscription se fait uniquement avec un code d'invitation
  $invitation = null;
  if (BETA_MODE) {
    $verif = verifierCodeInvitation($valeurs['code']);
    if ($verif['ok']) {
      $invitation = $verif['invitation'];
    }
  }

  if (BETA_MODE && $invitation === null) {
    $resultat = ['ok' => false, 'errors' => ['code' => $verif['error']]];
  } elseif (!$cguAcceptees) {
    $resultat = ['ok' => false, 'errors' => ['cgu' => 'Vous devez accepter les conditions d\'utilisation.']];
  } else {
    $resultat = registerUser($valeurs['nom'], $valeurs['email'], $motDePasse, $confirmation);
    // Le code est consommé seulement si le compte a bien été créé. Si quelqu'un
    // a utilisé la dernière place entre-temps, on annule l'inscription.
    if ($resultat['ok'] && $invitation !== null
        && !utiliserInvitation((int) $invitation['id'], (int) $resultat['user']['id'])) {
      supprimerUtilisateurEtDonnees((int) $resultat['user']['id']);
      $resultat = ['ok' => false, 'errors' => ['code' => 'Ce code vient d\'atteindre son nombre maximum d\'utilisations.']];
    }
  }

  if ($resultat['ok']) {
    // Inscription réussie → on connecte directement
    loginUser($valeurs['email'], $motDePasse);
    // E-mail de bienvenue avec le lien de vérification (badge « E-mail vérifié »)
    if (!empty($resultat['user']['id'])) {
      envoyerVerificationEmail((int) $resultat['user']['id']);
    }

    // Redirection : page demandée si on a sauvegardé une URL, sinon accueil
    $redirect = $_SESSION['redirect_after_login'] ?? '/';
    unset($_SESSION['redirect_after_login']);
    header('Location: ' . $redirect);
    exit;
  } else {
    $erreurs = $resultat['errors'];
  }
}

$pageTitle  = 'Inscription — EcoRide';
$activePage = '';
include __DIR__ . '/partials/header.php';
?>

<main class="container auth-page">
  <div class="auth-card">
    <h1>Créer votre compte EcoRide</h1>
    <p class="auth-subtitle">Rejoignez la communauté du covoiturage écologique 🌱</p>

    <?php if (!empty($erreurs)): ?>
      <div class="form-banner form-banner-error">
        ⚠️ Le formulaire contient des erreurs.
      </div>
    <?php endif; ?>

    <?php if (!empty($pageExpiree)): ?>
      <div class="form-banner form-banner-error" role="alert">
        ⚠️ La page a expiré. Vérifiez vos informations puis envoyez de nouveau.
      </div>
    <?php endif; ?>

    <form method="POST" action="" class="auth-form" novalidate>
      <?= csrfField() ?>

      <?php if (BETA_MODE): ?>
        <div class="form-field <?= isset($erreurs['code']) ? 'has-error' : '' ?>">
          <label for="code">Code d'invitation</label>
          <input type="text" id="code" name="code" required autocomplete="off" autocapitalize="characters"
                 value="<?= htmlspecialchars($valeurs['code']) ?>" placeholder="ECO-XXXX-XXXX" class="champ-code" />
          <?php if (isset($erreurs['code'])): ?>
            <span class="error-msg"><?= htmlspecialchars($erreurs['code']) ?></span>
          <?php else: ?>
            <span class="field-hint">EcoRide est en phase de test : l'inscription se fait sur invitation.</span>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <div class="form-field <?= isset($erreurs['nom']) ? 'has-error' : '' ?>">
        <label for="nom">Nom (ou prénom + initiale)</label>
        <input type="text" id="nom" name="nom" required value="<?= htmlspecialchars($valeurs['nom']) ?>" placeholder="Moussa W." />
        <?php if (isset($erreurs['nom'])): ?>
          <span class="error-msg"><?= htmlspecialchars($erreurs['nom']) ?></span>
        <?php endif; ?>
      </div>

      <div class="form-field <?= isset($erreurs['email']) ? 'has-error' : '' ?>">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" required value="<?= htmlspecialchars($valeurs['email']) ?>" placeholder="vous@email.com" />
        <?php if (isset($erreurs['email'])): ?>
          <span class="error-msg"><?= htmlspecialchars($erreurs['email']) ?></span>
        <?php endif; ?>
      </div>

      <div class="form-field <?= isset($erreurs['mot_de_passe']) ? 'has-error' : '' ?>">
        <label for="mot_de_passe">Mot de passe</label>
        <input type="password" id="mot_de_passe" name="mot_de_passe" required minlength="8" placeholder="8 caractères minimum" />
        <?php if (isset($erreurs['mot_de_passe'])): ?>
          <span class="error-msg"><?= htmlspecialchars($erreurs['mot_de_passe']) ?></span>
        <?php endif; ?>
      </div>

      <div class="form-field <?= isset($erreurs['confirmation']) ? 'has-error' : '' ?>">
        <label for="confirmation">Confirmez votre mot de passe</label>
        <input type="password" id="confirmation" name="confirmation" required />
        <?php if (isset($erreurs['confirmation'])): ?>
          <span class="error-msg"><?= htmlspecialchars($erreurs['confirmation']) ?></span>
        <?php endif; ?>
      </div>

      <div class="form-field <?= isset($erreurs['cgu']) ? 'has-error' : '' ?>">
        <label class="check check-cgu">
          <input type="checkbox" name="cgu" value="1" required />
          <span>J'ai lu et j'accepte les <a href="/cgu.php" target="_blank">conditions d'utilisation</a>.</span>
        </label>
        <?php if (isset($erreurs['cgu'])): ?>
          <span class="error-msg"><?= htmlspecialchars($erreurs['cgu']) ?></span>
        <?php endif; ?>
      </div>

      <button type="submit" class="btn btn-primary btn-auth">Créer mon compte</button>

      <p class="rgpd-note">
        Votre nom et votre e-mail servent uniquement à gérer votre compte. Votre e-mail n'est jamais
        affiché aux autres utilisateurs. Vous pouvez modifier ou supprimer vos données à tout moment :
        <a href="/confidentialite.php">en savoir plus</a>.
      </p>
    </form>

    <p class="auth-switch">
      Déjà un compte ? <a href="/connexion.php">Connectez-vous</a>
    </p>
  </div>
</main>

<?php include __DIR__ . '/partials/footer.php'; ?>
