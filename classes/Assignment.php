<?php
require_once __DIR__ . '/Database.php';

class Assignment
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    // Search/filter er jonno WHERE ongsho banano (shob jaygay user_id thakbe)
    private function buildWhere(int $userId, array $filters): array
    {
        $where  = ['a.user_id = ?'];
        $params = [$userId];

        if (!empty($filters['search'])) {
            // % ar _ ke sadharon lekha hishebe dhora
            $safe = addcslashes($filters['search'], '%_\\');
            $where[]  = 'a.title LIKE ?';
            $params[] = '%' . $safe . '%';
        }
        if (!empty($filters['subject_id'])) {
            $where[]  = 'a.subject_id = ?';
            $params[] = (int)$filters['subject_id'];
        }
        if (!empty($filters['priority'])) {
            $where[]  = 'a.priority = ?';
            $params[] = $filters['priority'];
        }
        if (!empty($filters['status'])) {
            $where[]  = 'a.status = ?';
            $params[] = $filters['status'];
        }

        return [implode(' AND ', $where), $params];
    }

    // Sob value ke prepared statement e bind kora
    private function bindAll(PDOStatement $stmt, array $params): int
    {
        $i = 1;
        foreach ($params as $value) {
            $stmt->bindValue($i++, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        return $i;
    }

    // Ek page er assignment (search + filter + pagination)
    public function getFiltered(int $userId, array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->buildWhere($userId, $filters);

        $sql = "SELECT a.*, s.subject_name
                FROM assignments a
                JOIN subjects s ON s.id = a.subject_id
                WHERE $where
                ORDER BY (a.status = 'completed') ASC, a.due_date ASC, a.id DESC
                LIMIT ? OFFSET ?";

        $stmt = $this->db->prepare($sql);
        $next = $this->bindAll($stmt, $params);
        $stmt->bindValue($next++, $limit, PDO::PARAM_INT);
        $stmt->bindValue($next, $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    // CSV export: pagination chhara, filter milay sob assignment (sorbocho $max ta)
    public function getAllForExport(int $userId, array $filters, int $max = 5000): array
    {
        [$where, $params] = $this->buildWhere($userId, $filters);

        $sql = "SELECT a.title, s.subject_name, a.description, a.priority,
                       a.due_date, a.status, a.created_at
                FROM assignments a
                JOIN subjects s ON s.id = a.subject_id
                WHERE $where
                ORDER BY a.due_date ASC, a.id ASC
                LIMIT ?";

        $stmt = $this->db->prepare($sql);
        $next = $this->bindAll($stmt, $params);
        $stmt->bindValue($next, $max, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    // Filter milay mot koyta assignment (pagination er jonno)
    public function countFiltered(int $userId, array $filters): int
    {
        [$where, $params] = $this->buildWhere($userId, $filters);

        $stmt = $this->db->prepare("SELECT COUNT(*) FROM assignments a WHERE $where");
        $this->bindAll($stmt, $params);
        $stmt->execute();

        return (int)$stmt->fetchColumn();
    }

    // Ekta assignment (sudhu nijer hole)
    public function findForUser(int $id, int $userId): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM assignments WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(int $userId, int $subjectId, string $title, string $description,
                           string $priority, string $dueDate, string $status): bool
    {
        $stmt = $this->db->prepare(
            "INSERT INTO assignments (user_id, subject_id, title, description, priority, due_date, status)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        return $stmt->execute([
            $userId, $subjectId, $title,
            $description !== '' ? $description : null,
            $priority, $dueDate, $status,
        ]);
    }

    public function update(int $id, int $userId, int $subjectId, string $title, string $description,
                           string $priority, string $dueDate, string $status): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE assignments
             SET subject_id = ?, title = ?, description = ?, priority = ?, due_date = ?, status = ?
             WHERE id = ? AND user_id = ?"
        );
        return $stmt->execute([
            $subjectId, $title,
            $description !== '' ? $description : null,
            $priority, $dueDate, $status, $id, $userId,
        ]);
    }

    // Sudhu status bodlano (AJAX er jonno)
    public function updateStatus(int $id, int $userId, string $status): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE assignments SET status = ? WHERE id = ? AND user_id = ?"
        );
        return $stmt->execute([$status, $id, $userId]);
    }

    public function delete(int $id, int $userId): bool
    {
        $stmt = $this->db->prepare("DELETE FROM assignments WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        return $stmt->rowCount() > 0;
    }
}