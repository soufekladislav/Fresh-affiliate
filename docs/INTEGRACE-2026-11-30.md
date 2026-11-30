# Adrenaline Race – integrační testovací vydání

Vychází z nasazených zdrojových kódů `ar-pluginy.zip`. Tři pluginy se společným panelem správy členů, bez změny dodavatelů, ostatních pluginů nebo nové databáze uživatelů.

## Balíčky

- Fresh Community 0.2.21 (`ar-community/ar-community.php`)
- Fresh Affiliate 0.6.10 (`fresh-affiliate/fresh-affiliate.php`)
- Fresh Event 0.2.1 (`fresh-event/fresh-event.php`)

Každý podadresář obsahuje instalační ZIP a `manifest.json` s SHA-256. Balíčky jsou určené nejprve pro testovací kopii webu; manifesty zatím nepublikovat na produkční distribuční FTP. Instalovat jako aktualizaci stávajícího pluginu, nikoli odinstalovat. Zachovat technické názvy adresářů. Před instalací záloha databáze a souborů všech tří pluginů; aktualizovat v jedné servisní relaci, Affiliate → Event → Community. Vyčistit objektovou a stránkovou cache a ověřit verze v administraci. U Eventu je první aktualizace ruční (starý plugin nemá nový aktualizační klient). Nový updater používá samostatnou složku `fresh-event/` na centrální distribuci. Po ověření lze do FTP nahrát ZIPy a pak jejich manifesty. Nemíchat manifest z jiné sestavy.

## Změny

### Community
- Centrální panel Fresh Community → Členové komunity: rychlá editace profilu; detail Profil a síť, Obsah, Objednávky, Affiliate, Lifetime, Eventy (záložky integrací jen při přítomnosti modulů). Změny účtu, přátelství a obsahové oprávnění zůstávají oddělené od obchodních vazeb. Starší článek lze přiřadit s uvedením důvodu a potvrzením autorství; vzniká audit v meta článku. Admin vytvoří koncept v nativním editoru.
- Vlastní článek lze upravit bez knihovny médií; jen titulní obrázek přes samostatný upload, maximálně 8 MB, JPG/PNG/WebP/GIF. Formátování textu a odkazy, bez nových vložených médií. Stávající média se nemažou: legacy blokový/HTML obsah se edituje jako HTML a chráněné značky musí zůstat stejné; komplikovaný starší obsah může vyžadovat redakci. Člen s veřejným profilem publikuje ihned, individuálně lze publikování pozastavit. Skryté či moderované články se úpravou automaticky nezveřejní. Výběr kategorie pro nový článek omezen na nastavenou větev magazínu; při editaci lze ponechat stávající kategorie.
- Jednotná karta sdíleného místního obsahu: články, produkty, stránky, eventy; náhled z existujícího zdroje, produktová galerie jako záložní obrázek. Obnoven bridge Fresh Affiliate do komunitní zdi. U starých textových URL se obrázek znovu načte, pokud lze z odkazu najít veřejný původní obsah. Externí odkazy bez vzdáleného stahování obrázků; historické příspěvky bez URL ani ID nelze spolehlivě obnovit bez databáze.
- Zeď: prioritní mix 6/4/3/2 položek (síť, veřejné, nové články, starší obsah) na 15, kde je dost obsahu; náhradní obsah při prázdných skupinách, bez duplicit, časová hranice 30 dní. Stabilní snapshot 30 minut, nejvýše 750 položek / 50 stran za relaci, znovu ověřovaná viditelnost. Prioritizace je časová a vztahová, nikoli AI; nastavení vah v administraci a zájmová personalizace nejsou v tomto vydání přidány.

