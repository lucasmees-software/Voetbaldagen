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

        $rawRijen = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        $rijen = [];
        $perNaamDag = [];

        foreach ($rawRijen as $rij) {
            $dag = (string) $rij['dag'];
            $b = trim((string) ($rij['broodje'] ?? ''));
            $vk = trim((string) ($rij['vrijdag_keuze'] ?? ''));

            $broodje1 = '';
            $broodje2 = '';
            $krentenbol = false;
            $vrijdagKeuze = null;

            if ($dag === 'vrijdag') {
                $broodje1 = ($b !== 'krentenbol') ? $b : '';
                $vrijdagKeuze = $vk !== '' ? $vk : null;
            } else {
                if ($b === 'krentenbol') {
                    $krentenbol = true;
                } elseif ($b !== '') {
                    $broodje1 = $b;
                }

                if ($vk === 'krentenbol') {
                    $krentenbol = true;
                } elseif (in_array($vk, $this->broodjes, true)) {
                    if ($broodje1 === '') {
                        $broodje1 = $vk;
                    } else {
                        $broodje2 = $vk;
                    }
                }

                if ($krentenbol && $broodje1 !== '' && $broodje2 !== '') {
                    $broodje2 = '';
                }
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

        $heeftInhoud = ($broodje1 !== '' || $broodje2 !== '' || $krentenbol || $vrijdagKeuze !== null);

        if (!$heeftInhoud) {
            $delete = $this->pdo->prepare("DELETE FROM broodjes_week_bestellingen WHERE naam = ? AND week_start = ? AND dag = ?");
            $delete->execute([$naam, $weekStart, $dag]);
            return '';
        }

        $kolomBroodje = null;
        $kolomVrijdagKeuze = null;

        if ($dag === 'vrijdag') {
            $kolomBroodje = $broodje1 !== '' ? $broodje1 : null;
            $kolomVrijdagKeuze = $vrijdagKeuze;
        } else {
            if ($broodje1 !== '') {
                $kolomBroodje = $broodje1;
                if ($krentenbol) {
                    $kolomVrijdagKeuze = 'krentenbol';
                } elseif ($broodje2 !== '') {
                    $kolomVrijdagKeuze = $broodje2;
                }
            } elseif ($krentenbol) {
                $kolomBroodje = 'krentenbol';
            }
        }

        $select = $this->pdo->prepare("SELECT id FROM broodjes_week_bestellingen WHERE naam = ? AND week_start = ? AND dag = ? LIMIT 1");
        $select->execute([$naam, $weekStart, $dag]);
        $bestaandId = $select->fetchColumn();

        if ($bestaandId !== false) {
            $update = $this->pdo->prepare("UPDATE broodjes_week_bestellingen
                SET broodje = ?, vrijdag_keuze = ?
                WHERE id = ?");
            $update->execute([
                $kolomBroodje,
                $kolomVrijdagKeuze,
                (int) $bestaandId,
            ]);
        } else {
            $insert = $this->pdo->prepare("INSERT INTO broodjes_week_bestellingen (naam, week_start, dag, broodje, vrijdag_keuze)
                VALUES (?, ?, ?, ?, ?)");
            $insert->execute([
                $naam,
                $weekStart,
                $dag,
                $kolomBroodje,
                $kolomVrijdagKeuze,
            ]);
        }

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
