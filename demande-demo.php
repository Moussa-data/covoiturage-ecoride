<?php
/**
 * demande-demo.php — Demande de démonstration d'EcoRide
 *
 * Pour les écoles, entreprises et clients qui veulent voir le site en action.
 * Le visiteur remplit un court formulaire ; la demande part par e-mail
 * à l'administrateur. Rien n'est enregistré dans la base de données.
 *
 * Protections :
 *  - jeton CSRF (comme les autres formulaires du site)
 *  - champ piège invisible : un robot le remplit, un humain ne le voit pas
 *  - 3 demandes maximum par heure et par session
 */
require_once __DIR__ . '/lib/init.php';

const DEMO_EMAIL_SECOURS = 'm.wanecamara@gmail.com';

$champs = ['prenom' => '', 'nom' => '', 'organisation' => '', 'email' => '', 'telephone' => '', 'message' => ''];
$erreurs = [];
$envoye  = false;

/** Nettoie une ligne de texte : pas de retour à la ligne, longueur limitée. */
function demoLigne(string $valeur, int $max): string
{
  $valeur = trim(preg_replace('/[\r\n\t]+/', ' ', $valeur));
  return mb_substr($valeur, 0, $max);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $champs['prenom']       = demoLigne((string) ($_POST['prenom'] ?? ''), 60);
  $champs['nom']          = demoLigne((string) ($_POST['nom'] ?? ''), 60);
  $champs['organisation'] = demoLigne((string) ($_POST['organisation'] ?? ''), 100);
  $champs['email']        = demoLigne((string) ($_POST['email'] ?? ''), 120);
  $champs['telephone']    = demoLigne((string) ($_POST['telephone'] ?? ''), 30);
  $champs['message']      = mb_substr(trim((string) ($_POST['message'] ?? '')), 0, 1000);

  // Demandes récentes de cette session (on oublie celles de plus d'une heure)
  $_SESSION['demandes_demo'] = array_filter($_SESSION['demandes_demo'] ?? [], fn($t) => $t > time() - 3600);

  if (!csrfVerify($_POST['csrf_token'] ?? null)) {
    $erreurs['general'] = 'La session a expiré, rechargez la page et réessayez.';
  } elseif (trim((string) ($_POST['site_web'] ?? '')) !== '') {
    // Champ piège rempli : c'est un robot. On fait comme si tout allait bien.
    $envoye = true;
  } elseif (count($_SESSION['demandes_demo']) >= 3) {
    $erreurs['general'] = 'Vous avez déjà envoyé plusieurs demandes : réessayez dans une heure.';
  } else {
    if ($champs['prenom'] === '') {
      $erreurs['prenom'] = 'Indiquez votre prénom.';
    }
    if ($champs['nom'] === '') {
      $erreurs['nom'] = 'Indiquez votre nom.';
    }
    if (!filter_var($champs['email'], FILTER_VALIDATE_EMAIL)) {
      $erreurs['email'] = 'Indiquez une adresse e-mail valide.';
    }
    if ($champs['telephone'] !== '' && !preg_match('/^[0-9 +().-]{6,30}$/', $champs['telephone'])) {
      $erreurs['telephone'] = 'Ce numéro de téléphone ne semble pas valide.';
    }

    if (!$erreurs) {
      $sujet = 'Demande de démo : ' . $champs['prenom'] . ' ' . $champs['nom'];
      $corps = "Nouvelle demande de démonstration d'EcoRide\n\n"
             . 'Prénom : ' . $champs['prenom'] . "\n"
             . 'Nom : ' . $champs['nom'] . "\n"
             . 'Organisation : ' . ($champs['organisation'] !== '' ? $champs['organisation'] : 'non précisée') . "\n"
             . 'E-mail : ' . $champs['email'] . "\n"
             . 'Téléphone : ' . ($champs['telephone'] !== '' ? $champs['telephone'] : 'non précisé') . "\n\n"
             . "Message :\n" . ($champs['message'] !== '' ? $champs['message'] : '(aucun)') . "\n\n"
             . "Pour répondre, écrivez directement à l'adresse e-mail ci-dessus.";

      // En local (hors production), on n'envoie pas d'e-mail : on valide simplement.
      $ok = true;
      if (IS_PROD) {
        $destinataire = defined('EMAIL_ADMIN') ? EMAIL_ADMIN : DEMO_EMAIL_SECOURS;
        $resultat = envoyerEmail($destinataire, $sujet, $corps);
        $ok = $resultat['ok'];
      }

      if ($ok) {
        $_SESSION['demandes_demo'][] = time();
        $envoye = true;
        $champs = array_fill_keys(array_keys($champs), '');
      } else {
        $erreurs['general'] = 'L\'envoi n\'a pas fonctionné. Écrivez directement à ' . DEMO_EMAIL_SECOURS . '.';
      }
    }
  }
}

$pageTitle       = 'Demander une démo — EcoRide';
$metaDescription = 'Écoles, entreprises, collectivités : demandez une démonstration d\'EcoRide, l\'application de covoiturage en Île-de-France.';
$activePage      = '';
include __DIR__ . '/partials/header.php';
?>

