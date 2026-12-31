<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what read_site, read_module and the mail tools give where
 * somebody outside the team reads the answer: the records of the site without
 * the contact values (contact_values.php), the pages a visitor opens whole,
 * of a mailbox the dates and their count. Loaded with such a reading alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values_card.php');

/**
 * The kinds of read_site and read_module that tell what the shop shows or
 * how it is set up, no person. Read whole, but for a record no visitor opens
 * (ws_contact_values_open()). The texts of the translation store are not among
 * them: form records' answers stand there too.
 *
 * @return string[]
 */
function ws_contact_values_open_kinds()
{
    return array('pages', 'products', 'product_groups', 'product_attributes', 'offers', 'menus', 'short_links', 'files', 'folders', 'artifacts', 'zones', 'tax_zones',
        'countries', 'ship_date_adjustments', 'forms', 'form_fields', 'form_record_view', 'calendars', 'calendar_events', 'calendar_locations',
        'translation_progress', 'glossary');
}

/**
 * What a reading tool gave, for a guest among the readers.
 *
 * @param string $name   the tool
 * @param array  $result
 * @return array
 */
function ws_contact_values_reading($name, $result)
{
    if (in_array($name, array('list_mail', 'read_mail_conversation'), true)) {
        return ws_contact_values_mail($result);
    }

    // The person's own talk, read from a channel.
    if (in_array($name, array('read_talk', 'read_card'), true)) {
        return ws_contact_values_past($result);
    }

    // A post is a form's submission, with every answer it holds; an article
    // page has a title and a body alone.
    if ($name === 'read_posts') {
        foreach (array_intersect_key(array('posts' => 1, 'drafts' => 1), $result) as $list => $one) {
            $result[$list] = array_map('ws_contact_values_post', (array) $result[$list]);
        }

        return $result;
    }

    $read = (array) ($result['read'] ?? array());
    $result['read'] = in_array((string) ($result['kind'] ?? ''), ws_contact_values_open_kinds(), true)
        ? ws_contact_values_open($read, pg_public_folder_ids()) : ws_contact_values_row($read);

    return $result;
}

/**
 * Lines or a card of the asker's own earlier talk, every text of them without
 * what looks like a contact value, a postal address too. Pure.
 *
 * @param array $told
 * @return array
 */
function ws_contact_values_past($told)
{
    $was = $told;

    foreach ($told as $key => $value) {
        if (is_array($value)) {
            $told[$key] = ws_contact_values_past($value);
        } elseif (is_string($value) && !in_array((string) $key, array('at', 'from', 'handle', 'kind', 'state', 'note', 'url'), true)) {
            $told[$key] = ws_contact_values_address(ws_contact_values_masked($value));
        }
    }

    // A file's address holds its name.
    if (isset($told['url'], $told['name']) && ($told['name'] !== $was['name'])) {
        $told['url'] = '';
    }

    return $told;
}

/**
 * A text with an ellipsis where a postal address seems to stand: street
 * words, door, floor and flat numbers, a post box, a postal code beside a
 * place, in Turkish, English, German, French and Spanish. It goes by the look
 * and in doubt it cuts; a plain place name, a date and a price stay. Pure.
 *
 * @param string $text
 * @return string
 */
