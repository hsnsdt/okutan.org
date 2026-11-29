<?php
// Yönetim paneli — Özet (pano) yardımcıları: dönem seçimi, önceki dönemle karşılaştırma, eğilim grafiği, çubuklu listeler.
declare(strict_types=1);

/** Dönem: '1' bugün (dün ile), '7' / '30' / '90' gün (bir önceki eşit dönemle). */
const PANO_DONEM = ['1' => 'Bugün', '7' => '7 gün', '30' => '30 gün', '90' => '90 gün'];
function pano_period(string $p): array
{
    $t = today();
    if (!isset(PANO_DONEM[$p])) $p = '7';
    $n = (int)$p;
    $from = day_add($t, -($n - 1));
    return ['p' => $p, 'n' => $n, 'from' => $from, 'to' => $t, 'pfrom' => day_add($from, -$n), 'pto' => day_add($from, -1),
        'label' => $n === 1 ? 'bugün' : 'son ' . $n . ' gün', 'plabel' => $n === 1 ? 'düne göre' : 'önceki ' . $n . ' güne göre'];
}

/** Ön ekle başlayan metriklerin toplamı (ör. 'ev_basla_' bütün oyunlar): [n, u]. */
function st_sum_like(string $prefix, string $from, string $to): array
{
    $r = row('SELECT COALESCE(SUM(n),0) n, COALESCE(SUM(uniques),0) u FROM stats_daily WHERE metric LIKE ? AND day BETWEEN ? AND ?', [addcslashes($prefix, '_%') . '%', $from, $to]);
    return [(int)$r['n'], (int)$r['u']];
}
/** Ön ekle başlayan metriklerin gün gün toplamı: [gün => n]. */
function st_series_like(string $prefix, string $from, string $to): array
{
    $out = [];
    for ($d = $from; $d <= $to; $d = day_add($d, 1)) $out[$d] = 0;
    foreach (rows('SELECT day, SUM(n) n FROM stats_daily WHERE metric LIKE ? AND day BETWEEN ? AND ? GROUP BY day', [addcslashes($prefix, '_%') . '%', $from, $to]) as $r) $out[$r['day']] = (int)$r['n'];
    return $out;
}
/** Saat saat görüntüleme (stats_hour): [0..23 => n]. */
function st_hours(string $day): array
{
    $o = array_fill(0, 24, 0);
    foreach (rows('SELECT hour, n FROM stats_hour WHERE day = ?', [$day]) as $r) $o[(int)$r['hour']] = (int)$r['n'];
    return $o;
}
/** Bir boyutun bu ve önceki dönemdeki değerleri: [[val, n, pn]] (bu döneme göre sıralı). */
function dim_compare(string $dim, array $P, int $limit = 8): array
{
    $cur = st_dim($dim, $P['from'], $P['to'], $limit);
    if (!$cur) return [];
    $prev = [];
    foreach (rows('SELECT val, SUM(n) n FROM stats_dim WHERE dim = ? AND day BETWEEN ? AND ? GROUP BY val', [$dim, $P['pfrom'], $P['pto']]) as $r) $prev[$r['val']] = (int)$r['n'];
    return array_map(fn($r) => [$r['val'], (int)$r['n'], $prev[$r['val']] ?? 0], $cur);
}
function dim_total(string $dim, string $from, string $to): int
{
    return (int)val('SELECT COALESCE(SUM(n),0) FROM stats_dim WHERE dim = ? AND day BETWEEN ? AND ?', [$dim, $from, $to]);
}

/** Eksen için yuvarlak üst sınır (1, 2, 2,5, 5 × 10^k). */
function nice_max(float $v): float
{
    if ($v <= 0) return 1;
    $e = 10 ** floor(log10($v));
    foreach ([1, 2, 2.5, 5, 10] as $m) if ($m * $e >= $v) return $m * $e;
    return 10 * $e;
}

