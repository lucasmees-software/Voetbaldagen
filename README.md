# Jeugdvoetbaldagen – beheersysteem

Interne PHP/MySQL-omgeving voor de organisatie en kaderleden. De openbare inschrijving blijft bij het bestaande inschrijfsysteem; deelnemers worden via een CSV-bestand geïmporteerd.

## Wat is aangepast

- Nieuw startscherm met kerncijfers en snelkoppelingen.
- Navigatie opnieuw ingedeeld rond dagelijkse beheertaken.
- Inloggen verplicht gemaakt voor beheerpagina's.
- Gebruikersbeheer blijft alleen toegankelijk voor beheerders.
- CSRF-controle toegevoegd aan beheeracties en formulieren.
- Importpagina verduidelijkt met testimport als veilige standaard.
- Automatische vaste teamindeling probeert leeftijden en keepervoorkeuren te verdelen; opgeslagen teamwensen worden waar mogelijk meegenomen. Daarna kan de organisatie handmatig schuiven.
- Broodjespagina gebruikt de bestaande kolommen `broodje1`, `broodje2`, `krentenbol` en `vrijdag_keuze`; de code voert geen CREATE- of ALTER-statements uit.
- Kaderleden kunnen optioneel aan een basisteam worden gekoppeld via de bestaande tabel `kaderlid_toewijzing`.
- Activiteitsscores, gedragspuntaftrek, Koning Voetbal-uitsluiting en teamwensen worden per editie in een afgeschermd JSON-bestand opgeslagen, zodat de database ongewijzigd blijft.
- Teamwensen worden bij automatisch indelen zoveel mogelijk gevolgd als de teamcapaciteit dat toelaat.
- Kledinglijst-export gebruikt de bestaande kledingmaten en berekent deelnamehistorie uit bestaande inschrijvingen.
- De navigatie verwijst naar één centrale pagina voor toernooiteams, wedstrijdplanning en veldindeling; de losse dubbele route is niet meer als hoofdmenu-item zichtbaar.
- Oude deelnemer-inschrijfroutes verwijzen door naar CSV-import.

## Installatie

1. Plaats de map `voetbaldagen` in de webroot.
2. Stel de database-instellingen in via `DB_HOST`, `DB_NAME`, `DB_USER` en `DB_PASSWORD`.
3. Gebruik de bestaande database met de tabellen die de applicatie verwacht.
4. De applicatie gebruikt de bestaande rollen `BEHEERDER` en `KADERLID`; er is geen databasemigratie nodig. In de aangeleverde export staat nog geen beheerderaccount. Maak daarom een beheerderaccount via de CLI met een e-mailadres dat nog niet in gebruik is.
5. Maak alleen wanneer er nog geen account bestaat het eerste beheerderaccount via de CLI met `Scripts/maak-admin.php`.
6. Verwijder `Scripts/maak-admin.php` van de webserver nadat het eerste account is aangemaakt.

## CSV-import

De import verwacht minimaal `roepnaam`, `achternaam` en `geboortedatum`. Dubbele regels in hetzelfde bestand worden herkend. Als de CSV `lidnummer`, `lidnummer_oud`, `oud_lidnummer` of `oude_lidnummers` bevat, worden deze als historische aliassen gekoppeld in `data/organisatie.json`. Conflicten komen op `Pages/Lidnummers.php` terecht om handmatig te controleren. De testmodus staat standaard aan.

## Grenzen door de bestaande database

Er zijn bewust geen tabellen of kolommen toegevoegd of aangepast. De volgende gegevens staan niet in de aangeleverde database en kunnen daarom niet als normale databasevelden worden opgeslagen:

- Lidnummers worden als historische aliassen in `data/organisatie.json` bijgehouden als ze in de CSV staan. Meerdere nummers kunnen naar dezelfde deelnemer verwijzen. Een nummer dat al aan afwijkende persoonsgegevens is gekoppeld, wordt als controlepunt overgeslagen.
- De database bevat geen IBAN, factuurbedrag of betaalstatus. Een echte e-Boekhouden-import kan daarom niet betrouwbaar worden opgebouwd zonder het gewenste importvoorbeeld en de ontbrekende gegevens.
- De teamwensen, gedragspuntaftrek en activiteitsscores staan in `data/organisatie.json`, niet in MySQL. Zorg dat deze map schrijfbaar is en niet rechtstreeks via de webserver bereikbaar is. De meegeleverde `.htaccess` blokkeert toegang bij Apache; bij Nginx moet dezelfde map ook in de serverconfiguratie worden afgeschermd.

## Controle

Alle PHP-bestanden zijn gecontroleerd met `php -l`. De applicatie is niet gekoppeld aan een live database in deze werkomgeving; databasequeries en imports moeten daarom nog op de eigen testdatabase worden getest.

## Teamindeling

De pagina `Pages/Indelen.php` maakt een vaste teamindeling voor de hele week. Het kaderlid stelt het maximumaantal deelnemers en het streefmaximum keepers per team in. De verdeling probeert teams qua grootte en leeftijd te balanceren en keepers te spreiden. Daarna kunnen deelnemers handmatig naar een ander team worden verplaatst. Teamwensen worden meegenomen als daar binnen de teamcapaciteit ruimte voor is.
