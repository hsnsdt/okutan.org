<?php
// Özet (pano): dönem seçimi (?p=1|7|30|90), durum şeridi, KPI kartları, eğilim grafiği (önceki dönemle), kaynaklar / cihazlar / ülkeler,
// oyunlar, sayfalar (en çok ve yükselenler), saatlere göre, şu an sitede, dikkat isteyenler, canlı akış, indirmeler, GA4.
// Bloklar data-blok ile gizlenip sıralanabilir (panel.js, localStorage ozet_duzen).
declare(strict_types=1);
if (!defined('ADM_DIR')) exit; // yalnızca admin/index.php içinden
$P = pano_period((string)($_GET['p'] ?? '7'));
$t = today(); $y = day_add($t, -1); $H = (int)date('G');
$one = $P['n'] === 1;

// Google tıklamaları (bağlıysa; veri 2-3 gün geriden gelir)
$gd = null; $gErr = null;
if (gkey_status()['ok']) { try { $gd = gsc_daily(); } catch (Throwable $e) { $gErr = google_reason_tr($e); } }
$gsum = function (string $a, string $b) use ($gd): ?float {
    if ($gd === null) return null;
    $s = 0; $any = false;
    foreach ($gd as $d => $v) if ($d >= $a && $d <= $b) { $s += $v[0]; $any = true; }
    return $any ? $s : null;
};
$att = []; $attErr = null;
try { $att = attention_items(); } catch (Throwable $e) { $attErr = $e; }
?>
<div class="pano-h">
  <div>
    <h1>Özet</h1>
    <p class="muted"><?= h(selam()) ?> · <?= h(tr_gun_uzun($t)) ?> · saat <?= date('H:i') ?></p>
  </div>
  <div class="pano-tools">
    <nav class="seg" aria-label="Dönem"><?php foreach (PANO_DONEM as $k => $l): ?><a href="./?view=ozet&amp;p=<?= h($k) ?>"<?= $k === $P['p'] ? ' aria-current="page"' : '' ?>><?= h($l) ?></a><?php endforeach ?></nav>
    <button class="btn ghost small" type="button" id="duzenBtn" aria-expanded="false" title="Blokları gizle ya da sırala">Düzenle</button>
  </div>
</div>
<div id="duzenPanel" class="card" hidden><h2>Özeti düzenle</h2><p class="muted small">Blokları gizle ya da sırala; bu tarayıcıda saklanır.</p><ul class="duzen" id="duzenListe"></ul><button class="btn ghost small" type="button" id="duzenSifirla">Varsayılana dön</button></div>
<?php if ($attErr) echo err_box($attErr, 'Dikkat listesi okunamadı'); ?>

<div id="bloklar">
<?php
// ---------------- Durum şeridi ----------------
try {
    $hT = st_hours($t); $hY = st_hours($y);
    $todayPv = st_sum('pv', $t, $t)[0];
    $sofarY = array_sum(array_slice($hY, 0, $H + 1));
    $sofarT = array_sum(array_slice($hT, 0, $H + 1));
    $bk = null; try { $bl = backup_list(); $bk = $bl ? $bl[0]['time'] : null; } catch (Throwable $e) { /* yedek klasörü yok: aşağıda "yok" yazar */ }
    $cronBad = 0; try { foreach (cron_status() as $c) if ($c['stale'] || $c['status'] === 'error') $cronBad++; } catch (Throwable $e) { $cronBad = -1; }
?>
<div class="strip" data-blok="durum" data-ad="Durum şeridi">
  <div class="live"><div class="sl">Şu an sitede</div><div class="sv" data-live-n>…</div><div class="sl">son 5 dakika · 20 sn'de yenilenir</div></div>
  <div><div class="sl">Bugün görüntüleme</div><div class="sv"><?= nf($todayPv) ?></div><div class="sl"><?= delta_html($sofarT, $sofarY) ?> dün bu saate göre (<?= nf($sofarY) ?>)</div></div>
  <a href="#dikkat" class="<?= $att ? 'bad' : 'good' ?>"><div class="sl">Dikkat isteyen</div><div class="sv"><?= $att ? count($att) : '✓' ?></div><div class="sl"><?= $att ? 'aşağıda listelendi' : 'her şey yolunda' ?></div></a>
  <a href="./?view=sistem" class="<?= $cronBad > 0 || !$bk || $bk < time() - 26 * 3600 ? 'warnc' : '' ?>"><div class="sl">Sistem</div><div class="sv sm"><?= $bk ? 'Yedek ' . h(tr_ago(date('Y-m-d H:i:s', $bk))) : 'Yedek yok' ?></div><div class="sl"><?= $cronBad < 0 ? 'cron durumu okunamadı' : ($cronBad ? $cronBad . ' zamanlanmış görevde sorun' : 'zamanlanmış görevler yolunda') ?></div></a>
</div>
<?php } catch (Throwable $e) { echo err_box($e, 'Durum şeridi'); } ?>

