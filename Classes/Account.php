<?php
require_once __DIR__ . '/../Database/Connection.php';

class Account
{
    private function db(): PDO
    {
        global $pdo;
        return $pdo;
    }

    public function emailBestaat(string $email): bool
    {
        $stmt = $this->db()->prepare('SELECT 1 FROM account WHERE email = ? LIMIT 1');
        $stmt->execute([trim($email)]);
        return (bool) $stmt->fetchColumn();
    } 

    public function aanmaken(string $email, string $wachtwoord, string $rol, ?int $kaderlidId = null): void
    {
        if (!in_array($rol, ['BEHEERDER', 'KADERLID'], true)) {
            throw new InvalidArgumentException('Ongeldige rol.');
        }
        if ($rol === 'KADERLID' && !$kaderlidId) {
            throw new InvalidArgumentException('Kies een kaderlid.');
        }
        if ($rol === 'BEHEERDER') $kaderlidId = null;
        $stmt = $this->db()->prepare('INSERT INTO account (email, wachtwoord_hash, rol, kaderlid_id, actief) VALUES (?, ?, ?, ?, 1)');
        $stmt->execute([strtolower(trim($email)), password_hash($wachtwoord, PASSWORD_DEFAULT), $rol, $kaderlidId]);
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
