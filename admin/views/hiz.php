<?php
// Hız: gerçek ziyaretçilerden Core Web Vitals (LCP, CLS, INP yaklaşık), p75 — Google'ın baktığı değer. Kaynak: oyunlar.js → stats.php (wv).
declare(strict_types=1);
if (!defined('ADM_DIR')) exit; // yalnızca admin/index.php içinden
$gun = in_array((int)($_GET['gun'] ?? 28), [7, 28, 90], true) ? (int)($_GET['gun'] ?? 28) : 28;
$dev = in_array($_GET['dev'] ?? '', ['mobile', 'desktop', 'tablet'], true) ? $_GET['dev'] : '';
$ad = ['lcp' => ['En büyük içerik (LCP)', 'Sayfanın ana içeriğinin görünme süresi. İyi: 2,5 sn altı.', 'goz'],
       'cls' => ['Düzen kayması (CLS)', 'Yüklenirken içeriğin zıplaması. İyi: 0,1 altı.', 'trafik'],
       'inp' => ['Tepki süresi (INP)', 'Dokunma/tıklamaya tepki (en yavaş etkileşim, yaklaşık). İyi: 200 ms altı.', 'etkin']];
$rate = ['ok' => 'İyi', 'warn' => 'Geliştirilmeli', 'bad' => 'Kötü'];
$q = fn(int $g, string $d) => './?view=hiz&gun=' . $g . '&dev=' . $d;
echo page_title('Hız', 'Gerçek ziyaretçilerin tarayıcısında ölçülen Core Web Vitals · p75 (Google sıralamada bu değere bakar)',
    seg_nav([$q(7, $dev) => '7 gün', $q(28, $dev) => '28 gün', $q(90, $dev) => '90 gün'], $q($gun, $dev), 'Dönem')
    . seg_nav([$q($gun, '') => 'Hepsi', $q($gun, 'mobile') => 'Telefon', $q($gun, 'desktop') => 'Bilgisayar'], $q($gun, $dev), 'Cihaz'));
try { $v = vitals($gun, $dev); ?>
<div class="kpis k3">
<?php foreach ($ad as $m => [$baslik, $acik, $ic]): $x = $v['total'][$m]; $r = vital_rate($x['p75'], $m); $dt = array_sum($x['dist']); ?>
  <div class="kpi vital <?= h($r) ?>">
    <div class="kch"><?= adm_icon($ic) ?><span><?= h($baslik) ?></span></div>
    <div class="kv"><?= vital_fmt($x['p75'], $m) ?> <?= $r ? '<span class="pill ' . h($r) . '">' . h($rate[$r]) . '</span>' : '' ?></div>
    <?php if ($dt): ?><div class="vdist" role="img" aria-label="İyi %<?= nf($x['dist'][0] / $dt * 100) ?>, geliştirilmeli %<?= nf($x['dist'][1] / $dt * 100) ?>, kötü %<?= nf($x['dist'][2] / $dt * 100) ?>"><?php foreach ($x['dist'] as $i => $n) if ($n) echo '<span class="v' . $i . '" style="width:' . round($n / $dt * 100, 2) . '%"></span>'; ?></div>
    <div class="vleg"><span>iyi %<?= nf($x['dist'][0] / $dt * 100) ?></span><span>orta %<?= nf($x['dist'][1] / $dt * 100) ?></span><span>kötü %<?= nf($x['dist'][2] / $dt * 100) ?></span></div><?php endif ?>
    <div class="ks"><?= nf($x['n']) ?> ölçüm · <?= h($acik) ?></div>
  </div>
<?php endforeach ?>
</div>
<section class="card"><div class="ch"><h2>Sayfalara göre</h2><span class="muted small">p75 · en çok ölçülen üstte · en kötü değer kırmızı</span></div>
<?php if (!$v['pages']): ?><p class="muted">Henüz ölçüm yok. Ziyaretçiler sayfadan ayrılırken gelir.</p><?php else: ?>
<div class="tw"><table class="small"><thead><tr><th>Sayfa</th><th class="r">LCP</th><th class="r">CLS</th><th class="r">INP</th><th class="r">Ölçüm</th></tr></thead><tbody>
<?php foreach (array_slice($v['pages'], 0, 40, true) as $pg => $ms): ?><tr><td><?= sayfa_ad((string)$pg) ?></td>
<?php foreach (['lcp', 'cls', 'inp'] as $m): $p = $ms[$m]['p75'] ?? null; ?><td class="r"><span class="pill <?= ['ok' => 'ok', 'warn' => 'warn', 'bad' => 'bad'][vital_rate($p, $m)] ?? '' ?>"><?= vital_fmt($p, $m) ?></span></td><?php endforeach ?>
<td class="r muted"><?= nf(max($ms['lcp']['n'] ?? 0, $ms['inp']['n'] ?? 0)) ?></td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?>
<p class="muted small">p75: ziyaretlerin %75'i bu değerden daha iyi. Az ölçümlü sayfalarda değer oynaktır. Yavaşlama (LCP p75 &gt; 4 sn, en az 10 ölçüm) Telegram'a bildirilir.</p>
</section>
<?php } catch (Throwable $e) { echo err_box($e, 'Hız verisi okunamadı'); } ?>
