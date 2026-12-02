<?php
/**
 * Contoh konfigurasi database lokal (opsional).
 * Salin file ini menjadi `database.local.php` jika ingin menimpa `.env`
 * saat memakai PostgreSQL lokal. Jangan commit `database.local.php`.
 */

return [
    'host'     => 'localhost',
    'port'     => '5432',
    'dbname'   => 'kino_coin_laundry2',
    'username' => 'postgres',
    'password' => '',
    'sslmode'  => 'prefer',
];
