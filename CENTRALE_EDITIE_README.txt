# Centrale editie-selectie — Jeugdvoetbaldagen

## Wat is aangepast
- In de navigatie staat nu een centrale keuzelijst voor de actieve editie.
- De keuze wordt veilig in de PHP-sessie bewaard.
- Dashboard, CSV-import, teamindeling, teams, kaderleden, toernooi-/wedstrijdbeheer, scores, activiteiten en exports gebruiken dezelfde actieve editie.
- De CSV-import gebruikt de actieve editie en heeft in deze versie geen testmodus; importeren schrijft direct op.
- Deelnemersbeheer blijft de algemene personenlijst. Lunchbestellingen zijn in de huidige database op week/datum gebaseerd en hebben nog geen editie_id.

## Installatie
1. Maak eerst een back-up van je map `voetbaldagen` en database `voetbaldagen_horst`.
2. Pak deze update uit.
3. Kopieer de mapinhoud over je bestaande projectmap `C:\laragon\www\voetbaldagen`, met behoud van de mappenstructuur.
4. Log opnieuw in. Bovenaan de navigatie verschijnt **Actieve editie**.
5. Kies bijvoorbeeld `Voetbaldagen 2025` en klik op **Toepassen**.
6. Open de pagina opnieuw; editiegebonden schermen gebruiken nu die keuze.

## Technische notitie
Bij eerste bezoek wordt de nieuwste editie gekozen als standaard. Na handmatige keuze blijft die editie actief in dezelfde browsersessie. De sessiekeuze wordt server-side gevalideerd tegen de tabel `editie`.

De databasequery's zijn niet met een lokale database uitgevoerd; alleen de PHP-syntax van de aangepaste bestanden is gecontroleerd.
