<?
// --- Security guard (security/hardening-php56) ---
// Script ini mengubah data finansial; sebelumnya bisa dipanggil publik
// tanpa autentikasi. Lihat classes/cron_guard.php.
require_once __DIR__ . '/../classes/cron_guard.php';
amh_cron_guard();

date_default_timezone_set('Asia/Jakarta');
$mtime = microtime(); 
$mtime = explode(" ",$mtime); 
$mtime = $mtime[1] + $mtime[0]; 
$starttime = $mtime; 


echo $vMsgAll.="<html><head><title>Compile Reward  </title></head><body>";
$vMsg="";

echo $vMsgAll.="<h3>Compile Reward  </h3>";
$vMsg="";
  
   include_once("../server/config.php");
   
   include_once ("../classes/memberclass.php");
   include_once(CLASS_DIR."dateclass.php");
   include_once("../classes/networkclass.php");
   include_once(CLASS_DIR."ifaceclass.php");
   include_once("../classes/ruleconfigclass.php");
   include_once("../classes/komisiclass.php");
   include_once(CLASS_DIR."jualclass.php");
   include_once(CLASS_DIR."productclass.php");
 //  echo "==================================================================================================";
 //  $vMsg.="==================================================================================================";
   $vMonth = (string)amh_get_int('uMonth', (int)date('m'));
   if ((int)$vMonth < 1 || (int)$vMonth > 12) $vMonth = date('m');
   if ($vMonth=="")
      $vMonth=date("m");
   $vYear = (string)amh_get_int('uYear', (int)date('Y'));
   if ((int)$vYear < 2000 || (int)$vYear > 2100) $vYear = date('Y');
   if ($vYear=="")
      $vYear=date("Y");
   $vMember=$_GET['uId'];
   $vStart      = isset($_GET['uStart']) ? $_GET['uStart'] : '0_10000';
   // Hardening: uStart dipakai langsung di "LIMIT $a,$b". Nilai non-angka
   // sebelumnya lolos ke query mentah (SQL injection). Batasi ke digit.
   $vStartSplit = explode('_', $vStart);
   $vStartA = (int)(isset($vStartSplit[0]) ? $vStartSplit[0] : 0);
   $vLimit  = (int)(isset($vStartSplit[1]) ? $vStartSplit[1] : 10000);
   if ($vStartA < 0) $vStartA = 0;
   if ($vLimit <= 0 || $vLimit > 50000) $vLimit = 50000;
   $vDateCompile = function_exists('amh_get_date')
       ? amh_get_date('uDate', date('Y-m-d'))
       : date('Y-m-d');
   // Hardening: $vDateCompile menentukan periode kompilasi bonus dan
   // masuk ke beberapa query; wajib format tanggal yang sah.
   if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $vDateCompile))
       $vDateCompile = date('Y-m-d');
   if ($vDateCompile=='')
       $vDateCompile=date("Y-m-d");
   $vDate=$_GET['uDate'];
   if ($vDate=='')
       $vDate=date("Y-m-d");
   
   $vDate=$oMydate->dateSub($vDate,1,'day');
   $vNow=$vDateCompile." ".date("H:i:s"); 
   //$vLimit=$_GET['uLimit'];

		$vMailFrom=$oRules->getSettingByField('fmailadmin');

		$vUserPassGO=$oRules->getSettingByField('fuserpassgosms');
		$vUserPassGO = explode("/",$vUserPassGO);
		$vUserGO = $vUserPassGO[0];
		$vPassGO = $vUserPassGO[1];

   $vByy=	 $oRules->getSettingByField('fbyyadmin');
   
   //Batas-batas
   $vExecutive=$oRules->getSettingByField('fthexecutive');
   $vExecutiveRwd=$oRules->getSettingByField('fthexecutive',1);
   	  
   $vPlatExec=$oRules->getSettingByField('fthplatexec');
   $vPlatExecRwd=$oRules->getSettingByField('fthplatexec',1);
   	  
   $vManager = $oRules->getSettingByField('fthmanager');
   $vManagerRwd = $oRules->getSettingByField('fthmanager',1);
   
   $vPlatMan=$oRules->getSettingByField('fthplatman');
   $vPlatManRwd=$oRules->getSettingByField('fthplatman',1);
   
   $vDirector=$oRules->getSettingByField('fthdirector');
   $vDirectorRwd=$oRules->getSettingByField('fthdirector',1);
   
   $vRyDir=$oRules->getSettingByField('fthrydirector');
   $vRyDirRwd=$oRules->getSettingByField('fthrydirector',1);
   //Rewards
   
   
   

   if (true) {   
   
	   $vsql="select * from m_anggota where ftglaktif not like '0000-00-00%' and fidmember like '%$vMember%'  order by fidsys  limit $vStartA,$vLimit";
	   $dbin->query($vsql);
	   $vCount=0;
	    $db->query('START TRANSACTION;');
	   while ($dbin->next_record()) {
	     $vCount+=1;
		 $vUser=$dbin->f('fidmember');
	
		 $vPaket=$dbin->f('fpaket');
		 $vLevelX=$dbin->f('flevel');
		 
		
	   
  

	     echo $vMsg="<br><font color='#00f'>========================================Start Member:".$vUser." ($vPaket) ($vLevelX)===================================</font><br>";
		 $vMsgAll .= $vMsg;
		 //KIRI
	     $vSQL="select coalesce(sum(ffeenom),0) as flfee from tb_kom_pr where fidreceiver = '$vUser' and flr='L' ";
		 $db->query($vSQL);
		 $db->next_record();
	 	 $vOmzetKiri = $db->f('flfee');
		
	     $vSQL="select coalesce(sum(ffeenom),0) as frfee from tb_kom_pr where fidreceiver = '$vUser' and flr='R' ";
		 $db->query($vSQL);
		 $db->next_record();
	 	 $vOmzetKanan = $db->f('frfee');
		 
		
		 
 		echo $vMsg="<br><font color='#f00'>Member: ".$vUser." Omzet Kiri: $vOmzetKiri, Omzet Kanan: $vOmzetKanan</font><br>";
		 $vMsgAll .= $vMsg;

		 $vSQL = "select * from m_rewards order by flevel ";
		 $db1->query($vSQL);
		 while ($db1->next_record()) {
			  $vSyarat = $db1->f('fjmlangg');
			  $vLevel = $db1->f('flevel');
			  $vNom = $db1->f('fnominal');
			  $vReward = $db1->f('freward');
			  
			  if ($vOmzetKiri >= $vSyarat && $vOmzetKanan >= $vSyarat) {
				  if ($vOmzetKiri <= $vOmzetKanan) {
					   $vLemah = 'Kiri';  
					   $vOmzet = $vOmzetKiri;
				  } else {
					   $vLemah = 'Kanan';   
					   $vOmzet = $vOmzetKanan;
				  }
			      $vFulFill = "Ya";
			  } else 	  
			      $vFulFill = "Tidak";
			//	$vFulFill ="Ya";  
			if ($vFulFill =='Tidak') $vFulFill .="<font color='#f00'>, no action taken!</font>";	  
			
			echo $vMsg="<font color='#0f0'>Memenuhi syarat  reward $vLevel (".number_format($vSyarat,0,",",".").") ?: $vFulFill</font><br>";
			 $vMsgAll .= $vMsg;
			if ($vFulFill == "Ya") {
					$vSQL = "select * from tb_rewards where fkdanggota = '$vUser' and flevel='$vLevel'";
					$db->query($vSQL);
					$db->next_record();
					if ($db->num_rows() <=0) {

					   $vRewardDesc=$vReward ." / ".number_format($vNom,0,",",".");
					   echo $vMsg="<font color='#00f'>Insert reward kaki lemah $vLemah $vLevel ($vRewardDesc) </font><br>";
						$vMsgAll .= $vMsg;

						
						$vSQL ="INSERT INTO tb_rewards(fkdanggota, flevel, fperingkat, fjmlanggota, fomzet, fnominal, frewarddesc, fpaid, fbukti, ftanggal, ftglpaid) "; 
						$vSQL .="VALUES ('$vUser', '$vLevel', '', '$vSyarat', '$vOmzet', '$vNom', '$vRewardDesc', '0', '',now(),null );";
						$db->query($vSQL);
						
	
					 $vIsiSMS = $oRules->getSettingByField('fsmsreward');
					 $vMemName = $oMember->getMemberName($vUser);
				 $vIsiSMS=str_replace("{REWARD}",number_format($vBonus,0,",","."),$vIsiSMS);
				  $vIsiSMS=str_replace("{MEMID}",number_format($vUser,0,",","."),$vIsiSMS);
				   $vIsiSMS=str_replace("{MEMNAME}",number_format($vMemName,0,",","."),$vIsiSMS);
				 if ($vHP !='')
				     $oSystem->sendSMS($vHP, $vIsiSMS,$vUserGO,$vPassGO);
					 
				$vSubject="Pemberitahuan  Bonus Reward";
				 if ($vEmail !='')
				     $oSystem->smtpmailer($vEmail,$vMailFrom,'Onotoko',$vSubject,$vIsiSMS,$oRules->getSettingByField('fmailbcc'),"");
						
					} else {
						$vRewardDesc=$vReward ." / ".number_format($vNom,0,",",".");
					   echo $vMsg="<font color='#f00'>Reward $vLevel ($vRewardDesc) already exist, no action taken!</font><br>";
						$vMsgAll .= $vMsg;
						
					}
			}
			   
		 }


		
		echo $vMsg="<br><font color='#00f'>========================================End Member:".$vUser." ($vPaket) ($vLevelX)===================================</font><br>";
		$vMsgAll.=$vMsg;
	  
		
	
				
		
				
		}  //while
		$db->query('COMMIT;');	
		echo $vMsg="<br>$vCount member calculated on ".$vNow."<BR>\n";
		$vMsgAll.=$vMsg;
		

	} else { echo  $vMsg= "Bulan dan Tahun tidak boleh kosong!";   $vMsgAll.=$vMsg;}

   $mtime = microtime(); 
   $mtime = explode(" ",$mtime); 
   $mtime = $mtime[1] + $mtime[0]; 
   $endtime = $mtime; 
   $totaltime = ($endtime - $starttime); 
   echo $vMsg="Total time  ".$totaltime." seconds"; 
   $vMsgAll.=$vMsg;
    $vMsgAll.="</body></html>";
   
  // mail("a_didit_m@yahoo.com","Bonus Pairing Compilation $vNow",$vMsg);
  $oSystem->smtpmailer($oRules->getSettingByField('fmailbcc'),$vMailFrom,'Onotoko','Compile Reward AB','Well Run!',$oRules->getSettingByField('fmailbcc'),"");
   $vFileName='../files/RewardCompile'.date('Y-m-d_H.i.s').'.htm';
   $fp=fopen($vFileName,'w',true);
   fputs($fp,$vMsgAll,10000000);
   fclose($fp);

  
?>