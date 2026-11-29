<?php
declare(strict_types=1);

// Instalasi hanya boleh diaktifkan sementara melalui konfigurasi server.
if (getenv('PEMINJAMAN_INSTALL_ENABLED') !== '1') {
    http_response_code(404);
    exit('Tidak ditemukan.');
}
$config = require __DIR__ . "/config.php";
$done = "";
$error = "";

function installer_e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, "UTF-8");
}

try {
    if ($config["db_pass"] === "GANTI_DENGAN_PASSWORD_DATABASE") {
        throw new RuntimeException(
            "Password database belum diisi pada config.php.",
        );
    }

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

    $tableExists = (bool) $pdo
        ->query("SHOW TABLES LIKE 'users'")
        ->fetchColumn();

    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        $token = getenv('PEMINJAMAN_INSTALL_TOKEN');
        if (!$token || strlen($token) < 32 || !hash_equals($token, $_POST['install_token'] ?? '')) {
            throw new RuntimeException('Token instalasi tidak valid.');
        }
        $adminPassword = $_POST['admin_password'] ?? '';
        if (strlen($adminPassword) < 12) { throw new RuntimeException('Password admin minimal 12 karakter.'); }
        if ($tableExists) {
            throw new RuntimeException(
                "Aplikasi sudah terinstal. Installer tidak menjalankan reset untuk melindungi data.",
            );
        }

        try {
            $pdo->exec(
                (string) file_get_contents(__DIR__ . "/database/schema.sql"),
            );

            $statement = $pdo->prepare("INSERT INTO users(name,username,password,role,unit) VALUES(?,?,?,?,?)");
            $statement->execute(['Administrator','admin',password_hash($adminPassword, PASSWORD_DEFAULT),'admin','Sarpras']);

            $done =
                "Instalasi berhasil. Hapus atau ganti nama install.php setelah menguji login.";
            $tableExists = true;
        } catch (Throwable $exception) {
            throw $exception;
        }
    }
} catch (Throwable $exception) {
    $error = $exception->getMessage();
}
?><!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Instalasi Peminjaman Barang</title>
    <link rel="stylesheet" href="assets/style.css?v=20261013-warm2">
</head>
<body class="login-body">
<main class="login-card">
    <img class="login-logo" src="assets/logo-smti-padang.png" alt="Logo SMK SMTI Padang" width="96" height="96">
    <h1>Instalasi Aplikasi</h1>
    <h2>SMK SMTI Padang</h2>

    <?php if ($done): ?>
        <div class="alert success"><?= installer_e($done) ?></div>
        <a class="btn primary full" href="login.php">Buka Halaman Login</a>
    <?php elseif ($error): ?>
        <div class="alert danger"><?= installer_e($error) ?></div>
    <?php elseif ($tableExists): ?>
        <div class="alert success">Aplikasi sudah terinstal. Installer dikunci untuk melindungi data.</div>
        <a class="btn primary full" href="login.php">Buka Halaman Login</a>
    <?php else: ?>
        <p class="muted">Database terhubung. Klik tombol berikut untuk membuat tabel dan data awal.</p>
        <form method="post">
            <label>Token instalasi<input type="password" name="install_token" required></label>
            <label>Password admin (minimal 12 karakter)<input type="password" name="admin_password" minlength="12" required></label>
            <button class="btn primary full" type="submit">Instal Aplikasi</button>
        </form>
    <?php endif; ?>

    <p class="muted">Database: <?= installer_e($config["db_name"]) ?></p>
</main>
</body>
</html>
