# Fresh Affiliate 0.6.0-beta.6

- Rozbalovací infobox: **interní pravidlo e-shopu** (název z nastavení webu), minimální úhrada automaticky ze správního nastavení `minimum_checkout_payment`; nejde o zákonem předepsaný doplatek.
- Věrnostní/provizní kredit se odečítá z **konečné ceny zboží včetně případné DPH**. U neplátce DPH je zákaznickou cenou konečná prodejní cena bez samostatné DPH na dokladu.
- Pro případy, kdy WooCommerce počítá DPH, se interně odděluje požadovaný kredit včetně daně od nominální hodnoty kupónu. Po přepočtu košíku se kredit srovná se skutečným snížením celkové ceny; nesmí se z peněženky odečíst méně než zákazník získal slevou. Pokud nelze částky bezpečně sladit, kupón se nepoužije.
- Výpočet affiliate provize zůstává podle beta.5: zahrnuje i zboží hrazené provizním kreditem, ostatní kupóny jsou standardní slevy; nadále platí nastavení provizních sazeb, dopravy a režimu `Vyloučit DPH`.
- **Daňová poznámka:** Kredit je v této verzi stále technicky realizován jako WooCommerce kupón, a nikoli jako účetní platba. Účtování výplat, provizí a DPH vyžaduje zvláštní účetní posouzení.
- Fresh Community, Fresh Shop Flow, Stripe a jiné platební brány beze změny.
