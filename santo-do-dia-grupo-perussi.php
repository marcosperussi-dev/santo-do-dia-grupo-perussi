<?php
/**
 * Plugin Name:       Santo do Dia – Vatican News
 * Plugin URI:        https://grupoperussi.cloud
 * Description:       Exibe o Santo do Dia com nome, história e imagem, direto do Vatican News em português. A data padrão é sempre hoje em Brasília (UTC-3), com seletor de datas, dia anterior e próximo dia.
 * Version:           1.0.2
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Grupo Perussi
 * Author URI:        https://grupoperussi.cloud
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       santo-do-dia-grupo-perussi
 * Domain Path:       /languages
 *
 * Fonte dos dados: Vatican News — https://www.vaticannews.va/pt/santo-do-dia.html
 * Feed oficial usado pelo plugin: https://www.vaticannews.va/pt/santo-do-dia.rss.xml
 * O calendário dos santos é anual e se repete: a URL do dia é /santo-do-dia/MM/DD.html (sem ano).
 */

if (!defined('ABSPATH')) {
    exit;
}

define('SANTO_GP_VERSION', '1.0.2');
define('SANTO_GP_RSS', 'https://www.vaticannews.va/pt/santo-do-dia.rss.xml');
define('SANTO_GP_BASE_URL', 'https://www.vaticannews.va/pt/santo-do-dia');
define('SANTO_GP_TZ', 'America/Sao_Paulo'); // Brasília, UTC-3

/* ------------------------------------------------------------------ */
/*  Datas — sempre em Brasília (UTC-3)                                 */
/*  O conteúdo é por mês/dia (o calendário se repete todo ano).        */
/* ------------------------------------------------------------------ */

function santo_gp_today_brasilia() {
    try {
        $now = new DateTime('now', new DateTimeZone(SANTO_GP_TZ));
    } catch (Exception $e) {
        $now = new DateTime('now');
    }
    return $now->format('Y-m-d');
}

function santo_gp_sanitize_date($raw, $fallback = null) {
    if ($fallback === null) {
        $fallback = santo_gp_today_brasilia();
    }
    if (!is_string($raw)) {
        return $fallback;
    }
    $raw = trim($raw);
    if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $raw, $m)) {
        $raw = $m[3] . '-' . $m[2] . '-' . $m[1];
    }
    if (!preg_match('#^\d{4}-\d{2}-\d{2}$#', $raw)) {
        return $fallback;
    }
    list($y, $mo, $d) = explode('-', $raw);
    if (!checkdate((int) $mo, (int) $d, (int) $y)) {
        return $fallback;
    }
    return $raw;
}

function santo_gp_format_date_pt($date_ymd) {
    $meses = array(
        1 => 'janeiro', 2 => 'fevereiro', 3 => 'março', 4 => 'abril',
        5 => 'maio', 6 => 'junho', 7 => 'julho', 8 => 'agosto',
        9 => 'setembro', 10 => 'outubro', 11 => 'novembro', 12 => 'dezembro',
    );
    $dias = array(
        'Sunday' => 'domingo', 'Monday' => 'segunda-feira', 'Tuesday' => 'terça-feira',
        'Wednesday' => 'quarta-feira', 'Thursday' => 'quinta-feira',
        'Friday' => 'sexta-feira', 'Saturday' => 'sábado',
    );
    try {
        $dt = new DateTime($date_ymd, new DateTimeZone(SANTO_GP_TZ));
    } catch (Exception $e) {
        return $date_ymd;
    }
    $dia_semana = $dias[$dt->format('l')];
    return $dia_semana . ', ' . (int) $dt->format('d') . ' de ' . $meses[(int) $dt->format('n')] . ' de ' . $dt->format('Y');
}

function santo_gp_month_day($date_ymd) {
    return substr($date_ymd, 5, 5); // MM-DD
}

