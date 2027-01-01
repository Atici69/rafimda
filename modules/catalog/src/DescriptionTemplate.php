<?php
declare(strict_types=1);

namespace Sp\Modules\Catalog;

use Sp\Core\App;

/**
 * Ürün açıklaması şablonu. Bütün ürünler ürün sayfasında aynı düzende gösterilir; yalnızca ürünün gerçekten sahip olduğu bilgiyle
 * (açıklamadaki yazı ve özellik tabloları, özellik listesi, barkod, marka, model, garanti) doldurulur. Boş bölüm gizlenir.
 * Saklı açıklama değiştirilmez: şablon sayfa açılırken kurulur, kapatılınca açıklama olduğu gibi görünür.
 */
final class DescriptionTemplate
{
    public const SECTIONS = ['highlights' => 'Öne çıkanlar', 'about' => 'Ürün hakkında', 'specs' => 'Teknik özellikler', 'box' => 'Kutu içeriği',
        'warranty' => 'Garanti ve teslimat', 'info' => 'Ürün bilgileri'];
    /** Öne çıkanlarda aranan özellik adları (küçük harfle, içinde geçmesi yeter); yönetimden değişir. */
    public const DEFAULT_HIGHLIGHTS = ['ürün tipi', 'emme gücü', 'emiş gücü', 'batarya süresi', 'çalışma süresi', 'toz haznesi', 'hazne', 'ses seviyesi', 'ağırlık',
        'kapasite', 'güç', 'ekran', 'hafıza', 'depolama', 'pil', 'bağlantı', 'malzeme', 'renk', 'boyut', 'özel nitelikler'];
    private const BOX = '/(kutu|paket)\s*içeriği/u';
    private const WARRANTY = '/garanti/u';
    private const INFO_KEYS = '/^(marka|model|üretici firma|üretim yeri|manufacturer part number|mpn|barkod|gtin|ean)/u';

    public function __construct(private App $app)
    {
    }

    /** @return array{enabled: bool, note: string, highlights: list<string>, sections: array<string, array{on: bool, title: string, sort: int}>} */
    public function config(): array
    {
        $saved = json_decode((string) setting('catalog.desc_template', ''), true);
        $saved = is_array($saved) ? $saved : [];
        $sections = [];
        $i = 0;
        foreach (self::SECTIONS as $key => $title) {
            $s = (array) ($saved['sections'][$key] ?? []);
            $sections[$key] = ['on' => (bool) ($s['on'] ?? true), 'title' => trim((string) ($s['title'] ?? '')) ?: $title, 'sort' => (int) ($s['sort'] ?? ++$i)];
        }
        uasort($sections, fn($a, $b) => $a['sort'] <=> $b['sort']);
        $hl = array_values(array_filter(array_map(fn($x) => tr_lower(trim((string) $x)), (array) ($saved['highlights'] ?? self::DEFAULT_HIGHLIGHTS)), fn($x) => $x !== ''));
        return ['enabled' => (bool) ($saved['enabled'] ?? true), 'note' => mb_substr(trim((string) ($saved['note'] ?? '')), 0, 500), 'highlights' => $hl ?: self::DEFAULT_HIGHLIGHTS, 'sections' => $sections];
    }

    /** @param array<string, mixed> $in */
    public function save(array $in): void
    {
        $cur = $this->config();
        $sections = [];
        foreach (self::SECTIONS as $key => $title) {
            $s = (array) ($in['sections'][$key] ?? []);
            $sections[$key] = isset($in['sections']) ? ['on' => !empty($s['on']), 'title' => mb_substr(trim((string) ($s['title'] ?? '')), 0, 60) ?: $title, 'sort' => (int) ($s['sort'] ?? 0)]
                : $cur['sections'][$key];
        }
        $hl = isset($in['highlights']) ? array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/u', (string) $in['highlights']) ?: []))) : $cur['highlights'];
        $this->app->settings()->set('catalog.desc_template', (string) json_encode(['enabled' => !empty($in['enabled']),
            'note' => isset($in['note']) ? mb_substr(trim(strip_tags((string) $in['note'])), 0, 500) : $cur['note'], 'highlights' => $hl, 'sections' => $sections], JSON_UNESCAPED_UNICODE));
    }

