<?php
// Moment
class BroodMoment
{
    public $sleutel;
    public $naam;

    // Start
    public function __construct($sleutel, $naam)
    {
        $this->sleutel = $sleutel;
        $this->naam = $naam;
    }

    // Vrijdag
    public function isVrijdag()
    {
        return $this->sleutel == 'vrijdag';
    }

    // Alle
    public static function alle()
    {
        return [
            new BroodMoment('maandag_dinsdag', 'Maandag + dinsdag'),
            new BroodMoment('woensdag_donderdag', 'Woensdag + donderdag'),
            new BroodMoment('vrijdag', 'Vrijdag'),
        ];
    }

    // Zoeken
    public static function zoek($sleutel)
    {
        foreach (self::alle() as $moment) {
            if ($moment->sleutel == $sleutel) {
                return $moment;
            }
        }

        return null;
    }
}

// Bestelling
class BroodBestelling
{
    public $deelnemerId;
    public $naam;
    public $moment;
    public $broodje1;
    public $broodje2;
    public $krentenbol;
    public $snack;

    // Start
    public function __construct($deelnemerId, $naam, $moment, $broodje1, $broodje2, $krentenbol, $snack)
    {
        $this->deelnemerId = $deelnemerId;
        $this->naam = $naam;
        $this->moment = $moment;
        $this->broodje1 = $broodje1;
        $this->broodje2 = $broodje2;
        $this->krentenbol = $krentenbol;
        $this->snack = $snack;
    }

    // Leeg
    public static function leeg($deelnemer, $moment)
    {
        return new BroodBestelling($deelnemer->id, $deelnemer->naam, $moment, '', '', 0, 'kroket');
    }

    // Controleren
    public function fout($broodjes)
    {
        $plek = $this->naam . ' (' . $this->moment->naam . ')';

        if (!in_array($this->broodje1, $broodjes)) {
            return 'Ongeldig broodje bij ' . $plek . '.';
        }

        if ($this->moment->isVrijdag()) {
            if ($this->snack != 'kroket' && $this->snack != 'frikandel') {
                return 'Kies een snack bij ' . $this->naam . '.';
            }
        } elseif (!in_array($this->broodje2, $broodjes)) {
            return 'Kies een tweede broodje bij ' . $plek . '.';
        }

        return '';
    }

    // Opschonen
    public function schoon()
    {
        if ($this->moment->isVrijdag()) {
            $this->broodje2 = '';
            $this->krentenbol = 0;
        } else {
            $this->snack = 'geen';
        }
    }

    // Rij
    public function naarRij()
    {
        return [
            $this->deelnemerId,
            $this->naam,
            $this->moment->sleutel,
            $this->broodje1,
            $this->broodje2,
            $this->krentenbol,
            $this->snack,
        ];
    }
}

// Bestand
class BroodBestand
{
    private $map;
    private $bestand;

    // Start
    public function __construct()
    {
        $this->map = __DIR__ . '/../data';
        $this->bestand = $this->map . '/bestellingen.csv';
    }

    // Lezen
    public function lees()
    {
        $opgeslagen = [];

        if (!file_exists($this->bestand)) {
            return $opgeslagen;
        }

        $f = fopen($this->bestand, 'r');
        fgetcsv($f, 0, ',', '"', '\\');

        while (($rij = fgetcsv($f, 0, ',', '"', '\\')) !== false) {
            if (count($rij) < 7) {
                continue;
            }

            $moment = BroodMoment::zoek($rij[2]);
            if ($moment == null) {
                continue;
            }

            $opgeslagen[$moment->sleutel][$rij[0]] = new BroodBestelling($rij[0], $rij[1], $moment, $rij[3], $rij[4], $rij[5], $rij[6]);
        }

        fclose($f);
        return $opgeslagen;
    }

    // Bewaren
    public function bewaar($bestellingen)
    {
        if (!is_dir($this->map)) {
            mkdir($this->map);
        }

        $f = fopen($this->bestand, 'w');
        fputcsv($f, ['deelnemer_id', 'naam', 'moment', 'broodje1', 'broodje2', 'krentenbol', 'snack'], ',', '"', '\\');

        foreach ($bestellingen as $bestelling) {
            fputcsv($f, $bestelling->naarRij(), ',', '"', '\\');
        }

        fclose($f);
    }
}

// Deelnemer
class BroodDeelnemer
{
    public $id;
    public $naam;

    // Start
    public function __construct($id, $naam)
    {
        $this->id = $id;
        $this->naam = $naam;
    }

    // Alle
    public static function alle($pdo)
    {
        $lijst = [];
        $resultaat = $pdo->query("SELECT deelnemer_id, roepnaam, voorvoegsel, achternaam FROM deelnemer ORDER BY roepnaam");

        foreach ($resultaat as $d) {
            $naam = implode(' ', array_filter([$d['roepnaam'], $d['voorvoegsel'], $d['achternaam']]));
            $lijst[$d['deelnemer_id']] = new BroodDeelnemer($d['deelnemer_id'], $naam);
        }

        return $lijst;
    }
}

// Lijst
class BroodLijst
{
    public $momenten;
    public $broodjes = ['hagelslag', 'kaas', 'vlees'];

    private $bestand;

    // Start
    public function __construct()
    {
        $this->momenten = BroodMoment::alle();
        $this->bestand = new BroodBestand();
    }

    // Lezen
    public function lees()
    {
        return $this->bestand->lees();
    }

    // Opslaan
    public function bewaar($post, $deelnemers)
    {
        $nieuw = [];

        foreach ($deelnemers as $deelnemer) {
            foreach ($this->momenten as $moment) {
                $b1 = $post['broodje1'][$moment->sleutel][$deelnemer->id] ?? '';

                // Leeg
                if ($b1 == '') {
                    continue;
                }

                $bestelling = new BroodBestelling(
                    $deelnemer->id,
                    $deelnemer->naam,
                    $moment,
                    $b1,
                    $post['broodje2'][$moment->sleutel][$deelnemer->id] ?? '',
                    isset($post['krentenbol'][$moment->sleutel][$deelnemer->id]) ? 1 : 0,
                    $post['snack'][$moment->sleutel][$deelnemer->id] ?? 'geen'
                );

                // Fout
                $fout = $bestelling->fout($this->broodjes);
                if ($fout != '') {
                    return $fout;
                }

                $bestelling->schoon();
                $nieuw[] = $bestelling;
            }
        }

        $this->bestand->bewaar($nieuw);
        return '';
    }

    // Totalen
    public function totalen($opgeslagen)
    {
        $totalen = [];

        foreach ($this->momenten as $moment) {
            $totalen[$moment->naam] = [];

            foreach ($opgeslagen[$moment->sleutel] ?? [] as $bestelling) {
                $soorten = [$bestelling->broodje1, $bestelling->broodje2, $bestelling->snack];

                if ($bestelling->krentenbol == 1) {
                    $soorten[] = 'krentenbol';
                }

                foreach ($soorten as $soort) {
                    if ($soort != '' && $soort != 'geen') {
                        $totalen[$moment->naam][$soort] = ($totalen[$moment->naam][$soort] ?? 0) + 1;
                    }
                }
            }
        }

        return $totalen;
    }

    // Onvolledig
    public function isOnvolledig($opgeslagen, $deelnemerId)
    {
        foreach ($this->momenten as $moment) {
            if (!isset($opgeslagen[$moment->sleutel][$deelnemerId])) {
                return true;
            }
        }

        return false;
    }
}