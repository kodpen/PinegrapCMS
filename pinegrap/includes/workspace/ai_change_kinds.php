<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - Pinegrap AI: the rules of a kind of change, given when needed.
 *
 * propose_change names every kind a person may change by its key, an area a
 * line (ws_ai_change_areas()), with a word where the key does not say it. The
 * fields and rules of a kind are long, and a step is sent all of them again,
 * so only the kinds a request is about have theirs in the tool: the ones its
 * tags, its screen, its words or the lines before it name
 * (ws_ai_change_kinds_start()). The rules of any other kind are the answer of
 * the first call that names it (ws_ai_change_kinds_gate()): that call makes
 * no card, as a value written before its field was read may be wrong and
 * still fit (a price in whole units).
 *
 * A kind is a row of ws_change_types() and needs nothing here: the row names
 * its 'area', in 'hint' what the key does not say, and 'words' adds everyday
 * names to its label and its key.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The most characters the rules of the kinds a request starts with take
 * together; an answer that gives rules keeps under what a tool may answer.
 */
define('WS_AI_CHANGE_KINDS_ROOM', 8300);

/**
 * The areas the kinds not told stand under, in the order they are listed: a
 * row of ws_change_types() names its own in 'area', and in 'hint' a word or
 * two where its key does not say what it is. For the model, so not
 * translated. Pure.
 *
 * @return array area => title
 */
function ws_ai_change_areas()
{
    return array(
        'products'     => 'Products and offers',
        'orders'       => 'Orders',
        'shipping'     => 'Shipping, taxes, currencies',
        'accounting'   => 'Accounting',
        'contacts'     => 'Contacts and e-mail',
        'pages'        => 'Pages',
        'site'         => 'Site',
        'forms'        => 'Forms and records',
        'translations' => 'Translations',
        'calendar'     => 'Calendar and bookings',
        'tasks'        => 'Tasks',
        'board'        => 'Task board',
        'notes'        => 'Notes',
        'channels'     => 'Channels, tables, flows',
        'own'          => 'The person\'s own',
    );
}

/**
 * The kinds not told, a line an area. A kind whose area is no known one is
 * listed last under Other, so it is never left out. Pure.
 *
 * @param array $areas area => the keys, each with its hint
 * @return string[]
 */
function ws_ai_change_areas_lines($areas)
{
    $lines = array();
    $other = array();

    foreach (ws_ai_change_areas() as $area => $title) {
        if (!empty($areas[$area])) {
            $lines[] = $title . ': ' . implode(', ', $areas[$area]);
        }

        unset($areas[$area]);
    }

    foreach ($areas as $keys) {
        $other = array_merge($other, $keys);
    }

    return $other ? array_merge($lines, array('Other: ' . implode(', ', $other))) : $lines;
}

/**
 * The kinds only a flow's job writes, each with the kind a person's request
 * is told and proposed as in its place. A person's kind has every field of
 * the record, and both together would not fit a request. Pure.
 *
 * @return array a job's kind => the person's
 */
function ws_ai_change_kinds_job()
{
    return array(
        'product_new' => 'product',
        'record_new'  => 'form',
    );
}

/**
 * The kind and the fields a call is read with: outside a job, a job's kind is
 * the person's one. A new record stays saved for later unless the call says
 * otherwise, as a job's always is. Pure.
 *
 * @param array  $row    ws_ai_requests
 * @param string $type
 * @param string $action
 * @param array  $fields name => value
 * @return array type, fields
 */
function ws_ai_change_kind_mapped($row, $type, $action, $fields)
{
    $twin = ((int) ($row['assist_job_id'] ?? 0) > 0) ? '' : (ws_ai_change_kinds_job()[(string) $type] ?? '');

    if ($twin === '') {
        return array($type, $fields);
    }

    if ($type === 'record_new') {
        if (array_key_exists('form', $fields)) {
            $fields += array('form_id' => $fields['form']);
            unset($fields['form']);
        }

        $fields += ($action === 'create') ? array('complete' => false) : array();
    }

    return array($twin, $fields);
}

/**
 * The everyday names of the kinds most asked for, as word beginnings; several
 * words are all to be there. Pure.
 *
 * @return array kind => names
 */
