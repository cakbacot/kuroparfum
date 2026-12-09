<?php
// ===================================================
// Kuro Atelier - Products & Bespoke Showcase API
// Complete CRUD for Admin: Create, Read, Update, Delete & Stock Management
// ===================================================

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';

initSession();
$db = Database::getConnection();
$input = getJsonInput();
$action = $_GET['action'] ?? ($input['action'] ?? 'list');

switch ($action) {
    case 'list':
        $whitelisted = isWhitelisted();
        $user        = getCurrentUser();

        // Compute dynamic series_category directly from products (no SQL VIEW dependency)
        // Exclude auction products and auction tickets from normal catalog
        $seriesExpr = productSeriesCategorySql('p');
        $rankExpr   = productSeriesRankSql('p');
        $stmt = $db->query("
            SELECT p.*,
                   {$seriesExpr} AS computed_series_category,
                   {$rankExpr} AS series_rank
            FROM products p
            WHERE p.is_auction = 0
              AND p.edition_type != 'auction_ticket'
            ORDER BY series_rank ASC, p.id ASC
        ");
        $products = $stmt->fetchAll();

        // Fetch notes for each product
        $notesStmt = $db->query("SELECT * FROM olfactory_notes ORDER BY product_id, note_type");
        $allNotes = $notesStmt->fetchAll();
        $notesByProduct = [];
        foreach ($allNotes as $note) {
            $notesByProduct[$note['product_id']][$note['note_type']][] = $note;
        }

        // ─── Series-based access rules ───────────────────────────────
        // Limited Edition (stock=1): only whitelisted can BUY; everyone sees it
        // Premium / Deluxe / Reguler: all logged-in users can buy via cart
        // Auction products: handled by /api/auction.php
        foreach ($products as &$p) {
            $p['series_category'] = $p['computed_series_category'];
            unset($p['computed_series_category']);
            $p['notes'] = $notesByProduct[$p['id']] ?? ['top' => [], 'heart' => [], 'base' => []];
            $p['stock'] = (int)($p['stock'] ?? 1);
            $category   = $p['series_category'];

            if ($category === 'Limited Edition') {
                // 1-of-1: acquisition model (whitelist only)
                if (!$whitelisted) {
                    $p['price']           = null;
                    $p['price_raw']       = null;
                    $p['price_formatted'] = 'Terkunci — Akses Kolektor Diperlukan';
                    $p['can_acquire']     = false;
                    $p['can_cart']        = false;
                    $p['locked']          = true;
                } else {
                    $p['price_raw']       = (float)$p['price'];
                    $p['price_formatted'] = formatRupiah((float)$p['price']);
                    $p['can_acquire']     = ($p['status'] === 'available');
                    $p['can_cart']        = false;
                    $p['locked']          = false;
                }
            } else {
                // Premium / Deluxe / Reguler: cart purchase, all users
                $p['price_raw']       = (float)$p['price'];
                $p['price_formatted'] = formatRupiah((float)$p['price']);
                $p['can_cart']        = ($p['stock'] > 0 && $user !== null);
                $p['can_acquire']     = false;
                $p['locked']          = false;
            }
        }
        unset($p);

        jsonResponse(true, 'Katalog Kuro berhasil dimuat.', [
            'products'      => $products,
            'is_whitelisted'=> $whitelisted,
        ]);
        break;

    case 'admin_list':
        requireAdmin();
        // Admin sees ALL products including auctions, with series category
        $seriesExpr = productSeriesCategorySql('p');
        $rankExpr   = productSeriesRankSql('p');
        $stmt = $db->query("
            SELECT p.*,
                   {$seriesExpr} AS computed_series_category,
                   {$rankExpr} AS series_rank,
                   (SELECT COUNT(*) FROM order_items oi WHERE oi.product_id = p.id) as total_sold_items,
                   (SELECT MAX(ab.bid_amount) FROM auction_bids ab WHERE ab.product_id = p.id) as current_highest_bid
            FROM products p
            ORDER BY series_rank ASC, p.id DESC
        ");
        $products = $stmt->fetchAll();

        $notesStmt = $db->query("SELECT * FROM olfactory_notes ORDER BY product_id, note_type");
        $allNotes = $notesStmt->fetchAll();
        $notesByProduct = [];
        foreach ($allNotes as $note) {
            $notesByProduct[$note['product_id']][$note['note_type']][] = $note;
        }

        foreach ($products as &$p) {
            $p['series_category']     = $p['computed_series_category'];
            unset($p['computed_series_category']);
            $p['price_raw']           = (float)$p['price'];
            $p['price_formatted']     = formatRupiah((float)$p['price']);
            $p['stock']               = (int)($p['stock'] ?? 0);
            $p['notes']               = $notesByProduct[$p['id']] ?? ['top' => [], 'heart' => [], 'base' => []];
            $p['current_highest_bid_fmt'] = $p['current_highest_bid']
                ? formatRupiah((float)$p['current_highest_bid'])
                : null;
        }
        unset($p);

        jsonResponse(true, 'Daftar inventaris produk lengkap untuk Kuro Master Admin.', [
            'products'    => $products,
            'total_count' => count($products)
        ]);
        break;

    case 'detail':
        $id = (int)($_GET['id'] ?? ($input['id'] ?? 0));
        $slug = trim((string)($_GET['slug'] ?? ($input['slug'] ?? '')));
        $seriesExpr = productSeriesCategorySql('p');

        if ($id > 0) {
            $stmt = $db->prepare("SELECT p.*, {$seriesExpr} AS computed_series_category FROM products p WHERE p.id = ?");
            $stmt->execute([$id]);
        } elseif ($slug !== '') {
            $stmt = $db->prepare("SELECT p.*, {$seriesExpr} AS computed_series_category FROM products p WHERE p.slug = ?");
            $stmt->execute([$slug]);
        } else {
            jsonResponse(false, 'Identifikasi produk tidak valid.', [], 400);
        }

        $product = $stmt->fetch();
        if (!$product) {
            jsonResponse(false, 'Karya parfum Kuro tidak ditemukan.', [], 404);
        }
        $product['series_category'] = $product['computed_series_category'];
        unset($product['computed_series_category']);

        // Fetch olfactory notes grouped by type
        $notesStmt = $db->prepare("SELECT * FROM olfactory_notes WHERE product_id = ?");
        $notesStmt->execute([$product['id']]);
        $notes = $notesStmt->fetchAll();

        $pyramid = ['top' => [], 'heart' => [], 'base' => []];
        foreach ($notes as $n) {
            $pyramid[$n['note_type']][] = $n;
        }
        $product['notes_pyramid'] = $pyramid;

        $whitelisted = isWhitelisted();
        $user = getCurrentUser();
        $category = $product['series_category'] ?? '';
        $isLimitedOrOneOfOne = ($category === 'Limited Edition' || $product['edition_type'] === '1-of-1');
        $isAuction = ((int)($product['is_auction'] ?? 0) === 1);
        $product['stock'] = (int)($product['stock'] ?? 1);

        if ($isLimitedOrOneOfOne && !$isAuction) {
            if (!$whitelisted) {
                $product['price'] = null;
                $product['price_raw'] = null;
                $product['price_formatted'] = 'Terkunci (Akses Whitelist Diperlukan)';
                $product['can_acquire'] = false;
                $product['can_cart'] = false;
                $product['locked'] = true;
            } else {
                $product['price_raw'] = (float)$product['price'];
                $product['price_formatted'] = formatRupiah((float)$product['price']);
                $product['can_acquire'] = ($product['status'] === 'available');
                $product['can_cart'] = false;
                $product['locked'] = false;
            }
        } elseif ($isAuction) {
            if (!$whitelisted) {
                $product['price'] = null;
                $product['price_raw'] = null;
            } else {
                $product['price_raw'] = (float)$product['price'];
            }
            $product['price_formatted'] = formatRupiah((float)($product['auction_start_price'] ?? 0));
            $product['can_acquire'] = false;
            $product['can_cart'] = false;
            $product['locked'] = false;
        } else {
            $product['price_raw'] = (float)$product['price'];
            $product['price_formatted'] = formatRupiah((float)$product['price']);
            $product['can_cart'] = ($product['stock'] > 0 && $product['status'] === 'available' && $user !== null);
            $product['can_acquire'] = false;
            $product['locked'] = false;
        }

        jsonResponse(true, 'Detail karya Kuro ' . $product['name'], [
            'product' => $product,
            'is_whitelisted' => $whitelisted
        ]);
        break;

    case 'create':
        requirePost();
        requireAdmin();
        $name                = trim((string)($input['name'] ?? ''));
        $subtitle            = trim((string)($input['subtitle'] ?? ''));
        $japaneseName        = trim((string)($input['japanese_name'] ?? ''));
        $price               = (float)($input['price'] ?? 0);
        $stock               = isset($input['stock']) ? (int)$input['stock'] : 24;
        $volumeMl            = (int)($input['volume_ml'] ?? 50);
        $concentration       = trim((string)($input['concentration'] ?? 'Eau de Parfum Intense (26% Concentration)'));
        $description         = trim((string)($input['description'] ?? ''));
        $philosophy          = trim((string)($input['philosophy'] ?? ($input['description'] ?? '')));
        $flaconCraftsmanship = trim((string)($input['flacon_craftsmanship'] ?? ''));
        $imageUrlRaw         = trim((string)($input['image_url'] ?? 'assets/images/kuro_default.jpg'));
        $status              = (string)($input['status'] ?? 'available');
        $isAuction           = (int)($input['is_auction'] ?? 0) ? 1 : 0;
        $auctionStatus       = $isAuction ? (string)($input['auction_status'] ?? 'upcoming') : null;
        $auctionStartPrice   = ($isAuction && isset($input['auction_start_price'])) ? (float)$input['auction_start_price'] : null;
        $auctionIncrement    = ($isAuction && isset($input['auction_increment'])) ? (float)$input['auction_increment'] : null;
        $auctionEndTime      = ($isAuction && !empty($input['auction_end_time'])) ? trim((string)$input['auction_end_time']) : null;

        $imageUrl = sanitizeImageUrl($imageUrlRaw);
        if ($imageUrl === null) {
            jsonResponse(false, 'Path atau URL gambar produk tidak valid. Gunakan aset lokal assets/images/ atau URL HTTPS yang valid.', [], 400);
        }
        if (!in_array($status, ['available', 'reserved', 'acquired'], true)) {
            jsonResponse(false, 'Status inventaris tidak valid.', [], 400);
        }
        if ($isAuction && !in_array($auctionStatus, ['upcoming', 'open', 'closed', 'cancelled'], true)) {
            jsonResponse(false, 'Status lelang tidak valid.', [], 400);
        }
        if ($auctionEndTime !== null && strtotime($auctionEndTime) === false) {
            jsonResponse(false, 'Format waktu akhir lelang tidak valid.', [], 400);
        }
        if (mb_strlen($name) > 150 || mb_strlen($subtitle) > 255 || mb_strlen($japaneseName) > 100 || mb_strlen($concentration) > 50) {
            jsonResponse(false, 'Panjang teks spesifikasi produk melebihi batas maksimum.', [], 400);
        }
        if ($name === '' || $description === '' || !is_finite($price) || $price <= 0 || $price > 999999999999) {
            jsonResponse(false, 'Nama parfum, deskripsi, dan harga yang valid wajib diisi.', [], 400);
        }
        if ($stock <= 0 || $volumeMl <= 0 || $volumeMl > 10000) {
            jsonResponse(false, 'Stok dan volume produk harus valid (> 0).', [], 400);
        }

        // ── Auto-derive Series Category & Edition Type strictly by stock & auction ──
        if ($isAuction && isset($input['edition_type']) && $input['edition_type'] === 'auction_ticket') {
            $seriesCategory = 'Auction Ticket';
            $editionType   = 'auction_ticket';
            $editionSerial = 'Auction Ticket';
        } elseif ($isAuction) {
            $seriesCategory = 'Auction';
            $editionType   = ($stock === 1) ? '1-of-1' : 'Series-24';
            $editionSerial = trim((string)($input['edition_serial'] ?? '')) ?: ('#KURO-AUC-' . strtoupper(bin2hex(random_bytes(2))) . " (Lelang 1 of {$stock})");
        } elseif ($stock === 1) {
            $seriesCategory = 'Limited Edition';
            $editionType   = '1-of-1';
            $editionSerial = trim((string)($input['edition_serial'] ?? '')) ?: ('#KURO-' . strtoupper(bin2hex(random_bytes(3))) . ' (1 of 1 Global Edition)');
        } elseif ($stock <= 8) {
            $seriesCategory = 'Premium Series';
            $editionType   = 'Series-24';
            $editionSerial = trim((string)($input['edition_serial'] ?? '')) ?: "Premium Series Edition (Limit {$stock} Botol)";
        } elseif ($stock <= 12) {
            $seriesCategory = 'Deluxe Series';
            $editionType   = 'Series-24';
            $editionSerial = trim((string)($input['edition_serial'] ?? '')) ?: "Deluxe Series Edition (Limit {$stock} Botol)";
        } else {
            $seriesCategory = 'Reguler Series';
            $editionType   = 'Series-24';
            $editionSerial = trim((string)($input['edition_serial'] ?? '')) ?: "Reguler Series Edition (Limit {$stock} Botol)";
        }
        if (mb_strlen($editionSerial) > 50) {
            $editionSerial = mb_substr($editionSerial, 0, 50);
        }

        // Generate unique slug
        $baseSlug = strtolower(trim((string)preg_replace('/[^A-Za-z0-9-]+/', '-', $name), '-')) ?: 'kuro-flacon';
        $baseSlug = substr($baseSlug, 0, 85);
        $slug = $baseSlug;
        $counter = 1;
        while (true) {
            $sCheck = $db->prepare("SELECT id FROM products WHERE slug = ?");
            $sCheck->execute([$slug]);
            if (!$sCheck->fetch()) break;
            $slug = $baseSlug . '-' . $counter;
            $counter++;
        }

        $db->beginTransaction();
        try {
            $stmt = $db->prepare("
                INSERT INTO products (
                    slug, name, subtitle, japanese_name, edition_type, series_category, edition_serial,
                    price, stock, initial_stock, volume_ml, concentration, description, philosophy,
                    flacon_craftsmanship, image_url, status,
                    is_auction, auction_status, auction_start_price, auction_increment, auction_end_time,
                    created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([
                $slug, $name, $subtitle, $japaneseName, $editionType, $seriesCategory, $editionSerial,
                $price, $stock, $stock, $volumeMl, $concentration, $description, $philosophy,
                $flaconCraftsmanship, $imageUrl, $status,
                $isAuction, $auctionStatus, $auctionStartPrice, $auctionIncrement, $auctionEndTime,
            ]);
            $newId = (int)$db->lastInsertId();

            // Olfactory notes
            selfInsertNotes($db, $newId, $input);
            $db->commit();
        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('[Kuro Product Create Error] ' . $e->getMessage());
            jsonResponse(false, 'Gagal menyimpan produk baru. Silakan periksa data masukan.', [], 500);
        }

        jsonResponse(true, "Karya parfum baru '{$name}' ({$seriesCategory}) berhasil ditambahkan ke katalog Kuro Atelier.", [
            'id'              => $newId,
            'name'            => $name,
            'slug'            => $slug,
            'stock'           => $stock,
            'series_category' => $seriesCategory,
            'edition_type'    => $editionType
        ]);
        break;

    case 'update':
        requirePost();
        requireAdmin();
        $id = (int)($input['id'] ?? 0);
        if ($id <= 0) {
            jsonResponse(false, 'ID Produk tidak valid.', [], 400);
        }

        // Check product existence
        $checkStmt = $db->prepare("SELECT * FROM products WHERE id = ?");
        $checkStmt->execute([$id]);
        $existing = $checkStmt->fetch();
        if (!$existing) {
            jsonResponse(false, 'Produk tidak ditemukan.', [], 404);
        }

        $name = trim((string)($input['name'] ?? $existing['name']));
        $subtitle = trim((string)($input['subtitle'] ?? $existing['subtitle']));
        $japaneseName = trim((string)($input['japanese_name'] ?? $existing['japanese_name']));
        $price = isset($input['price']) ? (float)$input['price'] : (float)$existing['price'];
        $stock = isset($input['stock']) ? (int)$input['stock'] : (int)$existing['stock'];
        $volumeMl = isset($input['volume_ml']) ? (int)$input['volume_ml'] : (int)$existing['volume_ml'];
        $concentration = trim((string)($input['concentration'] ?? $existing['concentration']));
        $description = trim((string)($input['description'] ?? $existing['description']));
        $philosophy = trim((string)($input['philosophy'] ?? ($existing['philosophy'] ?: $description)));
        $flaconCraftsmanship = trim((string)($input['flacon_craftsmanship'] ?? $existing['flacon_craftsmanship']));
        $imageUrlRaw = trim((string)($input['image_url'] ?? $existing['image_url']));
        $status = (string)($input['status'] ?? $existing['status']);

        $imageUrl = sanitizeImageUrl($imageUrlRaw);
        if ($imageUrl === null) {
            jsonResponse(false, 'Path atau URL gambar produk tidak valid. Gunakan aset lokal assets/images/ atau URL HTTPS yang valid.', [], 400);
        }
        if (!in_array($status, ['available', 'reserved', 'acquired'], true)) {
            jsonResponse(false, 'Status inventaris tidak valid.', [], 400);
        }
        if (mb_strlen($name) > 150 || mb_strlen($subtitle) > 255 || mb_strlen($japaneseName) > 100 || mb_strlen($concentration) > 50) {
            jsonResponse(false, 'Panjang teks spesifikasi produk melebihi batas maksimum.', [], 400);
        }
        if ($name === '' || !is_finite($price) || $price <= 0 || $price > 999999999999) {
            jsonResponse(false, 'Nama parfum dan harga yang valid tidak boleh kosong.', [], 400);
        }
        if ($stock < 0 || $volumeMl <= 0 || $volumeMl > 10000) {
            jsonResponse(false, 'Stok (>= 0) dan volume (> 0) harus bernilai valid.', [], 400);
        }

        // Auction flags
        $isAuction = (isset($input['is_auction']) ? (int)$input['is_auction'] : (int)$existing['is_auction']) ? 1 : 0;
        $auctionStatus = $isAuction ? (string)($input['auction_status'] ?? ($existing['auction_status'] ?: 'upcoming')) : null;
        if ($isAuction && !in_array($auctionStatus, ['upcoming', 'open', 'closed', 'cancelled'], true)) {
            jsonResponse(false, 'Status lelang tidak valid.', [], 400);
        }
        $auctionStartPrice = $isAuction ? (isset($input['auction_start_price']) ? (float)$input['auction_start_price'] : (float)$existing['auction_start_price']) : null;
        $auctionIncrement = $isAuction ? (isset($input['auction_increment']) ? (float)$input['auction_increment'] : (float)$existing['auction_increment']) : null;
        $auctionEndTime = $isAuction ? (!empty($input['auction_end_time']) ? trim((string)$input['auction_end_time']) : $existing['auction_end_time']) : null;
        if ($auctionEndTime !== null && strtotime((string)$auctionEndTime) === false) {
            jsonResponse(false, 'Format waktu akhir lelang tidak valid.', [], 400);
        }

        // ── Auto-derive Series Category & Edition Type strictly by stock & auction ──
        if ($isAuction && ($existing['edition_type'] === 'auction_ticket' || ($input['edition_type'] ?? '') === 'auction_ticket')) {
            $seriesCategory = 'Auction Ticket';
            $editionType   = 'auction_ticket';
        } elseif ($isAuction) {
            $seriesCategory = 'Auction';
            $editionType   = ($stock === 1) ? '1-of-1' : 'Series-24';
        } elseif ($stock === 1) {
            $seriesCategory = 'Limited Edition';
            $editionType   = '1-of-1';
        } elseif ($stock <= 8) {
            $seriesCategory = 'Premium Series';
            $editionType   = 'Series-24';
        } elseif ($stock <= 12) {
            $seriesCategory = 'Deluxe Series';
            $editionType   = 'Series-24';
        } else {
            $seriesCategory = 'Reguler Series';
            $editionType   = 'Series-24';
        }

        // Edition serial
        $editionSerial = trim((string)($input['edition_serial'] ?? ''));
        if ($editionSerial === '') {
            if ($seriesCategory === 'Limited Edition') {
                $editionSerial = $existing['edition_serial'] ?: ('#KURO-' . strtoupper(bin2hex(random_bytes(3))) . ' (1 of 1 Global Edition)');
            } elseif ($seriesCategory === 'Premium Series') {
                $editionSerial = "Premium Series Edition (Limit {$stock} Botol)";
            } elseif ($seriesCategory === 'Deluxe Series') {
                $editionSerial = "Deluxe Series Edition (Limit {$stock} Botol)";
            } elseif ($seriesCategory === 'Reguler Series') {
                $editionSerial = "Reguler Series Edition (Limit {$stock} Botol)";
            } else {
                $editionSerial = $existing['edition_serial'];
            }
        }
        if (mb_strlen($editionSerial) > 50) {
            $editionSerial = mb_substr($editionSerial, 0, 50);
        }

        $initialStock = isset($input['initial_stock']) ? max(0, (int)$input['initial_stock']) : ($existing['initial_stock'] ?: $stock);

        $db->beginTransaction();
        try {
            $upd = $db->prepare("
                UPDATE products SET
                    name = ?, subtitle = ?, japanese_name = ?, edition_type = ?, series_category = ?, edition_serial = ?,
                    price = ?, stock = ?, initial_stock = ?, volume_ml = ?, concentration = ?, description = ?,
                    philosophy = ?, flacon_craftsmanship = ?, image_url = ?, status = ?,
                    is_auction = ?, auction_status = ?, auction_start_price = ?, auction_increment = ?, auction_end_time = ?
                WHERE id = ?
            ");
            $upd->execute([
                $name, $subtitle, $japaneseName, $editionType, $seriesCategory, $editionSerial,
                $price, $stock, $initialStock, $volumeMl, $concentration, $description,
                $philosophy, $flaconCraftsmanship, $imageUrl, $status,
                $isAuction, $auctionStatus, $auctionStartPrice, $auctionIncrement, $auctionEndTime,
                $id
            ]);

            // If notes provided in update, update olfactory notes
            if (isset($input['top_notes']) || isset($input['heart_notes']) || isset($input['base_notes'])) {
                $db->prepare("DELETE FROM olfactory_notes WHERE product_id = ?")->execute([$id]);
                selfInsertNotes($db, $id, $input);
            }
            $db->commit();
        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('[Kuro Product Update Error] ' . $e->getMessage());
            jsonResponse(false, 'Gagal memperbarui data produk.', [], 500);
        }

        jsonResponse(true, "Karya parfum '{$name}' ({$seriesCategory}) berhasil diperbarui.", [
            'id'              => $id,
            'name'            => $name,
            'stock'           => $stock,
            'series_category' => $seriesCategory,
            'price_formatted' => formatRupiah($price)
        ]);
        break;

    case 'delete':
        requirePost();
        requireAdmin();
        $id = (int)($input['id'] ?? 0);
        if ($id <= 0) {
            jsonResponse(false, 'ID Produk tidak valid.', [], 400);
        }

        $checkStmt = $db->prepare("SELECT * FROM products WHERE id = ?");
        $checkStmt->execute([$id]);
        $product = $checkStmt->fetch();
        if (!$product) {
            jsonResponse(false, 'Produk tidak ditemukan.', [], 404);
        }

        // Delete related notes, bids, access, cart items, and product
        $db->beginTransaction();
        try {
            $db->prepare("DELETE FROM olfactory_notes WHERE product_id = ?")->execute([$id]);
            $db->prepare("DELETE FROM auction_bids WHERE product_id = ?")->execute([$id]);
            $db->prepare("DELETE FROM auction_access WHERE product_id = ?")->execute([$id]);
            $db->prepare("DELETE FROM cart_items WHERE product_id = ?")->execute([$id]);
            $db->prepare("DELETE FROM products WHERE id = ?")->execute([$id]);
            $db->commit();
            jsonResponse(true, "Karya parfum '{$product['name']}' berhasil dihapus dari inventaris.");
        } catch (Exception $e) {
            $db->rollBack();
            // If foreign key constraint triggered by order history, provide graceful archive status
            $db->prepare("UPDATE products SET status = 'acquired', stock = 0 WHERE id = ?")->execute([$id]);
            jsonResponse(true, "Produk '{$product['name']}' telah memiliki riwayat pesanan, status dialihkan ke Arsip Vault (Acquired/Stok 0).", [
                'archived' => true
            ]);
        }
        break;

    case 'update_status':
        requirePost();
        requireAdmin();
        $id = (int)($input['id'] ?? 0);
        $status = $input['status'] ?? '';

        if ($id <= 0) {
            jsonResponse(false, 'ID Produk tidak valid.', [], 400);
        }

        if (!in_array($status, ['available', 'reserved', 'acquired'], true)) {
            jsonResponse(false, 'Status inventaris tidak valid.', [], 400);
        }

        $stmt = $db->prepare("UPDATE products SET status = ? WHERE id = ?");
        $stmt->execute([$status, $id]);
        if ($stmt->rowCount() === 0) {
            $exists = $db->prepare("SELECT id FROM products WHERE id = ?");
            $exists->execute([$id]);
            if (!$exists->fetch()) {
                jsonResponse(false, 'Produk tidak ditemukan.', [], 404);
            }
        }
        jsonResponse(true, "Status ketersediaan flacon edisi berhasil diperbarui ke: {$status}", [
            'id' => $id,
            'status' => $status
        ]);
        break;

    default:
        jsonResponse(false, 'Aksi katalog tidak dikenal.', [], 400);
}

function selfInsertNotes(PDO $db, int $productId, array $input): void {
    if (!empty($input['top_notes'])) {
        $notes = is_array($input['top_notes']) ? $input['top_notes'] : explode(',', (string)$input['top_notes']);
        foreach ($notes as $n) {
            $nStr = is_array($n) ? ($n['note_name'] ?? '') : trim((string)$n);
            $desc = is_array($n) ? ($n['description'] ?? '') : 'Nuansa top notes segar alami';
            if (!empty($nStr)) {
                $db->prepare("INSERT INTO olfactory_notes (product_id, note_type, note_name, description) VALUES (?, 'top', ?, ?)")->execute([$productId, $nStr, $desc]);
            }
        }
    }
    if (!empty($input['heart_notes'])) {
        $notes = is_array($input['heart_notes']) ? $input['heart_notes'] : explode(',', (string)$input['heart_notes']);
        foreach ($notes as $n) {
            $nStr = is_array($n) ? ($n['note_name'] ?? '') : trim((string)$n);
            $desc = is_array($n) ? ($n['description'] ?? '') : 'Sentuhan heart note olfaktori intim';
            if (!empty($nStr)) {
                $db->prepare("INSERT INTO olfactory_notes (product_id, note_type, note_name, description) VALUES (?, 'heart', ?, ?)")->execute([$productId, $nStr, $desc]);
            }
        }
    }
    if (!empty($input['base_notes'])) {
        $notes = is_array($input['base_notes']) ? $input['base_notes'] : explode(',', (string)$input['base_notes']);
        foreach ($notes as $n) {
            $nStr = is_array($n) ? ($n['note_name'] ?? '') : trim((string)$n);
            $desc = is_array($n) ? ($n['description'] ?? '') : 'Pondasi base note tahan 18+ jam';
            if (!empty($nStr)) {
                $db->prepare("INSERT INTO olfactory_notes (product_id, note_type, note_name, description) VALUES (?, 'base', ?, ?)")->execute([$productId, $nStr, $desc]);
            }
        }
    }
}
