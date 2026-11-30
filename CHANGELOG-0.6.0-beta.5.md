# Fresh Affiliate 0.6.0-beta.5

- Minimální vlastní úhrada v košíku a checkout Blocks se nyní zobrazuje dynamicky z `fresh_affiliate_settings.minimum_checkout_payment` (nikoli pevně 1 Kč).
- Rozbalovací infobox vysvětluje minimum jako pravidlo programu a neuvádí neověřenou zákonnou povinnost.
- Procentní affiliate provize zahrnuje část objednávky uhrazenou dříve vydělaným provizním kreditem.
- Jiné slevové kupony stále snižují provizní základ; samostatně se respektují sazby kategorií, nastavení DPH a dopravy. Pokud je více různých kuponů, část provizního kuponu se rozpočte poměrně přes slevy položek (WooCommerce neukládá přesné per-item rozdělení kuponů).
- Odstraněn limit vypočtené provize podle částky doplacené zákazníkem.
- DŮLEŽITÉ: Provizní kredit je stále implementován jako WooCommerce coupon (slevový kupon). Z účetního/daňového hlediska je nutné odděleně prověřit zamýšlené použití provizí jako platebního prostředku; tento release mění provizní výpočet, nikoli fakturační/DPH základ Woo.
- Fresh Shop Flow, Fresh Community a platební brány beze změny.
