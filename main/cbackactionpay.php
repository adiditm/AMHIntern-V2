<?php

/*
[type] => deposit
    [trxId] => e4e127e5-c7e5-480b-82be-e53252d2ec05
    [refId] => J2025041200001
    [trxDate] => 2025-04-12T05:52:00Z
    [status] => completed
    [amount] => 12500.000000
    [fee] => 3500.000000
    [notes] => Pembayaran VA J2025041200001
    [requestTime] => 2025-04-12T05:52:44.911913Z
    */

// --- Security hardening (security/hardening-php56) ---
// Callback ini menerima POST dari server ActionPay, jadi memang tidak boleh
// diproteksi sesi/login (server pembayar tidak punya sesi kita).
//
// Celah yang ditutup: sebelumnya nilai `refId` dari body JSON dimasukkan
// MENTAH ke query:
//
//     update tb_penjualan_temp set fpaid='1' where fidpenjualan='$vIdTrx'
//
// sehingga cukup mengirim {"status":"completed","refId":"' OR '1'='1"}
// untuk menandai SELURUH order menjadi lunas tanpa pembayaran apa pun
// (SQL injection). Selain itu body dipercaya tanpa validasi sama sekali.
//
// Yang diperketat:
//  1. Body wajib JSON valid dan memuat refId.
//  2. refId wajib berformat nomor penjualan (J + 6..20 digit). Ini yang
//     menutup injeksi di atas.
//  3. Bila CALLBACK_SECRET diset di server/config.secret.php, signature
//     (HMAC-SHA256 atas raw body, header X-Signature) wajib cocok.
//     Opsional supaya integrasi yang sudah berjalan tidak terputus sebelum
//     skema signature disepakati dengan pihak ActionPay.
//
// Yang SENGAJA tidak dibuat lebih ketat: status balasan untuk transaksi yang
// tidak ditemukan tetap "sukses" seperti versi lama. Callback duplikat (order
// sudah pindah ke tb_penjualan) tidak boleh dibalas error, karena ActionPay
// akan mengulang kiriman terus-menerus. Query UPDATE pada baris yang tidak ada
// memang tidak mengubah apa pun, jadi aman.
header('Content-Type: application/json');
include_once('../server/config.php');
include_once("../classes/systemclass.php");
include_once(CLASS_DIR."productclass.php");
include_once(CLASS_DIR."texttoimageclass.php");
include_once(CLASS_DIR."actionpayclass.php");

// Get the raw POST body
$json = file_get_contents('php://input');

// Decode JSON into associative array
$data = json_decode($json, true);

function amh_cb_reply($pStatus, $pMessage) {
    echo json_encode(array(
        'status'  => $pStatus,
        'message' => $pMessage,
        'data'    => 'N/A'
    ), JSON_PRETTY_PRINT);
    exit;
}

if (!is_array($data)) {
    amh_cb_reply('0', '0001 - Invalid JSON payload');
}

if (!isset($data['refId'])) {
    amh_cb_reply('0', '0002 - Missing required field (refId)');
}

$vIdTrx = trim((string)$data['refId']);

// Nomor penjualan: huruf J diikuti 6-20 digit. Nilai yang tidak lolos pola ini
// tidak pernah menyentuh query, sehingga tidak bisa dipakai menyuntik SQL.
if (!preg_match('/^J[0-9]{6,20}$/i', $vIdTrx)) {
    amh_cb_reply('0', '0012 - Invalid reference id');
}

// Verifikasi signature (aktif hanya bila secret sudah diisi).
if (defined('CALLBACK_SECRET') && CALLBACK_SECRET !== '') {
    $vSig = isset($_SERVER['HTTP_X_SIGNATURE']) ? trim($_SERVER['HTTP_X_SIGNATURE']) : '';
    $vCalc = hash_hmac('sha256', $json, CALLBACK_SECRET);
    $vSigOk = function_exists('hash_equals')
        ? hash_equals($vCalc, $vSig)
        : ($vCalc === $vSig);
    if (!$vSigOk) {
        amh_cb_reply('0', '0003 - Invalid signature');
    }
}

$vStatus = isset($data['status']) ? strtolower(trim((string)$data['status'])) : '';

if ($vStatus == 'completed') {

    // Pemeriksaan tambahan yang hanya dicatat, tidak memblokir: kalau nominal
    // yang dibayar lebih kecil dari nilai order, tulis ke error_log supaya
    // bisa ditelusuri. Tidak dijadikan penolakan karena format `amount` dari
    // penyedia belum tentu sama dengan nilai order (termasuk fee/kode unik),
    // dan menolak di sini berarti pembayaran sah gagal ditandai lunas.
    $vSQL = "select sum(fsubtotal) as ftot, count(*) as jml
               from tb_penjualan_temp
              where fidpenjualan='" . $vIdTrx . "'";
    $db->query($vSQL);
    $db->next_record();
    $vTotTemp = (float)$db->f('ftot');
    $vJmlTemp = (int)$db->f('jml');

    if ($vJmlTemp <= 0) {
        // Kemungkinan sudah diproses sebelumnya / tidak dikenal. Tetap balas
        // sukses (lihat catatan di atas), cukup catat untuk audit.
        @error_log('[cbackactionpay] refId tidak ada di tb_penjualan_temp: ' . $vIdTrx);
    } else if (isset($data['amount']) && is_numeric($data['amount'])
               && $vTotTemp > 0 && ((float)$data['amount'] + 0.01) < $vTotTemp) {
        @error_log('[cbackactionpay] nominal kurang dari nilai order: refId=' . $vIdTrx
            . ' amount=' . (float)$data['amount'] . ' order=' . $vTotTemp);
    }

    $vSQL = "update tb_penjualan_temp set fpaid='1' where fidpenjualan='" . $vIdTrx . "'";
    $db->query($vSQL);
    $vResponse['status'] = '1';
    $vResponse['message'] = 'Transactions succcess';
    $vResponse['data'] = 'N/A';
} else {
    $vResponse['status'] = '0';
    $vResponse['message'] = '0013 - Transactions failed';
    $vResponse['data'] = 'N/A';
}
//print_r($data);
echo json_encode($vResponse, JSON_PRETTY_PRINT);


?>
