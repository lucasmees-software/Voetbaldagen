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
        $gegroepeerd = [];

        foreach ($rawRijen as $rij) {
            $sleutelNaam = mb_strtolower(trim((string) $rij['naam']));
            $dag = (string) $rij['dag'];
            $gegroepeerd[$sleutelNaam][$dag][] = $rij;
        }

        $rijen = [];
        $perNaamDag = [];

        foreach ($gegroepeerd as $sleutelNaam => $dagenData) {
            foreach ($dagenData as $dag => $items) {
                $normaleBroodjes = [];
                $krentenbol = false;
                $vrijdagKeuze = null;

                foreach ($items as $item) {
                    $b = trim((string) ($item['broodje'] ?? ''));
                    $vk = trim((string) ($item['vrijdag_keuze'] ?? ''));

                    if ($b === 'krentenbol') {
                        $krentenbol = true;
                    } elseif ($b !== '') {
                        $normaleBroodjes[] = $b;
                    }

                    if ($dag === 'vrijdag' && $vk !== '') {
                        $vrijdagKeuze = $vk;
                    }
                }

                $broodje1 = $normaleBroodjes[0] ?? '';
                $broodje2 = ($dag === 'vrijdag') ? '' : ($normaleBroodjes[1] ?? '');
                if ($dag === 'vrijdag') {
                    $krentenbol = false;
                }

                $bestelling = new BroodWeekBestelling(
                    $items[0]['id'],
                    $items[0]['naam'],
                    $items[0]['week_start'],
                    $dag,
                    $broodje1,
                    $broodje2,
                    $krentenbol,
                    $vrijdagKeuze
                );

                $rijen[] = $bestelling;
                $perNaamDag[$sleutelNaam][$dag] = $bestelling;
            }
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

        // Oude regels voor deze deelnemer op deze dag opschonen
        $delete = $this->pdo->prepare("DELETE FROM broodjes_week_bestellingen WHERE naam = ? AND week_start = ? AND dag = ?");
        $delete->execute([$naam, $weekStart, $dag]);

        $teBewaren = [];
        if ($dag === 'vrijdag') {
            if ($broodje1 !== '' || $vrijdagKeuze !== null) {
                $teBewaren[] = [
                    'broodje' => $broodje1 !== '' ? $broodje1 : null,
                    'vrijdag_keuze' => $vrijdagKeuze,
                ];
            }
        } else {
            if ($broodje1 !== '') {
                $teBewaren[] = [
                    'broodje' => $broodje1,
                    'vrijdag_keuze' => null,
                ];
            }
            if ($broodje2 !== '') {
                $teBewaren[] = [
                    'broodje' => $broodje2,
                    'vrijdag_keuze' => null,
                ];
            }
            if ($krentenbol) {
                $teBewaren[] = [
                    'broodje' => 'krentenbol',
                    'vrijdag_keuze' => null,
                ];
            }
        }

        if (!empty($teBewaren)) {
            $insert = $this->pdo->prepare("INSERT INTO broodjes_week_bestellingen (naam, week_start, dag, broodje, vrijdag_keuze)
                VALUES (?, ?, ?, ?, ?)");
            foreach ($teBewaren as $regel) {
                $insert->execute([
                    $naam,
                    $weekStart,
                    $dag,
                    $regel['broodje'],
                    $regel['vrijdag_keuze'],
                ]);
            }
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
