<?php
require_once __DIR__ . '/auth.php';
echo json_encode(['user' => current_user()]);
