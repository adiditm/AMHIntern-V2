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

function generateRandomString($length = 6) {
    $characters = '0123456789';
    $charactersLength = strlen($characters);
    $randomString = '';
    for ($i = 0; $i < $length; $i++) {
        $randomString .= $characters[rand(0, $charactersLength - 1)];
    }
    return $randomString;
}





echo $vMsgAll.="<html><head><title>Compile &amp; Reset Bonus Real Time </title></head><body>";
$vMsg="";
  

   include_once("../server/config.php");

   include_once("../classes/memberclass.php");
   include_once(CLASS_DIR."dateclass.php");
   include_once("../classes/networkclass.php");
   include_once(CLASS_DIR."ifaceclass.php");
   include_once(CLASS_DIR."ruleconfigclass.php");
   include_once(CLASS_DIR."komisiclass.php");
   include_once(CLASS_DIR."jualclass.php");
   include_once("../classes/systemclass.php");
   include_once("../classes/productclass.php");
   //echo "==================================================================================================";
  // $vMsg.="==================================================================================================";

/*  $vMonth = (string)amh_get_int('uMonth', (int)date('m'));
   if ((int)$vMonth < 1 || (int)$vMonth > 12) $vMonth = date('m');
   if ($vMonth=="")
      $vMonth=date("m");
   $vYear = (string)amh_get_int('uYear', (int)date('Y'));
   if ((int)$vYear < 2000 || (int)$vYear > 2100) $vYear = date('Y');
   if ($vYear=="")
      $vYear=date("Y");*/
   $vTop=$oMember->getFirstID();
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
	   
	   
   
