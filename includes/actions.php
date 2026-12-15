<?php
declare(strict_types=1);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    return;
}

check_csrf();
$act = $_POST['action'] ?? '';

if ($act === 'change_password') {
    $current = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    if (
        !is_string($current) ||
        !is_string($new) ||
        !is_string($confirm) ||
        strlen($new) < 12 ||
        strlen($new) > 72 ||
        $new !== $confirm
    ) {
        flash('Password baru harus 12-72 byte dan konfirmasinya harus sama.', 'danger');
    } else {
        $st = $pdo->prepare('SELECT password FROM users WHERE id=?');
        $st->execute([user()['id']]);
        $old = $st->fetchColumn();
        if (!$old || !password_verify($current, $old)) {
            flash('Password saat ini salah.', 'danger');
        } else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            $st = $pdo->prepare('UPDATE users SET password=? WHERE id=? AND password=?');
            $st->execute([$hash, user()['id'], $old]);
            if ($st->rowCount() !== 1) {
                flash('Password sudah berubah. Silakan coba lagi.', 'danger');
            } else {
                $_SESSION['password_version'] = hash('sha256', $hash);
                session_regenerate_id(true);
                flash('Password berhasil diubah; sesi lain akan berakhir.');
            }
        }
    }
    header('Location: index.php?page=profile');
    exit();
}

if ($act === 'request') {
    $submittedType = in_array($_POST['loan_type'] ?? '', ['sementara', 'jangka_panjang'], true)
        ? $_POST['loan_type']
        : '';
    $purpose = trim((string) ($_POST['purpose'] ?? ''));
    $start = (string) ($_POST['start_date'] ?? '');
    $due = (string) ($_POST['due_date'] ?? '');

    $rawIds = $_POST['asset_ids'] ?? [];
    if (!is_array($rawIds)) {
        $rawIds = [];
    }
    if (!$rawIds && !empty($_POST['asset_id'])) {
        $rawIds = [$_POST['asset_id']];
    }
    $assetIds = array_values(array_unique(array_filter(array_map('intval', $rawIds), static fn ($v) => $v > 0)));
    sort($assetIds);

    if (
        !$assetIds ||
        !$submittedType ||
        $purpose === '' ||
        !valid_iso_date($start) ||
        !valid_iso_date($due) ||
        $start < date('Y-m-d') ||
        $due < $start
    ) {
        flash('Periksa pilihan barang, keperluan, dan rentang tanggal peminjaman.', 'danger');
    } else {
        try {
            $pdo->beginTransaction();
            $ph = implode(',', array_fill(0, count($assetIds), '?'));
            $st = $pdo->prepare(
                "SELECT id, asset_code, name, availability, condition_status, loan_scope
                 FROM assets
                 WHERE id IN ($ph)
                 ORDER BY id ASC
                 FOR UPDATE"
            );
            $st->execute($assetIds);
            $lockedAssets = $st->fetchAll();
            if (count($lockedAssets) !== count($assetIds)) {
                throw new DomainException('Sebagian barang yang dipilih tidak ditemukan.');
            }

            foreach ($lockedAssets as $asset) {
                if ($asset['availability'] === 'nonaktif' || $asset['condition_status'] !== 'baik' || $asset['availability'] === 'perawatan') {
                    throw new DomainException("Barang {$asset['name']} sedang nonaktif atau dalam perawatan.");
                }
                if (!in_array($asset['loan_scope'], [$submittedType, 'keduanya'], true)) {
                    throw new DomainException("Barang {$asset['name']} tidak tersedia untuk jenis peminjaman {$submittedType}.");
                }
                if (has_asset_date_conflict($pdo, (int) $asset['id'], $start, $due)) {
                    throw new DomainException("Jadwal bentrok untuk {$asset['name']} pada rentang {$start} s.d. {$due}.");
                }
            }

            $temporary = 'TMP/' . bin2hex(random_bytes(16));
            $pdo->prepare(
                'INSERT INTO loans(loan_no,user_id,asset_id,loan_type,purpose,start_date,due_date) VALUES(?,?,?,?,?,?,?)'
            )->execute([$temporary, user()['id'], $assetIds[0], $submittedType, $purpose, $start, $due]);

            $loanId = (int) $pdo->lastInsertId();
            $no = 'PJM/' . date('Y') . '/' . str_pad((string) $loanId, 4, '0', STR_PAD_LEFT);
            $pdo->prepare('UPDATE loans SET loan_no=? WHERE id=?')->execute([$no, $loanId]);

            $itemInsert = $pdo->prepare('INSERT INTO loan_items(loan_id,asset_id,item_status) VALUES(?,?,?)');
            foreach ($assetIds as $aid) {
                $itemInsert->execute([$loanId, $aid, 'menunggu']);
                sync_asset_availability($pdo, $aid);
            }

            $pdo->prepare('INSERT INTO audit_logs(user_id,action,details) VALUES(?,?,?)')->execute([
                user()['id'],
                'request',
                $no . ' (' . count($assetIds) . ' barang)',
            ]);
            $pdo->commit();
            flash("Permohonan {$no} berhasil diajukan untuk " . count($assetIds) . ' barang.');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($ex instanceof DomainException) {
                flash($ex->getMessage(), 'danger');
            } else {
                error_log($ex->getMessage());
                flash('Permohonan gagal disimpan. Silakan coba lagi.', 'danger');
            }
        }
    }
    header('Location: index.php?page=my&type=' . urlencode($submittedType ?: 'sementara'));
    exit();
}

