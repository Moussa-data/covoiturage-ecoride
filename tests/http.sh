#!/bin/bash
# =============================================================
# tests/http.sh — Tests « comme un visiteur » (vraies pages, vrai serveur)
# =============================================================
# Lancer :   bash tests/http.sh
#
# Le script démarre un serveur PHP local sur une base TEMPORAIRE
# (jamais la vraie), joue les parcours avec curl, puis nettoie tout.
# =============================================================
set -u
cd "$(dirname "$0")/.."

PORT=8771
B="http://localhost:$PORT"
TMP=$(mktemp -d)
export ECORIDE_DB="$TMP/test.sqlite"
J="$TMP/cookies.txt"

php -S "localhost:$PORT" >"$TMP/serveur.log" 2>&1 &
SERVEUR=$!
trap 'kill $SERVEUR 2>/dev/null; rm -rf "$TMP"' EXIT
sleep 1

OK=0; KO=0
verifier() { if [ "$2" = "$3" ]; then OK=$((OK+1)); echo "  ✓ $1"; else KO=$((KO+1)); echo "  ✗ $1 (attendu : $3, obtenu : $2)"; fi; }
c()      { curl -s -b "$J" -c "$J" "$@"; }
code()   { c -o /dev/null -w '%{http_code}' "$@"; }
jeton()  { c "$1" | grep -o 'name="csrf_token" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'; }
sql()    { php -r '$p=new PDO("sqlite:".$argv[1]); echo $p->query($argv[2])->fetchColumn();' "$1" "$2"; }

echo; echo "1. Pages publiques"
for p in / comment-ca-marche.php a-propos.php cgu.php confidentialite.php mentions-legales.php contact.php connexion.php inscription.php mot-de-passe-oublie.php; do
  verifier "$p répond" "$(code $B/$p)" "200"
done
verifier "une page inconnue renvoie 404" "$(code $B/nexistepas.php)" "404"
verifier "un trajet inconnu renvoie 404" "$(code "$B/trajet.php?id=999")" "404"

echo; echo "2. Pages réservées : un visiteur est renvoyé vers la connexion"
for p in profil.php mes-trajets.php mes-reservations.php messagerie.php publier.php admin.php debug.php diagnostic-email.php; do
  verifier "$p est protégée" "$(code $B/$p)" "302"
done
verifier "réserver sans être connecté est refusé" "$(code -d 'trajet_id=1' $B/reserver.php)" "302"