function santo_gp_day_url($date_ymd) {
    list($y, $m, $d) = explode('-', $date_ymd);
    return SANTO_GP_BASE_URL . '/' . $m . '/' . $d . '.html';
}

/* ------------------------------------------------------------------ */
/*  Opções                                                             */
/* ------------------------------------------------------------------ */

function santo_gp_get_options() {
    $defaults = array(
        'cache_horas'     => 24,
        'mostrar_imagem'  => 1,
        'mostrar_outros'  => 1,
        'mostrar_credito' => 1,
    );
    $saved = get_option('santo_gp_options', array());
    if (!is_array($saved)) {
        $saved = array();
    }
    return wp_parse_args($saved, $defaults);
}

/* ------------------------------------------------------------------ */
/*  Busca dos dados                                                    */
/*  1º RSS anual oficial (traz o ano todo, imagem 1500x844 e          */
/*     biografia completa). O resultado do dia fica em cache,          */
/*     para o RSS — que é grande — só ser buscado 1x por dia.          */
/*  2º Página da lista do dia (fallback).                              */
/* ------------------------------------------------------------------ */

function santo_gp_clean_html($html) {
    $html = (string) $html;
    if (trim($html) === '') {
        return '';
    }
    $html = preg_replace('#<(script|style|audio|iframe)[^>]*>.*?</\1>#is', '', $html);
    $allowed = array(
        'p' => array(), 'br' => array(), 'strong' => array(), 'b' => array(),
        'em' => array(), 'i' => array(), 'u' => array(), 'span' => array(),
        'a' => array('href' => array(), 'target' => array(), 'rel' => array()),
        'ul' => array(), 'ol' => array(), 'li' => array(),
        'blockquote' => array(), 'h2' => array(), 'h3' => array(), 'h4' => array(),
    );
    $html = wp_kses($html, $allowed);
    $html = preg_replace('#<p>\s*(<br\s*/?>)*\s*</p>#i', '', $html);
    return trim($html);
}

/**
 * Divide a história em introdução (1º parágrafo) e restante.
 * Igual ao modelo das Festas Litúrgicas: o cartão mostra a imagem
 * grande, o nome e a introdução; o restante da história abre em
 * dropdown ao clicar em "Ver texto completo".
 * Devolve array('intro' => ..., 'resto' => ...). Se só houver um
 * parágrafo, o resto fica vazio e não há botão.
 */
function santo_gp_split_history($history) {
    $history = trim((string) $history);
    if ($history === '') {
        return array('intro' => '', 'resto' => '');
    }
    if (!preg_match_all('#<p>.*?</p>#is', $history, $m) || count($m[0]) < 2) {
        return array('intro' => $history, 'resto' => '');
    }
    $paras = $m[0];
    $intro = $paras[0];
    $resto = implode('', array_slice($paras, 1));
    // Conteúdo fora de <p> (títulos, listas) vai junto com o resto.
    $fora = trim(preg_replace('#<p>.*?</p>#is', '', $history));
    if ($fora !== '') {
        $resto .= $fora;
    }
    return array('intro' => $intro, 'resto' => $resto);
}

function santo_gp_name_from_title($title) {
    $title = trim((string) $title);
    // Título no RSS: "Nossa Senhora de Loreto - 10 dezembro"
    $title = preg_replace('/\s+-\s*\d{1,2}\s+[a-zç]+$/iu', '', $title);
    return trim($title);
}

