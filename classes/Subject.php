<?php
require_once __DIR__ . '/Database.php';

class Subject
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    // Ei user er sob subject
    public function getAllByUser(int $userId): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM subjects WHERE user_id = ? ORDER BY subject_name ASC"
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    // Ekta subject (sudhu nijer hole)
    public function findForUser(int $id, int $userId): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM subjects WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        $subject = $stmt->fetch();
        return $subject ?: null;
    }

    public function create(int $userId, string $name, string $description): bool
    {
        $stmt = $this->db->prepare(
            "INSERT INTO subjects (user_id, subject_name, description) VALUES (?, ?, ?)"
        );
        return $stmt->execute([$userId, $name, $description !== '' ? $description : null]);
    }

    public function update(int $id, int $userId, string $name, string $description): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE subjects SET subject_name = ?, description = ? WHERE id = ? AND user_id = ?"
        );
        return $stmt->execute([$name, $description !== '' ? $description : null, $id, $userId]);
    }

    // Delete: rowCount() 0 hole mane subject nijer na ba nei
    public function delete(int $id, int $userId): bool
    {
        $stmt = $this->db->prepare("DELETE FROM subjects WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        return $stmt->rowCount() > 0;
    }

    // Real rule: assignment ba study session thakle delete kora jabe na
    public function hasLinkedRecords(int $id, int $userId): bool
    {
        $stmt = $this->db->prepare(
            "SELECT
                (SELECT COUNT(*) FROM assignments WHERE subject_id = ? AND user_id = ?) +
                (SELECT COUNT(*) FROM study_sessions WHERE subject_id = ? AND user_id = ?) AS total"
        );
        $stmt->execute([$id, $userId, $id, $userId]);
        return (int)$stmt->fetchColumn() > 0;
    }
}