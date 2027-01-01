<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a run of the Site keeper may claim: nothing it did not
 * read in that run. A change names only records the run opened, a link leads
 * to an address of the site any visitor opens or to a source the run read,
 * an amount stands in what the run was told, and what comes from the web
 * carries its address. A change that does not hold is refused; a sentence of
 * the report that does not hold is left out, which it says. Each refusal is a
 * line of the run (why "unread").
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_context.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_before.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_reading.php');

/** The entry of a source whose address could not be read. An address is compared in small letters, so none opens it. */
define('WS_KEEPER_SOURCE_UNREAD', 'UNREAD');

/** From how many characters a text written after a read of the web is an article. */
define('WS_KEEPER_ARTICLE_CHARS', 500);

// ----------------------------------------------------------------------------
// Figures and addresses in a text
// ----------------------------------------------------------------------------

/**
 * A text with every match of a pattern replaced. One the pattern could not
 * finish stays as it was, never empty. Pure.
 *
 * @param string         $pattern
 * @param string|Closure $with
 * @param string         $text
 * @param bool           $read    set to false where the pattern gave up
 * @return string
 */
function ws_keeper_text_replaced($pattern, $with, $text, &$read)
{
    $done = true;
    $new = ws_keeper_reading('replace', $pattern, $text, $done, $with);
    $read = $read && $done;

    return $done ? $new : $text;
}

/**
 * A number as one key however it is written: 1.250,00 and 1,250 and 1250.
 * One separator with three digits after it is a thousands one, unless the
 * number begins with 0. Pure.
 *
 * @param string $number
 * @return string
 */
function ws_keeper_figure_key($number)
{
    // Its digits, points and commas, without a pattern that could give up.
    $number = str_replace(array('+', '-'), '', (string) filter_var((string) $number, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION | FILTER_FLAG_ALLOW_THOUSAND));
    $last = max((int) strrpos($number, '.'), (int) strrpos($number, ','));
    $decimals = '';

    if ($last > 0) {
        $mixed = (strpos($number, '.') !== false) && (strpos($number, ',') !== false);
        $once = (substr_count($number, $number[$last]) === 1);
        $after = strlen($number) - $last - 1;

        if ($once && ($mixed || ($after !== 3) || ($number[0] === '0'))) {
            $decimals = rtrim(substr($number, $last + 1), '0');
            $number = substr($number, 0, $last);
        }
    }

    $whole = ltrim(str_replace(array('.', ','), '', $number), '0');

    return (($whole === '') ? '0' : $whole) . (($decimals !== '') ? '.' . $decimals : '');
}

/**
 * What a magnitude word or its abbreviation multiplies by, as a number of
 * zeros. "B" is "bin" beside a lira and billion elsewhere, "T" thousand beside
 * a euro after it (T€, TEUR), "billion" 12 zeros where French counts with it
 * (billions d'euros). Pure.
 *
 * @param string $word
 * @param string $before the currency before the number, '' for none
 * @param string $after  the currency after the word with what joins them
 * @param bool   $read   set to false where a pattern gave up
 * @return int
 */
function ws_keeper_magnitude_zeros($word, $before, $after, &$read)
{
    $word = rtrim(mb_strtolower(str_replace(array('İ', '&oacute;'), array('i', 'ó'), $word)), '.');

    if ($word === 'b') {
        return ws_keeper_reading('match', '/₺|TL|TRY|l[iİ]ra/ui', $before . $after, $read) ? 3 : 9;
    }

    if ($word === 't') {
        return ws_keeper_reading('match', '/€|EUR/ui', $after, $read) ? 3 : 12;
    }

    if (ws_keeper_reading('match', '/^billions?$/', $word, $read)) {
        return ws_keeper_reading('match', '/^\W*d(?:e\W|\W)/ui', $after, $read) ? 12 : 9;
    }

    foreach (array(
        9  => '/^(?:(?:mil|thousand)\W.+|milyar|milliard.*|millardos?|mlr|mrd|mr|mia|mds?|bn|bln)$/u',
        12 => '/^(?:trilyon|trillions?|trn|tn|bill.+)$/u',
        3  => '/^(?:bin|thousand|thsd|tausend|tsd|mil|mille|milliers?|k)$/u',
    ) as $zeros => $words) {
        if (ws_keeper_reading('match', $words, $word, $read)) {
            return $zeros;
        }
    }

    return 6;
}

/**
 * The amounts of a text written with a magnitude word (305 bin lira, $1.5
 * million, 3 millones de euros, 1 milyon 250 bin TL), each under the key of
 * its value, and the text without them. Turkish, English, German, Spanish and
 * French. The same words without a currency are no amount: only their keys
 * are given (bare). Pure.
 *
 * @param string $text
 * @return array found (text, key, amount, worded), text, bare (keys), read
 *               (false where a pattern gave up: found then may miss one)
 */
function ws_keeper_magnitudes_in($text)
{
    // Gaps and digits give nothing back and every repeat has a bound, so that a
    // long text costs a pattern no more than its length.
    $gap = '(?:\h|&nbsp;|&#160;|&thinsp;|&#8239;)';
    $gaps = '(?:\h++|&nbsp;|&#160;|&thinsp;|&#8239;)';
    $many = '(?:mil|thousand)' . $gaps . '++mill(?:ones|[oó]n|&oacute;n|ion)|b[iİ]n|thousand|thsd|tausend|tsd|mille|milliers?|mil|m[iİ]lyon|mill(?:ion(?:en|s)?|ones|[oó]n|&oacute;n)|mlyn|mln|mio|mill|mn'
        . '|m[iİ]lyar|milliard(?:en|e|s)?|millardos?|mlr|mrd|bln|bn|tr[iİ]lyon|trillions?|trn|tn|bill(?:ion(?:en|s)?|ones|[oó]n|&oacute;n)';
    // Letters that are a measure or a name as well: only right between a number and a currency.
    $letters = 'mds?|mia|mr|mm|k|m|b|t';
    $end = '(?:(?![\p{L}\p{N}])|(?=(?:TL|TRY|USD|EUR|GBP)(?!\p{L})))\.?';
    $number = '(?<![\p{L}\p{N}])\d++(?:[.,\x{00A0}\x{202F}]\d++){0,12}+';
    $small = '\d{1,3}(?:[.,]\d{1,2})?';
    $money = '(?:[₺$€£¥](?!\d)|&euro;|(?:(?:US|ABD|Türk|Amerikan)(?:-|' . $gap . ')?)?(?:(?:TL|TRY|USD|EUR|GBP)(?!\p{L})|l[iİ]ra|euro|d[oó]lar|dollar))';
    $after = $gaps . '*+(?:de' . $gaps . '++|d(?:[\'’]|&#0?39;|&rsquo;|&apos;)' . $gaps . '*+)?' . $money;
    // Not the currency of a number before it (45 TL 3 bin).
    $before = '(?<!\d)(?<!\d\h)(?:[₺$€£¥]|&euro;|(?<!\p{L})(?:TL|TRY|USD|EUR|GBP|lira|euro|dolar|dollars?)(?!\p{L}))' . $gap . '?';
    $found = array();
    $bare = array();

    $value = function ($terms, $before, $after) use ($number, $gaps, $many, $letters, $end) {
        $whole = true;
        $each = ws_keeper_reading('all', '/(' . $number . ')' . $gaps . '*+(?:(' . $many . '|' . $letters . ')' . $end . ')?/ui', $terms, $whole);
        $total = 0;
        $unit = 0;

        foreach ($each as $one) {
            $word = $one[2] ?? '';
            // "$1.125 billion" and "1,125 milyar": three digits after the language's decimal sign.
            // An abbreviation several languages share tells by a $ or £ before it alone.
            $shared = (bool) ws_keeper_reading('match', '/^(?:mn|ml[nr]|mm|mr|[kmbt])$/i', $word, $whole);
            $english = $shared ? (bool) ws_keeper_reading('match', '/[$£]/u', $before, $whole)
                : (ws_keeper_reading('match', '/^(?:thousand|million|billions?|trillions?|bn|bln)$/i', $word, $whole) && !ws_keeper_reading('match', '/^\W*d(?:e\W|\W)/ui', $after, $whole));
            $decimal = ($word !== '') && ($english || !$shared) && ws_keeper_reading('match', $english ? '/^\d{1,3}\.\d{3}$/' : '/^\d{1,3},\d{3}$/', $one[1], $whole);
            $times = ($word === '') ? 1 : pow(10, ws_keeper_magnitude_zeros($word, $before, $after, $whole));
            $part = (float) ws_keeper_figure_key($one[1] . ($decimal ? '0' : '')) * $times;
            // A part belongs to the one before it only where it is smaller than its unit.
            $total = ($part < $unit) ? $total + $part : $part;
            $unit = $times;
        }

        return ($each && $whole) ? ws_keeper_figure_key(number_format($total, 2, '.', '')) : 'unread';
    };
    $read = true;
    $take = function ($pattern) use (&$text, &$found, &$read, $value) {
        $new = array();
        $done = true;
        $text = ws_keeper_text_replaced($pattern, function ($m) use (&$new, $value) {
            $new[] = array('text' => trim($m[0]), 'key' => $value($m[2], $m[1], $m[3] ?? ''), 'amount' => true, 'worded' => true);

            return ' ; ';
        }, $text, $done);
        $read = $read && $done;
        $found = $done ? array_merge($found, $new) : $found;
    };

    $take('/(' . $before . ')?(' . $number . $gaps . '*+(?:' . $many . ')' . $end . '(?:' . $gaps . '++' . $small . $gaps . '*+(?:' . $many . ')' . $end . '){0,4}(?:' . $gaps . '++' . $small . '(?!\d))?)(' . $after . ')/ui');
    $take('/(' . $before . ')?(' . $number . $gap . '?(?:' . $letters . ')' . $end . ')(' . $after . ')(?!\h?\d)/ui');
    $take('/(' . $before . ')(' . $number . '(?:' . $gaps . '*+(?:' . $many . ')|(?:' . $letters . '))' . $end . ')/ui');

    // These only open what a later claim says: one that could not be read opens nothing.
    foreach (ws_keeper_reading('all', '/' . $number . $gaps . '*+(?:' . $many . ')' . $end . '(?:' . $gaps . '++' . $small . $gaps . '*+(?:' . $many . ')' . $end . '){0,4}/ui', $text, $bare_read) as $one) {
        $bare[] = $value($one[0], '', '');
    }

    $bare = array_values(array_diff($bare, array('unread')));

    return array('found' => $found, 'text' => $text, 'bare' => $bare, 'read' => $read);
}

