<?php
require_once __DIR__ . '/Database.php';

// "Crunch day" khuje ber kore: je dine onek kaj jomeche kintu porar somoy kom
class Workload
{
    // Prottek assignment sesh korte koto minute lagbe (ekta ondaj, nijer moto bodlate paro)
    private const MINUTES = ['high' => 120, 'medium' => 60, 'low' => 30];

    // Deadline er age koto din porjonto kora study session gona hobe
    private const LOOKBACK_DAYS = 4;

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    // Aschhe $days dine kon kon din jhunki-te, shey tothyo
    public function crunchDays(int $userId, string $today, int $days = 14): array
    {
        $until = date('Y-m-d', strtotime($today . ' +' . ($days - 1) . ' days'));

        // 1. Ei somoyer moddhe sesh hoyni emon assignment
        $stmt = $this->db->prepare(
            "SELECT a.id, a.title, a.priority, a.due_date, a.subject_id, s.subject_name
             FROM assignments a
             JOIN subjects s ON s.id = a.subject_id
             WHERE a.user_id = ? AND a.status != 'completed'
               AND a.due_date BETWEEN ? AND ?
             ORDER BY a.due_date ASC, FIELD(a.priority, 'high', 'medium', 'low') ASC, a.id ASC"
        );
        $stmt->execute([$userId, $today, $until]);
        $assignments = $stmt->fetchAll();

        if (empty($assignments)) {
            return [];
        }

        // 2. Ei somoyer moddhe thik kora study session (minute hishebe)
        $stmt = $this->db->prepare(
            "SELECT subject_id, study_date,
                    TIME_TO_SEC(TIMEDIFF(end_time, start_time)) / 60 AS minutes
             FROM study_sessions
             WHERE user_id = ? AND study_date BETWEEN ? AND ?"
        );
        $stmt->execute([$userId, $today, $until]);
        $sessions = $stmt->fetchAll();

        // 3. Deadline er din onujayi ek kore ekshathe
        $byDate = [];
        foreach ($assignments as $a) {
            $byDate[$a['due_date']][] = $a;
        }

        $alerts = [];

        foreach ($byDate as $date => $items) {
            $count     = count($items);
            $needed    = 0;
            $subjectIds = [];

            foreach ($items as $it) {
                $needed += self::MINUTES[$it['priority']] ?? 60;
                $subjectIds[(int)$it['subject_id']] = true;
            }

            // Porar somoy dhorbo: deadline er age LOOKBACK_DAYS din theke deadline porjonto (ajker age na)
            $from = max($today, date('Y-m-d', strtotime($date . ' -' . self::LOOKBACK_DAYS . ' days')));

            $planned = 0;
            foreach ($sessions as $s) {
                $sameSubject = isset($subjectIds[(int)$s['subject_id']]);
                if ($sameSubject && $s['study_date'] >= $from && $s['study_date'] <= $date) {
                    $planned += (int)round((float)$s['minutes']);
                }
            }

            $gap       = $needed - $planned;
            $daysUntil = (int)round((strtotime($date) - strtotime($today)) / 86400);

            // Shotorko korar shorto
            $worthWarning = ($daysUntil <= 7 && $gap >= 60) || $count >= 3;
            if (!$worthWarning) {
                continue;
            }

            $urgent = $count >= 3 || $gap >= 180 || $daysUntil <= 2;

            $alerts[] = [
                'date'       => $date,
                'days_until' => $daysUntil,
                'count'      => $count,
                'items'      => $items,
                'needed'     => $needed,
                'planned'    => $planned,
                'gap'        => max(0, $gap),
                'level'      => $urgent ? 'danger' : 'warning',
            ];
        }

        return $alerts;
    }
}