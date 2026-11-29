<?php
// Trafik: birinci taraf istatistik (çerezsiz, yalnızca agregat). Kaynak: kökteki stats.php ← assets/oyunlar.js
// Dönem: 1/7/30/90 gün ya da özel aralık (?from=&to=). Karşılaştırma: aynı uzunluktaki önceki dönem.
// Görünüm parçaları admin/lib/pano.php'de (trend_chart, meter_list, stack_bar, kpi_card); Özet ile aynı dil.
declare(strict_types=1);
if (!defined('ADM_DIR')) exit; // yalnızca admin/index.php içinden
$t = today();
$isDate = fn($d) => is_string($d) && preg_match('~^\d{4}-\d{2}-\d{2}$~', $d) && strtotime($d) !== false;
if ($isDate($_GET['from'] ?? null) && $isDate($_GET['to'] ?? null) && $_GET['from'] <= $_GET['to']) {
    $from = $_GET['from']; $to = min($_GET['to'], $t); $gun = 0;
    $len = (int)round((strtotime($to) - strtotime($from)) / 86400) + 1;
} else {
    $gun = in_array((int)($_GET['gun'] ?? 7), [1, 7, 30, 90], true) ? (int)($_GET['gun'] ?? 7) : 7;
    $to = $t; $from = day_add($t, -($gun - 1)); $len = $gun;
}
$pto = day_add($from, -1); $pfrom = day_add($pto, -($len - 1));
$P = ['from' => $from, 'to' => $to, 'pfrom' => $pfrom, 'pto' => $pto, 'n' => $len];
$plabel = $len === 1 ? 'önceki güne göre' : 'önceki ' . $len . ' güne göre';
$funnel = (array)cfg('FUNNEL', [['pv', 'Sayfa görüntüleyen'], ['ev_engaged', '1 dakikadan uzun kalan'], ['ev_engaged5', '5 dakikadan uzun kalan']]);
$csv = fn(string $q) => '<a class="csv" href="./?csv=' . $q . '&amp;gun=' . max(1, $len) . '" title="CSV olarak indir">CSV</a>';
$donem = tr_date($from) . ($from !== $to ? ' – ' . tr_date($to) : '');
$sp = fn(array $v) => $len > 1 ? spark($v) : '';
?>
<div class="pano-h">
  <div>
    <h1>Trafik</h1>
    <p class="muted"><?= h($donem) ?> · <?= $len ?> gün · karşılaştırma: <?= h(tr_date($pfrom) . ($pfrom !== $pto ? ' – ' . tr_date($pto) : '')) ?></p>
  </div>
  <div class="pano-tools">
    <nav class="seg" aria-label="Dönem"><?php foreach ([1 => 'Bugün', 7 => '7 gün', 30 => '30 gün', 90 => '90 gün'] as $k => $l): ?><a href="./?view=trafik&amp;gun=<?= $k ?>"<?= $k === $gun ? ' aria-current="page"' : '' ?>><?= h($l) ?></a><?php endforeach ?></nav>
    <form method="get" action="./" class="range seg"><input type="hidden" name="view" value="trafik">
      <input type="date" name="from" value="<?= h($from) ?>" max="<?= h($t) ?>" aria-label="Başlangıç"><span class="muted">–</span><input type="date" name="to" value="<?= h($to) ?>" max="<?= h($t) ?>" aria-label="Bitiş">
      <button class="btn small" type="submit">Göster</button></form>
  </div>
</div>