/**
 * Does a figure stand in what was read? One with a magnitude word also stands
 * where the same words were read without the currency. Pure.
 *
 * @param array $one  of ws_keeper_figures_in()
 * @param array $keys ws_keeper_figure_keys()
 * @return bool
 */
function ws_keeper_figure_stands($one, $keys)
{
    return isset($keys['k' . $one['key']]) || (!empty($one['worded']) && isset($keys['m' . $one['key']]));
}

/** A text whose broken letters are replaced: one would stop every pattern that reads letters. Pure. */
function ws_keeper_letters_whole($text)
{
    return preg_match('//u', (string) $text) ? (string) $text : (string) mb_convert_encoding((string) $text, 'UTF-8', 'UTF-8');
}

/** What names a text that could not be read to its end: its beginning. Pure. */
function ws_keeper_text_start($text)
{
    return mb_substr(trim((string) $text), 0, 60) . '…';
}

/**
 * The figures of a text: dates and times under a key of their own, numbers
 * under ws_keeper_figure_key(), and whether a sign, a code or a percentage
 * makes one an amount. An amount with a magnitude word (worded) has the key of
 * its value. Digits inside a word (3D, A4) are no figure. A text no pattern
 * can finish loses no amount: what is left of it is one more amount under the
 * key "unread", which nothing read opens. Pure.
 *
 * @param string $text
 * @param bool   $worded false to read every number by itself
 * @return array[] text, key, amount, worded where it is
 */
function ws_keeper_figures_in($text, $worded = true)
{
    $out = array();
    $text = ws_keeper_letters_whole($text);
    $read = true;
    $text = ws_keeper_text_replaced('/<[@#][a-z_]+:\d+>/', ' ', $text, $read);
    $take = function ($pattern, $key) use (&$text, &$out, &$read) {
        $new = array();
        $done = true;
        $text = ws_keeper_text_replaced($pattern, function ($found) use ($key, &$new) {
            $new[] = array('text' => $found[0], 'key' => $key($found), 'amount' => false);

            return ' ';
        }, $text, $done);
        $read = $read && $done;
        $out = $done ? array_merge($out, $new) : $out;
    };

    $take('/(?<!\d)(\d{4})-(\d{2})-(\d{2})(?!\d)/', function ($m) {
        return 'd' . $m[1] . $m[2] . $m[3];
    });
    $take('/(?<!\d)(\d{1,2})[.\/](\d{1,2})[.\/](\d{4})(?!\d)/', function ($m) {
        return 'd' . $m[3] . sprintf('%02d%02d', $m[2], $m[1]);
    });
    $take('/(?<!\d)(\d{1,2}):(\d{2})(?::\d{2})?(?!\d)/', function ($m) {
        return 't' . sprintf('%02d%02d', $m[1], $m[2]);
    });

    if ($worded) {
        $many = ws_keeper_magnitudes_in($text);
        $text = $many['text'];
        $out = array_merge($out, $many['found']);
        $read = $read && $many['read'];
    }

    $sign = '(?:[₺$€£¥%]|(?<!\p{L})(?:TL|TRY|USD|EUR|GBP|lira|euro|dolar|dollars?|percent|yüzde)(?!\p{Ll}))';
    $found = ws_keeper_reading('all', '/(' . $sign . '[\h]?)?(?<![\p{L}\p{N}])(\d+(?:[.,\x{00A0}\x{202F}]\d+){0,12})([\h]?(?:[₺$€£¥%]|(?:TL|TRY|USD|EUR|GBP|lira|euro|dolar|dollars?|percent)))?(?!\p{N})(\p{L})?/ui', $text, $read);

    foreach ($found as $one) {
        $amount = ($one[1] !== '') || (($one[3] ?? '') !== '');

        if ($amount || (($one[4] ?? '') === '')) {
            $out[] = array('text' => trim($one[1] . $one[2] . ($one[3] ?? '')), 'key' => ws_keeper_figure_key($one[2]), 'amount' => $amount);
        }
    }

    if (!$read) {
        $out[] = array('text' => mb_substr(trim($text), 0, 60), 'key' => 'unread', 'amount' => true);
    }

    return $out;
}

/**
 * The keys a text's figures are known by once it was read; a date also by
 * its parts (p), as a report may write its month as a word. An amount with a
 * magnitude word has its value beside its bare number; the words without a
 * currency open only the same words with one (m). A text that could not be read
 * to its end opens nothing, not in part either. Pure.
 *
 * @param string $text
 * @return array key => 1
 */
function ws_keeper_figure_keys($text)
{
    $keys = array();

    // A tag may stand between the number, the word and the currency.
    $many = ws_keeper_magnitudes_in(html_entity_decode(ws_keeper_plain($text), ENT_QUOTES, 'UTF-8'));

    $figures = array_merge(ws_keeper_figures_in($text, false), $many['found']);

    if (!$many['read'] || in_array('unread', array_column($figures, 'key'), true)) {
        return array();
    }

    foreach ($figures as $one) {
        $keys['k' . $one['key']] = 1;

        if ($one['key'][0] === 'd') {
            $keys += array('p' . (int) substr($one['key'], 1, 4) => 1, 'p' . (int) substr($one['key'], 5, 2) => 1, 'p' . (int) substr($one['key'], 7, 2) => 1);
        }
    }

    return $keys + array_fill_keys(array_map(function ($key) {
        return 'm' . $key;
    }, $many['bare']), 1);
}

/**
 * Is a text one value (an amount, a date, a number with its unit) and no
 * sentence? A sentence a visitor wrote is not taken for a figure of the site.
 * Pure.
 *
 * @param string $text
 * @return bool
 */
function ws_keeper_value_like($text)
{
    if (mb_strlen((string) $text) > 40) {
        return false;
    }

    // An amount with a magnitude word (12 milyon TL) is a value as well.
    $letters = count(ws_keeper_reading('all', '/\p{L}/u', $text, $read));

    return ($read && ($letters <= 4)) || (trim(ws_keeper_magnitudes_in($text)['text']) === ';');
}

/**
 * The addresses in a text: of links and pictures in HTML and Markdown, and
 * those written out, mail addresses among them. Pure.
 *
 * @param string $text
 * @param bool   $read false where a pattern gave up: an address may be missing
 * @return string[]
 */
function ws_keeper_links_in($text, &$read = true)
{
    $text = ws_keeper_letters_whole($text);
    $read = true;
    $all = function ($pattern) use ($text, &$read) {
        return ws_keeper_reading('all', $pattern, $text, $read);
    };

    // No pattern gives anything back, as in ws_keeper_record_numbers_in().
    $html = $all('/\b(?:href|src|action|poster)\s*+=\s*+(?:"([^"]*+)"|\'([^\']*+)\'|([^\s"\'>]++))/i');
    $marked = $all('/\]\(\s*+<?([^)\s>]++)/');
    $written = $all('~(?<![\w/])(?:https?:)?//[^\s<>"\'()\[\]]++~iu');
    // A mail address begins where its row of signs does, or right after the one
    // before it, and ends with the last name of two letters or more.
    $label = '[A-Z0-9-]*+\.';
    $mails = $all('/(?:\G|(?<![A-Z0-9._%+-]))[A-Z0-9._%+-]++@\.?+(?:(?:' . $label . '(?![A-Z]{2}))*+' . $label . '(?=[A-Z]{2}))++[A-Z]{2,}+/i');
    $out = array_merge(array_column($marked, 1), array_column($written, 0), array_column($mails, 0));

    foreach ($html as $one) {
        $out[] = (string) end($one);
    }

    return array_values(array_unique(array_filter(array_map(function ($link) {
        return rtrim(html_entity_decode(trim((string) $link), ENT_QUOTES, 'UTF-8'), '.,;:!?');
    }, $out), 'strlen')));
}

/**
 * The numbers of records a text names: three digits or more after a #,
 * and digits beside a word for an order, an invoice, a quote, a booking, a
 * return or a form entry, where "#", "no", "number" or the like stands between
 * them or the number has four digits or more. A year beside such a word, a
 * quantity (1000 TL, 1000 or more), a phone number, a date and an amount
 * written with separators are none. What a pattern cannot finish is one more
 * number under the key "unread", which nothing read opens. Pure.
 *
 * @param string $text may hold HTML
 * @return array[] text, key (ws_keeper_figure_key())
 */
