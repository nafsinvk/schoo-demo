<?php
namespace App\Models;

use PDO;

/**
 * Curriculum streams — CBSE, British, Arabic and so on.
 *
 * A school running one curriculum has exactly one row here and never thinks about it: the
 * class form hides the field entirely when there is only one stream.
 *
 * Retired rather than deleted, because classes point at it.
 */
class StreamModel
{
    private PDO $db;

    public function __construct(PDO $db) { $this->db = $db; }

    /** @return list<array> active streams, with how many classes each holds */
    public function all(bool $activeOnly = true): array
    {
        $sql = "SELECT s.*,
                       (SELECT COUNT(*) FROM classes c
                         WHERE c.idStream = s.idStream AND c.is_active = 1) AS class_count
                  FROM streams s";
        if ($activeOnly) {
            $sql .= " WHERE s.is_active = 1";
        }
        $sql .= " ORDER BY s.sort_order, s.name";

        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function count(): int
    {
        return (int) $this->db->query("SELECT COUNT(*) FROM streams WHERE is_active = 1")->fetchColumn();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM streams WHERE idStream = :id");
        $stmt->execute([':id' => $id]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function create(string $name, ?string $shortName): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO streams (name, short_name, sort_order)
             VALUES (:n, :s, (SELECT COALESCE(MAX(x.sort_order), 0) + 1 FROM streams x))"
        );
        $stmt->execute([':n' => $name, ':s' => $shortName ?: null]);

        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, string $name, ?string $shortName): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE streams SET name = :n, short_name = :s WHERE idStream = :id"
        );

        return $stmt->execute([':n' => $name, ':s' => $shortName ?: null, ':id' => $id]);
    }

    /** Refuses while classes still point at it — the caller shows the count instead. */
    public function retire(int $id): bool
    {
        $stmt = $this->db->prepare("UPDATE streams SET is_active = 0 WHERE idStream = :id");

        return $stmt->execute([':id' => $id]);
    }

    public function classCount(int $id): int
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM classes WHERE idStream = :id");
        $stmt->execute([':id' => $id]);

        return (int) $stmt->fetchColumn();
    }
}
