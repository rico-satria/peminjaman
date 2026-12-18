<?php
require __DIR__.'/includes/bootstrap.php';
if(user()){header('Location: index.php');exit;}
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 check_csrf();
 // Per-IP file lock makes the limit shared across sessions and concurrent requests.
 $file=$sessionPath.'/login_'.hash('sha256',$_SERVER['REMOTE_ADDR']??'unknown');
 $lock=fopen($file,'c+');
 if(!$lock || !flock($lock,LOCK_EX)){http_response_code(503);exit('Login sementara tidak tersedia.');}
 $data=json_decode(stream_get_contents($lock),true) ?: ['count'=>0,'until'=>0];
 if(($data['until']??0)>time()){$error='Terlalu banyak percobaan. Coba lagi nanti.';}
 else {
  if(($data['until']??0)>0) $data=['count'=>0,'until'=>0];
  $st=$pdo->prepare('SELECT * FROM users WHERE username=? AND active=1');$st->execute([trim($_POST['username']??'')]);$u=$st->fetch();
  if($u && password_verify($_POST['password']??'',$u['password'])){
   $data=['count'=>0,'until'=>0]; ftruncate($lock,0);rewind($lock);fwrite($lock,json_encode($data));fflush($lock);flock($lock,LOCK_UN);fclose($lock);
   $_SESSION['password_version']=hash('sha256',$u['password']);unset($u['password']);$_SESSION['peminjaman_user']=$u;session_regenerate_id(true);header('Location:index.php');exit;
  }
  $data['count']++; if($data['count']>=5) $data['until']=time()+900;
  $error='Nama pengguna atau kata sandi salah.';
 }
 ftruncate($lock,0);rewind($lock);fwrite($lock,json_encode($data));fflush($lock);flock($lock,LOCK_UN);fclose($lock);
}
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Masuk · SMK SMTI Padang</title>
<link rel="stylesheet" href="assets/style.css?v=20261013-warm2">
<link rel="stylesheet" href="assets/dashboard.css?v=20261219-projector1">
</head><body class="signin">
<main><section>
<img src="assets/logo-smti-padang.png" alt="SMK SMTI Padang" width="54" height="54">
<h1>Masuk</h1><p>Gunakan akun SMK SMTI Padang.</p>
<?php if($error):?><div class="alert danger"><?=e($error)?></div><?php endif?><form method="post"><input type="hidden" name="csrf" value="<?=csrf()?>"><label>Nama pengguna<input name="username" autocomplete="username" required></label><label>Kata sandi<input type="password" name="password" autocomplete="current-password" required></label><button class="btn primary full">Masuk</button></form></section><aside><h2>Peminjaman Barang</h2><p>SMK SMTI Padang</p>
<img src="assets/loan-art.svg?v=projector1" alt="Proyektor"></aside></main></body></html>
