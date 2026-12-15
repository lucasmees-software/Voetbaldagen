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
        $this->broodje1 = (string) ($broodje1 ?? '');
        $this->broodje2 = (string) ($broodje2 ?? '');
        $this->krentenbol = (bool) $krentenbol;
        $this->vrijdagKeuze = ($vrijdagKeuze !== null && $vrijdagKeuze !== '') ? (string) $vrijdagKeuze : null;
    }

    public function isVrijdag(): bool
    {
        return $this->dag === 'vrijdag';
    }
}

class BroodLijst
{
    public $dagen = ['maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag'];
    public $broodjes = ['hagelslag', 'kaas', 'vlees'];
    public $vrijdagKeuzes = ['kroket', 'frikandel'];
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public static function maandagVanWeek($datumOfWeekStart = null): string
    {
        $dt = ($datumOfWeekStart === null || $datumOfWeekStart === '')
            ? new DateTimeImmutable('today')
            : new DateTimeImmutable((string) $datumOfWeekStart);
        $dag = (int) $dt->format('N');
        if ($dag > 1) $dt = $dt->modify('-' . ($dag - 1) . ' days');
        return $dt->format('Y-m-d');
    }

    public function weken(): array
    {
        $stmt = $this->pdo->query("SELECT DISTINCT week_start FROM broodjes_week_bestellingen ORDER BY week_start DESC");
        $weken = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $huidige = self::maandagVanWeek();
        if (!in_array($huidige, $weken, true)) array_unshift($weken, $huidige);
        return array_values(array_unique($weken));
    }