function ws_contact_values_address($text)
{
    $gap = '[^\S\n]+';
    $may = '[^\S\n]*';
    // A name's word. Before a street word one or two written small are taken too.
    $cap = '(?-i:\p{Lu})[\p{L}\'’.\-]{0,40}';
    $words = '(?:(?:\d+\.?' . $gap . ')?(?:' . $cap . $gap . '){1,3}|\d+\.?' . $gap . '|(?:[\p{L}\d]+' . $gap . ')?(?-i:\p{Ll})\p{L}*' . $gap . ')';
    $money = '(?!' . $may . '(?:TL|TRY|₺|€|\$|£|%|lira|euros?|EUR|USD|GBP|CHF|dollars?|dolar)(?!\p{L}))';
    $month = '(?!\.?' . $gap . '(?:de' . $gap . ')?(?:ocak|şubat|mart|nisan|mayıs|haziran|temmuz|ağustos|eylül|ekim|kasım|aralık|january|february|march|april|may|june|july|august|september|october|november|december|januar|februar|märz|mai|juni|juli|oktober|dezember|janvier|février|mars|avril|juin|juillet|août|septembre|octobre|novembre|décembre|enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre))';
    // A door's number, never the start of a longer one, a date or a price.
    $number = '\d{1,4}(?![\d]|[.,:]\d|[\/\-]\d+[\/\-]\d)' . $money . $month . '(?:' . $may . '\p{L}(?![\p{L}\'’:]|\.?' . $may . '\d))?(?:[\/\-]' . $may . '\d{1,4}\p{L}?(?!\p{L})|\/\p{L}(?!\p{L}))*';
    $door = '(?:(?!' . $may . ',?' . $may . '\d+\.?' . $gap . '(?:sok|sk|cad|cd|bul))' . $may . ',?' . $may . '(?:n[°º.]?|nr\.?|no\.?:?)?' . $may . $number . '(?:' . $gap . 'numara\p{L}*)?)?';
    $of = '(?:(?:de|du|des|del|la|las|le|les|los|el)' . $gap . '|[ld][\'’])';
    $end = '(?!\p{L})';
    $code = '(?:(?-i:[A-Z]{1,2})-\d{4,5}|\d{5}(?:-\d{4})?)(?![\d]|[.,:]\d)';
    $place = $cap . '(?:' . $gap . $cap . '){0,2}(?:' . $may . '\/' . $may . $cap . ')?';

    $looks = array(
        // Turkish
        $words . '(?:mahalle|cadde|soka[kğ]|bulvar|apartman)\p{L}*(?:[\'’]\p{L}+)?' . $door,
        $words . '(?:(?-i:Mah|Mh|Cad|Cd|Sok|Sk|Blv|Bulv|Apt|MAH|CAD|SOK|SK)' . $end . '|(?:mah|mh|cad|cd|sok|sk|blv|bulv|apt)(?=\.|' . $gap . '(?:no|\d|\p{L}+' . $gap . '(?:cad|cd|sok|sk))' . $end . '))\.?' . $door,
        // English
        '\d{1,5}\p{L}?,?' . $gap . '(?:[\p{L}.\'’]+' . $gap . '){1,3}(?:street|st|road|rd|avenue|ave|lane|boulevard|blvd)' . $end . '\.?',
        '(?:\d{1,5}\p{L}?,?' . $gap . ')?(?:' . $cap . $gap . '){1,3}(?-i:Street|St|Road|Rd|Avenue|Ave|Lane|Ln|Drive|Boulevard|Blvd|Square|Court|Terrace|Crescent|Highway|Parkway)' . $end . '\.?' . $door,
        '\d{1,5}\p{L}?,?' . $gap . '(?:' . $cap . $gap . '){1,3}(?-i:Dr|Sq|Ct|Pl|Place|Way|Close)' . $end . '\.?',
        // German
        '(?:' . $cap . $gap . '){0,2}(?-i:\p{Lu})\p{L}{0,40}(?:straße|strasse|str\.|str(?=' . $gap . '\d))' . $end . $door,
        '(?:' . $cap . $gap . '){0,2}(?:straße|strasse)' . $end . $door,
        '(?:(?:am|im|an der)' . $gap . ')?(?:(?-i:\p{Lu})\p{L}{2,40}(?:weg|gasse|platz|allee|ufer|damm|ring|chaussee|markt)|(?-i:Weg|Gasse|Platz|Allee|Ufer|Damm|Ring|Markt))' . $gap . $number,
        // French and Spanish
        '(?:\d{1,5}(?:' . $may . '(?:bis|ter))?,?' . $gap . ')?(?:rue|avenue|av\.|boulevard|bd\.?|allée|impasse|quai|calle|c\/|avenida|avda\.?|carretera|ctra\.|travesía|paseo)' . $may . $of . '{0,2}(?:' . $cap . '(?:' . $gap . $cap . '){0,2}|\p{L}+)' . $door,
        '\d{1,5}(?:' . $may . '(?:bis|ter))?,?' . $gap . '(?:place|chemin|route|cours|square|passage)' . $gap . $of . '{0,2}\p{L}+',
        '(?:place|chemin|route|cours|passage|plaza|camino|ronda)' . $gap . $of . '{1,2}' . $cap . '(?:' . $gap . $cap . '){0,2}' . $door,
        // Doors, floors and flats
        '(?:no|numara|numaras[ıi]|num|nr|number|número|numéro|n)' . $end . $may . '[.:°º]*' . $may . $number,
        $number . $may . '(?:numara\p{L}*|no[\'’]?lu)',
        '(?:kat|da[iİ]re|iç kapı|floor|flat|apartment|apt|suite|unit|etage|étage|wohnung|hausnummer|hausnr|haus|appartement|appt|bâtiment|bât|building|piso|planta|puerta|portal|escalera)' . $end . $may . '[.:]?' . $may . '(?:no' . $may . '[.:]?' . $may . ')?(?:' . $number . '|(?-i:[A-Z])(?![\p{L}\'’]))',
        '(?-i:[DK])(?:' . $may . '[:.]' . $may . '|' . $gap . ')' . $number . '|[dk]:' . $may . $number,
        '\d{1,2}(?:\.|st|nd|rd|th|er|e|ème|º|ª)?' . $may . '(?:kat|floor|étage|etage|stock|og|piso|planta)' . $end,
        '\d{1,2}' . $may . '[ºª]' . $may . '(?:(?-i:[A-Z])|izq\p{L}*|dcha|derecha)' . $end,
        '(?:' . $cap . $gap . '){0,2}(?-i:[A-Z\d]{1,2})[\s.\-]*blok' . $end,
        // A post box, a postal code
        '(?:p\.?' . $may . 'o\.?' . $may . 'box|postfach|posta kutusu|apartado(?: de correos)?|(?-i:P\.?K|BP)\.?)' . $may . ':?' . $may . '\d{1,6}',
        '(?:posta kodu|post ?code|postal code|zip(?: code)?|plz|postleitzahl|code postal|código postal|(?-i:CP|C\.P\.))' . $may . ':?' . $may . '\d{4,5}(?!\d)(?:' . $gap . $place . ')?',
        '(?:(?:' . $cap . ')' . $gap . ')?(?-i:[A-Z]{1,2}\d[A-Z\d]?' . $may . '\d[A-Z]{2})(?![\p{L}\d])',
        $code . $money . $gap . '(?:' . $place . '|\p{L}+\/\p{L}+)',
        '(?!(?:fiyat|tutar|toplam|total|price|prei|prix|precio|betrag|summe|importe|montant|EUR|USD|TRY|TL|GBP|CHF))' . $cap . '(?:' . $may . '[\/,]' . $may . $cap . ')?,?' . $gap . $code . $money,
    );
    // One mark a place, so the pieces beside each other become one ellipsis.
    $mark = "\u{E000}";
    $text = preg_replace('/(?<![\p{L}\d#:\/=._\-])(?:' . implode('|', $looks) . ')/iu', $mark, (string) $text);
    $text = ($text === null) ? $mark : $text;
    // A town after it goes along: "Kadıköy/İstanbul", "1010 Wien", ", London" at the end.
    $text = preg_replace('/' . $mark . '(?:' . $may . '(?:[,;.\/\-–]' . $may . ')?(?:' . $mark . '|' . $cap . $may . '\/' . $may . $cap . '|\d{4,5}' . $gap . $cap . ')|(?:,' . $gap . $cap . '(?:' . $gap . $cap . ')?){1,2}(?=,?' . $may . '(?:' . $mark . '|[.;)]|$)))+/imu', $mark, $text);

    // A text too long to be looked through is given as none of it.
    return ($text === null) ? '…' : str_replace($mark, '…', $text);
}

