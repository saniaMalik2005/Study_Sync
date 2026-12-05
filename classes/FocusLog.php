<?php
require_once __DIR__ . '/Database.php';

class FocusLog
{
    // Ekdine kom pokkhe koto minute porle din ta "streak" e gona hobe
    // (jemon 10 korle, 10 minute er kom porle streak hobe na)
    public const STREAK_MIN_MINUTES = 1;

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    // Ekta sesh howa focus session jomano
    public function create(int $userId, ?int $subjectId, int $minutes, string $date): bool
    {
        $stmt = $this->db->prepare(
            "INSERT INTO focus_logs (user_id, subject_id, minutes, focus_date, completed_at)
             VALUES (?, ?, ?, ?, ?)"
        );
        return $stmt->execute([$userId, $subjectId, $minutes, $date, date('Y-m-d H:i:s')]);
    }

    // Prottek dine mot koto minute: ['2026-12-01' => 75, ...]  (sorbocho $days din)
    public function dailyTotals(int $userId, int $days = 400): array
    {
        $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));

        $stmt = $this->db->prepare(
            "SELECT focus_date, SUM(minutes) AS total
             FROM focus_logs
             WHERE user_id = ? AND focus_date >= ?
             GROUP BY focus_date"
        );
        $stmt->execute([$userId, $from]);

        $totals = [];
        foreach ($stmt->fetchAll() as $row) {
            $totals[$row['focus_date']] = (int)$row['total'];
        }
        return $totals;
    }

    // Shesh kuyek ta session
    public function recent(int $userId, int $limit): array
    {
        $stmt = $this->db->prepare(
            "SELECT f.minutes, f.completed_at, s.subject_name
             FROM focus_logs f
             LEFT JOIN subjects s ON s.id = f.subject_id
             WHERE f.user_id = ?
             ORDER BY f.id DESC
             LIMIT ?"
        );
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    // Streak hishab: ekhon koto din tana, ar shobchheye boro tana koto din
    public static function streaks(array $totals, string $today): array
    {
        // Je din gulo streak er jonno joggo
        $good = [];
        foreach ($totals as $date => $minutes) {
            if ($minutes >= self::STREAK_MIN_MINUTES) {
                $good[$date] = true;
            }
        }

        $yesterday = date('Y-m-d', strtotime($today . ' -1 day'));
        $todayDone = isset($good[$today]);

        // Ekhon er streak: aj bad gele gotokal theke gona shuru (aj ekhono shesh hoyni)
        $current = 0;
        $cursor  = $todayDone ? $today : $yesterday;
        while (isset($good[$cursor])) {
            $current++;
            $cursor = date('Y-m-d', strtotime($cursor . ' -1 day'));
        }

        // Shobchheye boro streak
        $dates = array_keys($good);
        sort($dates);

        $best = 0;
        $run  = 0;
        $prev = null;
        foreach ($dates as $date) {
            if ($prev !== null && $date === date('Y-m-d', strtotime($prev . ' +1 day'))) {
                $run++;
            } else {
                $run = 1;
            }
            $best = max($best, $run);
            $prev = $date;
        }

        return ['current' => $current, 'best' => $best, 'today_done' => $todayDone];
    }
}