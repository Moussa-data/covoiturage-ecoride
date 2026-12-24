<?php
/**
 * tests/run.php — Tests automatisés des parcours critiques d'EcoRide
 *
 * Lancer :   php tests/run.php
 *
 * COMMENT ÇA MARCHE
 *  - Les tests utilisent une base de données TEMPORAIRE (variable ECORIDE_DB),
 *    créée au lancement et supprimée à la fin. La vraie base n'est jamais ouverte.
 *  - Aucun e-mail ne part : lib/mailer.php refuse d'envoyer pendant les tests.
 *  - Pas de dépendance à installer : un petit « verifier() » maison suffit.
 */

if (PHP_SAPI !== 'cli') {
  http_response_code(404);
  exit;
}

// Mode « ouvrier » : une seule réservation, lancée en parallèle par le test de concurrence.
$ouvrier = ($argv[1] ?? '') === '--reserver';

$fichierBase = $ouvrier ? getenv('ECORIDE_DB') : sys_get_temp_dir() . '/ecoride-test-' . bin2hex(random_bytes(4)) . '.sqlite';
putenv('ECORIDE_DB=' . $fichierBase);
$_SERVER['HTTP_HOST']      = 'localhost';
$_SERVER['REMOTE_ADDR']    = '127.0.0.1';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI']    = '/';

ob_start(); // évite « headers already sent » pour session_start()
require __DIR__ . '/../lib/init.php';

if ($ouvrier) {
  ob_end_clean();
  $r = addReservation((int) $argv[2], (int) $argv[3], (int) $argv[4]);
  echo $r['ok'] ? 'OK' : 'REFUS';
  exit;
}

$reussis = 0;
$echecs  = [];
function titre(string $t): void { echo "\n" . $t . "\n"; }
function verifier(string $quoi, bool $condition): void
{
  global $reussis, $echecs;
  if ($condition) { $reussis++; echo "  ✓ $quoi\n"; }
  else            { $echecs[] = $quoi; echo "  ✗ $quoi\n"; }
}

/** Crée un membre et renvoie son id. */
function membre(string $nom, bool $conducteur = false): int
{
  $r = registerUser($nom, strtolower($nom) . '@test.invalid', 'motdepasse-test', 'motdepasse-test');
  $id = (int) $r['user']['id'];
  if ($conducteur) { becomeConducteur($id); }
  return $id;
}

/** Publie un trajet de test et renvoie son id. */
function trajet(int $conducteurId, array $plus = []): int
{
  return addTrajet($plus + [
    'conducteur' => ['nom' => 'Conducteur test'],
    'depart' => 'Paris', 'depart_lieu' => 'Gare de Lyon', 'arrivee' => 'Lyon', 'arrivee_lieu' => 'Part-Dieu',
    'heure_depart' => '08:00', 'heure_arrivee' => '12:30', 'duree' => '4h30',
    'date' => date('Y-m-d', strtotime('+3 days')),
    'prix' => 20, 'places_dispo' => 3, 'type_vehicule' => 'hybride',
    'user_id' => $conducteurId, 'reservation_auto' => true, 'distance_km' => 465,
  ]);
}

/** Déconnecte, puis rouvre une session vide (comme un navigateur qui recharge la page). */
function deconnecter(): void
{
  logoutUser();
  \EcoRide\Auth::clearCache();
  if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
}

function places(int $trajetId): int
{
  return (int) db()->query("SELECT places_dispo FROM trajets WHERE id = " . $trajetId)->fetchColumn();
}

// =============================================================
titre('1. Base de test isolée');
verifier('la base utilisée est le fichier temporaire, pas la vraie', cheminBase() === $fichierBase && cheminBase() !== DB_FILE);
verifier('une base neuve ne contient aucun compte', (int) db()->query("SELECT COUNT(*) FROM users")->fetchColumn() === 0);
verifier('une base neuve ne contient aucun trajet', (int) db()->query("SELECT COUNT(*) FROM trajets")->fetchColumn() === 0);
verifier('aucun e-mail ne part pendant les tests', envoyerEmail('quelquun@test.invalid', 'Sujet', 'Corps')['ok'] === false);