/**
 * A mailbox's conversations or one's mails: when, their state, and how many. A subject
 * somebody wrote names a customer or an order as the sender does. Pure.
 *
 * @param array $result ws_mail_ai_list() or ws_mail_ai_read()
 * @return array mails, count, note
 */
function ws_contact_values_mail($result)
{
    $rows = isset($result['mails']) ? (array) $result['mails'] : (array) ($result['conversations'] ?? array());

    return array(
        'mails' => array_map(function ($row) {
            return array_intersect_key((array) $row, array('at' => 1, 'last_at' => 1, 'status' => 1));
        }, $rows),
        'count' => count($rows) + (int) ($result['earlier_left_out'] ?? 0),
        'note'  => 'Senders, recipients, subjects and texts are not given here, only when the mails came or went, their state and how many there are.',
    );
}

/**
 * A post of read_posts without the answers that are contact values, by their
 * field, and without what stands inside a text.
 *
 * @param array $post ws_ai_posts_post_present()
 * @return array
 */
function ws_contact_values_post($post)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');
    $names = array_map(function () {
        return '';
    }, (array) ($post['values'] ?? array()));
    $post['values'] = array_diff_key((array) ($post['values'] ?? array()), array_flip(ws_contact_answers(ws_change_form_id_of(array('record_id' => (int) ($post['id'] ?? 0)), array()), array($names))));

    return ws_contact_values_row($post);
}

/**
 * Rows of a general read over the API, for a reader who writes an answer
 * somebody outside the team reads (answers_in, ws_api_claude_reader()).
 *
 * @param array   $viewer ws_api_viewer()
 * @param array[] $rows
 * @param bool    $mail   conversations or mails, else records found
 * @return array[]
 */
