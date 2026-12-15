<?php
declare(strict_types=1);

// Simpan session aplikasi di folder privat di luar public_html.
$sessionPath = dirname(__DIR__, 2) . '/peminjaman_sessions';
if (
    !is_dir($sessionPath) &&
    !mkdir($sessionPath, 0700, true) &&
    !is_dir($sessionPath)
) {
    http_response_code(503);
    die('<h2>Session belum siap</h2><p>Folder session aplikasi tidak dapat dibuat.</p>');
}
if (!is_writable($sessionPath)) {
    http_response_code(503);
    die('<h2>Session belum siap</h2><p>Folder session aplikasi tidak dapat ditulis.</p>');
}

session_save_path($sessionPath);
session_name('SMTI_PEMINJAMAN_SESSION');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' =>
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
        ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https',
    'httponly' => true,
    'samesite' => 'Lax',
]);
if (!session_start()) {
    http_response_code(503);
    die('<h2>Session belum siap</h2><p>Session PHP gagal dimulai.</p>');
}

$config = require __DIR__ . '/../config.php';
date_default_timezone_set($config['timezone']);

try {
    $pdo = new PDO(
        "mysql:host={$config['db_host']};port={$config['db_port']};dbname={$config['db_name']};charset=utf8mb4",
        $config['db_user'],
        $config['db_pass'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (Throwable $e) {
    http_response_code(503);
    die('<h2>Database belum siap</h2><p>Jalankan <a href="install.php">install.php</a> terlebih dahulu.</p>');
}

// Migrasi ringan untuk instalasi lama agar kompatibel dengan fitur baru.
try {
    $scopeColumn = $pdo->query("SHOW COLUMNS FROM assets LIKE 'loan_scope'")->fetch();
    if (!$scopeColumn) {
        $pdo->exec("ALTER TABLE assets ADD loan_scope ENUM('sementara','jangka_panjang','keduanya','tidak_dipinjamkan') NOT NULL DEFAULT 'sementara' AFTER availability");
        $pdo->exec("UPDATE assets SET loan_scope='jangka_panjang' WHERE category IN ('Laptop','Komputer','Printer')");
    }
} catch (Throwable $e) {
    http_response_code(503);
    die('<h2>Pembaruan database belum selesai</h2><p>Akun database memerlukan izin ALTER untuk kolom klasifikasi jenis peminjaman.</p>');
}

try {
    $roleColumn = $pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch();
    if ($roleColumn && (strpos($roleColumn['Type'], "'guru'") === false || strpos($roleColumn['Type'], "'pegawai'") === false)) {
        $pdo->exec("ALTER TABLE users MODIFY role ENUM('admin','petugas','waka','kepala_tu','peminjam','guru','pegawai') NOT NULL");
    }
} catch (Throwable $e) {
    error_log('Migrasi role pengguna gagal: ' . $e->getMessage());
}

try {
    $hasLoanItems = (bool) $pdo->query("SHOW TABLES LIKE 'loan_items'")->fetchColumn();
    if (!$hasLoanItems) {
        $pdo->exec(
            "CREATE TABLE loan_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                loan_id INT NOT NULL,
                asset_id INT NOT NULL,
                item_status ENUM('menunggu','disetujui','ditolak','dipinjam','terlambat','dikembalikan') NOT NULL DEFAULT 'menunggu',
                checkout_condition TEXT NULL,
                return_condition TEXT NULL,
                return_asset_condition ENUM('baik','rusak_ringan','rusak_berat','perawatan') NULL,
                checkout_at DATETIME NULL,
                returned_at DATETIME NULL,
                FOREIGN KEY (loan_id) REFERENCES loans(id) ON DELETE CASCADE,
                FOREIGN KEY (asset_id) REFERENCES assets(id),
                UNIQUE KEY uq_loan_asset (loan_id, asset_id)
            ) ENGINE=InnoDB"
        );
    }
    $pdo->exec(
        "INSERT IGNORE INTO loan_items (loan_id, asset_id, item_status, checkout_condition, return_condition, checkout_at, returned_at)
         SELECT id, asset_id, status, checkout_condition, return_condition, checkout_at, returned_at FROM loans"
    );

    $hasMaintenance = (bool) $pdo->query("SHOW TABLES LIKE 'maintenance_tickets'")->fetchColumn();
    if (!$hasMaintenance) {
        $pdo->exec(
            "CREATE TABLE maintenance_tickets (
                id INT AUTO_INCREMENT PRIMARY KEY,
                asset_id INT NOT NULL,
                loan_id INT NULL,
                reported_by INT NULL,
                resolved_by INT NULL,
                severity ENUM('rusak_ringan','rusak_berat','perawatan') NOT NULL DEFAULT 'perawatan',
                issue_note TEXT NOT NULL,
                resolution_note TEXT NULL,
                status ENUM('terbuka','dalam_perbaikan','selesai') NOT NULL DEFAULT 'terbuka',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                resolved_at DATETIME NULL,
                FOREIGN KEY (asset_id) REFERENCES assets(id),
                FOREIGN KEY (loan_id) REFERENCES loans(id) ON DELETE SET NULL,
                FOREIGN KEY (reported_by) REFERENCES users(id) ON DELETE SET NULL,
                FOREIGN KEY (resolved_by) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB"
        );
    }
} catch (Throwable $e) {
    error_log('Migrasi tabel fitur baru gagal: ' . $e->getMessage());
}

function role_labels(): array
{
    return [
        'admin' => 'Admin',
        'petugas' => 'Sarpras',
        'waka' => 'Waka',
        'kepala_tu' => 'Ka. Subag. TU',
        'guru' => 'Guru',
        'pegawai' => 'Pegawai',
    ];
}

function role_label(string $role): string
{
    return role_labels()[$role] ?? ($role === 'peminjam' ? 'Peminjam (lama)' : $role);
}

function e(?string $v): string
{
    return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8');
}

function user(): ?array
{
    global $pdo;
    $u = $_SESSION['peminjaman_user'] ?? null;
    if (!is_array($u) || !isset($u['id'], $u['name'], $u['role'])) {
        return null;
    }
    static $checked = false;
    if (!$checked) {
        $checked = true;
        $st = $pdo->prepare('SELECT id,name,username,role,unit,active,password FROM users WHERE id=?');
        $st->execute([$u['id']]);
        $u = $st->fetch();
        if (
            !$u ||
            !$u['active'] ||
            !isset($_SESSION['password_version']) ||
            !hash_equals($_SESSION['password_version'], hash('sha256', $u['password']))
        ) {
            unset($_SESSION['peminjaman_user'], $_SESSION['password_version']);
            return null;
        }
        unset($u['password']);
        $_SESSION['peminjaman_user'] = $u;
    }
    return $u;
}

function require_login(): void
{
    if (!user()) {
        unset($_SESSION['peminjaman_user']);
        header('Location: login.php');
        exit();
    }
}

function csrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf'];
}

function check_csrf(): void
{
    if (
        empty($_SESSION['csrf']) ||
        !is_string($_POST['csrf'] ?? null) ||
        !hash_equals($_SESSION['csrf'], $_POST['csrf'])
    ) {
        http_response_code(419);
        die('Sesi formulir tidak valid. Muat ulang halaman.');
    }
}

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = [$message, $type];
}

