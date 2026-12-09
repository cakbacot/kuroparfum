<?php
// ===================================================
// Kuro Atelier - Auth API
// Handles Login, Register, Session Info, Demo Switching
// ===================================================

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';

initSession();
$db = Database::getConnection();
$input = getJsonInput();
$action = $_GET['action'] ?? ($input['action'] ?? '');

switch ($action) {
    case 'login':
        requirePost();
        $email = strtolower(trim((string)($input['email'] ?? '')));
        $password = trim((string)($input['password'] ?? ''));

        if ($email === '' || $password === '') {
            jsonResponse(false, 'Email dan kata sandi wajib diisi.', [], 400);
        }

        if (strlen($email) > 191 || strlen($password) > 72) {
            jsonResponse(false, 'Format email atau panjang kata sandi tidak valid.', [], 400);
        }

        // Persistent DB-backed rate limiting (by IP+Email and by IP)
        $clientIp = getClientIp();
        $acctKey = $clientIp . '|' . $email;
        enforceRateLimit($db, 'login_ip', $clientIp, 'Terlalu banyak percobaan gagal dari jaringan Anda. Silakan tunggu {seconds} detik.');
        enforceRateLimit($db, 'login_acct', $acctKey, 'Terlalu banyak percobaan gagal. Silakan tunggu {seconds} detik sebelum mencoba kembali.');

        $stmt = $db->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Constant-time dummy verification when user not found to prevent email enumeration
        $dummyHash = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
        $passwordValid = $user
            ? password_verify($password, $user['password_hash'])
            : (password_verify($password, $dummyHash) && false);

        if (!$passwordValid) {
            recordRateLimitHit($db, 'login_acct', $acctKey, 5, 60, 60);
            recordRateLimitHit($db, 'login_ip', $clientIp, 15, 300, 300);
            jsonResponse(false, 'Kredensial tidak valid atau akun tidak ditemukan.', [], 401);
        }

        // Reset failed login counter for this IP + account
        clearRateLimit($db, 'login_acct', $acctKey);

        // Regenerate session ID & CSRF token to prevent Session Fixation attacks
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        unset($user['password_hash']);

        jsonResponse(true, 'Selamat datang di Kuro Atelier, ' . $user['name'], [
            'user' => $user,
            'is_whitelisted' => ($user['role'] === 'kuro_admin' || $user['membership_status'] === 'approved'),
            'csrf_token' => $_SESSION['csrf_token']
        ]);
        break;

    case 'register':
        requirePost();
        $clientIp = getClientIp();
        enforceRateLimit($db, 'register_ip', $clientIp, 'Terlalu banyak percobaan pendaftaran. Silakan tunggu {seconds} detik.');

        $name = trim((string)($input['name'] ?? ''));
        $email = strtolower(trim((string)($input['email'] ?? '')));
        $password = trim((string)($input['password'] ?? ''));
        $titleCompany = trim((string)($input['title_company'] ?? ''));
        $inviteCode = strtoupper(trim((string)($input['invite_code'] ?? '')));

        if ($name === '' || $email === '' || $password === '') {
            jsonResponse(false, 'Nama lengkap, email, dan kata sandi wajib diisi.', [], 400);
        }

        if (mb_strlen($name) > 150 || strlen($email) > 191 || mb_strlen($titleCompany) > 200) {
            jsonResponse(false, 'Panjang data melebihi batas yang diizinkan.', [], 400);
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            jsonResponse(false, 'Format alamat email tidak valid.', [], 400);
        }

        if (strlen($password) < 8 || strlen($password) > 72) {
            jsonResponse(false, 'Kata sandi harus terdiri dari 8 hingga 72 karakter.', [], 400);
        }

        if ($inviteCode !== '') {
            enforceRateLimit($db, 'invite_ip', $clientIp, 'Terlalu banyak percobaan kode undangan. Silakan tunggu {seconds} detik.');
        }

        // Check if email already registered
        $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            jsonResponse(false, 'Email ini sudah terdaftar dalam arsip Kuro Atelier.', [], 409);
        }

        $membershipStatus = 'unverified';
        $validCodeId = null;
        $invalidInviteError = null;

        $db->beginTransaction();
        try {
            // Check invite code if provided (with FOR UPDATE lock to prevent race condition)
            if ($inviteCode !== '') {
                $stmtCode = $db->prepare("SELECT id, times_used, max_uses, is_active FROM invite_codes WHERE code = ? AND is_active = 1 FOR UPDATE");
                $stmtCode->execute([$inviteCode]);
                $codeRow = $stmtCode->fetch();

                if ($codeRow) {
                    if ($codeRow['times_used'] < $codeRow['max_uses']) {
                        $membershipStatus = 'approved';
                        $validCodeId = $codeRow['id'];
                    } else {
                        $invalidInviteError = 'Kode undangan ini telah mencapai batas pemakaian maksimum.';
                    }
                } else {
                    $invalidInviteError = 'Kode undangan tidak valid atau sudah kedaluwarsa.';
                }
            }

            if ($invalidInviteError !== null) {
                $db->rollBack();
            } else {
                $passwordHash = password_hash($password, PASSWORD_BCRYPT);
                $insertStmt = $db->prepare("
                    INSERT INTO users (name, email, password_hash, role, membership_status, title_company, invite_code_used, created_at)
                    VALUES (?, ?, ?, 'client', ?, ?, ?, NOW())
                ");
                $insertStmt->execute([$name, $email, $passwordHash, $membershipStatus, $titleCompany, $inviteCode ?: null]);
                $newUserId = (int)$db->lastInsertId();

                // If invite code was valid, increment its usage
                if ($validCodeId) {
                    $db->prepare("UPDATE invite_codes SET times_used = times_used + 1 WHERE id = ?")->execute([$validCodeId]);
                }

                $db->commit();
            }
        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('[Kuro Register Error] ' . $e->getMessage());
            jsonResponse(false, 'Gagal mendaftarkan akun. Silakan coba kembali.', [], 500);
        }

        if ($invalidInviteError !== null) {
            recordRateLimitHit($db, 'invite_ip', $clientIp, 5, 300, 300);
            jsonResponse(false, $invalidInviteError, [], 400);
        }

        if ($validCodeId) {
            clearRateLimit($db, 'invite_ip', $clientIp);
        }
        recordRateLimitHit($db, 'register_ip', $clientIp, 5, 600, 600);

        session_regenerate_id(true);
        $_SESSION['user_id'] = $newUserId;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        $msg = ($membershipStatus === 'approved') 
            ? 'Akses eksklusif VIP terverifikasi! Selamat datang di Ruang Pamer Privat Kuro.' 
            : 'Akun berhasil dibuat. Silakan ajukan permohonan kurasi keanggotaan (Whitelist) untuk membuka akses katalog penuh.';

        jsonResponse(true, $msg, [
            'user' => [
                'id' => $newUserId,
                'name' => $name,
                'email' => $email,
                'role' => 'client',
                'membership_status' => $membershipStatus,
                'title_company' => $titleCompany
            ],
            'is_whitelisted' => ($membershipStatus === 'approved'),
            'csrf_token' => $_SESSION['csrf_token']
        ]);
        break;

    case 'me':
        $user = getCurrentUser();
        if (!$user) {
            jsonResponse(true, 'Tamu (Guest)', [
                'user' => null,
                'is_whitelisted' => false,
                'csrf_token' => getCsrfToken()
            ]);
        }

        // Count unread concierge messages
        if ($user['role'] === 'kuro_admin') {
            $unreadStmt = $db->query("SELECT COUNT(*) FROM concierge_messages WHERE sender_role != 'kuro_admin' AND is_read = 0");
            $unread = (int)$unreadStmt->fetchColumn();
        } else {
            $myThread = "thread_client_{$user['id']}";
            $unreadStmt = $db->prepare("SELECT COUNT(*) FROM concierge_messages WHERE thread_id = ? AND sender_id != ? AND is_read = 0");
            $unreadStmt->execute([$myThread, $user['id']]);
            $unread = (int)$unreadStmt->fetchColumn();
        }

        jsonResponse(true, 'Profil aktif', [
            'user' => $user,
            'is_whitelisted' => ($user['role'] === 'kuro_admin' || $user['membership_status'] === 'approved'),
            'unread_messages' => $unread,
            'csrf_token' => getCsrfToken()
        ]);
        break;

    case 'logout':
        requirePost();
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        jsonResponse(true, 'Sesi berhasil diakhiri.', [
            'csrf_token' => $_SESSION['csrf_token']
        ]);
        break;

    default:
        jsonResponse(false, 'Aksi otentikasi tidak dikenal.', [], 400);
}
