<?php
require __DIR__.'/includes/bootstrap.php'; require_login();
$page=$_GET['page']??'dashboard'; $isStaff=can(['admin','petugas','waka','kepala_tu']); $canApprove=can(['admin','waka','kepala_tu']); $canHandover=can(['admin','petugas']); $canManageAssets=can(['admin','petugas']);
$loanType=in_array($_GET['type']??'sementara',['sementara','jangka_panjang'],true)?($_GET['type']??'sementara'):'sementara';
$loanLabel=$loanType==='jangka_panjang'?'Jangka Panjang':'Sementara';
if($page==='reports' && $isStaff){
 $reportFrom=$_GET['from']??''; $reportTo=$_GET['to']??''; $reportType=$_GET['loan_type']??''; $reportStatus=$_GET['status']??''; $reportUnit=trim($_GET['unit']??''); $reportAsset=trim($_GET['asset']??'');
 $reportWhere=[]; $reportParams=[];
 foreach(['from'=>['l.start_date>=',$reportFrom],'to'=>['l.start_date<=',$reportTo]] as $part){if(preg_match('/^\d{4}-\d{2}-\d{2}$/D',$part[1])){$reportWhere[]=$part[0].'?';$reportParams[]=$part[1];}}
 if(in_array($reportType,['sementara','jangka_panjang'],true)){$reportWhere[]='l.loan_type=?';$reportParams[]=$reportType;}
 if(in_array($reportStatus,['menunggu','disetujui','ditolak','dipinjam','terlambat','dikembalikan'],true)){$reportWhere[]='l.status=?';$reportParams[]=$reportStatus;}
 if($reportUnit!==''){$reportWhere[]='u.unit LIKE ?';$reportParams[]='%'.$reportUnit.'%';}
 if($reportAsset!==''){$reportWhere[]='a.name LIKE ?';$reportParams[]='%'.$reportAsset.'%';}
 $st=$pdo->prepare('SELECT l.loan_no,u.name borrower,u.unit,a.name asset,l.loan_type,l.start_date,l.due_date,l.status FROM loans l JOIN users u ON u.id=l.user_id JOIN assets a ON a.id=l.asset_id'.($reportWhere?' WHERE '.implode(' AND ',$reportWhere):'').' ORDER BY l.created_at DESC');
 $st->execute($reportParams);$reportRows=$st->fetchAll();
 if(($_GET['export']??'')==='csv'){
  header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="laporan-peminjaman.csv"');
  $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,['Nomor','Peminjam','Unit','Barang','Jenis','Mulai','Jatuh tempo','Status']);
  foreach($reportRows as $row){fputcsv($out,array_map(static function($value){$value=(string)($value??'');return preg_match('/^[\x00-\x20]*[=+@\-\t\r]/',$value)?"'".$value:$value;},array_values($row)));}fclose($out);exit;
 }
}
if($_SERVER['REQUEST_METHOD']==='POST'){
 check_csrf(); $act=$_POST['action']??'';
 if($act==='change_password'){
  $current=$_POST['current_password']??''; $new=$_POST['new_password']??''; $confirm=$_POST['confirm_password']??'';
  if(!is_string($current)||!is_string($new)||!is_string($confirm)||strlen($new)<12||strlen($new)>72||$new!==$confirm){
   flash('Password baru harus 12–72 byte dan konfirmasinya harus sama.','danger');
  } else {
   $st=$pdo->prepare('SELECT password FROM users WHERE id=?'); $st->execute([user()['id']]); $old=$st->fetchColumn();
   if(!$old || !password_verify($current,$old)) flash('Password saat ini salah.','danger');
   else {
    $hash=password_hash($new,PASSWORD_DEFAULT);
    $st=$pdo->prepare('UPDATE users SET password=? WHERE id=? AND password=?'); $st->execute([$hash,user()['id'],$old]);
    if($st->rowCount()!==1) flash('Password sudah berubah. Silakan coba lagi.','danger');
    else { $_SESSION['password_version']=hash('sha256',$hash); session_regenerate_id(true); flash('Password berhasil diubah; sesi lain akan berakhir.'); }
   }
  }
  header('Location:index.php?page=profile');exit;
 }
 if($act==='request'){
   $aid=(int)($_POST['asset_id']??0); $submittedType=in_array($_POST['loan_type']??'', ['sementara','jangka_panjang'],true)?$_POST['loan_type']:'';
   $purpose=trim($_POST['purpose']??''); $start=$_POST['start_date']??''; $due=$_POST['due_date']??'';
   $validDate=static function($value): bool { $d=DateTimeImmutable::createFromFormat('!Y-m-d',$value); return $d && $d->format('Y-m-d')===$value; };
   if(!$aid || !$submittedType || !$purpose || !$validDate($start) || !$validDate($due) || $start<date('Y-m-d') || $due<$start){
    flash('Periksa barang, keperluan, dan tanggal peminjaman.','danger');
   } else {
    try {
     $pdo->beginTransaction();
     $st=$pdo->prepare("SELECT id FROM assets WHERE id=? AND availability='tersedia' AND condition_status='baik' AND loan_scope IN(?,'keduanya') FOR UPDATE"); $st->execute([$aid,$submittedType]);
     if(!$st->fetch()){ $pdo->rollBack(); flash('Barang tidak tersedia untuk jenis peminjaman tersebut.','danger'); }
     else {
      $temporary='TMP/'.bin2hex(random_bytes(16));
      $pdo->prepare('INSERT INTO loans(loan_no,user_id,asset_id,loan_type,purpose,start_date,due_date) VALUES(?,?,?,?,?,?,?)')->execute([$temporary,user()['id'],$aid,$submittedType,$purpose,$start,$due]);
      $id=(int)$pdo->lastInsertId(); $no='PJM/'.date('Y').'/'.str_pad((string)$id,4,'0',STR_PAD_LEFT);
      $pdo->prepare('UPDATE loans SET loan_no=? WHERE id=?')->execute([$no,$id]);
      $pdo->prepare("UPDATE assets SET availability='dipesan' WHERE id=?")->execute([$aid]);
      $pdo->prepare('INSERT INTO audit_logs(user_id,action,details) VALUES(?,?,?)')->execute([user()['id'],'request',$no]);
      $pdo->commit(); flash('Permohonan '.$no.' berhasil diajukan.');
     }
    } catch(Throwable $ex) { if($pdo->inTransaction()) $pdo->rollBack(); error_log($ex->getMessage()); flash('Permohonan gagal disimpan. Silakan coba lagi.','danger'); }
   }
   header('Location:index.php?page=my&type='.urlencode($submittedType?:'sementara'));exit;
  }
 if($act==='add_user' && can(['admin'])){
  $name=trim($_POST['name']??''); $username=trim($_POST['username']??''); $unit=trim($_POST['unit']??''); $role=$_POST['role']??''; $password=$_POST['password']??'';
  if(!$name || strlen($name)>100 || !preg_match('/^[A-Za-z0-9._-]{3,50}$/D',$username) || strlen($unit)>100 || !isset(role_labels()[$role]) || strlen($password)<12 || strlen($password)>72){
   flash('Periksa data pengguna. Username harus 3–50 karakter (huruf, angka, titik, garis bawah, atau tanda hubung) dan password 12–72 byte.','danger');
  } else {
   try {
    if(in_array($role,['guru','pegawai'],true)){
     $column=$pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch();
     if(!$column || strpos($column['Type'],"'".$role."'")===false) throw new RuntimeException('Migrasi role belum diterapkan.');
    }
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO users(name,username,password,role,unit) VALUES(?,?,?,?,?)')->execute([$name,$username,password_hash($password,PASSWORD_DEFAULT),$role,$unit]);
    $newId=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO audit_logs(user_id,action,details) VALUES(?,?,?)')->execute([user()['id'],'add_user','Pengguna #'.$newId]);
    $pdo->commit(); flash('Pengguna berhasil ditambahkan.');
   } catch(Throwable $ex) {
    if($pdo->inTransaction()) $pdo->rollBack(); error_log('Gagal menambahkan pengguna: '.$ex->getMessage());
    flash($ex instanceof PDOException && ($ex->errorInfo[1]??0)==1062?'Username sudah digunakan.':'Pengguna gagal ditambahkan. Periksa migrasi database dan log server.','danger');
   }
  }
  header('Location:index.php?page=users');exit;
 }
 if(in_array($act,['edit_user','delete_user'],true) && can(['admin'])){
  $id=(int)($_POST['id']??0);
  $name=trim($_POST['name']??''); $username=trim($_POST['username']??''); $unit=trim($_POST['unit']??'');
  $role=$_POST['role']??''; $password=$_POST['password']??''; $active=$_POST['active']??'';
  try {
   if(!$id) throw new DomainException('Pengguna tidak valid.');
   if($act==='edit_user' && (!$name || strlen($name)>100 || !preg_match('/^[A-Za-z0-9._-]{3,50}$/D',$username) || strlen($unit)>100 || (!isset(role_labels()[$role]) && $role!=='peminjam') || !in_array($active,['0','1'],true) || ($password!=='' && (strlen($password)<12 || strlen($password)>72))))
    throw new DomainException('Periksa data pengguna. Username harus 3–50 karakter dan password baru 12–72 byte.');
   if($act==='edit_user' && in_array($role,['guru','pegawai'],true)){
    $column=$pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch();
    if(!$column || strpos($column['Type'],"'".$role."'")===false) throw new DomainException('Migrasi role belum diterapkan. Lihat panduan database.');
   }
   $pdo->beginTransaction();
   // Kunci semua admin aktif dengan urutan konsisten sebelum memeriksa admin terakhir.
   $admins=$pdo->query("SELECT id FROM users WHERE role='admin' AND active=1 ORDER BY id FOR UPDATE")->fetchAll();
   $st=$pdo->prepare('SELECT id,role,active FROM users WHERE id=? FOR UPDATE'); $st->execute([$id]); $target=$st->fetch();
   if(!$target) throw new DomainException('Pengguna tidak ditemukan.');
   if($act==='edit_user' && $role==='peminjam' && $target['role']!=='peminjam') throw new DomainException('Role peminjam lama hanya dapat dipertahankan pada akun lama.');
   if($id===(int)user()['id'] && ($act==='delete_user' || $role!=='admin' || $active!=='1')) throw new DomainException('Anda tidak dapat menghapus, menonaktifkan, atau mengubah role akun sendiri.');
   if($target['role']==='admin' && $target['active'] && ($act==='delete_user' || $role!=='admin' || $active!=='1') && count($admins)<=1) throw new DomainException('Admin aktif terakhir tidak dapat dihapus, dinonaktifkan, atau diubah role-nya.');
   if($act==='delete_user'){
    $st=$pdo->prepare('SELECT COUNT(*) FROM loans WHERE user_id=? OR approved_by=?'); $st->execute([$id,$id]);
    if($st->fetchColumn()) throw new DomainException('Pengguna memiliki riwayat peminjaman atau persetujuan. Nonaktifkan akun untuk mempertahankan riwayat.');
    $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
   } else {
    $sql='UPDATE users SET name=?,username=?,role=?,unit=?,active=?'; $values=[$name,$username,$role,$unit,(int)$active];
    if($password!==''){ $sql.=',password=?'; $values[]=password_hash($password,PASSWORD_DEFAULT); }
    $sql.=' WHERE id=?'; $values[]=$id; $pdo->prepare($sql)->execute($values);
   }
   $pdo->prepare('INSERT INTO audit_logs(user_id,action,details) VALUES(?,?,?)')->execute([user()['id'],$act,'Pengguna #'.$id]);
   $pdo->commit(); flash($act==='delete_user'?'Pengguna berhasil dihapus.':'Pengguna berhasil diperbarui.');
  } catch(Throwable $ex) {
   if($pdo->inTransaction()) $pdo->rollBack();
   if($ex instanceof DomainException) $message=$ex->getMessage();
   elseif($ex instanceof PDOException && ($ex->errorInfo[1]??0)==1062) $message='Username sudah digunakan.';
   elseif($ex instanceof PDOException && ($ex->errorInfo[1]??0)==1451) $message='Pengguna memiliki riwayat transaksi dan tidak dapat dihapus.';
   else { error_log('Gagal mengelola pengguna: '.$ex->getMessage()); $message='Pengguna gagal diproses. Periksa log server.'; }
   flash($message,'danger');
  }
  header('Location:index.php?page=users');exit;
 }
 if($act==='maintain_asset' && $canManageAssets){
  $id=(int)($_POST['asset_id']??0); $condition=$_POST['asset_condition']??''; $note=trim($_POST['note']??'');
  try {
   if(!$id || !in_array($condition,['baik','rusak_ringan','rusak_berat','perawatan'],true) || !$note || strlen($note)>1000) throw new DomainException('Pilih kondisi dan isi catatan perawatan (maksimal 1000 byte).');
   $pdo->beginTransaction();
   $st=$pdo->prepare('SELECT id,availability FROM assets WHERE id=? FOR UPDATE');$st->execute([$id]);$asset=$st->fetch();
   if(!$asset) throw new DomainException('Aset tidak ditemukan.');
   if(!in_array($asset['availability'],['tersedia','perawatan'],true)) throw new DomainException('Aset sedang dipesan, dipinjam, atau nonaktif; kondisi tidak dapat diubah.');
   $pdo->prepare('UPDATE assets SET condition_status=?,availability=? WHERE id=?')->execute([$condition,$condition==='baik'?'tersedia':'perawatan',$id]);
   $pdo->prepare('INSERT INTO audit_logs(user_id,action,details) VALUES(?,?,?)')->execute([user()['id'],'asset_maintenance','Aset #'.$id.' | '.status_label($condition).' | '.$note]);
   $pdo->commit();flash('Kondisi dan catatan aset berhasil disimpan.');
  } catch(Throwable $ex) { if($pdo->inTransaction())$pdo->rollBack();if(!$ex instanceof DomainException)error_log($ex->getMessage());flash($ex instanceof DomainException?$ex->getMessage():'Perubahan gagal disimpan.','danger'); }
  header('Location:index.php?page=asset_history&id='.$id);exit;
 }
 if($act==='add_asset' && $canManageAssets){
  $code=trim($_POST['asset_code']??''); $name=trim($_POST['name']??''); $category=trim($_POST['category']??''); $location=trim($_POST['location']??'');
  $scope=$_POST['loan_scope']??'';
  if(!$code || !$name || !$category || !$location || strlen($code)>40 || strlen($name)>120 || strlen($category)>50 || strlen($location)>100 || !in_array($scope,['sementara','jangka_panjang','keduanya','tidak_dipinjamkan'],true)) { flash('Periksa kembali data aset.','danger'); }
  else { try { $pdo->prepare('INSERT INTO assets(asset_code,name,category,location,loan_scope) VALUES(?,?,?,?,?)')->execute([$code,$name,$category,$location,$scope]); flash('Aset berhasil ditambahkan.'); } catch(PDOException $e) { error_log($e->getMessage()); flash('Aset gagal ditambahkan. Pastikan kode aset unik.','danger'); } }
  header('Location:index.php?page=assets');exit;
 }
 if($act==='set_scope'&&$canManageAssets){
  $assetId=(int)($_POST['asset_id']??0);$scope=in_array($_POST['loan_scope']??'', ['sementara','jangka_panjang','keduanya','tidak_dipinjamkan'],true)?$_POST['loan_scope']:'';
  if($assetId&&$scope){$pdo->prepare("UPDATE assets SET loan_scope=? WHERE id=?")->execute([$scope,$assetId]);flash('Jenis peminjaman aset berhasil diperbarui.');}
  else{flash('Jenis peminjaman tidak valid.','danger');}
  header('Location:index.php?page=assets');exit;
 }
 if((in_array($act,['approve','reject'],true)&&$canApprove)||(in_array($act,['checkout','return'],true)&&$canHandover)){
  $id=(int)$_POST['id'];$pdo->beginTransaction();$st=$pdo->prepare('SELECT * FROM loans WHERE id=? FOR UPDATE');$st->execute([$id]);$l=$st->fetch();
  $changed=false;
  if($l){
   if($act==='approve'&&$l['status']==='menunggu'){$changed=true;$pdo->prepare("UPDATE loans SET status='disetujui',approved_by=?,approver_note=? WHERE id=?")->execute([user()['id'],'Disetujui melalui sistem',$id]);}
   if($act==='reject'&&$l['status']==='menunggu'){$changed=true;$pdo->prepare("UPDATE loans SET status='ditolak',approved_by=? WHERE id=?")->execute([user()['id'],$id]);$pdo->prepare("UPDATE assets SET availability='tersedia' WHERE id=?")->execute([$l['asset_id']]);}
   if($act==='checkout'&&$l['status']==='disetujui'&&trim($_POST['condition']??'')!==''){$changed=true;$pdo->prepare("UPDATE loans SET status='dipinjam',checkout_at=NOW(),checkout_condition=? WHERE id=?")->execute([trim($_POST['condition']),$id]);$pdo->prepare("UPDATE assets SET availability='dipinjam' WHERE id=?")->execute([$l['asset_id']]);}
   if($act==='return'&&in_array($l['status'],['dipinjam','terlambat'])&&trim($_POST['condition']??'')!==''&&in_array($_POST['asset_condition']??'', ['baik','rusak_ringan','rusak_berat','perawatan'],true)){$changed=true;$assetCondition=$_POST['asset_condition'];$pdo->prepare("UPDATE loans SET status='dikembalikan',returned_at=NOW(),return_condition=? WHERE id=?")->execute([trim($_POST['condition']),$id]);$pdo->prepare('UPDATE assets SET availability=?,condition_status=? WHERE id=?')->execute([$assetCondition==='baik'?'tersedia':'perawatan',$assetCondition,$l['asset_id']]);$pdo->prepare('INSERT INTO audit_logs(user_id,action,details) VALUES(?,?,?)')->execute([user()['id'],'asset_maintenance','Aset #'.$l['asset_id'].' | '.status_label($assetCondition).' | Pengembalian '.$l['loan_no'].': '.trim($_POST['condition'])]);}
   if($changed) $pdo->prepare('INSERT INTO audit_logs(user_id,action,details) VALUES(?,?,?)')->execute([user()['id'],$act,'Peminjaman #'.$id]);
  }$pdo->commit();flash($changed?'Status transaksi berhasil diperbarui.':'Status tidak berubah atau kondisi barang belum diisi.',$changed?'success':'danger');$back=in_array($_POST['back']??'', ['approval','handover'], true)?$_POST['back']:'approval';$backType=in_array($_POST['loan_type']??'', ['sementara','jangka_panjang'],true)?$_POST['loan_type']:'sementara';header('Location:index.php?page='.$back.'&type='.urlencode($backType));exit;
 }
 http_response_code(403); exit('Aksi tidak diizinkan.');
}
$pdo->exec("UPDATE loans SET status='terlambat' WHERE status='dipinjam' AND due_date<CURDATE()");
$flash=$_SESSION['flash']??null;unset($_SESSION['flash']);
$pendingCounts=['sementara'=>0,'jangka_panjang'=>0];foreach($pdo->query("SELECT loan_type,COUNT(*) total FROM loans WHERE status='menunggu' GROUP BY loan_type") as $r)$pendingCounts[$r['loan_type']]=(int)$r['total'];
$mineCounts=['sementara'=>0,'jangka_panjang'=>0];$mineSt=$pdo->prepare("SELECT loan_type,COUNT(*) total FROM loans WHERE user_id=? AND status IN('menunggu','disetujui','dipinjam','terlambat') GROUP BY loan_type");$mineSt->execute([user()['id']]);foreach($mineSt as $r)$mineCounts[$r['loan_type']]=(int)$r['total'];
$pending=array_sum($pendingCounts);$mine=array_sum($mineCounts);
$titles=['dashboard'=>['LAYANAN SARANA & PRASARANA','Dashboard'],'catalog'=>['DAFTAR ASET','Katalog '.$loanLabel],'request'=>['FORMULIR ONLINE','Ajukan Peminjaman '.$loanLabel],'my'=>['TRANSAKSI','Peminjaman '.$loanLabel.' Saya'],'approval'=>['VERIFIKASI PETUGAS','Persetujuan '.$loanLabel],'handover'=>['PROSES BARANG','Serah Terima '.$loanLabel],'assets'=>['INVENTARIS','Data Aset'],'reports'=>['REKAPITULASI','Laporan'],'users'=>['ADMINISTRASI','Pengguna'],'profile'=>['AKUN','Ganti Password'],'asset_history'=>['INVENTARIS','Riwayat Aset'],'notifications'=>['INFORMASI','Pengingat']];$title=$titles[$page]??['LAYANAN','Dashboard'];
$initials='';foreach(explode(' ',user()['name']) as $word)$initials.=strtoupper(substr($word,0,1));$initials=substr($initials,0,2);
$managePages = ['approval','handover','assets','reports','users','asset_history'];
$keyword = $page==='catalog' && is_string($_GET['q']??null) ? trim($_GET['q']) : '';
$searchSuffix = $keyword!=='' ? '&amp;q='.rawurlencode($keyword) : '';
$chooseType = in_array($page,['my','approval','handover','catalog','request'],true);
?>
<!doctype html>
<html lang="id"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=e($title[1])?> · <?=e($config['app_name'])?></title>
<link rel="stylesheet" href="assets/style.css?v=20261013-warm2">
<link rel="stylesheet" href="assets/premium.css?v=20261129-user-modal">
<link rel="stylesheet" href="assets/dashboard.css?v=20261219-blue1">
</head><body>
<nav class="rail" aria-label="Navigasi utama">
  <button type="button" id="railButton" aria-expanded="false" aria-label="Perluas menu"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M3 6h18M3 12h18M3 18h18"/></svg><span>Tutup menu</span></button>
  <a href="?page=dashboard&amp;type=<?=$loanType?>" title="Beranda" aria-label="Beranda" class="<?=$page==='dashboard'?'current':''?>"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z"/></svg><span>Beranda</span></a>
  <a href="?page=catalog&amp;type=<?=$loanType?>" title="Katalog barang" aria-label="Katalog barang" class="<?=$page==='catalog'?'current':''?>"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M3 7l9-5 9 5v10l-9 5-9-5zM3 7l9 5 9-5M12 12v10"/></svg><span>Katalog barang</span></a>
  <a href="?page=request&amp;type=<?=$loanType?>" title="Ajukan pinjaman" aria-label="Ajukan pinjaman" class="<?=$page==='request'?'current':''?>"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M4 12h16M12 4v16"/></svg><span>Ajukan pinjaman</span></a>
  <a href="?page=my&amp;type=<?=$loanType?>" title="Peminjaman saya" aria-label="Peminjaman saya" class="<?=$page==='my'?'current':''?>"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M3 7h18l-4-4M21 17H3l4 4"/></svg><span>Peminjaman saya</span></a>
  <?php if($canApprove):?>
  <a href="?page=approval&amp;type=<?=$loanType?>" title="Persetujuan" aria-label="Persetujuan" class="<?=$page==='approval'?'current':''?>"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M4 12l5 5L20 6"/></svg><span>Persetujuan</span></a>
  <?php endif?>
  <?php if($canHandover):?>
  <a href="?page=handover&amp;type=<?=$loanType?>" title="Serah terima" aria-label="Serah terima" class="<?=$page==='handover'?'current':''?>"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M4 5h16v16H4zM8 2v6M16 2v6M4 11h16"/></svg><span>Serah terima</span></a>
  <?php endif?>
  <?php if($isStaff):?>
  <a href="?page=assets&amp;type=<?=$loanType?>" title="Data aset" aria-label="Data aset" class="<?=$page==='assets'?'current':''?>"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M3 5h18v14H3zM7 10h10M7 14h5"/></svg><span>Data aset</span></a>
  <?php endif?>
  <?php if($isStaff):?>
  <a href="?page=reports&amp;type=<?=$loanType?>" title="Laporan" aria-label="Laporan" class="<?=$page==='reports'?'current':''?>"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M4 20V9M11 20V4M18 20v-7"/></svg><span>Laporan</span></a>
  <?php endif?>
  <?php if(can(['admin'])):?>
  <a href="?page=users&amp;type=<?=$loanType?>" title="Pengguna" aria-label="Pengguna" class="<?=$page==='users'?'current':''?>"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M5 21v-3a7 5 0 0 1 14 0v3M8 7a4 4 0 1 0 8 0 4 4 0 1 0-8 0"/></svg><span>Pengguna</span></a>
  <?php endif?>