function ws_keeper_record_numbers_in($text)
{
    // Every pattern below gives nothing back, so that a long text costs it no
    // more than its length: a repeat stops only where it could end.
    $read = true;
    $replace = function ($pattern, $with, $text) use (&$read) {
        return ws_keeper_text_replaced($pattern, $with, $text, $read);
    };
    $all = function ($pattern, $text) use (&$read) {
        return ws_keeper_reading('all', $pattern, $text, $read);
    };

    $text = html_entity_decode($replace('/<[@#][a-z_]+:\d+>/', ' ', ws_keeper_letters_whole($text)), ENT_QUOTES, 'UTF-8');
    // Quotes and emphasis around a number, and the capital İ no pattern folds.
    $text = str_replace(array('İ', '№'), array('i', '#'), ws_keeper_plain($text));
    $text = $replace('/[\x{200B}-\x{200D}\x{2060}\x{FEFF}"“”„«»*`_]|[\'‘’](?=\d)|(?<=\d)[\'‘’](?!\p{L})/u', '', $text);
    $text = $replace('/(?<!\d)(?:\d{4}-\d{1,2}-\d{1,2}|\d{1,2}[.\/]\d{1,2}[.\/]\d{2,4}|\d{1,2}:\d{2}(?::\d{2})?)(?!\d)/', ' ; ', $text);
    // A phone number: + or 0 or a bracket, digits and brackets, then two groups
    // or more. It ends with the last groups that brackets alone lead to; where
    // there are none, no later bracket leads to any either (SKIP).
    $group = '(?:[\h.\-()\/]++\d{2,4}+(?!\d))';
    $bracketed = '(?:[()]++\d{2,4}+(?!\d))';
    $on = '(?:(?!' . $group . '{2})[()]++\d++)*+';
    $text = $replace('/(?<!\d)(?:\+|0|\()\d++(?:(?:(?:(?!' . $bracketed . '{2})[()]++\d++)*+' . $bracketed . '{2,}+)++(?:' . $on . $group . '{2,}+|' . $group . '*+)|' . $on . '(?:' . $group . '{2,}+|(*SKIP)(*F)))/u', ' ; ', $text);

    // Turkish and German words go on after their stem; the last two lines are Spanish and French.
    $word = '(?:sipari[şs]|fatura|teklif|rezervasyon|randevu|iade|başvuru)\p{L}*+|form\h++kay\p{L}*+'
        . '|(?:bestellung|bestellnummer|bestellnr|auftr[aä]g|rechnung|angebot|buchung|reservierung|r(?:ü|ue)cksendung|retoure|einsendung|eintr[aä]g)\p{L}*+'
        . '|orders?|invoices?|quot(?:e|ation)s?|bookings?|reservations?|returns?|entry|entries|submissions?'
        . '|pedidos?|facturas?|presupuestos?|cotizaci(?:ón|ones)|reservas?|devoluci(?:ón|ones)|env[íi]os?'
        . '|commandes?|factures?|devis|réservations?|retours?|soumissions?';
    $named = '(?:numara\p{L}*+|number|nummer|numéro|número|núm|num|no|nr|n\h?\.?\h?[°ºo]|id|reference|referans\p{L}*+|referenz|référence|referencia|ref|code|kod\p{L}{0,3})(?!\p{L})\.?';
    // A quantity after such a word: 1000 TL, 1000 g, 1000 or more.
    $much = '(?!\h*+(?:[₺$€£¥%]|(?:TL|TRY|USD|EUR|GBP|lira|euros?|dolar|dollars?|g|gr|kg|km|m|cm|mm|lt?|ml|adet|kişi|gün|pieces?|items?|units?|rows?|people|days?|stück|tage|piezas?|unidades|pièces?|unités'
        . '|(?:or|and|ve|veya|und|oder|o|y|ou|et)\h++(?:more|up|above|over|üzeri|üstü|daha|mehr|más|plus)|üzeri|üstü)(?!\p{L})))';
    $out = array();
    $take = function ($numbers, $named) use (&$out, $all, &$read) {
        foreach (array_column($all('/\d+/', $numbers), 0) as $number) {
            if ($named || ((strlen($number) >= 4) && !ws_keeper_reading('match', '/^(?:19|20)\d\d$/', $number, $read))) {
                $out[ws_keeper_figure_key($number)] = array('text' => $number, 'key' => ws_keeper_figure_key($number));
            }
        }
    };

    // Several numbers in a row (1111, 2222 and 3333) go to the last one that ends well.
    $ends = '(?![\p{L}\p{N}]|[.,:\/]\d)';
    $next = '\h*+(?:[,;&]|(?:and|or|ve|veya|und|oder|y|o|et|ou)(?!\p{L}))\h*+#?\d{4,}+';
    $row = '\d++(?:(?:' . $next . '(?!' . $ends . '))*+' . $next . $ends . ')*+';

    // An ending after an apostrophe gives letters back only where they may be a "no." or "n°".
    $ending = '[\'’](?:(?=\p{L}++(?:\.|(?<=n)\h?\.?\h?[°ºo]))\p{L}+|\p{L}++)';

    $found = $all('/(?<![\p{L}\p{N}])(' . $word . ')(?!\p{L})(?:' . $ending . '|(?<=nr)\.)?\h*+:?\h*+(?:(?:with|mit|con|avec)\h++)?(' . $named . ')?\h*+(?:(?:is|ist|est|es)(?!\p{L})|[:=–-])?\h*+\(?\h*+(#?)\h*+'
        . '(' . $row . ')' . $ends . '(' . $much . ')?/ui', $text);

    foreach ($found as $one) {
        $by_name = ($one[2] !== '') || ($one[3] !== '') || (bool) ws_keeper_reading('match', '/(?:nummer|nr)$/i', $one[1], $read);

        if ($by_name || isset($one[5])) {
            $take($one[4], $by_name);
        }
    }

    // In English a number before the word in the singular counts nothing.
    foreach ($all('/(?<![\p{L}\p{N}.,#])(\d{4,}+)\h++(?:order|invoice|quote|booking|reservation|return|entry|submission)(?!\p{L})/ui', $text) as $one) {
        $take($one[1], false);
    }

    foreach ($all('/(?<![\p{L}\p{N}.,])(\d++)\h*+(?:numaral[ıi]|no[\'’]?lu)\h++(?:' . $word . ')/ui', $text) as $one) {
        $take($one[1], true);
    }

    foreach ($all('/(?<![\w&\/(])#\h?(\d{3,}+)(?![\p{L}\p{N}])/u', $text) as $one) {
        $out[ws_keeper_figure_key($one[1])] = array('text' => '#' . $one[1], 'key' => ws_keeper_figure_key($one[1]));
    }

    if (!$read) {
        $out['unread'] = array('text' => mb_substr(trim($text), 0, 60), 'key' => 'unread');
    }

    return array_values($out);
}

/**
 * The addresses of the site written as plain text: a slash at the start of a
 * word, then a name; and any address without its scheme (www.shop.example,
 * shop.example/a). None is what stands in a code or style element, a link's
 * own address (ws_keeper_links_in()) and a unit (50 € /month). Pure.
 *
 * @param string $text may hold HTML or Markdown
 * @param bool   $read false where a pattern gave up: an address may be missing
 * @return string[]
 */
function ws_keeper_paths_in($text, &$read = true)
{
    // As in ws_keeper_record_numbers_in(), no pattern gives anything back. One
    // that finds no closing sign ahead finds none for what follows either (COMMIT).
    $read = true;
    $replace = function ($pattern, $with, $text) use (&$read) {
        return ws_keeper_text_replaced($pattern, $with, $text, $read);
    };

    $text = ws_keeper_elements_cut(ws_keeper_letters_whole($text), array('style', 'script', 'code', 'pre'), ' ', '`');
    $text = $replace('~\]\([^)]*+(?:\)|(*COMMIT)(*F))~', '] ', $text);
    $text = $replace('~</?(?:a|abbr|b|em|i|mark|s|small|span|strong|sub|sup|u)\b[^>]*+(?:>|(*COMMIT)(*F))~i', '', $text);
    $text = $replace('~</?[a-z!][^>]*+(?:>|(*COMMIT)(*F))~i', "\n", $text);
    $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
    $unit = '(?:night|gece|nacht|noche|nuit|month|mo|year|yr|day|week|hour|person|piece|pc|kg|lt|ay|yıl|gün|hafta|saat|adet|kişi|monat|jahr|tag|woche|stunde|stück|mois|an|jour|mes|año|día|hora)';
    $text = $replace('~((?:[\d₺$€£¥%]|(?<!\p{L})(?:TL|TRY|USD|EUR|GBP|lira|euros?|dolar|dollars?|km|person|kişi|pers))\h*+)/' . $unit . '(?![\p{L}\p{N}/_-])~ui', '$1', $text);
    $rest = '[^\s<>"\'“”„‘’«»()\[\]{}|*`]';
    $label = '[\p{L}\d-]++\.';
    // After www. the last name of two letters or more ends the host; elsewhere it is the last one there is.
    $found = ws_keeper_reading('all', '~(?:(?<![^\s"\'“”„‘’«(\[*_`])|(?<=\p{L}{2}:))/(?=[\d_-]*+\p{L})[\p{L}\d]' . $rest . '++'
        . '|(?<![\p{L}\p{N}@/.:_-])(?:www\.(?:(?:' . $label . '(?!\p{L}{2}))*+' . $label . '(?=\p{L}{2}))++\p{L}{2,}+(?:/' . $rest . '*+)?'
        . '|(?:(?:' . $label . ')++(?:com|net|org|edu|gov|info|biz|app|dev|shop|store|online|site|example|(?!js|md|py|ts|cs)[a-z]{2})|localhost)(?::\d++)?/' . $rest . '++)~ui', $text, $read, PREG_OFFSET_CAPTURE);

    $out = array();

    foreach (array_column($found, 0) as list($path, $at)) {
        $path = rtrim($path, '.,;:!?…_');

        // "Red /blue": one plain word after a word and a space is a choice, no address.
        if (!ws_keeper_reading('match', '~^/\p{L}+$~u', $path, $read)
            || !ws_keeper_reading('match', '~[\p{L}\p{N}]\h+\z~u', mb_strcut(substr($text, max(0, $at - 16), min($at, 16)), -12), $read)) {
            $out[$path] = $path;
        }
    }

    return array_values($out);
}

/**
 * An address as it is compared: no scheme, no www, no closing slash. One whose
 * beginning could not be read is compared as it stands. Pure.
 *
 * @param string $link
 * @param bool   $read set to false where the pattern gave up
 * @return string
 */
function ws_keeper_link_key($link, &$read = true)
{
    return mb_strtolower(rtrim(ws_keeper_text_replaced('~^(?:mailto:|tel:|(?:https?:)?//(?:www\.)?)~i', '', trim((string) $link), $read), '/'));
}

