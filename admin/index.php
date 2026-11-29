<?php
// okutan.org yönetim paneli — tek giriş noktası.
//   GET  ./?view=<ekran>      ekranlar (admin/views/<ekran>.php; menü haritası lib/shell.php → adm_menu())
//   GET  ./?ajax=online       "şu an sitede" (JSON; panel 20 sn'de bir çeker)
//   GET  ./?dl=<yedek>        yedek indir
//   POST act=<eylem>          tüm eylemler aşağıdaki tek switch'ten geçer, flash yazar ve yönlendirir (PRG)
declare(strict_types=1);
ini_set('display_errors', '0');
require __DIR__ . '/lib/boot.php';
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/ziyaretci.php';
require __DIR__ . '/lib/stats.php';
require __DIR__ . '/lib/oyun.php';
require __DIR__ . '/lib/analiz.php';
require __DIR__ . '/lib/pano.php';
require __DIR__ . '/lib/guvenlik.php';
require __DIR__ . '/lib/google.php';
require __DIR__ . '/lib/notify.php';
require __DIR__ . '/lib/backup.php';
require __DIR__ . '/lib/system.php';
require __DIR__ . '/lib/cron.php';
require __DIR__ . '/lib/shell.php';

adm_boot();

// ---------------- POST eylemleri ----------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $act = (string)($_POST['act'] ?? '');
    $back = (string)($_POST['back'] ?? 'ozet');
    if (!isset(adm_views()[$back])) $back = 'ozet';
    if (!csrf_ok()) { flash('err', 'Oturum doğrulaması başarısız (CSRF). Sayfayı yenileyip tekrar dene.'); redirect_to($back); }
    if ($act === 'login') {
        try { $err = login_try((string)($_POST['pass'] ?? '')); }
        catch (Throwable $e) { $err = $e->getMessage(); }
        if ($err === null) audit('login');
        elseif ($err === '__2fa__') flash('ok', twofa_mode() === 'telegram' ? "Telegram'a 6 haneli kod gönderildi." : 'Doğrulayıcı uygulamadaki 6 haneli kodu yaz.');
        else { flash('err', $err); audit('login_fail', $err, false); }
        redirect_to('ozet');
    }
    if ($act === 'login2') {
        $err = twofa_finish((string)($_POST['code'] ?? ''));
        if ($err === null) { login_finalize(); audit('login', 'iki aşamalı'); }
        else { flash('err', $err); audit('login2_fail', $err, false); }
        redirect_to('ozet');
    }
    if ($act === 'hash') {
        if (admin_hash() !== '') redirect_to('ozet');
        $p = (string)($_POST['pass'] ?? '');
        if (mb_strlen($p) < 10) flash('err', 'Şifre en az 10 karakter olmalı.');
        else $_SESSION['hash_out'] = password_hash($p, PASSWORD_DEFAULT);
        redirect_to('ozet');
    }
    if (!adm_authed()) { flash('err', 'Önce giriş yap.'); redirect_to('ozet'); }

    try {
        switch ($act) {
            case 'logout':
                audit('logout');
                $_SESSION = [];
                session_regenerate_id(true);
                flash('ok', 'Çıkış yapıldı.');
                redirect_to('ozet');
            case 'health_run':
                $res = health_run();
                $bad = array_filter($res, fn($r) => !$r['ok']);
                flash($bad ? 'err' : 'ok', $bad ? count($bad) . ' adreste sorun var.' : 'Tüm adresler sağlıklı (' . count($res) . ').');
                break;
            case 'backup_now':
                $r = backup_create();
                flash('ok', 'Yedek alındı: ' . basename($r['file']) . ' (' . $r['tables'] . ' tablo, ' . nf($r['rows']) . ' satır, ' . fmt_bytes((float)$r['size']) . ').');
                break;
            case 'log_clear':
                $f = (string)($_POST['file'] ?? '');
                if (!in_array($f, error_log_files(), true)) throw new RuntimeException('Bu günlük dosyası listede yok.');
                if (file_put_contents($f, '') === false) throw new RuntimeException('Günlük temizlenemedi (yazma izni yok): ' . $f);
                flash('ok', 'Günlük temizlendi: ' . $f);
                break;
            case 'cache_purge':
                cache_purge_header();
                flash('ok', 'LiteSpeed önbelleğine "tümünü temizle" komutu gönderildi. Kelime Bulucu sayfaları bir sonraki istekte yeniden üretilecek.');
                break;
            case 'gsc_refresh':
                setting_del('gsc:');
                setting_del('gsc_sitemaps:');
                setting_del('ga4:');
                setting_del('gtok_err:');
                gsc_dashboard(true);
                flash('ok', 'Google verisi yenilendi.');
                break;
            case 'inspect_run':
                $r = inspect_run(20);
                if ($r['error'] !== null) flash('err', 'Denetim yarıda kaldı: ' . $r['done'] . '/' . $r['total'] . ' adres tamamlandı.' . "\nHata: " . $r['error']);
                elseif ($r['total'] === 0) flash('ok', 'Denetlenecek adres yok: hepsi son 7 günde denetlendi (' . $r['skipped'] . ' adres).');
                else flash('ok', $r['done'] . ' adres denetlendi. Bugün kullanılan kota: ' . inspect_quota_used() . '/' . (int)cfg('INSPECT_DAILY_QUOTA', 2000) . '.');
                break;
            case 'pass_change':
                $cur = (string)($_POST['current'] ?? ''); $new = (string)($_POST['new'] ?? ''); $new2 = (string)($_POST['new2'] ?? '');
                if (login_fail_count() >= 5) throw new RuntimeException('Çok fazla hatalı deneme. 15 dakika sonra tekrar dene.');
                if (!password_verify($cur, admin_hash())) { login_fail_add(); throw new RuntimeException('Mevcut şifre yanlış.'); }
                if (mb_strlen($new) < 10) throw new RuntimeException('Yeni şifre en az 10 karakter olmalı.');
                if ($new !== $new2) throw new RuntimeException('Yeni şifreler birbirini tutmuyor.');
                if ($new === $cur) throw new RuntimeException('Yeni şifre eskisiyle aynı.');
                setting_set('admin_pass_hash', password_hash($new, PASSWORD_DEFAULT));
                $_SESSION['pv'] = pass_ver_bump();
                session_regenerate_id(true);
                flash('ok', 'Şifre değişti. Öbür cihazlardaki oturumlar kapandı.' . (cfg('ADMIN_PASS_RESET') ? " Not: config.php'de ADMIN_PASS_RESET açık; kaldırmazsan yeni şifre geçerli olmaz." : ''));
                break;
            case 'sessions_end':
                $_SESSION['pv'] = pass_ver_bump();
                session_regenerate_id(true);
                flash('ok', 'Bu oturum dışındaki bütün oturumlar kapatıldı.');
                break;
            case 'backup_tg':
                $bl = backup_list();
                if (!$bl) throw new RuntimeException('Gönderilecek yedek yok.');
                [$ok, $err] = notify_document(priv_dir('yedek') . '/' . $bl[0]['file'], 'okutan.org veritabanı yedeği · ' . $bl[0]['file']);
                flash($ok ? 'ok' : 'err', $ok ? "Son yedek Telegram'a gönderildi: " . $bl[0]['file'] : 'Gönderilemedi: ' . $err);
                break;
            case 'duyuru_save':
                $text = trim((string)($_POST['text'] ?? ''));
                $link = trim((string)($_POST['link'] ?? ''));
                $until = preg_match('~^\d{4}-\d{2}-\d{2}$~', (string)($_POST['until'] ?? '')) ? (string)$_POST['until'] : '';
                if ($text === '' || mb_strlen($text) > 160) throw new RuntimeException('Duyuru metni 1–160 karakter olmalı.');
                if ($link !== '' && !preg_match('~^(/[^\s]*|https://[^\s]+)$~', $link)) throw new RuntimeException('Bağlantı / ile başlamalı (site içi) ya da https:// olmalı.');
                duyuru_write(['active' => true, 'id' => substr(md5($text . $link . microtime()), 0, 8), 'text' => $text, 'link' => $link,
                    'linkText' => mb_substr(trim((string)($_POST['linkText'] ?? '')), 0, 30), 'until' => $until, 'at' => now()]);
                flash('ok', 'Duyuru yayında. Ziyaretçiler bir sonraki sayfa açılışında görür.');
                break;
            case 'duyuru_off':
                $d = duyuru_read(); $d['active'] = false; duyuru_write($d);
                flash('ok', 'Duyuru kaldırıldı.');
                break;
            case 'indexnow_send':
                $urls = array_values(array_unique(array_filter(array_map('trim', preg_split('~\R~', (string)($_POST['urls'] ?? ''))),
                    fn($u) => strpos($u, site_url() . '/') === 0)));
                if (!$urls) throw new RuntimeException('Gönderilecek adres yok (yalnızca ' . site_url() . '/ ile başlayan adresler).');
                [$code, $err] = indexnow_send(array_slice($urls, 0, 10000));
                setting_set('indexnow_last', json_encode(['at' => now(), 'n' => count($urls), 'code' => $code, 'err' => $err]));
                if ($code === 200 || $code === 202) flash('ok', count($urls) . ' adres IndexNow\'a bildirildi (HTTP ' . $code . '). Bing ve Yandex birkaç gün içinde tarar.');
                else flash('err', 'IndexNow yanıtı: HTTP ' . $code . ($err !== '' ? ' — ' . $err : '') . '. 403 ise anahtar dosyası (kökteki ' . INDEXNOW_KEY . '.txt) sunucuda olmalı.');
                break;
            case 'twofa_tg':
            case 'twofa_off':
                if (!password_verify((string)($_POST['pass'] ?? ''), admin_hash())) { login_fail_add(); throw new RuntimeException('Şifre yanlış.'); }
                if ($act === 'twofa_tg') {
                    if (!notify_enabled()) throw new RuntimeException("Önce Telegram'ı kur (Bildirimler).");
                    [$ok, $err] = notify_now('okutan.org yönetim: iki aşamalı giriş Telegram ile açıldı. Bundan sonra girişte buraya kod gelecek.');
                    if (!$ok) throw new RuntimeException('Telegram mesajı gönderilemedi: ' . $err);
                    setting_set('2fa_mode', 'telegram');
                    flash('ok', "İki aşamalı giriş açık: girişte Telegram'a kod gelecek.");
                    $act = 'twofa_on';
                } else {
                    setting_set('2fa_mode', ''); setting_del('totp_secret');
                    flash('ok', 'İki aşamalı giriş kapatıldı.');
                }
                break;
            case 'twofa_totp_start':
                if (!password_verify((string)($_POST['pass'] ?? ''), admin_hash())) { login_fail_add(); throw new RuntimeException('Şifre yanlış.'); }
                $_SESSION['totp_new'] = b32_encode(random_bytes(20));
                flash('ok', 'Uygulamaya anahtarı ekle, sonra gösterdiği 6 haneli kodu yaz.');
                break;
            case 'twofa_totp_confirm':
                $sec = (string)($_SESSION['totp_new'] ?? '');
                if ($sec === '') throw new RuntimeException('Önce kurulumu başlat.');
                if (!totp_verify($sec, (string)($_POST['code'] ?? ''))) throw new RuntimeException('Kod tutmadı; telefonun saatinin doğru olduğundan emin ol ve yeni kodu dene.');
                setting_set('totp_secret', $sec); setting_set('2fa_mode', 'totp'); unset($_SESSION['totp_new']);
                flash('ok', 'İki aşamalı giriş açık: girişte doğrulayıcı uygulamadaki kod sorulacak.');
                $act = 'twofa_on';
                break;
            case 'tg_hook':
                [$ok, $err] = tg_set_webhook();
                flash($ok ? 'ok' : 'err', $ok ? 'Telegram düğmeleri etkin: uyarılardaki "Gizle / Sustur" düğmeleri artık çalışır.' : 'Etkinleştirilemedi: ' . $err);
                break;
            case 'restore_test':
                $r = restore_test();
                flash($r['ok'] ? 'ok' : 'err', $r['msg']);
                break;
            case 'tg_find':
                [$id, $why] = tg_find_chat();
                if ($id === null) flash('err', $why);
                else {
                    [$ok, $err] = notify_now('okutan.org yönetim paneli bağlandı. Bildirimler bu sohbete gelecek.');
                    flash($ok ? 'ok' : 'err', 'Sohbet bulundu' . ($why !== '' ? ' (' . $why . ')' : '') . ($ok ? '; deneme mesajı gönderildi.' : '; ama mesaj gönderilemedi: ' . $err));
                }
                break;
            case 'tg_test':
                [$ok, $err] = notify_now('okutan.org yönetim paneli: deneme mesajı (' . date('d.m.Y H:i') . ')');
                flash($ok ? 'ok' : 'err', $ok ? 'Deneme mesajı gönderildi.' : 'Gönderilemedi: ' . $err);
                break;
            case 'report_send':
                if (($png = report_png(7)) !== null) { notify_photo($png, 'okutan.org · son 7 gün'); @unlink($png); }
                [$ok, $err] = notify_now(weekly_report());
                flash($ok ? 'ok' : 'err', $ok ? 'Haftalık rapor gönderildi.' : 'Gönderilemedi: ' . $err);
                break;
            case 'note_add':
            case 'note_update':
                $text = trim((string)($_POST['text'] ?? ''));
                $pri = max(1, min(3, (int)($_POST['priority'] ?? 2)));
                $due = preg_match('~^\d{4}-\d{2}-\d{2}$~', (string)($_POST['due'] ?? '')) ? $_POST['due'] : null;
                if ($text === '') throw new RuntimeException('Not metni boş olamaz.');
                if ($act === 'note_add') { q('INSERT INTO adm_notes (text, priority, due, created_at) VALUES (?, ?, ?, ?)', [mb_substr($text, 0, 2000), $pri, $due, now()]); flash('ok', 'Not eklendi.'); }
                else { q('UPDATE adm_notes SET text = ?, priority = ?, due = ? WHERE id = ?', [mb_substr($text, 0, 2000), $pri, $due, (int)($_POST['id'] ?? 0)]); flash('ok', 'Not kaydedildi.'); }
                break;
            case 'note_toggle':
                q('UPDATE adm_notes SET done = 1 - done, done_at = IF(done = 1, NULL, ?) WHERE id = ?', [now(), (int)($_POST['id'] ?? 0)]);
                break;
            case 'note_delete':
                q('DELETE FROM adm_notes WHERE id = ?', [(int)($_POST['id'] ?? 0)]);
                flash('ok', 'Not silindi.');
                break;
            default:
                flash('err', 'Bilinmeyen eylem: ' . $act);
        }
        audit($act, isset($_POST['id']) ? 'kayıt #' . (int)$_POST['id'] : ($act === 'duyuru_save' ? mb_substr((string)($_POST['text'] ?? ''), 0, 120) : ''));
    } catch (Throwable $e) {
        adm_log("act $act: " . get_class($e) . ': ' . $e->getMessage());
        audit($act, mb_substr($e->getMessage(), 0, 200), false);
        flash('err', ($e instanceof GoogleError ? google_reason_tr($e) : $e->getMessage()));
    }
    redirect_to($back, array_filter(['tab' => (string)($_POST['tab'] ?? '')]));
}

