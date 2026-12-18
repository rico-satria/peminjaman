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
<link rel="stylesheet" href="assets/dashboard.css?v=20261219">
</head><body class="signin">
<main><section>
<img src="assets/logo-smti-padang.png" alt="SMK SMTI Padang" width="54" height="54">
<h1>Masuk</h1><p>Gunakan akun SMK SMTI Padang.</p>
<?php if($error):?><div class="alert danger"><?=e($error)?></div><?php endif?><form method="post"><input type="hidden" name="csrf" value="<?=csrf()?>"><label>Nama pengguna<input name="username" autocomplete="username" required></label><label>Kata sandi<input type="password" name="password" autocomplete="current-password" required></label><button class="btn primary full">Masuk</button></form></section>
<aside><svg viewBox="0 0 270 175" aria-hidden="true"><circle cx="149" cy="83" r="82" fill="#f5b969"/><path d="M37 162v-106l24 -24 23 24v106z" fill="#ba4226" stroke="none" stroke-width="1" stroke-linejoin="round"/><rect x="44" y="78" width="32" height="9" rx="0" fill="#fff2d6" stroke="none"/><rect x="44" y="99" width="32" height="9" rx="0" fill="#fff2d6" stroke="none"/><rect x="44" y="120" width="32" height="9" rx="0" fill="#fff2d6" stroke="none"/><rect x="44" y="141" width="32" height="9" rx="0" fill="#fff2d6" stroke="none"/><path d="M84 162v-118l24 -24 23 24v118z" fill="#81331f" stroke="none" stroke-width="1" stroke-linejoin="round"/><rect x="91" y="78" width="32" height="9" rx="0" fill="#fff2d6" stroke="none"/><rect x="91" y="99" width="32" height="9" rx="0" fill="#fff2d6" stroke="none"/><rect x="91" y="120" width="32" height="9" rx="0" fill="#fff2d6" stroke="none"/><rect x="91" y="141" width="32" height="9" rx="0" fill="#fff2d6" stroke="none"/><path d="M131 162v-106l24 -24 23 24v106z" fill="#db522c" stroke="none" stroke-width="1" stroke-linejoin="round"/><rect x="138" y="78" width="32" height="9" rx="0" fill="#fff2d6" stroke="none"/><rect x="138" y="99" width="32" height="9" rx="0" fill="#fff2d6" stroke="none"/><rect x="138" y="120" width="32" height="9" rx="0" fill="#fff2d6" stroke="none"/><rect x="138" y="141" width="32" height="9" rx="0" fill="#fff2d6" stroke="none"/><path d="M178 162v-94l24 -24 23 24v94z" fill="#a33a22" stroke="none" stroke-width="1" stroke-linejoin="round"/><rect x="185" y="78" width="32" height="9" rx="0" fill="#fff2d6" stroke="none"/><rect x="185" y="99" width="32" height="9" rx="0" fill="#fff2d6" stroke="none"/><rect x="185" y="120" width="32" height="9" rx="0" fill="#fff2d6" stroke="none"/><rect x="185" y="141" width="32" height="9" rx="0" fill="#fff2d6" stroke="none"/><rect x="8" y="162" width="250" height="5" rx="0" fill="#473329" stroke="none"/><path d="M18 162V41H32V162Z" fill="#342e26" stroke="none" stroke-width="1" stroke-linejoin="round"/></svg>
<h2>SMK SMTI Padang</h2><p>Peminjaman Barang</p></aside></main></body></html>