function ws_ai_change_kinds_words()
{
    return array(
        'stock'           => array('stok', 'stoğ', 'stock'),
        'product'         => array('ürün', 'fiyat', 'price', 'barkod', 'barcode'),
        'product_group'   => array('kategori', 'categor'),
        'variant_set'     => array('varyant', 'variant', 'beden seçen'),
        'offer'           => array('indirim', 'kupon', 'coupon', 'discount', 'teklif'),
        'erp_quote'       => array('teklif hazırla', 'teklif ver', 'teklif çıkar', 'fiyat teklif', 'proforma', 'quote'),
        'erp_invoice'     => array('fatura', 'invoice'),
        'order'           => array('sipariş', 'order', 'kargola', 'irsaliye', 'waybill', 'gönderim tarih', 'ship date', 'fatura kes'),
        'contact'         => array('müşteri', 'kişi', 'customer', 'contact'),
        'form'            => array('form', 'gönderi', 'başvuru', 'submission', 'blog', 'yazı', 'article', 'post', 'yeni kayıt', 'new record'),
        'calendar_event'  => array('etkinli', 'event'),
        'task'            => array('görev', 'task'),
        'page'            => array('sayfa', 'page'),
        'comment'         => array('yorum', 'comment'),
        'campaign'        => array('kampanya', 'campaign', 'bülten', 'newsletter'),
        'shipping_method' => array('kargo ücret', 'kargo bedel', 'kargo yöntem', 'gönderim ücret', 'gönderim yöntem', 'shipping price', 'shipping cost', 'shipping fee'),
        'menu_item'       => array('menü', 'menu'),
        'plan_item'       => array('toplantı', 'izin', 'meeting', 'leave plan'),
        'note'            => array('not ', 'note'),
        'erp_account'     => array('cari hesa', 'cari kart', 'cariler', 'carisi', 'cariye', 'cariyi', 'carinin', 'bu cari', 'yeni cari', 'current account'),
        'mail_state'      => array('yazışma', 'mesajlaşma', 'konuşmayı kapat', 'correspondence', 'conversation with'),
        'mail_reply'      => array('posta yanıt', 'posta cevap', 'posta yaz', 'mail yanıt', 'mail cevap', 'mail yaz'),
        'redirect'        => array('yönlendir', 'adresine gelen', 'adrese gelen', 'adresine giren', 'link tıklayan', 'eski adres', 'bulunamayan adres', 'visitor should go', 'old address', 'old link'),
        'short_link'      => array('kısa link', 'kısa bağlantı', 'kısa adres', 'short url', 'short address'),
        'ad'              => array('reklam', 'ads', 'advert'),
    );
}

/**
 * Whether a request asks to remind somebody of what they owe: a word for
 * reminding, or for writing about what is late, beside one for the money or
 * who owes it. A reminder for the person, of a task, a booking or an event is
 * none. Pure.
 *
 * @param string $words
 * @return bool
 */
function ws_ai_change_kinds_reminds($words)
{
    $said = strtr(mb_strtolower(str_replace('İ', 'i', (string) $words), 'UTF-8'), array('ı' => 'i', 'ş' => 's', 'ğ' => 'g', 'ç' => 'c', 'ö' => 'o', 'ü' => 'u'));
    $late = '(?:vadesi gec|gecik|overdue|unpaid|odenmemis)';

    if (preg_match('/\b(?:gorev|randevu|rezervasyon|toplanti|etkinli|takvim|sepet|siparis|kargo|kampanya|tasks?\b|booking|appointment|meeting|event\b|events\b|calendar|cart\b|carts\b|orders?\b|campaign)|\bremind (?:me|us)\b|\b(?:bana|bize)\b(?! (?:\w+ ){0,2}(?:borc|odeme))|\bhatirlatma(?:si)? (?:kur|ekle)/', $said)) {
        return false;
    }

    return preg_match('/\b(?:hatirlat|uyar|remind|dunning|chase\b)/', $said)
        ? (bool) preg_match('/\b(?:' . $late . '|fatura|odeme|borc|bakiye|tahsil|alacak|cari(?:ler|ye|si)|musteri|firma|ltd\b|invoice|payment|owe|debt|balance|accounts\b|customer|compan)/', $said)
        : (bool) preg_match('/^(?=.*\b' . $late . ')(?=.*\b(?:fatura|odeme|borc|invoice|payment))(?=.*\b(?:e-?posta|e-?mail|mail|mesaj)).*$/s', $said);
}