function santo_gp_title_matches_date($title, $mmdd) {
    // Confere pelo sufixo "- D mês" do título.
    $meses_pt = array(
        'janeiro' => '01', 'fevereiro' => '02', 'março' => '03', 'abril' => '04',
        'maio' => '05', 'junho' => '06', 'julho' => '07', 'agosto' => '08',
        'setembro' => '09', 'outubro' => '10', 'novembro' => '11', 'dezembro' => '12',
    );
    if (preg_match('/-\s*(\d{1,2})\s+([a-zç]+)/iu', (string) $title, $m)) {
        $mes = isset($meses_pt[function_exists('mb_strtolower') ? mb_strtolower($m[2], 'UTF-8') : strtolower($m[2])]) ? $meses_pt[function_exists('mb_strtolower') ? mb_strtolower($m[2], 'UTF-8') : strtolower($m[2])] : '';
        if ($mes !== '') {
            $found = $mes . '-' . str_pad((int) $m[1], 2, '0', STR_PAD_LEFT);
            return $found === $mmdd;
        }
    }
    return false;
}

function santo_gp_from_rss($date_ymd) {
    $mmdd = santo_gp_month_day($date_ymd);
    $response = wp_remote_get(SANTO_GP_RSS, array(
        'timeout'    => 20,
        'user-agent' => 'WordPress/Santo-do-Dia-Grupo-Perussi',
        'headers'    => array('Accept' => 'application/rss+xml, application/xml, text/xml'),
    ));
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        return null;
    }
    $body = wp_remote_retrieve_body($response);
    if (!$body) {
        return null;
    }

    libxml_use_internal_errors(true);
    $xml = simplexml_load_string($body, 'SimpleXMLElement', LIBXML_NOCDATA);
    if (!$xml || !isset($xml->channel->item)) {
        return null;
    }

    $saints = array();
    foreach ($xml->channel->item as $item) {
        $title = (string) $item->title;
        $pub = (string) $item->pubDate;
        $matches = false;

        // 1) pubDate (00:00 +0100) — mês/dia do item.
        if ($pub) {
            try {
                $dt = new DateTime($pub);
                if ($dt->format('m-d') === $mmdd) {
                    $matches = true;
                }
            } catch (Exception $e) {
                // cai para o teste do título abaixo
            }
        }
        // 2) sufixo do título "- 10 dezembro".
        if (!$matches && santo_gp_title_matches_date($title, $mmdd)) {
            $matches = true;
        }
        if (!$matches) {
            continue;
        }

        $image = '';
        $namespaces = $item->getNamespaces(true);
        if (isset($namespaces['media'])) {
            $media = $item->children($namespaces['media']);
            if (isset($media->content)) {
                $attrs = $media->content->attributes();
                if (isset($attrs['url'])) {
                    $image = (string) $attrs['url'];
                }
            }
        }

        $saints[] = array(
            'name'    => santo_gp_name_from_title($title),
            'link'    => (string) $item->link,
            'image'   => $image,
            'history' => santo_gp_clean_html((string) $item->description),
        );
    }

    if (empty($saints)) {
        return null;
    }

    // A ordem do RSS não é a da página — ordena pelo destaque da lista.
    $saints = santo_gp_sort_saints($date_ymd, $saints);

    return array(
        'date'   => $date_ymd,
        'mmdd'   => $mmdd,
        'link'   => santo_gp_day_url($date_ymd),
        'saints' => $saints,
        'source' => 'rss',
    );
}

/**
 * Ordem correta do dia.
 *
 * A ordem dos itens no RSS NÃO é a ordem da página: em 10/12/2026, por
 * exemplo, o RSS traz 1º S. Mauro (sem imagem, texto curto), 2º Nossa
 * Senhora de Loreto (com imagem, biografia longa) e 3º S. Gregório III.
 * Na página, a ordem é 1º Loreto (destaque), 2º Gregório III, 3º Mauro.
 *
 * Por isso o destaque NÃO pode ser o 1º item do RSS. A ordem certa é a
 * da página da lista (/santo-do-dia/MM/DD.html): procuramos a posição
 * de cada nome no HTML da lista e ordenamos por ela. Se a lista não
 * puder ser lida, usamos como critério a biografia mais longa + imagem.
 */
