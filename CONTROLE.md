# Controleverslag – Jeugdvoetbaldagen

## Gevonden problemen en uitgevoerde correcties

### 1. Login was niet compleet
`Scripts/AccountActie.php` riep `Account::inloggen()` aan, maar die methode bestond niet in `Classes/Account.php`. Daardoor kon het loginproces een fatale fout geven. De methode is toegevoegd met:
- zoeken op e-mailadres;
- controle of het account actief is;
- `password_verify()` voor wachtwoordcontrole;
- toegestane rollen `KADERLID` en `BEHEERDER`;
- controle dat een kaderlidaccount aan een bestaand kaderlid gekoppeld is;
- automatisch opnieuw hashen wanneer het wachtwoordhash-algoritme vernieuwd moet worden.

De onbeveiligde zelfregistratieroute is verwijderd. Een gewone gebruiker kan zichzelf dus niet via een rechtstreeks POST-verzoek registreren.

### 2. Beheerrechten waren niet consequent
Veel beheerpagina's controleerden alleen of iemand ingelogd was. De centrale functie `vereistBeheerToegang()` is toegevoegd en op de beheerpagina's toegepast. Deze laat alleen `KADERLID` en `BEHEERDER` toe. Gebruikersbeheer blijft uitsluitend voor `BEHEERDER`.

### 3. Deelnemerspagina controleerde de verkeerde sessiesleutel
De pagina keek naar `$_SESSION['rol']`, terwijl het inlogsysteem `$_SESSION['account_rol']` opslaat. Dit is gecorrigeerd door de centrale rolcontrole te gebruiken. De deelnemerslijst haalt nu alle kolommen op en heeft per deelnemer een uitklapbare sectie “Alle velden bekijken”.

### 4. Editiekeuze ontbrak
Meerdere pagina's kozen altijd automatisch de nieuwste editie. Er is een centrale editiehelper toegevoegd. De keuze op `Pages/Edities.php` blijft in de sessie bewaard en wordt gebruikt op de belangrijkste editiegebonden beheerpagina's.

### 5. Resultaten per editie
`Pages/Edities.php` toont voor echte edities statistieken en een ranglijst op basis van afgeronde wedstrijden. Voor testdoeleinden zijn fictieve, realistische voorbeeldcijfers voor 2023, 2024 en 2025 toegevoegd. De testcijfers zijn duidelijk als fictief gemarkeerd. Een aparte oefeneditie 2027 is leeg.

### 6. Exportpagina
Een losse mintekenfout na de CSV-query is verwijderd. Placeholdertekst is vervangen door een duidelijke uitleg dat de e-Boekhouden-export nog niet veilig kan worden gebouwd zonder de exacte CSV-indeling.

### 7. Paden
Relatieve includes naar de database en navigatie zijn op de gevonden plekken vervangen door paden op basis van `__DIR__`.

## Uitgevoerde controles

- PHP-lint: alle PHP-bestanden geslaagd, geen syntaxfouten.
- Statische controle op ontbrekende loginmethode, verkeerde sessiesleutel, achtergebleven nieuwste-editiequeries, relatieve database-includes en placeholdertekst.
- De demo-seed is CLI-only, vereist expliciete bevestiging via omgevingsvariabele en controleert de kolommen van `editie`.

## Nog niet bewezen / vereist database-export

De ZIP bevat geen `.sql`-export van de database. Daarom is niet bewezen dat alle bestaande kolomnamen, constraints, enumwaarden en foreign keys overeenkomen met de lokale MySQL-database. Ook is de applicatie niet in een browser verbonden met Laragon getest.

Voor een volledige integratietest is een schema-export nodig zonder persoonsgegevens (bijvoorbeeld alleen `CREATE TABLE`-structuur). Daarna kunnen alle queries en acties tegen de echte databasestructuur worden gecontroleerd.
