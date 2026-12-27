<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what record a row of an assistant's reading tools is. The Site
 * API answers a bare "id"; a model that has to tag such a row guesses the
 * kind, and the same number of another kind is another record. So each row of
 * read_site and read_module whose kind has a tag carries it as it is written
 * in an answer (<#invoice:7>), and each post of the post tools its kind, its
 * tag and the type propose_change takes. A tagged row was read, so a change
 * of it may be proposed (ws_ai_propose_refusal()).
 *
 * Loaded by the reading tools where they run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Beside rows that have an id and no tag of their own.
define('WS_AI_RT_NO_TAG', 'These records have no tag: name them in words, never as a tag with their id.');

/**
 * The tag each kind of read_site and read_module is written with. A form is
 * found and opened as its page; form_submissions are the records of a form.
 * Pure.
 *
 * @return string[] kind of the reading tool => type of ws_ref_types()
 */
function ws_ai_rt_types()
{
    return array(
        'products'         => 'product',
        'product_groups'   => 'product_group',
        'orders'           => 'order',
        'offers'           => 'offer',
        'cart_quotes'      => 'cart_quote',
        'pages'            => 'page',
        'files'            => 'file',
        'artifacts'        => 'file',
        'accounts'         => 'erp_account',
        'invoices'         => 'invoice',
        'waybills'         => 'waybill',
        'quotes'           => 'erp_quote',
        'receipts'         => 'receipt',
        'calendar_events'  => 'calendar_event',
        'bookings'         => 'booking',
        'forms'            => 'page',
        'form_submissions' => 'form',
    );
}

/**
 * An answer's body with the tag of each row: a list's rows, or the one record
 * it is. A list whose rows have an id and no tag says so. Pure.
 *
 * @param string $key  kind of the reading tool
 * @param array  $body
 * @return array
 */
function ws_ai_rt_tagged($key, $body)
{
    $type = ws_ai_rt_types()[$key] ?? '';
    $rows = isset($body['data']) && is_array($body['data']);
    $tag = function ($row) use ($type) {
        return (is_array($row) && is_int($row['id'] ?? null) && ($row['id'] > 0)) ? array('tag' => '<#' . $type . ':' . $row['id'] . '>') + $row : $row;
    };

    if ($type !== '') {
        if (!$rows) {
            return $tag($body);
        }

        $body['data'] = isset($body['data']['id']) ? $tag($body['data']) : array_map($tag, $body['data']);

        return $body;
    }

    return ($rows && is_int($body['data'][0]['id'] ?? null)) ? array('tag_note' => WS_AI_RT_NO_TAG) + $body : $body;
}

/**
 * A reader's run whose rows carry their tag before the answer is measured and
 * fitted (ws_ai_reads_run_fit()).
 *
 * @param callable $run function ($query): array status, body
 * @param string   $key
 * @return callable
 */
function ws_ai_rt_run($run, $key)
{
    return function ($query) use ($run, $key) {
        $done = call_user_func($run, $query);

        if (((int) $done['status'] === 200) && is_array($done['body'])) {
            $done['body'] = ws_ai_rt_tagged($key, $done['body']);
        }

        return $done;
    };
}

/**
 * Posts with what record each is: its kind (form, a record of the home's
 * form, or page, an article page), its tag, and "change", the type
 * propose_change takes, only on a post the asker may change.
 *
 * @param array   $asker     ws_ai_viewer()
 * @param string  $home_kind blog, collection, form or page
 * @param array[] $posts     posts with an id
 * @return array[]
 */
function ws_ai_rt_posts($asker, $home_kind, $posts)
{
    $type = ($home_kind === 'page') ? 'page' : 'form';
    $out = array();

    foreach ((array) $posts as $post) {
        $id = (int) ($post['id'] ?? 0);

        if ($id > 0) {
            $post = array('kind' => $type, 'tag' => '<#' . $type . ':' . $id . '>')
                + (ws_change_allowed($asker, $type, $id) ? array('change' => $type) : array()) + $post;
        }

        $out[] = $post;
    }

    return $out;
}

/**
 * How a post that is there already is changed, told beside the posts read; a
 * home whose every post read is closed to the asker says that instead. Pure.
 *
 * @param string  $home_kind
 * @param array[] $posts ws_ai_rt_posts()
 * @return string
 */
function ws_ai_rt_posts_told($home_kind, $posts)
{
    if ($posts && !array_filter(array_column((array) $posts, 'change'))) {
        return 'The person who asked may not change these posts: say so when a change is asked for, and offer none.';
    }

    $type = ($home_kind === 'page') ? 'page' : 'form';
    $how = ($type === 'page')
        ? 'its title or description with propose_change, type page and its id; its text with read_page and the page tools.'
        : 'propose_change with type form, its id, field answers and value {"field name": "new text"}, only the fields that change; action delete removes it. A body here is its shape only: before changing one, call read_record with type form and its id, then send the whole text back with the change in it, never a text that was cut.';

    return 'A post that is there, live or draft, is changed in place, never drafted again: ' . $how
        . ' A post without "change" is not theirs to change. One that is not listed here, a draft or an older one, is found with search_records, type ' . $type . ', by a word of its title.';
}

/**
 * Notes the tagged rows of an answer as read, so a change of one may be
 * proposed. Only the rows' own tags count, and that of the order an invoice
 * waits for: a tag inside a visitor's words names nothing the tool read.
 *
 * @param array $state  the conversation, by reference
 * @param array $answer what a reading tool answers
 * @return array the answer as it was
 */
function ws_ai_rt_seen(&$state, $answer)
{
    $read = is_array($answer['read'] ?? null) ? $answer['read'] : (array) $answer;
    $rows = array($read);

    foreach (array('data', 'drafts', 'posts') as $list) {
        if (is_array($read[$list] ?? null)) {
            $rows = array_merge($rows, isset($read[$list]['tag']) ? array($read[$list]) : array_values($read[$list]));
        }
    }

    foreach ($rows as $row) {
        if (is_array($row) && is_string($row['tag'] ?? null)) {
            ws_ai_seen_add($state, $row['tag']);
        }

        // The order whose payment an invoice is (ws_erp_payment_orders_told()).
        if (is_array($row) && is_string($row['order_waiting'] ?? null)) {
            ws_ai_seen_add($state, $row['order_waiting']);
        }
    }

    return $answer;
}