if ($act === 'cancel_request') {
    $loanId = (int) ($_POST['id'] ?? 0);
    $backType = in_array($_POST['loan_type'] ?? '', ['sementara', 'jangka_panjang'], true)
        ? $_POST['loan_type']
        : 'sementara';
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM loans WHERE id=? FOR UPDATE');
        $st->execute([$loanId]);
        $loan = $st->fetch();
        if (!$loan || (int) $loan['user_id'] !== (int) user()['id']) {
            throw new DomainException('Permohonan tidak ditemukan.');
        }
        if ($loan['status'] !== 'menunggu') {
            throw new DomainException('Hanya permohonan berstatus menunggu yang dapat dibatalkan.');
        }
        $pdo->prepare("UPDATE loans SET status='ditolak', approver_note='Dibatalkan oleh pemohon' WHERE id=?")->execute([$loanId]);
        $pdo->prepare("UPDATE loan_items SET item_status='ditolak' WHERE loan_id=?")->execute([$loanId]);
        $items = $pdo->prepare('SELECT asset_id FROM loan_items WHERE loan_id=?');
        $items->execute([$loanId]);
        foreach ($items->fetchAll(PDO::FETCH_COLUMN) as $aid) {
            sync_asset_availability($pdo, (int) $aid);
        }
        $pdo->prepare('INSERT INTO audit_logs(user_id,action,details) VALUES(?,?,?)')->execute([
            user()['id'],
            'cancel_request',
            'Peminjaman #' . $loanId,
        ]);
        $pdo->commit();
        flash('Permohonan berhasil dibatalkan dan jadwal barang telah dibuka kembali.');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash($ex instanceof DomainException ? $ex->getMessage() : 'Pembatalan gagal diproses.', 'danger');
    }
    header('Location: index.php?page=my&type=' . urlencode($backType));
    exit();
}

