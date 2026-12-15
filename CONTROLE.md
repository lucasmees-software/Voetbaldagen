# Controle en wijzigingen

## Aangesloten op bestaande database
- De SQL-export van `voetbaldagen_horst` is gebruikt als leidraad.
- Er zijn geen tabellen, kolommen, indexen of database-rollen gewijzigd.
- De applicatie gebruikt de bestaande rollen `BEHEERDER` en `KADERLID`; de oude rolmigratie is verwijderd.
- Gebruikersbeheer is afgestemd op de bestaande accountkolommen en rolwaarden.
- Broodjesbestellingen gebruiken de bestaande kolommen `broodje1`, `broodje2`, `krentenbol` en `vrijdag_keuze`. De oude code met afwijkende kolomnamen en automatische schemawijzigingen is vervangen.
- Kaderlid-teamkoppelingen gebruiken de bestaande tabel `kaderlid_toewijzing`.
- Teamwensen, gedrag, activiteitsscores en historische lidnummeraliassen worden in `data/organisatie.json` opgeslagen.
- De map `data` bevat Apache-afscherming via `.htaccess`; bij Nginx moet de map ook in de serverconfiguratie worden geblokkeerd.
- Een kledinglijst-export is toegevoegd; deelnamehistorie wordt berekend vanuit de bestaande inschrijvingen.
- De navigatie verwijst naar één centrale toernooibeheerpagina in plaats van twee dubbele hoofdmenu-items.

## Uitgevoerde controles
- Alle PHP-bestanden zijn gecontroleerd met `php -l`; geen syntaxfouten gevonden.
- Er staan geen `CREATE TABLE`- of `ALTER TABLE`-opdrachten meer in de applicatiecode.
- De SQL-query voor het koppelen van wedstrijddeelnemers is aangepast aan de verplichte kolom `editie_toernooi_id`.

## Nog te testen op de eigen server
- Databaseverbinding en alle queries tegen de live MySQL-database.
- CSV-import met een echte voorbeeldexport en de daadwerkelijke kolomnamen.
- Opslagrechten en afscherming van de map `data`.
- Lunchbestellingen, teamindeling, kaderlidkoppelingen, scores en exports in de browser.
- Visuele controle op desktop en mobiel.

## Bewuste grenzen
- De database bevat geen IBAN, factuurbedrag of betaalstatus en er is geen e-Boekhouden-importvoorbeeld aangeleverd. Daarom is geen onbetrouwbare boekhoudexport toegevoegd.
- De gedragspuntaftrek en Koning Voetbal-uitsluiting worden geregistreerd, maar er is geen totaalscore/prijzenlijst over alle onderdelen gedefinieerd.
