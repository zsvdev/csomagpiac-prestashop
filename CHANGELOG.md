# Változások

## 1.1.0 – 2026-12-04

- Frissítésjelzés: a modul 12 óránként megnézi a GitHubon (zsvdev/csomagpiac-prestashop) a legutóbbi kiadást. Ha újabb verzió van, a Vezérlőpult, a beállítások és a „Csomagpiac küldemények” oldal tetején sáv jelenik meg letöltési linkkel. Kikapcsolható: Általános fül → Frissítések keresése; ugyanitt az „Ellenőrzés most” gomb.

## 1.0.1 – 2026-12-04

- A csomagok saját PrestaShop forrással (sourceId 10) mennek a Csomagpiacba, így a portálon „PrestaShop · <bolt>” jelenik meg „WooCommerce · <bolt>” helyett. Ha a Csomagpiac rendszer még nem ismeri ezt a forrást, a modul automatikusan a korábbi közös webshop forrással küldi a csomagot.

## 1.0.0 – 2026-12-04

Első kiadás PrestaShop 8 és 9 webáruházakhoz, a Csomagpiac for WooCommerce 2.x funkcióival.

- Szállítási módok PrestaShop szállítóként: DPD, MPL, Foxpost (Packeta Z-BOX / Z-Pont), Pannon XP, Packeta (külföld).
- Árazás: alapár, súly- és kosárérték-sávok, ingyenes határ, súlykorlát, utánvét díja, adószabály.
- Térképes csomagpontválasztó a pénztárban és az adminban; napi pontszinkron.
- A rendelés pont nélkül nem adható le; a pont az e-mailben és a vásárlói fiókban is megjelenik.
- Rendelés panel, „Csomagpiac küldemények” lista, tömeges címke / adatküldés / nyomtatás / státuszfrissítés.
- Státusz szinkron cron URL-lel, rendelésstátusz-leképezés, követési link üzenetként.
- Napló, teszt mód, magyar és angol nyelv.