// =============================================================
titre('2. Inscription');
$r = registerUser('Alice', 'ALICE@test.invalid', 'motdepasse-test', 'motdepasse-test');
verifier('inscription valide acceptée', $r['ok'] === true);
verifier('l\'e-mail est enregistré en minuscules', $r['user']['email'] === 'alice@test.invalid');
verifier('le mot de passe n\'est pas renvoyé', !isset($r['user']['mot_de_passe']));
$hash = db()->query("SELECT mot_de_passe FROM users WHERE email = 'alice@test.invalid'")->fetchColumn();
verifier('le mot de passe est haché en base', $hash !== 'motdepasse-test' && password_verify('motdepasse-test', $hash));
verifier('doublon d\'e-mail refusé', registerUser('Alice 2', 'alice@test.invalid', 'motdepasse-test', 'motdepasse-test')['ok'] === false);
verifier('mot de passe trop court refusé', registerUser('Bob', 'bob@test.invalid', 'court', 'court')['ok'] === false);
verifier('confirmation différente refusée', registerUser('Bob', 'bob@test.invalid', 'motdepasse-test', 'autre-chose')['ok'] === false);
verifier('e-mail invalide refusé', registerUser('Bob', 'pas-un-email', 'motdepasse-test', 'motdepasse-test')['ok'] === false);
verifier('un nouveau membre n\'est ni conducteur ni admin',
  (int) db()->query("SELECT est_conducteur + est_admin FROM users WHERE email = 'alice@test.invalid'")->fetchColumn() === 0);

// =============================================================
titre('3. Connexion, déconnexion, limitation des tentatives');
verifier('mauvais mot de passe refusé', loginUser('alice@test.invalid', 'mauvais') === false);
verifier('compte inconnu refusé', loginUser('inconnu@test.invalid', 'motdepasse-test') === false);
verifier('bon mot de passe accepté', loginUser('alice@test.invalid', 'motdepasse-test') === true);
verifier('le membre connecté est bien Alice', (currentUser()['email'] ?? '') === 'alice@test.invalid');
verifier('Alice n\'est pas admin', isAdmin() === false);
deconnecter();
verifier('après déconnexion, plus personne n\'est connecté', currentUser() === null);
for ($i = 0; $i < MAX_ECHECS_CONNEXION; $i++) { enregistrerEchecConnexion('cible@test.invalid'); }
verifier(MAX_ECHECS_CONNEXION . ' échecs → connexion bloquée', connexionBloquee('cible@test.invalid') === true);
effacerEchecsConnexion('cible@test.invalid');
db()->exec("DELETE FROM login_echecs");
verifier('après remise à zéro → débloquée', connexionBloquee('cible@test.invalid') === false);

// =============================================================
titre('4. Jeton CSRF');
$jeton = csrfToken();
verifier('le bon jeton est accepté', csrfVerify($jeton) === true);
verifier('un mauvais jeton est refusé', csrfVerify('faux') === false);
verifier('l\'absence de jeton est refusée', csrfVerify(null) === false);

// =============================================================
titre('5. Publication et recherche');
$conducteur = membre('Carla', true);
$passager1  = membre('Paul');
$passager2  = membre('Pia');
$intrus     = membre('Igor');
$t1 = trajet($conducteur);
verifier('le trajet publié se retrouve par son id', (findTrajetById($t1)['depart'] ?? '') === 'Paris');
verifier('la recherche Paris → Lyon le trouve', count(searchTrajets(['depart' => 'Paris', 'arrivee' => 'Lyon'], true)) === 1);
verifier('la recherche trouve aussi par le lieu précis (« Part-Dieu »)', count(searchTrajets(['arrivee' => 'Part-Dieu'], true)) === 1);
verifier('une autre destination ne renvoie rien', count(searchTrajets(['arrivee' => 'Marseille'], true)) === 0);
verifier('demander 4 places sur un trajet de 3 ne renvoie rien', count(searchTrajets(['passagers' => 4], true)) === 0);
$passe = trajet($conducteur, ['date' => date('Y-m-d', strtotime('-2 days'))]);
verifier('un trajet passé n\'apparaît pas dans la recherche publique', count(searchTrajets([], true)) === 1);
verifier('tentative d\'injection SQL dans la recherche : aucun effet', count(searchTrajets(['depart' => "' OR 1=1 --"], true)) === 0
  && (int) db()->query("SELECT COUNT(*) FROM trajets")->fetchColumn() === 2);
