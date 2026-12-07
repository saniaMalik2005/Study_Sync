<?php
require_once __DIR__ . '/Database.php';

// Calendar er jonno shudhu "porar" query (kichu bodlay na)
class CalendarData
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    // $from theke $to porjonto deadline thaka assignment
    public function assignments(int $userId, string $from, string $to): array
    {
        $stmt = $this->db->prepare(
            "SELECT a.id, a.title, a.priority, a.status, a.due_date, s.subject_name
             FROM assignments a
             JOIN subjects s ON s.id = a.subject_id
             WHERE a.user_id = ? AND a.due_date BETWEEN ? AND ?
             ORDER BY a.due_date ASC, FIELD(a.priority, 'high', 'medium', 'low') ASC, a.id ASC
             LIMIT 500"
        );
        $stmt->execute([$userId, $from, $to]);
        return $stmt->fetchAll();
    }

    // $from theke $to porjonto study session
    public function sessions(int $userId, string $from, string $to): array
    {
        $stmt = $this->db->prepare(
            "SELECT ss.id, ss.title, ss.study_date, ss.start_time, ss.end_time, s.subject_name
             FROM study_sessions ss
             JOIN subjects s ON s.id = ss.subject_id
             WHERE ss.user_id = ? AND ss.study_date BETWEEN ? AND ?
             ORDER BY ss.study_date ASC, ss.start_time ASC
             LIMIT 500"
        );
        $stmt->execute([$userId, $from, $to]);
        return $stmt->fetchAll();
    }
}