# Jeugdvoetbaldagen – beheersysteem

## Wat is aangepast in deze controleversie

- Inloggen gebruikt nu een daadwerkelijke `Account::inloggen()`-methode met `password_verify()`, controle op actief account en controle van de accountrol.
- Zelfregistratie via een rechtstreeks POST-verzoek is uitgeschakeld. Accounts worden door een beheerder aangemaakt of via de CLI-kaderlid-bootstrap gekoppeld.
- Beheerpagina's vereisen een ingelogd account met de rol `KADERLID` of `BEHEERDER`. `Gebruikers.php` blijft alleen voor `BEHEERDER`.
- De deelnemerspagina gebruikt de bestaande sessiesleutel `account_rol` via de centrale rechtencontrole. De eerdere controle op de niet-bestaande sessiesleutel `rol` is verwijderd.
- Deelnemers kunnen per rij een uitklapbaar overzicht met alle kolommen uit de tabel `deelnemer` bekijken.
- Er is een centrale editie-selectie toegevoegd. De gekozen editie wordt in de sessie bewaard en gebruikt door dashboard, teamindeling, kaderlidtoewijzingen, activiteiten, import, toernooibeheer, wedstrijden, scores en exports.
- De pagina `Pages/Edities.php` toont aantallen en uitslagen van de geselecteerde editie.
- Er zijn duidelijk gelabelde fictieve voorbeeldresultaten voor 2023, 2024 en 2025 toegevoegd, 
- De exportpagina bevat geen lorem-ipsumtekst meer en doet geen belofte van een e-Boekhouden-export zolang de exacte importkolommen niet bekend zijn.
- Relatieve database- en navigatie-includes zijn waar aangetroffen omgezet naar `__DIR__`-paden.

## Database controleren

Voer vanuit de projectmap uit:

```bat
php Scripts/controleer-database.php
```

Dit controleert alleen de structuur van de database (tabellen, kolommen en het type van `wedstrijd.status`). Er worden geen namen, e-mailadressen of andere persoonsgegevens getoond. De uitvoer helpt om databaseproblemen te vinden, bijvoorbeeld wanneer de statuskolom de waarde `LIVE` niet toestaat.

## Test-edities toevoegen

De demo-edities worden niet automatisch aangemaakt. Zo komen testgegevens niet onverwacht in een echte database terecht.

Voer in Laragon vanuit de projectmap in Windows CMD uit:

```bat
set JVD_SEED_DEMO_EDITIONS=1
php Scripts/maak-test-edities.php
```

In PowerShell:

```powershell
$env:JVD_SEED_DEMO_EDITIONS = "1"
php Scripts/maak-test-edities.php
```

Het script is alleen via CLI uitvoerbaar, controleert eerst de verwachte kolommen van tabel `editie`, en maakt geen dubbele edities aan. Het voegt alleen de editie-records toe. De historische ranglijsten en statistieken van de edities met `DEMO` in de naam komen uit `data/demo-resultaten.json` en zijn fictieve voorbeeldcijfers. Ze zijn dus niet opgeslagen als echte deelnemers of wedstrijden in de operationele tabellen.


## Belangrijke installatie-opmerking

Maak eerst een back-up van de projectmap en database. Importeer daarna de projectbestanden. Voer het test-edities-script alleen uit op je lokale testdatabase.

## Wat is technisch gecontroleerd

- Alle PHP-bestanden in deze versie zijn met `php -l` gecontroleerd.
- De account-login, rolcontrole, editie-selectie en demoresultaten zijn statisch nagekeken.
- Er is geen database-export (`.sql`) meegeleverd in de ZIP. Daarom konden de SQL-query's niet tegen de echte MySQL-tabellen worden uitgevoerd en kon geen volledige browser-/database-integratietest worden gedaan.
- De CSV-import, broodjesopslag, echte wedstrijdstatussen, scoregeschiedenis, teamindeling en exports moeten op de eigen Laragon-database worden getest.

## Beveiliging en privacy

De applicatie verwerkt gegevens van minderjarige deelnemers. Gebruik alleen kaderlidaccounts, beperk toegang tot persoonsgegevens, gebruik testdata voor tests en deel geen database-export met echte persoonsgegevens. De map `data` bevat Apache-afscherming via `.htaccess`; bij Nginx moet de map ook in de serverconfiguratie worden geblokkeerd.
