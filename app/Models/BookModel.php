<?php
namespace App\Models;

use PDO;
use PDOException;

class BookModel
{
    private PDO $db;
    private string $table = 'books';

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Fetches a single book by its primary key.
     *
     * @param int $bookId The ID of the book.
     * @return array|null The book data or null if not found.
     */
    public function findById(int $bookId): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE idBook = :id");
        $stmt->execute([':id' => $bookId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Fetches all active books for multiple class IDs in one query,
     * grouped by class ID. Used to preload book data for the onboarding form.
     *
     * @param array $classIds
     * @return array Keyed by classId, each value is an array of book rows (idBook, name, price).
     */
    public function getBooksByClassIds(array $classIds): array
    {
        if (empty($classIds)) {
            return [];
        }
        $ids = implode(',', array_map('intval', $classIds));
        $sql = "
            SELECT
                c.idClasses,
                b.idBook,
                b.name,
                b.price
            FROM classes c
            JOIN book_sets bs    ON c.idBookSet  = bs.idBookSet
            JOIN book_set_books bsb ON bs.idBookSet = bsb.idBookSet
            JOIN books b         ON bsb.idBook   = b.idBook
            WHERE c.idClasses IN ($ids)
              AND b.is_active  = 1
              AND bs.is_active = 1
            ORDER BY c.idClasses, b.name
        ";
        $rows   = $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        $result = [];
        foreach ($rows as $row) {
            $result[(int)$row['idClasses']][] = [
                'idBook' => (int)   $row['idBook'],
                'name'   =>         $row['name'],
                'price'  => (float) $row['price'],
            ];
        }
        return $result;
    }

    /**
     * Fetches all books from the database, regardless of their set.
     * Useful for a general book management list.
     *
     * @return array A list of all books.
     */
    public function getAllBooks(): array
    {
        $stmt = $this->db->query("SELECT * FROM {$this->table} ORDER BY name");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Fetches all active books for a specific class ID by finding the class's assigned book set.
     * This is used in the fee payment module.
     *
     * @param int $classId The ID of the student's current class.
     * @return array A list of books for that class.
     */
    public function getBooksByClassId(int $classId): array
    {
        // This query finds the book set for the given class, then joins to find all books in that set.
        $sql = "
            SELECT
                b.idBook,
                b.name,
                b.price
            FROM classes c
            JOIN book_sets bs ON c.idBookSet = bs.idBookSet
            JOIN book_set_books bsb ON bs.idBookSet = bsb.idBookSet
            JOIN books b ON bsb.idBook = b.idBook
            WHERE c.idClasses = :class_id
              AND b.is_active = 1
              AND bs.is_active = 1
            ORDER BY b.name
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':class_id' => $classId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Creates a new book record.
     *
     * @param string $name The name of the book.
     * @param float $price The price of the book.
     * @param bool $isActive The active status of the book.
     * @return int|false The ID of the newly created book, or false on failure.
     */
    public function create(string $name, float $price, bool $isActive = true): int|false
    {
        $sql = "INSERT INTO {$this->table} (name, price, is_active) VALUES (:name, :price, :is_active)";
        $stmt = $this->db->prepare($sql);
        $success = $stmt->execute([
            ':name' => $name,
            ':price' => $price,
            ':is_active' => (int)$isActive
        ]);

        return $success ? (int)$this->db->lastInsertId() : false;
    }

    /**
     * Updates an existing book record.
     *
     * @param int $bookId The ID of the book to update.
     * @param string $name The new name.
     * @param float $price The new price.
     * @param bool $isActive The new active status.
     * @return bool True on success, false on failure.
     */
    public function update(int $bookId, string $name, float $price, bool $isActive): bool
    {
        $sql = "
            UPDATE {$this->table}
            SET name = :name,
                price = :price,
                is_active = :is_active
            WHERE idBook = :id
        ";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':id' => $bookId,
            ':name' => $name,
            ':price' => $price,
            ':is_active' => (int)$isActive
        ]);
    }

    /**
     * Deletes a book from the database.
     * Note: ON DELETE CASCADE will handle removing links in book_set_books.
     *
     * @param int $bookId The ID of the book to delete.
     * @return bool True on success, false on failure.
     */
    public function delete(int $bookId): bool
    {
        $stmt = $this->db->prepare("DELETE FROM {$this->table} WHERE idBook = :id");
        return $stmt->execute([':id' => $bookId]);
    }
}