/**
 * The kinds a request's words name, the one named by most letters first:
 * every word of a name is the beginning of a word of the request, or the whole
 * of it when it has one or two letters ("ad" is not in "adres"), and a word
 * typed without its marks counts as with them. A product said only for its
 * stock is the kind stock alone, but a new one is a product too. Pure.
 *
 * @param string $words
 * @param array  $types kind => label, words (rows of ws_change_types())
 * @return string[]
 */
function ws_ai_change_kinds_named($words, $types)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_everyday_words.php');

    $said = function ($text) {
        return preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(str_replace('İ', 'i', (string) $text), 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY);
    };
    $marks = array('ı' => 'i', 'ş' => 's', 'ğ' => 'g', 'ç' => 'c', 'ö' => 'o', 'ü' => 'u');
    $begins = function ($word, $part) use ($marks) {
        // A capital I is read as i; a word with a mark is matched mark by mark.
        $plain = (strtr($word, $marks) === $word);
        $read = function ($text) use ($plain, $marks) {
            return $plain ? strtr($text, $marks) : str_replace('ı', 'i', $text);
        };
        $word = $read($word);

        return (mb_strlen($part) < 3) ? ($word === $read($part)) : (strpos($word, $read($part)) === 0);
    };
    $request = $said($words);
    $everyday = ws_ai_change_kinds_words();
    $score = array();

    foreach ((array) $types as $kind => $type) {
        foreach (array_merge(array(str_replace('_', ' ', $kind), (string) ($type['label'] ?? '')), $everyday[$kind] ?? array(), (array) ($type['words'] ?? array())) as $name) {
            $letters = 0;

            foreach ($parts = $said($name) as $part) {
                $others = ws_ai_other_words($part);
                $found = array_filter($request, function ($word) use ($part, $others, $begins) {
                    return $begins($word, $part) && !array_filter($others, function ($other) use ($word, $begins) {
                        return $begins($word, $other);
                    });
                });

                if (!$found) {
                    continue 2;
                }

                $letters += mb_strlen($part);
            }

            if ($parts) {
                $score[$kind] = max($score[$kind] ?? 0, $letters);
            }
        }
    }

    // "10 adet" is a count of the stock, but not in a quote, an invoice or an order.
    if (isset($types['stock']) && !array_diff_key($score, array('product' => 1)) && array_filter($request, function ($word) {
        return strpos($word, 'adet') === 0;
    })) {
        $score['stock'] = 4;
    }

    if (isset($score['stock'], $score['product'])) {
        $more = array_diff($everyday['product'], array('ürün'));
        $made = preg_match('/\b(?:yeni|new) (?:bir )?(?:urun|product)/', strtr(implode(' ', $request), $marks));

        if (!$made && !array_filter($more, function ($name) use ($words) {
            return mb_stripos((string) $words, $name) !== false;
        })) {
            unset($score['product']);
        }
    }

    // Before the invoice and the customer it names as well.
    if (isset($types['erp_account']) && ws_ai_change_kinds_reminds($words)) {
        $score['erp_account'] = PHP_INT_MAX;
    }

    // Kinds of one score stay in the order of the list; PHP 7 would shuffle them.
    $kinds = array_keys($score);
    $points = array_values($score);
    $places = array_keys($kinds);
    array_multisort($points, SORT_DESC, SORT_NUMERIC, $places, SORT_ASC, SORT_NUMERIC, $kinds);

    return $kinds;
}

/**
 * The kinds the person may change, as ws_ai_changes_guide() lists them to a
 * person's request.
 *
 * @param array $asker
 * @param int   $channel_id
 * @return array kind => row of ws_change_types()
 */
function ws_ai_change_kinds_allowed($asker, $channel_id)
{
    return array_filter(ws_change_types(), function ($type, $kind) use ($asker, $channel_id) {
        // The memory has tools of its own (assistant_memory_write.php).
        return ($kind !== 'memory_record') && !isset(ws_ai_change_kinds_job()[$kind]) && ws_change_allowed($asker, $kind, ($kind === 'channel') ? (int) $channel_id : 0)
            // The person's own plans are not a model assistant's (ws_ai_own_plans_rule()).
            && (($kind !== 'own_plan') || !function_exists('ws_model_running') || !ws_model_running());
    }, ARRAY_FILTER_USE_BOTH);
}