</nav>
<header class="mast">
  <div class="bar">
    <a class="school" href="?page=dashboard&amp;type=<?=$loanType?>">
      <img src="assets/logo-smti-padang.png" alt="" width="42" height="42">
      <span><b>Peminjaman Barang</b><small>SMK SMTI Padang</small></span>
    </a>
    <a href="?page=notifications&amp;type=<?=$loanType?>" class="bell" aria-label="Pengingat"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M3 7h18l-4-4M21 17H3l4 4"/></svg></a>
    <details class="fly account"><summary aria-label="Profil"><?=e($initials)?></summary>
      <div><strong><?=e(user()['name'])?></strong><small><?=e(role_label(user()['role']))?> · <?=e(user()['unit'])?></small>
      <a href="?page=profile">Ganti kata sandi</a><a href="logout.php">Keluar</a></div>
    </details>
  </div>
</header>
<nav class="dock" aria-label="Menu HP">
  <a class="<?=$page==='dashboard'?'current':''?>" href="?page=dashboard&amp;type=<?=$loanType?>"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z"/></svg> Beranda</a>
  <a class="<?=$page==='catalog'?'current':''?>" href="?page=catalog&amp;type=<?=$loanType?>"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M3 7l9-5 9 5v10l-9 5-9-5zM3 7l9 5 9-5M12 12v10"/></svg> Katalog</a>
  <a class="<?=$page==='my'?'current':''?>" href="?page=my&amp;type=<?=$loanType?>"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M4 12l5 5L20 6"/></svg> Pinjaman</a>
  <details class="fly"><summary class="<?=in_array($page,$managePages,true)?'current':''?>"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z"/></svg> Menu</summary><div>
    <a href="?page=request&amp;type=<?=$loanType?>">Ajukan pinjaman</a>
    <a href="?page=notifications">Pengingat</a>
    <?php if($canApprove):?><a href="?page=approval&amp;type=<?=$loanType?>">Persetujuan (<?=$pending?>)</a><?php endif?>
    <?php if($canHandover):?><a href="?page=handover&amp;type=<?=$loanType?>">Serah terima</a><?php endif?>
    <?php if($isStaff):?><a href="?page=assets">Data aset</a><a href="?page=reports">Laporan</a><?php endif?>
    <?php if(can(['admin'])):?><a href="?page=users">Pengguna</a><?php endif?>
    <a href="?page=profile">Ganti kata sandi</a><a href="logout.php">Keluar</a>
  </div></details>