verifier('seul le conducteur peut supprimer son trajet', deleteTrajet($t1, $intrus) === false && findTrajetById($t1) !== null);

// =============================================================
titre('6. Réservation immédiate : places, doublons, permissions');
$r = addReservation($passager1, $t1, 2);
verifier('réservation de 2 places acceptée', $r['ok'] === true && $r['statut'] === 'confirmee');
verifier('les places passent de 3 à 1', places($t1) === 1);
verifier('réserver deux fois le même trajet est refusé', addReservation($passager1, $t1, 1)['ok'] === false);
verifier('le doublon n\'a retiré aucune place', places($t1) === 1);
verifier('le conducteur ne peut pas réserver son propre trajet', addReservation($conducteur, $t1, 1)['ok'] === false);
verifier('demander 2 places quand il en reste 1 est refusé', addReservation($passager2, $t1, 2)['ok'] === false);
verifier('la dernière place est attribuée', addReservation($passager2, $t1, 1)['ok'] === true && places($t1) === 0);
verifier('trajet complet : réservation refusée', addReservation($intrus, $t1, 1)['ok'] === false);
verifier('le nombre de places ne devient jamais négatif', places($t1) === 0);
verifier('trajet inexistant : refusé', addReservation($intrus, 99999, 1)['ok'] === false);
verifier('trajet déjà passé : refusé', addReservation($intrus, $passe, 1)['ok'] === false);
$total = (int) db()->query("SELECT SUM(places) FROM reservations WHERE trajet_id = $t1 AND statut = 'confirmee'")->fetchColumn();
verifier('places réservées + places restantes = places de départ (3)', $total + places($t1) === 3);

// =============================================================
titre('7. Annulation');
$idRes = (int) db()->query("SELECT id FROM reservations WHERE user_id = $passager1 AND trajet_id = $t1")->fetchColumn();
verifier('un autre membre ne peut pas annuler la réservation de Paul', cancelReservation($idRes, $intrus) === false && places($t1) === 0);
verifier('Paul annule sa réservation', cancelReservation($idRes, $passager1) === true);
verifier('ses 2 places sont rendues au trajet', places($t1) === 2);
verifier('annuler deux fois ne rend pas les places deux fois', cancelReservation($idRes, $passager1) === false && places($t1) === 2);

// =============================================================
titre('8. Réservation sur demande : acceptation et refus');
$t2 = trajet($conducteur, ['reservation_auto' => false, 'places_dispo' => 2]);
$r = addReservation($passager1, $t2, 2);
verifier('la demande est en attente', $r['ok'] === true && $r['statut'] === 'en_attente');
verifier('une demande en attente ne retire aucune place', places($t2) === 2);
$idDemande = (int) $r['reservation_id'];
verifier('un autre conducteur ne peut pas accepter', accepterReservation($idDemande, $intrus)['ok'] === false && places($t2) === 2);
verifier('le passager ne peut pas accepter sa propre demande', accepterReservation($idDemande, $passager1)['ok'] === false);
verifier('le conducteur accepte : les places sont retirées', accepterReservation($idDemande, $conducteur)['ok'] === true && places($t2) === 0);
verifier('accepter deux fois ne retire pas les places deux fois', accepterReservation($idDemande, $conducteur)['ok'] === false && places($t2) === 0);
$r2 = addReservation($passager2, $t2, 1);
verifier('trajet complet après acceptation : nouvelle demande refusée', $r2['ok'] === false);
$t3 = trajet($conducteur, ['reservation_auto' => false, 'places_dispo' => 1]);
$d1 = addReservation($passager1, $t3, 1);
$d2 = addReservation($passager2, $t3, 1);
verifier('deux demandes pour la même dernière place sont enregistrées', $d1['ok'] && $d2['ok'] && places($t3) === 1);
verifier('la première est acceptée', accepterReservation((int) $d1['reservation_id'], $conducteur)['ok'] === true);
verifier('la seconde ne peut plus l\'être (plus de place)', accepterReservation((int) $d2['reservation_id'], $conducteur)['ok'] === false && places($t3) === 0);
verifier('un intrus ne peut pas refuser une demande', refuserReservation((int) $d2['reservation_id'], $intrus) === false);
verifier('le conducteur refuse la seconde', refuserReservation((int) $d2['reservation_id'], $conducteur) === true && places($t3) === 0);

