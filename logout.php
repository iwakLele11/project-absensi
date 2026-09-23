<?php
/**
 * logout.php — Hapus session lalu kembali ke halaman login.
 */
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/functions.php';

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}

session_destroy();

// Session baru hanya untuk menyimpan flash message.
session_start();
session_regenerate_id(true);
set_flash('success', 'Anda telah keluar dari sistem. Sampai jumpa kembali!');

redirect('login.php');
