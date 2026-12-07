<?php
require_once __DIR__ . '/Database.php';

class Routine
{
    // date('N') er mot: 1 = Somobar ... 7 = Robibar
    public const DAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
    public const ALL_DAYS = 127;       // 1+2+4+8+16+32+64
    public const MAX_ITEMS = 30;       // ekjon user sorbocho koyta kaj rakhte parbe

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    // "2026-12-08" -> oi dine er bit (Somobar=1, Mongolbar=2, Budhbar=4 ...)
    public static function bitForDate(string $date): int
    {
        return 1 << ((int)date('N', strtotime($date)) - 1);
    }

    // Kajta ki oi dine korar kotha? (kaj jodar age-r din gulo bad)
    public static function isScheduled(array $item, string $date): bool
    {
        return $item['created_on'] <= $date
            && (((int)$item['days_mask']) & self::bitForDate($date)) > 0;
    }

    // Mask theke din er talika: 21 -> [1, 3, 5]
    public static function daysFromMask(int $mask): array
    {
        $days = [];
        foreach (array_keys(self::DAYS) as $n) {
            if ($mask & (1 << ($n - 1))) {
                $days[] = $n;
            }
        }
        return $days;
    }

    // ---------- Routine er kaj (template) ----------

    public function allItems(int $userId): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM routine_items WHERE user_id = ? ORDER BY time_of_day ASC, id ASC"
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public function countItems(int $userId): int
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM routine_items WHERE user_id = ?");
        $stmt->execute([$userId]);
        return (int)$stmt->fetchColumn();
    }

    public function findForUser(int $id, int $userId): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM routine_items WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(int $userId, string $title, string $time, int $mask, string $createdOn): bool
    {
        $stmt = $this->db->prepare(
            "INSERT INTO routine_items (user_id, title, time_of_day, days_mask, created_on)
             VALUES (?, ?, ?, ?, ?)"
        );
        return $stmt->execute([$userId, $title, $time, $mask, $createdOn]);
    }

    public function update(int $id, int $userId, string $title, string $time, int $mask): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE routine_items SET title = ?, time_of_day = ?, days_mask = ?
             WHERE id = ? AND user_id = ?"
        );
        return $stmt->execute([$title, $time, $mask, $id, $userId]);
    }

    public function delete(int $id, int $userId): bool
    {
        $stmt = $this->db->prepare("DELETE FROM routine_items WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        return $stmt->rowCount() > 0;
    }

    // Prothombar ashle namuna routine (shudhu jodi kono kaj na thake)
    public function seedDefaults(int $userId, string $today): bool
    {
        if ($this->countItems($userId) > 0) {
            return false;
        }

        $samples = [
            ['Wake up',            '06:00:00'],
            ['Exercise',           '07:00:00'],
            ['Study session',      '09:00:00'],
            ['Lunch break',        '13:00:00'],
            ['Review assignments', '20:00:00'],
            ['Go to sleep',        '23:00:00'],
        ];

        $this->db->beginTransaction();
        try {
            foreach ($samples as [$title, $time]) {
                $this->create($userId, $title, $time, self::ALL_DAYS, $today);
            }
            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    // ---------- Ekdin er checklist ----------

    // Oi dine korar kaj gulo, sathe "hoyeche kina" (done = 1 ba 0)
    public function itemsForDate(int $userId, string $date): array
    {
        $stmt = $this->db->prepare(
            "SELECT i.id, i.title, i.time_of_day, i.days_mask, i.created_on,
                    (l.id IS NOT NULL) AS done
             FROM routine_items i
             LEFT JOIN routine_logs l ON l.item_id = i.id AND l.log_date = ?
             WHERE i.user_id = ?
               AND i.created_on <= ?
               AND (i.days_mask & ?) > 0
             ORDER BY i.time_of_day ASC, i.id ASC"
        );
        $stmt->execute([$date, $userId, $date, self::bitForDate($date)]);
        return $stmt->fetchAll();
    }

    // Tik deya ba tule neya. Return: 'ok' | 'not_found' | 'not_scheduled'
    public function setDone(int $itemId, int $userId, string $date, bool $done): string
    {
        $item = $this->findForUser($itemId, $userId);

        if (!$item) {
            return 'not_found';
        }
        if (!self::isScheduled($item, $date)) {
            return 'not_scheduled';
        }

        if ($done) {
            // INSERT IGNORE: ager theke thakle (double click) kichu hoy na
            $stmt = $this->db->prepare(
                "INSERT IGNORE INTO routine_logs (user_id, item_id, log_date, done_at)
                 VALUES (?, ?, ?, ?)"
            );
            $stmt->execute([$userId, $itemId, $date, date('Y-m-d H:i:s')]);
        } else {
            $stmt = $this->db->prepare(
                "DELETE FROM routine_logs WHERE item_id = ? AND user_id = ? AND log_date = ?"
            );
            $stmt->execute([$itemId, $userId, $date]);
        }

        return 'ok';
    }

    // ---------- Shesh $days diner shongkhipto ----------

    // Return: purono theke notun, prottek dine ['date', 'label', 'planned', 'done', 'percent']
    public function weekSummary(int $userId, string $today, int $days = 7): array
    {
        $from  = date('Y-m-d', strtotime($today . ' -' . ($days - 1) . ' days'));
        $items = $this->allItems($userId);

        $stmt = $this->db->prepare(
            "SELECT item_id, log_date FROM routine_logs
             WHERE user_id = ? AND log_date BETWEEN ? AND ?"
        );
        $stmt->execute([$userId, $from, $today]);

        $doneSet = [];
        foreach ($stmt->fetchAll() as $row) {
            $doneSet[$row['item_id'] . '|' . $row['log_date']] = true;
        }

        $result = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date    = date('Y-m-d', strtotime($today . ' -' . $i . ' days'));
            $planned = 0;
            $done    = 0;

            foreach ($items as $item) {
                if (!self::isScheduled($item, $date)) {
                    continue;
                }
                $planned++;
                if (isset($doneSet[$item['id'] . '|' . $date])) {
                    $done++;
                }
            }

            $result[] = [
                'date'    => $date,
                'label'   => date('D', strtotime($date)),
                'planned' => $planned,
                'done'    => $done,
                'percent' => $planned > 0 ? (int)round($done / $planned * 100) : null,
            ];
        }

        return $result;
    }
}