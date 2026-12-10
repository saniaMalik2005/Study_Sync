
<?php
require_once __DIR__ . '/Database.php';

class User
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    // Email ager theke ache kina
    public function emailExists(string $email): bool
    {
        $stmt = $this->db->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        return $stmt->fetch() !== false;
    }

    // Notun user toiri
    public function create(string $name, string $email, string $password): bool
    {
        $hash = password_hash($password, PASSWORD_DEFAULT);

        $stmt = $this->db->prepare(
            "INSERT INTO users (name, email, password) VALUES (?, ?, ?)"
        );

        return $stmt->execute([$name, $email, $hash]);
    }

    // Email diye user khuje ber kora
    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        return $user ?: null;
    }

    // Login check
    public function verifyLogin(string $email, string $password): ?array
    {
        $user = $this->findByEmail($email);

        if ($user && password_verify($password, $user['password'])) {
            return $user;
        }

        return null;
    }

    // ID diye user khuje ber kora
    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$id]);
        $user = $stmt->fetch();

        return $user ?: null;
    }

    // Email onno karo ache kina
    public function emailTakenByOther(string $email, int $id): bool
    {
        $stmt = $this->db->prepare(
            "SELECT id FROM users WHERE email = ? AND id != ?"
        );

        $stmt->execute([$email, $id]);

        return $stmt->fetch() !== false;
    }

    // Name ar email update
    public function updateProfile(int $id, string $name, string $email): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE users SET name = ?, email = ? WHERE id = ?"
        );

        return $stmt->execute([$name, $email, $id]);
    }

    // Profile picture update
    public function updateProfileImage(int $id, string $imagePath): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE users SET profile_image = ? WHERE id = ?"
        );

        return $stmt->execute([$imagePath, $id]);
    }

    // Profile picture remove
    public function removeProfileImage(int $id): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE users SET profile_image = NULL WHERE id = ?"
        );

        return $stmt->execute([$id]);
    }

    // Password change
    public function changePassword(
        int $id,
        string $currentPassword,
        string $newPassword
    ): bool {
        $user = $this->findById($id);

        if (!$user || !password_verify($currentPassword, $user['password'])) {
            return false;
        }

        $hash = password_hash($newPassword, PASSWORD_DEFAULT);

        $stmt = $this->db->prepare(
            "UPDATE users SET password = ? WHERE id = ?"
        );

        return $stmt->execute([$hash, $id]);
    }

    // Admin methods
    public function getRole(int $id): ?string
    {
        $stmt = $this->db->prepare("SELECT role FROM users WHERE id = ?");
        $stmt->execute([$id]);
        $role = $stmt->fetchColumn();

        return $role !== false ? (string)$role : null;
    }

    public function countAll(): int
    {
        return (int)$this->db->query(
            "SELECT COUNT(*) FROM users"
        )->fetchColumn();
    }

    // Admin user pagination
    public function getPage(int $limit, int $offset): array
    {
        $stmt = $this->db->prepare(
            "SELECT u.id, u.name, u.email, u.role, u.created_at,
                    (SELECT COUNT(*) FROM assignments a WHERE a.user_id = u.id) AS assignment_count,
                    (SELECT COUNT(*) FROM subjects s WHERE s.user_id = u.id) AS subject_count
             FROM users u
             ORDER BY u.created_at DESC, u.id DESC
             LIMIT ? OFFSET ?"
        );

        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->bindValue(2, $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function updateRole(int $id, string $role): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE users SET role = ? WHERE id = ?"
        );

        return $stmt->execute([$role, $id]);
    }

    // User delete with all related data
    public function deleteWithData(int $id): bool
    {
        $this->db->beginTransaction();

        try {
            $this->db->prepare(
                "DELETE FROM study_sessions WHERE user_id = ?"
            )->execute([$id]);

            $this->db->prepare(
                "DELETE FROM assignments WHERE user_id = ?"
            )->execute([$id]);

            $this->db->prepare(
                "DELETE FROM subjects WHERE user_id = ?"
            )->execute([$id]);

            $stmt = $this->db->prepare(
                "DELETE FROM users WHERE id = ?"
            );

            $stmt->execute([$id]);
            $deleted = $stmt->rowCount() > 0;

            $this->db->commit();

            return $deleted;

        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }

    // Admin dashboard statistics
    public function adminStats(string $since): array
    {
        $stmt = $this->db->prepare(
            "SELECT
                (SELECT COUNT(*) FROM users) AS users,
                (SELECT COUNT(*) FROM users WHERE role = 'admin') AS admins,
                (SELECT COUNT(*) FROM users WHERE created_at >= ?) AS new_users,
                (SELECT COUNT(*) FROM subjects) AS subjects,
                (SELECT COUNT(*) FROM assignments) AS assignments,
                (SELECT COUNT(*) FROM assignments WHERE status = 'completed') AS completed,
                (SELECT COUNT(*) FROM study_sessions) AS sessions"
        );

        $stmt->execute([$since]);

        return $stmt->fetch();
    }
}
