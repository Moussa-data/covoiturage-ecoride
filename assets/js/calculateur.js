/* ============================================================
   EcoRide — calculateur "Vous conduisez déjà ce trajet ?"
   coût du trajet  = distance × coût au km (selon la voiture)
   prix conseillé  = coût / (passagers + conducteur), arrondi aux 10 centimes
   économie        = prix conseillé × passagers × nombre de trajets,
                     jamais plus que le coût réel (pas de bénéfice)
   Le montant "défile" jusqu'à sa nouvelle valeur (sauf si l'utilisateur
   a demandé moins d'animations).
   ============================================================ */

/**
 * Le calcul lui-même, sans rien toucher à la page : on peut donc le tester
 * avec des cas connus (voir tests/calculateur.test.js).
 *   distance  en km · passagers (1 à 3) · parKm = coût au km de la voiture
 *   trajets   = nombre de trajets comptés (1, ou 40 pour un mois d'allers-retours)
 */
function calculerEconomie(distance, passagers, parKm, trajets) {
  const cout = distance * parKm;
  const prix = Math.max(0.1, Math.round((cout / (passagers + 1)) * 10) / 10);
  // On plafonne au coût du trajet : en covoiturage, pas de bénéfice
  const economie = Math.min(prix * passagers, cout) * trajets;
  return { cout: Math.round(cout * 100) / 100, prix: prix, economie: economie };
}
// Rend la fonction disponible pour les tests lancés avec Node (sans effet dans le navigateur)
if (typeof module !== 'undefined') { module.exports = { calculerEconomie: calculerEconomie }; }

(function () {
  if (typeof document === 'undefined') return;
  const km = document.getElementById('calcKm');
  if (!km) return;

  const kmAffiche = document.getElementById('calcKmAffiche');
  const montant   = document.getElementById('calcMontant');
  const periode   = document.getElementById('calcPeriode');
  const label     = document.getElementById('calcLabel');
  const prixEl    = document.getElementById('calcPrix');
  const coutEl    = document.getElementById('calcCout');
  const reduit    = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  const valeur = (nom) => Number(document.querySelector('input[name="' + nom + '"]:checked').value);
  const euros  = (n) => (Math.abs(n - Math.round(n)) < 0.001 ? String(Math.round(n)) : n.toFixed(2).replace('.', ',')) + ' €';

  let actuel = 0;
  let animation = null;

  function defiler(cible) {
    cancelAnimationFrame(animation);
    if (reduit) { montant.textContent = Math.round(cible); actuel = cible; return; }
    const depart = actuel, debut = performance.now(), duree = 450;
    const pas = (t) => {
      const p = Math.min(1, (t - debut) / duree);
      const ease = 1 - Math.pow(1 - p, 3);
      actuel = depart + (cible - depart) * ease;
      montant.textContent = Math.round(actuel);
      if (p < 1) animation = requestAnimationFrame(pas);
    };
    animation = requestAnimationFrame(pas);
  }

  function calculer() {
    const distance  = Number(km.value);
    const passagers = valeur('calcPassagers');
    const parKm     = valeur('calcVoiture');
    const trajets   = valeur('calcFrequence');

    const r = calculerEconomie(distance, passagers, parKm, trajets);
    const economie = r.economie;

    kmAffiche.textContent = distance;
    prixEl.textContent = euros(r.prix);
    coutEl.textContent = euros(r.cout);
    label.textContent  = 'Vous économisez environ';
    periode.textContent = trajets === 1 ? 'sur ce trajet' : 'par mois (20 jours, aller-retour)';
    defiler(economie);
  }

  document.querySelectorAll('#calculateur input').forEach((el) => el.addEventListener('input', calculer));
  calculer();
})();