// ---------------- CSV ----------------
if (isset($_GET['csv'])) {
    if (!adm_authed()) { http_response_code(403); exit; }
    try {
        $gun = max(1, min(400, (int)($_GET['gun'] ?? 30)));
        $from = day_add(today(), -($gun - 1)); $to = today();
        switch ((string)$_GET['csv']) {
            case 'gunluk':
                $r = [];
                foreach (st_series('pv', $from, $to) as $d => [$n, $u]) $r[] = [$d, $n, $u];
                csv_send("gunluk-$from-$to.csv", ['gün', 'görüntüleme', 'tekil'], $r);
            case 'boyut':
                $dim = (string)($_GET['dim'] ?? 'page');
                if (!isset($GLOBALS['DIM_TR'][$dim]) && !in_array($dim, ['entry', 'flow'], true)) throw new RuntimeException('Bilinmeyen boyut.');
                csv_send("$dim-$from-$to.csv", [$dim, 'sayı'], array_map(fn($x) => [$x['val'], $x['n']], st_dim($dim, $from, $to, 500)));
            case 'olay':
                csv_send("olaylar-$from-$to.csv", ['olay', 'sayı', 'tekil'], array_map(fn($e) => [event_tr($e['metric']), $e['n'], $e['u']], st_events($from, $to)));
            case 'gsc':
                $d = gsc_dashboard();
                $what = in_array($_GET['d'] ?? '', ['queries', 'pages', 'opps', 'countries', 'devices'], true) ? $_GET['d'] : 'queries';
                csv_send("google-$what.csv", ['anahtar', 'ikinci', 'tıklama', 'gösterim', 'tıklama oranı', 'ortalama sıra'],
                    array_map(fn($r) => [$r['keys'][0], $r['keys'][1] ?? '', $r['clicks'], $r['impressions'], round($r['ctr'] * 100, 2), round($r['position'], 1)], $d[$what]));
            case 'jshata':
                csv_send('js-hatalari.csv', ['mesaj', 'dosya', 'satır', 'sayı', 'ilk', 'son', 'son sayfa', 'tarayıcı', 'sistem'],
                    array_map(fn($e) => [$e['msg'], $e['src'], $e['line'], $e['n'], $e['first_seen'], $e['last_seen'], $e['last_path'], $e['last_br'], $e['last_os']], js_errors(1000)));
        }
        throw new RuntimeException('Bilinmeyen CSV.');
    } catch (Throwable $e) {
        flash('err', 'CSV hazırlanamadı: ' . ($e instanceof GoogleError ? google_reason_tr($e) : $e->getMessage()));
        redirect_to('trafik');
    }
}