// =============================================================
titre('9. Réservations simultanées (8 personnes, 2 places, en même temps)');
$t4 = trajet($conducteur, ['places_dispo' => 2]);
$concurrents = [];
for ($i = 1; $i <= 8; $i++) { $concurrents[] = membre('Rush' . $i); }
$processus = [];
foreach ($concurrents as $id) {
  $processus[] = proc_open(
    [PHP_BINARY, __FILE__, '--reserver', (string) $id, (string) $t4, '1'],
    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tuyaux, null, ['ECORIDE_DB' => $fichierBase] + getenv()
  );
  $sorties[] = $tuyaux[1];
}
$ok = 0;
foreach ($sorties as $i => $sortie) {
  if (trim(stream_get_contents($sortie)) === 'OK') { $ok++; }
  fclose($sortie);
  proc_close($processus[$i]);
}
$confirmees = (int) db()->query("SELECT COALESCE(SUM(places),0) FROM reservations WHERE trajet_id = $t4 AND statut = 'confirmee'")->fetchColumn();
verifier("exactement 2 réservations réussissent sur 8 (obtenu : $ok)", $ok === 2);
verifier('2 places confirmées en base, pas une de plus', $confirmees === 2);
verifier('il reste 0 place, jamais un nombre négatif', places($t4) === 0);

// =============================================================
titre('10. Messagerie');
$t5 = trajet($conducteur);
addReservation($passager1, $t5, 1);
verifier('le passager peut écrire au conducteur', sendMessage($passager1, $conducteur, $t5, 'Bonjour !')['ok'] === true);
verifier('le conducteur peut répondre', sendMessage($conducteur, $passager1, $t5, 'Bonjour Paul')['ok'] === true);
verifier('un membre sans réservation ne peut pas écrire', sendMessage($intrus, $conducteur, $t5, 'Coucou')['ok'] === false);
verifier('on ne peut pas s\'écrire à soi-même', sendMessage($passager1, $passager1, $t5, 'Moi')['ok'] === false);
verifier('message vide refusé', sendMessage($passager1, $conducteur, $t5, '   ')['ok'] === false);
verifier('message de plus de 2000 caractères refusé', sendMessage($passager1, $conducteur, $t5, str_repeat('a', 2001))['ok'] === false);
verifier('la conversation contient 2 messages', count(getMessages($passager1, $conducteur, $t5)) === 2);
verifier('un intrus ne lit pas la conversation', count(getMessages($intrus, $conducteur, $t5)) === 0);

// =============================================================
titre('11. Avis');
verifier('pas d\'avis avant la date du trajet', addAvis($passager1, $t5, 5, 'Top')['ok'] === false);
db()->exec("UPDATE trajets SET date = '" . date('Y-m-d', strtotime('-1 day')) . "' WHERE id = $t5");
verifier('note hors de 1 à 5 refusée', addAvis($passager1, $t5, 6, 'Trop')['ok'] === false);
verifier('un membre qui n\'a pas voyagé ne peut pas noter', addAvis($intrus, $t5, 1, 'Nul')['ok'] === false);
verifier('avis accepté après le trajet', addAvis($passager1, $t5, 4, 'Très bien')['ok'] === true);
verifier('un seul avis par trajet', addAvis($passager1, $t5, 5, 'Encore')['ok'] === false);
$note = getNoteMoyenneConducteur($conducteur);
verifier('la moyenne du conducteur est 4,0 sur 1 avis', $note['moyenne'] === 4.0 && $note['nombre'] === 1);

// =============================================================
titre('12. Réinitialisation du mot de passe');
$lien = demanderReinitialisation('alice@test.invalid');
verifier('un lien est créé pour un compte existant', is_string($lien) && str_contains($lien, '/reinitialiser.php?token='));
verifier('aucun lien pour un compte inconnu', demanderReinitialisation('inconnu@test.invalid') === null);
parse_str((string) parse_url((string) $lien, PHP_URL_QUERY), $q);
$jetonReset = $q['token'] ?? '';
verifier('le jeton n\'est pas stocké en clair dans la base',
  (int) db()->query("SELECT COUNT(*) FROM reset_mdp WHERE token_hash = '" . $jetonReset . "'")->fetchColumn() === 0);
