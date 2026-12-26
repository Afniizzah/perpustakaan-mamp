<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
$staff = require_role(['librarian', 'staff', 'admin']);
$processorId = (int)$staff['id'];


if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method harus POST']);
    exit;
}
$staff = require_role(['librarian', 'staff', 'admin']);
$processorId = (int)$staff['id'];

$input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
$loanId = (int)($input['loan_id'] ?? 0);
$action = strtolower(trim($input['action'] ?? ''));


if ($loanId <= 0 || !in_array($action, ['approve', 'reject', 'return'], true)) {
    http_response_code(400);
    echo json_encode(['error' => 'loan_id dan action wajib valid']);
    exit;
}

$pdo = getDB();

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('
        SELECT l.*, b.title, b.available_stock
        FROM loans l
        JOIN books b ON l.book_id = b.id
        WHERE l.id = ? FOR UPDATE
    ');
    $stmt->execute([$loanId]);
    $loan = $stmt->fetch();

    if (!$loan) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode(['error' => 'Data peminjaman tidak ditemukan']);
        exit;
    }

    if ($action === 'approve') {
        if ($loan['status'] !== 'pending' || (int)$loan['available_stock'] <= 0) {
            $pdo->rollBack();
            http_response_code(409);
            echo json_encode(['error' => 'Tidak bisa disetujui (status bukan pending atau stok habis)']);
            exit;
        }
        $pdo->prepare('UPDATE loans SET status = "borrowed", processed_by = ? WHERE id = ?')
            ->execute([$processorId, $loanId]);
        $pdo->prepare('UPDATE books SET available_stock = available_stock - 1 WHERE id = ?')
            ->execute([$loan['book_id']]);
        $msg = 'Peminjaman "' . $loan['title'] . '" disetujui.';
        $status = 'borrowed';
        $fine = 0;
    } elseif ($action === 'reject') {
        if ($loan['status'] !== 'pending') {
            $pdo->rollBack();
            http_response_code(409);
            echo json_encode(['error' => 'Hanya pinjaman pending yang bisa ditolak']);
            exit;
        }
        $pdo->prepare('UPDATE loans SET status = "rejected", processed_by = ? WHERE id = ?')
            ->execute([$processorId, $loanId]);
        $msg = 'Pengajuan pinjam "' . $loan['title'] . '" ditolak.';
        $status = 'rejected';
        $fine = 0;
    } else {
        if (!in_array($loan['status'], ['borrowed', 'overdue'], true)) {
            $pdo->rollBack();
            http_response_code(409);
            echo json_encode(['error' => 'Hanya pinjaman aktif yang bisa dikembalikan']);
            exit;
        }
        $now = new DateTimeImmutable();
        $due = new DateTimeImmutable($loan['due_date']);
        $daysLate = $now > $due ? (int)$due->diff($now)->days : 0;
        $fine = $daysLate * 2000;

        $pdo->prepare('
            UPDATE loans
            SET status = "returned", returned_at = NOW(), fine_amount = ?, processed_by = ?
            WHERE id = ?
        ')->execute([$fine, $processorId, $loanId]);
        $pdo->prepare('UPDATE books SET available_stock = available_stock + 1 WHERE id = ?')
            ->execute([$loan['book_id']]);
        $msg = 'Buku "' . $loan['title'] . '" dikembalikan.' . ($fine > 0 ? " Denda: Rp{$fine}." : '');
        $status = 'returned';
    }

    $pdo->prepare('INSERT INTO notifications (user_id, loan_id, message) VALUES (?, ?, ?)')
        ->execute([$loan['user_id'], $loanId, $msg]);

    $pdo->commit();
    echo json_encode(['loan_id' => $loanId, 'status' => $status, 'fine_amount' => $fine]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['error' => 'Gagal memproses aksi']);
}