// ----------------------------------------------------------------------------
// What a run was told
// ----------------------------------------------------------------------------

/**
 * Addresses as keys, none of a text that could not be read to its end. Pure.
 *
 * @param string[] $links
 * @param bool     $read  whether the text was
 * @return array key => 1
 */
function ws_keeper_keys_of_links($links, $read)
{
    $keys = array();

    foreach ($links as $link) {
        $keys[ws_keeper_link_key($link, $read)] = 1;
    }

    return $read ? $keys : array();
}

/** The addresses in plain text as keys. Pure. */
function ws_keeper_path_keys($text)
{
    $paths = ws_keeper_paths_in($text, $read);

    return ws_keeper_keys_of_links($paths, $read);
}

/** The addresses of ws_keeper_links_in() as keys. Pure. */
function ws_keeper_link_keys($text)
{
    $links = ws_keeper_links_in($text, $read);

    return ws_keeper_keys_of_links($links, $read);
}

/**
 * Adds a text to what a run was told: every figure and address of a text the
 * site or its team wrote, of any other only what is a value by itself. Pure.
 *
 * @param array  $told figures, links, numbers (of the opened records),
 *                     names, own (record => its text's figures and links),
 *                     web (figures), sources (address => page | found),
 *                     given, items, lists (ws_keeper_told_addresses()),
 *                     paths (addresses of the site in plain text)
 * @param string $text
 * @param bool   $whole
 * @return array
 */
function ws_keeper_told_add($told, $text, $whole)
{
    $told = (array) $told + array('figures' => array(), 'links' => array(), 'numbers' => array(), 'names' => array(), 'own' => array(), 'web' => array(), 'sources' => array(), 'paths' => array());

    if ($whole || ws_keeper_value_like($text)) {
        $told['figures'] = array_slice($told['figures'] + ws_keeper_figure_keys($text), 0, WS_KEEPER_TOLD_MAX, true);
    }

    if ($whole) {
        $told['links'] = array_slice($told['links'] + ws_keeper_link_keys($text), 0, WS_KEEPER_TOLD_MAX, true);
    }

    // One that is a value by itself, as in the list of addresses not found, may
    // be named in the report, whoever asked for it.
    if ($whole || ws_keeper_reading('match', '~^/\p{L}\S{1,250}$~u', $text, $read)) {
        $told['paths'] = array_slice($told['paths'] + ws_keeper_path_keys($text), 0, WS_KEEPER_TOLD_MAX, true);
    }

    return $told;
}

/**
 * Adds a tool's answer to what a run was told. Pure but for the list of what
 * only the team writes (outside_words.php).
 *
 * @param array    $told
 * @param string   $name
 * @param array    $args
 * @param array    $result
 * @param string[] $opened kind:id
 * @return array
 */