/**
 * The kinds whose rules a request starts with, as many as fit the room: of
 * the records its line tags and its screen shows, then of its words, then of
 * the earlier line it goes on with.
 *
 * @param array    $row     ws_ai_requests
 * @param array    $asker   ws_ai_viewer()
 * @param string   $request
 * @param string   $body    the line as it is kept, with its tags
 * @param string   $place   ws_messages.asked_place
 * @param string[] $earlier the person's earlier lines, the newest first
 * @return string[]
 */
function ws_ai_change_kinds_start($row, $asker, $request, $body, $place, $earlier = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_request_asks.php');

    $channel_id = (int) ($row['channel_id'] ?? 0);
    $types = ws_ai_change_kinds_allowed($asker, $channel_id);
    $tags = array_column(ws_tokens($body), 'type');
    $shown = ws_talk_place_parse($place);
    $tags[] = $shown ? (string) $shown['kind'] : '';
    $named = ws_ai_change_kinds_named($request, $types);
    $wanted = ((int) ($row['task_id'] ?? 0) > 0) ? array('task', 'task_note') : array();

    foreach (array_filter($tags) as $tag) {
        // "Set its stock to 5" under a product's tag is the stock's.
        $stands = array_filter($named, function ($kind) use ($types, $tag) {
            return ($types[$kind]['tag'] ?? '') === $tag;
        });
        $wanted = array_merge($wanted, $stands ?: array($tag));
    }

    $wanted = array_merge($wanted, $named, $named ? array() : ws_ai_lines_kept($request, $earlier, function ($line) use ($types) {
        return ws_ai_change_kinds_named($line, $types);
    }));

    $kinds = array();
    $length = 0;

    foreach (array_intersect(array_unique($wanted), array_keys($types)) as $kind) {
        $more = mb_strlen(ws_ai_change_kinds_rules($asker, $channel_id, array($kind), false, true));

        if ($length + $more <= WS_AI_CHANGE_KINDS_ROOM) {
            $kinds[] = $kind;
            $length += $more;
        }
    }

    return $kinds;
}

/**
 * The fields of a kind a request starts without: it is given their names, and
 * the rest with the first call that names one. Pure.
 *
 * @param array $type row of ws_change_types(); 'later' begins their columns
 * @return string[]
 */
function ws_ai_change_later($type)
{
    $begin = (string) ($type['later'] ?? '');

    return ($begin === '') ? array() : array_keys(array_filter($type['fields'], function ($field) use ($begin) {
        return strpos((string) $field[3], $begin) === 0;
    }));
}

/**
 * The rules of the named kinds, as the whole guide would give them, with the
 * recipes and the bulk rules of those kinds.
 *
 * @param array    $asker
 * @param int      $channel_id
 * @param string[] $kinds
 * @param bool     $bulk       with what a bulk change of them takes
 * @param bool     $brief      as a request starts with them (ws_ai_change_later())
 * @return string
 */
function ws_ai_change_kinds_rules($asker, $channel_id, $kinds, $bulk = false, $brief = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_job_recipes.php');

    $lines = array(ws_ai_changes_guide($asker, (int) $channel_id, $kinds, true, $brief));

    foreach (ws_ai_job_recipes() as $name => $recipe) {
        if (($recipe['tool'] === 'propose_change') && in_array($recipe['kind'], $kinds, true)) {
            $lines[] = '- ' . $name . ': ' . $recipe['text'];
        }
    }

    if ($bulk) {
        $lines[] = ws_bulk_guide($asker, $kinds, true);
    }

    return implode("\n", array_filter($lines));
}

/**
 * The kinds of a request whose bulk rules its tool holds from the start. A
 * product's (its pictures, many new ones, variant sets) are long and most
 * requests about a product are about one: they come with the first bulk call.
 * Pure.
 *
 * @param string[] $kinds the kinds the request starts with
 * @return string[]
 */
function ws_ai_change_kinds_bulk($kinds)
{
    return array_values(array_diff((array) $kinds, array('product', 'variant_set')));
}