/**
 * Eğilim grafiği: bu dönem (dolu alan + çizgi) ve önceki dönem (kesikli). Y ekseni etiketli, her noktada değer ipucu (panel.js, data-t).
 * $cur/$prev sıralı sayılar, $labels aynı uzunlukta etiketler; $lastPartial: son nokta henüz bitmedi (bugün / bu saat) — kesikli çizilir.
 */
function trend_chart(array $cur, array $prev, array $labels, string $l1, string $l2, bool $lastPartial = false): string
{
    $cur = array_values(array_map('floatval', $cur)); $prev = array_values(array_map('floatval', $prev)); $labels = array_values($labels);
    $n = count($cur);
    if ($n < 2) return '<p class="muted">Veri yok.</p>';
    $max = nice_max(max(1, max($cur), $prev ? max($prev) : 0));
    $W = 800; $H = 220; $top = 6;
    $x = fn(int $i) => round($i / ($n - 1) * $W, 1);
    $y = fn(float $v) => round($H - $v / $max * ($H - $top), 1);
    $pts = function (array $v, int $a, int $b) use ($x, $y) { $o = []; for ($i = $a; $i <= $b && $i < count($v); $i++) $o[] = $x($i) . ',' . $y($v[$i]); return implode(' ', $o); };
    $solidEnd = $lastPartial ? $n - 2 : $n - 1;
    $s = '<div class="trend"><div class="yax" aria-hidden="true">';
    foreach ([1, .75, .5, .25, 0] as $f) $s .= '<span style="top:' . round((1 - $f) * 100 * ($H - $top) / $H + $top / $H * 100, 2) . '%">' . nf($max * $f) . '</span>';
    $s .= '</div><svg class="chart trendsvg" viewBox="0 0 ' . $W . ' ' . $H . '" preserveAspectRatio="none" role="img" aria-label="' . h($l1) . ' ve ' . h($l2) . '">';
    foreach ([.25, .5, .75, 1] as $f) { $gy = $y($max * $f); $s .= '<line x1="0" y1="' . $gy . '" x2="' . $W . '" y2="' . $gy . '" class="gl"/>'; }
    $s .= '<line x1="0" y1="' . $H . '" x2="' . $W . '" y2="' . $H . '" class="ax"/>';
    if ($prev) $s .= '<polyline points="' . $pts($prev, 0, count($prev) - 1) . '" class="lp"/>';
    $s .= '<polygon points="0,' . $H . ' ' . $pts($cur, 0, $n - 1) . ' ' . $W . ',' . $H . '" class="ar"/>';
    $s .= '<polyline points="' . $pts($cur, 0, $solidEnd) . '" class="lc"/>';
    if ($lastPartial) $s .= '<polyline points="' . $pts($cur, $n - 2, $n - 1) . '" class="lc part"/>';
    $w = $W / ($n - 1);
    for ($i = 0; $i < $n; $i++) {
        $t = ($labels[$i] ?? '') . ': ' . $l1 . ' ' . nf($cur[$i]) . ($prev ? ' · ' . $l2 . ' ' . nf($prev[$i] ?? 0) : '') . ($lastPartial && $i === $n - 1 ? ' (sürüyor)' : '');
        $s .= '<g data-t="' . h($t) . '"><rect x="' . round($x0 = max(0, $x($i) - $w / 2), 1) . '" y="0" width="' . round(min($W, $x($i) + $w / 2) - $x0, 1) . '" height="' . $H . '" fill="transparent"/><line x1="' . $x($i) . '" y1="0" x2="' . $x($i) . '" y2="' . $H . '" class="hl"/></g>';
    }
    $s .= '</svg></div>';
    // X ekseni: en çok 7 etiket, eşit aralıkla
    $k = min(7, $n); $s .= '<div class="xl trendx">';
    for ($j = 0; $j < $k; $j++) { $i = (int)round($j * ($n - 1) / max(1, $k - 1)); $s .= '<span>' . h($labels[$i] ?? '') . '</span>'; }
    $s .= '</div><div class="leg"><span class="k2"></span>' . h($l1) . ($prev ? ' <span class="kd"></span>' . h($l2) : '') . '</div>';
    // Erişilebilir karşılık
    $s .= '<details class="tbl"><summary>Tablo olarak gör</summary><div class="tw"><table><thead><tr><th></th><th class="r">' . h($l1) . '</th>' . ($prev ? '<th class="r">' . h($l2) . '</th>' : '') . '</tr></thead><tbody>';
    for ($i = $n - 1; $i >= 0; $i--) $s .= '<tr><td>' . h($labels[$i] ?? '') . '</td><td class="r">' . nf($cur[$i]) . '</td>' . ($prev ? '<td class="r">' . nf($prev[$i] ?? 0) . '</td>' : '') . '</tr>';
    return $s . '</tbody></table></div></details>';
}

