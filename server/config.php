<?php
    if (file_exists(__DIR__ . '/config.secret.php')) {
        include_once __DIR__ . '/config.secret.php';
    }
    if (!defined('GEMINI_EMBEDDING_API_KEY')) {
        define('GEMINI_EMBEDDING_API_KEY', '');
    }
    if (!defined('GROQ_API_KEY')) {
        define('GROQ_API_KEY', '');
    }
    // Token untuk script operasional di main/ (calc*.php, deltemp.php, dst).
    // Isi nilai sebenarnya di server/config.secret.php. Bila kosong, script
    // tersebut hanya bisa dijalankan oleh sesi admin yang login.
    if (!defined('CRON_TOKEN')) {
        define('CRON_TOKEN', '');
    }

    $vHost=$_SERVER['HTTP_HOST'];
 //$vRoot=getcwd().'/';
 if (preg_match("/trial.amhtechno/i",$vHost))
 		$vRoot='/home/amhtechno/public_html/intern.amhtechno.com/';
 else		
 		$vRoot='/home/amhtechno/public_html/intern.amhtechno.com/';
		//$vRoot='/home/coidotoko/public_html/xsystem/';
 

 
 $vRootWeb='/';
  $vRoot."classes/phplib.php";
 
 include_once $vRoot."classes/phplib.php";
 define('DOC_ROOT', $vRoot); 
 
 $vHost=$_SERVER['HTTP_HOST'];
 define('CLASS_DIR', DOC_ROOT.'classes/');
 $CLASS_DIR = DOC_ROOT.'classes/';
 include_once($CLASS_DIR."systemclass.php");

  if (preg_match("/v2.amhtechno/i",$vHost)){  
        class DB_Example extends DB_MySQL {
			var $Host     = "localhost";
			var $Database = "amhtechno_inv2";
			var $User     = "amhtechno_inv2";
			var $Password = "";
			function __construct() {
				$this->Password = defined('DB_PASS_V2') ? DB_PASS_V2 : '';
			}
        }
        $vMarkDev="TRAINING SITE";
  } else if (preg_match("/trial.amhtechno/i",$vHost)){ 
        class DB_Example extends DB_MySQL {
			var $Host     = "localhost";
			var $Database = "amhtechn_intrial";
			var $User     = "amhtechn_intrial";
			var $Password = "";
			function __construct() {
				$this->Password = defined('DB_PASS_TRIAL') ? DB_PASS_TRIAL : '';
			}
        }
        $vMarkDev="TESTING DEV SITE";
  } else {  
		  class DB_Example extends DB_MySQL {
			var $Host     = "localhost";
			var $Database = "amhtechn_intern";
			var $User     = "amhtechn_intern";
			var $Password = "";
			function __construct() {
				$this->Password = defined('DB_PASS_INTERN') ? DB_PASS_INTERN : '';
			}
		  }
         $vMarkDev="";
  }

  class DB_AMHTechno extends DB_MySQL {
	var $Host     = "localhost";
	var $Database = "amhtechn_amhtechno";
	var $User     = "amhtechn_amhtech";
	var $Password = "";
	function __construct() {
		$this->Password = defined('DB_PASS_AMHTECH') ? DB_PASS_AMHTECH : '';
	}
  }

	$db=new DB_Example;
	$dbin=new DB_Example;
	$db1=new DB_Example;
    $dbmenu=new DB_Example;
    $dbmenuin=new DB_Example;
    
	$dbin1=new DB_Example;
	$dbtime=new DB_Example;
	$oDB=new DB_Example;	
	$host = $db->Host;
	$user = $db->User;
	$passwd = $db->Password;
	$dataBase=$db->Database;
	
	
	$oDBAMHT=new DB_AMHTechno;
	$oDBAMHTIn=new DB_AMHTechno;

	 $oSystem->insertLog();


	$conn = @mysql_connect($host,$user,$passwd);

	@mysql_select_db($dataBase,$conn);

	if (isset($_SESSION['LoginUser']) && $_SESSION['LoginUser'] != '') {
		$vLogin = mysql_real_escape_string($_SESSION['LoginUser']);
		
		$vSQL = "update m_admin set flastactive=now() where fidmember='$vLogin'";
		$db->query($vSQL);
		$vSQL = "update m_anggota set flastactive=now() where fidmember='$vLogin'";
		$db->query($vSQL);
		
	}
	
	
?>