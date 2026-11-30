<?php
require_once __DIR__ . '/Database.php';

// Dashboard er shob "porar" query ekhane (kichu bodlay na)
class DashboardStats
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    // Status onujayi koyta assignment
    public function statusCounts(int $userId): array
    {
        $counts = ['pending' => 0, 'in_progress' => 0, 'completed' => 0];

        $stmt = $this->db->prepare(
            "SELECT status, COUNT(*) AS total FROM assignments WHERE user_id = ? GROUP BY status"
        );
        $stmt->execute([$userId]);

        foreach ($stmt->fetchAll() as $row) {
            $counts[$row['status']] = (int)$row['total'];
        }
        return $counts;
    }

    // Somoy periye geche, kintu ekhono sesh hoyni
    public function overdueCount(int $userId, string $today): int
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM assignments
             WHERE user_id = ? AND status != 'completed' AND due_date < ?"
        );
        $stmt->execute([$userId, $today]);
        return (int)$stmt->fetchColumn();
    }

    // Sesh hoyni emon assignment, $until tarikh porjonto (overdue gulo-o ashbe)
    public function dueSoon(int $userId, string $until, int $limit): array
    {
        $stmt = $this->db->prepare(
            "SELECT a.id, a.title, a.due_date, a.priority, a.status, s.subject_name
             FROM assignments a
             JOIN subjects s ON s.id = a.subject_id
             WHERE a.user_id = ? AND a.status != 'completed' AND a.due_date <= ?
             ORDER BY a.due_date ASC, a.id ASC
             LIMIT ?"
        );
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $until, PDO::PARAM_STR);
        $stmt->bindValue(3, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    // Subject ar status onujayi gona (chart er jonno)
    public function bySubject(int $userId): array
    {
        $stmt = $this->db->prepare(
            "SELECT s.subject_name, a.status, COUNT(*) AS total
             FROM assignments a
             JOIN subjects s ON s.id = a.subject_id
             WHERE a.user_id = ?
             GROUP BY s.id, s.subject_name, a.status
             ORDER BY s.subject_name ASC"
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    // Ashchhe emon study session
    public function upcomingSessions(int $userId, string $today, int $limit): array
    {
        $stmt = $this->db->prepare(
            "SELECT ss.id, ss.title, ss.study_date, ss.start_time, ss.end_time, s.subject_name
             FROM study_sessions ss
             JOIN subjects s ON s.id = ss.subject_id
             WHERE ss.user_id = ? AND ss.study_date >= ?
             ORDER BY ss.study_date ASC, ss.start_time ASC
             LIMIT ?"
        );
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $today, PDO::PARAM_STR);
        $stmt->bindValue(3, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    // Ei soptahe porar jonno mot koto minute rakha hoyeche
    public function plannedMinutes(int $userId, string $from, string $to): int
    {
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(TIME_TO_SEC(TIMEDIFF(end_time, start_time))), 0)
             FROM study_sessions
             WHERE user_id = ? AND study_date BETWEEN ? AND ?"
        );
        $stmt->execute([$userId, $from, $to]);
        return (int)round(((int)$stmt->fetchColumn()) / 60);
    }
}