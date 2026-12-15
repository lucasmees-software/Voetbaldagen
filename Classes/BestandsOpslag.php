<?php
class BestandsOpslag
{
    private string $pad;

    public function __construct(string $bestandsnaam = 'organisatie.json')
    {
        $map = dirname(__DIR__) . '/data';
        if (!is_dir($map)) mkdir($map, 0700, true);
        $this->pad = $map . '/' . basename($bestandsnaam);
    }

    public function lees(): array
    {
        if (!is_file($this->pad)) return [];
        $inhoud = file_get_contents($this->pad);
        $data = json_decode($inhoud ?: '[]', true);
        return is_array($data) ? $data : [];
    }

    public function schrijf(array $data): void
    {
        $bestand = fopen($this->pad, 'c+');
        if (!$bestand) throw new RuntimeException('Opslagbestand kan niet worden geopend.');
        try {
            if (!flock($bestand, LOCK_EX)) throw new RuntimeException('Opslagbestand is bezet.');
            ftruncate($bestand, 0);
            rewind($bestand);
            $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            if (fwrite($bestand, $json) === false) throw new RuntimeException('Opslaan is mislukt.');
            fflush($bestand);
            flock($bestand, LOCK_UN);
        } finally {
            fclose($bestand);
        }
    }
}