<?php
// ---------------- KPI kartları ----------------
try {
    [$pv, $u] = st_sum('pv', $P['from'], $P['to']); [$ppv, $pu] = st_sum('pv', $P['pfrom'], $P['pto']);
    [, $eng] = st_sum('ev_engaged', $P['from'], $P['to']); [, $peng] = st_sum('ev_engaged', $P['pfrom'], $P['pto']);
    [$gs] = st_sum_like('ev_basla_', $P['from'], $P['to']); [$pgs] = st_sum_like('ev_basla_', $P['pfrom'], $P['pto']);
    [$dl] = st_sum_like('dl_kelimeler', $P['from'], $P['to']); [$pdl] = st_sum_like('dl_kelimeler', $P['pfrom'], $P['pto']);
    $er = $u ? $eng / $u * 100 : 0; $per = $pu ? $peng / $pu * 100 : 0;
    $gc = $gsum($P['from'], $P['to']); $pgc = $gsum($P['pfrom'], $P['pto']);
    $ser = st_series('pv', $P['from'], $P['to']);
    $sp = fn(array $v) => $one ? '' : spark($v);
    // Bugün: görüntüleme dünün aynı saatine kadarıyla, öbürleri dünün tamamıyla karşılaştırılır (alt yazıda belirtilir)
    $dpv = $one ? delta_html($sofarT, $sofarY) : delta_html($pv, $ppv);
?>
<div class="kcs" data-blok="kpi" data-ad="Ana göstergeler">
  <?= kpi_card('goz', 'Görüntüleme', nf($pv), $dpv, $one ? 'dün bu saate göre' : $P['plabel'], $one ? spark(array_slice($hT, 0, $H + 1)) : $sp(array_column($ser, 0)), './?view=trafik') ?>
  <?= kpi_card('kisi', 'Ziyaretçi', nf($u), $one ? '' : delta_html($u, $pu), $one ? 'dün ' . nf($pu) : 'günlük tekiller', $sp(array_column($ser, 1)), './?view=trafik') ?>
  <?= kpi_card('etkin', 'Etkin ziyaret', '%' . nf($er, 1), $one ? '' : delta_html($er, $per), $one ? 'dün %' . nf($per, 1) : '1 dk+ kalan ziyaretçi', '', './?view=trafik') ?>
  <?= kpi_card('oyunlar', 'Oyun başlatıldı', nf($gs), $one ? '' : delta_html($gs, $pgs), $one ? 'dün ' . nf($pgs) : 'bütün oyunlar', $sp(st_series_like('ev_basla_', $P['from'], $P['to'])), './?view=oyunlar') ?>
  <?= kpi_card('indir', 'Kelimeler indirme', nf($dl), $one ? '' : delta_html($dl, $pdl), $one ? 'dün ' . nf($pdl) : 'Android', $sp(st_series_like('dl_kelimeler', $P['from'], $P['to'])), './?view=oyunlar') ?>
  <?= $gd !== null
      ? kpi_card('google', 'Google tıklama', $gc === null ? '—' : nf($gc), $gc !== null && $pgc !== null && !$one ? delta_html($gc, $pgc) : '', $gc === null ? 'veri 2-3 gün geriden' : ($one ? '' : 'Search Console'), '', './?view=google')
      : kpi_card('google', 'Google tıklama', '—', '', $gErr ? 'hata: ' . h(mb_substr($gErr, 0, 40)) : 'bağlı değil', '', './?view=google', 'off') ?>
</div>
<?php } catch (Throwable $e) { echo err_box($e, 'Göstergeler okunamadı'); } ?>

