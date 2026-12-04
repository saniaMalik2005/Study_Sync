<?php
require_once __DIR__ . '/Database.php';

// User er chhoto pochhondo (ekhon shudhu theme) database e rakhe
class Preferences
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function getTheme(int $userId): ?string
    {
        $stmt = $this->db->prepare("SELECT theme FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $theme = $stmt->fetchColumn();
        return $theme !== false ? (string)$theme : null;
    }

    public function setTheme(int $userId, string $theme): bool
    {
        $stmt = $this->db->prepare("UPDATE users SET theme = ? WHERE id = ?");
        return $stmt->execute([$theme, $userId]);
    }
}