function santo_gp_sort_saints($date_ymd, $saints) {
    if (count($saints) <= 1) {
        return $saints;
    }

    $url = santo_gp_day_url($date_ymd);
    $response = wp_remote_get($url, array(
        'timeout'    => 15,
        'user-agent' => 'WordPress/Santo-do-Dia-Grupo-Perussi',
        'headers'    => array('Accept' => 'text/html'),
    ));
    if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
        $html = wp_remote_retrieve_body($response);
        if ($html) {
            $positions = array();
            foreach ($saints as $i => $saint) {
                // Procura o nome (ou a primeira parte distintiva dele) no HTML.
                $pos = false;
                $name = trim($saint['name']);
                if ($name !== '') {
                    $pos = function_exists('mb_stripos') ? mb_stripos($html, $name, 0, 'UTF-8') : stripos($html, $name);
                }
                if ($pos === false) {
                    // Tenta sem o "S. " / "Santa " inicial e sem o subtítulo após a vírgula.
                    $short = preg_replace('/^(S\.|Santa|São|Beato|Beata)\s+/iu', '', $name);
                    $short = trim(explode(',', $short)[0]);
                    if ($short !== '') {
                        $pos = function_exists('mb_stripos') ? mb_stripos($html, $short, 0, 'UTF-8') : stripos($html, $short);
                    }
                }
                $positions[$i] = ($pos === false) ? PHP_INT_MAX : $pos;
            }
            $found = 0;
            foreach ($positions as $p) {
                if ($p !== PHP_INT_MAX) $found++;
            }
            if ($found >= 2) {
                $order = array_keys($positions);
                usort($order, function ($a, $b) use ($positions) {
                    return $positions[$a] <=> $positions[$b];
                });
                $sorted = array();
                foreach ($order as $i) {
                    $sorted[] = $saints[$i];
                }
                return $sorted;
            }
        }
    }

    // Fallback: destaque = imagem + biografia mais longa.
    usort($saints, function ($a, $b) {
        $score_a = (!empty($a['image']) ? 100000 : 0) + strlen(wp_strip_all_tags($a['history']));
        $score_b = (!empty($b['image']) ? 100000 : 0) + strlen(wp_strip_all_tags($b['history']));
        return $score_b <=> $score_a;
    });
    return $saints;
}

function santo_gp_from_page($date_ymd) {
    $url = santo_gp_day_url($date_ymd);
    $response = wp_remote_get($url, array(
        'timeout'    => 15,
        'user-agent' => 'WordPress/Santo-do-Dia-Grupo-Perussi',
        'headers'    => array('Accept' => 'text/html'),
    ));
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        return null;
    }
    $html = wp_remote_retrieve_body($response);
    if (!$html) {
        return null;
    }

    // Imagem do santo em destaque (rendition 1500x844, se existir no HTML).
    $image = '';
    if (preg_match('#https://www\.vaticannews\.va/content/dam/vaticannews/santi/[^"\']+?cq5dam\.thumbnail\.cropped\.1500\.844\.jpeg#i', $html, $m)) {
        $image = $m[0];
    } elseif (preg_match('#https://www\.vaticannews\.va/content/dam/vaticannews/santi/[^"\']+?cq5dam\.thumbnail\.cropped\.250\.141\.jpeg#i', $html, $m)) {
        $image = $m[0];
    }

    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    $xpath = new DOMXPath($dom);

    // Nome: primeiro h1 que não seja "Santo do dia".
    $name = '';
    $h1s = $xpath->query('//h1');
    if ($h1s) {
        foreach ($h1s as $h1) {
            $t = trim($h1->textContent);
            if ($t !== '' && stripos($t, 'Santo do dia') === false) {
                $name = $t;
                break;
            }
        }
    }
    // Texto: parágrafos da página, sem o banner/menu.
    $text = '';
    $ps = $xpath->query('//p');
    if ($ps) {
        foreach ($ps as $p) {
            $t = trim($p->textContent);
            if (strlen($t) > 40) {
                $text .= '<p>' . esc_html($t) . '</p>';
            }
        }
    }
    if ($name === '' && $text === '') {
        return null;
    }

    return array(
        'date'   => $date_ymd,
        'mmdd'   => santo_gp_month_day($date_ymd),
        'link'   => $url,
        'saints' => array(array(
            'name'    => $name,
            'link'    => $url,
            'image'   => $image,
            'history' => santo_gp_clean_html($text),
        )),
        'source' => 'pagina',
    );
}