<?php
// ---------------- Eğilim grafiği ----------------
try {
    if ($one) {
        $cur = array_slice($hT, 0, $H + 1); $prev = $hY;
        $labels = array_map(fn($h) => sprintf('%02d:00', $h), range(0, 23));
        // Bugünün kalan saatleri çizilmez: önceki gün tam, bugün şimdiye kadar
        $chart = trend_chart(array_pad($cur, count($cur), 0), array_slice($prev, 0, count($cur)), array_slice($labels, 0, count($cur)), 'Bugün', 'Dün', true);
        $title = 'Saat saat görüntüleme'; $note = 'Bugün şimdiye kadar, dünün aynı saatleriyle';
    } else {
        $c = st_series('pv', $P['from'], $P['to']); $p = st_series('pv', $P['pfrom'], $P['pto']);
        $chart = trend_chart(array_column($c, 0), array_column($p, 0), array_map('lbl_dm', array_keys($c)), 'Bu dönem', 'Önceki dönem', true);
        $title = 'Günlük görüntüleme'; $note = 'Kesikli çizgi önceki ' . $P['n'] . ' gün; son gün sürüyor';
    }
?>
<section class="card" data-blok="trend" data-ad="Eğilim grafiği">
  <div class="ch"><h2><?= h($title) ?></h2><span class="muted small"><?= h($note) ?></span><a class="more" href="./?view=trafik">Trafik →</a></div>
  <?= $chart ?>
</section>
<?php } catch (Throwable $e) { echo err_box($e, 'Grafik çizilemedi'); } ?>

<?php
// ---------------- Kaynaklar, cihazlar, ülkeler ----------------
try {
    $refs = dim_compare('ref', $P, 6); $refT = dim_total('ref', $P['from'], $P['to']);
    $devs = st_dim('dev', $P['from'], $P['to'], 5); $segs = st_dim('seg', $P['from'], $P['to'], 2);
    $ccs = dim_compare('cc', $P, 6); $ccT = dim_total('cc', $P['from'], $P['to']);
?>
<div class="grid3" data-blok="kaynak" data-ad="Kaynaklar, cihazlar ve ülkeler">
  <section class="card"><div class="ch"><h2>Nereden geliyorlar?</h2></div>
    <?= meter_list(array_map(fn($r) => [h(ref_ad($r[0])), $r[1], $r[2], null], $refs), $refT) ?></section>
  <section class="card"><div class="ch"><h2>Cihaz</h2></div>
    <?= stack_bar(array_map(fn($r) => [val_tr('dev', $r['val']), (int)$r['n']], $devs)) ?>
    <h3>Yeni / geri dönen</h3>
    <?= stack_bar(array_map(fn($r) => [$r['val'] === 'new' ? 'Yeni' : 'Geri dönen', (int)$r['n']], $segs)) ?></section>
  <section class="card"><div class="ch"><h2>Ülke</h2><span class="muted small">saat diliminden</span></div>
    <?= meter_list(array_map(fn($r) => [h(val_tr('cc', $r[0])), $r[1], $r[2], null], $ccs), $ccT) ?></section>
</div>
<?php } catch (Throwable $e) { echo err_box($e, 'Kaynaklar okunamadı'); } ?>

<?php
// ---------------- Oyunlar ----------------
try {
    $gc1 = game_event_stats($P['from'], $P['to']); $gc0 = game_event_stats($P['pfrom'], $P['pto']);
    uksort($gc1, fn($a, $b) => ($gc1[$b]['ev']['basla'][0] + $gc1[$b]['ev']['bitir'][0]) <=> ($gc1[$a]['ev']['basla'][0] + $gc1[$a]['ev']['bitir'][0]) ?: $gc1[$b]['pv'] <=> $gc1[$a]['pv']);
?>
<section class="card" data-blok="oyunlar" data-ad="Oyunlar">
  <div class="ch"><h2>Oyunlar</h2><span class="muted small"><?= h($P['label']) ?> · <?= h($P['plabel']) ?></span><a class="more" href="./?view=oyunlar">Ayrıntı →</a></div>
  <div class="tw"><table class="gtab">
    <thead><tr><th>Oyun</th><th class="r">Başlatılan</th><th class="r">Biten</th><th class="r">Bitirme</th><th class="r">Online masa</th><th class="r">Sayfa görüntüleme</th></tr></thead>
    <tbody><?php foreach ($gc1 as $k => $g): $g0 = $gc0[$k]; $bs = $g['ev']['basla'][0]; $bt = $g['ev']['bitir'][0]; ?>
      <tr><td><a href="./?view=oyun&amp;k=<?= h($k) ?>"><b><?= h(GAMES[$k][0]) ?></b></a></td>
        <td class="r"><?= $bs ? nf($bs) . ' ' . delta_html($bs, $g0['ev']['basla'][0]) : '<span class="muted">—</span>' ?></td>
        <td class="r"><?= $bt ? nf($bt) . ' ' . delta_html($bt, $g0['ev']['bitir'][0]) : '<span class="muted">—</span>' ?></td>
        <td class="r"><?php if ($bs && $bt): $pc = min(100, $bt / $bs * 100); ?><span class="minibar" title="%<?= nf($pc) ?>"><span style="width:<?= round($pc) ?>%"></span></span> %<?= nf($pc) ?><?php else: ?><span class="muted">—</span><?php endif ?></td>
        <td class="r"><?= $g['ev']['masa'][0] ? nf($g['ev']['masa'][0]) : '<span class="muted">—</span>' ?></td>
        <td class="r"><?= nf($g['pv']) ?> <?= delta_html($g['pv'], $g0['pv']) ?></td></tr>
    <?php endforeach ?></tbody></table></div>
  <p class="muted small">Sudoku ve Gizli Kelime'de "biten" günün bulmacasını çözenlerdir; başlatma sayılmaz.</p>
</section>
<?php } catch (Throwable $e) { echo err_box($e, 'Oyunlar okunamadı'); } ?>

