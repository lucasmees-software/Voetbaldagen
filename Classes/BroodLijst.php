<?php

class BroodWeekBestelling
{
    public $id;
    public $naam;
    public $weekStart;
    public $dag;
    public $broodje1;
    public $broodje2;
    public $krentenbol;
    public $vrijdagKeuze;

    public function __construct($id, $naam, $weekStart, $dag, $broodje1 = '', $broodje2 = '', $krentenbol = false, $vrijdagKeuze = null)
    {
        $this->id = $id !== null ? (int) $id : null;
        $this->naam = trim((string) $naam);
        $this->weekStart = (string) $weekStart;
        $this->dag = (string) $dag;
        $this->broodje1 = $broodje1 !== null ? (string) $broodje1 : '';
        $this->broodje2 = $broodje2 !== null ? (string) $broodje2 : '';
        $this->krentenbol = (bool) $krentenbol;
        $this->vrijdagKeuze = ($vrijdagKeuze !== null && $vrijdagKeuze !== '') ? (string) $vrijdagKeuze : null;
    }

    public function isVrijdag()
    {
        return $this->dag === 'vrijdag';
    }
}

class BroodLijst
{
    public $dagen = ['maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag'];
    public $broodjes = ['hagelslag', 'kaas', 'vlees'];
    public $vrijdagKeuzes = ['kroket', 'frikandel'];