function santo_gp_get_day($date_ymd) {
    $date_ymd = santo_gp_sanitize_date($date_ymd);
    $options = santo_gp_get_options();
    $cache_horas = max(1, (int) $options['cache_horas']);
    // Cache por mês/dia — o conteúdo se repete todo ano.
    // Prefixo v2: invalida o cache da 1.0.0, que usava o 1º item do RSS como destaque.
    $key = 'santo_gp2_' . santo_gp_month_day($date_ymd);

    $cached = get_transient($key);
    if (is_array($cached) && !empty($cached['saints'])) {
        $cached['date'] = $date_ymd;
        $cached['link'] = santo_gp_day_url($date_ymd);
        return $cached;
    }

    $data = santo_gp_from_rss($date_ymd);
    if (!$data) {
        $data = santo_gp_from_page($date_ymd);
    }
    if (!$data) {
        return null;
    }
    set_transient($key, $data, $cache_horas * HOUR_IN_SECONDS);
    return $data;
}

function santo_gp_clear_cache() {
    global $wpdb;
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_santo_gp_%' OR option_name LIKE '_transient_timeout_santo_gp_%' OR option_name LIKE '_transient_santo_gp2_%' OR option_name LIKE '_transient_timeout_santo_gp2_%'");
}

/* ------------------------------------------------------------------ */
/*  Assets                                                             */
/* ------------------------------------------------------------------ */

function santo_gp_enqueue_assets() {
    wp_enqueue_style(
        'santo-do-dia-gp',
        plugins_url('assets/css/style.css', __FILE__),
        array(),
        SANTO_GP_VERSION
    );
    wp_enqueue_script(
        'santo-do-dia-gp',
        plugins_url('assets/js/script.js', __FILE__),
        array(),
        SANTO_GP_VERSION,
        true
    );
}

/* ------------------------------------------------------------------ */
/*  Renderização / Shortcode                                           */
/* ------------------------------------------------------------------ */

