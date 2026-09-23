<?php
/**
 * index.php — Titik masuk aplikasi. Mengarahkan user sesuai status login & role.
 *   - belum login  => login.php
 *   - management   => dashboard.php (Dashboard Statistik)
 *   - admin/staff  => absensi.php  (Catat Absensi)
 */
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/functions.php';

redirect(is_login() ? home_url() : 'login.php');