</nav>
<main class="paper">
<?php if($flash):?><div class="alert <?=e($flash[1])?>"><?=e($flash[0])?></div><?php endif?>
<?php if($chooseType):?>
<nav class="period" aria-label="Jenis peminjaman">
  <a class="<?=$loanType==='sementara'?'current':''?>" href="?page=<?=e($page)?>&amp;type=sementara<?=$searchSuffix?>">Sementara</a>
  <a class="<?=$loanType==='jangka_panjang'?'current':''?>" href="?page=<?=e($page)?>&amp;type=jangka_panjang<?=$searchSuffix?>">Jangka panjang</a>
</nav>
<?php endif?>
<?php if($page==='dashboard'):
$months = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$days = ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];

$assetsSummary = $pdo->query("SELECT COUNT(*) AS total,
    COUNT(CASE WHEN availability='tersedia' AND condition_status='baik'
        AND loan_scope IN ('sementara','jangka_panjang','keduanya') THEN 1 END) AS ready_count,
    COUNT(CASE WHEN condition_status IN ('rusak_ringan','rusak_berat','perawatan') THEN 1 END) AS maintenance_count
    FROM assets")->fetch();
$loanSummary = $pdo->query("SELECT COUNT(*) AS borrowed_count,
    COUNT(CASE WHEN status='terlambat' THEN 1 END) AS late_count
    FROM loans WHERE status IN ('dipinjam','terlambat')")->fetch();
$loanSource = " FROM loans l JOIN assets a ON a.id=l.asset_id JOIN users u ON u.id=l.user_id";
$visibility = $isStaff ? '' : ' AND l.user_id='.(int)user()['id'];
$now = new DateTimeImmutable('today',new DateTimeZone('Asia/Jakarta'));
$monday = $now->modify('monday this week');
$dates = [];
for($i=0;$i<7;$i++) $dates[]=$monday->modify("+$i days")->format('Y-m-d');
$selected = in_array($_GET['day']??null,$dates,true) ? $_GET['day'] : null;
$weekdays = ['Sen','Sel','Rab','Kam','Jum','Sab','Min'];
$dueFilter = " WHERE l.status IN ('dipinjam','terlambat')".$visibility;
$weekQuery = $pdo->prepare("SELECT DATE(l.due_date) AS due_day,COUNT(*) AS qty FROM loans l".
    $dueFilter." AND l.due_date>=? AND l.due_date<? GROUP BY DATE(l.due_date)");
$weekQuery->execute([$dates[0],$monday->modify('+7 days')->format('Y-m-d')]);
$counts = $weekQuery->fetchAll(PDO::FETCH_KEY_PAIR);
$schedule = $pdo->prepare("SELECT a.name,u.name borrower,u.unit,l.due_date,DATEDIFF(l.due_date,CURDATE()) AS days_left".
    $loanSource.$dueFilter.($selected?" AND DATE(l.due_date)=?":"").
    " ORDER BY l.due_date,l.id".($selected?"":" LIMIT 6"));
$schedule->execute($selected?[$selected]:[]);
$dueSoon = $schedule->fetchAll();
$requests = $pdo->query("SELECT a.name,u.name borrower,l.status,l.loan_type".$loanSource.
    ($canApprove?" WHERE l.status='menunggu'":" WHERE l.user_id=".(int)user()['id']).
    " ORDER BY l.created_at DESC,l.id DESC LIMIT 4")->fetchAll();
?>
<section class="discover">
  <div><h1>Mau pinjam apa?</h1>
    <p>Cari barang sekolah yang tersedia untuk kegiatan Anda.</p>
    <form method="get">
      <input type="hidden" name="page" value="catalog">
      <input type="hidden" name="type" value="<?=$loanType?>">
      <label><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M18 18l4 4M17 10a7 7 0 1 1-14 0 7 7 0 1 1 14 0"/></svg><input type="search" name="q" maxlength="120" aria-label="Cari barang" placeholder="Cari nama atau kode barang"></label>
      <button class="primary" type="submit">Buka katalog</button>
    </form>
  </div>
  <img src="assets/loan-art.svg" class="loan-art" alt="">
</section>
<dl class="inventory">
  <div><dt>Total aset</dt><dd><?=(int)$assetsSummary['total']?></dd></div>
  <div><dt>Tersedia</dt><dd><?=(int)$assetsSummary['ready_count']?></dd></div>
  <div><dt>Dipinjam</dt><dd><?=(int)$loanSummary['borrowed_count']?></dd></div>
  <div><dt>Terlambat</dt><dd><?=(int)$loanSummary['late_count']?></dd></div>
</dl>
<?php if($assetsSummary['maintenance_count']):?><p class="muted"><?=(int)$assetsSummary['maintenance_count']?> aset rusak atau dalam perawatan.</p><?php endif?>
<div class="agenda">
  <section>
    <details class="calendar" <?=$selected?'open':''?>><summary>Filter tanggal pengembalian</summary>
    <nav class="week" aria-label="Jadwal minggu ini">
      <?php foreach($dates as $i=>$day):?>
        <a href="?page=dashboard&amp;type=<?=$loanType?>&amp;day=<?=$day?>" class="<?=($selected??$now->format('Y-m-d'))===$day?'chosen':''?>"
           aria-label="<?=$weekdays[$i]?>, <?=$day?>, <?=(int)($counts[$day]??0)?> pengembalian">
          <?=$weekdays[$i]?><b><?=(int)substr($day,8)?></b><?php if(isset($counts[$day])):?><i></i><?php endif?>
        </a>
      <?php endforeach?>
    </nav></details>
    <div class="day-title"><h2>Jadwal pengembalian</h2>
    <?php if($selected):?><a href="?page=dashboard&amp;type=<?=$loanType?>">Semua tanggal</a><?php endif?></div>
    <?php if(!$dueSoon):?><p class="muted">Tidak ada jadwal pengembalian<?=$selected?' pada tanggal ini':''?>.</p><?php endif?>
    <?php foreach($dueSoon as $r):
      $stamp=strtotime($r['due_date']);
      $left=(int)$r['days_left'];
      $when=$left<0?'Terlambat':($left===0?'Hari ini':($left===1?'Besok':$left.' hari lagi'));
    ?>
      <div class="ledger">
        <time datetime="<?=e($r['due_date'])?>"><?=date('d',$stamp)?><small><?=strtoupper(substr($months[date('n',$stamp)],0,3))?></small></time>
        <div><strong><?=e($r['name'])?></strong><small><?=e($r['borrower'])?><?php if($r['unit']):?> · <?=e($r['unit'])?><?php endif?></small></div>
        <span class="pill <?=$left<0?'terlambat':($left===0?'menunggu':'disetujui')?>"><?=e($when)?></span>
      </div>
    <?php endforeach?>
    <a class="tail" href="?page=notifications">Lihat pengingat →</a>
  </section>
  <section>
    <h2><?=$canApprove?'Perlu persetujuan':'Permohonan saya'?></h2>
    <?php if(!$requests):?><p class="muted"><?=$canApprove?'Tidak ada permohonan yang menunggu persetujuan.':'Belum ada permohonan.'?></p><?php endif?>
    <?php foreach($requests as $r):?>
      <a class="ledger" href="?page=<?=$canApprove?'approval':'my'?>&amp;type=<?=e($r['loan_type'])?>">
        <div><strong><?=e($r['name'])?></strong><small><?=e($r['borrower'])?> · <?=$r['loan_type']==='sementara'?'Sementara':'Jangka panjang'?></small></div>
        <span class="pill <?=e($r['status'])?>"><?=e(status_label($r['status']))?></span>
      </a>
    <?php endforeach?>
    <details class="fly start"><summary class="primary">＋ Ajukan pinjaman</summary>
    <div><a href="?page=request&amp;type=sementara">Sementara</a><a href="?page=request&amp;type=jangka_panjang">Jangka panjang</a></div>
  </details>
  </section>
</div>
<?php elseif($page==='catalog'): $st=$pdo->prepare("SELECT * FROM assets WHERE loan_scope IN(?,'keduanya') ORDER BY name,asset_code");$st->execute([$loanType]);$q=$st;?><div class="section-tools"><h1>Katalog barang</h1><a class="primary" href="?page=request&amp;type=<?=$loanType?>">＋ Ajukan pinjaman</a></div>
<div class="filters">
  <label class="searchbox"><input type="search" value="<?=e($keyword)?>" aria-label="Cari barang" placeholder="Cari nama, kode, atau kategori" oninput="filterRows(this.value)"></label>
  <button type="button" class="filter" id="readyOnly" aria-pressed="false">Hanya yang tersedia</button>
</div>
<svg class="art-defs" width="0" height="0" aria-hidden="true">
  <symbol id="laptop" viewBox="0 0 160 100"><rect x="21" y="6" width="118" height="80" rx="6" fill="#192e62"/><rect x="27" y="12" width="106" height="68" fill="#93bbff"/><path d="M27 80L78 29L111 65L133 43V80Z" fill="#436ae0"/><path d="M21 85H139L155 94H5Z" fill="#4562ac"/></symbol>
  <symbol id="camera" viewBox="0 0 160 100"><rect x="14" y="25" width="132" height="68" rx="10" fill="#334d92"/><rect x="40" y="13" width="53" height="20" rx="5" fill="#334d92"/><circle cx="89" cy="59" r="30" fill="#a9c8ff"/><circle cx="89" cy="59" r="22" fill="#162957"/><circle cx="98" cy="52" r="7" fill="white"/></symbol>
  <symbol id="projector" viewBox="0 0 160 100"><rect x="4" y="24" width="152" height="60" rx="13" fill="white" stroke="#334d92" stroke-width="6"/><path d="M22 42v24m10-24v24m10-24v24m10-24v24" stroke="#7797dc" stroke-width="5"/><circle cx="107" cy="54" r="34" fill="#192d62"/><circle cx="107" cy="54" r="24" fill="#6084ef"/><circle cx="107" cy="54" r="16" fill="#132957"/><circle cx="114" cy="47" r="6" fill="white"/></symbol>
  <symbol id="box" viewBox="0 0 160 100"><path d="M32 26L80 3L128 26L80 50Z" fill="#7eaaff"/><path d="M32 26L80 50V97L32 73Z" fill="#4164c1"/><path d="M80 50L128 26V73L80 97Z" fill="#213d88"/><path d="M44 50L63 60" stroke="white" stroke-width="6"/></symbol>
</svg>
<div id="filterable">
<?php foreach($q as $a):
  $ready=$a['availability']==='tersedia' && $a['condition_status']==='baik';
?>
  <article class="asset-line" data-available="<?=$ready?'yes':'no'?>">
    <?php $itemText=$a['name'].' '.$a['category'];
      $art=preg_match('/proyektor|projector/i',$itemText)?'projector':
        (preg_match('/laptop|notebook/i',$itemText)?'laptop':(preg_match('/kamera|camera/i',$itemText)?'camera':'box')); ?>
    <div class="asset-art"><svg aria-hidden="true" viewBox="0 0 160 100"><use href="#<?=$art?>"></use></svg></div>
    <code><?=e($a['asset_code'])?></code>
    <div><h3><?=e($a['name'])?></h3><small><?=e($a['category'])?> · <?=e(status_label($a['condition_status']))?></small></div>
    <span class="pill <?=$ready?'tersedia':'dipinjam'?>"><?=$ready?'Tersedia':($a['availability']==='tersedia'?'Tidak tersedia':e(status_label($a['availability'])))?></span>
    <?php if($ready):?><a href="?page=request&amp;type=<?=$loanType?>&amp;asset=<?=(int)$a['id']?>">Pinjam →</a><?php else:?><span class="muted">—</span><?php endif?>
  </article>
<?php endforeach?>
</div>
<p id="noMatches" role="status" hidden>Tidak ada barang yang cocok.</p>
<?php elseif($page==='request'): $st=$pdo->prepare("SELECT * FROM assets WHERE availability='tersedia' AND condition_status='baik' AND loan_scope IN(?,'keduanya') ORDER BY name");$st->execute([$loanType]);$assets=$st->fetchAll();?><div class="form-layout"><form method="post" class="panel loan-form"><input type="hidden" name="csrf" value="<?=csrf()?>"><input type="hidden" name="action" value="request"><input type="hidden" name="loan_type" value="<?=e($loanType)?>"><div class="panel-head"><div><h2>Ajukan Peminjaman <?=e($loanLabel)?></h2><p><?=$loanType==='sementara'?'Untuk kegiatan dalam hitungan jam atau beberapa hari.':'Untuk penugasan aset kepada pegawai atau unit kerja.'?></p></div><span class="step-badge"><?=e($loanLabel)?></span></div><div class="form-grid"><label class="full">Pilih barang<select name="asset_id" required><option value="">Pilih barang <?=strtolower(e($loanLabel))?> yang tersedia</option><?php foreach($assets as $a):?><option value="<?=$a['id']?>" <?=((int)($_GET['asset']??0)===$a['id'])?'selected':''?>><?=e($a['asset_code'].' — '.$a['name'])?></option><?php endforeach?></select></label><label>Tanggal mulai<input type="date" name="start_date" min="<?=date('Y-m-d')?>" required></label><label>Tanggal kembali<input type="date" name="due_date" min="<?=date('Y-m-d')?>" required></label><label class="full">Keperluan<textarea name="purpose" rows="4" placeholder="Jelaskan kegiatan dan penggunaan barang" required></textarea></label><label class="full check"><input type="checkbox" required><span>Saya bertanggung jawab atas barang dan akan mengembalikannya dalam kondisi lengkap.</span></label></div><div class="form-actions"><a class="secondary" href="?page=catalog&type=<?=e($loanType)?>">Batal</a><button class="primary">Kirim Permohonan →</button></div></form><aside class="panel guide"><h3>Alur peminjaman <?=strtolower(e($loanLabel))?></h3><ol><li class="done"><b>1</b><div><strong>Ajukan permohonan</strong><span>Pilih barang, jadwal, dan keperluan.</span></div></li><li><b>2</b><div><strong>Verifikasi & persetujuan</strong><span>Petugas memeriksa barang dan jadwal.</span></div></li><li><b>3</b><div><strong>Serah terima</strong><span>Periksa kondisi dan kelengkapan barang.</span></div></li><li><b>4</b><div><strong>Pengembalian</strong><span>Petugas mencatat kondisi akhir.</span></div></li></ol><div class="info-box"><strong>Catatan</strong><p><?=$loanType==='sementara'?'Pastikan barang dikembalikan sesuai jadwal kegiatan.':'Peminjaman jangka panjang memerlukan penanggung jawab yang jelas dan berita acara serah terima.'?></p></div></aside></div>
<?php elseif($page==='my'): $st=$pdo->prepare("SELECT l.*,a.name,a.asset_code,u.name borrower FROM loans l JOIN assets a ON a.id=l.asset_id JOIN users u ON u.id=l.user_id WHERE l.user_id=? AND l.loan_type=? ORDER BY l.created_at DESC");$st->execute([user()['id'],$loanType]);$q=$st;?><div class="section-tools"><div><h2>Peminjaman <?=e($loanLabel)?> Saya</h2><p>Pantau status permohonan dan jadwal pengembalian.</p></div></div><div class="tabs"><button class="active" type="button" data-loan-filter="all">Semua</button><button type="button" data-loan-filter="menunggu">Menunggu</button><button type="button" data-loan-filter="history">Riwayat</button></div><section class="panel table-panel"><?php include __DIR__.'/includes/loan_table.php';?></section>
<?php elseif($page==='approval'&&$isStaff): $st=$pdo->prepare("SELECT l.*,a.name,a.asset_code,u.name borrower FROM loans l JOIN assets a ON a.id=l.asset_id JOIN users u ON u.id=l.user_id WHERE l.loan_type=? AND l.status IN('menunggu','disetujui','ditolak') ORDER BY FIELD(l.status,'menunggu','disetujui','ditolak'),l.created_at DESC");$st->execute([$loanType]);$q=$st;?><div class="section-tools"><div><h2>Persetujuan Peminjaman <?=e($loanLabel)?></h2><p>Periksa ketersediaan, jadwal, dan keperluan sebelum menyetujui.</p></div></div><section class="panel table-panel"><?php include __DIR__.'/includes/loan_table.php';?></section>
<?php elseif($page==='handover'&&$isStaff): $st=$pdo->prepare("SELECT l.*,a.name,a.asset_code,u.name borrower FROM loans l JOIN assets a ON a.id=l.asset_id JOIN users u ON u.id=l.user_id WHERE l.loan_type=? AND l.status IN('disetujui','dipinjam','terlambat') ORDER BY FIELD(l.status,'disetujui','terlambat','dipinjam'),l.due_date");$st->execute([$loanType]);$q=$st;?><div class="section-tools"><div><h2>Serah Terima <?=e($loanLabel)?></h2><p>Proses penyerahan dan penerimaan kembali barang.</p></div></div><div class="handover-list"><article class="panel"><div class="panel-head"><div><h3>Siap diproses</h3><p>Barang <?=strtolower(e($loanLabel))?> yang menunggu serah terima atau pengembalian</p></div></div><?php include __DIR__.'/includes/loan_table.php';?></article></div>
<?php elseif($page==='assets'&&$isStaff): $q=$pdo->query('SELECT * FROM assets ORDER BY name,asset_code');$all=(int)$pdo->query('SELECT COUNT(*) FROM assets')->fetchColumn();$good=(int)$pdo->query("SELECT COUNT(*) FROM assets WHERE condition_status='baik'")->fetchColumn();$maint=(int)$pdo->query("SELECT COUNT(*) FROM assets WHERE condition_status='perawatan'")->fetchColumn();$broken=$all-$good-$maint;?><div class="section-tools"><div><h2>Data Aset</h2><p>Daftar unit barang yang dapat dipinjamkan.</p></div><?php if($canManageAssets):?><details><summary class="primary">＋ Tambah Aset</summary><form method="post" class="panel loan-form"><input type="hidden" name="csrf" value="<?=csrf()?>"><input type="hidden" name="action" value="add_asset"><label>Kode aset<input name="asset_code" maxlength="40" required></label><label>Nama barang<input name="name" maxlength="120" required></label><label>Kategori<input name="category" maxlength="50" required></label><label>Lokasi<input name="location" maxlength="100" required></label><label>Jenis peminjaman<select name="loan_scope"><option value="sementara">Sementara</option><option value="jangka_panjang">Jangka panjang</option><option value="keduanya">Keduanya</option><option value="tidak_dipinjamkan">Tidak dipinjamkan</option></select></label><button class="primary">Simpan aset</button></form></details><?php endif?></div><div class="stats compact"><article><div class="stat-icon blue">▦</div><div><span>Seluruh unit</span><strong><?=$all?></strong></div></article><article><div class="stat-icon green">✓</div><div><span>Kondisi baik</span><strong><?=$good?></strong></div></article><article><div class="stat-icon orange">⌁</div><div><span>Perawatan</span><strong><?=$maint?></strong></div></article><article><div class="stat-icon red">!</div><div><span>Rusak</span><strong><?=$broken?></strong></div></article></div><section class="panel table-panel"><div class="table-wrap"><table><thead><tr><th>Kode Aset</th><th>Nama Barang</th><th>Nomor Seri</th><th>Lokasi</th><th>Jenis Peminjaman</th><th>Kondisi</th><th>Status</th></tr></thead><tbody><?php foreach($q as $a):?><tr><td><a href="?page=asset_history&amp;id=<?=(int)$a['id']?>"><?=e($a['asset_code'])?></a></td><td><strong><?=e($a['name'])?></strong><small><?=e($a['category'])?></small></td><td><?=e($a['serial_number'])?></td><td><?=e($a['location'])?></td><td><?php if($canManageAssets):?><form method="post" class="scope-form"><input type="hidden" name="csrf" value="<?=csrf()?>"><input type="hidden" name="action" value="set_scope"><input type="hidden" name="asset_id" value="<?=$a['id']?>"><select name="loan_scope" aria-label="Jenis peminjaman <?=e($a['name'])?>"><?php foreach(['sementara'=>'Sementara','jangka_panjang'=>'Jangka Panjang','keduanya'=>'Keduanya','tidak_dipinjamkan'=>'Tidak Dipinjamkan'] as $sv=>$sl):?><option value="<?=$sv?>" <?=$a['loan_scope']===$sv?'selected':''?>><?=$sl?></option><?php endforeach?></select><button class="secondary">Simpan</button></form><?php else:?><?=e(status_label($a['loan_scope']))?><?php endif?></td><td><span class="pill <?=e($a['condition_status'])?>"><?=e(status_label($a['condition_status']))?></span></td><td><span class="pill <?=e($a['availability'])?>"><?=e(status_label($a['availability']))?></span></td></tr><?php endforeach?></tbody></table></div></section>
<?php elseif($page==='notifications'):
 $sql="SELECT l.loan_no,l.status,l.due_date,l.user_id,a.name AS asset_name FROM loans l JOIN assets a ON a.id=l.asset_id WHERE ((l.status IN ('dipinjam','terlambat') AND l.due_date<=DATE_ADD(CURDATE(),INTERVAL 3 DAY)) OR l.status IN ('disetujui','ditolak')".($isStaff?" OR l.status='menunggu'":'').")".($isStaff?'':' AND l.user_id=?')." ORDER BY l.created_at DESC LIMIT 100";
 $st=$pdo->prepare($sql);$st->execute($isStaff?[]:[user()['id']]);$reminders=$st->fetchAll();?>
<div class="section-tools"><div><h2>Pengingat</h2><p>Jatuh tempo dalam tiga hari, keterlambatan, dan status transaksi.</p></div></div><section class="panel"><div class="request-list"><?php if(!$reminders):?><p class="muted">Belum ada pengingat.</p><?php endif?><?php foreach($reminders as $reminder):?><div class="request-row"><div class="grow"><strong><?=e($reminder['asset_name'])?> · <?=e($reminder['loan_no'])?></strong><span><?=in_array($reminder['status'],['dipinjam','terlambat'],true)?'Jatuh tempo '.e($reminder['due_date']):'Status permohonan: '.e(status_label($reminder['status']))?></span></div><span class="pill <?=e($reminder['status'])?>"><?=e(status_label($reminder['status']))?></span></div><?php endforeach?></div></section>
<?php elseif($page==='asset_history'&&$isStaff):
 $assetId=(int)($_GET['id']??0);$st=$pdo->prepare('SELECT * FROM assets WHERE id=?');$st->execute([$assetId]);$asset=$st->fetch();
 if($asset):$st=$pdo->prepare('SELECT l.*,u.name borrower FROM loans l JOIN users u ON u.id=l.user_id WHERE l.asset_id=? ORDER BY l.created_at DESC');$st->execute([$assetId]);$assetLoans=$st->fetchAll();$st=$pdo->prepare("SELECT a.*,u.name actor FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id WHERE a.action='asset_maintenance' AND a.details LIKE ? ORDER BY a.created_at DESC");$st->execute(['Aset #'.$assetId.' | %']);$maintenance=$st->fetchAll();?>
<div class="section-tools"><div><h2><?=e($asset['name'])?></h2><p><?=e($asset['asset_code'])?> · <?=e(status_label($asset['condition_status']))?> · <?=e(status_label($asset['availability']))?></p></div><a class="secondary" href="?page=assets">Kembali ke aset</a></div>
<?php if($canManageAssets):?><form method="post" class="panel loan-form"><h3>Catat kondisi / perawatan</h3><input type="hidden" name="csrf" value="<?=csrf()?>"><input type="hidden" name="action" value="maintain_asset"><input type="hidden" name="asset_id" value="<?=$assetId?>"><div class="form-grid"><label>Kondisi<select name="asset_condition" required><option value="">Pilih kondisi</option><option value="baik">Baik / siap digunakan</option><option value="rusak_ringan">Rusak ringan</option><option value="rusak_berat">Rusak berat</option><option value="perawatan">Perawatan</option></select></label><label>Catatan<input name="note" maxlength="1000" required></label></div><div class="form-actions"><button class="primary">Simpan kondisi</button></div></form><?php endif?>
<section class="panel table-panel"><div class="panel-head"><h3>Riwayat peminjaman</h3></div><div class="table-wrap"><table><thead><tr><th>Nomor</th><th>Peminjam</th><th>Jadwal</th><th>Status</th><th>Kondisi serah / kembali</th></tr></thead><tbody><?php foreach($assetLoans as $loan):?><tr><td><?=e($loan['loan_no'])?></td><td><?=e($loan['borrower'])?></td><td><?=e($loan['start_date'])?> – <?=e($loan['due_date'])?></td><td><?=e(status_label($loan['status']))?></td><td><?=e($loan['checkout_condition']??'-')?> / <?=e($loan['return_condition']??'-')?></td></tr><?php endforeach?></tbody></table></div></section>
<section class="panel table-panel"><div class="panel-head"><h3>Catatan perawatan</h3></div><?php foreach($maintenance as $event):?><p><?=e($event['created_at'])?> · <?=e($event['actor']??'Pengguna dihapus')?> · <?=e($event['details'])?></p><?php endforeach?></section>
<?php else:?><section class="panel"><h2>Aset tidak ditemukan.</h2></section><?php endif?>
<?php elseif($page==='profile'):?>
<div class="section-tools"><div><h2>Ganti Password</h2><p>Gunakan password unik untuk melindungi akun Anda.</p></div></div>
<form method="post" class="panel loan-form"><input type="hidden" name="csrf" value="<?=csrf()?>"><input type="hidden" name="action" value="change_password"><div class="form-grid"><label class="full">Password saat ini<input type="password" name="current_password" autocomplete="current-password" required></label><label>Password baru<input type="password" name="new_password" minlength="12" maxlength="72" autocomplete="new-password" required></label><label>Ulangi password baru<input type="password" name="confirm_password" minlength="12" maxlength="72" autocomplete="new-password" required></label></div><div class="form-actions"><button class="primary" type="submit">Simpan password</button></div></form>
<?php elseif($page==='users'&&can(['admin'])): $users=$pdo->query('SELECT id,name,username,role,unit,active,created_at FROM users ORDER BY name, id');?>
<div class="section-tools"><div><h2>Pengguna</h2><p>Daftar akun dan hak akses aplikasi.</p></div></div>
<details class="panel"><summary class="primary">＋ Tambah Pengguna</summary><form method="post" class="loan-form" autocomplete="off">
<input type="hidden" name="csrf" value="<?=csrf()?>"><input type="hidden" name="action" value="add_user">
<div class="form-grid"><label>Nama lengkap<input name="name" maxlength="100" required></label><label>Username<input name="username" minlength="3" maxlength="50" pattern="[A-Za-z0-9._-]{3,50}" required autocomplete="off"></label>
<label>Role<select name="role" required><option value="">Pilih role</option><?php foreach(role_labels() as $value=>$label):?><option value="<?=e($value)?>"><?=e($label)?></option><?php endforeach?></select></label>
<label>Unit kerja<input name="unit" maxlength="100"></label><label>Password awal<input type="password" name="password" minlength="12" maxlength="72" autocomplete="new-password" required></label></div>
<p class="muted">Gunakan password awal yang unik minimal 12 karakter dan sampaikan melalui jalur aman.</p><button class="primary" type="submit">Simpan Pengguna</button></form></details>
<section class="panel table-panel"><div class="table-wrap"><table><thead><tr><th>Nama</th><th>Username</th><th>Role</th><th>Unit kerja</th><th>Status</th><th>Aksi</th></tr></thead><tbody><?php foreach($users as $account):?>
<tr><td><?=e($account['name'])?></td><td><?=e($account['username'])?></td><td><?=e(role_label($account['role']))?></td><td><?=e($account['unit'])?></td><td><?=$account['active']?'Aktif':'Nonaktif'?></td><td>
<div class="user-actions"><button type="button" class="secondary" data-open-user-dialog="user-edit-<?=(int)$account['id']?>">Edit</button>
<dialog class="user-dialog" id="user-edit-<?=(int)$account['id']?>" aria-labelledby="user-edit-title-<?=(int)$account['id']?>"><div class="user-dialog-header"><div><h2 id="user-edit-title-<?=(int)$account['id']?>">Edit Pengguna</h2><p>Perbarui informasi dan akses pengguna.</p></div><button type="button" class="user-dialog-close" data-close-user-dialog aria-label="Tutup">×</button></div><form method="post" class="user-edit-form" autocomplete="off">
<input type="hidden" name="csrf" value="<?=csrf()?>"><input type="hidden" name="action" value="edit_user"><input type="hidden" name="id" value="<?=(int)$account['id']?>">
<div class="user-edit-fields"><label>Nama lengkap<input name="name" maxlength="100" value="<?=e($account['name'])?>" required></label>
<label>Username<input name="username" minlength="3" maxlength="50" pattern="[A-Za-z0-9._-]{3,50}" value="<?=e($account['username'])?>" required></label>
<label>Role<select name="role" required><?php if($account['role']==='peminjam'):?><option value="peminjam" selected>Peminjam (lama)</option><?php endif?><?php foreach(role_labels() as $value=>$label):?><option value="<?=e($value)?>" <?=$account['role']===$value?'selected':''?>><?=e($label)?></option><?php endforeach?></select></label>
<label>Unit kerja<input name="unit" maxlength="100" value="<?=e($account['unit'])?>"></label><label>Status<select name="active"><option value="1" <?=$account['active']?'selected':''?>>Aktif</option><option value="0" <?=!$account['active']?'selected':''?>>Nonaktif</option></select></label>
<label class="user-edit-password">Password baru <span>(kosongkan jika tidak diubah)</span><input type="password" name="password" minlength="12" maxlength="72" autocomplete="new-password"></label></div><div class="user-dialog-actions"><button type="button" class="secondary" data-close-user-dialog>Batal</button><button class="primary" type="submit">Simpan perubahan</button></div></form></dialog>
<?php if((int)$account['id']!==(int)user()['id']):?><form method="post" onsubmit="return confirm('Hapus pengguna ini? Tindakan ini tidak dapat dibatalkan.')"><input type="hidden" name="csrf" value="<?=csrf()?>"><input type="hidden" name="action" value="delete_user"><input type="hidden" name="id" value="<?=(int)$account['id']?>"><button type="submit" class="reject">Hapus</button></form><?php endif?>
</div></td></tr><?php endforeach?></tbody></table></div></section>
<?php elseif($page==='reports'&&$isStaff): $types=$pdo->query('SELECT loan_type,COUNT(*) total FROM loans GROUP BY loan_type')->fetchAll();?><div class="section-tools"><div><h2>Laporan Peminjaman</h2><p>Ringkasan pemanfaatan aset sarana dan prasarana.</p></div><button class="primary" onclick="window.print()">▤ Cetak Laporan</button></div><form method="get" class="panel loan-form"><input type="hidden" name="page" value="reports"><div class="form-grid"><label>Dari tanggal mulai<input type="date" name="from" value="<?=e($reportFrom)?>"></label><label>Sampai tanggal mulai<input type="date" name="to" value="<?=e($reportTo)?>"></label><label>Jenis<select name="loan_type"><option value="">Semua</option><?php foreach(['sementara'=>'Sementara','jangka_panjang'=>'Jangka Panjang'] as $v=>$label):?><option value="<?=e($v)?>" <?=$reportType===$v?'selected':''?>><?=e($label)?></option><?php endforeach?></select></label><label>Status<select name="status"><option value="">Semua</option><?php foreach(['menunggu','disetujui','ditolak','dipinjam','terlambat','dikembalikan'] as $v):?><option value="<?=e($v)?>" <?=$reportStatus===$v?'selected':''?>><?=e(status_label($v))?></option><?php endforeach?></select></label><label>Unit<input name="unit" value="<?=e($reportUnit)?>"></label><label>Nama barang<input name="asset" value="<?=e($reportAsset)?>"></label></div><div class="form-actions"><button class="primary">Terapkan filter</button><a class="secondary" href="?<?=e(http_build_query(array_merge($_GET,['page'=>'reports','export'=>'csv'])))?>">Unduh CSV</a></div></form><section class="panel table-panel"><div class="panel-head"><h3>Hasil transaksi (<?=count($reportRows)?>)</h3></div><div class="table-wrap"><table><thead><tr><th>Nomor</th><th>Peminjam</th><th>Unit</th><th>Barang</th><th>Jenis</th><th>Mulai</th><th>Jatuh tempo</th><th>Status</th></tr></thead><tbody><?php foreach($reportRows as $row):?><tr><?php foreach($row as $cell):?><td><?=e($cell)?></td><?php endforeach?></tr><?php endforeach?></tbody></table></div></section><div class="report-grid"><article class="panel"><h3>Peminjaman menurut jenis</h3><p>Seluruh periode transaksi</p><div class="rank"><?php $i=1;foreach($types as $r):?><div><b><?=$i++?></b><span><?=e(status_label($r['loan_type']))?><small>Jenis peminjaman</small></span><strong><?=$r['total']?> transaksi</strong></div><?php endforeach?></div></article><article class="panel"><h3>Status aset</h3><p>Kondisi ketersediaan saat ini</p><div class="rank"><?php $i=1;foreach($pdo->query('SELECT availability,COUNT(*) total FROM assets GROUP BY availability') as $r):?><div><b><?=$i++?></b><span><?=e(status_label($r['availability']))?><small>Status unit</small></span><strong><?=$r['total']?> unit</strong></div><?php endforeach?></div></article></div>
<?php else:?><section class="panel"><h2>Halaman tidak ditemukan</h2></section><?php endif?></main><script src="assets/app.js?v=20261219-blue1"></script></body></html>