/**
 * Çubuklu liste: [[etiket(HTML), n, önceki n | null, bağlantı | null]]; çubuk en büyüğe göre, sağda pay (%) ve değişim.
 */
function meter_list(array $items, int $total, bool $showDelta = true): string
{
    if (!$items) return '<p class="muted">Henüz veri yok.</p>';
    $max = max(1, max(array_column($items, 1)));
    $s = '<ul class="meters">';
    foreach ($items as [$label, $n, $pn, $href]) {
        $pct = $total > 0 ? $n / $total * 100 : 0;
        $s .= '<li><div class="mrow"><span class="mlab">' . ($href ? '<a href="' . h($href) . '">' . $label . '</a>' : $label) . '</span>'
            . '<span class="mval"><b>' . nf($n) . '</b> <span class="muted">%' . nf($pct, $pct < 10 ? 1 : 0) . '</span>' . ($showDelta && $pn !== null ? ' ' . delta_html($n, $pn) : '') . '</span></div>'
            . '<div class="mbar"><span style="width:' . round($n / $max * 100, 1) . '%"></span></div></li>';
    }
    return $s . '</ul>';
}

/** Yığılmış oran çubuğu: [[etiket, n]] → renkli tek çubuk + açıklama. */
function stack_bar(array $parts): string
{
    $tot = array_sum(array_column($parts, 1));
    if ($tot <= 0) return '<p class="muted">Henüz veri yok.</p>';
    $s = '<div class="stack" role="img" aria-label="' . h(implode(', ', array_map(fn($p) => $p[0] . ' %' . nf($p[1] / $tot * 100), $parts))) . '">';
    foreach ($parts as $i => [$l, $n]) $s .= '<span class="s' . ($i % 5) . '" style="width:' . round($n / $tot * 100, 2) . '%" data-t="' . h($l . ': ' . nf($n) . ' (%' . nf($n / $tot * 100) . ')') . '"></span>';
    $s .= '</div><ul class="stackleg">';
    foreach ($parts as $i => [$l, $n]) $s .= '<li><i class="s' . ($i % 5) . '"></i>' . h($l) . ' <b>%' . nf($n / $tot * 100) . '</b></li>';
    return $s . '</ul>';
}

/** KPI kartı: başlık, değer, değişim, alt yazı, küçük grafik; $href varsa kart bağlantı olur. */
function kpi_card(string $icon, string $label, string $value, string $delta, string $sub, string $spark = '', ?string $href = null, string $cls = ''): string
{
    $tag = $href ? 'a href="' . h($href) . '"' : 'div';
    return '<' . $tag . ' class="kc' . ($cls ? ' ' . $cls : '') . '"><div class="kch">' . adm_icon($icon) . '<span>' . h($label) . '</span></div>'
        . '<div class="kcv">' . $value . '</div><div class="kcd">' . $delta . ($sub !== '' ? ' <span class="muted">' . $sub . '</span>' : '') . '</div>' . $spark . '</' . ($href ? 'a' : 'div') . '>';
}