function ws_keeper_told_by($told, $name, $args, $result, $opened)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_reading.php');
    $told = ws_keeper_told_add($told, '', false);

    if (($name === 'read_watch') && empty($result['error'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_watched.php');
        $told['watched'] = ws_keeper_watched_by((array) ($told['watched'] ?? array()), $result);
    }

    if ($name === 'read_outside_source') {
        $data = (string) ($result['data'] ?? '');

        if ($data !== '') {
            $told['web'] = array_slice($told['web'] + ws_keeper_figure_keys($data), 0, WS_KEEPER_TOLD_MAX, true);
            // The page read is a source. So is what a search tool found, where
            // its address is a value or a line of its own: one inside a
            // sentence is that text's word.
            $page = ws_keeper_links_in(implode("\n", array_merge(array((string) ($result['source'] ?? '')), (array) ($result['addresses'] ?? array()))), $read);
            $found = ws_keeper_reading('all', '~(?:^[^\S\n]*+|"\s*+:\s*+"\s*+)(?:\p{L}{1,12}:\s*+)?(https?://[^\s"<>]++)(?=[^\S\n]*+$|\s*+(?:\z|"\s*+[,}\]]))~mu', $page ? '' : ws_keeper_letters_whole($data), $read);
            $told['sources'] = array_slice($told['sources'] + array_fill_keys(array_map('ws_keeper_link_key', $page ?: array_column($found, 1)), $page ? 'page' : 'found'), 0, WS_KEEPER_TOLD_MAX, true);

            // Sources that could not be read are still to be named: an entry no address opens.
            if (!$read) {
                $told['sources'][WS_KEEPER_SOURCE_UNREAD] = 'found';
            }

            $told = ws_keeper_told_addresses($told, (string) ($result['source'] ?? ''), (array) ($result['addresses'] ?? array()));
        }

        return ws_keeper_told_without($told, (array) ($result['refused'] ?? array()));
    }

    // What the run itself wrote is no reading.
    if (!in_array($name, array('read_record', 'search_records', 'read_page', 'read_live_page'), true) && (ws_assist_reading_of($name) === null)) {
        return $told;
    }

    $inside = !ws_outside_words_given($name, $args, $result);
    $texts = array();
    array_walk_recursive($result, function ($value) use (&$told, &$texts, $inside) {
        if (is_scalar($value) && !is_bool($value) && ((string) $value !== '')) {
            $told = ws_keeper_told_add($told, (string) $value, $inside);
            $texts[] = (string) $value;
        }
    });

    $own_of = function ($text) {
        return array('figures' => array_slice(ws_keeper_figure_keys($text), 0, 200, true),
            'links' => array_slice(ws_keeper_link_keys($text), 0, 200, true),
            'paths' => array_slice(ws_keeper_path_keys($text), 0, 200, true), 'embeds' => array_slice(ws_keeper_embed_keys($text), 0, 200, true));
    };

    if (($name === 'read_live_page') && is_scalar($args['message_id'] ?? null)) {
        $told['own']['live_page:' . (int) $args['message_id']] = $own_of(implode("\n", $texts));
    }

    foreach ($opened as $record) {
        $type = explode(':', $record)[0];
        $told['numbers'][$type]['k' . substr($record, strlen($type) + 1)] = 1;

        if (($name === 'read_record') && is_string($result['name'] ?? null)) {
            // The site writes a record's own number after a # (Order #100234).
            $own = array_column(ws_keeper_reading('all', '/#(\d+)(?!\d)/', $result['name'], $named), 1);
            $told['numbers'][$type] += (ws_keeper_value_like($result['name']) ? ws_keeper_figure_keys($result['name']) : array()) + ws_keeper_figure_keys(implode(' ', $own));
            $told['names'][$record] = $result['name'];
        }

        if (count($opened) === 1) {
            $told['own'][$record] = $own_of(implode("\n", $texts));
        }
    }

    return $told;
}

/**
 * Adds whose the addresses of a source read apart are. The site gives the
 * address of each fact itself: where that is another than the one read, a
 * list gave an entry its own, and the list is no source for it. Pure.
 *
 * @param array    $told
 * @param string   $from  the address read
 * @param string[] $given those of its facts, none for a source read whole
 * @return array $told with given (key => address), items (keys of the entries' own), lists (keys of what named them)
 */
function ws_keeper_told_addresses($told, $from, $given)
{
    $from = ws_keeper_link_key($from);
    $links = ws_keeper_links_in(implode("\n", array_filter($given, 'is_string')));

    foreach ($links as $link) {
        $key = ws_keeper_link_key($link);
        $told['given'][$key] = $link;

        if ($key !== $from) {
            $told['items'][$key] = 1;
        }
    }

    if ($links && !isset($told['given'][$from])) {
        $told['lists'][$from] = 1;
    }

    return $told;
}

/**
 * Takes the addresses the site left out after they were given from what an
 * article may name. The figures read there stay. A source is still to be
 * named where none is left: an entry no address opens stands for them. Pure.
 *
 * @param array    $told
 * @param string[] $refused
 * @return array $told
 */
function ws_keeper_told_without($told, $refused)
{
    foreach (array_filter($refused, 'is_string') as $link) {
        $key = ws_keeper_link_key($link);

        if (isset($told['sources'][$key])) {
            $told['sources'][WS_KEEPER_SOURCE_UNREAD] = 'found';
        }

        unset($told['sources'][$key], $told['given'][$key], $told['items'][$key]);
    }

    return $told;
}

/**
 * Is an address the one of a list whose entries, as far as the run read them,
 * all have their own? Pure.
 *
 * @param string $key  ws_keeper_link_key()
 * @param array  $told ws_keeper_told_by()
 * @return bool
 */
function ws_keeper_source_lists($key, $told)
{
    return isset($told['lists'][$key]) && !isset($told['given'][$key]);
}

/**
 * The addresses of the facts a run read, as the site has them: the entries'
 * own first. One too long to be written whole is left out. Pure.
 *
 * @param array $told ws_keeper_told_by()
 * @return string[]
 */
function ws_keeper_sources_own($told)
{
    $given = (array) ($told['given'] ?? array());

    return array_slice(array_values(array_filter(array_intersect_key($given, (array) ($told['items'] ?? array())) + $given, function ($link) {
        return mb_strlen((string) $link) <= 500;
    })), 0, 50);
}

// ----------------------------------------------------------------------------
// The site's addresses
// ----------------------------------------------------------------------------

/**
 * Does any visitor open this address of the site? A page of a folder open to
 * everybody, a file, a short link that answers; after a page's name a
 * product, a group or a record that is on the site.
 *
 * @param string $item  the path below the site (pg_link_parse())
 * @param string $query
 * @param int    $depth a short link leads on once
 * @return bool
 */
function ws_keeper_address_open($item, $query = '', $depth = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/short_link_answer.php');
    $name = pg_link_split_language($item, pg_tr_prefix_map())['item'];

    if ($name === '') {
        return true;
    }

    $target = pg_short_link_address_target($name);

    if (!$target) {
        $link = ($depth > 0) ? null : db_item("SELECT short_links.*, page.page_name, files.name AS file_name FROM short_links
            LEFT JOIN page ON short_links.page_id = page.page_id LEFT JOIN files ON short_links.file_id = files.id
            WHERE short_links.name = '" . e($name) . "' LIMIT 1");

        if (!is_array($link) || (pg_link_short_link_answers($link, time()) !== 'exact')) {
            return false;
        }

        $to = (string) ((((string) $link['destination_type'] === 'file') ? $link['file_name'] : $link['page_name']) ?? '');

        return ($to === '') || ws_keeper_address_open($to, '', 1);
    }

    parse_str((string) $query, $asked);
    $code = is_string($asked['r'] ?? null) ? $asked['r'] : '';

    // A form page asks a visitor for nothing before it shows its form, and a
    // record page shows its record.
    if (!$target['open'] && (($target['access'] !== 'public') || ($target['script'] !== 'page') || !ws_keeper_page_shows($name, $target['item'] || ($code !== '')))) {
        return false;
    }

    if ($code !== '') {
        return (int) db_value("SELECT COUNT(*) FROM forms WHERE reference_code = '" . e($code) . "' AND complete = '1'") > 0;
    }

    if (!$target['item']) {
        return true;
    }

    $slug = e(trim((string) substr($name, strpos($name, '/') + 1), '/'));

    return ((int) db_value("SELECT COUNT(*) FROM forms WHERE address_name = '" . $slug . "' AND complete = '1'") > 0)
        || ((int) db_value("SELECT COUNT(*) FROM products WHERE address_name = '" . $slug . "' AND enabled = '1'") > 0)
        || ((int) db_value("SELECT COUNT(*) FROM product_groups WHERE address_name = '" . $slug . "' AND enabled = '1'") > 0);
}

/**
 * Is a page of a public folder one that opens for everybody though its kind
 * is left to its own script: a form, or a record page asked for a record?
 *
 * @param string $name
 * @param bool   $record a record is named
 * @return bool
 */
function ws_keeper_page_shows($name, $record)
{
    $page = db_item("SELECT page.page_type, folder.folder_archived FROM page LEFT JOIN folder ON page.page_folder = folder.folder_id
        WHERE page.page_name IN ('" . e($name) . "', '" . e((string) strtok($name, '/')) . "') LIMIT 1");

    return is_array($page) && ((string) $page['folder_archived'] !== '1')
        && (((string) $page['page_type'] === 'custom form') || ($record && ((string) $page['page_type'] === 'form item view')));
}

/**
 * A link with the site's placeholders filled, and what it is read as.
 *
 * @param string $link
 * @return array link, pg_link_parse()
 */
function ws_keeper_link_read($link)
{
    $site = pg_link_resolve_env();
    // A run has no request: the site's own host is the one of its settings.
    $site['host'] = defined('HOSTNAME_SETTING') ? (string) HOSTNAME_SETTING : $site['host'];
    $link = str_ireplace(array('{path}', '{software_directory}'), array($site['path'], (string) $site['software_directory']), (string) $link);

    return array($link, pg_link_parse($link, $site));
}

/**
 * Is a link one the keeper may write: an address of the site any visitor
 * opens, or one it read in this run?
 *
 * @param string $link
 * @param array  $told ws_keeper_told_add()
 * @param array  $own  addresses of the changed record's own text
 * @return bool
 */
function ws_keeper_link_stands($link, $told, $own = array())
{
    list($link, $parsed) = ws_keeper_link_read($link);
    $key = ws_keeper_link_key($link);

    if ($parsed['result'] === null) {
        return ws_keeper_address_open($parsed['item'], (string) parse_url($link, PHP_URL_QUERY));
    }

    if (in_array($parsed['result']['class'], array('anchor', 'self', 'robots'), true) && (strpos($key, '@') === false)) {
        return true;
    }

    return !in_array($parsed['result']['class'], array('script', 'data', 'backend', 'empty', 'invalid'), true)
        && (isset($told['links'][$key]) || (($told['sources'][$key] ?? '') === 'page') || isset($own[$key]));
}

// ----------------------------------------------------------------------------
// The checks
// ----------------------------------------------------------------------------

/** The fields of a change that hold the numbers of other records. Pure. */
function ws_keeper_record_fields()
{
    return array(
        'product_ids' => 'product', 'group_ids' => 'product_group', 'contact_id' => 'contact', 'order_id' => 'order',
        'task_id' => 'task', 'blocked_by' => 'task', 'file_id' => 'file', 'account_id' => 'erp_account',
    );
}

/**
 * The records a change names and the run did not open: its own, those in its
 * fields, and those written as a tag in its texts. Pure.
 *
 * @param string   $type
 * @param string   $action
 * @param mixed    $id
 * @param array    $fields field => value
 * @param string[] $opened kind:id
 * @param array    $types  ws_change_types()
 * @return string[] kind:id
 */
function ws_keeper_unopened($type, $action, $id, $fields, $opened, $types)
{
    $tag = ((string) $type === 'stock') ? 'product' : (string) ($types[$type]['tag'] ?? '');
    $named = array();
    $read = true;

    // A step of a chain may name the record an earlier step makes.
    if (((string) $action !== 'create') && (ws_change_chain_ref($id) === 0)) {
        $named[] = (($tag !== '') ? $tag : $type) . ':' . (int) $id;
    }

    foreach ($fields as $name => $value) {
        $of = ws_keeper_record_fields()[$name] ?? ((($type === 'redirect') && ($name === 'page')) ? 'page' : '');

        foreach (($of === '') ? array() : (is_array($value) ? $value : ws_keeper_reading('split', '/[\s,;]+/', (string) $value, $read, PREG_SPLIT_NO_EMPTY)) as $one) {
            if (is_scalar($one) && ((int) $one > 0)) {
                $named[] = $of . ':' . (int) $one;
            }
        }
    }

    $text = ws_keeper_change_texts($fields, $read);
    $tagged = array_column(ws_keeper_reading('all', '/<[@#]([a-z_]++:\d++)>/', $text, $read), 1);

    // What could not be read may name one more.
    if (!$read) {
        $tagged[] = ws_keeper_text_start($text);
    }

    return array_values(array_diff(array_unique(array_merge($named, $tagged)), $opened));
}

/**
 * The first number of a record a text names that the run was not told, null
 * for none. Pure.
 *
 * @param string $text
 * @param array  $told
 * @param array  $own  further figures that stand, as keys
 * @return array|null text, key
 */
function ws_keeper_number_unread($text, $told, $own = array())
{
    $known = $told['figures'] + $own;

    foreach ($told['numbers'] as $keys) {
        $known += $keys;
    }

    foreach (ws_keeper_record_numbers_in($text) as $one) {
        if (!isset($known['k' . $one['key']])) {
            return $one;
        }
    }

    return null;
}

/**
 * The first address in plain text that is not on the site for any visitor nor,
 * elsewhere, one the run was told of; '' for none. Of a text that could not be
 * read to its end, its beginning.
 *
 * @param string $text
 * @param array  $told ws_keeper_told_add()
 * @param array  $own  addresses that stand all the same, as keys
 * @return string
 */
function ws_keeper_path_unread($text, $told, $own)
{
    foreach (ws_keeper_paths_in($text, $read) as $path) {
        $key = ws_keeper_link_key($path);
        $here = ($path[0] === '/');

        if (!isset($own[$key]) && ($here || !isset($told['paths'][$key])) && !ws_keeper_link_stands(($here ? '' : '//') . $path, $told)) {
            return $path;
        }
    }

    return $read ? '' : ws_keeper_text_start($text);
}

/**
 * Every text of a change's values, a line each; a colour is none. One that
 * could not be told from a colour or a number is given too. Pure.
 *
 * @param array $fields
 * @param bool  $read   set to false where a pattern gave up, or where a letter is
 *                      broken: the checks read it mended, the record gets it as it is
 * @return string
 */
function ws_keeper_change_texts($fields, &$read = true)
{
    $texts = array();
    $fields = array_map(function ($value) use (&$read) {
        $list = is_string($value) && ws_keeper_reading('match', '/^\s*[\[{]/', $value, $read) ? json_decode($value, true) : null;

        return is_array($list) ? $list : $value;
    }, (array) $fields);
    array_walk_recursive($fields, function ($value, $name) use (&$texts, &$read) {
        if (is_string($value) && (ws_keeper_reading('match', '/\D/', $value, $read) || !$read)
            && !(ws_keeper_reading('match', '/colou?r|background|border|fill|stroke|shadow/i', $name, $read) && ws_keeper_reading('match', '/^#[0-9a-f]{3,8}$/i', $value, $read))) {
            $texts[] = $value;
        }
    });

    $text = implode("\n", $texts);
    $read = $read && (ws_keeper_letters_whole($text) === $text);

    return $text;
}

/**
 * A call of a page tool that changes the page's design as the change it is;
 * null for any other. A style holds no amount, only the addresses it loads.
 * Pure.
 *
 * @param string $name
 * @param array  $args
 * @return array|null type, action, id, fields
 */
function ws_keeper_design_change($name, $args)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');

    if ((ws_assist_design_tool_kinds()[(string) $name] ?? '') !== 'change') {
        return null;
    }

    foreach (array('css', 'style') as $look) {
        if (isset($args[$look])) {
            $code = is_scalar($args[$look]) ? (string) $args[$look] : json_encode($args[$look], JSON_UNESCAPED_SLASHES);
            $links = ws_keeper_links_in($code, $read);
            // A style that could not be read goes on whole, to be asked about there.
            $args[$look] = ($read && ($code !== false)) ? implode("\n", $links) : $args[$look];
        }
    }

    return array('type' => 'page_text', 'action' => 'update', 'id' => $args['page_id'] ?? 0, 'fields' => array_diff_key($args, array('page_id' => 1, 'node' => 1)));
}

/**
 * A call that writes words for the team beside a change, as the change it is
 * judged as: a document under the work card, a live page in the report
 * channel. Null for any other. Of a page's replacements what it puts in
 * counts, not what it finds. Pure.
 *
 * @param string $name
 * @param array  $args
 * @return array|null type, action, id, fields
 */
function ws_keeper_words_change($name, $args)
{
    $words = array('write_document' => array('title', 'text'), 'make_live_page' => array('name', 'text', 'html'), 'edit_live_page' => array('html', 'replacements'));

    if (!isset($words[(string) $name])) {
        return null;
    }

    $fields = array_intersect_key((array) $args, array_flip($words[(string) $name]));

    if (isset($fields['replacements'])) {
        $list = is_string($fields['replacements']) ? json_decode($fields['replacements'], true) : $fields['replacements'];
        $fields['replacements'] = is_array($list) ? array_values(array_filter(array_map(function ($one) {
            return is_array($one) ? ($one['replace'] ?? null) : null;
        }, $list), 'is_string')) : (string) $fields['replacements'];
    }

    // Read before (ws_keeper_told_by()), the page keeps what stands on it.
    return array('type' => ($name === 'write_document') ? 'note' : 'live_page', 'action' => 'create', 'id' => (int) (is_scalar($args['message_id'] ?? null) ? $args['message_id'] : 0), 'fields' => $fields);
}

/** A text without its tags, what stands in their attributes with them. Pure. */
function ws_keeper_plain($text)
{
    return ws_keeper_elements_cut((string) $text, array('style', 'script'), '', '>');
}

/**
 * A text without some elements and all that stands in them, by their first
 * closing tag. One that is not closed stays. Read from sign to sign, so that no
 * length stops it. Pure.
 *
 * @param string   $text
 * @param string[] $names of the elements, in small letters
 * @param string   $with  what takes the place of each
 * @param string   $too   ">" for every other tag as well, "`" for fenced blocks (```)
 * @return string
 */
function ws_keeper_elements_cut($text, $names, $with, $too)
{
    $low = strtolower($text);
    $length = strlen($low);
    $signs = ($too === '`') ? '<`' : '<';
    // Whether one may still be closed further on, by name.
    $open = array_fill_keys(array_merge($names, array($too)), true);
    $out = '';
    $kept = 0;

    for ($at = strcspn($low, $signs); $at < $length; $at = $next + strcspn($low, $signs, $next)) {
        $next = $at + 1;
        $end = false;
        $name = ($low[$at] === '<') ? substr($low, $next, strspn($low, 'abcdefghijklmnopqrstuvwxyz0123456789_', $next)) : '';

        if (($name !== '') && in_array($name, $names, true) && $open[$name]) {
            for ($from = $next; ($end === false) && (($from = strpos($low, '</' . $name, $from)) !== false);) {
                $from += strlen($name) + 2;
                $from += strspn($low, " \t\n\r\v\f", $from);
                $end = (($low[$from] ?? '') === '>') ? $from + 1 : false;
            }

            $open[$name] = ($end !== false);
        }

        if (($end === false) && ($too === '>') && $open['>'] && (strspn(ltrim(substr($low, $next, 2), '/'), 'abcdefghijklmnopqrstuvwxyz!', 0, 1) === 1)) {
            $shut = strpos($low, '>', $next);
            $open['>'] = ($shut !== false);
            $end = $open['>'] ? $shut + 1 : false;
        } elseif (($low[$at] === '`') && $open['`'] && (substr($low, $at, 3) === '```')) {
            $shut = strpos($low, '```', $at + 3);
            $open['`'] = ($shut !== false);
            $end = $open['`'] ? $shut + 3 : false;
        }

        if ($end !== false) {
            $out .= substr($text, $kept, $at - $kept) . $with;
            $kept = $next = $end;
        }
    }

    return $out . substr($text, $kept);
}

/**
 * The heading words over the sources of a text: several, and one alone. The
 * first count wherever they stand in a text, a word for one source only as a
 * heading (ws_keeper_sources_part()), as any sentence may hold it.
 */
define('WS_KEEPER_SOURCES_HEADS', 'sources|kaynaklar|kaynakça|quellen|fuentes|fontes|fonti|bronnen|источники|المصادر');
define('WS_KEEPER_SOURCES_HEADS_ONE', 'source|kaynak|quelle|fuente|fonte|bron|источник|المصدر');

/**
 * The part of a text under its last heading "Sources", '' for none. A heading
 * for one source begins a line or a paragraph and is followed by a colon, the
 * end of the line or an address; it is looked for only where no word for
 * several stands in the text. Pure.
 *
 * @param string $text
 * @param bool   $read set to false where the pattern gave up
 * @return string
 */
function ws_keeper_sources_part($text, &$read = true)
{
    $text = ws_keeper_letters_whole($text);
    $heads = ws_keeper_sources_heads($text, $read);
    $last = end($heads);

    return $last ? substr($text, (int) $last[1]) : '';
}

/**
 * The headings over sources in a text, in their order. Pure.
 *
 * @param string $text
 * @param bool   $read set to false where a pattern gave up
 * @return array[] each the word and where it stands, in bytes
 */
function ws_keeper_sources_heads($text, &$read)
{
    $several = ws_keeper_reading('all', '/(?:' . WS_KEEPER_SOURCES_HEADS . ')/iu', $text, $read, PREG_OFFSET_CAPTURE);

    return $several ? array_column($several, 0) : ws_keeper_sources_heads_one($text, $read);
}

/**
 * The headings for one source in a text, where they begin a line or a
 * paragraph. Pure.
 *
 * @param string $text
 * @param bool   $read set to false where a pattern gave up
 * @return array[] as ws_keeper_sources_heads()
 */
function ws_keeper_sources_heads_one($text, &$read)
{
    $block = '<\/?(?:p|br|div|li|ul|ol|h[1-6]|section|article|blockquote|table|tr|td|th)\b[^<>]*+>';
    $beside = '(?:[^\S\r\n]|&nbsp;|[*_#]|<\/?(?:strong|b|em|i|u|span)\b[^<>]*+>)*+';

    return array_column(ws_keeper_reading('all', '/(?:\A|[\r\n]|' . $block . ')' . $beside . '(' . WS_KEEPER_SOURCES_HEADS_ONE . ')' . $beside
        . '(?=[:：\r\n]|\z|' . $block . '|https?:\/\/|<a\s[^<>]*?href)/iu', $text, $read, PREG_OFFSET_CAPTURE), 1);
}

/**
 * The part of a text its sources stand in: from the first line that begins
 * with a heading for them, for one or for several, and ends there or goes on
 * with a colon (after one for a single source an address too). Where there is
 * none, ws_keeper_sources_part(). Pure.
 *
 * @param string $text
 * @param bool   $read   set to false where a pattern gave up
 * @param bool   $headed is set: is there such a line?
 * @return string
 */
function ws_keeper_sources_end($text, &$read, &$headed = false)
{
    $several = ws_keeper_reading('match', '/(?:\A|[\r\n>])(?:[^\S\r\n]|&nbsp;)*+(' . WS_KEEPER_SOURCES_HEADS . ')(?:[^\S\r\n]|&nbsp;|<\/?(?:strong|b|em|i|u|span)\b[^>]*+>)*+(?:[:：<\r\n]|\z)/iu', $text, $read, PREG_OFFSET_CAPTURE);
    $starts = array_merge($several ? array((int) $several[1][1]) : array(), array_column(ws_keeper_sources_heads_one($text, $read), 1));
    $headed = (bool) $starts;

    return $headed ? substr($text, min($starts)) : ws_keeper_sources_part($text, $read);
}

/**
 * How a text names what it was written from, as the run is told beside the
 * facts and where a text was refused without it. Pure.
 *
 * @param bool $words with the words the site knows
 * @return string
 */
function ws_keeper_sources_rule($words = false)
{
    return 'End the text with a line of its own that begins with the heading for its sources, in the language of the text and followed by a colon: "Source:" for one, "Sources:" for several. After it, on that line, stands the address of each matter you wrote from.'
        . ($words ? ' The headings the site knows: ' . str_replace('|', ', ', WS_KEEPER_SOURCES_HEADS_ONE . '|' . WS_KEEPER_SOURCES_HEADS) . '; in any other language write "Sources:".' : '');
}

/**
 * An address a search found that stands in the sources without the words that
 * say so, '' for none. Of sources that could not be read, their beginning.
 * Pure but for lang().
 *
 * @param string $part    ws_keeper_sources_part()
 * @param array  $sources address => page | found
 * @return string
 */
function ws_keeper_found_unsaid($part, $sources)
{
    $read = true;

    foreach (ws_keeper_reading('split', '~\n|<br|</li>|</p>~i', $part, $read) as $line) {
        $links = ws_keeper_links_in($line, $line_read);
        $read = $read && $line_read;

        foreach ($links as $link) {
            if ((($sources[ws_keeper_link_key($link, $read)] ?? '') === 'found') && (mb_stripos($line, ws_keeper_found_words()) === false)) {
                return $link;
            }
        }
    }

    return $read ? '' : ws_keeper_text_start($part);
}

/** What stands beside an address the run found and did not open, in the site's own language. */
function ws_keeper_found_words()
{
    return pg_site_lang(function () {
        return lang('found by a search, not checked');
    });
}

/**
 * The first link of an article that leads to no content a visitor finds, or
 * to content in another language; null for none. One that stood in the text
 * before stays.
 *
 * @param string $text
 * @param array  $own  the addresses of the text before
 * @return array|null about, what
 */
function ws_keeper_article_links_wrong($text, $own)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_articles.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_content.php');
    $language = null;

    foreach (ws_keeper_links_in($text, $read) as $link) {
        list(, $parsed) = ws_keeper_link_read($link);

        if (($parsed['result'] !== null) || isset($own[ws_keeper_link_key($link)])) {
            continue;
        }

        $language = ($language === null) ? pg_site_content_language(ws_keeper_plain($text)) : $language;
        $why = ws_keeper_article_link($parsed['item'], $language, function ($item) use ($link) {
            return ws_keeper_content_at($item, (string) parse_url($link, PHP_URL_QUERY));
        });

        if ($why !== '') {
            return array('about' => $why, 'what' => $link);
        }
    }

    return ($read && (ws_keeper_letters_whole($text) === (string) $text)) ? null : array('about' => 'link', 'what' => ws_keeper_text_start($text));
}

/**
 * Why a change does not hold, null when it does.
 *
 * @param array    $job
 * @param array    $told   what the run was told
 * @param string[] $opened kind:id
 * @param array    $change type, action, id, fields
 * @return array|null about (record | embed | link | number | amount | source | found), what; of a source the list named in its place
 */
function ws_keeper_change_unread($job, $told, $opened, $change)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_standing.php');
    $told = ws_keeper_told_add($told, '', false);
    $type = (string) $change['type'];
    $fields = (array) $change['fields'];
    $types = ws_change_types();
    $tag = ((string) ($types[$type]['tag'] ?? '') !== '') ? (string) $types[$type]['tag'] : $type;
    $unopened = ws_keeper_unopened($type, $change['action'], $change['id'], $fields, $opened, $types);

    // The draft this run made itself, and what stands alone, has no reading.
    if ((ws_ai_standing_id($type) !== 0) || (($type === 'page_publish') && ws_assist_pn_own_draft($job, (int) $change['id']))) {
        $unopened = array_values(array_diff($unopened, array($tag . ':' . (int) $change['id'])));
    }

    if ($unopened) {
        return array('about' => 'record', 'what' => $unopened[0]);
    }

    $whole = true;
    $text = ws_keeper_change_texts($fields, $whole);
    // A record's text keeps what stands in it. An answer to a comment is a new
    // text: what the visitor wrote is not the site's to say.
    $own = (($type !== 'comment') ? ($told['own'][$tag . ':' . (int) $change['id']] ?? null) : null) ?: array();
    $own += array('figures' => array(), 'links' => array(), 'paths' => array(), 'embeds' => array());

    // A live page is made of a script; every other text only keeps what it had.
    $embed = ($type === 'live_page') ? '' : ws_keeper_embed_new($text, $own['embeds']);

    if ($embed !== '') {
        return array('about' => 'embed', 'what' => $embed);
    }

    // What was read outside is named under "Sources" and nowhere else.
    $part = ws_keeper_sources_part($text, $whole);
    $listed = array();

    foreach (ws_keeper_links_in($part, $part_read) as $link) {
        $listed[] = ws_keeper_link_key($link, $whole);
    }

    $sourced = (bool) array_intersect($listed, array_keys($told['sources']));
    $article = in_array($type, array('page_new', 'page_text', 'record_new', 'form'), true);

    foreach (ws_keeper_links_in($text, $read) as $link) {
        $key = ws_keeper_link_key($link, $whole);

        if (isset($told['sources'][$key])) {
            if (!in_array($key, $listed, true)) {
                return array('about' => 'source', 'what' => '');
            }

            if ($article && !isset($own['links'][$key]) && ws_keeper_source_lists($key, $told)) {
                return array('about' => 'source', 'what' => $link);
            }
        } elseif (!ws_keeper_link_stands($link, $told, $own['links'])) {
            return array('about' => 'link', 'what' => $link);
        }
    }

    if (!$read || !$part_read || !$whole) {
        return array('about' => 'link', 'what' => ws_keeper_text_start($text));
    }

    // A redirect names the address that is no more, a page the one it gets.
    $path = ($type === 'redirect') ? '' : ws_keeper_path_unread(ws_keeper_change_texts(array_diff_key($fields, array('address' => 1))), $told, $own['paths']);

    if ($path !== '') {
        return array('about' => 'link', 'what' => $path);
    }

    $number = ws_keeper_number_unread($text, $told, $own['figures'] + ($sourced ? $told['web'] : array()) + array('k' . (int) $change['id'] => 1));

    if ($number) {
        return array('about' => 'number', 'what' => $number['text']);
    }

    $wrong = $article ? ws_keeper_article_links_wrong($text, $own['links']) : null;

    if ($wrong) {
        return $wrong;
    }

    $unsaid = ws_keeper_found_unsaid($part, $told['sources']);

    if ($unsaid !== '') {
        return array('about' => 'found', 'what' => $unsaid);
    }

    $web = false;

    foreach (ws_keeper_figures_in(ws_keeper_plain($text)) as $one) {
        if (!$one['amount'] || ws_keeper_figure_stands($one, $told['figures']) || ws_keeper_figure_stands($one, $own['figures'])) {
            continue;
        }

        if (!ws_keeper_figure_stands($one, $told['web'])) {
            return array('about' => 'amount', 'what' => $one['text']);
        }

        $web = true;
    }

    $article = $article && (mb_strlen(ws_keeper_plain($text)) >= WS_KEEPER_ARTICLE_CHARS);

    return (($web || ($article && $told['sources'])) && !$sourced) ? array('about' => 'source', 'what' => '') : null;
}