//   $vDate=$oMydate->dateSub($vDateCompile,1,'day');
  $vDate = $vDateCompile;
   $vNow=$vDateCompile." ".date("H:i:s"); 
   $vNowBns=$vDate." 23:59:59";

	
	//echo "$vLastWeekStart : $vLastWeekEnd";
	//exit ;
		$vMailFrom=$oRules->getSettingByField('fmailadmin');

		$vUserPassGO=$oRules->getSettingByField('fuserpassgosms');
		$vUserPassGO = explode("/",$vUserPassGO);
		$vUserGO = $vUserPassGO[0];
		$vPassGO = $vUserPassGO[1];

   
   
 //  $vPairFeeSet = $vPairFeeSet / 100; 
   if (true) {   
   
	   $vsql="select * from m_anggota where ftglaktif not like '0000-00-00%' and fidmember = '$vMember'   order by fidsys  limit $vStartA,$vLimit";
	   $dbin->query($vsql);
	   $vCount=0;
	    $db->query('START TRANSACTION;');
	   while ($dbin->next_record()) {
	     $vCount+=1;
		 $vUser=$dbin->f('fidmember');
		 $vHP=$dbin->f('fnohp');
		 $vEmail=$dbin->f('femail');
		 
		 
		 
		 

		
		echo $vMsg="============================ Start Member <b style='color:#00f'>$vUser</b> ($vPaketText) ================================= <br>";
		$vMsgAll .= $vMsg;

		

		      $vSQLin="select sum(fcredit-fdebit) as fsum from tb_mutasi where fkind in('spon') and fidmember='$vUser' and date(ftanggal) = '$vDate' and fstatus='1'  ";
		    
			
			$db->query($vSQLin);
		    $db->next_record();
	    	echo $vMsg="<font color='#0f0'>Hitung bonus real time (Sponsor) $vDateCompile : " ;
			$vMsgAll .= $vMsg;
			
		    $vBonus=$db->f('fsum');
		    if ($vBonus=='') $vBonus =0;
		   
		    
		    //$vFunder=$db->f('fidregistrar');
		    echo $vMsg=number_format($vBonus,0,",","."); 
			$vMsgAll .= $vMsg;
		    echo $vMsg="</font><br>";
			$vMsgAll .= $vMsg;



		    //Masukkan bonus
		    if ($vBonus > 0) {
				echo $vMsg="<font color='#00f'>Deduct bonus real time :  ".number_format($vBonus,0,",",".")."  dari Wallet Cash </font><br>";
				$vMsgAll .= $vMsg;


				$vLastBal=$oMember->getMemField('fsaldovcr',$vUser);
				$vNewBal=$vLastBal - $vBonus ;
				$vUserL=$_SESSION['LoginUser'];
				$vDateCompileTime=$vDateCompile." ".date('H:i:s');
				
				
				
				/* $vSQLCheck="select * from tb_mutasi where fkind='spon' and date(ftanggal)='$vDateCompile' and fidmember='$vUser' and fstatus='1' ";
				$db1->query($vSQLCheck);
				$db1->next_record();*/
				
				
				
				 $vsql="insert into tb_mutasi (fidmember, fidfunder, ftanggal, fdesc, fcredit, fdebit, fbalance, fkind, fstatus, flastuser, flastupdate,fincometax) "; 
								echo $vsql.="values ('$vUser', 'Multiple', '$vDateCompileTime','Withdraw / Reset bonus real $vDateCompileTime' , 0 ,$vBonus ,$vNewBal ,'resetreal' , '1','System' , '$vDateCompile',0) "; 
												
					$db->query($vsql); 
					$oMember->updateBalConn($vUser,$vNewBal,$db);
					$db->query("update tb_mutasi set fstatus='2' where fidmember='$vUser' and fkind in('spon') and date(ftanggal) = '$vDate' ");

				//SMS
				 $vIsiSMS = $oRules->getSettingByField('fsmsbonusrt');
				 $vIsiSMS=str_replace("{BONUSRT}",number_format($vBonus,0,",","."),$vIsiSMS);
				// $vHP="08123110039";
				 if ($vHP !='')
				     $oSystem->sendSMS($vHP, $vIsiSMS,$vUserGO,$vPassGO);
					 
				$vSubject="Pemberitahuan Transfer Bonus Sponsor";
				 if ($vEmail !='')
				     $oSystem->smtpmailer($vEmail,$vMailFrom,'Onotoko',$vSubject,$vIsiSMS,$oRules->getSettingByField('fmailbcc'),"");
					 					
				} else {
				echo $vMsg="<font color='#f00'><b>Real Time bonus already deducted in this date  time or no bonus , no action taken! </b></font><br>";
				$vMsgAll .= $vMsg;			

				$vSubject="Pemberitahuan Transfer Bonus Sponsor - 0";
				 if ($vEmail !='')
				     $oSystem->smtpmailer($vEmail,$vMailFrom,'Onotoko',$vSubject,$vIsiSMS,$oRules->getSettingByField('fmailbcc'),"");
						
				}
				

				

			



		
		
		echo "============================ End Member <b>$vUser</b> ($vPaketText) ================================= <br>";
	  
		
	
				
		
				
		}  //while
		$db->query('COMMIT;');	
	
		echo $vMsg="<br>$vCount member calculated on ".$vNow."<BR>\n";
		$vMsgAll .= $vMsg;	

	} else { 
	   
	   echo $vMsg="Bulan dan Tahun tidak boleh kosong!";   
	   $vMsgAll .= $vMsg;
	}
$oSystem->smtpmailer($oRules->getSettingByField('fmailbcc'),$vMailFrom,'Onotoko','Compile Bonus Real A','Well Run!',$oRules->getSettingByField('fmailbcc'),"");

   $mtime = microtime(); 
   $mtime = explode(" ",$mtime); 
   $mtime = $mtime[1] + $mtime[0]; 
   $endtime = $mtime; 
   $totaltime = ($endtime - $starttime); 
   
   echo $vMsg="Total time  ".$totaltime." seconds"; 
   $vMsgAll .= $vMsg;
   echo $vMsg="</body></html>";
   $vMsgAll .= $vMsg;
   
  // mail("a_didit_m@yahoo.com","Bonus Pairing Compilation $vNow",$vMsg);
   $vFileName='../files/ResetBonusReal'.date('Y-m-d_H.i.s').'.htm';
   $fp=fopen($vFileName,'w',true);
   fputs($fp,$vMsgAll,10000000);
   fclose($fp);

  
?>