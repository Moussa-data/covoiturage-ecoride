<?php
/**
 * lib/demo.php — Mode démonstration, isolé du site réel
 *
 * LE PRINCIPE
 *  Un visiteur clique « Essayer la démo » : sa session passe en démonstration
 *  (DEMO_MODE, voir lib/init.php). Tant qu'il y reste :
 *   - le site lit une AUTRE base de données, data/demo.sqlite, qui ne contient
 *     que des conducteurs et des trajets fictifs ;
 *   - cette base est en lecture seule (PRAGMA query_only) ;
 *   - toute action (réserver, écrire, s'inscrire) est refusée avant même
 *     d'atteindre la base ;
 *   - aucun e-mail ne part (voir lib/mailer.php) ;
 *   - personne n'est connecté.
 *  La vraie base (data/ecoride.sqlite) n'est jamais ouverte pendant ce temps :
 *  les trajets fictifs et les trajets réels ne peuvent pas se mélanger.
 */

/** Adresse des conducteurs fictifs. Le domaine .invalid ne peut pas exister. */
const DEMO_DOMAINE_EMAIL = '@fictif.ecoride.invalid';

/** Pages de compte : sans objet en démonstration. */
const DEMO_PAGES_FERMEES = [
  'connexion.php', 'inscription.php', 'mot-de-passe-oublie.php',
  'reinitialiser.php', 'verifier-email.php', 'deconnexion.php',
];


/**
 * À appeler au début de chaque page (fait par lib/init.php).
 * En démonstration : bloque les envois de formulaire et les pages de compte.
 */
function demoGarde(): void
{
  if (!DEMO_MODE || PHP_SAPI === 'cli') {
    return;
  }
  $page = basename($_SERVER['SCRIPT_NAME'] ?? '');
  if ($page === 'demo.php') {
    return; // la page qui permet d'entrer et de sortir de la démo
  }

  if (in_array($page, DEMO_PAGES_FERMEES, true)) {
    $_SESSION['demo_message'] = 'Les comptes sont désactivés dans la démonstration. Quittez-la pour vous connecter ou vous inscrire.';
    header('Location: /', true, 303);
    exit;
  }

  if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
    $_SESSION['demo_message'] = 'Action désactivée dans la démonstration : rien n\'est enregistré ni envoyé.';
    header('Location: ' . demoPageDeRetour(), true, 303);
    exit;
  }
}

/** La page d'où vient le visiteur, si c'est bien une page de ce site ; sinon l'accueil. */
function demoPageDeRetour(): string
{
  $referent = $_SERVER['HTTP_REFERER'] ?? '';
  $hote     = parse_url($referent, PHP_URL_HOST);
  if ($referent === '' || $hote !== ($_SERVER['HTTP_HOST'] ?? null) && $hote !== strtok($_SERVER['HTTP_HOST'] ?? '', ':')) {
    return '/';
  }
  $chemin = parse_url($referent, PHP_URL_PATH) ?: '/';
  $query  = parse_url($referent, PHP_URL_QUERY);
  // Un chemin local commence par un seul « / » (« // » désignerait un autre site)
  if ($chemin[0] !== '/' || str_starts_with($chemin, '//')) {
    return '/';
  }
  return $chemin . ($query ? '?' . $query : '');
}


/**
 * Supprime la base de démonstration si elle date d'hier ou avant :
 * elle sera recréée par db() avec des dates à jour.
 * Un verrou évite que deux visiteurs la reconstruisent en même temps.
 */
function demoPreparerFichier(string $fichier): void
{
  if (!file_exists($fichier) || date('Y-m-d', (int) filemtime($fichier)) === date('Y-m-d')) {
    return;
  }
  $verrou = @fopen($fichier . '.verrou', 'c');
  if ($verrou === false) {
    return;
  }
  if (flock($verrou, LOCK_EX)) {
    clearstatcache(true, $fichier);
    if (file_exists($fichier) && date('Y-m-d', (int) filemtime($fichier)) !== date('Y-m-d')) {
      @unlink($fichier);
    }
    flock($verrou, LOCK_UN);
  }
  fclose($verrou);
}