<?php
// ---------------- Göstergeler ----------------
try {
    [$pv, $u] = st_sum('pv', $from, $to); [$ppv, $pu] = st_sum('pv', $pfrom, $pto);
    [, $e1] = st_sum('ev_engaged', $from, $to); [, $pe1] = st_sum('ev_engaged', $pfrom, $pto);
    [, $e5] = st_sum('ev_engaged5', $from, $to); [, $pe5] = st_sum('ev_engaged5', $pfrom, $pto);
    // Yeni / geri dönen: aşağıdaki oran çubuğuyla aynı kaynak (stats_dim seg)
    $seg = fn(string $a, string $b) => array_column(rows("SELECT val, SUM(n) n FROM stats_dim WHERE dim = 'seg' AND day BETWEEN ? AND ? GROUP BY val", [$a, $b]), 'n', 'val');
    $s1 = $seg($from, $to); $s0 = $seg($pfrom, $pto);
    $sn = (int)($s1['new'] ?? 0); $sr = (int)($s1['ret'] ?? 0); $psn = (int)($s0['new'] ?? 0); $psr = (int)($s0['ret'] ?? 0);
    $ser = st_series('pv', $from, $to);
    $pct = fn($a, $b) => $b ? $a / $b * 100 : 0;
    $ppu = $u ? $pv / $u : 0; $pppu = $pu ? $ppv / $pu : 0;
?>
<div class="kcs">
  <?= kpi_card('goz', 'Görüntüleme', nf($pv), delta_html($pv, $ppv), $plabel, $sp(array_column($ser, 0))) ?>
  <?= kpi_card('kisi', 'Ziyaretçi', nf($u), delta_html($u, $pu), $len > 1 ? 'günlük tekiller' : 'bugün', $sp(array_column($ser, 1))) ?>
  <?= kpi_card('trafik', 'Sayfa / ziyaretçi', nf($ppu, 2), delta_html($ppu, $pppu), 'ziyaretçi başına') ?>
  <?= kpi_card('etkin', 'Etkin ziyaret', '%' . nf($pct($e1, $u), 1), delta_html($pct($e1, $u), $pct($pe1, $pu)), '1 dk+ kalan') ?>
  <?= kpi_card('etkin', 'Uzun ziyaret', '%' . nf($pct($e5, $u), 1), delta_html($pct($e5, $u), $pct($pe5, $pu)), '5 dk+ kalan') ?>
  <?= kpi_card('kisi', 'Yeni ziyaretçi', $sn + $sr ? '%' . nf($pct($sn, $sn + $sr)) : '—', $sn + $sr && $psn + $psr ? delta_html($pct($sn, $sn + $sr), $pct($psn, $psn + $psr)) : '', $sn + $sr ? nf($sr) . ' geri dönen' : 'veri yok') ?>
</div>
<?php } catch (Throwable $e) { echo err_box($e, 'Göstergeler okunamadı'); } ?>

<?php
// ---------------- Eğilim ----------------
try {
    if ($len > 1) {
        $cs = st_series('pv', $from, $to); $ps = st_series('pv', $pfrom, $pto);
        $chart = trend_chart(array_column($cs, 0), array_column($ps, 0), array_map('lbl_dm', array_keys($cs)), 'Bu dönem', 'Önceki dönem', $to === $t);
        $title = 'Bu dönem ve önceki dönem';
    } else {
        $hT = st_hours($from); $hY = st_hours($pfrom); $H = $from === $t ? (int)date('G') : 23;
        $chart = trend_chart(array_slice($hT, 0, $H + 1), array_slice($hY, 0, $H + 1), array_map(fn($h) => sprintf('%02d:00', $h), range(0, $H)), tr_date($from), tr_date($pfrom), $from === $t);
        $title = 'Saat saat';
    }
?>
<section class="card">
  <div class="ch"><h2><?= h($title) ?></h2><span class="muted small">görüntüleme · kesikli çizgi karşılaştırma dönemi</span><?= $csv('gunluk') ?></div>
  <?= $chart ?>
</section>
<?php } catch (Throwable $e) { echo err_box($e, 'Grafik çizilemedi'); } ?>

<section class="card">
  <div class="ch"><h2>Uzun dönem</h2>
    <div class="seg mini" data-tabs="uzun" role="tablist" aria-label="Uzun dönem">
      <button type="button" role="tab" data-pane="uzG" aria-selected="true">Günlük</button><button type="button" role="tab" data-pane="uzH" aria-selected="false">Haftalık</button><button type="button" role="tab" data-pane="uzA" aria-selected="false">Aylık</button>
    </div></div>
  <?php try { ?>
  <div id="uzG" role="tabpanel"><p class="muted small">Son 30 gün · açık renk görüntüleme, koyu tekil</p><?= bar_chart(st_series('pv', day_add($t, -29), $t), 'Gün', 'Görüntüleme', 'Tekil', 'lbl_dm') ?></div>
  <div id="uzH" role="tabpanel" hidden><p class="muted small">Son 12 hafta (Pazartesi başlangıçlı)</p><?= bar_chart(st_group(st_series('pv', date('Y-m-d', strtotime($t . ' -' . ((int)date('N') - 1) . ' day -11 week')), $t), 'week'), 'Hafta başı', 'Görüntüleme', 'Tekil', 'lbl_dm') ?></div>
  <div id="uzA" role="tabpanel" hidden><p class="muted small">Son 12 ay</p><?= bar_chart(st_group(st_series('pv', date('Y-m-01', strtotime(date('Y-m-01') . ' -11 month')), $t), 'month'), 'Ay', 'Görüntüleme', 'Tekil', 'lbl_month') ?></div>
  <?php } catch (Throwable $e) { echo err_box($e, 'Uzun dönem'); } ?>
</section>

