-- Voer dit eenmalig uit op de bestaande Voetbaldagen-database.
-- De applicatie gebruikt de rollen BEHEERDER en KADERLID. Gewone accounts krijgen geen toegang tot beheerpagina's.
-- Bestaande accountgegevens blijven behouden.
ALTER TABLE account MODIFY rol VARCHAR(20) NOT NULL;

-- Zorg dat e-mailadressen uniek zijn (sla deze index over als er al een
-- unieke index op account.email bestaat).
-- Controleer eerst op dubbele e-mailadressen voordat je deze regel uitvoert:
-- ALTER TABLE account ADD UNIQUE KEY uq_account_email (email);