### Affiliate
- Aktivace partnera (samostatně i administrátorem) zachovává existující lifetime partnera; registrace nevymění vazbu kvůli novému cookie. Nadřazená partnerská evidence se doplňuje pouze pokud prázdná. Stávající pravidla případného vypršení lifetime vazby zůstávají zachována.
- Aktivní partner nemůže použít síťový slevový kupón pro svůj nákup, ani kupón původního lifetime partnera. Běžné marketingové kupóny WooCommerce nejsou změněné. Již získaný provizní kredit lze použít k placení podle existujících pravidel a limitů. Vlastní provize z nákupu se nevytvoří; oprávněná provize původního partnera zůstává.
- Čtení vazeb při ověřování kupónu bez jejich přepisování; identita registrovaného zákazníka je určena WP účtem, ne libovolným fakturačním e-mailem. Převody pouze potvrzenou administrátorskou operací s kontrolou generace a důvodem. Samostatná sazba 0 % zůstává validní, prázdná hodnota = dědit.
- Panel člena: aktivace a nastavení partnera, sazba, status obchodníka, provize a dostupný kredit, lifetime partner a zákazníci, explicitní přiřazení/převod. Pokročilá správa výplat a kupónů odkazuje na původní moduly; bez duplikace účetnictví.

### Event
- Člen s komunitním profilem může vytvořit organizátora a event (koncept nebo odeslání ke schválení). Soukromý zákaznický účet bez komunitního profilu nemá nové oprávnění. Bez Community zůstává samostatný eventový workflow pro přihlášené uživatele.
- Člen nesmí z frontendu měnit již publikovaný event; cena, termín a další úpravy po publikaci přes administrátora. Admin z detailu člena vytvoří koncept eventu jeho jménem a použije nativní editor WooCommerce. Uživatel nemůže upravovat cizí event ani běžný produkt vydávající se za event.
- Oprava typové chyby při přidání obyčejného produktu do košíku s prázdným ID varianty. Přehled organizovaných eventů, účastníků a vstupenek člena, odkazy na nativní finance.

## Kontroly před produkcí

Provedeny syntaktické kontroly PHP 8.4 a JavaScriptu, izolované testy logiky a kontrola integrity ZIPů. Výpis v TESTY.txt. Testy WordPressu, WooCommerce a prohlížeče v reálném prostředí nebyly provedeny.

1. Záloha a testovací kopie; tři pluginy aktivovat bez duplicitních adresářů. Ověřit frontendy, admin a logy.
2. Tři účty A/B/C: A partner, B jeho lifetime zákazník, C jiný partner. Změny přátelství i registrace B do affiliate s cookie C nesmí přepsat A. Ověřit provizi z B pro A, síťové kupóny a wallet v klasické i blokové pokladně; běžný produkt a varianty, refundace, výplaty.
3. Veřejný člen vytvoří a upraví článek, nahraje titulní obrázek; zkusit cizí ID, změnit viditelnost, vložit HTML obrázek, vyzkoušet legacy článek, zkontrolovat knihovnu médií, zachování ID/URL/kategorií.
4. Sdílet konkrétní produkt a článek jako aktivní partner přes původní tlačítko i vloženým URL; ověřit obrázek, odkaz, referenční parametr, mobil, viditelnost veřejný/síť/soukromý. Změnit viditelnost originálu, odebrat přátelství během scrollování, ověřit zákaz zobrazení dalšího obsahu.
5. Event: organizátor založí koncept a odešle, admin schválí a změní cenu, organizátor se pokusí upravit publikovaný event. Prodej vstupenky, QR, kapacita, refundace, platba, vyúčtování. Otestovat i existující organizátorské profily a běžné nákupy.
6. Admin: proklik detailu člena, změna údajů, affiliate, potvrzený lifetime převod, přiřazení článku, založení eventu, přehled objednávek a vstupenek. Ověřit stránkování, oprávnění a rychlost. Články a objednávky se upravují nativně, pokročilé finance a kupóny v původních modulech.
7. Ověřit aktualizace z FTP při další verzi. Samotné PHP/JS kontroly nejsou důkazem úspěšného nasazení.

## Omezení dodávky

Změny jsou připravené v lokálních ZIPech. GitHub repozitáře ani FTP nebyly přepsány; přímý přístup z build prostředí k GitHubu selhal a konektor nemá přímý přenos lokálních binárních balíčků. Nejde o potvrzenou produkční verzi. Původní archiv zůstává nedotčený.