if ($act === 'add_user' && can(['admin'])) {
    $name = trim((string) ($_POST['name'] ?? ''));
    $username = trim((string) ($_POST['username'] ?? ''));
    $unit = trim((string) ($_POST['unit'] ?? ''));
    $role = (string) ($_POST['role'] ?? '');
    $password = (string) ($_POST['password'] ?? '');

    if (
        !$name ||
        strlen($name) > 100 ||
        !preg_match('/^[A-Za-z0-9._-]{3,50}$/D', $username) ||
        strlen($unit) > 100 ||
        !isset(role_labels()[$role]) ||
        strlen($password) < 12 ||
        strlen($password) > 72
    ) {
        flash('Periksa data pengguna. Username 3-50 karakter (huruf, angka, titik, garis bawah, atau tanda hubung) dan password 12-72 byte.', 'danger');
    } else {
        try {
            if (in_array($role, ['guru', 'pegawai'], true)) {
                $column = $pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch();
                if (!$column || strpos($column['Type'], "'" . $role . "'") === false) {
                    throw new RuntimeException('Migrasi role belum diterapkan.');
                }
            }
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO users(name,username,password,role,unit) VALUES(?,?,?,?,?)')->execute([
                $name,
                $username,
                password_hash($password, PASSWORD_DEFAULT),
                $role,
                $unit,
            ]);
            $newId = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO audit_logs(user_id,action,details) VALUES(?,?,?)')->execute([
                user()['id'],
                'add_user',
                'Pengguna #' . $newId,
            ]);
            $pdo->commit();
            flash('Pengguna berhasil ditambahkan.');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Gagal menambahkan pengguna: ' . $ex->getMessage());
            flash(
                $ex instanceof PDOException && ($ex->errorInfo[1] ?? 0) == 1062
                    ? 'Username sudah digunakan.'
                    : 'Pengguna gagal ditambahkan. Periksa migrasi database dan log server.',
                'danger'
            );
        }
    }
    header('Location: index.php?page=users');
    exit();
}