<?php
// ---------------- Sayfalar ----------------
try {
    $pg = dim_compare('page', $P, 10); $pgT = dim_total('page', $P['from'], $P['to']);
    // Yükselenler: önceki döneme göre en çok artan (en az 20 görüntüleme)
    $all = []; foreach (rows('SELECT val, SUM(n) n FROM stats_dim WHERE dim = \'page\' AND day BETWEEN ? AND ? GROUP BY val', [$P['from'], $P['to']]) as $r) $all[$r['val']] = [(int)$r['n'], 0];
    foreach (rows('SELECT val, SUM(n) n FROM stats_dim WHERE dim = \'page\' AND day BETWEEN ? AND ? GROUP BY val', [$P['pfrom'], $P['pto']]) as $r) { $all[$r['val']] ??= [0, 0]; $all[$r['val']][1] = (int)$r['n']; }
    $mv = []; foreach ($all as $v => [$a, $b]) if (max($a, $b) >= 20 && $a !== $b) $mv[] = [$v, $a, $b, $a - $b];
    usort($mv, fn($x, $y) => $y[3] <=> $x[3]);
    $up = array_slice(array_filter($mv, fn($x) => $x[3] > 0), 0, 5); $down = array_slice(array_reverse(array_filter($mv, fn($x) => $x[3] < 0)), 0, 5);
    $plink = 'sayfa_ad';
?>
<div class="grid2" data-blok="sayfalar" data-ad="Sayfalar">
  <section class="card"><div class="ch"><h2>En çok görüntülenen sayfalar</h2><a class="more" href="./?view=trafik">Tümü →</a></div>
    <?= meter_list(array_map(fn($r) => [$plink($r[0]), $r[1], $r[2], null], $pg), $pgT) ?></section>
  <section class="card"><div class="ch"><h2>Yükselenler ve düşenler</h2><span class="muted small"><?= h($P['plabel']) ?></span></div>
    <?php if (!$up && !$down): ?><p class="muted">Kayda değer değişim yok.</p><?php else: ?>
    <ul class="movers"><?php foreach ($up as [$v, $a, $b, $d]): ?><li class="up"><span class="mv"><?= $plink($v) ?></span><span class="r"><b>+<?= nf($d) ?></b> <span class="muted"><?= nf($b) ?> → <?= nf($a) ?></span></span></li><?php endforeach ?>
    <?php foreach ($down as [$v, $a, $b, $d]): ?><li class="down"><span class="mv"><?= $plink($v) ?></span><span class="r"><b><?= nf($d) ?></b> <span class="muted"><?= nf($b) ?> → <?= nf($a) ?></span></span></li><?php endforeach ?></ul>
    <?php endif ?></section>
</div>
<?php } catch (Throwable $e) { echo err_box($e, 'Sayfalar okunamadı'); } ?>

