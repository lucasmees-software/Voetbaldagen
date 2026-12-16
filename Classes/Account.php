<?php
require_once __DIR__ . '/../Database/Connection.php';

class Account
{
    private function db(): PDO
    {
        global $pdo;
        return $pdo;
    }

    public function inloggen(string $email, string $wachtwoord): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT account_id, email, wachtwoord_hash, rol, kaderlid_id, actief
             FROM account
             WHERE email = ?
             LIMIT 1'
        );
        $stmt->execute([strtolower(trim($email))]);
        $gebruiker = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$gebruiker || (int) $gebruiker['actief'] !== 1) {
            return null;
        }

        $rol = strtoupper(trim((string) ($gebruiker['rol'] ?? '')));
        if (!in_array($rol, ['KADERLID', 'BEHEERDER'], true)) {
            return null;
        }

        if ($rol === 'KADERLID') {
            if (empty($gebruiker['kaderlid_id'])) {
                return null;
            }

            $controle = $this->db()->prepare(
                'SELECT 1 FROM kaderlid WHERE kaderlid_id = ? LIMIT 1'
            );
            $controle->execute([(int) $gebruiker['kaderlid_id']]);
            if (!$controle->fetchColumn()) {
                return null;
            }
        }

        if (!password_verify($wachtwoord, (string) $gebruiker['wachtwoord_hash'])) {
            return null;
        }

        if (password_needs_rehash((string) $gebruiker['wachtwoord_hash'], PASSWORD_DEFAULT)) {
            $update = $this->db()->prepare(
                'UPDATE account SET wachtwoord_hash = ? WHERE account_id = ?'
            );
            $update->execute([
                password_hash($wachtwoord, PASSWORD_DEFAULT),
                (int) $gebruiker['account_id']
            ]);
        }

        unset($gebruiker['wachtwoord_hash'], $gebruiker['actief']);
        return $gebruiker;
    }

    public function emailBestaat(string $email): bool
    {
        $stmt = $this->db()->prepare('SELECT 1 FROM account WHERE email = ? LIMIT 1');
        $stmt->execute([trim($email)]);
        return (bool) $stmt->fetchColumn();
    } 

    public function aanmaken(string $email, string $wachtwoord, string $rol, ?int $kaderlidId = null): void
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Ongeldig e-mailadres.');
        }
        if (strlen($wachtwoord) < 12 || strlen($wachtwoord) > 4096) {
            throw new InvalidArgumentException('Het wachtwoord moet minimaal 12 tekens bevatten.');
        }
        if (!in_array($rol, ['BEHEERDER', 'KADERLID'], true)) {
            throw new InvalidArgumentException('Ongeldige rol.');
        }
        if ($rol === 'KADERLID') {
            if (!$kaderlidId) {
                throw new InvalidArgumentException('Kies een kaderlid.');
            }
            $controle = $this->db()->prepare(
                'SELECT 1 FROM kaderlid WHERE kaderlid_id = ? LIMIT 1'
            );
            $controle->execute([$kaderlidId]);
            if (!$controle->fetchColumn()) {
                throw new InvalidArgumentException('Het gekozen kaderlid bestaat niet.');
            }
        }
        if ($rol === 'BEHEERDER') $kaderlidId = null;
        $stmt = $this->db()->prepare('INSERT INTO account (email, wachtwoord_hash, rol, kaderlid_id, actief) VALUES (?, ?, ?, ?, 1)');
        $stmt->execute([$email, password_hash($wachtwoord, PASSWORD_DEFAULT), $rol, $kaderlidId]);
    }
    public function gebruikers(): array
    {
        $sql = "SELECT a.account_id, a.email, a.rol, a.kaderlid_id, a.actief,
                CONCAT(k.voornaam, ' ', k.achternaam) AS kaderlid_naam
            FROM account a LEFT JOIN kaderlid k ON k.kaderlid_id = a.kaderlid_id
            ORDER BY a.email";
        return $this->db()->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function kaderledenZonderAccount(): array
    {
        return $this->db()->query("SELECT k.kaderlid_id, k.voornaam, k.achternaam, k.email
            FROM kaderlid k LEFT JOIN account a ON a.kaderlid_id = k.kaderlid_id
            WHERE a.account_id IS NULL ORDER BY k.achternaam, k.voornaam")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function statusWijzigen(int $id, int $actief): void
    {
        $stmt = $this->db()->prepare('UPDATE account SET actief = ? WHERE account_id = ?');
        $stmt->execute([$actief ? 1 : 0, $id]);
    }

    public function wachtwoordWijzigen(int $id, string $wachtwoord): void
    {
        $stmt = $this->db()->prepare('UPDATE account SET wachtwoord_hash = ? WHERE account_id = ?');
        $stmt->execute([password_hash($wachtwoord, PASSWORD_DEFAULT), $id]);
    }   
    public function verwijderen(int $id): void
    {
        $stmt = $this->db()->prepare('DELETE FROM account WHERE account_id = ?');
        $stmt->execute([$id]);
    }
}