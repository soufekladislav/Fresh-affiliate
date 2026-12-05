=== Fresh Affiliate ===
Contributors: freshcrackers
Tags: affiliate, woocommerce, referrals, lifetime commissions
Requires at least: 6.4
Requires PHP: 7.4
Stable tag: 0.6.11
License: GPLv2 or later

Jediný referenční a lifetime provizní systém Fresh pro WooCommerce.

== Description ==

Fresh Affiliate 0.5 odděluje partnera od zákazníka. Partnerský účet vzniká pouze uživateli, který vstoupí do referenčního programu. Zákazník má samostatnou lifetime vazbu na svého prvního partnera a další nákupy se vždy připisují tomuto partnerovi.

Hlavní funkce:

* referenční odkazy, kampaně a návštěvy,
* partner = samostatný provizní účet,
* zákazník = samostatná lifetime vazba bez vytváření falešného partnera,
* přímé lifetime provize z dalších WooCommerce objednávek,
* kompatibilita s HPOS a klasickou i blokovou pokladnou,
* peněženka provizí a žádosti o výplatu,
* použití provize jako slevy podle nastavení webu,
* volitelný obchodnický portál pro závazné objednávky lifetime zákazníkům; jeho zobrazení je oddělené od samotného statusu obchodníka,
* bezpečná administrátorská migrace vztahů z Fresh Affiliate 0.4.x do nové lifetime tabulky,
* integrace s Complianz: pokud je Complianz aktivní, referenční tracking vyžaduje marketingový souhlas,
* veřejné helper API a filtry pro Fresh Sales a další Fresh pluginy, včetně uložení lifetime partnera už při affiliate poptávce před vznikem objednávky.

Fresh Affiliate je jediný zdroj pravdy pro provize a lifetime atribuci. Fresh Sales ani jiné pluginy nevytvářejí vlastní provizní vazby; používají API Fresh Affiliate.

== Správa partnerů a síťové kupóny ==

Verze 0.6.9: funkce jsou ve zdrojovém kódu; před produkční aktualizací ověřte pokladnu na stagingu.

* Správce aktivuje existujícího WordPress/Woo zákazníka jako partnera přímo v části Fresh Affiliate > Partneři, bez duplicitního účtu.
* Nepovinná individuální procentní provize partnera (0–100 %) přebíjí všechny sazby produktových kategorií. Nevyplněná hodnota zachovává dosavadní kategoriální dědění.
* Síťové kupóny jsou standardní WooCommerce procentní slevy s uloženou vazbou na právě jednoho affiliate partnera.
* Kupón se vztahuje na nové zákazníky, kteří dosud neměli zaplacenou objednávku ani jinou lifetime vazbu, a na stávající aktivní lifetime zákazníky stejného partnera.
* Kupón nelze použít na zákazníka v cizí síti, expirované lifetime vazby ani na vlastní objednávku partnera.
* Přímá atribuce kupónem je first-touch a nikdy nepřevádí existující lifetime zákazníky; testovat Classic + Store API checkout, HPOS a refundace.
* Příklad: partner 0 %, síťový kupón 10 %; slevu zákazníkovi hradí e-shop. Výchozí kupon nelze kombinovat s jinými kupóny (individual use).
* Produkční nasazení vyžaduje zátěžové QA a vydání nové verze pluginu.

== Installation ==

1. Nahrajte ZIP přes Pluginy > Instalace pluginů > Nahrát plugin.
2. Aktivujte WooCommerce a poté Fresh Affiliate.
3. Při aktualizaci z 0.4.x spusťte v administraci bezpečný převod lifetime vztahů; historie provizí a partnerské účty zůstávají zachované.
4. V Fresh Affiliate > Nastavení zkontrolujte sazbu provize. Výchozí hodnota nové instalace je 15 %.
5. Podle potřeby zapněte nebo vypněte obchodnický portál. Vypnutí skryje jen záložku Obchodník; status obchodníka, Fresh Sales, lifetime vazby a provize zůstávají aktivní.
6. Ověřte Můj účet > Referenční program a testovací objednávku přes referenční odkaz.

== Changelog ==

= 0.6.9 =
* Jednotné číslování verzí bez beta přípony a hlavičky Fresh Core.
* Aktivace existujícího uživatele jako partnera, nadřazená individuální provize a síťové kupóny.
* Oprava vytváření kupónu přes WooCommerce CRUD.