function ws_contact_values_api_rows($viewer, $rows, $mail = false)
{
    if (empty($viewer['answers_in']['outsider'])) {
        return $rows;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values.php');

    return array_map(function ($row) use ($mail) {
        return $mail ? ws_contact_values_api_mail($row) : array_replace(ws_contact_values_out($row), array('details' => (object) ws_contact_values_out((array) $row['details'], (string) $row['type'], (int) $row['id'])));
    }, $rows);
}

/**
 * Lines of the search box over the API, for the same reader: a record's name
 * and the line about it, as the record search gives them.
 *
 * @param array   $viewer ws_api_viewer()
 * @param array[] $hits   ws_api_search_hit_present()
 * @return array[]
 */
function ws_contact_values_api_hits($viewer, $hits)
{
    foreach ($hits as $i => $hit) {
        if ($hit['record_type'] !== null) {
            $told = ws_contact_values_api_rows($viewer, array(array('type' => $hit['record_type'], 'id' => $hit['id'], 'name' => $hit['title'], 'about' => $hit['detail'], 'details' => array())))[0];
            $hits[$i] = array_replace($hit, array('title' => $told['name'], 'detail' => $told['about']));
        }
    }

    return $hits;
}

/**
 * A conversation or a mail as the API gives it, every key kept, without who
 * wrote or was written to, what and which files (ws_contact_values_mail()).
 * Pure.
 *
 * @param array $row ws_api_mail_conversation_present() or ws_api_mail_present()
 * @return array
 */
function ws_contact_values_api_mail($row)
{
    $empty = array_fill_keys(array('subject', 'customer_email', 'customer_name', 'from_email', 'from_name', 'to', 'cc', 'text'), '')
        + array_fill_keys(array('customer_phone', 'contact_id', 'source_id', 'bcc', 'html', 'send_error'), null)
        + array('files' => array(), 'refused_files' => array());
    // An incoming mail's stays null.
    $empty += is_array($row['not_delivered'] ?? null) ? array('not_delivered' => array()) : array();

    if (isset($row['mails'])) {
        $row['mails'] = array_map('ws_contact_values_api_mail', $row['mails']);
    }

    return array_replace($row, array_intersect_key($empty, $row));
}

/**
 * Records a visitor opens, whole: a draft, a disabled one, one in the Recycle
 * Bin and one behind a sign-in are without their contact values. Pure.
 *
 * @param array $read   a list in data, or one record
 * @param int[] $public the folders a visitor opens
 * @return array
 */
function ws_contact_values_open($read, $public)
{
    $one = function ($row) use ($public) {
        $closed = !is_array($row) || !empty($row['draft']) || !empty($row['recycled']) || (($row['enabled'] ?? true) === false)
            || (isset($row['folder_id']) && !in_array((int) $row['folder_id'], $public, true));

        return $closed ? ws_contact_values_row($row) : $row;
    };

    if (!isset($read['data'])) {
        return $one($read);
    }

    $read['data'] = array_map($one, (array) $read['data']);

    return $read;
}

/**
 * A record of the Site API, or a list of them, without the listed fields,
 * the answers that are contact values, and what stands inside a text.
 *
 * @param mixed  $row
 * @param int    $form_id of the submission around it
 * @param string $name    the field the value stands in
 * @return mixed
 */
function ws_contact_values_row($row, $form_id = 0, $name = '')
{
    if (!is_array($row)) {
        // One word is a code or a number of the record, but in a field people write in.
        $written = preg_match('/\s/', is_string($row) ? trim($row) : '') || preg_match('/note|comment|message|text|description|reason|title|subject|label|value|source|translation|^before$|^after$/', $name);

        return is_string($row) ? ws_contact_values_masked($row, !$written) : $row;
    }

    $form_id = (int) ($row['form_id'] ?? $form_id);

    // An answer: its name and label say what it holds.
    if (array_key_exists('value', $row) && is_string($row['name'] ?? null)
        && (ws_contact_value_called((string) ($row['label'] ?? '')) || ws_contact_answers($form_id, array(array($row['name'] => $row['value']))))) {
        unset($row['value'], $row['url'], $row['codes'], $row['rows']);
    }

    foreach ($row as $key => $value) {
        if (is_string($key) && ws_contact_value_listed('reading', $key)) {
            unset($row[$key]);
        } else {
            $row[$key] = ws_contact_values_row($value, $form_id, is_string($key) ? $key : $name);
        }
    }

    return $row;
}