/**
 * The refusal of a change that rests on nothing the run read, with its line
 * in the run's log; '' for any other call (from ws_keeper_call_refused()).
 *
 * @param array  $job
 * @param array  $state
 * @param string $name
 * @param array  $args
 * @return string what the assistant is told
 */
function ws_keeper_unread_refused($job, $state, $name, $args)
{
    $design = ws_keeper_design_change($name, $args) ?: ws_keeper_words_change($name, $args);

    // A matter given to a person is read as the task it becomes.
    if ($name === 'hand_over') {
        $words = array_map(function ($key) use ($args) {
            return is_scalar($args[$key] ?? null) ? (string) $args[$key] : '';
        }, array('about', 'saw', 'tried'));
        $design = array('type' => 'task', 'action' => 'create', 'id' => 0, 'fields' => array('title' => $words[0], 'description' => $words[1] . "\n" . $words[2]));
    }

    if (!$design && ($name !== 'propose_change')) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_fields.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain.php');
    $changes = $design ? array($design) : (!empty($args['chain']) ? ws_ai_chain_steps($args['chain'])
        : array(array('type' => strtolower(trim((string) ($args['type'] ?? ''))), 'action' => strtolower(trim((string) ($args['action'] ?? 'update'))), 'id' => $args['id'] ?? 0, 'fields' => (array) ws_ai_fields_sent($args))));
    // The run is told its duty; another rhythm for it holds no word a run reads.
    $changes = array_filter($changes, function ($change) {
        return !in_array($change['type'], array('', 'keeper_rhythm'), true);
    });

    if (!$changes) {
        return '';
    }

    $opened = ws_keeper_run_kept($job['id'] ?? 0)['opened'];

    foreach ($changes as $change) {
        $change += array('id' => 0);
        // Words the run is not given would be replaced unread.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_shown.php');
        $none = ws_keeper_field_refused($change, $opened, (string) ($job['node_id'] ?? ''));

        if ($none) {
            ws_keeper_unread_log($job, array('about' => 'field', 'what' => $none['what']), $change['type']);

            return $none['said'];
        }

        $hidden = ws_keeper_change_not_given($change['type'], $change['action'], (int) $change['id'], (array) $change['fields'], false, (string) ($job['node_id'] ?? ''));

        if ($hidden) {
            ws_keeper_unread_log($job, array('about' => 'field', 'what' => $hidden[0]), $change['type']);

            return 'Refused: "' . mb_substr($hidden[0], 0, 100) . '" is not given to you, so you would replace words you did not read. A person changes it: leave it out, or hand the matter over.';
        }

        $unread = ws_keeper_change_unread($job, (array) ($state['keeper_told'] ?? array()), $opened, $change);

        if ($unread) {
            ws_keeper_unread_log($job, $unread, $change['type']);
            $addresses = implode(' , ', ws_keeper_sources_own((array) ($state['keeper_told'] ?? array())));
            $said = array(
                'record' => 'the record <#' . $unread['what'] . '> was not opened. Open it with read_record first, or leave it out.',
                'unlisted' => 'the address ' . mb_substr($unread['what'], 0, 200) . ' is no content a visitor finds on the site. Leave it out, or take one from read_site kind site_content or read_posts, where you have them.',
                'language' => 'the address ' . mb_substr($unread['what'], 0, 200) . ' is in another language than this text. Leave it out, or take one in its language from read_site kind site_content or read_posts, where you have them.',
                'link'   => 'the address ' . mb_substr($unread['what'], 0, 200) . ' is not on the site for any visitor, nor one you read. Leave it out, or take one from read_site kind site_content or read_posts, where you have them.',
                'embed'  => 'the text holds ' . mb_substr($unread['what'], 0, 80) . ', which runs, asks a visitor for something or brings another page in. Write it without; put a picture in by its own field.',
                'number' => 'the number ' . $unread['what'] . ' names a record you did not read. Leave it out, or open the record that has it.',
                'amount' => 'the amount ' . $unread['what'] . ' stands in nothing you read. Leave it out, or read the record that has it.',
                'source' => (($unread['what'] !== '') ? 'the address ' . mb_substr($unread['what'], 0, 200) . ' is the list the news stood in, and no source of news that has its own address. Take it out and name under the heading for the sources the address of each matter you wrote from.'
                    : 'the text uses what you read on the web, and the site found no address of it under a heading for sources at the end. ' . ws_keeper_sources_rule(true))
                    . (($addresses !== '') ? ' The addresses of what you read: ' . $addresses : ''),
                'found'  => 'the address ' . mb_substr($unread['what'], 0, 200) . ' was found by a search and not opened. Write beside it, on its line: ' . ws_keeper_found_words() . '.',
            );

            return 'Refused, not read in this run: ' . $said[$unread['about']];
        }
    }

    return '';
}