= 0.6.0-beta.2 =
* Samostatná stránka Lifetime pravidla: počet dní, zaplacené objednávky, obrat a AND/OR.
* Individuální administrátorský převod lifetime zákazníka k jinému aktivnímu partnerovi, povinný důvod, potvrzení, audit a ochrana proti souběžnému zápisu.
* Hromadný převod zákazníků mezi partnery po dávkách nejvýše 100; audit každého vztahu.
* Dříve získané i schválené provize se nepřepočítávají ani nemažou.
* Zachované aktualizace z Fresh Crackers a kompatibilita se 0.6.0-beta.1.


= 0.5.5 =
* Oddělen status obchodníka od volitelného portálu Obchodník. Portal lze skrýt bez zrušení oprávnění obchodníka pro Fresh Sales.
* Administrace umožňuje spravovat status obchodníka i při vypnutém portálu.
* Veřejné helper API `fresh_affiliate_user_is_merchant()` a `fresh_affiliate_merchant_portal_enabled()` pro bezpečné integrace dalších Fresh pluginů.
* Vypnutí portálu nemění lifetime vazby ani provizní zpracování WooCommerce objednávek.

= 0.5.4 =
* Provize podle WooCommerce kategorií produktů včetně dědění do podkategorií a kombinovaných objednávek.

= 0.5.3 =
* Sjednocené stavy provizí: Neschválená / Schválená / Zamítnutá. Legacy `unpaid` se považuje za neschválenou provizi a lze ji ručně schválit nebo zamítnout.
* Schválená provize používá samostatný stav `approved`; výplaty zůstávají pouze v Žádostech o výplatu.
* Akce Schválit / Zamítnout jsou dostupné i pro starší neschválené provize.
* Lifetime zákazníci mají našeptávací výběr nepřiřazených účtů a stále lze zadat e-mail / ID ručně.
* Chybějící první objednávka se dohledá z WooCommerce a doplní do lifetime vazby.
* V Můj účet se zobrazují skuteční přivedení lifetime zákazníci; přivedení partneři jsou oddělená sekce.


= 0.5.0 =
* Oddělená lifetime tabulka zákazník → partner.
* Zákaznický nákup už automaticky nevytváří partnerský účet.
* Automatická migrace přímých vztahů z Fresh Affiliate 0.4.x; bezpečně rozpoznané zákaznické placeholdery se skryjí z partnerů a neaktivní legacy záznamy lze ručně převést na zákazníka bez smazání účtu.
* Fresh Affiliate jako jediné API pro atribuci a provize.
* Fresh Sales může uložit lifetime partnera už při webové poptávce a bezpečně přidělit nového zákazníka obchodníkovi, ale nikdy nepřepíše existujícího lifetime partnera.
* Obchodnický modul používá skutečné lifetime zákazníky místo affiliate řádků.
* Runtime odstraněna závislost na AffiliateWP a starém `ref` trackingu.
* Complianz marketingový souhlas je respektován automaticky.
* Přidány filtry pro způsobilost objednávky, sazbu a provizní základ.
* Výchozí sazba čisté instalace 15 %. Stávající sazba při upgradu se záměrně nepřepisuje.

= 0.4.1 =
* Volitelný obchodnický modul s globálním přepínačem.
* Produktový katalog a závazné objednávky lifetime zákazníkům.

= 0.5.2 =
* Provize mají obchodní stavy Neschválená / Schválená / Zamítnutá; výplaty jsou vedené odděleně.
* Nové provize čekají na ruční schválení správce.
* Lifetime zákazníka lze ručně přiřadit aktivnímu partnerovi, pokud ještě žádnou vazbu nemá.
* Žádost o výplatu předvyplní maximální dostupnou částku a server nepovolí překročení zůstatku.


== 0.6.0-beta.1 ==
- Nastavitelné roční kvalifikační podmínky lifetime vztahů po zákaznících: počet uhrazených objednávek, obrat, AND, OR.
- Ochranné období po aktivaci pravidla a po registraci; bez změny historických provizí.
- Expirace vazby umožňuje převod až na nové uhrazené referenční objednávce.
- Audit událostí expirace/převodu lifetime.
- Vlastní update z Fresh Crackers přes Update URI + SHA-256, nezávisle na Fresh Community.


= 0.6.10 – integrační testovací vydání =
Správa partnerů a lifetime vazeb, ochrana identity a zákaz vlastních síťových slev.
Instalace: aktualizace stávajícího pluginu, beze změny názvu adresáře. Nejdříve ověřit na stagingu.

== 0.6.11 ==

* Nabídka sdílení: TikTok zkopíruje stejný referenční odkaz a nabídne otevření TikToku. Nejde o přímé publikování videa ani garantovaný klikací odkaz v příspěvku. Zachováno Facebook, LinkedIn, WhatsApp i sdílení na komunitní zdi.
