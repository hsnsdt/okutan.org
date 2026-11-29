<?php
// Kelime Bulucu: bölümlere göre trafik (araç, kelime/liste/sözlük sayfaları, tahta ve harf sayfaları), aramalar (kelime-bulucu/veri/arama,
// kimliksiz günlük sayaç: h harflerden, k kalıp, w Wordle, g geçerli mi (sözlükte var), x geçerli mi (sözlükte yok)),
// popüler aramalar ve içerik fikirleri, giriş sayfaları, Google fırsatları, hız, önbellek.
declare(strict_types=1);
if (!defined('ADM_DIR')) exit; // yalnızca admin/index.php içinden
$P = pano_period((string)($_GET['p'] ?? '7'));
$t = today();
$KB = '/kelime-bulucu/';
$BOLUM = [$KB => 'Araç (harflerden, kalıp, Wordle, geçerli mi)', $KB . 'kelime/*' => 'Kelime sayfaları', $KB . 'liste/*' => 'Kelime listeleri', $KB . 'sozluk/*' => 'A–Z sözlük',
    $KB . 'tahta/' => 'Tahta çözücü', $KB . 'kelimelik-hilesi/' => 'Kelimelik hilesi', $KB . 'jokerli-kelime-bulucu/' => 'Jokerli kelime bulucu', $KB . 'anagram-kelime-bulucu/' => 'Anagram bulucu'];
$TUR = ['h' => 'Harflerden', 'k' => 'Kalıp', 'w' => 'Wordle', 'g' => 'Geçerli mi (var)', 'x' => 'Geçerli mi (yok)'];
$links = []; foreach (PANO_DONEM as $k => $l) $links['./?view=kelime&p=' . $k] = $l;
echo page_title('Kelime Bulucu', 'Trafik, aramalar ve içerik fikirleri · <a href="' . h($KB) . '" target="_blank" rel="noopener">aracı aç ↗</a> · ' . h($P['label']) . ', ' . h($P['plabel']),
    seg_nav($links, './?view=kelime&p=' . $P['p'], 'Dönem'));

