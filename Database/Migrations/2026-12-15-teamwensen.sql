CREATE TABLE IF NOT EXISTS teamwens (
    teamwens_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    editie_id INT NOT NULL,
    inschrijving_id INT NOT NULL,
    gewenste_inschrijving_id INT NOT NULL,
    aangemaakt_op TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (teamwens_id),
    UNIQUE KEY uniek_teamwens (editie_id, inschrijving_id, gewenste_inschrijving_id),
    KEY idx_teamwens_editie (editie_id),
    KEY idx_teamwens_deelnemer (inschrijving_id),
    KEY idx_teamwens_gewenste (gewenste_inschrijving_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
