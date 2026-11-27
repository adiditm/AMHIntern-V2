<?
// --- Security guard (security/hardening-php56) ---
// Script ini mengubah data finansial; sebelumnya bisa dipanggil publik
// tanpa autentikasi. Lihat classes/cron_guard.php.
require_once __DIR__ . '/../classes/cron_guard.php';
amh_cron_guard(true); // admin-only: operasi destruktif (truncate/delete)

  include_once "../config.php";
  include_once CLASS_DIR."networkclass.php";
 // echo "Resetting tables...!";
  $vOP=$_GET['uOP'];
  if ($vOP=="reset") {
	  echo "Resetting Stock..!";

	  $vsql="truncate table tb_stok_position;";
	  $db->query($vsql);	  
	  $vsql="truncate table tb_trxstok;";
	  $db->query($vsql);	  
	  $vsql="truncate table tb_trxkit;";
	  $db->query($vsql);	
	  
	  $vsql="update tb_skit set fstatus='1', fpendistribusi='', ftgldist=null, ftglused=null,frefpurc='',frefsell=''  ;";
	  $db->query($vsql);	
  


	  echo "<BR>Member stock resetted!!";
	  
		  
  }
  
?>