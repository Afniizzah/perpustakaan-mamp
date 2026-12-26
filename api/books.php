<?php
require_once __DIR__ . '/db.php';

$pdo = getDB();
$stmt = $pdo->query('
    SELECT b.id, b.isbn, b.title, b.author, b.publication_year, b.shelf_location,
           b.total_stock, b.available_stock, c.name AS category
    FROM books b
    LEFT JOIN categories c ON b.category_id = c.id
    ORDER BY b.title ASC
');

echo json_encode(['data' => $stmt->fetchAll()]);