// ---------------- AJAX ve indirme ----------------
if (isset($_GET['ajax'])) {
    header('Content-Type: application/json; charset=utf-8');
    if (!adm_authed()) { http_response_code(403); exit('{"ok":false,"error":"auth"}'); }
    try {
        if ($_GET['ajax'] === 'online') {
            $o = st_online();
            foreach ($o['devs'] as &$d) $d['dev'] = val_tr('dev', $d['dev']);
            unset($d);
            try { $o['alerts'] = alert_counts(); } catch (Throwable $e) { $o['alerts'] = null; }
            echo json_encode(['ok' => true] + $o, JSON_UNESCAPED_UNICODE);
        } elseif ($_GET['ajax'] === 'feed') {
            echo json_encode(['ok' => true, 'rows' => feed_rows(max(0, (int)($_GET['after'] ?? 0)), 25)], JSON_UNESCAPED_UNICODE);
        } elseif ($_GET['ajax'] === 'rapor_png') {
            $png = report_png(7);
            if (!$png) { http_response_code(404); exit; }
            header('Content-Type: image/png'); header('Cache-Control: no-store'); readfile($png); @unlink($png); exit;
        } else { http_response_code(404); echo '{"ok":false}'; }
    } catch (Throwable $e) {
        adm_log('ajax: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}
if (isset($_GET['dl'])) {
    if (!adm_authed()) { http_response_code(403); exit; }
    $name = basename((string)$_GET['dl']);
    $d = priv_dir('yedek');
    if (!$d || !preg_match('~^okutan-\d{8}-\d{6}\.sql\.gz$~', $name) || !is_file($d . '/' . $name)) { http_response_code(404); exit('Yedek bulunamadı.'); }
    audit('backup_dl', $name);
    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize($d . '/' . $name));
    readfile($d . '/' . $name);
    exit;
}

// ---------------- Giriş / kurulum ----------------
if (!adm_authed()) {
    page_head('Giriş', '', false);
    $hashOut = $_SESSION['hash_out'] ?? null;
    unset($_SESSION['hash_out']);
    if (!cfg_file_exists() || admin_hash() === '') {
        echo '<section class="card narrow"><h1>Panel kurulumu</h1>';
        if (!cfg_file_exists()) echo '<p><code>admin/config.php</code> yok. <code>admin/config.example.php</code> dosyasını <code>config.php</code> adıyla kopyalayıp doldur.</p>';
        echo '<p>Panel şifresi henüz ayarlı değil. Aşağıya bir şifre yaz; panel onun <b>hash</b>\'ini üretir (hiçbir yere kaydetmez). Çıkan satırı <code>admin/config.php</code> içine yapıştır.</p>';
        if ($hashOut) echo '<p>config.php içine:</p><pre class="code">\'ADMIN_PASS_HASH\' => \'' . h($hashOut) . '\',</pre>';
        echo form_open('hash') . '<label>Yeni şifre (en az 10 karakter)<input type="password" name="pass" minlength="10" required autocomplete="new-password"></label><button class="btn" type="submit">Hash üret</button></form></section>';
    } elseif (!empty($_SESSION['pend']) && $_SESSION['pend']['at'] > time() - 300) {
        echo '<section class="card narrow"><h1>İkinci adım</h1><p class="small">' . ($_SESSION['pend']['mode'] === 'telegram' ? "Telegram'a gelen 6 haneli kodu yaz." : 'Doğrulayıcı uygulamadaki (Google Authenticator, Microsoft Authenticator…) 6 haneli kodu yaz.') . '</p>'
            . form_open('login2') . '<label>Kod<input name="code" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus autocomplete="one-time-code"></label><button class="btn" type="submit">Doğrula</button></form>'
            . '<p class="muted small">Kod 5 dakika geçerli. Erişimini kaybettiysen: config.php → ADMIN_PASS_RESET.</p></section>';
    } else {
        echo '<section class="card narrow"><h1>Yönetim paneli</h1>' . form_open('login')
            . '<label>Şifre<input type="password" name="pass" required autofocus autocomplete="current-password"></label><button class="btn" type="submit">Giriş</button></form></section>';
    }
    page_foot();
    exit;
}

// ---------------- Ekranlar ----------------
$view = (string)($_GET['view'] ?? 'ozet');
$views = adm_views();
if (!isset($views[$view])) { http_response_code(404); $view = 'ozet'; flash('err', 'Böyle bir ekran yok.'); }
$GLOBALS['adm_view'] = $view;
page_head($views[$view], $view);
try {
    require __DIR__ . '/views/' . $view . '.php';
} catch (Throwable $e) {
    echo err_box($e, 'Ekran yüklenemedi');
}
page_foot();
