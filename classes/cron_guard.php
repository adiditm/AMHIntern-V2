<?php
// classes/cron_guard.php
//
// Guard terpusat untuk seluruh script operasional di main/ yang mengubah data
// finansial (calc*.php, deltemp.php, reset*.php, upd*.php, recoverpair.php).
//
// Latar belakang: sebelum guard ini, seluruh script tersebut dapat dipanggil
// siapa saja lewat URL publik tanpa autentikasi apa pun. calcday.php bahkan
// MENGURANGI saldo member ("Withdraw / Reset bonus harian"), sehingga panggilan
// berulang dengan uDate berbeda dapat mengosongkan saldo secara massal.
//
// Dua jalur akses yang diizinkan:
//   1. Sesi admin yang sah  ($_SESSION['LoggedIn']=='Yes' && Priv=='administrator')
//   2. Token cron yang cocok (CRON_TOKEN dari server/config.secret.php), dikirim
//      sebagai ?token=... atau header X-Cron-Token.
//
// Pemakaian di script:
//   require_once __DIR__ . '/cron_guard.php';
//   amh_cron_guard();                    // untuk script manual/cron
//   amh_cron_guard(true);                // wajib admin saja (tanpa token)

if (!function_exists('amh_cron_guard')) {

    /**
     * Hentikan eksekusi bila pemanggil tidak berwenang.
     *
     * @param bool $pAdminOnly true = hanya sesi admin yang boleh (token ditolak)
     */
    function amh_cron_guard($pAdminOnly = false) {
        // Pastikan sesi benar-benar AKTIF sebelum membaca $_SESSION.
        //
        // Pemeriksaan session_id() saja tidak cukup: sebuah ID sesi bisa sudah
        // terpasang (mis. di-set manual atau diterima dari cookie) sementara
        // sesi belum benar-benar dibuka, sehingga $_SESSION masih kosong walau
        // user sebenarnya sudah login. Karena itu status sesi yang dicek.
        if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
            @session_start();
        }

        // 1) Sesi admin yang sah
        //
        // Nilai session TIDAK boleh dibandingkan mentah: login.php mengisi
        // $_SESSION['Priv'] langsung dari SystemClass::getPriv(), yang mengambil
        // kolom m_admin.fpriv tanpa trim(). Bila kolomnya bertipe CHAR, MySQL
        // mem-pad dengan spasi sehingga isinya 'administrator ' dan perbandingan
        // ketat akan menolak admin yang sah. Karena itu di-trim lebih dulu.
        $vLoggedIn = isset($_SESSION['LoggedIn']) ? trim((string)$_SESSION['LoggedIn']) : '';
        $vPriv     = isset($_SESSION['Priv']) ? strtolower(trim((string)$_SESSION['Priv'])) : '';
        $vIsAdmin  = ($vLoggedIn === 'Yes' && $vPriv === 'administrator');
        if ($vIsAdmin) {
            return true;
        }

        // 2) Token cron (dilewati bila $pAdminOnly)
        //
        // CRON_TOKEN didefinisikan di server/config.secret.php, yang baru
        // di-include oleh server/config.php. Karena guard ini dipanggil di baris
        // paling atas script (JAUH sebelum config.php), konstantanya bisa belum
        // ada saat pemeriksaan ini berjalan - akibatnya token yang benar tetap
        // ditolak. Jadi muat sendiri bila perlu. config.secret.php hanya berisi
        // define() yang dibungkus if (!defined()), sehingga aman di-include
        // berdiri sendiri maupun belakangan oleh config.php (include_once).
        if (!defined('CRON_TOKEN')) {
            $vSecretFile = dirname(__DIR__) . '/server/config.secret.php';
            if (is_file($vSecretFile)) {
                include_once $vSecretFile;
            }
        }

        if (!$pAdminOnly && defined('CRON_TOKEN') && CRON_TOKEN !== '') {
            $vSent = isset($_GET['token']) ? $_GET['token'] : '';
            if ($vSent === '' && isset($_SERVER['HTTP_X_CRON_TOKEN'])) {
                $vSent = $_SERVER['HTTP_X_CRON_TOKEN'];
            }
            // Pemanggilan manual lewat terminal: php script.php --token=xxxx
            // ($argv bukan superglobal, jadi harus lewat $_SERVER['argv'])
            if ($vSent === '' && PHP_SAPI === 'cli'
                && isset($_SERVER['argv']) && is_array($_SERVER['argv'])) {
                foreach ($_SERVER['argv'] as $vArg) {
                    if (strpos($vArg, '--token=') === 0) {
                        $vSent = substr($vArg, 8);
                        break;
                    }
                }
            }
            // hash_equals optimal, tapi PHP 5.6 sudah mendukungnya. Fallback
            // untuk jaga-jaga bila ekstensi berbeda.
            if ($vSent !== '') {
                $vOk = function_exists('hash_equals')
                    ? hash_equals(CRON_TOKEN, $vSent)
                    : (CRON_TOKEN === $vSent);
                if ($vOk) {
                    return true;
                }
            }
        }

        // Ditolak: jangan bocorkan alasan spesifik, jangan tampilkan apa pun
        // yang membantu pemindaian (path, versi, dsb).
        header('HTTP/1.1 403 Forbidden');
        header('Content-Type: text/plain; charset=utf-8');
        echo "403 Forbidden\n";
        exit;
    }

    /**
     * Ambil parameter angka bulat dari GET dengan aman.
     * Dipakai untuk mengganti casting implisit pada nilai yang masuk query
     * (mis. LIMIT $start,$limit) agar tidak jadi celah SQL injection.
     */
    function amh_get_int($pName, $pDefault = 0) {
        $vVal = isset($_GET[$pName]) ? $_GET[$pName] : $pDefault;
        if (!is_scalar($vVal)) {
            return $pDefault;
        }
        $vVal = trim((string)$vVal);
        if ($vVal === '' || !preg_match('/^-?[0-9]+$/', $vVal)) {
            return $pDefault;
        }
        return (int)$vVal;
    }

    /**
     * Validasi parameter tanggal (YYYY-MM-DD) dari GET.
     * Mengembalikan $pDefault bila format tidak valid, supaya tidak bisa
     * dipakai menyuntik SQL atau memanipulasi periode kompilasi bonus.
     */
    function amh_get_date($pName, $pDefault = '') {
        $vVal = isset($_GET[$pName]) ? $_GET[$pName] : '';
        if (!is_scalar($vVal)) {
            return $pDefault;
        }
        $vVal = trim((string)$vVal);
        if (preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $vVal)) {
            list($vY, $vM, $vD) = explode('-', $vVal);
            if (checkdate((int)$vM, (int)$vD, (int)$vY)) {
                return $vVal;
            }
        }
        return $pDefault;
    }
}