/** Gelinen sitenin okunur adı: bilinenler marka yazımıyla, öbürleri olduğu gibi. */
function ref_ad(string $v): string
{
    static $m = ['google' => 'Google', 'bing' => 'Bing', 'yandex' => 'Yandex', 'duckduckgo' => 'DuckDuckGo', 'yahoo' => 'Yahoo', 'instagram' => 'Instagram',
        'facebook' => 'Facebook', 'twitter' => 'X (Twitter)', 'x' => 'X (Twitter)', 'youtube' => 'YouTube', 'tiktok' => 'TikTok', 'reddit' => 'Reddit',
        'whatsapp' => 'WhatsApp', 'telegram' => 'Telegram', 'linkedin' => 'LinkedIn', 'chatgpt' => 'ChatGPT', 'perplexity' => 'Perplexity', 'eksisozluk' => 'Ekşi Sözlük'];
    return $m[strtolower($v)] ?? val_tr('ref', $v);
}

/** Sayfa yolunun okunur adı + yolu (HTML): "101 Okey  /101-okey/". */
function sayfa_ad(string $p): string
{
    static $ozel = ['/' => 'Ana sayfa', '/oyunlar/' => 'Oyunlar', '/kelimeler/' => 'Kelimeler', '/sohbet/' => 'Canlı Sohbet', '/kelime-bulucu/' => 'Kelime Bulucu',
        '/kelime-bulucu/kelime/*' => 'Kelime Bulucu · kelime sayfaları', '/kelime-bulucu/liste/*' => 'Kelime Bulucu · listeler', '/kelime-bulucu/sozluk/*' => 'Kelime Bulucu · sözlük',
        '/kelime-bulucu/tahta/' => 'Tahta çözücü', '/kelime-bulucu/kelimelik-hilesi/' => 'Kelimelik hilesi', '/kelime-bulucu/jokerli-kelime-bulucu/' => 'Jokerli kelime bulucu',
        '/kelime-bulucu/anagram-kelime-bulucu/' => 'Anagram bulucu'];
    $ad = $ozel[$p] ?? null;
    if ($ad === null) foreach (GAMES as [$name, $path]) if ($p === $path) { $ad = $name; break; }
    return $ad === null ? '<span class="path" title="' . h($p) . '">' . h($p) . '</span>'
        : '<span title="' . h($p) . '">' . h($ad) . '</span> <span class="muted small path">' . h($p) . '</span>';
}

/** Ekran başlığı: H1 + tek satır açıklama (HTML) + sağda araçlar (dönem / sekme seçici, düğmeler). */
function page_title(string $title, string $sub = '', string $tools = ''): string
{
    return '<div class="pano-h"><div><h1>' . h($title) . '</h1>' . ($sub !== '' ? '<p class="muted">' . $sub . '</p>' : '') . '</div>'
        . ($tools !== '' ? '<div class="pano-tools">' . $tools . '</div>' : '') . '</div>';
}
/** Bağlantılı seçici (dönem, sekme): [href => etiket]; $cur seçili href. */
function seg_nav(array $items, string $cur, string $label = 'Seçim'): string
{
    $s = '<nav class="seg" aria-label="' . h($label) . '">';
    foreach ($items as $href => $l) $s .= '<a href="' . h($href) . '"' . ($href === $cur ? ' aria-current="page"' : '') . '>' . h($l) . '</a>';
    return $s . '</nav>';
}

/** Saate göre selamlama (Europe/Istanbul). */
function selam(): string
{
    $s = (int)date('G');
    return $s < 5 ? 'İyi geceler' : ($s < 12 ? 'Günaydın' : ($s < 18 ? 'İyi günler' : 'İyi akşamlar'));
}
function tr_gun_uzun(string $d): string
{
    $t = strtotime($d);
    $g = ['Pazar', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi'][(int)date('w', $t)];
    $ay = ['', 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'][(int)date('n', $t)];
    return (int)date('j', $t) . ' ' . $ay . ' ' . date('Y', $t) . ', ' . $g;
}