// Bölüm toplamları (bu ve önceki dönem)
$bolum = function (string $a, string $b) use ($KB, $BOLUM): array {
    $o = array_fill_keys(array_keys($BOLUM), 0); $o['diger'] = 0;
    foreach (rows("SELECT val, SUM(n) n FROM stats_dim WHERE dim = 'page' AND day BETWEEN ? AND ? AND val LIKE ? GROUP BY val", [$a, $b, $KB . '%']) as $r) {
        // Sayfa boyutu tam yolu tutar (/kelime-bulucu/kelime/kontak/); kelime, liste ve sözlük alt sayfaları path_group() ile tek satıra toplanır
        $v = path_group((string)preg_replace('~index\.html$~', '', (string)$r['val']));
        if (isset($o[$v])) $o[$v] += (int)$r['n']; else $o['diger'] += (int)$r['n'];
    }
    return $o;
};
try {
    $b1 = $bolum($P['from'], $P['to']); $b0 = $bolum($P['pfrom'], $P['pto']);
    $pv = array_sum($b1); $ppv = array_sum($b0);
    $ser = []; for ($d = $P['from']; $d <= $P['to']; $d = day_add($d, 1)) $ser[$d] = 0;
    foreach (rows("SELECT day, SUM(n) n FROM stats_dim WHERE dim = 'page' AND day BETWEEN ? AND ? AND val LIKE ? GROUP BY day", [$P['from'], $P['to'], $KB . '%']) as $r) $ser[$r['day']] = (int)$r['n'];
    $pser = []; for ($d = $P['pfrom']; $d <= $P['pto']; $d = day_add($d, 1)) $pser[$d] = 0;
    foreach (rows("SELECT day, SUM(n) n FROM stats_dim WHERE dim = 'page' AND day BETWEEN ? AND ? AND val LIKE ? GROUP BY day", [$P['pfrom'], $P['pto'], $KB . '%']) as $r) $pser[$r['day']] = (int)$r['n'];
    $s1 = kb_searches($P['from'], $P['to']); $s0 = kb_searches($P['pfrom'], $P['pto'], 1);
    $ara = array_sum($s1['tot']); $para = array_sum($s0['tot']);
    [$hs] = st_sum_like('ev_kb_', $P['from'], $P['to']); [$phs] = st_sum_like('ev_kb_', $P['pfrom'], $P['pto']);
    $sitePv = st_sum('pv', $P['from'], $P['to'])[0];
    $one = $P['n'] === 1;
?>
<div class="kcs">
  <?= kpi_card('goz', 'Görüntüleme', nf($pv), delta_html($pv, $ppv), $sitePv ? 'sitenin %' . nf($pv / $sitePv * 100) . '\'i' : '', $one ? '' : spark(array_values($ser))) ?>
  <?= kpi_card('ara', 'Arama', nf($ara), delta_html($ara, $para), 'araçta yapılan', $one ? '' : spark(array_values($s1['daily']))) ?>
  <?= kpi_card('kisi', 'Farklı arama', nf(array_sum($s1['uniq'])), '', 'tekrarsız sorgu') ?>
  <?= kpi_card('kelime', 'Harf sayfaları', nf($hs), delta_html($hs, $phs), 'Kelimelik, jokerli, anagram') ?>
  <?= kpi_card('uyari', 'Sözlükte yok', nf($s1['tot']['x'] ?? 0), $ara ? '<span class="dl">%' . nf(($s1['tot']['x'] ?? 0) / $ara * 100) . '</span>' : '', 'aranan ama bulunmayan') ?>
  <?= kpi_card('trafik', 'Kelime sayfaları', nf($b1[$KB . 'kelime/*']), delta_html($b1[$KB . 'kelime/*'], $b0[$KB . 'kelime/*']), 'kelime başına sayfalar') ?>
</div>

<section class="card">
  <div class="ch"><h2><?= $one ? 'Bugün' : 'Günlük' ?></h2><span class="muted small">kesikli çizgi önceki dönem</span>
    <div class="seg mini" data-tabs="kb" role="tablist" aria-label="Grafik"><button type="button" role="tab" data-pane="kbG" aria-selected="true">Görüntüleme</button><button type="button" role="tab" data-pane="kbA" aria-selected="false">Arama</button></div></div>
  <?php if ($one): ?><p class="muted small">Tek gün seçili: günlük grafik için 7 gün ya da daha uzun dönem seç.</p><?php else: ?>
  <div id="kbG" role="tabpanel"><?= trend_chart(array_values($ser), array_values($pser), array_map('lbl_dm', array_keys($ser)), 'Görüntüleme', 'Önceki dönem', true) ?></div>
  <div id="kbA" role="tabpanel" hidden><?= trend_chart(array_values($s1['daily']), array_values($s0['daily']), array_map('lbl_dm', array_keys($s1['daily'])), 'Arama', 'Önceki dönem', true) ?></div>
  <?php endif ?>
</section>

<div class="grid2">
  <section class="card"><div class="ch"><h2>Bölümler</h2><span class="muted small">görüntüleme · <?= h($P['plabel']) ?></span></div>
    <?php $it = []; foreach ($BOLUM as $k => $l) if ($b1[$k] || $b0[$k]) $it[] = [h($l) . ' <span class="muted small path">' . h($k) . '</span>', $b1[$k], $b0[$k], strpos($k, '*') === false ? $k : null];
      if ($b1['diger']) $it[] = ['Diğer', $b1['diger'], $b0['diger'], null];
      usort($it, fn($a, $b) => $b[1] <=> $a[1]); echo meter_list($it, max(1, $pv)); ?></section>
  <section class="card"><div class="ch"><h2>Arama türleri</h2><span class="muted small"><?= nf($ara) ?> arama</span></div>
    <?php $parts = []; foreach ($TUR as $k => $l) if (!empty($s1['tot'][$k])) $parts[] = [$l, $s1['tot'][$k]]; echo stack_bar($parts); ?>
    <?= meter_list(array_map(fn($k, $l) => [h($l), (int)($s1['tot'][$k] ?? 0), (int)($s0['tot'][$k] ?? 0), null], array_keys($TUR), $TUR), max(1, $ara)) ?>
    <p class="muted small">Sayaç kimliksizdir: IP, çerez tutulmaz, yalnızca aranan harf/kelime günlük sayılır (<code>kelime-bulucu/api.php</code>). Harf sayfalarındaki aramalar "Harflerden"e katılır.</p></section>
</div>
<?php } catch (Throwable $e) { echo err_box($e, 'Kelime Bulucu verisi okunamadı'); } ?>