<?php
// ---------------- Kaynaklar ve sayfalar ----------------
try {
    $refs = dim_compare('ref', $P, 12); $refT = dim_total('ref', $from, $to);
    $pgs = dim_compare('page', $P, 20); $pgT = dim_total('page', $from, $to);
?>
<div class="grid2">
  <section class="card"><div class="ch"><h2>Nereden geliyorlar?</h2><span class="muted small"><?= h($plabel) ?></span><?= $csv('boyut&amp;dim=ref') ?></div>
    <?= meter_list(array_map(fn($r) => [h(ref_ad($r[0])), $r[1], $r[2], null], $refs), $refT) ?></section>
  <section class="card"><div class="ch"><h2>Sayfalar</h2><span class="muted small">ilk 20 · sitede açmak için tıkla</span><?= $csv('boyut&amp;dim=page') ?></div>
    <?= meter_list(array_map(fn($r) => [sayfa_ad($r[0]), $r[1], $r[2], strpos($r[0], '*') === false ? site_url() . $r[0] : null], $pgs), $pgT) ?></section>
</div>
<?php } catch (Throwable $e) { echo err_box($e, 'Kaynaklar okunamadı'); } ?>

<?php
// ---------------- Cihaz, tarayıcı, sistem ----------------
try {
    $devs = st_dim('dev', $from, $to, 5); $segs = st_dim('seg', $from, $to, 2);
    $brs = dim_compare('br', $P, 8); $brT = dim_total('br', $from, $to);
    $oss = dim_compare('os', $P, 8); $osT = dim_total('os', $from, $to);
?>
<div class="grid3">
  <section class="card"><div class="ch"><h2>Cihaz</h2><?= $csv('boyut&amp;dim=dev') ?></div>
    <?= stack_bar(array_map(fn($r) => [val_tr('dev', $r['val']), (int)$r['n']], $devs)) ?>
    <h3>Yeni / geri dönen</h3>
    <?= stack_bar(array_map(fn($r) => [$r['val'] === 'new' ? 'Yeni' : 'Geri dönen', (int)$r['n']], $segs)) ?></section>
  <section class="card"><div class="ch"><h2>Tarayıcı</h2><?= $csv('boyut&amp;dim=br') ?></div>
    <?= meter_list(array_map(fn($r) => [h($r[0] ?: '—'), $r[1], $r[2], null], $brs), $brT) ?></section>
  <section class="card"><div class="ch"><h2>İşletim sistemi</h2><?= $csv('boyut&amp;dim=os') ?></div>
    <?= meter_list(array_map(fn($r) => [h($r[0] ?: '—'), $r[1], $r[2], null], $oss), $osT) ?></section>
</div>
<?php } catch (Throwable $e) { echo err_box($e, 'Cihaz bilgisi okunamadı'); } ?>

<div class="grid2">
  <section class="card"><div class="ch"><h2>Saat ısı haritası</h2><span class="muted small">son 28 gün, ortalama</span></div>
    <?php try { echo heat_html(hour_heat(28)); } catch (Throwable $e) { echo err_box($e, 'Isı haritası'); } ?>
    <p class="muted small">Duyuru ya da yeni oyunu en yoğun saatlerden hemen önce yayınlamak etkili olur.</p></section>
  <section class="card"><div class="ch"><h2>Ülkeler</h2><span class="muted small">saat diliminden</span><?= $csv('boyut&amp;dim=cc') ?></div>
    <?php try { $cc = array_column(st_dim('cc', $from, $to, 200), 'n', 'val'); echo country_grid(array_map('intval', $cc));
      $ccs = dim_compare('cc', $P, 6); echo meter_list(array_map(fn($r) => [h(val_tr('cc', $r[0])), $r[1], $r[2], null], $ccs), dim_total('cc', $from, $to));
    } catch (Throwable $e) { echo err_box($e, 'Ülkeler'); } ?>
    <p class="muted small">Ülke IP'den değil tarayıcının saat diliminden tahmin edilir (VPN ya da yanlış saat ayarında farklı çıkabilir).</p></section>
</div>

<?php
try {
    $lng = dim_compare('lang', $P, 8); $src = dim_compare('src', $P, 10);
?>
<div class="grid2">
  <section class="card"><div class="ch"><h2>Tarayıcı dili</h2><?= $csv('boyut&amp;dim=lang') ?></div>
    <?= meter_list(array_map(fn($r) => [h(val_tr('lang', $r[0])), $r[1], $r[2], null], $lng), dim_total('lang', $from, $to)) ?></section>
  <section class="card"><div class="ch"><h2>Kampanyalar</h2><span class="muted small">utm_source</span><?= $csv('boyut&amp;dim=src') ?></div>
    <?= $src ? meter_list(array_map(fn($r) => [h($r[0]), $r[1], $r[2], null], $src), dim_total('src', $from, $to)) : '<p class="muted">Bu dönemde kampanya bağlantısıyla gelen yok. Paylaştığın bağlantıya <code>?utm_source=instagram</code> gibi bir ek koyarsan burada ayrı görünür.</p>' ?></section>
</div>
<?php } catch (Throwable $e) { echo err_box($e, 'Dil ve kampanyalar'); } ?>