<style>
  /* Mise en page propre à cette page : texte à gauche, formulaire à droite */
  .demo-page { display: grid; gap: 32px; align-items: start; padding-top: 32px; padding-bottom: 48px; }
  @media (min-width: 900px) { .demo-page { grid-template-columns: 1fr 1fr; gap: 56px; } }
  .demo-etapes { list-style: none; margin: 28px 0 0; padding: 0; display: grid; gap: 20px; }
  .demo-etapes li { display: grid; grid-template-columns: 40px 1fr; gap: 14px; align-items: start; }
  .demo-numero { width: 40px; height: 40px; border-radius: 50%; border: 2px solid currentColor;
                 display: grid; place-items: center; font-weight: 700; }
  .demo-etapes strong { display: block; }
  .demo-etapes p { margin: 4px 0 0; }
  .demo-piege { position: absolute; left: -9999px; width: 1px; height: 1px; overflow: hidden; }
  .demo-erreur { display: block; margin-top: 4px; font-size: 0.9em; color: #b42318; }
  .demo-optionnel { font-weight: 400; opacity: 0.7; }
</style>

<main class="container demo-page">

  <div class="demo-texte">
    <h1 class="form-title">Voir EcoRide en action</h1>
    <p class="form-subtitle">
      Vous représentez une école, une entreprise ou une collectivité ?
      Je vous présente EcoRide en 20 minutes, en visio ou sur place en Île-de-France.
    </p>

    <ol class="demo-etapes">
      <li>
        <span class="demo-numero" aria-hidden="true">1</span>
        <div>
          <strong>Vous envoyez votre demande</strong>
          <p>Quelques lignes suffisent : qui vous êtes et ce que vous aimeriez voir.</p>
        </div>
      </li>
      <li>
        <span class="demo-numero" aria-hidden="true">2</span>
        <div>
          <strong>Je vous réponds sous 48 heures</strong>
          <p>Par e-mail ou par téléphone, pour choisir un créneau qui vous convient.</p>
        </div>
      </li>
      <li>
        <span class="demo-numero" aria-hidden="true">3</span>
        <div>
          <strong>La démonstration</strong>
          <p>Recherche d'un trajet, réservation, messagerie, espace conducteur : vous voyez tout fonctionner et posez vos questions.</p>
        </div>
      </li>
    </ol>
  </div>

  <div class="demo-formulaire">

    <?php if ($envoye): ?>
      <div class="form-banner form-banner-success">
        Merci ! Votre demande est bien partie. Vous recevrez une réponse sous 48 heures.
      </div>
      <p><a href="/" class="btn btn-ghost">Retour à l'accueil</a></p>
    <?php else: ?>

      <?php if (isset($erreurs['general'])): ?>
        <div class="form-banner form-banner-error"><?= htmlspecialchars($erreurs['general']) ?></div>
      <?php endif; ?>

      <form method="POST" action="" class="form-trajet" novalidate>
        <?= csrfField() ?>

        <!-- Champ piège : invisible pour un humain, rempli par les robots -->
        <div class="demo-piege" aria-hidden="true">
          <label for="site_web">Ne remplissez pas ce champ</label>
          <input type="text" id="site_web" name="site_web" tabindex="-1" autocomplete="off" />
        </div>

        <fieldset class="form-section">
          <legend>Vos coordonnées</legend>

          <div class="form-field">
            <label for="prenom">Prénom</label>
            <input type="text" id="prenom" name="prenom" maxlength="60" required autocomplete="given-name"
                   value="<?= htmlspecialchars($champs['prenom']) ?>" />
            <?php if (isset($erreurs['prenom'])): ?><span class="demo-erreur"><?= htmlspecialchars($erreurs['prenom']) ?></span><?php endif; ?>
          </div>

          <div class="form-field">
            <label for="nom">Nom</label>
            <input type="text" id="nom" name="nom" maxlength="60" required autocomplete="family-name"
                   value="<?= htmlspecialchars($champs['nom']) ?>" />
            <?php if (isset($erreurs['nom'])): ?><span class="demo-erreur"><?= htmlspecialchars($erreurs['nom']) ?></span><?php endif; ?>
          </div>

          <div class="form-field">
            <label for="organisation">École ou entreprise <span class="demo-optionnel">(optionnel)</span></label>
            <input type="text" id="organisation" name="organisation" maxlength="100" autocomplete="organization"
                   value="<?= htmlspecialchars($champs['organisation']) ?>" />
          </div>

          <div class="form-field">
            <label for="email">Adresse e-mail</label>
            <input type="email" id="email" name="email" maxlength="120" required autocomplete="email"
                   value="<?= htmlspecialchars($champs['email']) ?>" />
            <?php if (isset($erreurs['email'])): ?><span class="demo-erreur"><?= htmlspecialchars($erreurs['email']) ?></span><?php endif; ?>
          </div>

          <div class="form-field">
            <label for="telephone">Téléphone <span class="demo-optionnel">(optionnel)</span></label>
            <input type="tel" id="telephone" name="telephone" maxlength="30" autocomplete="tel"
                   value="<?= htmlspecialchars($champs['telephone']) ?>" />
            <?php if (isset($erreurs['telephone'])): ?><span class="demo-erreur"><?= htmlspecialchars($erreurs['telephone']) ?></span><?php endif; ?>
          </div>

          <div class="form-field">
            <label for="message">Votre message <span class="demo-optionnel">(optionnel)</span></label>
            <textarea id="message" name="message" rows="4" maxlength="1000"
                      placeholder="Ex. : je souhaite voir le parcours d'un passager et l'espace conducteur."><?= htmlspecialchars($champs['message']) ?></textarea>
          </div>
        </fieldset>

        <p class="field-hint">
          Ces informations servent uniquement à répondre à votre demande. Elles me sont envoyées par e-mail
          et ne sont pas enregistrées sur le site. Voir la <a href="/confidentialite.php">politique de confidentialité</a>.
        </p>

        <div class="form-actions">
          <button type="submit" class="btn btn-primary">Envoyer ma demande</button>
        </div>
      </form>
    <?php endif; ?>

  </div>
</main>

<?php include __DIR__ . '/partials/footer.php'; ?>