<?php
// ---------------- Popüler aramalar ve içerik fikirleri ----------------
try {
    $top = $s1['top'] ?? [];
    $liste = function (array $l, callable $href, int $n = 15): string {
        if (!$l) return '<p class="muted small">Bu dönemde kayıt yok.</p>';
        $s = '<ol class="rank">';
        foreach (array_slice($l, 0, $n, true) as $q => $c) $s .= '<li><a class="q" href="' . h($href((string)$q)) . '" target="_blank" rel="noopener">' . h(mb_strtoupper(strtr((string)$q, ['i' => 'İ', 'ı' => 'I']), 'UTF-8')) . '</a><span class="n">' . nf($c) . '</span></li>';
        return $s . '</ol>';
    };
    $harfHref = function (string $q) use ($KB): string { [$r, $b] = array_pad(explode('.', $q, 2), 2, ''); return $KB . '?h=' . rawurlencode(kb_kod($r)) . ($b !== '' ? '&b=' . rawurlencode(kb_kod($b)) : ''); };
?>
<div class="grid3">
  <section class="card"><div class="ch"><h2>Sözlükte olmayanlar</h2><span class="pill warn">içerik fikri</span></div>
    <p class="muted small">"Geçerli mi?"de aranıp sözlükte bulunamayan kelimeler. Sık arananlar sözlüğe eklenecek kelime ya da yazım hatası olabilir.</p>
    <?= $liste($top['x'] ?? [], fn($q) => $KB . '?g=' . rawurlencode(kb_kod($q))) ?></section>
  <section class="card"><div class="ch"><h2>"Geçerli mi?" en çok</h2></div>
    <?= $liste($top['g'] ?? [], fn($q) => $KB . 'kelime/' . rawurlencode(kb_kod($q)) . '/') ?></section>
  <section class="card"><div class="ch"><h2>Harflerden en çok</h2></div>
    <?= $liste($top['h'] ?? [], $harfHref) ?></section>
</div>
<div class="grid2">
  <section class="card"><div class="ch"><h2>Kalıpla en çok</h2></div><?= $liste($top['k'] ?? [], fn($q) => $KB . '?k=' . rawurlencode(kb_kod($q)), 10) ?></section>
  <section class="card"><div class="ch"><h2>Wordle yardımcısı en çok</h2><span class="muted small">yeşil harfler, nokta = boş</span></div><?= $liste($top['w'] ?? [], fn($q) => $KB . '?wy=' . rawurlencode(kb_kod($q)), 10) ?></section>
</div>
<?php } catch (Throwable $e) { echo err_box($e, 'Popüler aramalar'); } ?>

<div class="grid2">
  <section class="card"><div class="ch"><h2>Giriş sayfaları</h2><span class="muted small">ziyarete Kelime Bulucu'dan başlayanlar</span></div>
    <?php try { $en = rows("SELECT val, SUM(n) n FROM stats_dim WHERE dim = 'entry' AND day BETWEEN ? AND ? AND val LIKE ? GROUP BY val ORDER BY n DESC LIMIT 10", [$P['from'], $P['to'], $KB . '%']);
      echo meter_list(array_map(fn($r) => [sayfa_ad((string)$r['val']), (int)$r['n'], null, null], $en), max(1, array_sum(array_column($en, 'n'))), false);
    } catch (Throwable $e) { echo err_box($e, 'Giriş sayfaları'); } ?></section>
  <section class="card"><div class="ch"><h2>Hız</h2><span class="muted small">p75, 28 gün</span><a class="more" href="./?view=hiz">Hız →</a></div>
    <?php try { $vp = array_filter(vitals(28)['pages'], fn($pg) => strpos((string)$pg, $KB) === 0, ARRAY_FILTER_USE_KEY);
      if (!$vp): ?><p class="muted">Henüz ölçüm yok.</p><?php else: ?>
      <div class="tw"><table class="small"><thead><tr><th>Sayfa</th><th class="r">LCP</th><th class="r">CLS</th><th class="r">INP</th></tr></thead><tbody>
      <?php foreach (array_slice($vp, 0, 10, true) as $pg => $ms): ?><tr><td><?= sayfa_ad((string)$pg) ?></td><?php foreach (['lcp', 'cls', 'inp'] as $m): $p = $ms[$m]['p75'] ?? null; ?><td class="r"><span class="pill <?= h(vital_rate($p, $m)) ?>"><?= vital_fmt($p, $m) ?></span></td><?php endforeach ?></tr><?php endforeach ?>
      </tbody></table></div><?php endif; } catch (Throwable $e) { echo err_box($e, 'Hız'); } ?></section>
