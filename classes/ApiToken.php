<?php
require_once __DIR__ . '/Database.php';

// Ekjon user er API token (AI app ke tar hoye kaj korte deya)
// Asol token kokhono database e thake na, shudhu tar hash thake
class ApiToken
{
    public const MAX_PER_USER = 3;

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function listForUser(int $userId): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, name, token_hint, created_at, last_used_at
             FROM api_tokens WHERE user_id = ? ORDER BY id DESC"
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public function countForUser(int $userId): int
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM api_tokens WHERE user_id = ?");
        $stmt->execute([$userId]);
        return (int)$stmt->fetchColumn();
    }

    // Notun token banay. Asol token ekbar-i ferot dei; limit hole null
    public function create(int $userId, string $name): ?string
    {
        if ($this->countForUser($userId) >= self::MAX_PER_USER) {
            return null;
        }

        $token = 'ss_' . bin2hex(random_bytes(24));   // 3 + 48 ta okkhor

        $stmt = $this->db->prepare(
            "INSERT INTO api_tokens (user_id, name, token_hash, token_hint, created_at)
             VALUES (?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $userId,
            $name,
            hash('sha256', $token),
            substr($token, -4),
            date('Y-m-d H:i:s'),
        ]);

        return $token;
    }

    public function revoke(int $id, int $userId): bool
    {
        $stmt = $this->db->prepare("DELETE FROM api_tokens WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        return $stmt->rowCount() > 0;
    }

    // Token mille user id ferot dei (ar last_used_at bodle dei), na hole null
    public function authenticate(string $token): ?int
    {
        // Akriti thik na hole database e-i jai na
        if (!preg_match('/^ss_[a-f0-9]{48}$/', $token)) {
            return null;
        }

        $stmt = $this->db->prepare("SELECT id, user_id FROM api_tokens WHERE token_hash = ?");
        $stmt->execute([hash('sha256', $token)]);
        $row = $stmt->fetch();

        if (!$row) {
            return null;
        }

        $this->db->prepare("UPDATE api_tokens SET last_used_at = ? WHERE id = ?")
                 ->execute([date('Y-m-d H:i:s'), $row['id']]);

        return (int)$row['user_id'];
    }
}