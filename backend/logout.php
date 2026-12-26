<?php
require_once __DIR__ . '/auth.php';
$_SESSION = [];
if (session_id() !== '') {
    session_destroy();
}
echo json_encode(['ok' => true]);