<section class="card">
  <div class="ch"><h2>Yolculuk</h2><span class="muted small"><?= $len ?> gün</span><span class="ch-r"><?= str_replace('>CSV<', '>Giriş CSV<', $csv('boyut&amp;dim=entry')) ?> <?= str_replace('>CSV<', '>Geçiş CSV<', $csv('boyut&amp;dim=flow')) ?></span></div>
  <?php try { $jr = journey($from, $to); $jt = array_sum($jr['entry']); ?>
  <div class="grid3 flat">
    <div><h3>Giriş sayfaları</h3><?php if (!$jr['entry']): ?><p class="muted small">Henüz veri yok.</p><?php else: ?>
      <?= meter_list(array_map(fn($p, $n) => [sayfa_ad((string)$p), (int)$n, null, null], array_keys($jr['entry']), $jr['entry']), $jt, false) ?><?php endif ?></div>
    <div><h3>Sayfadan sayfaya</h3><?php if (!$jr['flows']): ?><p class="muted small">Henüz veri yok.</p><?php else: ?>
      <div class="tw"><table class="small"><tbody><?php foreach ($jr['flows'] as $f): [$a, $b] = array_pad(explode(' → ', $f['val'], 2), 2, ''); ?><tr><td class="path"><?= h($a) ?> <span class="muted">→</span> <?= h($b) ?></td><td class="r"><?= nf($f['n']) ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?></div>
    <div><h3>Çıkış oranı</h3><?php if (!$jr['exit']): ?><p class="muted small">Henüz veri yok.</p><?php else: ?>
      <div class="tw"><table class="small"><thead><tr><th>Sayfa</th><th class="r">Görüntüleme</th><th class="r">Çıkış</th></tr></thead><tbody>
      <?php foreach ($jr['exit'] as $p => $x): ?><tr><td class="path"><?= h($p) ?></td><td class="r"><?= nf($x['pv']) ?></td><td class="r <?= $x['cikis'] > .8 ? 'errtxt' : '' ?>">%<?= nf($x['cikis'] * 100) ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?></div>
  </div>
  <p class="muted small">Çıkış: o sayfadan sonra sitede başka sayfaya geçilmeyen görüntüleme payı. Oyunlarda yüksek çıkış normaldir (oyun aynı sayfada oynanır); ana sayfa ve listelerde yüksekse ziyaretçi aradığını bulamıyor olabilir. Kelime Bulucu alt sayfaları tek satırda toplanır.</p>
  <?php } catch (Throwable $e) { echo err_box($e, 'Yolculuk okunamadı'); } ?>
</section>

<section class="card">
  <div class="ch"><h2>Huni</h2><span class="muted small">tekil ziyaretçi, <?= $len ?> gün</span><?= $csv('olay') ?></div>
  <?php try { $first = null; ?>
  <div class="funnel"><?php foreach ($funnel as $i => [$metric, $label]):
      [, $fu] = st_sum((string)$metric, $from, $to); $first ??= max(1, $fu); $pc = $fu / $first * 100; ?>
    <div class="fs"><div class="fl"><?= $i ? '→ ' : '' ?><?= h($label) ?></div><div class="fb"><span style="width:<?= round(min(100, $pc), 1) ?>%"></span></div><div class="fv"><?= nf($fu) ?> <span class="muted">%<?= nf($pc, $pc < 10 ? 1 : 0) ?></span></div></div>
  <?php endforeach ?></div>
  <?php $ev = st_events($from, $to); if ($ev): ?>
  <details class="tbl"><summary>Tüm olaylar (<?= count($ev) ?>)</summary><div class="tw"><table><thead><tr><th>Olay</th><th class="r">Sayı</th><th class="r">Tekil</th></tr></thead><tbody>
  <?php foreach ($ev as $e): ?><tr><td><?= h(event_tr($e['metric'])) ?></td><td class="r"><?= nf($e['n']) ?></td><td class="r"><?= nf($e['u']) ?></td></tr><?php endforeach ?></tbody></table></div></details>
  <?php endif; } catch (Throwable $e) { echo err_box($e, 'Huni'); } ?>
</section>
<p class="muted small foot">Botlar sunucuda (tarayıcı kimliği listesi) ve tarayıcıda (webdriver, headless, şüpheli ekran boyutu) elenir. Bu panelden giren tarayıcı kendi ziyaretlerini saymaz. Ziyaretçi, günlük tekillerin toplamıdır (çerez kullanılmaz).</p>