verifier('un jeton inventé est refusé', verifierJetonReinitialisation(str_repeat('a', 64)) === null);
verifier('mot de passe trop court refusé', reinitialiserMotDePasse($jetonReset, 'court', 'court')['ok'] === false);
verifier('nouveau mot de passe accepté', reinitialiserMotDePasse($jetonReset, 'nouveau-motdepasse', 'nouveau-motdepasse')['ok'] === true);
verifier('le jeton ne sert qu\'une fois', reinitialiserMotDePasse($jetonReset, 'encore-un-autre', 'encore-un-autre')['ok'] === false);
\EcoRide\Auth::clearCache();
verifier('l\'ancien mot de passe ne marche plus', loginUser('alice@test.invalid', 'motdepasse-test') === false);
verifier('le nouveau marche', loginUser('alice@test.invalid', 'nouveau-motdepasse') === true);
deconnecter();
demanderReinitialisation('alice@test.invalid'); demanderReinitialisation('alice@test.invalid'); demanderReinitialisation('alice@test.invalid');
verifier('au-delà de 3 demandes par heure : plus de lien', demanderReinitialisation('alice@test.invalid') === null);

// =============================================================
titre('13. Affichage : pas de code injecté (XSS)');
$mechant = membre('Mallory', true);
$tx = trajet($mechant, ['conducteur' => ['nom' => '<script>alert(1)</script>'], 'depart_lieu' => '"><img src=x onerror=alert(1)>']);
$t = findTrajetById($tx); $modeExemples = false; $passagers = 1;
ob_start(); include __DIR__ . '/../partials/carte-trajet.php'; $html = ob_get_clean();
verifier('un nom contenant <script> est neutralisé dans la carte', !str_contains($html, '<script>alert(1)') && str_contains($html, '&lt;script&gt;'));
verifier('un lieu contenant une balise <img> est neutralisé', !str_contains($html, '<img src=x'));

// =============================================================
titre('14. Calculs : cas connus');
verifier('durée 08:00 → 12:30 = 4h30', calculerDuree('08:00', '12:30') === '4h30');
verifier('durée 23:30 → 00:15 (passage de minuit) = 0h45', calculerDuree('23:30', '00:15') === '0h45');
// CO2 : 35 km/h la 1re heure puis 85 km/h ; électrique 0,10 kg/km, hybride 0,07, essence 0,05
verifier('CO2 électrique, 30 min : 17,5 km × 0,10 = 1,8 kg', estimerCo2('electrique', '08:00', '08:30') === 1.8);
verifier('CO2 essence, 1 h : 35 km × 0,05 = 1,8 kg', estimerCo2('essence', '08:00', '09:00') === 1.8);
verifier('CO2 hybride, 2 h : (35 + 85) km × 0,07 = 8,4 kg', estimerCo2('hybride', '08:00', '10:00') === 8.4);
// Prix maximum par passager : distance × 0,60 € ÷ (places + 1), jamais moins de 2 €
verifier('prix max, 100 km et 3 places : 100 × 0,60 ÷ 4 = 15 €', prixMaxParPassager(100, 3) === 15.0);
verifier('prix max, 465 km et 3 places = 69,75 €', prixMaxParPassager(465, 3) === 69.75);
verifier('prix max, 5 km et 3 places : plancher à 2 €', prixMaxParPassager(5, 3) === 2.0);
verifier('15 € pour 100 km et 3 places : accepté', controlerPrix(15.0, 100, 3) === null);
verifier('15,10 € pour 100 km et 3 places : refusé', controlerPrix(15.1, 100, 3) !== null);
verifier('en bêta, la commission est de 0 €', calculerCommission(20.0) === 0.0);

// =============================================================
titre('15. Liens envoyés par e-mail');
verifier('en local, les liens utilisent l\'adresse locale', urlSite() === 'http://localhost');
verifier('l\'adresse du site en ligne est en HTTPS', str_starts_with(URL_SITE_PROD, 'https://'));

// =============================================================
unset($pdo);
@unlink($fichierBase); @unlink($fichierBase . '-journal');
ob_end_flush();
echo "\n" . str_repeat('=', 60) . "\n";
echo $reussis . ' vérifications réussies, ' . count($echecs) . " en échec.\n";
foreach ($echecs as $e) { echo "  ÉCHEC : $e\n"; }
exit($echecs ? 1 : 0);
