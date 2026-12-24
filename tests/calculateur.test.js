/**
 * tests/calculateur.test.js — Le calculateur d'économies, vérifié sur des cas connus
 * Lancer :   node tests/calculateur.test.js
 */
const assert = require('assert');
const { calculerEconomie } = require('../assets/js/calculateur.js');

const proche = (a, b) => Math.abs(a - b) < 0.005;
let n = 0;
function cas(nom, obtenu, attendu) {
  for (const cle of Object.keys(attendu)) {
    assert.ok(proche(obtenu[cle], attendu[cle]), `${nom} — ${cle} : attendu ${attendu[cle]}, obtenu ${obtenu[cle]}`);
  }
  n++;
  console.log('  ✓ ' + nom);
}

// Coûts au km du site : essence 0,13 € · hybride 0,09 € · électrique 0,05 €

// 20 km en essence : 20 × 0,13 = 2,60 €. À 3 dans la voiture : 2,60 ÷ 3 = 0,87 → 0,90 €.
// 2 passagers × 0,90 = 1,80 € par trajet. Sur 40 trajets : 72 €.
cas('20 km, essence, 2 passagers, un mois', calculerEconomie(20, 2, 0.13, 40), { cout: 2.6, prix: 0.9, economie: 72 });
cas('20 km, essence, 2 passagers, une fois', calculerEconomie(20, 2, 0.13, 1), { cout: 2.6, prix: 0.9, economie: 1.8 });

// 100 km en hybride : 9 €. À 2 : 4,50 € par personne. 1 passager → 4,50 €.
cas('100 km, hybride, 1 passager, une fois', calculerEconomie(100, 1, 0.09, 1), { cout: 9, prix: 4.5, economie: 4.5 });

// 465 km en électrique : 23,25 €. À 4 : 5,81 → 5,80 €. 3 passagers → 17,40 €.
cas('465 km, électrique, 3 passagers, une fois', calculerEconomie(465, 3, 0.05, 1), { cout: 23.25, prix: 5.8, economie: 17.4 });

// Tout petit trajet : 1 km en électrique = 0,05 €. Le prix conseillé ne descend pas sous 0,10 €,
// mais l'économie est plafonnée au coût réel (0,05 €) : jamais de bénéfice.
cas('1 km, électrique, 3 passagers : plafonné au coût réel', calculerEconomie(1, 3, 0.05, 1), { cout: 0.05, prix: 0.1, economie: 0.05 });

// L'économie ne dépasse jamais le coût du trajet, quel que soit le cas
for (const d of [1, 5, 20, 80, 300]) for (const p of [1, 2, 3]) for (const k of [0.05, 0.09, 0.13]) {
  const r = calculerEconomie(d, p, k, 1);
  assert.ok(r.economie <= d * k + 1e-9, `bénéfice impossible (${d} km, ${p} passagers)`);
}
n++; console.log('  ✓ aucun des 45 cas balayés ne dépasse le coût réel du trajet');

console.log(`\n${n} vérifications réussies.`);
