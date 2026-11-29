<?php
declare(strict_types=1);
// Simpan session aplikasi di folder privat di luar public_html.
$sessionPath = dirname(__DIR__, 2) . "/peminjaman_sessions";
if (
    !is_dir($sessionPath) &&
    !mkdir($sessionPath, 0700, true) &&
    !is_dir($sessionPath)
) {
    http_response_code(503);
    die(
        "<h2>Session belum siap</h2><p>Folder session aplikasi tidak dapat dibuat.</p>"
    );
}
if (!is_writable($sessionPath)) {
    http_response_code(503);
    die(
        "<h2>Session belum siap</h2><p>Folder session aplikasi tidak dapat ditulis.</p>"
    );
}

session_save_path($sessionPath);
session_name("SMTI_PEMINJAMAN_SESSION");
session_set_cookie_params([
    "lifetime" => 0,
    "path" => "/",
    "secure" =>
        (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") ||
        ($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? "") === "https",
    "httponly" => true,
    "samesite" => "Lax",
]);
if (!session_start()) {
    http_response_code(503);
    die("<h2>Session belum siap</h2><p>Session PHP gagal dimulai.</p>");
}
$config = require __DIR__ . "/../config.php";
date_default_timezone_set($config["timezone"]);
try {
    $pdo = new PDO(
        "mysql:host={$config["db_host"]};port={$config["db_port"]};dbname={$config["db_name"]};charset=utf8mb4",
        $config["db_user"],
        $config["db_pass"],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ],
    );
} catch (Throwable $e) {
    http_response_code(503);
    die(
        '<h2>Database belum siap</h2><p>Jalankan <a href="install.php">install.php</a> terlebih dahulu.</p>'
    );
}
// Migrasi ringan: memisahkan aset peminjaman sementara dan jangka panjang.
try {
    $scopeColumn = $pdo->query("SHOW COLUMNS FROM assets LIKE 'loan_scope'")->fetch();
    if (!$scopeColumn) {
        $pdo->exec("ALTER TABLE assets ADD loan_scope ENUM('sementara','jangka_panjang','keduanya','tidak_dipinjamkan') NOT NULL DEFAULT 'sementara' AFTER availability");
        $pdo->exec("UPDATE assets SET loan_scope='jangka_panjang' WHERE category IN ('Laptop','Komputer','Printer')");
    }
} catch (Throwable $e) {
    http_response_code(503);
    die("<h2>Pembaruan database belum selesai</h2><p>Akun database memerlukan izin ALTER untuk menambahkan klasifikasi jenis peminjaman.</p>");
}
// Pertahankan peran lama peminjam, sambil menambahkan kategori akun baru.
try {
    $roleColumn = $pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch();
    if ($roleColumn && (strpos($roleColumn['Type'], "'guru'") === false || strpos($roleColumn['Type'], "'pegawai'") === false)) {
        $pdo->exec("ALTER TABLE users MODIFY role ENUM('admin','petugas','waka','kepala_tu','peminjam','guru','pegawai') NOT NULL");
    }
} catch (Throwable $e) {
    // Jangan memblokir login jika akun database tidak memiliki izin ALTER.
    error_log('Migrasi role pengguna gagal: ' . $e->getMessage());
}
function role_labels(): array
{
    return ['admin' => 'Admin', 'petugas' => 'Sarpras', 'waka' => 'Waka', 'kepala_tu' => 'Ka. Subag. TU', 'guru' => 'Guru', 'pegawai' => 'Pegawai'];
}
function role_label(string $role): string
{
    return role_labels()[$role] ?? ($role === 'peminjam' ? 'Peminjam (lama)' : $role);
}
function e(?string $v): string
{
    return htmlspecialchars($v ?? "", ENT_QUOTES, "UTF-8");
}
function user(): ?array
{
    global $pdo;
    $u = $_SESSION["peminjaman_user"] ?? null;
    if (!is_array($u) || !isset($u["id"], $u["name"], $u["role"])) {
        return null;
    }
    static $checked = false;
    if (!$checked) {
        $checked = true;
        $st = $pdo->prepare('SELECT id,name,username,role,unit,active,password FROM users WHERE id=?');
        $st->execute([$u['id']]);
        $u = $st->fetch();
        if (!$u || !$u['active'] || !isset($_SESSION['password_version']) || !hash_equals($_SESSION['password_version'], hash('sha256', $u['password']))) {
            unset($_SESSION['peminjaman_user']);
            unset($_SESSION['password_version']);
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
        unset($_SESSION["peminjaman_user"]);
        header("Location: login.php");
        exit();
    }
}
function csrf(): string
{
    if (empty($_SESSION["csrf"])) {
        $_SESSION["csrf"] = bin2hex(random_bytes(24));
    }
    return $_SESSION["csrf"];
}
function check_csrf(): void
{
    if (empty($_SESSION['csrf']) || !is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION["csrf"], $_POST["csrf"])) {
        http_response_code(419);
        die("Sesi formulir tidak valid. Muat ulang halaman.");
    }
}
function flash(string $message, string $type = "success"): void
{
    $_SESSION["flash"] = [$message, $type];
}
function can(array $roles): bool
{
    return user() && in_array(user()["role"], $roles, true);
}
function status_label(?string $s): string
{
    return ucwords(str_replace("_", " ", $s ?? "-"));
}
