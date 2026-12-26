<?php
require_once __DIR__ . '/db.php';

$pdo = getDB();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $stmt = $pdo->query('
        SELECT l.id, l.user_id, u.full_name AS borrower, u.member_code,
               l.book_id, b.title AS book_title,
               l.borrowed_at, l.due_date, l.returned_at, l.status, l.fine_amount
        FROM loans l
        JOIN users u ON l.user_id = u.id
        JOIN books b ON l.book_id = b.id
        ORDER BY l.id DESC
    ');
    echo json_encode(['data' => $stmt->fetchAll()]);
    exit;
}

if ($method === 'POST') {
    require_once __DIR__ . '/auth.php';
    $authUser = require_login();

    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $bookId = (int)($input['book_id'] ?? 0);
    $days = max(1, min(30, (int)($input['days'] ?? 7)));

    $canManageOthers = in_array($authUser['role'] ?? '', ['librarian', 'staff', 'admin'], true);
    $userId = ($canManageOthers && !empty($input['user_id']))
        ? (int)$input['user_id']
        : (int)$authUser['id'];

    if ($userId <= 0 || $bookId <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'user_id dan book_id wajib diisi']);
        exit;
    }

    try {
        $pdo->beginTransaction();

        $bookStmt = $pdo->prepare('SELECT id, title, available_stock FROM books WHERE id = ? FOR UPDATE');
        $bookStmt->execute([$bookId]);
        $book = $bookStmt->fetch();

        if (!$book || (int)$book['available_stock'] <= 0) {
            $pdo->rollBack();
            http_response_code(409);
            echo json_encode(['error' => 'Buku tidak ditemukan atau stok habis']);
            exit;
        }

        $dueDate = (new DateTimeImmutable("+{$days} days"))->format('Y-m-d H:i:s');
        $insertLoan = $pdo->prepare('
            INSERT INTO loans (user_id, book_id, due_date, status, notes)
            VALUES (?, ?, ?, "pending", ?)
        ');
        $insertLoan->execute([$userId, $bookId, $dueDate, $input['notes'] ?? null]);
        $loanId = (int)$pdo->lastInsertId();

        $insertNotif = $pdo->prepare('
            INSERT INTO notifications (user_id, loan_id, message)
            VALUES (?, ?, ?)
        ');
        $insertNotif->execute([
            $userId,
            $loanId,
            'Pengajuan pinjam "' . $book['title'] . '" menunggu persetujuan pustakawan.'
        ]);

        $pdo->commit();
        http_response_code(201);
        echo json_encode(['id' => $loanId, 'status' => 'pending', 'due_date' => $dueDate]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(500);
        echo json_encode(['error' => 'Gagal memproses peminjaman']);
    }
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Method tidak diizinkan']);