function can(array $roles): bool
{
    return user() && in_array(user()['role'], $roles, true);
}

function status_label(?string $s): string
{
    $map = [
        'menunggu' => 'Menunggu',
        'disetujui' => 'Disetujui',
        'ditolak' => 'Ditolak',
        'dipinjam' => 'Dipinjam',
        'terlambat' => 'Terlambat',
        'dikembalikan' => 'Dikembalikan',
        'tersedia' => 'Tersedia',
        'dipesan' => 'Dipesan',
        'perawatan' => 'Perawatan',
        'nonaktif' => 'Nonaktif',
        'baik' => 'Baik',
        'rusak_ringan' => 'Rusak Ringan',
        'rusak_berat' => 'Rusak Berat',
        'sementara' => 'Sementara',
        'jangka_panjang' => 'Jangka Panjang',
        'keduanya' => 'Keduanya',
        'tidak_dipinjamkan' => 'Tidak Dipinjamkan',
        'terbuka' => 'Terbuka',
        'dalam_perbaikan' => 'Dalam Perbaikan',
        'selesai' => 'Selesai',
    ];
    return $map[$s ?? ''] ?? ucwords(str_replace('_', ' ', $s ?? '-'));
}

function format_date_id(?string $dateStr): string
{
    if (!$dateStr) {
        return '-';
    }
    $ts = strtotime($dateStr);
    if ($ts === false) {
        return $dateStr;
    }
    $months = [
        1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
    ];
    $m = (int) date('n', $ts);
    return date('d', $ts) . ' ' . ($months[$m] ?? date('M', $ts)) . ' ' . date('Y', $ts);
}

