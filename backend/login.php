<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method harus POST']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
$email = strtolower(trim($input['email'] ?? ''));
$password = (string)($input['password'] ?? '');

if ($email === '' || $password === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Email dan password wajib diisi.']);
    exit;
}

$pdo = getDB();
$stmt = $pdo->prepare('SELECT id, full_name, email, member_code, role, status, password_hash FROM users WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
$user = $stmt->fetch();

if (
    !$user ||
    ($user['status'] ?? 'active') !== 'active' ||
    empty($user['password_hash']) ||
    !password_verify($password, $user['password_hash'])
) {
    http_response_code(401);
    echo json_encode(['error' => 'Email atau password salah.']);
    exit;
}

session_regenerate_id(true);
$_SESSION['user'] = [
    'id' => (int)$user['id'],
    'name' => $user['full_name'],
    'email' => $user['email'],
    'member_code' => $user['member_code'],
    'role' => $user['role'],
];

echo json_encode(['user' => $_SESSION['user']]);
