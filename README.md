# Csomagpiac for PrestaShop

A Csomagpiac szállítási integráció PrestaShop 8 és 9 webáruházakhoz. A WooCommerce bővítmény funkcióit hozza
PrestaShopba: szállítási módok és árazás, térképes csomagpontválasztó a pénztárban, egy kattintásos címke,
tömeges műveletek, küldeménykövetés és státusz szinkron.

**Felhasználói útmutató:** [docs/Csomagpiac-for-PrestaShop-1.1-telepitesi-utmutato.pdf](docs/Csomagpiac-for-PrestaShop-1.1-telepitesi-utmutato.pdf)

## Funkciók

- Szállítási módok PrestaShop szállítóként: DPD és MPL házhozszállítás, DPD csomagpont, Foxpost csomagautomata /
  csomagpont (Packeta Z-BOX és Z-Pont is), MPL PostaPont, csomagautomata és postán maradó, Pannon XP nagycsomag,
  Packeta házhoz és átvevőpont külföldre. A szállítók a modul beállításaiból jönnek létre és frissülnek; logó,
  zónák, vásárlói csoportok a PrestaShop szállító szerkesztőjében módosíthatók.
- Árazás módonként: alapár, súly- és kosárérték-sávok („e fölött → díj”), ingyenes szállítás értékhatártól,
  maximális kosársúly, utánvét díja (a szállítási díjhoz adva, a fizetési módnál kiírva), adószabály, bruttó/nettó
  árak. A PrestaShop „ingyenes szállítás” határai is érvényesek.
- Térképes csomagpontválasztó (Leaflet + OpenStreetMap vagy saját csempeszolgáltató) a szállítási lépésben:
  keresés irányítószámra, településre, címre, saját helyzet, nyitvatartás. A pontokat a bolt naponta letölti, így a
  pénztár gyors, és az API token nem kerül a böngészőbe.
- A rendelés nem adható le csomagpont nélkül (a pénztárban és szerveroldalon is ellenőrizve); a kiválasztott pont
  megjelenik a visszaigazoló e-mailben, a vásárlói fiók rendelés részleteinél és az admin rendelés oldalon.
- Packeta szabályok: célország szerinti módok, 15 kg-os korlát, utánvét csak ahol a szolgáltatás engedi (máshol az
  utánvétes fizetési mód nem jelenik meg).
- Admin rendelés panel (rendelés oldal): címke vagy csak adatküldés, felvételi cím, utánvét felülírása, biztosítás,
  több csomag, automatából feladás, csomagméret, Pannon XP dobozok, csomagpont módosítása térképen, státusz és
  követési események, törlés.
- „Csomagpiac küldemények” lista (Rendelések menü): szűrés, tömeges címke / adatküldés folyamatjelzővel,
  összevont nyomtatás (A6 vagy 4 címke A4-en), státuszfrissítés.
- Automatikus státusz szinkron cron URL-lel (vagy a cronjobs modullal), rendelésstátusz-leképezés, követési link
  üzenetként a vásárlónak.
- Napló az adminban (letölthető), teszt mód a Csomagpiac demó rendszeréhez, magyar és angol felület.
- Frissítésjelzés: 12 óránként megnézi a GitHub legutóbbi kiadását; új verziónál sáv a Vezérlőpulton, a
  beállításoknál és a küldeménylistán.

## Követelmények

- PrestaShop 8.0 vagy újabb (tesztelve: 9.2.1, Hummingbird téma)
- PHP 8.0 vagy újabb (tesztelve: 8.3), `curl`, `json`, `mbstring`, `zip`
- Csomagpiac ügyfélfiók és API token
- A pontok és a státuszok automatikus frissítéséhez percenként / óránként hívott cron URL

## Telepítés röviden

1. `php tools/build.php` → `dist/csomagpiac-1.1.0.zip` (vagy töltsd le a kiadásból).
2. Admin: **Modulok → Modulkezelő → Modul feltöltése** → a zip kiválasztása.
3. A modul **Konfigurálás** oldalán: API token, teszt mód, **Kapcsolat ellenőrzése**, csomagpontok letöltése,
   szállítási módok árazása.
4. A cron URL beállítása a tárhelyen (a Beállítások → Követés és státuszok fülön látható).

A részletes leírás a PDF útmutatóban van.

## Kiadás

`php tools/build.php`, majd `gh release create vX.Y.Z dist/csomagpiac-X.Y.Z.zip docs/…pdf`. A boltok a `tag_name`
(`vX.Y.Z`) és a `csomagpiac-X.Y.Z.zip` csatolmány alapján jelzik az új verziót, ezért ezek formája nem változhat.
A frissítésjelzéshez a repónak publikusnak kell lennie (a GitHub API hitelesítés nélkül kérdezi le).

## Fejlesztés

```
csomagpiac/                 a modul (ez kerül a zipbe, csomagpiac/ mappával)
  csomagpiac.php            modul osztály: telepítés, hookok, szállítási díj
  controllers/admin/        Rendelések > Csomagpiac küldemények, admin AJAX műveletek, címke letöltés
  controllers/front/        pénztár végpontok (pontok, választás), cron
  src/                      közös könyvtár (API kliens, szállítók, küldemények, pontok, címkék, admin oldalak)
  views/                    sablonok, JS (pontválasztó, pénztár, admin), CSS, Leaflet
  lang/                     magyar és angol szövegek
  lib/                      FPDF és FPDI (címkék összevonása)
tests/run.php               függőség nélküli egységtesztek (php tests/run.php)
tools/build.php             telepítőcsomag készítése a dist/ mappába
tools/render-guide.js       az útmutató PDF-je a docs/guide.html-ből (Chrome + pdftotext)
docs/                       felhasználói útmutató (HTML forrás, képek, PDF)
```

Fejlesztéshez a `csomagpiac/` mappa a bolt `modules/` mappájába linkelhető (Windows: `mklink /J`).
Verzióemeléskor a `csomagpiac.php` (`$this->version`) és a `src/Csomagpiac.php` (`VERSION`) értéke egyezzen –
a build ezt ellenőrzi. JS/CSS módosítás után a téma eszköz-gyorsítótárát (`themes/<téma>/assets/cache`) üríteni
kell, ha a CCC be van kapcsolva.

## Harmadik fél kódja

- [FPDF](http://www.fpdf.org/) és [FPDI](https://www.setasign.com/fpdi) – címkék összevonása (licencük a
  `csomagpiac/lib` mappában).
- [Leaflet](https://leafletjs.com/) és Leaflet.markercluster – térkép a csomagpontválasztóban.

## Licenc

MIT – lásd a [LICENSE](LICENSE) fájlt (a modul mappájában is megvan, így a telepítőcsomagba is bekerül). A mellékelt
külső könyvtárak a saját licencük alatt állnak (FPDF: saját megengedő licenc, FPDI: MIT, Leaflet: BSD-2-Clause,
Leaflet.markercluster: MIT).
