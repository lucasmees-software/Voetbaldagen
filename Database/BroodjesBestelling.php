<?php

class BroodWeekBestelling
{
    public $id;
    public $naam;
    public $weekStart;
    public $dag;
    public $broodje;
    public $vrijdagKeuze;

    public function __construct($id, $naam, $weekStart, $dag, $broodje, $vrijdagKeuze = null)
    {
        $this->id = $id !== null ? (int) $id : null;
        $this->naam = trim((string) $naam);
        $this->weekStart = (string) $weekStart;
        $this->dag = (string) $dag;
        $this->broodje = $broodje !== null ? (string) $broodje : '';
        $this->vrijdagKeuze = ($vrijdagKeuze !== null && $vrijdagKeuze !== '') ? (string) $vrijdagKeuze : null;
    }

    public function isVrijdag()
    {
        return $this->dag === 'vrijdag';
    }

    public function isLeeg()
    {
        return $this->broodje === '' && ($this->vrijdagKeuze === null || $this->vrijdagKeuze === '');
    }
}

class BroodLijst
{
    public $dagen = ['maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag'];
    public $broodjes = ['hagelslag', 'kaas', 'vlees', 'krentenbol'];
    public $vrijdagKeuzes = ['kroket', 'frikandel'];

    private $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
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
        $stmt = $this->pdo->prepare("SELECT id, naam, week_start, dag, broodje, vrijdag_keuze
            FROM broodjes_week_bestellingen
            WHERE week_start = ?
            ORDER BY naam ASC, FIELD(dag, 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag'), id ASC");
        $stmt->execute([$weekStart]);

        $rijen = [];
        $perNaamDag = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $rij) {
            $item = new BroodWeekBestelling(
                $rij['id'],
                $rij['naam'],
                $rij['week_start'],
                $rij['dag'],
                $rij['broodje'],
                $rij['vrijdag_keuze']
            );
            $rijen[] = $item;

            $sleutelNaam = mb_strtolower(trim($item->naam));
            $perNaamDag[$sleutelNaam][$item->dag] = $item;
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

    public function bewaarDag($naam, $weekStart, $dag, $broodje, $vrijdagKeuze = null)
    {
        $naam = trim((string) $naam);
        $weekStart = self::maandagVanWeek($weekStart);
        $dag = strtolower(trim((string) $dag));
        $broodje = trim((string) $broodje);
        $vrijdagKeuze = ($vrijdagKeuze !== null && trim((string) $vrijdagKeuze) !== '')
            ? trim((string) $vrijdagKeuze)
            : null;

        if ($naam === '') {
            return 'Vul een naam in.';
        }

        if (!in_array($dag, $this->dagen, true)) {
            return 'Ongeldige dag.';
        }

        if ($dag !== 'vrijdag') {
            $vrijdagKeuze = null;
        }

        if ($broodje === '' && $vrijdagKeuze === null) {
            $stmt = $this->pdo->prepare("DELETE FROM broodjes_week_bestellingen WHERE naam = ? AND week_start = ? AND dag = ?");
            $stmt->execute([$naam, $weekStart, $dag]);
            return '';
        }

        if ($broodje !== '' && !in_array($broodje, $this->broodjes, true)) {
            return 'Ongeldig broodje gekozen.';
        }

        if ($vrijdagKeuze !== null && !in_array($vrijdagKeuze, $this->vrijdagKeuzes, true)) {
            return 'Ongeldige vrijdagkeuze.';
        }

        $select = $this->pdo->prepare("SELECT id FROM broodjes_week_bestellingen WHERE naam = ? AND week_start = ? AND dag = ? LIMIT 1");
        $select->execute([$naam, $weekStart, $dag]);
        $bestaandId = $select->fetchColumn();

        if ($bestaandId !== false) {
            $update = $this->pdo->prepare("UPDATE broodjes_week_bestellingen
                SET broodje = ?, vrijdag_keuze = ?
                WHERE id = ?");
            $update->execute([
                $broodje !== '' ? $broodje : null,
                $vrijdagKeuze,
                (int) $bestaandId,
            ]);
        } else {
            $insert = $this->pdo->prepare("INSERT INTO broodjes_week_bestellingen (naam, week_start, dag, broodje, vrijdag_keuze)
                VALUES (?, ?, ?, ?, ?)");
            $insert->execute([
                $naam,
                $weekStart,
                $dag,
                $broodje !== '' ? $broodje : null,
                $vrijdagKeuze,
            ]);
        }

        return '';
    }

    public function verwijderId($id)
    {
        $id = (int) $id;
        if ($id <= 0) {
            return 'Ongeldig id.';
        }

        $stmt = $this->pdo->prepare("DELETE FROM broodjes_week_bestellingen WHERE id = ?");
        $stmt->execute([$id]);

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
            if ($item->broodje !== '') {
                $perDag[$item->dag][$item->broodje] = ($perDag[$item->dag][$item->broodje] ?? 0) + 1;
                $totaalWeek[$item->broodje] = ($totaalWeek[$item->broodje] ?? 0) + 1;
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