    public function teams(): array
    {
        $stmt = $this->pdo->query("SELECT basisteam_id, naam, editie_id FROM basisteam ORDER BY naam, basisteam_id");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function deelnemers($teamFilter = 'all', $teamZoek = ''): array
    {
        $stmt = $this->pdo->query("SELECT d.deelnemer_id, d.roepnaam, d.voorvoegsel, d.achternaam
            FROM deelnemer d ORDER BY d.achternaam, d.roepnaam, d.deelnemer_id");
        $raw = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $koppelingen = [];
        $stmt = $this->pdo->query("SELECT i.deelnemer_id, b.basisteam_id, b.naam AS team_naam
            FROM inschrijving i JOIN basisteam_deelnemer bd ON bd.inschrijving_id = i.inschrijving_id
            JOIN basisteam b ON b.basisteam_id = bd.basisteam_id
            ORDER BY i.inschrijving_id DESC");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $rij) {
            $id = (int) $rij['deelnemer_id'];
            if (!isset($koppelingen[$id])) $koppelingen[$id] = $rij;
        }
        $zoek = mb_strtolower(trim((string) $teamZoek));
        $uit = [];
        foreach ($raw as $d) {
            $id = (int) $d['deelnemer_id'];
            $teamId = (int) ($koppelingen[$id]['basisteam_id'] ?? 0);
            $teamNaam = (string) ($koppelingen[$id]['team_naam'] ?? 'Geen team');
            if ($teamFilter === 'zonder_team' && $teamId) continue;
            if (is_numeric($teamFilter) && (int) $teamFilter > 0 && $teamId !== (int) $teamFilter) continue;
            if ($zoek !== '' && mb_strpos(mb_strtolower($teamNaam), $zoek) === false) continue;
            $naam = trim(implode(' ', array_filter([$d['roepnaam'], $d['voorvoegsel'], $d['achternaam']])));
            $uit[] = ['id' => $id, 'roepnaam' => $d['roepnaam'], 'naam' => $naam, 'team_id' => $teamId, 'team_naam' => $teamNaam];
        }
        return $uit;
    }

    public function leesWeek($weekStart): array
    {
        $weekStart = self::maandagVanWeek($weekStart);
        $stmt = $this->pdo->prepare("SELECT id, naam, week_start, dag, broodje1, broodje2, krentenbol, vrijdag_keuze
            FROM broodjes_week_bestellingen WHERE week_start = ?
            ORDER BY naam, FIELD(dag, 'maandag','dinsdag','woensdag','donderdag','vrijdag'), id");
        $stmt->execute([$weekStart]);
        $rijen = [];
        $perNaamDag = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $rij) {
            $item = new BroodWeekBestelling($rij['id'], $rij['naam'], $rij['week_start'], $rij['dag'], $rij['broodje1'], $rij['broodje2'], $rij['krentenbol'], $rij['vrijdag_keuze']);
            $rijen[] = $item;
            $perNaamDag[mb_strtolower(trim($item->naam))][$item->dag] = $item;
        }
        return ['rijen' => $rijen, 'per_naam_dag' => $perNaamDag];
    }

    public function vindBestellingVoorDeelnemer($perNaamDag, array $deelnemer, $dag)
    {
        foreach ([mb_strtolower(trim((string) ($deelnemer['naam'] ?? ''))), mb_strtolower(trim((string) ($deelnemer['roepnaam'] ?? '')))] as $key) {
            if ($key !== '' && isset($perNaamDag[$key][$dag])) return $perNaamDag[$key][$dag];
        }
        return null;
    }

    public function bewaarDag($naam, $weekStart, $dag, $broodje1, $broodje2 = '', $krentenbol = false, $vrijdagKeuze = null): string
    {
        $naam = trim((string) $naam);
        $weekStart = self::maandagVanWeek($weekStart);
        $dag = strtolower(trim((string) $dag));
        $broodje1 = trim((string) $broodje1);
        $broodje2 = trim((string) $broodje2);
        $vrijdagKeuze = ($vrijdagKeuze !== null) ? trim((string) $vrijdagKeuze) : '';
        if ($naam === '') return 'Vul een naam in.';
        if (!in_array($dag, $this->dagen, true)) return 'Ongeldige dag.';
        if ($broodje1 !== '' && !in_array($broodje1, $this->broodjes, true)) return 'Ongeldig broodje gekozen.';
        if ($broodje2 !== '' && !in_array($broodje2, $this->broodjes, true)) return 'Ongeldig tweede broodje gekozen.';
        if ($dag === 'vrijdag') {
            $broodje2 = '';
            $krentenbol = false;
            if ($vrijdagKeuze !== '' && !in_array($vrijdagKeuze, $this->vrijdagKeuzes, true)) return 'Ongeldige vrijdagkeuze.';
        } else {
            $vrijdagKeuze = '';
            if ($krentenbol && $broodje1 !== '' && $broodje2 !== '') return 'Kies maximaal twee broodjes, of één broodje en een krentenbol.';
        }
        if ($broodje1 === '' && $broodje2 !== '') { $broodje1 = $broodje2; $broodje2 = ''; }
        if ($broodje1 === '' && $broodje2 === '' && !$krentenbol && $vrijdagKeuze === '') {
            return $this->verwijderNaamDag($naam, $weekStart, $dag);
        }
        if ($dag === 'vrijdag' && ($broodje1 === '' || $vrijdagKeuze === '')) return 'Kies op vrijdag één gewone belegkeuze en één snack.';
        $sql = "INSERT INTO broodjes_week_bestellingen (naam, week_start, dag, broodje1, broodje2, krentenbol, vrijdag_keuze)
            VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE
            broodje1 = VALUES(broodje1), broodje2 = VALUES(broodje2), krentenbol = VALUES(krentenbol), vrijdag_keuze = VALUES(vrijdag_keuze)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$naam, $weekStart, $dag, $broodje1 !== '' ? $broodje1 : null, $broodje2 !== '' ? $broodje2 : null, $krentenbol ? 1 : 0, $vrijdagKeuze !== '' ? $vrijdagKeuze : null]);
        return '';
    }

    public function verwijderNaamDag($naam, $weekStart, $dag): string
    {
        $stmt = $this->pdo->prepare("DELETE FROM broodjes_week_bestellingen WHERE naam = ? AND week_start = ? AND dag = ?");
        $stmt->execute([trim((string) $naam), self::maandagVanWeek($weekStart), strtolower(trim((string) $dag))]);
        return '';
    }

    public function totalen($rijen): array
    {
        $perDag = [];
        $week = [];
        foreach ($rijen as $item) {
            foreach ([$item->broodje1, $item->broodje2] as $broodje) {
                if ($broodje !== '') {
                    $perDag[$item->dag][$broodje] = ($perDag[$item->dag][$broodje] ?? 0) + 1;
                    $week[$broodje] = ($week[$broodje] ?? 0) + 1;
                }
            }
            if ($item->krentenbol) {
                $perDag[$item->dag]['krentenbol'] = ($perDag[$item->dag]['krentenbol'] ?? 0) + 1;
                $week['krentenbol'] = ($week['krentenbol'] ?? 0) + 1;
            }
            if ($item->vrijdagKeuze) {
                $perDag[$item->dag][$item->vrijdagKeuze] = ($perDag[$item->dag][$item->vrijdagKeuze] ?? 0) + 1;
                $week[$item->vrijdagKeuze] = ($week[$item->vrijdagKeuze] ?? 0) + 1;
            }
        }
        return ['per_dag' => $perDag, 'totaal_week' => $week];
    }
}
