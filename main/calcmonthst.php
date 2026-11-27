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





echo $vMsgAll.="<html><head><title>Compile &amp; Reset Bonus Stockist Bulanan </title></head><body>";
$vMsg="";
  

   include_once("../server/config.php");

   include_once("../classes/memberclass.php");
   include_once(CLASS_DIR."dateclass.php");
   include_once("../classes/networkclass.php");
   include_once(CLASS_DIR."ifaceclass.php");
   include_once(CLASS_DIR."ruleconfigclass.php");
   include_once(CLASS_DIR."komisiclass.php");
   include_once(CLASS_DIR."jualclass.php");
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
   $vDateCompileTime=$vDateCompile." ".date('H:i:s');


		

	$dateTimeStamp = strtotime($vDateCompile . " GMT");
	
	$vPrev=date('Y-m', strtotime(date('Y-m',$dateTimeStamp)." -1 month"));
	$vPrevMonthStart=$vPrev."-01";
	$vPrevMonthEnd= date("Y-m-t", strtotime($vPrevMonthStart));
	//echo $vPrevMonthEnd;
//exit;
	

	$vLastMonthStart=$vPrevMonthStart;
	$vLastMonthEnd=$vPrevMonthEnd;
	
//	echo "$vLastMonthStart : $vLastMonthEnd";
//	exit ;

		$vMailFrom=$oRules->getSettingByField('fmailadmin');

		$vUserPassGO=$oRules->getSettingByField('fuserpassgosms');
		$vUserPassGO = explode("/",$vUserPassGO);
		$vUserGO = $vUserPassGO[0];
		$vPassGO = $vUserPassGO[1];
   
   
 //  $vPairFeeSet = $vPairFeeSet / 100; 
   if (true) {   
   
	   $vsql="select * from m_anggota where ftglaktif not like '0000-00-00%' and fidmember like '%$vMember%'   order by fidsys  limit $vStartA,$vLimit";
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

		

		     //$vSQLin="select sum(ffee) as fsum from tb_mutasi where fkind in('titik','uni','profit','reorder','reorderms') and fidmember='$vUser' and date(ftanggal) between date('$vLastMonthStart') and date('$vLastMonthEnd') or (fidmember='$vUser' and date(ftanggal)=date(now()) and fkind in('titik','uni')) ";
  $vSQLin="select sum(ffee) as fsum from tb_kom_stockist where fkind in('bnstrxkitst','bnstrxst','bnsone') and fidmember='$vUser' and date(ftanggal) between date('$vLastMonthStart') and date('$vLastMonthEnd')  ";		    
			
			$db->query($vSQLin);
		    $db->next_record();
	    	echo $vMsg="<br><font color='#0f0'>Hitung bonus stockist bulanan ('bnstrxst','bnstrxkitst','bnsone')  $vLastMonthStart s/d $vLastMonthEnd :" ;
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
				echo $vMsg="<font color='#00f'>Deduct bonus stockist bulanan :  $vBonus  </font><br>";
				$vMsgAll .= $vMsg;


				$vLastBal=$oMember->getMemField('fsaldovcr',$vUser);
				$vNewBal=$vLastBal - $vBonus ;
				$vNewBal=0;
				$vUserL=$_SESSION['LoginUser'];
				 $vsql="insert into tb_kom_stockist (fidmember, fidfunder, ftanggal, fdesc, ffee, fdebit, fbalance, fkind, ffeestatus, flastuser, flastupdate,fincometax) "; 
				 $vsql.="values ('$vUser', 'Multiple', '$vDateCompileTime','Withdraw / Reset bonus stockist bulanan (Stockist, Sponsor Stockist, $vLastMonthStart - $vLastMonthEnd)' , 0 ,$vBonus ,$vNewBal ,'resetmonthst' , '1','System' ,'$vDateCompileTime',0) "; 
				
				$vSQLCheck="select * from tb_kom_stockist where fkind='resetmonthst' and date(ftanggal)='$vDateCompile' and fidmember='$vUser' ";
				$db1->query($vSQLCheck);
				$db1->next_record();
				if ($db1->num_rows() <=0) {					
					$db->query($vsql); 
					
					
				} else {
				echo $vMsg="<font color='#f00'><b>Monthly bonus stockist already deducted in this date, no action taken! </b></font><br>";
				$vMsgAll .= $vMsg;					
				}

				//SMS
				 $vIsiSMS = $oRules->getSettingByField('fsmsbonusst');
				 $vIsiSMS=str_replace("{BONUSST}",number_format($vBonus,0,",","."),$vIsiSMS);
				 if ($vHP !='')
				     $oSystem->sendSMS($vHP, $vIsiSMS,$vUserGO,$vPassGO);
					 
				$vSubject="Pemberitahuan  Bonus Stockist";
				 if ($vEmail !='')
				     $oSystem->smtpmailer($vEmail,$vMailFrom,'Onotoko',$vSubject,$vIsiSMS,$oRules->getSettingByField('fmailbcc'),"");

			} else {
				
				echo $vMsg="<font color='#f00'><b>No action taken! </b></font><br>";
				$vMsgAll .= $vMsg;					
				
			}



		
		
		echo "============================ End Member <b>$vUser</b> ($vPaketText) ================================= <br>";
	  
		
	
				
		
				
		}  //while
		$oSystem->smtpmailer($oRules->getSettingByField('fmailbcc'),$vMailFrom,'Onotoko','Compile Bonus Stockist (bulanan)','Well Run!',$oRules->getSettingByField('fmailbcc'),"");
		$db->query('COMMIT;');	
		
		echo $vMsg="<br>$vCount member calculated on ".$vNow."<BR>\n";
		$vMsgAll .= $vMsg;	
		

	} else {
		 echo $vMsg="Bulan dan Tahun tidak boleh kosong!";   
		 $vMsgAll .= $vMsg;	
	}

   $mtime = microtime(); 
   $mtime = explode(" ",$mtime); 
   $mtime = $mtime[1] + $mtime[0]; 
   $endtime = $mtime; 
   $totaltime = ($endtime - $starttime); 
  //echo "Total time  ".$totaltime." seconds"; 
   echo $vMsg="Total time  ".$totaltime." seconds"; 
   $vMsgAll .= $vMsg;	
   echo $vMsg="</body></html>";
   $vMsgAll .= $vMsg;	
   
  // mail("a_didit_m@yahoo.com","Bonus Pairing Compilation $vNow",$vMsg);
   $vFileName='../files/ResetBonusStockistMonth'.date('Y-m-d_H.i.s').'.htm';
   $fp=fopen($vFileName,'w',true);
   fputs($fp,$vMsgAll,10000000);
   fclose($fp);

  
?>