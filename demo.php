<?php
/**
 * demo.php — Entrer dans la démonstration, ou en sortir
 *
 *   /demo.php             → passe CE visiteur en démonstration
 *   /demo.php?quitter=1   → revient au site normal
 *
 * Rien n'est écrit en base : on change seulement un réglage de la session
 * du visiteur (voir DEMO_MODE dans lib/init.php et lib/demo.php).
 */
require_once __DIR__ . '/lib/init.php';

if (isset($_GET['quitter'])) {
  unset($_SESSION['mode_demo'], $_SESSION['demo_message']);
} else {
  $_SESSION['mode_demo'] = true;
}

// 303 : « va voir l'accueil » (et ne rejoue jamais cette page en revenant en arrière)
header('Location: /', true, 303);
exit;