function valid_iso_date(string $value): bool
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $d !== false && $d->format('Y-m-d') === $value;
}

function has_asset_date_conflict(PDO $pdo, int $assetId, string $startDate, string $dueDate, ?int $excludeLoanId = null): bool
{
    $sql = "SELECT 1
            FROM loan_items li
            JOIN loans l ON l.id = li.loan_id
            WHERE li.asset_id = ?
              AND li.item_status IN ('menunggu','disetujui','dipinjam','terlambat')
              AND l.start_date <= ?
              AND l.due_date >= ?";
    $params = [$assetId, $dueDate, $startDate];
    if ($excludeLoanId !== null) {
        $sql .= ' AND l.id <> ?';
        $params[] = $excludeLoanId;
    }
    $sql .= ' LIMIT 1';
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return (bool) $st->fetchColumn();
}

function sync_asset_availability(PDO $pdo, int $assetId): void
{
    $st = $pdo->prepare('SELECT id, condition_status, availability FROM assets WHERE id = ?');
    $st->execute([$assetId]);
    $asset = $st->fetch();
    if (!$asset || $asset['availability'] === 'nonaktif') {
        return;
    }
    if ($asset['condition_status'] !== 'baik') {
        $pdo->prepare("UPDATE assets SET availability='perawatan' WHERE id=?")->execute([$assetId]);
        return;
    }

    $borrowedSt = $pdo->prepare(
        "SELECT 1 FROM loan_items WHERE asset_id = ? AND item_status IN ('dipinjam','terlambat') LIMIT 1"
    );
    $borrowedSt->execute([$assetId]);
    if ($borrowedSt->fetchColumn()) {
        $pdo->prepare("UPDATE assets SET availability='dipinjam' WHERE id=?")->execute([$assetId]);
        return;
    }

    $bookedTodaySt = $pdo->prepare(
        "SELECT 1
         FROM loan_items li
         JOIN loans l ON l.id = li.loan_id
         WHERE li.asset_id = ?
           AND li.item_status IN ('menunggu','disetujui')
           AND l.start_date <= CURDATE()
           AND l.due_date >= CURDATE()
         LIMIT 1"
    );
    $bookedTodaySt->execute([$assetId]);
    $newAvailability = $bookedTodaySt->fetchColumn() ? 'dipesan' : 'tersedia';
    $pdo->prepare('UPDATE assets SET availability=? WHERE id=?')->execute([$newAvailability, $assetId]);
}

function sync_loan_header_status(PDO $pdo, int $loanId): void
{
    $st = $pdo->prepare('SELECT item_status FROM loan_items WHERE loan_id = ?');
    $st->execute([$loanId]);
    $statuses = $st->fetchAll(PDO::FETCH_COLUMN);
    if (!$statuses) {
        return;
    }
    if (in_array('terlambat', $statuses, true)) {
        $next = 'terlambat';
    } elseif (in_array('dipinjam', $statuses, true)) {
        $next = 'dipinjam';
    } elseif (in_array('disetujui', $statuses, true)) {
        $next = 'disetujui';
    } elseif (in_array('menunggu', $statuses, true)) {
        $next = 'menunggu';
    } elseif (count(array_unique($statuses)) === 1 && $statuses[0] === 'ditolak') {
        $next = 'ditolak';
    } else {
        $next = 'dikembalikan';
    }
    $pdo->prepare('UPDATE loans SET status=? WHERE id=?')->execute([$next, $loanId]);
}

function get_loan_items_map(PDO $pdo, array $loanIds): array
{
    $loanIds = array_values(array_unique(array_filter(array_map('intval', $loanIds))));
    if (!$loanIds) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($loanIds), '?'));
    $st = $pdo->prepare(
        "SELECT li.*, a.asset_code, a.name AS asset_name, a.category, a.location, a.bmn_number
         FROM loan_items li
         JOIN assets a ON a.id = li.asset_id
         WHERE li.loan_id IN ($placeholders)
         ORDER BY li.id ASC"
    );
    $st->execute($loanIds);
    $map = [];
    foreach ($st->fetchAll() as $row) {
        $map[(int) $row['loan_id']][] = $row;
    }
    return $map;
}