/**
 * Remplit la base de démonstration (seulement si elle est vide).
 * Tout est inventé : noms, voitures, prix, horaires. Les dates partent de demain.
 */
function demoRemplir(PDO $pdo): void
{
  if ((int) $pdo->query("SELECT COUNT(*) FROM trajets")->fetchColumn() > 0) {
    return;
  }
  // Les tables de sécurité sont créées maintenant : une fois la base en
  // lecture seule, plus aucune table ne pourra l'être.
  require_once __DIR__ . '/securite.php';
  initSecuriteSchema($pdo);

  // nom, note, trajets effectués, présentation
  $conducteurs = [
    'camille' => ['Camille D.', 4.9, 31, 'Je fais Vaucresson – La Défense tous les matins. Ponctuelle, musique douce.'],
    'yanis'   => ['Yanis B.',   4.7, 12, 'Trajets Versailles – Paris en semaine, départ à l\'heure.'],
    'ines'    => ['Inès M.',    4.8, 24, 'Je descends souvent à Lyon voir ma famille. Pauses toutes les deux heures.'],
    'lucas'   => ['Lucas F.',   5.0,  8, 'Conducteur prudent, voiture électrique, coffre spacieux.'],
    'aminata' => ['Aminata S.', 4.6, 19, 'Trajets du soir en banlieue, discussion bienvenue.'],
    'hugo'    => ['Hugo T.',    4.5,  6, 'Je monte à Lille un week-end sur deux.'],
    'sarah'   => ['Sarah L.',   4.9, 42, 'Paris – Rouen chaque vendredi, non-fumeuse.'],
    'karim'   => ['Karim Z.',   0.0,  0, 'Nouveau sur EcoRide.'],
  ];

  $insererUser = $pdo->prepare("
    INSERT INTO users (nom, email, mot_de_passe, cree_le, est_conducteur, est_admin, bio, email_verifie)
    VALUES (:nom, :email, :mdp, :cree, 1, 0, :bio, 1)
  ");
  $ids = [];
  foreach ($conducteurs as $cle => [$nom, , , $bio]) {
    $insererUser->execute([
      'nom'   => $nom,
      'email' => $cle . DEMO_DOMAINE_EMAIL,
      // Mot de passe aléatoire jeté aussitôt : personne ne peut se connecter à un compte fictif.
      'mdp'   => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
      'cree'  => date('c', strtotime('-6 months')),
      'bio'   => $bio,
    ]);
    $ids[$cle] = (int) $pdo->lastInsertId();
  }

  // conducteur, jour (+n), départ ville, départ lieu, arrivée ville, arrivée lieu,
  // heure départ, heure arrivée, prix, places, véhicule, modèle, km, réservation immédiate ?
  $trajets = [
    // --- Paris → Lyon : plusieurs dates, prix et voitures (la recherche type de la démo)
    ['ines',    1, 'Paris', 'Gare de Lyon',          'Lyon', 'Part-Dieu',            '07:30', '12:10', 24,  3, 'hybride',    'Toyota Corolla',        465, 1],
    ['lucas',   1, 'Paris', 'Porte d\'Orléans',      'Lyon', 'Perrache',             '14:00', '18:50', 28,  2, 'electrique', 'Tesla Model Y',         465, 0],
    ['hugo',    3, 'Paris', 'Bercy',                 'Lyon', 'Part-Dieu',            '09:15', '13:55', 21,  1, 'essence',    'Peugeot 308',           465, 1],
    ['ines',    5, 'Paris', 'Gare de Lyon',          'Lyon', 'Bellecour',            '18:00', '22:40', 26,  0, 'hybride',    'Toyota Corolla',        465, 1],
    ['ines',    6, 'Lyon',  'Part-Dieu',             'Paris', 'Gare de Lyon',        '16:30', '21:15', 24,  3, 'hybride',    'Toyota Corolla',        465, 1],
    // --- Trajets du quotidien en Île-de-France
    ['camille', 1, 'Vaucresson', 'Gare',             'Puteaux', 'La Défense Esplanade', '07:45', '08:10', 2.5, 3, 'electrique', 'Renault Mégane E-Tech', 12, 1],
    ['camille', 2, 'Vaucresson', 'Gare',             'Puteaux', 'La Défense Esplanade', '07:45', '08:10', 2.5, 2, 'electrique', 'Renault Mégane E-Tech', 12, 1],
    ['yanis',   1, 'Versailles', 'Château',          'Paris', 'Montparnasse',        '08:00', '08:40', 3.5, 2, 'hybride',    'Toyota Yaris',          22, 1],
    ['aminata', 2, 'Créteil', 'Préfecture',          'Nanterre', 'Université',       '17:30', '18:35', 4.5, 2, 'hybride',    'Kia Niro',              32, 0],
    ['lucas',   2, 'Boulogne-Billancourt', 'Marcel Sembat', 'Roissy-en-France', 'CDG Terminal 2', '06:30', '07:30', 6, 4, 'electrique', 'Tesla Model Y', 40, 1],
    ['karim',   3, 'Saint-Denis', 'Pleyel',          'Massy', 'Gare TGV',            '07:15', '08:05', 4,   3, 'essence',    'Renault Clio',          35, 1],
    // --- Autres villes
    ['hugo',    2, 'Paris', 'Porte de la Chapelle',  'Lille', 'Lille Flandres',      '17:45', '20:15', 14,  3, 'essence',    'Peugeot 308',           225, 1],
    ['sarah',   4, 'Paris', 'Porte Maillot',         'Rouen', 'Rive Droite',         '18:15', '19:50', 9,   2, 'electrique', 'Renault Zoé',           135, 1],
    ['sarah',   7, 'Rouen', 'Rive Droite',           'Paris', 'Porte Maillot',       '19:00', '20:35', 9,   3, 'electrique', 'Renault Zoé',           135, 1],
    ['aminata', 8, 'Paris', 'Porte d\'Italie',       'Orléans', 'Gare',              '10:00', '11:35', 9.5, 2, 'hybride',    'Kia Niro',              130, 0],
    ['yanis',  10, 'Nantes', 'Gare Sud',             'Paris', 'Montparnasse',        '08:30', '12:40', 22,  3, 'hybride',    'Toyota Yaris',          385, 1],
  ];

  $inserer = $pdo->prepare("
    INSERT INTO trajets (
      conducteur_nom, conducteur_note, conducteur_avatar, conducteur_trajets_effectues, conducteur_verifie,
      depart, depart_lieu, arrivee, arrivee_lieu, heure_depart, heure_arrivee, duree, date,
      prix, places_dispo, type_vehicule, modele_vehicule, co2_economise_kg, description,
      pref_fumeur, pref_animaux, pref_musique, pref_discussion,
      user_id, cree_le, reservation_auto, distance_km
    ) VALUES (
      :nom, :note, '', :faits, 1,
      :d, :dl, :a, :al, :hd, :ha, :duree, :date,
      :prix, :places, :type, :modele, :co2, :description,
      0, :animaux, 1, 'selon humeur',
      :uid, :cree, :auto, :km
    )
  ");
  foreach ($trajets as $i => [$cle, $jour, $d, $dl, $a, $al, $hd, $ha, $prix, $places, $type, $modele, $km, $auto]) {
    [$nom, $note, $faits] = $conducteurs[$cle];
    $inserer->execute([
      'nom' => $nom, 'note' => $note ?: 5.0, 'faits' => $faits,
      'd' => $d, 'dl' => $dl, 'a' => $a, 'al' => $al, 'hd' => $hd, 'ha' => $ha,
      'duree' => calculerDuree($hd, $ha),
      'date'  => date('Y-m-d', strtotime('+' . $jour . ' days')),
      'prix'  => $prix, 'places' => $places, 'type' => $type, 'modele' => $modele,
      'co2'   => estimerCo2($type, $hd, $ha),
      'description' => 'Trajet fictif de démonstration : ce conducteur et ce trajet n\'existent pas.',
      'animaux' => $i % 3 === 0 ? 1 : 0,
      'uid' => $ids[$cle], 'cree' => date('c'), 'auto' => $auto, 'km' => $km,
    ]);
  }
}