/**
 * The line of a refusal in the run's log.
 *
 * @param array  $job
 * @param array  $unread about, what
 * @param string $type   the change's kind, '' for a line of the report
 * @param bool   $said   words taken out of the report or of a mail, no act refused
 */
function ws_keeper_unread_log($job, $unread, $type, $said = false)
{
    $record = explode(':', ($unread['about'] === 'record') ? $unread['what'] : '') + array('', '0');
    // The beginning of a text that could not be read names no record.
    $record = is_numeric($record[1]) ? $record : array('', 0);

    ws_assist_log((int) $job['id'], 'refused', array('why' => $said ? 'unsaid' : 'unread', 'about' => $unread['about'], 'record_type' => ($record[0] !== '') ? $record[0] : (string) $type,
        'record_id' => (int) $record[1]) + (in_array($unread['about'], array('link', 'unlisted', 'language', 'field'), true) ? array('what' => mb_substr($unread['what'], 0, 120)) : array()));
}

/**
 * What a sentence of the report claims and the run did not read, null when it
 * holds. A record named by its kind's word and a number has to be an opened
 * one; a small whole number may count what the run did.
 *
 * @param string $said
 * @param array  $told
 * @param array  $kept  ws_keeper_run_kept()
 * @param array  $words word => kind (ws_record_kinds()' prefixes)
 * @return array|null about, what
 */