function santo_gp_render($atts = array()) {
    $options = santo_gp_get_options();
    $atts = shortcode_atts(array(
        'data'            => '',
        'mostrar_imagem'  => $options['mostrar_imagem'] ? 'sim' : 'nao',
        'mostrar_outros'  => $options['mostrar_outros'] ? 'sim' : 'nao',
        'titulo'          => '', // Sem título por padrão — a página já tem o seu próprio título.
    ), $atts, 'santo_do_dia');

    $today = santo_gp_today_brasilia();

    // Prioridade: ?santo_data= na URL > atributo data do shortcode > hoje (Brasília).
    $requested = '';
    if (isset($_GET['santo_data'])) {
        $requested = sanitize_text_field(wp_unslash($_GET['santo_data']));
    }
    $selected = $requested !== '' ? $requested : $atts['data'];
    $selected = santo_gp_sanitize_date($selected, $today);

    $prev = date('Y-m-d', strtotime($selected . ' -1 day'));
    $next = date('Y-m-d', strtotime($selected . ' +1 day'));
    $is_today = ($selected === $today);

    santo_gp_enqueue_assets();

    $data = santo_gp_get_day($selected);
    $featured = ($data && !empty($data['saints'])) ? $data['saints'][0] : null;
    $others = ($data && count($data['saints']) > 1) ? array_slice($data['saints'], 1) : array();

    ob_start();
    ?>
    <div class="santo-do-dia-gp" data-data="<?php echo esc_attr($selected); ?>">
        <header class="santo-gp-header">
            <?php if (trim($atts['titulo']) !== '') : ?>
                <h2 class="santo-gp-title"><?php echo esc_html($atts['titulo']); ?></h2>
            <?php endif; ?>
            <p class="santo-gp-date"><?php echo esc_html(santo_gp_format_date_pt($selected)); ?><?php if ($is_today) : ?> <span class="santo-gp-hoje">• Hoje</span><?php endif; ?></p>
        </header>

        <nav class="santo-gp-nav" aria-label="Selecionar data">
            <a class="santo-gp-btn santo-gp-prev" href="<?php echo esc_url(add_query_arg('santo_data', $prev)); ?>">&larr; Dia anterior</a>
            <form class="santo-gp-form" method="get" action="<?php echo esc_url(get_permalink()); ?>">
                <?php
                foreach ($_GET as $k => $v) {
                    if ($k === 'santo_data') continue;
                    if (is_string($v)) {
                        echo '<input type="hidden" name="' . esc_attr($k) . '" value="' . esc_attr($v) . '">';
                    }
                }
                ?>
                <label class="santo-gp-label" for="santo-gp-data">Escolher data</label>
                <input class="santo-gp-date-input" type="date" id="santo-gp-data" name="santo_data"
                    value="<?php echo esc_attr($selected); ?>" min="2020-01-01">
                <button class="santo-gp-btn santo-gp-ver" type="submit">Ver</button>
            </form>
            <a class="santo-gp-btn santo-gp-next" href="<?php echo esc_url(add_query_arg('santo_data', $next)); ?>">Próximo dia &rarr;</a>
            <?php if (!$is_today) : ?>
                <a class="santo-gp-btn santo-gp-hoje-btn" href="<?php echo esc_url(remove_query_arg('santo_data')); ?>">Voltar para hoje</a>
            <?php endif; ?>
        </nav>

        <?php if (!$featured) : ?>
            <div class="santo-gp-erro">
                <p>Não foi possível carregar o Santo do Dia de <?php echo esc_html(santo_gp_format_date_pt($selected)); ?> no momento.</p>
                <p>Tente novamente em alguns minutos ou veja direto na fonte:
                    <a href="<?php echo esc_url(santo_gp_day_url($selected)); ?>" target="_blank" rel="noopener">Vatican News — Santo do Dia</a>.
                </p>
            </div>
        <?php else : ?>
            <?php $destaque = santo_gp_split_history($featured['history']); ?>
            <article class="santo-gp-card santo-gp-destaque">
                <?php if ($atts['mostrar_imagem'] === 'sim' && !empty($featured['image'])) : ?>
                    <figure class="santo-gp-imagem">
                        <img src="<?php echo esc_url($featured['image']); ?>" alt="<?php echo esc_attr($featured['name']); ?>" loading="lazy">
                    </figure>
                <?php endif; ?>
                <h3 class="santo-gp-nome"><?php echo esc_html($featured['name']); ?></h3>
                <?php if (!empty($destaque['intro'])) : ?>
                    <div class="santo-gp-intro"><?php echo $destaque['intro']; // já filtrado por wp_kses ?></div>
                <?php endif; ?>
                <?php if (!empty($destaque['resto'])) : ?>
                    <p class="santo-gp-ler-mais">
                        <button type="button" class="santo-gp-btn santo-gp-expandir" aria-expanded="false">Ver texto completo &#9660;</button>
                    </p>
                    <div class="santo-gp-detalhe" hidden>
                        <div class="santo-gp-historia"><?php echo $destaque['resto']; // já filtrado por wp_kses ?></div>
                        <?php if (!empty($featured['link'])) : ?>
                            <p><a href="<?php echo esc_url($featured['link']); ?>" target="_blank" rel="noopener">Ver no Vatican News &rarr;</a></p>
                        <?php endif; ?>
                    </div>
                <?php elseif (!empty($featured['link'])) : ?>
                    <p class="santo-gp-ler-mais"><a href="<?php echo esc_url($featured['link']); ?>" target="_blank" rel="noopener">Ver no Vatican News &rarr;</a></p>
                <?php endif; ?>
            </article>

            <?php if ($atts['mostrar_outros'] === 'sim' && !empty($others)) : ?>
                <section class="santo-gp-outros">
                    <h3>Também neste dia</h3>
                    <?php foreach ($others as $saint) : ?>
                        <?php $outro = santo_gp_split_history($saint['history']); ?>
                        <article class="santo-gp-card santo-gp-outro">
                            <?php if ($atts['mostrar_imagem'] === 'sim' && !empty($saint['image'])) : ?>
                                <figure class="santo-gp-imagem">
                                    <img src="<?php echo esc_url($saint['image']); ?>" alt="<?php echo esc_attr($saint['name']); ?>" loading="lazy">
                                </figure>
                            <?php endif; ?>
                            <h4><?php echo esc_html($saint['name']); ?></h4>
                            <?php if (!empty($outro['intro'])) : ?>
                                <div class="santo-gp-intro"><?php echo $outro['intro']; ?></div>
                            <?php endif; ?>
                            <?php if (!empty($outro['resto'])) : ?>
                                <p class="santo-gp-ler-mais">
                                    <button type="button" class="santo-gp-btn santo-gp-expandir" aria-expanded="false">Ver texto completo &#9660;</button>
                                </p>
                                <div class="santo-gp-detalhe" hidden>
                                    <div class="santo-gp-historia"><?php echo $outro['resto']; ?></div>
                                    <?php if (!empty($saint['link'])) : ?>
                                        <p><a href="<?php echo esc_url($saint['link']); ?>" target="_blank" rel="noopener">Ver no Vatican News &rarr;</a></p>
                                    <?php endif; ?>
                                </div>
                            <?php elseif (!empty($saint['link'])) : ?>
                                <p><a href="<?php echo esc_url($saint['link']); ?>" target="_blank" rel="noopener">Ver no Vatican News &rarr;</a></p>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>
        <?php endif; ?>

        <footer class="santo-gp-footer">
            <p>Fonte: <a href="<?php echo esc_url($data ? $data['link'] : santo_gp_day_url($selected)); ?>" target="_blank" rel="noopener">Vatican News — Santo do Dia</a></p>
            <p class="santo-gp-credito">Desenvolvido por <a href="https://grupoperussi.cloud" target="_blank" rel="noopener">Grupo Perussi</a> — grupoperussi.cloud</p>
        </footer>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode('santo_do_dia', 'santo_gp_render');
add_shortcode('santo-do-dia', 'santo_gp_render');

/* ------------------------------------------------------------------ */
/*  Widget                                                             */
/* ------------------------------------------------------------------ */

class Santo_GP_Widget extends WP_Widget {
    public function __construct() {
        parent::__construct(
            'santo_gp_widget',
            'Santo do Dia — Grupo Perussi',
            array('description' => 'Exibe o Santo do Dia do Vatican News, com nome, história e imagem.')
        );
    }
    public function widget($args, $instance) {
        echo $args['before_widget'];
        if (!empty($instance['title'])) {
            echo $args['before_title'] . esc_html($instance['title']) . $args['after_title'];
        }
        echo santo_gp_render(array('titulo' => ''));
        echo $args['after_widget'];
    }
    public function form($instance) {
        $title = isset($instance['title']) ? $instance['title'] : 'Santo do Dia';
        ?>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('title')); ?>">Título:</label>
            <input class="widefat" id="<?php echo esc_attr($this->get_field_id('title')); ?>"
                name="<?php echo esc_attr($this->get_field_name('title')); ?>" type="text"
                value="<?php echo esc_attr($title); ?>">
        </p>
        <?php
    }
    public function update($new_instance, $old_instance) {
        $instance = array();
        $instance['title'] = sanitize_text_field($new_instance['title']);
        return $instance;
    }
}
add_action('widgets_init', function () {
    register_widget('Santo_GP_Widget');
});