<div class="grid2" data-blok="canli" data-ad="Şu an sitede ve dikkat isteyenler">
  <section class="card">
    <div class="ch"><h2>Şu an sitede <span class="livedot" aria-hidden="true"></span></h2><span class="big" data-live-n>…</span></div>
    <div data-live-detail><p class="muted small">Yükleniyor…</p></div>
  </section>
  <section class="card" id="dikkat">
    <div class="ch"><h2>Dikkat isteyen işler</h2><?php if ($att): ?><span class="pill bad"><?= count($att) ?></span><?php endif ?></div>
    <?php if (!$att): ?><p class="okline">✓ Her şey yolunda.</p><?php else: ?>
    <ul class="att"><?php foreach ($att as [$lvl, $txt, $v]): ?><li class="<?= h($lvl) ?>"><a href="./?view=<?= h($v) ?>"><?= h($txt) ?></a></li><?php endforeach ?></ul>
    <?php endif ?>
    <?php try { $due = rows('SELECT * FROM adm_notes WHERE done = 0 AND due IS NOT NULL AND due <= ? ORDER BY due, priority', [day_add($t, 3)]);
      if ($due): ?><h3>Vadesi yaklaşan notlar</h3><ul class="att"><?php foreach ($due as $n): ?>
      <li class="<?= $n['due'] < $t ? 'err' : 'warn' ?>"><a href="./?view=notlar"><?= h($n['text']) ?></a> <span class="muted">· <?= tr_date($n['due']) ?></span></li><?php endforeach ?></ul>
    <?php endif; } catch (Throwable $e) { echo err_box($e, 'Notlar okunamadı'); } ?>
  </section>
</div>

<?php
// ---------------- Saatlere göre ----------------
try {
    $hs = array_fill(0, 24, 0);
    foreach (rows('SELECT hour, SUM(n) n FROM stats_hour WHERE day BETWEEN ? AND ? GROUP BY hour', [$P['from'], $P['to']]) as $r) $hs[(int)$r['hour']] = (int)$r['n'];
    $hmax = max(1, max($hs)); $peak = array_search(max($hs), $hs, true);
?>
<section class="card" data-blok="saat" data-ad="Saatlere göre">
  <div class="ch"><h2>Saatlere göre</h2><span class="muted small"><?= h($P['label']) ?> · en yoğun saat <?= sprintf('%02d:00', (int)$peak) ?>–<?= sprintf('%02d:00', ((int)$peak + 1) % 24) ?></span></div>
  <div class="hours"><?php foreach ($hs as $h0 => $n): ?><div class="hb<?= $h0 === $H ? ' now' : '' ?>" data-t="<?= sprintf('%02d:00', $h0) ?>: <?= nf($n) ?> görüntüleme<?= $P['n'] > 1 ? ' (günde ort. ' . nf($n / $P['n']) . ')' : '' ?>"><span style="height:<?= round($n / $hmax * 100, 1) ?>%"></span></div><?php endforeach ?></div>
  <div class="xl"><span>00</span><span>06</span><span>12</span><span>18</span><span>23</span></div>
</section>
<?php } catch (Throwable $e) { echo err_box($e, 'Saat dağılımı okunamadı'); } ?>

<section class="card" data-blok="akis" data-ad="Canlı akış"><div class="ch"><h2>Canlı akış</h2><span class="muted small">son olaylar · 10 sn'de bir</span></div><ul class="feed" id="feed"><li class="muted">Yükleniyor…</li></ul></section>

<section class="card" data-blok="indir" data-ad="Kelimeler indirmeleri"><div class="ch"><h2>Kelimeler (Android) indirmeleri</h2><a class="more" href="./?view=oyunlar">Ayrıntı →</a></div>
<?php try { echo downloads_html(false); } catch (Throwable $e) { echo err_box($e, 'İndirmeler okunamadı'); } ?></section>

<?php if (cfg('GA4_PROPERTY')): ?>
<section class="card" data-blok="ga4" data-ad="Google Analytics"><div class="ch"><h2>Google Analytics</h2><span class="muted small">son 28 gün</span></div>
<?php try { $ga = ga4_summary(); if ($ga): ?>
  <div class="kpis k3">
    <?= kpi('Kullanıcı', nf($ga['cur'][0]) . ' ' . delta_html($ga['cur'][0], $ga['prev'][0])) ?>
    <?= kpi('Oturum', nf($ga['cur'][1]) . ' ' . delta_html($ga['cur'][1], $ga['prev'][1])) ?>
    <?= kpi('Sayfa görüntüleme', nf($ga['cur'][2] ?? 0) . ' ' . delta_html($ga['cur'][2] ?? 0, $ga['prev'][2] ?? 0)) ?>
  </div>
<?php endif; } catch (Throwable $e) { echo '<div class="flash err">' . h(google_reason_tr($e)) . '<br>Servis hesabının e-postasını GA4 mülküne "Görüntüleyici" olarak ekle (Yönetici → Mülk erişim yönetimi).</div>'; } ?>
</section>
<?php endif ?>
</div><!-- #bloklar -->
<p class="muted small foot">Ziyaretçi, günlük tekillerin toplamıdır (çerez kullanılmaz). Etkin ziyaret: sayfada 1 dakikadan uzun kalan tekil ziyaretçilerin oranı. Google verisi 2-3 gün geriden gelir.</p>