function ws_keeper_sentence_unread($said, $told, $kept, $words)
{
    $said = ws_keeper_letters_whole($said);

    $whole = true;
    $tags = array_column(ws_keeper_reading('all', '/<[@#]([a-z_]++:\d++)>/', $said, $whole), 1);

    if (!$whole) {
        return array('about' => 'record', 'what' => ws_keeper_text_start($said));
    }

    foreach (array_diff($tags, $kept['opened']) as $record) {
        return array('about' => 'record', 'what' => $record);
    }

    foreach (ws_keeper_links_in($said, $read) as $link) {
        if (!ws_keeper_link_stands($link, $told)) {
            return array('about' => 'link', 'what' => $link);
        }
    }

    if (!$read) {
        return array('about' => 'link', 'what' => ws_keeper_text_start($said));
    }

    if (ws_keeper_path_unread($said, $told, $told['paths']) !== '') {
        return array('about' => 'link', 'what' => ws_keeper_path_unread($said, $told, $told['paths']));
    }

    $numbered = '/(?<![\p{L}\p{N}])(\p{L}{3,}+)\h*+(?:no|number|numarası|id)?[.:]?\h*+#?\h*+(\d++)(?![\p{L}\p{N}]|[.,:]\d)|(?<![\p{L}\p{N}])#?(\d++)\h*+(?:numaralı|no\'?lu|nolu)\h++(\p{L}{3,}+)/ui';
    $found = ws_keeper_reading('all', $numbered, $said, $whole);

    if (!$whole) {
        return array('about' => 'number', 'what' => ws_keeper_text_start($said));
    }

    foreach ($found as $one) {
        $kind = $words[mb_strtolower((($one[1] ?? '') !== '') ? $one[1] : $one[4])] ?? '';
        $number = (($one[1] ?? '') !== '') ? $one[2] : $one[3];

        if (($kind !== '') && !isset($told['numbers'][$kind]['k' . $number])) {
            return array('about' => 'record', 'what' => $kind . ':' . $number);
        }
    }

    $number = ws_keeper_number_unread(str_replace(array_values($told['names']), ' ', $said), $told);

    if ($number) {
        return array('about' => 'number', 'what' => $number['text']);
    }

    // The names of the records it opened may hold numbers.
    foreach (ws_keeper_figures_in(str_replace(array_values($told['names']), ' ', $said)) as $one) {
        $did = !$one['amount'] && ctype_digit($one['key']) && ((int) $one['key'] <= max($kept['calls'], count($kept['opened'])));
        $number = !$one['amount'] && isset($told['figures']['p' . $one['key']]);

        foreach ($told['numbers'] as $keys) {
            $number = $number || isset($keys['k' . $one['key']]);
        }

        if (!$did && !$number && !ws_keeper_figure_stands($one, $told['figures'])) {
            return array('about' => 'amount', 'what' => $one['text']);
        }
    }

    return null;
}

/**
 * The words a run leaves, as they may stand: a sentence that rests on nothing
 * the run read gives way to the mark "[…]", and one line under the text says
 * why. The mark is no sentence, so the next one does not read as going on
 * from it, whatever the language. Judged by what the assistant had been told
 * when it wrote them (from ws_ai_deliver()).
 *
 * @param array  $row  ws_ai_requests as kept: assist_job_id, ai_state
 * @param string $text
 * @return string
 */
function ws_keeper_words_said($row, $text)
{
    // The second check answers by the codes of the items it was given.
    if (ws_assist_second_is($row)) {
        return (string) $text;
    }

    // Nor are the site's own words on why it cut the run the assistant's.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
    $cut = ws_keeper_job_cut((int) $row['assist_job_id']);

    if (isset($cut['looked']) && (trim((string) $text) === ws_ai_clean(ws_keeper_cut_said($cut)))) {
        return (string) $text;
    }

    $job = ws_assist_job((int) $row['assist_job_id']);
    $state = json_decode((string) ($row['ai_state'] ?? ''), true);
    $told = ws_keeper_told_add((array) ($state['keeper_told'] ?? array()), '', false);
    $kept = ws_keeper_run_kept((int) $row['assist_job_id']);
    $words = array();

    foreach (ws_record_kinds() as $kind => $of) {
        $words += array_fill_keys(array_filter($of['prefixes'], function ($word) {
            return mb_strlen($word) >= 3;
        }), $kind);
    }

    $mark = '[…]';
    $out = '';
    $gap = '';
    $marked = false;
    $left = false;

    // The point of an abbreviation before a currency ends no sentence (5 Mio. Euro).
    $read = true;
    $parts = ws_keeper_reading('split', '/((?<=[.!?…])(?!(?<=\d\h(?:Mio|Mrd|Tsd|Mia)\.|\d\hmill\.)\s+(?:de\s|US-|[₺$€£]|TL|TRY|USD|EUR|GBP|euro|dollar|d[oó]lar))\s+|\n+)/ui', (string) $text, $read, PREG_SPLIT_DELIM_CAPTURE);

    // One that cannot be cut is judged as one sentence.
    foreach ($read ? $parts : array((string) $text) as $at => $part) {
        if (($at % 2) === 1) {
            $gap = $part;
            continue;
        }

        $unread = (trim($part) !== '') ? ws_keeper_sentence_unread($part, $told, $kept, $words) : null;

        if ($unread) {
            ws_keeper_unread_log($job, $unread, '', true);
            $left = true;

            // Sentences left out in a row share one mark.
            if ($marked) {
                continue;
            }

            $part = $mark;
        }

        $marked = (bool) $unread;
        $out .= $gap . $part;
        $gap = '';
    }

    $out = trim($out);

    if (!$left) {
        return $out;
    }

    return (($out === $mark) ? '' : $out . "\n\n") . lang('Left out of this report, as it was not read in this run:') . ' ' . $mark;
}

/**
 * The lines of a mail at once as they may go: a record that was not opened
 * in the run takes its line with it, and a count that no tool gave becomes
 * the number of lines, one. A line that names no record it is about, or a
 * watcher the run did not read, goes too (site_keeper_watched.php). Names and
 * amounts are the template's own (ws_keeper_report_sentences()): the lines
 * hold codes and numbers alone.
 *
 * @param array $job
 * @param array $state  the conversation
 * @param array $matter duty, saw, did, waits (ws_keeper_tell_now())
 * @return array
 */
function ws_keeper_matter_read($job, $state, $matter)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_watched.php');
    $opened = ws_keeper_run_kept($job['id'])['opened'];
    $told = ws_keeper_told_add((array) ($state['keeper_told'] ?? array()), '', false);

    foreach (array('saw', 'did', 'waits') as $part) {
        foreach (is_array($matter[$part] ?? null) ? $matter[$part] : array() as $at => $line) {
            $id = is_array($line) && is_scalar($line['id'] ?? null) ? (int) $line['id'] : 0;
            $type = is_array($line) && is_scalar($line['type'] ?? null) ? (string) $line['type'] : '';

            if (($part === 'saw') && is_array($line)) {
                $stands = ws_keeper_line_bare($line, $told['figures']) ? null : ws_keeper_watched_line($line, (array) ($told['watched'] ?? array()));

                if ($stands === null) {
                    ws_keeper_unread_log($job, array('about' => 'amount', 'what' => ''), $type, true);
                    unset($matter[$part][$at]);
                    continue;
                }

                // The site's own figure needs no asking.
                if ($stands !== $line) {
                    $matter[$part][$at] = $stands;
                    continue;
                }
            }

            if (($id > 0) && !in_array($type . ':' . $id, $opened, true)) {
                ws_keeper_unread_log($job, array('about' => 'record', 'what' => $type . ':' . $id), '', true);
                unset($matter[$part][$at]);
            } elseif (is_array($line) && ((int) (is_scalar($line['count'] ?? null) ? $line['count'] : 1) > 1) && !isset($told['figures']['k' . (int) $line['count']])) {
                ws_keeper_unread_log($job, array('about' => 'amount', 'what' => (string) (int) $line['count']), $type, true);
                $matter[$part][$at]['count'] = 1;
            }
        }
    }

    return $matter;
}

/**
 * Was a run refused so often that it counts as failed? A change or an act
 * refused counts; words taken out of its report do not.
 *
 * @param int $job_id
 * @return bool
 */
function ws_keeper_refused_many($job_id)
{
    $lines = array_filter(ws_assist_log_lines((string) db_value("SELECT log FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'")), function ($line) {
        return ((string) $line['kind'] === 'refused') && ((string) ($line['values']['why'] ?? '') === 'unread');
    });

    return count($lines) >= ws_keeper_context_settings(pg_config_text(WS_KEEPER_CONTEXT_ROW))['refusals'];
}