if (in_array($act, ['edit_user', 'delete_user'], true) && can(['admin'])) {
    $id = (int) ($_POST['id'] ?? 0);
    $name = trim((string) ($_POST['name'] ?? ''));
    $username = trim((string) ($_POST['username'] ?? ''));
    $unit = trim((string) ($_POST['unit'] ?? ''));
    $role = (string) ($_POST['role'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $active = (string) ($_POST['active'] ?? '');

    try {
        if (!$id) {
            throw new DomainException('Pengguna tidak valid.');
        }
        if (
            $act === 'edit_user' &&
            (
                !$name ||
                strlen($name) > 100 ||
                !preg_match('/^[A-Za-z0-9._-]{3,50}$/D', $username) ||
                strlen($unit) > 100 ||
                (!isset(role_labels()[$role]) && $role !== 'peminjam') ||
                !in_array($active, ['0', '1'], true) ||
                ($password !== '' && (strlen($password) < 12 || strlen($password) > 72))
            )
        ) {
            throw new DomainException('Periksa data pengguna. Username harus 3-50 karakter dan password baru 12-72 byte.');
        }
        if ($act === 'edit_user' && in_array($role, ['guru', 'pegawai'], true)) {
            $column = $pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch();
            if (!$column || strpos($column['Type'], "'" . $role . "'") === false) {
                throw new DomainException('Migrasi role belum diterapkan. Lihat panduan database.');
            }
        }
        $pdo->beginTransaction();
        $admins = $pdo->query("SELECT id FROM users WHERE role='admin' AND active=1 ORDER BY id FOR UPDATE")->fetchAll();
        $st = $pdo->prepare('SELECT id,role,active FROM users WHERE id=? FOR UPDATE');
        $st->execute([$id]);
        $target = $st->fetch();
        if (!$target) {
            throw new DomainException('Pengguna tidak ditemukan.');
        }
        if ($act === 'edit_user' && $role === 'peminjam' && $target['role'] !== 'peminjam') {
            throw new DomainException('Role peminjam lama hanya dapat dipertahankan pada akun lama.');
        }
        if ($id === (int) user()['id'] && ($act === 'delete_user' || $role !== 'admin' || $active !== '1')) {
            throw new DomainException('Anda tidak dapat menghapus, menonaktifkan, atau mengubah role akun sendiri.');
        }
        if (
            $target['role'] === 'admin' &&
            $target['active'] &&
            ($act === 'delete_user' || $role !== 'admin' || $active !== '1') &&
            count($admins) <= 1
        ) {
            throw new DomainException('Admin aktif terakhir tidak dapat dihapus, dinonaktifkan, atau diubah role-nya.');
        }
        if ($act === 'delete_user') {
            $st = $pdo->prepare('SELECT COUNT(*) FROM loans WHERE user_id=? OR approved_by=?');
            $st->execute([$id, $id]);
            if ($st->fetchColumn()) {
                throw new DomainException('Pengguna memiliki riwayat peminjaman atau persetujuan. Nonaktifkan akun untuk mempertahankan riwayat.');
            }
            $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
        } else {
            $sql = 'UPDATE users SET name=?,username=?,role=?,unit=?,active=?';
            $values = [$name, $username, $role, $unit, (int) $active];
            if ($password !== '') {
                $sql .= ',password=?';
                $values[] = password_hash($password, PASSWORD_DEFAULT);
            }
            $sql .= ' WHERE id=?';
            $values[] = $id;
            $pdo->prepare($sql)->execute($values);
        }
        $pdo->prepare('INSERT INTO audit_logs(user_id,action,details) VALUES(?,?,?)')->execute([
            user()['id'],
            $act,
            'Pengguna #' . $id,
        ]);
        $pdo->commit();
        flash($act === 'delete_user' ? 'Pengguna berhasil dihapus.' : 'Pengguna berhasil diperbarui.');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($ex instanceof DomainException) {
            $message = $ex->getMessage();
        } elseif ($ex instanceof PDOException && ($ex->errorInfo[1] ?? 0) == 1062) {
            $message = 'Username sudah digunakan.';
        } elseif ($ex instanceof PDOException && ($ex->errorInfo[1] ?? 0) == 1451) {
            $message = 'Pengguna memiliki riwayat transaksi dan tidak dapat dihapus.';
        } else {
            error_log('Gagal mengelola pengguna: ' . $ex->getMessage());
            $message = 'Pengguna gagal diproses. Periksa log server.';
        }
        flash($message, 'danger');
    }
    header('Location: index.php?page=users');
    exit();
}

if ($act === 'add_asset' && $canManageAssets) {
    $code = trim((string) ($_POST['asset_code'] ?? ''));
    $bmn = trim((string) ($_POST['bmn_number'] ?? ''));
    $name = trim((string) ($_POST['name'] ?? ''));
    $category = trim((string) ($_POST['category'] ?? ''));
    $brand = trim((string) ($_POST['brand'] ?? ''));
    $serial = trim((string) ($_POST['serial_number'] ?? ''));
    $location = trim((string) ($_POST['location'] ?? ''));
    $scope = (string) ($_POST['loan_scope'] ?? '');
    $completeness = trim((string) ($_POST['completeness'] ?? ''));

    if (
        !$code ||
        !$name ||
        !$category ||
        !$location ||
        strlen($code) > 40 ||
        strlen($bmn) > 80 ||
        strlen($name) > 120 ||
        strlen($category) > 50 ||
        strlen($brand) > 80 ||
        strlen($serial) > 80 ||
        strlen($location) > 100 ||
        !in_array($scope, ['sementara', 'jangka_panjang', 'keduanya', 'tidak_dipinjamkan'], true)
    ) {
        flash('Periksa kembali data aset yang wajib diisi.', 'danger');
    } else {
        try {
            $pdo->prepare(
                'INSERT INTO assets(asset_code,bmn_number,name,category,brand,serial_number,location,loan_scope,completeness) VALUES(?,?,?,?,?,?,?,?,?)'
            )->execute([$code, $bmn ?: null, $name, $category, $brand ?: null, $serial ?: null, $location, $scope, $completeness ?: null]);
            flash('Aset berhasil ditambahkan.');
        } catch (PDOException $e) {
            error_log($e->getMessage());
            flash('Aset gagal ditambahkan. Pastikan kode aset unik.', 'danger');
        }
    }
    header('Location: index.php?page=assets');
    exit();
}

if ($act === 'edit_asset' && $canManageAssets) {
    $id = (int) ($_POST['asset_id'] ?? 0);
    $code = trim((string) ($_POST['asset_code'] ?? ''));
    $bmn = trim((string) ($_POST['bmn_number'] ?? ''));
    $name = trim((string) ($_POST['name'] ?? ''));
    $category = trim((string) ($_POST['category'] ?? ''));
    $brand = trim((string) ($_POST['brand'] ?? ''));
    $serial = trim((string) ($_POST['serial_number'] ?? ''));
    $location = trim((string) ($_POST['location'] ?? ''));
    $scope = (string) ($_POST['loan_scope'] ?? '');
    $completeness = trim((string) ($_POST['completeness'] ?? ''));
    $isActive = ($_POST['is_active'] ?? '1') === '1';

    try {
        if (
            !$id ||
            !$code ||
            !$name ||
            !$category ||
            !$location ||
            !in_array($scope, ['sementara', 'jangka_panjang', 'keduanya', 'tidak_dipinjamkan'], true)
        ) {
            throw new DomainException('Periksa kembali kolom wajib pada data aset.');
        }
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT id, availability, condition_status FROM assets WHERE id=? FOR UPDATE');
        $st->execute([$id]);
        $asset = $st->fetch();
        if (!$asset) {
            throw new DomainException('Aset tidak ditemukan.');
        }
        if (!$isActive && in_array($asset['availability'], ['dipinjam', 'dipesan'], true)) {
            throw new DomainException('Aset sedang dipesan atau dipinjam sehingga tidak bisa dinonaktifkan.');
        }
        $pdo->prepare(
            'UPDATE assets SET asset_code=?, bmn_number=?, name=?, category=?, brand=?, serial_number=?, location=?, loan_scope=?, completeness=? WHERE id=?'
        )->execute([$code, $bmn ?: null, $name, $category, $brand ?: null, $serial ?: null, $location, $scope, $completeness ?: null, $id]);

        if (!$isActive) {
            $pdo->prepare("UPDATE assets SET availability='nonaktif' WHERE id=?")->execute([$id]);
        } else {
            if ($asset['availability'] === 'nonaktif') {
                $pdo->prepare("UPDATE assets SET availability='tersedia' WHERE id=?")->execute([$id]);
            }
            sync_asset_availability($pdo, $id);
        }
        $pdo->prepare('INSERT INTO audit_logs(user_id,action,details) VALUES(?,?,?)')->execute([
            user()['id'],
            'edit_asset',
            'Aset #' . $id . ' (' . $code . ')',
        ]);
        $pdo->commit();
        flash('Data aset berhasil diperbarui.');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash($ex instanceof DomainException ? $ex->getMessage() : 'Gagal memperbarui aset. Pastikan kode aset unik.', 'danger');
    }
    header('Location: index.php?page=asset_history&id=' . $id);
    exit();
}

if ($act === 'set_scope' && $canManageAssets) {
    $assetId = (int) ($_POST['asset_id'] ?? 0);
    $scope = in_array($_POST['loan_scope'] ?? '', ['sementara', 'jangka_panjang', 'keduanya', 'tidak_dipinjamkan'], true)
        ? $_POST['loan_scope']
        : '';
    if ($assetId && $scope) {
        $pdo->prepare('UPDATE assets SET loan_scope=? WHERE id=?')->execute([$scope, $assetId]);
        flash('Jenis peminjaman aset berhasil diperbarui.');
    } else {
        flash('Jenis peminjaman tidak valid.', 'danger');
    }
    header('Location: index.php?page=assets');
    exit();
}

if ($act === 'maintain_asset' && $canManageAssets) {
    $id = (int) ($_POST['asset_id'] ?? 0);
    $condition = (string) ($_POST['asset_condition'] ?? '');
    $note = trim((string) ($_POST['note'] ?? ''));

    try {
        if (!$id || !in_array($condition, ['baik', 'rusak_ringan', 'rusak_berat', 'perawatan'], true) || !$note || strlen($note) > 1000) {
            throw new DomainException('Pilih kondisi dan isi catatan perawatan (maksimal 1000 byte).');
        }
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT id, availability FROM assets WHERE id=? FOR UPDATE');
        $st->execute([$id]);
        $asset = $st->fetch();
        if (!$asset) {
            throw new DomainException('Aset tidak ditemukan.');
        }
        if (!in_array($asset['availability'], ['tersedia', 'perawatan'], true)) {
            throw new DomainException('Aset sedang dipesan, dipinjam, atau nonaktif; kondisi tidak dapat diubah.');
        }
        $pdo->prepare('UPDATE assets SET condition_status=?,availability=? WHERE id=?')->execute([
            $condition,
            $condition === 'baik' ? 'tersedia' : 'perawatan',
            $id,
        ]);
        if ($condition !== 'baik') {
            $pdo->prepare(
                "INSERT INTO maintenance_tickets(asset_id,reported_by,severity,issue_note,status) VALUES(?,?,?,?,'terbuka')"
            )->execute([$id, user()['id'], $condition, $note]);
        } else {
            $pdo->prepare(
                "UPDATE maintenance_tickets SET status='selesai', resolved_by=?, resolution_note=?, resolved_at=NOW() WHERE asset_id=? AND status<>'selesai'"
            )->execute([user()['id'], $note, $id]);
        }
        $pdo->prepare('INSERT INTO audit_logs(user_id,action,details) VALUES(?,?,?)')->execute([
            user()['id'],
            'asset_maintenance',
            'Aset #' . $id . ' | ' . status_label($condition) . ' | ' . $note,
        ]);
        $pdo->commit();
        flash('Kondisi dan tiket perawatan aset berhasil disimpan.');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (!$ex instanceof DomainException) {
            error_log($ex->getMessage());
        }
        flash($ex instanceof DomainException ? $ex->getMessage() : 'Perubahan gagal disimpan.', 'danger');
    }
    header('Location: index.php?page=asset_history&id=' . $id);
    exit();
}

if ($act === 'resolve_maintenance' && $canManageAssets) {
    $ticketId = (int) ($_POST['ticket_id'] ?? 0);
    $nextStatus = in_array($_POST['ticket_status'] ?? '', ['dalam_perbaikan', 'selesai'], true)
        ? $_POST['ticket_status']
        : '';
    $resNote = trim((string) ($_POST['resolution_note'] ?? ''));
    $redirectAsset = (int) ($_POST['asset_id'] ?? 0);

    try {
        if (!$ticketId || !$nextStatus || $resNote === '') {
            throw new DomainException('Isi catatan penanganan perbaikan terlebih dahulu.');
        }
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM maintenance_tickets WHERE id=? FOR UPDATE');
        $st->execute([$ticketId]);
        $ticket = $st->fetch();
        if (!$ticket) {
            throw new DomainException('Tiket perawatan tidak ditemukan.');
        }
        $assetId = (int) $ticket['asset_id'];
        if ($nextStatus === 'selesai') {
            $pdo->prepare("UPDATE maintenance_tickets SET status='selesai', resolved_by=?, resolution_note=?, resolved_at=NOW() WHERE id=?")
                ->execute([user()['id'], $resNote, $ticketId]);
            $openOthers = $pdo->prepare("SELECT COUNT(*) FROM maintenance_tickets WHERE asset_id=? AND status<>'selesai'");
            $openOthers->execute([$assetId]);
            if ((int) $openOthers->fetchColumn() === 0) {
                $pdo->prepare("UPDATE assets SET condition_status='baik', availability='tersedia' WHERE id=? AND availability<>'nonaktif'")
                    ->execute([$assetId]);
                sync_asset_availability($pdo, $assetId);
            }
        } else {
            $pdo->prepare("UPDATE maintenance_tickets SET status='dalam_perbaikan', resolution_note=? WHERE id=?")
                ->execute([$resNote, $ticketId]);
        }
        $pdo->prepare('INSERT INTO audit_logs(user_id,action,details) VALUES(?,?,?)')->execute([
            user()['id'],
            'resolve_maintenance',
            'Tiket #' . $ticketId . ' (' . $nextStatus . '): ' . $resNote,
        ]);
        $pdo->commit();
        flash($nextStatus === 'selesai' ? 'Perbaikan selesai; aset kembali tersedia.' : 'Status tiket diperbarui ke dalam perbaikan.');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash($ex instanceof DomainException ? $ex->getMessage() : 'Gagal memperbarui tiket.', 'danger');
    }
    $target = $redirectAsset ? ('index.php?page=asset_history&id=' . $redirectAsset) : 'index.php?page=assets';
    header('Location: ' . $target);
    exit();
}

if (
    (in_array($act, ['approve', 'reject'], true) && $canApprove) ||
    (in_array($act, ['checkout', 'return'], true) && $canHandover)
) {
    $id = (int) ($_POST['id'] ?? 0);
    $itemId = (int) ($_POST['item_id'] ?? 0);
    $note = trim((string) ($_POST['approver_note'] ?? ''));

    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM loans WHERE id=? FOR UPDATE');
        $st->execute([$id]);
        $l = $st->fetch();
        $changed = false;

        if ($l) {
            if ($act === 'approve' && $l['status'] === 'menunggu') {
                $changed = true;
                $finalNote = $note !== '' ? $note : 'Disetujui melalui sistem';
                $pdo->prepare("UPDATE loans SET status='disetujui', approved_by=?, approver_note=? WHERE id=?")
                    ->execute([user()['id'], $finalNote, $id]);
                $pdo->prepare("UPDATE loan_items SET item_status='disetujui' WHERE loan_id=? AND item_status='menunggu'")
                    ->execute([$id]);
            } elseif ($act === 'reject' && $l['status'] === 'menunggu') {
                if ($note === '') {
                    throw new DomainException('Isi alasan penolakan agar pemohon mengetahui tindak lanjutnya.');
                }
                $changed = true;
                $pdo->prepare("UPDATE loans SET status='ditolak', approved_by=?, approver_note=? WHERE id=?")
                    ->execute([user()['id'], $note, $id]);
                $pdo->prepare("UPDATE loan_items SET item_status='ditolak' WHERE loan_id=? AND item_status='menunggu'")
                    ->execute([$id]);
            } elseif ($act === 'checkout' && trim((string) ($_POST['condition'] ?? '')) !== '') {
                $cond = trim((string) $_POST['condition']);
                $sqlItem = "SELECT * FROM loan_items WHERE loan_id=? AND item_status='disetujui'" . ($itemId ? ' AND id=?' : '') . ' FOR UPDATE';
                $ist = $pdo->prepare($sqlItem);
                $ist->execute($itemId ? [$id, $itemId] : [$id]);
                $items = $ist->fetchAll();
                if ($items) {
                    $changed = true;
                    foreach ($items as $it) {
                        $pdo->prepare("UPDATE loan_items SET item_status='dipinjam', checkout_at=NOW(), checkout_condition=? WHERE id=?")
                            ->execute([$cond, $it['id']]);
                    }
                    $pdo->prepare('UPDATE loans SET checkout_at=COALESCE(checkout_at, NOW()), checkout_condition=COALESCE(checkout_condition, ?) WHERE id=?')
                        ->execute([$cond, $id]);
                }
            } elseif (
                $act === 'return' &&
                trim((string) ($_POST['condition'] ?? '')) !== '' &&
                in_array($_POST['asset_condition'] ?? '', ['baik', 'rusak_ringan', 'rusak_berat', 'perawatan'], true)
            ) {
                $cond = trim((string) $_POST['condition']);
                $assetCondition = (string) $_POST['asset_condition'];
                $sqlItem = "SELECT * FROM loan_items WHERE loan_id=? AND item_status IN ('dipinjam','terlambat')" . ($itemId ? ' AND id=?' : '') . ' FOR UPDATE';
                $ist = $pdo->prepare($sqlItem);
                $ist->execute($itemId ? [$id, $itemId] : [$id]);
                $items = $ist->fetchAll();
                if ($items) {
                    $changed = true;
                    foreach ($items as $it) {
                        $pdo->prepare("UPDATE loan_items SET item_status='dikembalikan', returned_at=NOW(), return_condition=?, return_asset_condition=? WHERE id=?")
                            ->execute([$cond, $assetCondition, $it['id']]);
                        $pdo->prepare('UPDATE assets SET condition_status=?, availability=? WHERE id=?')
                            ->execute([$assetCondition, $assetCondition === 'baik' ? 'tersedia' : 'perawatan', $it['asset_id']]);
                        if ($assetCondition !== 'baik') {
                            $pdo->prepare(
                                "INSERT INTO maintenance_tickets(asset_id,loan_id,reported_by,severity,issue_note,status) VALUES(?,?,?,?,?,'terbuka')"
                            )->execute([
                                $it['asset_id'],
                                $id,
                                user()['id'],
                                $assetCondition,
                                "Pengembalian {$l['loan_no']}: {$cond}",
                            ]);
                        }
                        $pdo->prepare('INSERT INTO audit_logs(user_id,action,details) VALUES(?,?,?)')->execute([
                            user()['id'],
                            'asset_maintenance',
                            'Aset #' . $it['asset_id'] . ' | ' . status_label($assetCondition) . ' | Pengembalian ' . $l['loan_no'] . ': ' . $cond,
                        ]);
                    }
                    $pdo->prepare('UPDATE loans SET returned_at=NOW(), return_condition=? WHERE id=?')
                        ->execute([$cond, $id]);
                }
            }

            if ($changed) {
                sync_loan_header_status($pdo, $id);
                $allItems = $pdo->prepare('SELECT DISTINCT asset_id FROM loan_items WHERE loan_id=?');
                $allItems->execute([$id]);
                foreach ($allItems->fetchAll(PDO::FETCH_COLUMN) as $aid) {
                    sync_asset_availability($pdo, (int) $aid);
                }
                $pdo->prepare('INSERT INTO audit_logs(user_id,action,details) VALUES(?,?,?)')->execute([
                    user()['id'],
                    $act,
                    'Peminjaman #' . $id . ($itemId ? ' (item #' . $itemId . ')' : ''),
                ]);
            }
        }
        $pdo->commit();
        flash(
            $changed ? 'Status transaksi berhasil diperbarui.' : 'Status tidak berubah atau kondisi barang belum diisi.',
            $changed ? 'success' : 'danger'
        );
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash($ex instanceof DomainException ? $ex->getMessage() : 'Terjadi kesalahan saat memproses transaksi.', 'danger');
    }

    $back = in_array($_POST['back'] ?? '', ['approval', 'handover', 'dashboard'], true) ? $_POST['back'] : 'approval';
    $backType = in_array($_POST['loan_type'] ?? '', ['sementara', 'jangka_panjang'], true) ? $_POST['loan_type'] : 'sementara';
    $scanParam = trim((string) ($_POST['scan_back'] ?? ''));
    $url = 'index.php?page=' . $back . ($back !== 'dashboard' ? '&type=' . urlencode($backType) : '') . ($scanParam !== '' ? '&scan=' . urlencode($scanParam) : '');
    header('Location: ' . $url);
    exit();
}

http_response_code(403);
exit('Aksi tidak diizinkan.');