</div>

<section class="card"><div class="ch"><h2>Google'da Kelime Bulucu</h2><span class="muted small">son 28 gün · Search Console</span><a class="more" href="./?view=google">Google arama →</a></div>
<?php if (!gkey_status()['ok']): ?><p class="muted">Search Console bağlı değil. Bağlanınca burada Kelime Bulucu sayfalarının tıklamaları ve 2. sayfadaki (8–20. sıra) sorguları görünür.</p>
<?php else: try { $gd = gsc_dashboard();
    $kbp = array_values(array_filter($gd['pages'], fn($r) => strpos($r['keys'][0], $KB) !== false));
    $opp = array_values(array_filter($gd['opps'], fn($r) => strpos($r['keys'][1], $KB) !== false));
    $rel = fn($u) => strpos($u, site_url()) === 0 ? (substr($u, strlen(site_url())) ?: '/') : $u; ?>
  <div class="kpis k3">
    <?= kpi('Tıklama', nf(array_sum(array_column($kbp, 'clicks'))), 'Kelime Bulucu sayfaları') ?>
    <?= kpi('Gösterim', nf(array_sum(array_column($kbp, 'impressions')))) ?>
    <?= kpi('2. sayfadaki sorgu', nf(count($opp)), '8–20. sıra: en hızlı kazanç') ?>
  </div>
  <div class="grid2 flat">
    <div><h3>Fırsatlar</h3><?php if (!$opp): ?><p class="muted small">Yok.</p><?php else: ?><div class="tw"><table class="small"><thead><tr><th>Sorgu</th><th>Sayfa</th><th class="r">Gösterim</th><th class="r">Sıra</th></tr></thead><tbody>
      <?php foreach (array_slice($opp, 0, 15) as $r): ?><tr><td><?= h($r['keys'][0]) ?></td><td class="path"><?= h($rel($r['keys'][1])) ?></td><td class="r"><?= nf($r['impressions']) ?></td><td class="r"><?= nf($r['position'], 1) ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?></div>
    <div><h3>En çok tıklanan sayfalar</h3><?php usort($kbp, fn($a, $b) => $b['clicks'] <=> $a['clicks']); ?><?= meter_list(array_map(fn($r) => ['<span class="path">' . h($rel($r['keys'][0])) . '</span>', (int)$r['clicks'], null, $r['keys'][0]], array_slice($kbp, 0, 10)), max(1, (int)array_sum(array_column($kbp, 'clicks'))), false) ?></div>
  </div>
<?php } catch (Throwable $e) { echo '<div class="flash err">' . h(google_reason_tr($e)) . '</div>'; } endif ?>
</section>

<section class="card"><div class="ch"><h2>Araçlar</h2></div>
  <div class="toolbar">
    <a class="btn ghost" href="<?= h($KB) ?>" target="_blank" rel="noopener">Aracı aç ↗</a>
    <a class="btn ghost" href="<?= h($KB) ?>liste/" target="_blank" rel="noopener">Listeler ↗</a>
    <a class="btn ghost" href="<?= h($KB) ?>sozluk/" target="_blank" rel="noopener">Sözlük ↗</a>
    <a class="btn ghost" href="<?= h($KB) ?>sitemap.xml" target="_blank" rel="noopener">Site haritası ↗</a>
    <?= form_open('cache_purge', [], 'data-confirm="Tüm LiteSpeed önbelleği temizlensin mi?"') ?><button class="btn" type="submit">Önbelleği temizle</button></form>
    <a class="btn ghost" href="./?view=google&amp;tab=indexnow">IndexNow ile bildir</a>
  </div>
  <p class="muted small">Kelime, liste ve sözlük sayfaları LiteSpeed önbelleğinden gelir (1 gün); veri ya da tasarım değişince önbelleği temizle. Yeni sayfa ekleyince site haritasını Search Console'a yeniden gönder.</p>
</section>
