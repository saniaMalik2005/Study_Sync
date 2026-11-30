<?php
require_once __DIR__ . '/Database.php';

class StudySession
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    // Session list: upcoming / past / all
    public function getByUser(int $userId, string $when, string $today): array
    {
        $sql = "SELECT ss.*, s.subject_name
                FROM study_sessions ss
                JOIN subjects s ON s.id = ss.subject_id
                WHERE ss.user_id = ?";
        $params = [$userId];

        if ($when === 'upcoming') {
            $sql .= " AND ss.study_date >= ?";
            $params[] = $today;
            $order = "ss.study_date ASC, ss.start_time ASC";
        } elseif ($when === 'past') {
            $sql .= " AND ss.study_date < ?";
            $params[] = $today;
            $order = "ss.study_date DESC, ss.start_time DESC";
        } else {
            $order = "ss.study_date DESC, ss.start_time ASC";
        }

        $sql .= " ORDER BY $order LIMIT 100";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // Ekta session (sudhu nijer hole)
    public function findForUser(int $id, int $userId): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM study_sessions WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    // Real rule: same din e somoy mile jay emon onno session khuje ber kora
    // FOR UPDATE: check ar save er majhkhane onno request dhukte dey na
    private function findOverlap(int $userId, string $date, string $start, string $end, int $excludeId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT id, title, start_time, end_time
             FROM study_sessions
             WHERE user_id = ?
               AND study_date = ?
               AND id != ?
               AND start_time < ?
               AND end_time > ?
             LIMIT 1
             FOR UPDATE"
        );
        $stmt->execute([$userId, $date, $excludeId, $end, $start]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    // Return: ['ok' => true/false, 'conflict' => mile jawa session ba null]
    public function create(int $userId, int $subjectId, string $title,
                           string $date, string $start, string $end): array
    {
        $this->db->beginTransaction();

        try {
            $conflict = $this->findOverlap($userId, $date, $start, $end, 0);
            if ($conflict) {
                $this->db->rollBack();
                return ['ok' => false, 'conflict' => $conflict];
            }

            $stmt = $this->db->prepare(
                "INSERT INTO study_sessions (user_id, subject_id, title, study_date, start_time, end_time)
                 VALUES (?, ?, ?, ?, ?, ?)"
            );
            $stmt->execute([$userId, $subjectId, $title, $date, $start, $end]);

            $this->db->commit();
            return ['ok' => true, 'conflict' => null];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function update(int $id, int $userId, int $subjectId, string $title,
                           string $date, string $start, string $end): array
    {
        $this->db->beginTransaction();

        try {
            // Nijeke bad diye check (excludeId = $id)
            $conflict = $this->findOverlap($userId, $date, $start, $end, $id);
            if ($conflict) {
                $this->db->rollBack();
                return ['ok' => false, 'conflict' => $conflict];
            }

            $stmt = $this->db->prepare(
                "UPDATE study_sessions
                 SET subject_id = ?, title = ?, study_date = ?, start_time = ?, end_time = ?
                 WHERE id = ? AND user_id = ?"
            );
            $stmt->execute([$subjectId, $title, $date, $start, $end, $id, $userId]);

            $this->db->commit();
            return ['ok' => true, 'conflict' => null];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function delete(int $id, int $userId): bool
    {
        $stmt = $this->db->prepare("DELETE FROM study_sessions WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        return $stmt->rowCount() > 0;
    }
}