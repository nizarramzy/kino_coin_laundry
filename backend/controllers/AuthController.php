<?php
declare(strict_types=1);

// Authentication berbasis akun database
if ($module === 'auth') {
    require_once __DIR__ . '/../helpers/PhoneHelper.php';

    if ($action === 'register') {
        method('POST');
        $b = body();
        need($b, ['nama_pelanggan', 'no_hp', 'password']);
        $name = strval_required($b['nama_pelanggan'], 100);
        $phone = preg_replace('/[\\s()-]+/', '', strval_required($b['no_hp'], 20));
        $password = (string) $b['password'];
        if (!preg_match('/^\\+?[0-9]{9,15}$/', $phone))
            respond(['error' => 'Nomor WhatsApp tidak valid'], 422);
        if (strlen($password) < 8 || strlen($password) > 72)
            respond(['error' => 'Password harus 8 sampai 72 karakter'], 422);
        $phoneVariants = password_reset_phone_variants($phone);

        $conn = getConnection();
        if (!pg_query($conn, 'BEGIN')) {
            throw new RuntimeException('Gagal memulai pendaftaran pelanggan.');
        }
        try {
            $existing = one(
                'SELECT id_pelanggan, nama_pelanggan, password_hash
                 FROM pelanggan
                 WHERE no_hp = ANY($1)
                 FOR UPDATE',
                ['{' . implode(',', $phoneVariants) . '}']
            );
            if ($existing) {
                if (!empty($existing['password_hash'])) {
                    pg_query($conn, 'ROLLBACK');
                    respond(['error' => 'Nomor WhatsApp sudah memiliki akun'], 409);
                }
                if (strcasecmp(trim($existing['nama_pelanggan']), trim($name)) !== 0) {
                    pg_query($conn, 'ROLLBACK');
                    respond(['error' => 'Nama tidak cocok dengan data transaksi pelanggan'], 409);
                }
                $customer = one(
                    'UPDATE pelanggan
                     SET password_hash = ?
                     WHERE id_pelanggan = ?
                     RETURNING id_pelanggan, nama_pelanggan',
                    [password_hash($password, PASSWORD_DEFAULT), (int)$existing['id_pelanggan']]
                );
            } else {
                $nextId = one("SELECT nextval(pg_get_serial_sequence('pelanggan', 'id_pelanggan')) AS id");
                $customerId = (int)$nextId['id'];
                $cardCode = 'KC-P-' . str_pad((string)$customerId, 4, '0', STR_PAD_LEFT);
                $customer = one(
                    'INSERT INTO pelanggan(id_pelanggan, nama_pelanggan, no_hp, password_hash, kode_kartu)
                     VALUES(?, ?, ?, ?, ?)
                     RETURNING id_pelanggan, nama_pelanggan',
                    [$customerId, $name, $phone, password_hash($password, PASSWORD_DEFAULT), $cardCode]
                );
            }
            if (!pg_query($conn, 'COMMIT')) {
                throw new RuntimeException('Gagal menyimpan akun pelanggan.');
            }
        } catch (Throwable $e) {
            pg_query($conn, 'ROLLBACK');
            throw $e;
        }

        session_regenerate_id(true);
        $_SESSION = [];
        $_SESSION['customer_id'] = (int) $customer['id_pelanggan'];
        $_SESSION['username'] = $customer['nama_pelanggan'];
        $_SESSION['role'] = 'pelanggan';
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        respond([
            'message' => 'Registrasi berhasil',
            'user' => [
                'id' => (int) $customer['id_pelanggan'],
                'nama' => $customer['nama_pelanggan'],
                'role' => 'pelanggan'
            ],
            'csrf_token' => $_SESSION['csrf']
        ], 201);
    }

    if ($action === 'admin-password-reset-generate') {
        method('POST');
        csrf();
        $b = body();
        need($b, ['id_pelanggan']);
        $staff = actor();
        if (!in_array($staff['role'], ['pemilik', 'kasir'], true)) {
            respond(['error' => 'Akses hanya untuk pemilik atau kasir'], 403);
        }

        $customer = one(
            'SELECT id_pelanggan, no_hp
             FROM pelanggan
             WHERE id_pelanggan = ? AND password_hash IS NOT NULL',
            [integer($b['id_pelanggan'])]
        );

        if (!$customer) {
            respond(['error' => 'Pelanggan tidak ditemukan atau belum memiliki akun'], 404);
        }

        try {
            $recipient = normalize_phone_to_62((string) $customer['no_hp']);
        } catch (InvalidArgumentException $exception) {
            respond(['error' => $exception->getMessage()], 422);
        }

        $otp = str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        $otpHash = password_hash($otp, PASSWORD_DEFAULT);
        $reset = one(
            "INSERT INTO public.password_reset_otp
                (id_pelanggan, otp_hash, requested_at, expires_at, attempts)
             VALUES (?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP + INTERVAL '10 minutes', 0)
             ON CONFLICT (id_pelanggan) DO UPDATE
             SET otp_hash = EXCLUDED.otp_hash,
                 requested_at = CURRENT_TIMESTAMP,
                 expires_at = EXCLUDED.expires_at,
                 attempts = 0
             RETURNING id_pelanggan",
            [(int) $customer['id_pelanggan'], $otpHash]
        );
        if (!$reset) {
            throw new RuntimeException('OTP reset tidak berhasil disimpan.');
        }

        $message = "Kode OTP reset password Kino Coin Laundry: {$otp}. Berlaku 10 menit. Jangan bagikan kode ini.";
        respond([
            'recipient_number' => $recipient,
            'message' => $message,
            'wa_url' => 'https://wa.me/' . $recipient . '?text=' . rawurlencode($message),
        ], 201);
    }

    if ($action === 'password-reset-complete') {
        method('POST');
        csrf();
        $b = body();
        need($b, ['no_hp', 'otp', 'new_password']);
        $phone = preg_replace('/[\s()-]+/', '', strval_required($b['no_hp'], 20));
        $otp = strval_required($b['otp'], 8);
        $password = (string) $b['new_password'];

        if (!preg_match('/^\+?[0-9]{9,15}$/', $phone)) {
            respond(['error' => 'Nomor WhatsApp tidak valid'], 422);
        }
        if (!preg_match('/^[0-9]{8}$/', $otp)) {
            respond(['error' => 'Kode tidak valid atau kedaluwarsa'], 422);
        }
        if (strlen($password) < 8 || strlen($password) > 72) {
            respond(['error' => 'Password harus 8 sampai 72 byte'], 422);
        }

        $conn = getConnection();
        if (!pg_query($conn, 'BEGIN')) {
            throw new RuntimeException('Gagal memulai pemulihan password.');
        }

        $resetResult = 'invalid';
        try {
            $reset = one(
                "SELECT r.id_pelanggan, r.otp_hash, r.attempts
                 FROM password_reset_otp r
                 JOIN pelanggan p ON p.id_pelanggan = r.id_pelanggan
                 WHERE p.no_hp = ANY($1)
                   AND r.expires_at > CURRENT_TIMESTAMP
                   AND r.attempts < 5
                 FOR UPDATE OF r",
                ['{' . implode(',', password_reset_phone_variants($phone)) . '}']
            );

            if ($reset && password_verify($otp, (string) $reset['otp_hash'])) {
                execute_sql(
                    'UPDATE pelanggan SET password_hash = ? WHERE id_pelanggan = ?',
                    [password_hash($password, PASSWORD_DEFAULT), (int) $reset['id_pelanggan']]
                );
                execute_sql(
                    'DELETE FROM password_reset_otp WHERE id_pelanggan = ?',
                    [(int) $reset['id_pelanggan']]
                );
                $resetResult = 'success';
            } elseif ($reset) {
                execute_sql(
                    'UPDATE password_reset_otp SET attempts = attempts + 1 WHERE id_pelanggan = ?',
                    [(int) $reset['id_pelanggan']]
                );
            }

            if (!pg_query($conn, 'COMMIT')) {
                throw new RuntimeException('Gagal menyimpan password baru.');
            }
        } catch (Throwable $e) {
            pg_query($conn, 'ROLLBACK');
            throw $e;
        }

        if ($resetResult !== 'success') {
            respond(['error' => 'Kode tidak valid atau kedaluwarsa'], 422);
        }

        respond(['message' => 'Password berhasil diperbarui. Silakan masuk dengan password baru.']);
    }

    if ($action === 'login') {
        method('POST');
        $b = body();
        need($b, ['username', 'password']);

        $attempt = $_SESSION['login_attempt'] ?? ['count' => 0, 'until' => 0];
        if ((int) $attempt['until'] > time()) {
            respond(['error' => 'Terlalu banyak percobaan, coba lagi nanti'], 429);
        }
        if ((int) $attempt['until'] > 0 && time() >= (int) $attempt['until']) {
            $attempt = ['count' => 0, 'until' => 0];
            $_SESSION['login_attempt'] = $attempt;
        }

        $username = strval_required($b['username'], 80);
        $password = (string) $b['password'];
        $account = one(
            'SELECT id_pengguna AS id, nama, username, role, password AS password_hash
             FROM pengguna WHERE LOWER(username) = LOWER(?)
             ORDER BY id_pengguna
             LIMIT 1',
            [$username]
        );

        if ($account && password_verify($password, (string) $account['password_hash'])) {
            unset($account['password_hash']);
            session_regenerate_id(true);
            $_SESSION = [];
            $_SESSION['user_id'] = (int) $account['id'];
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            respond([
                'message' => 'Login berhasil',
                'user' => [
                    'id' => (int) $account['id'],
                    'nama' => $account['nama'],
                    'role' => $account['role']
                ],
                'csrf_token' => $_SESSION['csrf']
            ]);
        }

        // Pelanggan masuk menggunakan nomor WhatsApp dan password yang terdaftar.
        $phone = preg_replace('/[\s()-]+/', '', $username);
        $phoneVariants = password_reset_phone_variants($phone);
        $customer = preg_match('/^\+?[0-9]{9,15}$/', $phone)
            ? one(
                'SELECT id_pelanggan AS id, nama_pelanggan AS nama, no_hp, password_hash
                 FROM pelanggan WHERE no_hp = ANY($1)',
                ['{' . implode(',', $phoneVariants) . '}']
            )
            : null;
        // Pelanggan lama yang didaftarkan kasir tanpa password tidak bisa login.
        if ($customer && empty($customer['password_hash'])) {
            respond([
                'error' => 'Akun ini belum punya password. Minta kasir mengatur password, atau daftar ulang di portal pelanggan dengan nama dan nomor WhatsApp yang sama.'
            ], 403);
        }

        if (
            $customer && !empty($customer['password_hash']) &&
            password_verify($password, (string) $customer['password_hash'])
        ) {
            unset($customer['password_hash']);
            session_regenerate_id(true);
            $_SESSION = [];
            $_SESSION['customer_id'] = (int) $customer['id'];
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            respond([
                'message' => 'Login berhasil',
                'user' => [
                    'id' => (int) $customer['id'],
                    'nama' => $customer['nama'],
                    'role' => 'pelanggan'
                ],
                'csrf_token' => $_SESSION['csrf']
            ]);
        }

        $count = (int) $attempt['count'] + 1;
        $_SESSION['login_attempt'] = [
            'count' => $count,
            'until' => $count >= 5 ? time() + 300 : 0
        ];
        respond(['error' => 'Username/nomor WhatsApp atau password salah'], 401);
    }

    if ($action === 'me') {
        method('GET');
        if (!empty($_SESSION['customer_id'])) {
            $customer = one(
                "SELECT id_pelanggan AS id, nama_pelanggan AS nama, no_hp,
                        COALESCE(kode_kartu, CONCAT('KC-P-', LPAD(id_pelanggan::text, 4, '0'))) AS kode_kartu
                 FROM pelanggan WHERE id_pelanggan = ?",
                [(int)$_SESSION['customer_id']]
            );
            if (!$customer) respond(['error' => 'Akun pelanggan tidak ditemukan'], 401);
            respond(['user' => $customer + ['role' => 'pelanggan'], 'csrf_token' => $_SESSION['csrf'] ?? '']);
        }
        $u = actor();
        respond(['user' => $u, 'csrf_token' => $_SESSION['csrf'] ?? '']);
    }

    if ($action === 'logout') {
        method('POST');
        if (empty($_SESSION['customer_id']) && empty($_SESSION['user_id'])) actor();
        csrf();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        respond(['message' => 'Logout berhasil']);
    }

    respond(['error' => 'Action tidak dikenal'], 404);
}