/* ------------------------------------------------------------------ */
/*  Página de configurações                                            */
/* ------------------------------------------------------------------ */

add_action('admin_menu', function () {
    add_options_page(
        'Santo do Dia',
        'Santo do Dia',
        'manage_options',
        'santo-do-dia-gp',
        'santo_gp_settings_page'
    );
});

add_action('admin_init', function () {
    register_setting('santo_gp_options', 'santo_gp_options', array(
        'sanitize_callback' => function ($input) {
            $out = array();
            $out['cache_horas'] = max(1, (int) ($input['cache_horas'] ?? 24));
            foreach (array('mostrar_imagem', 'mostrar_outros', 'mostrar_credito') as $k) {
                $out[$k] = !empty($input[$k]) ? 1 : 0;
            }
            return $out;
        },
    ));
});

function santo_gp_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    if (isset($_POST['santo_gp_limpar_cache']) && check_admin_referer('santo_gp_limpar_cache')) {
        santo_gp_clear_cache();
        echo '<div class="notice notice-success"><p>Cache do Santo do Dia limpo.</p></div>';
    }
    $options = santo_gp_get_options();
    ?>
    <div class="wrap">
        <h1>Santo do Dia</h1>
        <p>Plugin desenvolvido por <strong><a href="https://grupoperussi.cloud" target="_blank" rel="noopener">Grupo Perussi</a></strong> — grupoperussi.cloud</p>
        <p>Fonte: <a href="https://www.vaticannews.va/pt/santo-do-dia.html" target="_blank" rel="noopener">Vatican News — Santo do Dia</a></p>

        <h2>Como usar</h2>
        <p>Crie ou edite uma página e cole o shortcode:</p>
        <p><code>[santo_do_dia]</code></p>
        <p>Para fixar uma data, use <code>[santo_do_dia data="2026-12-10"]</code> — sem o atributo, o plugin sempre abre no dia atual de Brasília (UTC-3). O calendário dos santos se repete todo ano, então a data serve pelo mês e dia.</p>
        <p>Para ocultar a imagem ou os outros santos do dia: <code>[santo_do_dia mostrar_imagem="nao" mostrar_outros="nao"]</code></p>

        <form method="post" action="options.php">
            <?php settings_fields('santo_gp_options'); ?>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="santo_gp_cache">Cache (horas)</label></th>
                    <td><input type="number" id="santo_gp_cache" name="santo_gp_options[cache_horas]" value="<?php echo esc_attr($options['cache_horas']); ?>" min="1" max="168"> <span class="description">O feed do Santo do Dia cobre o ano todo e é grande, por isso o resultado de cada dia fica em cache por esse tempo.</span></td>
                </tr>
                <?php foreach (array('mostrar_imagem' => 'Mostrar a imagem do santo', 'mostrar_outros' => 'Mostrar os outros santos do dia') as $k => $label) : ?>
                <tr>
                    <th scope="row"><?php echo esc_html($label); ?></th>
                    <td><input type="checkbox" name="santo_gp_options[<?php echo esc_attr($k); ?>]" value="1" <?php checked($options[$k], 1); ?>></td>
                </tr>
                <?php endforeach; ?>
            </table>
            <?php submit_button('Salvar configurações'); ?>
        </form>

        <form method="post">
            <?php wp_nonce_field('santo_gp_limpar_cache'); ?>
            <p><button type="submit" name="santo_gp_limpar_cache" class="button">Limpar cache agora</button></p>
        </form>
    </div>
    <?php
}

register_deactivation_hook(__FILE__, 'santo_gp_clear_cache');