echo; echo "3. Inscription, connexion, déconnexion"
CODE=$(php -r '
  putenv("ECORIDE_DB=".$argv[1]); $_SERVER["HTTP_HOST"]="localhost"; $_SERVER["REMOTE_ADDR"]="127.0.0.1"; $_SERVER["REQUEST_METHOD"]="GET";
  ob_start(); require "lib/init.php"; ob_end_clean(); echo creerInvitation("Test", 3)["code"] ?? "";' "$ECORIDE_DB")
T=$(jeton $B/inscription.php)
verifier "inscription SANS jeton CSRF : aucun compte créé" \
  "$(c -o /dev/null -d "nom=Pirate&email=pirate@test.invalid&code=$CODE&mot_de_passe=motdepasse-test&confirmation=motdepasse-test&cgu=1" $B/inscription.php; sql "$ECORIDE_DB" 'SELECT COUNT(*) FROM users')" "0"
verifier "inscription sans code d'invitation : refusée" \
  "$(c -o /dev/null -d "csrf_token=$T&nom=Sans&email=sans@test.invalid&code=&mot_de_passe=motdepasse-test&confirmation=motdepasse-test&cgu=1" $B/inscription.php; sql "$ECORIDE_DB" 'SELECT COUNT(*) FROM users')" "0"
c -o /dev/null -d "csrf_token=$T&nom=Testeur&email=testeur@test.invalid&code=$CODE&mot_de_passe=motdepasse-test&confirmation=motdepasse-test&cgu=1" $B/inscription.php
verifier "inscription avec code et jeton : compte créé" "$(sql "$ECORIDE_DB" "SELECT COUNT(*) FROM users WHERE email='testeur@test.invalid'")" "1"
verifier "le nouveau compte n'est pas admin" "$(sql "$ECORIDE_DB" "SELECT est_admin FROM users WHERE email='testeur@test.invalid'")" "0"
c -o /dev/null $B/deconnexion.php; rm -f "$J"
T=$(jeton $B/connexion.php)
verifier "connexion SANS jeton CSRF : pas connecté" "$(c -o /dev/null -d 'email=testeur@test.invalid&mot_de_passe=motdepasse-test' $B/connexion.php; code $B/profil.php)" "302"
verifier "mauvais mot de passe : pas connecté" "$(c -o /dev/null -d "csrf_token=$T&email=testeur@test.invalid&mot_de_passe=faux" $B/connexion.php; code $B/profil.php)" "302"
c -o /dev/null -d "csrf_token=$T&email=testeur@test.invalid&mot_de_passe=motdepasse-test" $B/connexion.php
verifier "bon mot de passe : la page profil s'ouvre" "$(code $B/profil.php)" "200"
verifier "un membre non admin ne voit pas l'administration" "$(code $B/admin.php)" "403"
verifier "un membre non admin ne voit pas la page debug" "$(code $B/debug.php)" "403"
verifier "un passager est renvoyé vers « devenir conducteur » pour publier" "$(code $B/publier.php)" "302"

echo; echo "4. Démonstration : base séparée, lecture seule"
verifier "site normal : aucun trajet (base de test vide)" "$(c $B/ | grep -c 'class="trip-card')" "0"
verifier "entrée dans la démo" "$(code $B/demo.php)" "303"
verifier "la démo affiche 16 trajets fictifs" "$(c $B/ | grep -c 'class="trip-card')" "16"
verifier "chaque carte porte le badge « Trajet fictif »" "$(c $B/ | grep -c 'badge-fictif')" "16"
verifier "le bandeau annonce la démonstration" "$(c $B/ | grep -c 'Conducteurs, trajets et prix sont fictifs')" "1"
verifier "recherche Paris → Lyon : 4 résultats" "$(c "$B/?depart=Paris&arrivee=Lyon" | grep -c 'class="trip-card')" "4"
verifier "recherche Paris → Lyon pour 3 passagers : 1 résultat" "$(c "$B/?depart=Paris&arrivee=Lyon&passagers=3" | grep -c 'class="trip-card')" "1"
verifier "le détail d'un trajet s'ouvre sans compte" "$(code "$B/trajet.php?id=1")" "200"
verifier "le bouton de réservation est désactivé" "$(c "$B/trajet.php?id=1" | grep -c 'Réservation désactivée (démo)')" "1"
verifier "le profil d'un conducteur fictif s'ouvre" "$(code "$B/profil-public.php?id=1")" "200"
verifier "en démo, le membre connecté n'a plus accès à son profil" "$(code $B/profil.php)" "302"
verifier "réserver en démo est refusé" "$(code -e "$B/trajet.php?id=1" -d 'trajet_id=1' $B/reserver.php)" "303"
verifier "s'inscrire en démo est refusé" "$(code $B/inscription.php)" "303"
verifier "envoyer le formulaire de contact en démo est refusé" "$(code -d 'message=test' $B/contact.php)" "303"
verifier "aucune réservation dans la base de démo" "$(sql "$ECORIDE_DB.demo" 'SELECT COUNT(*) FROM reservations')" "0"
verifier "aucun vrai compte dans la base de démo" "$(sql "$ECORIDE_DB.demo" "SELECT COUNT(*) FROM users WHERE email NOT LIKE '%@fictif.ecoride.invalid'")" "0"
verifier "aucun trajet fictif dans la base du site" "$(sql "$ECORIDE_DB" 'SELECT COUNT(*) FROM trajets')" "0"
verifier "aucun conducteur fictif dans la base du site" "$(sql "$ECORIDE_DB" "SELECT COUNT(*) FROM users WHERE email LIKE '%@fictif.ecoride.invalid'")" "0"
verifier "sortie de la démo" "$(code "$B/demo.php?quitter=1")" "303"
verifier "retour au site normal : les trajets fictifs ont disparu" "$(c $B/ | grep -c 'class="trip-card')" "0"
verifier "le membre retrouve son compte en sortant" "$(code $B/profil.php)" "200"

echo; echo "5. Journal du serveur"
verifier "aucune erreur ni avertissement PHP pendant les tests" "$(grep -c -i 'fatal\|warning\|notice\|deprecated\|uncaught' "$TMP/serveur.log")" "0"

echo; echo "============================================================"
echo "$OK vérifications réussies, $KO en échec."
[ "$KO" = 0 ]