    /**
     * Açıklamayı ayrıştırır: tablolardaki ya da "Ad: değer" satırlarındaki özellikler ve kalan yazı.
     * @return array{pairs: list<array{k: string, v: string}>, prose: string}
     */
    public static function parse(string $html): array
    {
        $pairs = [];
        $html = (string) preg_replace('~<(script|style)\b[^>]*>.*?</\1>~is', '', $html);
        $html = self::repairMarkup($html);
        $prose = (string) preg_replace_callback('~<table\b[^>]*>(.*?)</table>~is', function ($m) use (&$pairs) {
            preg_match_all('~<tr\b[^>]*>(.*?)</tr>~is', $m[1], $rows);
            $kept = '';
            foreach ($rows[1] as $row) {
                preg_match_all('~<(?:td|th)\b[^>]*>(.*?)</(?:td|th)>~is', $row, $cells);
                $c = array_map(fn($x) => trim(html_entity_decode(strip_tags((string) preg_replace('~<br\s*/?>~i', ', ', $x)), ENT_QUOTES | ENT_HTML5, 'UTF-8')), $cells[1]);
                if (count($c) === 2 && $c[0] !== '' && $c[1] !== '') {
                    $pairs[] = ['k' => self::norm($c[0]), 'v' => self::norm($c[1])];
                } elseif ($c && trim(implode('', $c)) !== '') {
                    $kept .= '<tr>' . implode('', array_map(fn($x) => '<td>' . e($x) . '</td>', $c)) . '</tr>';
                }
            }
            return $kept !== '' ? '<table>' . $kept . '</table>' : '';
        }, $html);
        // <dl><dt>Ad</dt><dd>değer</dd></dl> biçimindeki özellik listeleri
        $prose = (string) preg_replace_callback('~<dl\b[^>]*>(.*?)</dl>~is', function ($m) use (&$pairs) {
            preg_match_all('~<dt\b[^>]*>(.*?)</dt>\s*<dd\b[^>]*>(.*?)</dd>~is', $m[1], $dl, PREG_SET_ORDER);
            foreach ($dl as $x) {
                $k = self::norm(html_entity_decode(strip_tags($x[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $v = self::norm(html_entity_decode(strip_tags($x[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($k !== '' && $v !== '') {
                    $pairs[] = ['k' => $k, 'v' => $v];
                }
            }
            return '';
        }, $prose);
        // izin verilmeyen blok etiketleri silinince sözcükler bitişmesin: yerlerine paragraf sonu
        $prose = (string) preg_replace('~</?(h1|h6|section|article|header|footer|figure|figcaption|label|dt|dd|dl|address|pre)\b[^>]*>~i', '<br>', $prose);
        // "Ad<br>değer<br><br>Ad<br>değer" biçimindeki özellik listeleri (satır sonları düz "br" yazısı olarak kalmış metinler dahil)
        $prose = self::breakPairs($prose, $pairs);
        // etiketleri silinmiş, bitişik yazılmış özellik metni ("Ürün TipiKablosuzMaksimum güç500...") etiket: değer çiftlerine ayrılır
        $blocks = preg_split('~(<br\s*/?>|</?(?:p|div|li|ul|ol|h[2-5]|blockquote)\b[^>]*>)~i', $prose, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$prose];
        foreach ($blocks as $i => $b) {
            if ($b === '' || $b[0] === '<') {
                continue;
            }
            $found = self::gluedPairs(html_entity_decode(strip_tags($b), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($found) {
                array_push($pairs, ...$found);
                $blocks[$i] = '';
            } elseif (($list = self::dashList($b)) !== null) {
                $blocks[$i] = $list;
            }
        }
        $prose = implode('', $blocks);
        // tablodan hemen önceki "Teknik Özellikler" başlığı yazıda boş başlık olarak kalmasın
        $prose = (string) preg_replace('~<h[2-5]\b[^>]*>\s*(teknik\s+özellikler|ürün\s+özellikleri|özellikler)\s*</h[2-5]>~iu', '', $prose);
        $prose = (string) preg_replace('~^(\s*<(p|div)>\s*</\2>\s*|\s*<br\s*/?>\s*)+|(\s*<(p|div)>\s*</\4>\s*|\s*<br\s*/?>\s*)+$~i', '', trim($prose));
        return ['pairs' => $pairs, 'prose' => self::tidy(trim($prose))];
    }

    /** Etiketleri yazıya dönmüş kalıntılar: "&lt;br&gt;", iki kez kaçışlı "&amp;nbsp;", köşeli ayraçları silinmiş düz "br" sözcükleri. */
    public static function repairMarkup(string $html): string
    {
        // iki kez kaçışlı karakterler: "&amp;nbsp;" → "&nbsp;", "&amp;lt;br&amp;gt;" → "&lt;br&gt;"
        $html = (string) preg_replace('~&amp;(nbsp|lt|gt|amp|quot|#\d{2,5});~i', '&$1;', $html);
        // kaçışlı, özniteliksiz basit etiketler gerçek etikete döner (sonra clean_html süzer)
        $html = (string) preg_replace('~&lt;(/?)(br|p|li|ul|ol|strong|b|em|i|u|h[2-5]|div|span)\s*/?&gt;~i', '<$1$2>', $html);
        // pazaryeri entegratörünün eklediği reklam satırı ("Bu İlan ENTEGRA Entegrasyon Sistemleri ile Listelenmiştir") ürün bilgisi değildir
        $html = (string) preg_replace('~(?:<p\b[^>]*>|\bp style="[^"]*")?\s*Bu [İi]lan [^<>.]{2,80}? ile [Ll]istelenmiştir\.?\s*(?:</p>|/p\b)?~u', '', $html);
        // köşeli ayraçları silinmiş öznitelikli paragraf ('p style="..."') ve "br/" satır sonları: düz yazıda bu biçimde sözcük olmaz
        $html = (string) preg_replace('~(?<![\p{L}\p{N}])p style="[^"<>]*"\s*~u', '<p>', $html);
        $html = (string) preg_replace('~(?<![\p{L}\p{N}])br\s*/(?=\s|br|<|$)~u', '<br>', $html);
        // "TEKNİK ÖZELLİKLER br br Marka / Model br Mioji ...": köşeli ayraçları silinmiş satır sonları. Tek başına duran küçük harf "br"
        // en az üç kez geçiyorsa satır sonudur; daha az geçen (gerçek sözcük olabilecek) dokunulmaz.
        $text = strip_tags($html);
        if (preg_match_all('/(?<![\p{L}\p{N}&;\/.])br(?![\p{L}\p{N}])/u', $text) >= 3) {
            $parts = preg_split('~(<[^>]+>)~', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
            foreach ($parts as $i => $t) {
                if ($t !== '' && $t[0] !== '<') {
                    $parts[$i] = (string) preg_replace('/[ \t]*(?<![\p{L}\p{N}&;\/.])br(?![\p{L}\p{N}])[ \t]*/u', '<br>', $t);
                }
            }
            $html = implode('', $parts);
        }
        // "pRoborock ... yaratır./ph2Güçlü Emiş/h2pCihazın ...": köşeli ayraçları silinmiş paragraf ve başlık etiketleri. En az iki kez
        // "/p" ya da "/h2" ardından yeni etiket geliyorsa etiket sayılır; öteki eğik çizgilere ("m²/dak.", "Zaman/hafta") dokunulmaz.
        if (preg_match_all('~/(?:p|h[1-6])(?=h[1-6][\p{Lu}\p{N}]|p[\p{Lu}\p{N}]|\s*$)~u', strip_tags($html)) >= 2) {
            $parts = preg_split('~(<[^>]+>)~', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
            foreach ($parts as $i => $t) {
                if ($t === '' || $t[0] === '<') {
                    continue;
                }
                $t = (string) preg_replace('~/(h[1-6]|p|li|ul|ol|strong)(?=h[1-6]|p[\p{Lu}\p{N}]|ul|ol|li|strong|/|\s|$)~u', '</$1>', $t);
                for ($n = 0; $n < 3; $n++) {
                    $t = (string) preg_replace('~(^|>)\s*(h[1-6]|p|ul|ol|li|strong)(?=[\p{Lu}\p{N}"“\'(]|<(?:li|ul|ol|strong)>)~u', '$1<$2>', $t);
                }
                $parts[$i] = $t;
            }
            $html = implode('', $parts);
        }
        return $html;
    }

    /**
     * Boş satırla ayrılmış "Ad<br>değer" gruplarını özellik çiftine ayırır; öteki gruplar paragraf olarak kalır. Bir bölümde en az 3 çift
     * çıkmazsa o bölüme dokunulmaz. Ad kısa (en çok 45 harf, cümle sonu yok), değer en çok 200 harf olmalı.
     */
    private static function breakPairs(string $prose, array &$pairs): string
    {
        if (!preg_match('~<br\s*/?>\s*<br\s*/?>~i', $prose)) {
            return $prose;
        }
        $segments = preg_split('~(</?(?:p|div)\b[^>]*>)~i', $prose, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$prose];
        foreach ($segments as $si => $seg) {
            if ($seg === '' || $seg[0] === '<' && !preg_match('~<br~i', $seg) || !preg_match('~<br\s*/?>\s*<br\s*/?>~i', $seg)) {
                continue;
            }
            $groups = preg_split('~(?:\s*<br\s*/?>\s*){2,}~i', $seg) ?: [];
            $found = [];
            $out = [];
            foreach ($groups as $g) {
                $lines = array_values(array_filter(array_map(fn($l) => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($l), ENT_QUOTES | ENT_HTML5, 'UTF-8'))),
                    preg_split('~<br\s*/?>~i', $g) ?: []), fn($l) => $l !== ''));
                if (!$lines) {
                    continue;
                }
                if (count($lines) === 1 && preg_match('/^(teknik\s+özellikler|ürün\s+özellikleri|özellikler)$/u', tr_lower($lines[0]))) {
                    continue;   // liste başlığı: özellikler tabloda zaten başlıklı
                }
                // kutu içeriği listesi uzun olabilir
                $max = preg_match(self::BOX, tr_lower($lines[0])) ? 600 : 200;
                if (count($lines) === 2 && mb_strlen($lines[0]) <= 45 && !preg_match('/[.!?,:]$/u', $lines[0]) && mb_strlen($lines[1]) <= $max
                    && count(preg_split('/\s+/u', $lines[0]) ?: []) <= 6) {
                    $found[] = ['k' => self::norm($lines[0]), 'v' => mb_substr($lines[1], 0, $max)];
                    continue;
                }
                $out[] = $lines;
            }
            if (count($found) >= 3) {
                array_push($pairs, ...$found);
                $segments[$si] = self::linesHtml($out);
            }
        }
        return implode('', $segments);
    }

    /** Gruplar paragraf olur; art arda gelen tek satırlık kısa gruplar (silinmiş liste maddeleri) madde listesi olur. @param list<list<string>> $groups */
    private static function linesHtml(array $groups): string
    {
        $html = '';
        $run = [];
        $flush = function () use (&$run, &$html) {
            if (count($run) >= 2) {
                $html .= '<ul>' . implode('', array_map(fn($l) => '<li>' . e($l) . '</li>', $run)) . '</ul>';
            } elseif ($run) {
                $html .= '<p>' . e($run[0]) . '</p>';
            }
            $run = [];
        };
        foreach ($groups as $lines) {
            if (count($lines) === 1 && mb_strlen($lines[0]) <= 140) {
                $run[] = $lines[0];
                continue;
            }
            if ($run && mb_strlen($lines[0]) <= 140) {
                $run[] = array_shift($lines);   // listenin son maddesi ile ardından gelen yazı arasında boş satır kalmamış
            }
            $flush();
            $html .= '<p>' . implode('<br>', array_map('e', $lines)) . '</p>';
        }
        $flush();
        return $html;
    }

    /** Arama motoru ve beslemeler için düz metin: yazı varsa yazı, yoksa "Ad: değer; ..." (bitişik metin ayrılmış olarak). */
    public static function plainText(string $html): string
    {
        $parsed = self::parse($html);
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) preg_replace('~<(br|/p|/div|/li|/h[2-5])\b[^>]*>~i', ' ', $parsed['prose'])), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if ($text !== '') {
            return $text;
        }
        return implode('; ', array_map(fn($x) => $x['k'] . ': ' . $x['v'], array_filter($parsed['pairs'], fn($x) => !self::emptyValue($x['v']))));
    }

    /** Kaynakta "bilgi yok" anlamına gelen değerler */
    public static function emptyValue(string $v): bool
    {
        return in_array(trim($v), ['-', '—', 'Belirtilmemiş'], true) || (bool) preg_match('/^0+(?:[.,]0+)?$/', trim($v));
    }

    /** Evet/Hayır gibi kısa değerler: ardından küçük harfle başlayan özellik adı bitişik gelebilir ("Hayırincl. Handstick") */
    private const SHORT_VALUES = ['Hayır', 'Evet', 'Var', 'Yok'];

    /**
     * Boşluksuz birleşmiş "Ad + değer" dizisini çiftlere ayırır. Sınır: küçük harf ya da rakamdan sonra boşluksuz büyük harf,
     * küçük harften sonra boşluksuz rakam. Yalnızca en az 3 çift çıkarsa ve metin düz yazı gibi görünmüyorsa uygulanır; hiçbir değer uydurulmaz.
     * @return list<array{k: string, v: string}>
     */
    public static function gluedPairs(string $text): array
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if (mb_strlen($text) < 20) {
            return [];
        }
        $head = '';
        if (preg_match('/^(Teknik Özellikler|Ürün Özellikleri|Özellikler)(?=\p{Lu})/u', $text, $m)) {
            $head = $m[1];
            $text = mb_substr($text, mb_strlen($head));
        }
        // sınırlar: "iRobot" gibi tek harfle başlayan sözcüklerin içi bölünmez (solda en az iki küçük harf ya da rakam/kapanış)
        // ayrıca büyük harfle biten birim ya da kısaltmadan sonra ("60 dBAİşletim tipi") ve kapanış ayracından sonra rakam ("(Üreticiye Göre)3.2 kg")
        $cuts = preg_split('/(?<=\p{Ll}\p{Ll}|\d|\))(?=\p{Lu})|(?<=\p{Ll}\p{Ll})(?=\d)|(?<=\p{Lu}\p{Lu})(?=\p{Lu}\p{Ll}\p{Ll})|(?<=\p{Ll}\p{Lu})(?=\p{Lu}\p{Ll}\p{Ll})|(?<=\))(?=\d)|(?<=\d \p{Lu}|\d\p{Lu})(?=\p{Lu}\p{Ll}\p{Ll})|(?<=\p{Ll}\?)(?=\p{Lu})/u', $text) ?: [];
        $parts = [];
        foreach ($cuts as $c) {
            $c = trim($c);
            if ($c === '') {
                continue;
            }
            // "Hayırincl. Handstick" → "Hayır" + "incl. Handstick"
            foreach (self::SHORT_VALUES as $sv) {
                if (str_starts_with($c, $sv) && mb_strlen($c) > mb_strlen($sv) && preg_match('/^\p{Ll}/u', mb_substr($c, mb_strlen($sv), 1))) {
                    $parts[] = $sv;
                    $c = mb_substr($c, mb_strlen($sv));
                    break;
                }
            }
            // "180 derecelik emiş başlığı. Paspas İşlevi" → değer ile sonraki özellik adı arada noktayla birleşmiş
            if (preg_match('/^(\S+ .{4,}?\p{Ll}\p{Ll}\.) (\p{Lu}[^.]{1,44})$/u', $c, $mm) && substr_count($mm[2], ' ') <= 4) {
                $parts[] = $mm[1];
                $c = $mm[2];
            }
            $parts[] = $c;
        }
        $boundaries = count($parts) - 1;
        // düz yazıda cümle sonu noktası ve uzun parçalar olur; özellik metninde olmaz
        if ($boundaries < ($head !== '' ? 4 : 7) || preg_match_all('/\p{Ll}{3,}[.!?] \p{Lu}/u', $text) >= 2) {
            return [];
        }
        $pairs = [];
        for ($i = 0; $i + 1 < count($parts); $i += 2) {
            $k = self::norm($parts[$i]);
            $v = self::norm($parts[$i + 1]);
            if ($k === '' || $v === '' || mb_strlen($k) > 60 || !preg_match('/^\p{L}/u', $k)) {
                return [];   // düzen bozuk: metne dokunma
            }
            $pairs[] = ['k' => $k, 'v' => $v];
        }
        return count($pairs) >= 3 ? $pairs : [];
    }

    /**
     * "Ürün Özellikleri - 2 Yıl Garantili. - Ürün ağırlığı : 4,3 kg - ..." gibi tire ile sıralanmış maddeler listeye döner.
     * En az dört madde ve her madde en çok 140 harf olmalı; yoksa null (yazıya dokunulmaz).
     */
    private static function dashList(string $block): ?string
    {
        $items = preg_split('/\s+-\s+(?=[\p{Lu}\p{N}])/u', trim($block)) ?: [];
        if (count($items) < 5) {
            return null;
        }
        $lead = trim((string) array_shift($items));
        foreach ($items as $it) {
            if (mb_strlen(trim($it)) > 140 || trim($it) === '') {
                return null;
            }
        }
        $head = '';
        if (preg_match('/^(.*?)\s*\b(Ürün Özellikleri|Teknik Özellikler|Özellikler)\s*:?$/u', $lead, $m)) {
            $lead = trim($m[1]);
            $head = '<p><strong>' . $m[2] . '</strong></p>';
        }
        $out = ($lead !== '' ? '<p>' . $lead . '</p>' : '') . $head . '<ul>';
        foreach ($items as $it) {
            $out .= '<li>' . rtrim(trim($it), '.') . '</li>';
        }
        return $out . '</ul>';
    }

    /** Yazıda güvenli yazım düzeltmeleri: fazla boşluk, noktalamadan önceki boşluk, noktalamadan sonra eksik boşluk. Sözcüklere dokunmaz. */
    public static function tidy(string $html): string
    {
        $parts = preg_split('~(<[^>]+>)~', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
        foreach ($parts as $i => $t) {
            if ($t === '' || $t[0] === '<') {
                continue;
            }
            // "&nbsp;" gibi karakter kodlarının noktalı virgülü noktalama sayılmasın
            $ents = [];
            $t = (string) preg_replace_callback('/&(?:[a-zA-Z]{2,10}|#\d{2,6});/', function ($m) use (&$ents) {
                $ents[] = $m[0];
                return "\x01" . (count($ents) - 1) . "\x02";
            }, $t);
            $t = (string) preg_replace('/[ \t]{2,}/u', ' ', $t);
            $t = (string) preg_replace('/ +([,;:!?])/u', '$1', $t);
            $t = (string) preg_replace('/(?<=\p{Ll}\p{Ll}) +\.(?=\s|$)/u', '.', $t);
            $t = (string) preg_replace('/(?<=\p{Ll}\p{Ll}) +\.(?=\p{Lu}\p{Ll})/u', '. ', $t);   // "güçlü .Kalitesi" → "güçlü. Kalitesi"
            $t = (string) preg_replace('/(?<=\p{L})([,;])(?=\p{L})/u', '$1 ', $t);
            $t = (string) preg_replace('/(?<=\p{Ll}\p{Ll}[.!?])(?=\p{Lu})/u', ' ', $t);   // "kalite.Bu" → "kalite. Bu" (3.0, www.x.com dokunulmaz)
            $parts[$i] = (string) preg_replace_callback("/\x01(\d+)\x02/", fn($m) => $ents[(int) $m[1]], $t);
        }
        return implode('', $parts);
    }

    private static function norm(string $s): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $s), " \t\n\r\0\x0B:"), 0, 300);
    }

    /** Aktarılan ürün mü (ürün aktarımından geldiyse garanti süresi kaynakta yoksa bilinmez, varsayılan 24 ay yazılmaz)? */
    public function imported(int $productId): bool
    {
        $db = $this->app->db();
        return $db->tableExists('import_links') && (bool) $db->value('SELECT id FROM import_links WHERE product_id = ? LIMIT 1', [$productId]);
    }

    /** Ürünün bilinen garanti yazısı ya da bilinmiyorsa boş. */
    public function warrantyText(array $p, ?array $parsed = null): string
    {
        $parsed ??= self::parse((string) ($p['description'] ?? ''));
        foreach (array_merge($this->specPairs($p), $parsed['pairs']) as $pair) {
            if (preg_match(self::WARRANTY, tr_lower($pair['k']))) {
                return $pair['v'];
            }
        }
        $m = (int) ($p['warranty_months'] ?? 0);
        return $m > 0 && !$this->imported((int) ($p['id'] ?? 0)) ? $m . ' ay' : '';
    }

    /** @return list<array{k: string, v: string}> */
    private function specPairs(array $p): array
    {
        $specs = is_array($p['specs'] ?? null) ? $p['specs'] : (json_decode((string) ($p['specs'] ?? ''), true) ?: []);
        return array_values(array_filter(array_map(fn($s) => ['k' => self::norm((string) ($s['k'] ?? '')), 'v' => self::norm((string) ($s['v'] ?? ''))], $specs), fn($s) => $s['k'] !== '' && $s['v'] !== ''));
    }

    /** Ürün sayfasındaki açıklama bölümü (şablon kapalıysa null). */
    public function render(array $p): ?string
    {
        $cfg = $this->config();
        if (!$cfg['enabled']) {
            return null;
        }
        $parsed = self::parse((string) ($p['description'] ?? ''));
        $all = [];
        $seen = [];
        foreach (array_merge($this->specPairs($p), $parsed['pairs']) as $pair) {
            $k = tr_lower($pair['k']);
            if (self::emptyValue($pair['v'])) {
                continue;   // kaynakta "0" ya da "-" bilgi yok demek: gösterilmez
            }
            if (!isset($seen[$k])) {   // aynı özellik iki kez yazılmaz (ürün özellik listesi önce)
                $seen[$k] = true;
                $all[] = $pair;
            }
        }
        $box = '';
        $specs = [];
        $info = [];
        foreach ($all as $pair) {
            $k = tr_lower($pair['k']);
            if (preg_match(self::BOX, $k)) {
                $box = $pair['v'];
            } elseif (preg_match(self::WARRANTY, $k)) {
                continue;
            } elseif (preg_match(self::INFO_KEYS, $k)) {
                $info[] = $pair;
            } else {
                $specs[] = $pair;
            }
        }
        $highlights = [];
        foreach ($specs as $pair) {
            $k = tr_lower($pair['k']);
            foreach ($cfg['highlights'] as $h) {
                if (str_contains($k, $h) && mb_strlen($pair['v']) <= 80) {
                    $highlights[] = $pair;
                    break;
                }
            }
            if (count($highlights) >= 6) {
                break;
            }
        }
        $brand = '';
        if ((int) ($p['brand_id'] ?? 0)) {
            $brand = (string) ($p['brand_name'] ?? '') ?: (string) $this->app->db()->value('SELECT name FROM brands WHERE id = ?', [(int) $p['brand_id']]);
        }
        $base = array_filter(['Marka' => $brand, 'Model' => (string) ($p['model'] ?? ''), 'Barkod' => (string) ($p['barcode'] ?? ''), 'Stok kodu' => (string) ($p['sku'] ?? '')], fn($v) => trim($v) !== '');
        $infoRows = array_merge(array_map(fn($k, $v) => ['k' => $k, 'v' => $v], array_keys($base), array_values($base)),
            array_values(array_filter($info, fn($x) => !in_array(tr_lower($x['k']), ['marka', 'model', 'barkod'], true))));
        $proseText = trim(strip_tags($parsed['prose']));
        $about = $proseText !== '' ? clean_html($parsed['prose']) : (trim((string) ($p['short_description'] ?? '')) !== '' ? '<p>' . e((string) $p['short_description']) . '</p>' : '');
        $warranty = $this->warrantyText($p, $parsed);
        $dispatch = trim((string) setting('store.dispatch_text', ''));
        $data = ['highlights' => $highlights, 'about' => $about, 'specs' => $specs, 'box' => $box, 'warranty' => $warranty, 'dispatch' => $dispatch,
            'info' => $infoRows, 'cfg' => $cfg, 'p' => $p];
        return $this->app->view()->render('catalog::store/description', $data);
    }

    /**
     * Yönetim için: açıklaması bitişik yazılmış özellik metni olan (sayfada tabloya ayrılan) ürünler.
     * @return array{count: int, total: int, samples: list<array{id: int, name: string, before: string, pairs: int}>}
     */
    public function gluedReport(int $limit = 8): array
    {
        $count = 0;
        $total = 0;
        $samples = [];
        foreach ($this->app->db()->all("SELECT id, name, description FROM products WHERE description <> '' ORDER BY id") as $r) {
            $total++;
            $text = (string) $r['description'];
            $n = 0;
            if (preg_match('/\p{Ll}\p{Ll}\p{Lu}/u', strip_tags($text))) {
                foreach (preg_split('~<[^>]+>~', $text) ?: [] as $b) {
                    $n += count(self::gluedPairs(html_entity_decode($b, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                }
            }
            // satır sonları düz "br" yazısı ya da kaçışlı etiket olarak kalmış açıklamalar
            if ($n === 0 && self::repairMarkup($text) !== $text) {
                $n = max(1, count(self::parse($text)['pairs']));
            }
            if ($n > 0) {
                $count++;
                if (count($samples) < $limit) {
                    $samples[] = ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'before' => mb_strimwidth(trim(strip_tags($text)), 0, 140, '…'), 'pairs' => $n];
                }
            }
        }
        return ['count' => $count, 'total' => $total, 'samples' => $samples];
    }
}
