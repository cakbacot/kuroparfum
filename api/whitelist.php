<?php
// ===================================================
// Kuro Atelier - Whitelist & Private Access API
// Manages Curated Applications & Exclusive Invite Codes
// ===================================================

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';

initSession();
$db = Database::getConnection();
$input = getJsonInput();
$action = $_GET['action'] ?? ($input['action'] ?? '');

switch ($action) {
    case 'apply':
        requirePost();
        $clientIp = getClientIp();
        enforceRateLimit($db, 'whitelist_apply_ip', $clientIp, 'Terlalu banyak pengajuan kurasi. Silakan tunggu {seconds} detik.');

        $fullName = trim((string)($input['full_name'] ?? ''));
        $email = strtolower(trim((string)($input['email'] ?? '')));
        $phone = trim((string)($input['phone'] ?? ''));
        $organizationTitle = trim((string)($input['organization_title'] ?? ''));
        $statementOfIntent = trim((string)($input['statement_of_intent'] ?? ''));
        $olfactoryPreference = trim((string)($input['olfactory_preference'] ?? ''));
        $inviteCode = strtoupper(trim((string)($input['invite_code'] ?? '')));

        if ($fullName === '' || $email === '' || $organizationTitle === '' || $statementOfIntent === '') {
            jsonResponse(false, 'Harap lengkapi semua kolom identitas dan pernyataan minat.', [], 400);
        }

        if (mb_strlen($fullName) > 150 || strlen($email) > 191 || mb_strlen($phone) > 50 || mb_strlen($organizationTitle) > 200 || mb_strlen($statementOfIntent) > 5000 || mb_strlen($olfactoryPreference) > 255 || strlen($inviteCode) > 50) {
            jsonResponse(false, 'Panjang data melebihi batas yang diizinkan.', [], 400);
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            jsonResponse(false, 'Format alamat email tidak valid.', [], 400);
        }

        if ($inviteCode !== '') {
            enforceRateLimit($db, 'invite_ip', $clientIp, 'Terlalu banyak percobaan kode undangan. Silakan tunggu {seconds} detik.');
        }

        $currentUser = getCurrentUser();
        $userId = $currentUser ? (int)$currentUser['id'] : null;
        $createdSessionUser = false;
        $autoApprovedByCode = false;
        $invalidInviteError = null;
        $invalidInviteStatus = 400;

        $db->beginTransaction();
        try {
            $validInviteId = null;
            if ($inviteCode !== '') {
                $stmtInv = $db->prepare("SELECT id, times_used, max_uses FROM invite_codes WHERE code = ? AND is_active = 1 FOR UPDATE");
                $stmtInv->execute([$inviteCode]);
                $invRow = $stmtInv->fetch();
                if (!$invRow) {
                    $invalidInviteError = 'Kode undangan tidak valid atau tidak terdaftar dalam arsip Kuro.';
                    $invalidInviteStatus = 404;
                } elseif ((int)$invRow['times_used'] >= (int)$invRow['max_uses']) {
                    $invalidInviteError = 'Kode undangan ini telah mencapai kuota pemakaian maksimum.';
                    $invalidInviteStatus = 400;
                } else {
                    $validInviteId = (int)$invRow['id'];
                    $autoApprovedByCode = true;
                }
            }

            if ($invalidInviteError !== null) {
                $db->rollBack();
            } else {
                $targetMembershipStatus = $autoApprovedByCode ? 'approved' : 'pending';
                $targetRequestStatus = $autoApprovedByCode ? 'approved' : 'pending';

                // If user not logged in, check if user exists or create account
                if (!$userId) {
                    $stmtUser = $db->prepare("SELECT id FROM users WHERE email = ?");
                    $stmtUser->execute([$email]);
                    $existing = $stmtUser->fetch();

                    if ($existing) {
                        $db->rollBack();
                        jsonResponse(false, 'Email ini sudah terdaftar dalam arsip Kuro Atelier. Silakan masuk (login) terlebih dahulu untuk melanjutkan.', [], 409);
                    } else {
                        // Auto create account with cryptographically secure temporary password
                        $tempPassword = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);
                        $stmtNew = $db->prepare("
                            INSERT INTO users (name, email, password_hash, role, membership_status, title_company, invite_code_used, created_at)
                            VALUES (?, ?, ?, 'client', ?, ?, ?, NOW())
                        ");
                        $stmtNew->execute([$fullName, $email, $tempPassword, $targetMembershipStatus, $organizationTitle, $autoApprovedByCode ? $inviteCode : null]);
                        $userId = (int)$db->lastInsertId();
                        $createdSessionUser = true;
                    }
                } else {
                    if ($autoApprovedByCode) {
                        if ($currentUser['role'] !== 'kuro_admin') {
                            $db->prepare("UPDATE users SET membership_status = 'approved', invite_code_used = ? WHERE id = ?")->execute([$inviteCode, $userId]);
                        }
                    } elseif ($currentUser['role'] !== 'kuro_admin' && $currentUser['membership_status'] !== 'approved') {
                        $db->prepare("UPDATE users SET membership_status = 'pending' WHERE id = ?")->execute([$userId]);
                    }
                }

                if ($validInviteId !== null) {
                    $db->prepare("UPDATE invite_codes SET times_used = times_used + 1 WHERE id = ?")->execute([$validInviteId]);
                }

                // Save whitelist application
                $stmtApp = $db->prepare("
                    INSERT INTO whitelist_requests (user_id, full_name, email, phone, organization_title, statement_of_intent, olfactory_preference, status, admin_note, reviewed_at, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                $stmtApp->execute([
                    $userId,
                    $fullName,
                    $email,
                    $phone,
                    $organizationTitle,
                    $statementOfIntent,
                    $olfactoryPreference,
                    $targetRequestStatus,
                    $autoApprovedByCode ? 'Otomatis disetujui melalui Kode Undangan VIP: ' . $inviteCode : null,
                    $autoApprovedByCode ? date('Y-m-d H:i:s') : null
                ]);
                $requestId = (int)$db->lastInsertId();

                $db->commit();
            }
        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('[Kuro Whitelist Apply Error] ' . $e->getMessage());
            jsonResponse(false, 'Gagal memproses permohonan kurasi akses. Silakan coba kembali.', [], 500);
        }

        if ($invalidInviteError !== null) {
            recordRateLimitHit($db, 'invite_ip', $clientIp, 5, 300, 300);
            jsonResponse(false, $invalidInviteError, [], $invalidInviteStatus);
        }

        if ($autoApprovedByCode) {
            clearRateLimit($db, 'invite_ip', $clientIp);
        }

        if ($createdSessionUser) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $userId;
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        recordRateLimitHit($db, 'whitelist_apply_ip', $clientIp, 5, 600, 600);

        $successMessage = $autoApprovedByCode
            ? 'Kode undangan VIP terverifikasi! Akun Anda langsung aktif sebagai Sovereign VIP / Whitelist tanpa perlu menunggu kurasi.'
            : 'Permohonan kurasi akses privat Anda telah dicatat dalam arsip Kuro Atelier. Tim kurasi Kuro akan meninjau latar belakang Anda dalam waktu 24 jam.';

        jsonResponse(true, $successMessage, [
            'request_id' => $requestId,
            'status' => $autoApprovedByCode ? 'approved' : 'pending',
            'is_whitelisted' => $autoApprovedByCode
        ]);
        break;

    case 'verify_code':
        requirePost();
        $clientIp = getClientIp();
        enforceRateLimit($db, 'invite_ip', $clientIp, 'Terlalu banyak percobaan kode undangan. Silakan tunggu {seconds} detik.');

        $code = strtoupper(trim((string)($input['code'] ?? '')));
        if ($code === '' || strlen($code) > 50) {
            jsonResponse(false, 'Masukkan kode undangan eksklusif Anda.', [], 400);
        }

        $currentUser = getCurrentUser();
        if ($currentUser) {
            if ($currentUser['role'] === 'kuro_admin' || $currentUser['membership_status'] === 'approved') {
                jsonResponse(true, 'Akun Anda sudah memiliki status VIP / Whitelist aktif.', [
                    'membership_status' => $currentUser['membership_status'],
                    'is_whitelisted' => true,
                    'already_vip' => true
                ]);
            }

            $failStatus = 0;
            $failMsg = '';
            $invite = null;
            $db->beginTransaction();
            try {
                $stmt = $db->prepare("SELECT * FROM invite_codes WHERE code = ? AND is_active = 1 FOR UPDATE");
                $stmt->execute([$code]);
                $invite = $stmt->fetch();

                if (!$invite) {
                    $db->rollBack();
                    $failStatus = 404;
                    $failMsg = 'Kode undangan tidak valid atau tidak terdaftar dalam arsip Kuro.';
                } elseif ($invite['times_used'] >= $invite['max_uses']) {
                    $db->rollBack();
                    $failStatus = 400;
                    $failMsg = 'Kode undangan ini telah mencapai kuota pemakaian maksimum.';
                } else {
                    // Upgrade user directly to approved (and auto-approve any pending whitelist request)
                    $db->prepare("UPDATE users SET membership_status = 'approved', invite_code_used = ? WHERE id = ?")->execute([$code, $currentUser['id']]);
                    $db->prepare("UPDATE whitelist_requests SET status = 'approved', admin_note = COALESCE(NULLIF(admin_note, ''), ?), reviewed_at = NOW() WHERE user_id = ? AND status = 'pending'")
                       ->execute(['Otomatis disetujui melalui Kode Undangan VIP: ' . $code, $currentUser['id']]);
                    $db->prepare("UPDATE invite_codes SET times_used = times_used + 1 WHERE id = ?")->execute([$invite['id']]);
                    $db->commit();
                }
            } catch (PDOException $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                error_log('[Kuro Verify Code Error] ' . $e->getMessage());
                jsonResponse(false, 'Gagal memverifikasi kode undangan.', [], 500);
            }

            if ($failStatus !== 0) {
                recordRateLimitHit($db, 'invite_ip', $clientIp, 5, 300, 300);
                jsonResponse(false, $failMsg, [], $failStatus);
            }

            clearRateLimit($db, 'invite_ip', $clientIp);
            jsonResponse(true, 'Kode undangan diverifikasi! Anda kini resmi menjadi anggota Sovereign Collector Kuro.', [
                'code' => $code,
                'membership_status' => 'approved',
                'is_whitelisted' => true,
                'description' => $invite['description']
            ]);
        } else {
            $stmt = $db->prepare("SELECT * FROM invite_codes WHERE code = ? AND is_active = 1");
            $stmt->execute([$code]);
            $invite = $stmt->fetch();

            if (!$invite) {
                recordRateLimitHit($db, 'invite_ip', $clientIp, 5, 300, 300);
                jsonResponse(false, 'Kode undangan tidak valid atau tidak terdaftar dalam arsip Kuro.', [], 404);
            }

            if ($invite['times_used'] >= $invite['max_uses']) {
                recordRateLimitHit($db, 'invite_ip', $clientIp, 5, 300, 300);
                jsonResponse(false, 'Kode undangan ini telah mencapai kuota pemakaian maksimum.', [], 400);
            }

            // Code is valid, prompt user to register or login with this code
            jsonResponse(true, 'Kode undangan valid! Silakan daftarkan nama Anda untuk mengaktivasi keanggotaan privat.', [
                'code' => $code,
                'description' => $invite['description'],
                'valid' => true
            ]);
        }
        break;

    case 'list_requests':
        requireAdmin();
        $statusFilter = $_GET['status'] ?? 'all';
        $allowedFilters = ['all', 'pending', 'approved', 'rejected'];
        if (!in_array($statusFilter, $allowedFilters, true)) {
            $statusFilter = 'all';
        }
        $query = "SELECT r.*, u.name as user_name FROM whitelist_requests r LEFT JOIN users u ON r.user_id = u.id";
        
        if ($statusFilter !== 'all') {
            $query .= " WHERE r.status = :status ORDER BY r.created_at DESC";
            $stmt = $db->prepare($query);
            $stmt->execute(['status' => $statusFilter]);
        } else {
            $query .= " ORDER BY r.created_at DESC";
            $stmt = $db->query($query);
        }

        $requests = $stmt->fetchAll();
        jsonResponse(true, 'Daftar permohonan kurasi akses Kuro', ['requests' => $requests]);
        break;

    case 'review_request':
        requirePost();
        requireAdmin();
        $requestId = (int)($input['request_id'] ?? 0);
        $decision = $input['decision'] ?? ''; // 'approved' or 'rejected'
        $adminNote = trim((string)($input['admin_note'] ?? ''));

        if ($requestId <= 0 || !in_array($decision, ['approved', 'rejected'], true) || mb_strlen($adminNote) > 2000) {
            jsonResponse(false, 'Parameter ulasan tidak valid.', [], 400);
        }

        $db->beginTransaction();
        try {
            $stmtReq = $db->prepare("SELECT * FROM whitelist_requests WHERE id = ? FOR UPDATE");
            $stmtReq->execute([$requestId]);
            $request = $stmtReq->fetch();

            if (!$request) {
                $db->rollBack();
                jsonResponse(false, 'Data permohonan tidak ditemukan.', [], 404);
            }

            // Update request record
            $updReq = $db->prepare("UPDATE whitelist_requests SET status = ?, admin_note = ?, reviewed_at = NOW() WHERE id = ?");
            $updReq->execute([$decision, $adminNote, $requestId]);

            // If user exists (and is not admin), update user membership status
            if (!empty($request['user_id'])) {
                $db->prepare("UPDATE users SET membership_status = ? WHERE id = ? AND role != 'kuro_admin'")->execute([$decision, $request['user_id']]);
            }

            $db->commit();
        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('[Kuro Whitelist Review Error] ' . $e->getMessage());
            jsonResponse(false, 'Gagal memproses ulasan permohonan.', [], 500);
        }

        $statusLabel = ($decision === 'approved') ? 'Disetujui (Approved)' : 'Ditolak (Rejected)';
        jsonResponse(true, "Permohonan {$request['full_name']} telah berhasil diperbarui menjadi: {$statusLabel}", [
            'request_id' => $requestId,
            'decision' => $decision
        ]);
        break;

    default:
        jsonResponse(false, 'Aksi whitelist tidak dikenal.', [], 400);
}
