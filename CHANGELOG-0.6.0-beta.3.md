# Fresh Affiliate 0.6.0-beta.3

- Samostatný hook `delete_user` odstraňuje aktivní lifetime vazby a interní affiliate členství i bez Fresh Community.
- Affiliate bez finanční historie: zruší partnera, návštěvy, původní vazby a nefakturační audit při odstranění WP účtu.
- Affiliate s finanční historií: deaktivuje partnerský účet, odstraní aktivní přiřazení, zachová interní účetní identifikátor a účetní historii (referrals, wallet, payouts, merchant orders, Woo objednávky).
- Uvolní přiřazení zákazníka v lifetime tabulce, aby opětovná registrace stejné e-mailové adresy nezačínala ve staré síti.
- Přímí podřízení partneři zůstávají členy, ale nemají už odstraněného rodiče.
- Žádné zásahy do výpočtu provizí, provizních sazeb, pravidel lifetime, ani referenčních URL.