/**
 * What a call is answered when it names a kind whose rules the request was
 * not given: its label, its actions and rules, and no card. A second call of
 * the same turn was written before they were read and is not taken either. On
 * the request's last turn for a call it is taken as it is, but for an amount
 * of money, which is said to be missing.
 *
 * @param array    $row
 * @param array    $state by reference: kinds_told, kind => the step it was
 *                        told at, "bulk <kind>" with its bulk rules
 * @param string[] $kinds the kinds the call names
 * @param array    $given the fields given, name => value
 * @param bool     $bulk
 * @return array|null null when the call may go on
 */
function ws_ai_change_kinds_gate($row, &$state, $kinds, $given = array(), $bulk = false)
{
    // Asked by what gives every rule at once: a flow's job, an application's
    // own call, a request begun before.
    if (!isset($state['change_kinds'])) {
        return null;
    }

    $step = (int) ($row['ai_steps'] ?? 0);
    $as = $bulk ? 'bulk ' : '';
    $told = (array) ($state['kinds_told'] ?? array());

    foreach ($bulk ? ws_ai_change_kinds_bulk($state['change_kinds']) : (array) $state['change_kinds'] as $kind) {
        $told += array($as . $kind => -1);
    }

    $asker = ws_ai_asker($row);
    $channel_id = ((int) ($row['task_id'] ?? 0) > 0) ? 0 : (int) ($row['channel_id'] ?? 0);
    $types = $asker ? ws_ai_change_kinds_allowed($asker, $channel_id) : array();
    $new = array();
    $waits = false;

    // A kind that is not the person's, or none at all, is refused by the
    // checks of the call.
    foreach (array_intersect(array_unique($kinds), array_keys($types)) as $kind) {
        // A kind the request started with has not told the fields it tells later.
        $later = (($told[$as . $kind] ?? 0) === -1) ? array_intersect(ws_ai_change_later($types[$kind]), array_map(function ($name) use ($kind) {
            return ws_change_field_key($kind, $name);
        }, array_keys((array) $given))) : array();

        if (!isset($told[$as . $kind]) || $later) {
            $new[] = $kind;
        } elseif ((int) $told[$as . $kind] === $step) {
            $waits = true;
        }
    }

    if (!$new && !$waits) {
        return null;
    }

    // The turns added for one chain (ai_chain_apart.php) are not for the rules.
    if ($step >= ws_ai_request_turns($row, $state) - (int) ($state['chain_turns'] ?? 0) - 2) {
        foreach ($new as $kind) {
            foreach (array_keys((array) $given) as $name) {
                if ((ws_change_field($types[$kind], ws_change_field_key($kind, $name))[0] ?? '') === 'money') {
                    return array('error' => 'No turn is left to read how ' . $kind . ' takes an amount, so nothing is proposed. Say in your answer what you found and what is still to be done, and that the person can ask again.');
                }
            }
        }

        return null;
    }

    $rules = array();
    $names = array();
    $length = 0;
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');
    // Told once a request, with the first kind that holds an amount.
    $currency = array_filter(array_keys($told), function ($kind) use ($types) {
        return isset($types[$kind]) && ws_change_currency_kind($kind);
    }) ? '' : ws_change_currency_guide($new);

    foreach ($new as $kind) {
        $text = ws_ai_change_kinds_rules($asker, $channel_id, array($kind), $bulk);

        // What does not fit is given by the next call that names it.
        if ($rules && ($length + strlen($text) > WS_AI_CHANGE_KINDS_ROOM)) {
            continue;
        }

        $rules[] = $text;
        $names[] = $kind . ' (' . (string) ($types[$kind]['label'] ?? $kind) . ')';
        $length += strlen($text);
        $state['kinds_told'][$kind] = $step;

        if ($bulk) {
            $state['kinds_told'][$as . $kind] = $step;
        }
    }

    return array(
        'rules' => $rules ? implode("\n", array_filter(array_merge(array($currency), $rules), 'strlen')) : 'They are in the answer above.',
        'note'  => 'Nothing is proposed yet and nothing went wrong: these are the fields and rules of ' . implode(', ', $names ?: $kinds) . '. Make the call again, with one of the actions and the fields as they are told here.',
    );
}