    private $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->laadBroodjesUitDatabase();
    }

    private function zorgMenuTabelBestaat()
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS `broodjes_menu` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `naam` VARCHAR(60) NOT NULL,
            `actief` TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unieke_broodje_naam` (`naam`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $stmt = $this->pdo->query("SELECT COUNT(*) FROM `broodjes_menu`");
        $aantal = $stmt ? (int) $stmt->fetchColumn() : 0;
        if ($aantal === 0) {
            $insert = $this->pdo->prepare("INSERT IGNORE INTO `broodjes_menu` (`naam`) VALUES (?)");
            foreach (['hagelslag', 'kaas', 'vlees'] as $standaard) {
                $insert->execute([$standaard]);
            }
        }
    }

    private function laadBroodjesUitDatabase()
    {
        try {
            $this->zorgMenuTabelBestaat();
            $stmt = $this->pdo->query("SELECT `naam` FROM `broodjes_menu` WHERE `actief` = 1 ORDER BY `id` ASC");
            $lijst = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
            if (!empty($lijst)) {
                $this->broodjes = array_values(array_unique(array_map(static function ($item) {
                    return mb_strtolower(trim((string) $item));
                }, $lijst)));
            }
        } catch (PDOException $e) {
            // Val terug op standaard broodjeslijst bij verbindingsproblemen
        }
    }

    private function syncEnumKolommenMetBroodjes()
    {
        if (empty($this->broodjes)) {
            return;
        }

        $escaped = array_map(function ($b) {
            return $this->pdo->quote((string) $b);
        }, $this->broodjes);
        $enumSql = 'ENUM(' . implode(', ', $escaped) . ')';

        foreach (['broodje1', 'broodje2'] as $kolom) {
            try {
                $check = $this->pdo->query("SHOW COLUMNS FROM `broodjes_week_bestellingen` LIKE '{$kolom}'");
                $info = $check ? $check->fetch(PDO::FETCH_ASSOC) : null;
                if ($info && stripos((string) ($info['Type'] ?? ''), 'enum(') === 0) {
                    $after = ($kolom === 'broodje1') ? ' AFTER `dag`' : ' AFTER `broodje1`';
                    $this->pdo->exec("ALTER TABLE `broodjes_week_bestellingen` MODIFY COLUMN `{$kolom}` {$enumSql} NULL DEFAULT NULL{$after}");
                }
            } catch (PDOException $e) {
                // Negeer als de kolom al een ander type heeft
            }
        }
    }

    public function voegBroodjeToe($naam)
    {
        $clean = mb_strtolower(trim((string) $naam));
        $clean = preg_replace('/\s+/', ' ', $clean);

        if ($clean === '') {
            return 'Vul een broodjesnaam in.';
        }

        if (mb_strlen($clean) > 60) {
            return 'De broodjesnaam mag maximaal 60 tekens bevatten.';
        }

        if (!preg_match('/^[a-z0-9à-ÿ\s\-]+$/u', $clean)) {
            return 'Gebruik alleen letters, cijfers, spaties of een streepje voor de broodjesnaam.';
        }

        if ($clean === 'krentenbol') {
            return 'Een krentenbol heeft al een apart vinkvakje en hoeft niet als broodje te worden toegevoegd.';
        }

        try {
            $this->zorgMenuTabelBestaat();

            $check = $this->pdo->prepare("SELECT COUNT(*) FROM `broodjes_menu` WHERE LOWER(TRIM(`naam`)) = ?");
            $check->execute([$clean]);
            if ((int) $check->fetchColumn() > 0) {
                return 'Dit broodje staat al in het menu.';
            }

            $insert = $this->pdo->prepare("INSERT INTO `broodjes_menu` (`naam`, `actief`) VALUES (?, 1)");
            $insert->execute([$clean]);

            $this->laadBroodjesUitDatabase();
            $this->syncEnumKolommenMetBroodjes();

            return '';
        } catch (PDOException $e) {
            return 'Kon broodje niet toevoegen: ' . $e->getMessage();
        }
    }

    public static function maandagVanWeek($datumOfWeekStart = null)
    {
        if ($datumOfWeekStart === null || $datumOfWeekStart === '') {
            $dt = new DateTimeImmutable('today');
        } else {
            $dt = new DateTimeImmutable((string) $datumOfWeekStart);
        }

        $dagVanDeWeek = (int) $dt->format('N');
        if ($dagVanDeWeek > 1) {
            $dt = $dt->modify('-' . ($dagVanDeWeek - 1) . ' days');
        }

        return $dt->format('Y-m-d');
    }

    public function weken()
    {
        $stmt = $this->pdo->query("SELECT DISTINCT week_start FROM broodjes_week_bestellingen ORDER BY week_start DESC");
        $weken = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];

        $huidigeMaandag = self::maandagVanWeek();
        if (!in_array($huidigeMaandag, $weken, true)) {
            array_unshift($weken, $huidigeMaandag);
        }

        return array_values(array_unique($weken));
    }

    public function teams()
    {
        try {
            $stmt = $this->pdo->query("SELECT basisteam_id, naam, editie_id FROM basisteam ORDER BY naam ASC, basisteam_id ASC");
            return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        } catch (PDOException $e) {
            return [];
        }
    }

    public function deelnemers($teamFilter = 'all', $teamZoek = '')
    {
        $stmt = $this->pdo->query("SELECT deelnemer_id, roepnaam, voorvoegsel, achternaam FROM deelnemer ORDER BY roepnaam ASC, achternaam ASC, deelnemer_id ASC");
        $rawDeelnemers = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

        $koppelingPerDeelnemer = [];
        try {
            $sql = "SELECT i.deelnemer_id, b.basisteam_id, b.naam AS team_naam
                FROM inschrijving i
                JOIN basisteam_deelnemer bd ON bd.inschrijving_id = i.inschrijving_id
                JOIN basisteam b ON b.basisteam_id = bd.basisteam_id
                ORDER BY i.inschrijving_id DESC";
            $koppelingStmt = $this->pdo->query($sql);
            if ($koppelingStmt) {
                foreach ($koppelingStmt->fetchAll(PDO::FETCH_ASSOC) as $rij) {
                    $dId = (int) $rij['deelnemer_id'];
                    if (!isset($koppelingPerDeelnemer[$dId])) {
                        $koppelingPerDeelnemer[$dId] = [
                            'team_id' => (int) $rij['basisteam_id'],
                            'team_naam' => (string) $rij['team_naam'],
                        ];
                    }
                }
            }
        } catch (PDOException $e) {
            // Geen blokkade als koppeltabellen anders zijn ingericht
        }

        $teamZoekNorm = mb_strtolower(trim((string) $teamZoek));
        $resultaat = [];

        foreach ($rawDeelnemers as $d) {
            $id = (int) $d['deelnemer_id'];
            $roepnaam = trim((string) ($d['roepnaam'] ?? ''));
            $voorvoegsel = trim((string) ($d['voorvoegsel'] ?? ''));
            $achternaam = trim((string) ($d['achternaam'] ?? ''));
            $volledigeNaam = trim(implode(' ', array_filter([$roepnaam, $voorvoegsel, $achternaam])));
            if ($volledigeNaam === '') {
                $volledigeNaam = 'Deelnemer #' . $id;
            }

            $teamId = $koppelingPerDeelnemer[$id]['team_id'] ?? 0;
            $teamNaam = $koppelingPerDeelnemer[$id]['team_naam'] ?? 'Geen team';

            if ($teamFilter === 'zonder_team' && $teamId > 0) {
                continue;
            }
            if (is_numeric($teamFilter) && (int) $teamFilter > 0 && $teamId !== (int) $teamFilter) {
                continue;
            }
            if ($teamZoekNorm !== '' && mb_strpos(mb_strtolower($teamNaam), $teamZoekNorm) === false) {
                continue;
            }

            $resultaat[] = [
                'id' => $id,
                'roepnaam' => $roepnaam,
                'naam' => $volledigeNaam,
                'team_id' => $teamId,
                'team_naam' => $teamNaam,
            ];
        }

        return $resultaat;
    }

    public function leesWeek($weekStart)
    {
        $weekStart = self::maandagVanWeek($weekStart);
        $stmt = $this->pdo->prepare("SELECT id, naam, week_start, dag, broodje1, broodje2, krentenbol, vrijdag_keuze
            FROM broodjes_week_bestellingen
            WHERE week_start = ?
            ORDER BY naam ASC, FIELD(dag, 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag'), id ASC");
        $stmt->execute([$weekStart]);

        $rawRijen = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        $rijen = [];
        $perNaamDag = [];

        foreach ($rawRijen as $rij) {
            $dag = (string) $rij['dag'];
            $b1 = trim((string) ($rij['broodje1'] ?? ''));
            $b2 = ($dag === 'vrijdag') ? '' : trim((string) ($rij['broodje2'] ?? ''));
            $krentenbol = ($dag === 'vrijdag') ? false : !empty($rij['krentenbol']);
            $vk = trim((string) ($rij['vrijdag_keuze'] ?? ''));

            $broodje1 = in_array($b1, $this->broodjes, true) ? $b1 : '';
            $broodje2 = ($dag !== 'vrijdag' && in_array($b2, $this->broodjes, true)) ? $b2 : '';
            $vrijdagKeuze = ($dag === 'vrijdag' && in_array($vk, $this->vrijdagKeuzes, true)) ? $vk : null;

            if ($broodje1 === '' && $broodje2 !== '') {
                $broodje1 = $broodje2;
                $broodje2 = '';
            }

            if ($krentenbol && $broodje1 !== '' && $broodje2 !== '') {
                $broodje2 = '';
            }

            $bestelling = new BroodWeekBestelling(
                $rij['id'],
                $rij['naam'],
                $rij['week_start'],
                $dag,
                $broodje1,
                $broodje2,
                $krentenbol,
                $vrijdagKeuze
            );

            $rijen[] = $bestelling;
            $sleutelNaam = mb_strtolower(trim($bestelling->naam));
            $perNaamDag[$sleutelNaam][$dag] = $bestelling;
        }

        return [
            'rijen' => $rijen,
            'per_naam_dag' => $perNaamDag,
        ];
    }

    public function vindBestellingVoorDeelnemer($perNaamDag, array $deelnemer, $dag)
    {
        $kandidaten = [
            mb_strtolower(trim((string) ($deelnemer['naam'] ?? ''))),
            mb_strtolower(trim((string) ($deelnemer['roepnaam'] ?? ''))),
        ];

        foreach ($kandidaten as $kandidaat) {
            if ($kandidaat !== '' && isset($perNaamDag[$kandidaat][$dag])) {
                return $perNaamDag[$kandidaat][$dag];
            }
        }

        return null;
    }

    public function bewaarDag($naam, $weekStart, $dag, $broodje1, $broodje2 = '', $krentenbol = false, $vrijdagKeuze = null)
    {
        $naam = trim((string) $naam);
        $weekStart = self::maandagVanWeek($weekStart);
        $dag = strtolower(trim((string) $dag));
        $broodje1 = trim((string) $broodje1);
        $broodje2 = ($dag === 'vrijdag') ? '' : trim((string) $broodje2);
        $krentenbol = ($dag === 'vrijdag') ? false : (bool) $krentenbol;
        $vrijdagKeuze = ($dag === 'vrijdag' && $vrijdagKeuze !== null && trim((string) $vrijdagKeuze) !== '')
            ? trim((string) $vrijdagKeuze)
            : null;

        if ($naam === '') {
            return 'Vul een naam in.';
        }

        if (!in_array($dag, $this->dagen, true)) {
            return 'Ongeldige dag.';
        }

        if ($broodje1 !== '' && !in_array($broodje1, $this->broodjes, true)) {
            return 'Ongeldig eerste broodje gekozen.';
        }

        if ($broodje2 !== '' && !in_array($broodje2, $this->broodjes, true)) {
            return 'Ongeldig tweede broodje gekozen.';
        }

        if ($vrijdagKeuze !== null && !in_array($vrijdagKeuze, $this->vrijdagKeuzes, true)) {
            return 'Ongeldige vrijdagkeuze.';
        }

        if ($dag !== 'vrijdag' && $krentenbol && $broodje1 !== '' && $broodje2 !== '') {
            return 'Als je een krentenbol kiest, mag je maar 1 ander broodje kiezen.';
        }

        if ($broodje1 === '' && $broodje2 !== '') {
            $broodje1 = $broodje2;
            $broodje2 = '';
        }

        if ($krentenbol) {
            $broodje2 = '';
        }

        $heeftInhoud = ($broodje1 !== '' || $broodje2 !== '' || $krentenbol || $vrijdagKeuze !== null);
        if (!$heeftInhoud) {
            return $this->verwijderNaamDag($naam, $weekStart, $dag);
        }

        $kolomBroodje1 = $broodje1 !== '' ? $broodje1 : null;
        $kolomBroodje2 = ($dag !== 'vrijdag' && !$krentenbol && $broodje2 !== '') ? $broodje2 : null;
        $kolomKrentenbol = ($dag !== 'vrijdag' && $krentenbol) ? 1 : 0;
        $kolomVrijdagKeuze = ($dag === 'vrijdag') ? $vrijdagKeuze : null;

        $upsert = $this->pdo->prepare("INSERT INTO broodjes_week_bestellingen (naam, week_start, dag, broodje1, broodje2, krentenbol, vrijdag_keuze)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                broodje1 = VALUES(broodje1),
                broodje2 = VALUES(broodje2),
                krentenbol = VALUES(krentenbol),
                vrijdag_keuze = VALUES(vrijdag_keuze)");
        $upsert->execute([
            $naam,
            $weekStart,
            $dag,
            $kolomBroodje1,
            $kolomBroodje2,
            $kolomKrentenbol,
            $kolomVrijdagKeuze,
        ]);

        return '';
    }

    public function verwijderNaamDag($naam, $weekStart, $dag)
    {
        $naam = trim((string) $naam);
        $weekStart = self::maandagVanWeek($weekStart);
        $dag = strtolower(trim((string) $dag));

        if ($naam === '' || !in_array($dag, $this->dagen, true)) {
            return 'Ongeldige gegevens.';
        }

        $stmt = $this->pdo->prepare("DELETE FROM broodjes_week_bestellingen WHERE naam = ? AND week_start = ? AND dag = ?");
        $stmt->execute([$naam, $weekStart, $dag]);

        return '';
    }

    public function totalen($rijen)
    {
        $perDag = [];
        $totaalWeek = [];

        foreach ($this->dagen as $dag) {
            $perDag[$dag] = [];
        }

        foreach ($rijen as $item) {
            foreach ([$item->broodje1, $item->broodje2] as $broodje) {
                if ($broodje !== '') {
                    $perDag[$item->dag][$broodje] = ($perDag[$item->dag][$broodje] ?? 0) + 1;
                    $totaalWeek[$broodje] = ($totaalWeek[$broodje] ?? 0) + 1;
                }
            }

            if ($item->krentenbol) {
                $perDag[$item->dag]['krentenbol'] = ($perDag[$item->dag]['krentenbol'] ?? 0) + 1;
                $totaalWeek['krentenbol'] = ($totaalWeek['krentenbol'] ?? 0) + 1;
            }

            if ($item->vrijdagKeuze !== null && $item->vrijdagKeuze !== '') {
                $perDag[$item->dag][$item->vrijdagKeuze] = ($perDag[$item->dag][$item->vrijdagKeuze] ?? 0) + 1;
                $totaalWeek[$item->vrijdagKeuze] = ($totaalWeek[$item->vrijdagKeuze] ?? 0) + 1;
            }
        }

        return [
            'per_dag' => $perDag,
            'totaal_week' => $totaalWeek,
        ];
    }
}
