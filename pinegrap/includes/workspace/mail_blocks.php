<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: a mailbox's block list. A sender's address or whole domain is
 * blocked for one box or, with box_id 0, for every box (ws_mail_blocks). A
 * mail from a blocked sender is kept by ws_mail_ingest() as an item with
 * blocked_at set and no conversation: its head and its .eml only, no card,
 * no files and no HTML, so the automatic answer, notices, flows and the
 * customer's line never run. The item and its .eml are swept together after
 * WS_MAIL_BLOCK_DAYS.
 *
 * Who may answer in the box blocks for that box; a block for every box, and
 * Allow again on the Mailboxes card, need the Workspace settings right. Each
 * change is a Site Log line. Phone numbers (WhatsApp, SMS) stay out.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Days a blocked mail is kept before the sweep removes it with its .eml. */
define('WS_MAIL_BLOCK_DAYS', 30);

/** The most blocks the Mailboxes card lists. */
define('WS_MAIL_BLOCK_LIST_MAX', 500);

/**
 * Whether the block list's table and column are there (step 11.0.202).
 *
 * @return bool
 */
function ws_mail_blocks_ready()
{
    return pg_schema_has('ws_mail_blocks', 'value') && pg_schema_has('ws_mail_items', 'blocked_at');
}

/**
 * The value a block stores for an address: the address itself, or its
 * domain, in lower case. Pure.
 *
 * @param string $email
 * @param string $kind address | domain
 * @return string '' when the address has no usable domain
 */
function ws_mail_block_value($email, $kind)
{
    // İ is an i here (MÜŞTERİ.com), as a mail rule reads it.
    $email = str_replace("i\u{0307}", 'i', mb_strtolower(trim((string) $email)));
    $at = strrpos($email, '@');

    if (($at === false) || ($at === 0) || (strlen($email) > 255)) {
        return '';
    }

    // A dot at either end of the domain names the same host (a@x.com. is
    // a@x.com), so the address is rebuilt from the trimmed domain: a sender
    // does not slip past an address block by that spelling.
    $domain = mb_strtolower(pg_email_domain_ascii(trim(substr($email, $at + 1), '.')));

    if (($domain === '') || (strpos($domain, '.') === false) || (strpos($domain, '..') !== false) || (substr_count($email, '@') !== 1)
        || preg_match('/[\s<>,;"]/', $email)) {
        return '';
    }

    return ($kind === 'domain') ? $domain : substr($email, 0, $at) . '@' . $domain;
}

/**
 * The condition that a block's value is one of these addresses or domains.
 * The column compares exactly: a value is stored in lower case with its
 * domain in the xn-- form (ws_mail_block_value()), and an old row may hold the
 * domain in letters, or a capital letter that is not Latin. Pure.
 *
 * @param string   $kind   address | domain
 * @param string[] $values ws_mail_block_value() or ws_mail_block_domains(), at least one
 * @return string
 */
function ws_mail_block_value_sql($kind, array $values)
{
    $spellings = array();

    foreach ($values as $value) {
        $spellings = array_merge($spellings, ($kind === 'domain') ? pg_email_domain_spellings($value) : pg_email_spellings(array($value)));
    }

    $spellings = array_values(array_unique(array_map('mb_strtolower', $spellings)));
    $letters = array_map('pg_email_sql_literal', preg_grep('/[\x80-\xFF]/', $spellings));

    return "(kind = '" . (($kind === 'domain') ? 'domain' : 'address') . "' AND (value IN (" . implode(', ', array_map('pg_email_sql_literal', $spellings)) . ')'
        . ($letters ? ' OR LOWER(value) IN (' . implode(', ', $letters) . ')' : '') . '))';
}

/**
 * The domains a sender's address falls under: its own and every parent of
 * at least two labels (a.mail.example.com, mail.example.com, example.com),
 * so a blocked domain holds its subdomains too. Pure.
 *
 * @param string $email
 * @return string[]
 */
function ws_mail_block_domains($email)
{
    $domain = ws_mail_block_value($email, 'domain');
    $out = array();

    if ($domain === '') {
        return $out;
    }

    $labels = explode('.', $domain);

    while (count($labels) >= 2) {
        $out[] = implode('.', $labels);
        array_shift($labels);
    }

    return $out;
}

/**
 * The block that holds a sender in a box, among the given rows. Pure.
 *
 * @param string  $email  the sender's address
 * @param int     $box_id
 * @param array[] $blocks ws_mail_blocks rows (box_id, kind, value)
 * @return array|null the first matching row
 */
function ws_mail_block_match($email, $box_id, $blocks)
{
    $address = ws_mail_block_value($email, 'address');

    if ($address === '') {
        return null;
    }

    $domains = ws_mail_block_domains($address);

    foreach ((array) $blocks as $block) {
        if (!in_array((int) $block['box_id'], array(0, (int) $box_id), true)) {
            continue;
        }

        // A block kept before addresses had one spelling may hold letters.
        $value = mb_strtolower((string) $block['value']);
        $value = ((string) $block['kind'] === 'address') ? pg_email_one_spelling($value) : pg_email_domain_ascii($value);

        if ((((string) $block['kind'] === 'address') && ($value === $address))
            || (((string) $block['kind'] === 'domain') && in_array($value, $domains, true))) {
            return $block;
        }
    }

    return null;
}

/**
 * The block that holds a sender in a box, read from the list.
 *
 * @param int    $box_id
 * @param string $email
 * @return array|null
 */
function ws_mail_block_find($box_id, $email)
{
    if (!ws_mail_blocks_ready()) {
        return null;
    }

    $address = ws_mail_block_value($email, 'address');

    if ($address === '') {
        return null;
    }

    $rows = db_q("SELECT id, box_id, kind, value FROM ws_mail_blocks
        WHERE box_id IN (0, ?) AND (" . ws_mail_block_value_sql('address', array($address)) . " OR " . ws_mail_block_value_sql('domain', ws_mail_block_domains($address)) . ")
        ORDER BY id LIMIT 20", array((int) $box_id));
    $blocks = array();

    if ($rows) {
        while ($row = mysqli_fetch_assoc($rows)) {
            $blocks[] = $row;
        }
    }

    return ws_mail_block_match($address, $box_id, $blocks);
}

/**
 * Keeps a blocked sender's mail: the item's head (sender, To, Cc, subject,
 * times) with blocked_at set and no conversation, and its .eml for "Not
 * blocked". No text, files or HTML are kept, and nothing is written in a
 * channel.
 *
 * @param string $raw
 * @param array  $box
 * @param array  $parsed pg_mail_parse()
 * @param string $hash   ws_mail_hash()
 * @param string $from_email
 * @param int    $now
 * @return array ws_mail_ingest()'s result: blocked (item_id), duplicate or refused
 */
function ws_mail_block_store($raw, $box, $parsed, $hash, $from_email, $now)
{
    $box_id = (int) $box['id'];
    $result = array('status' => 'refused', 'reason' => 'not_saved', 'item_id' => 0, 'conversation_id' => 0, 'message_id' => 0);
    $list = function ($addresses) {
        return implode(', ', array_map(function ($address) {
            return (string) $address['email'];
        }, (array) $addresses));
    };

    $written = db_q("INSERT INTO ws_mail_items (box_id, direction, rfc_message_id, rfc_message_hash, from_email, from_name, to_list, cc_list,
            subject, body_text, auth, sent_at, created_at, blocked_at)
        VALUES (?, 'in', ?, ?, ?, ?, ?, ?, ?, '', 'none', ?, ?, ?)", array(
        $box_id, mb_substr((string) $parsed['message_id'], 0, 255), $hash, $from_email, mb_substr((string) ($parsed['from']['name'] ?? ''), 0, 255),
        $list($parsed['to']), $list($parsed['cc']), mb_substr((string) $parsed['subject'], 0, 255), max(0, (int) $parsed['date']), $now, $now,
    ));

    $item_id = $written ? (int) mysqli_insert_id(db::$con) : 0;

    if ($item_id <= 0) {
        $existing = (int) db_value("SELECT id FROM ws_mail_items WHERE box_id = '" . $box_id . "' AND rfc_message_hash = '" . e($hash) . "'");

        return ($existing > 0) ? array_merge($result, array('status' => 'duplicate', 'reason' => '', 'item_id' => $existing)) : $result;
    }

    $raw_path = ws_mail_eml_store(ws_mail_eml_path($box_id, $hash, $now), $raw);

    if ($raw_path !== '') {
        db("UPDATE ws_mail_items SET raw_path = '" . e($raw_path) . "' WHERE id = '" . $item_id . "'");
    }

    return array_merge($result, array('status' => 'blocked', 'reason' => '', 'item_id' => $item_id));
}

/**
 * Removes blocked mails older than WS_MAIL_BLOCK_DAYS, row and .eml together.
 * Run by workspace_recurring_job.php before ws_mail_eml_sweep(), which leaves
 * blocked mails alone.
 *
 * @param int $limit
 * @return int how many were removed
 */
function ws_mail_block_sweep($limit = 500)
{
    if (!ws_mail_blocks_ready()) {
        return 0;
    }

    // created_at is indexed (idx_created); a blocked mail is written at once,
    // so its created_at is its blocked_at.
    $rows = db_items("SELECT id, raw_path FROM ws_mail_items
        WHERE created_at < '" . (time() - (WS_MAIL_BLOCK_DAYS * 86400)) . "' AND blocked_at > 0
        ORDER BY id
        LIMIT " . max(1, (int) $limit));

    $done = 0;

    foreach ((array) $rows as $row) {
        $relative = (string) $row['raw_path'];

        if ((strpos($relative, 'mail/') === 0) && (strpos($relative, '..') === false)) {
            $file = PG_FUNCTIONS_DIR . '/data/' . $relative;

            // Without its row nothing would ever remove the .eml again, so
            // the row waits for the next run.
            if (is_file($file) && !@unlink($file)) {
                continue;
            }
        }

        db("DELETE FROM ws_mail_items WHERE id = '" . (int) $row['id'] . "' AND blocked_at > 0");
        $done++;
    }

    return $done;
}

/**
 * Block sender as posted: what to block and where, and whether the person
 * confirmed a domain that holds team addresses. Pure.
 *
 * @param array $input kind (address | domain), scope (box | all), force
 * @return array kind, scope, force
 */
function ws_mail_block_input($input)
{
    $kind = is_scalar($input['kind'] ?? null) ? (string) $input['kind'] : '';
    $scope = is_scalar($input['scope'] ?? null) ? (string) $input['scope'] : '';
    $force = $input['force'] ?? null;

    return array(
        'kind'  => ($kind === 'domain') ? 'domain' : 'address',
        'scope' => ($scope === 'all') ? 'all' : 'box',
        'force' => ($force === true) || (is_scalar($force) && in_array(strtolower((string) $force), array('1', 'true'), true)),
    );
}

/**
 * The addresses of the site's own mailboxes, which no block may hold.
 *
 * @return string[]
 */
function ws_mail_box_addresses()
{
    $out = array();

    foreach ((array) db_items("SELECT address FROM ws_mail_boxes") as $row) {
        $out[] = (string) $row['address'];
    }

    return $out;
}

/**
 * The account e-mail addresses of the team (ws_team_condition()): the
 * addresses the ingest recognises a colleague's mail by.
 *
 * @return string[]
 */
function ws_mail_team_addresses()
{
    if (!function_exists('ws_team_condition')) {
        return array();
    }

    return (array) db_values("SELECT u.user_email FROM user u LEFT JOIN ws_profiles p ON p.user_id = u.user_id
        WHERE " . ws_team_condition() . " AND u.user_email <> ''");
}

/**
 * Whether an address block would hold one of the site's own mailboxes: its
 * very address. A domain one is at is not refused but confirmed
 * (ws_mail_block_team_held()). Pure.
 *
 * @param string   $kind      address | domain
 * @param string   $value     ws_mail_block_value()
 * @param string[] $addresses ws_mail_box_addresses()
 * @return bool
 */
function ws_mail_block_holds_own($kind, $value, $addresses)
{
    if ($kind !== 'address') {
        return false;
    }

    foreach ((array) $addresses as $address) {
        if (ws_mail_block_value((string) $address, 'address') === $value) {
            return true;
        }
    }

    return false;
}

/**
 * The team addresses a domain block would stop: the site's mailbox addresses
 * and the colleagues' account addresses at the domain or under it
 * (shop.test holds info@shop.test and sales@mail.shop.test), each once,
 * sorted. An address block holds none. Pure.
 *
 * @param string   $kind      address | domain
 * @param string   $value     ws_mail_block_value()
 * @param string[] $addresses ws_mail_box_addresses() and ws_mail_team_addresses()
 * @return string[]
 */
function ws_mail_block_team_held($kind, $value, $addresses)
{
    $held = array();

    if ($kind !== 'domain') {
        return $held;
    }

    foreach ((array) $addresses as $address) {
        $own = ws_mail_block_value((string) $address, 'address');

        if (($own !== '') && in_array($value, ws_mail_block_domains($own), true)) {
            $held[$own] = $own;
        }
    }

    sort($held);

    return array_values($held);
}

/**
 * The question a domain block holding team addresses asks before it is
 * stored: the panel's confirm and the API's 409 say the same count and the
 * first five addresses. Pure but for the words.
 *
 * @param string   $domain
 * @param string[] $held   ws_mail_block_team_held()
 * @param bool     $api    the API's sentence, which names force=true
 * @return array title, message, button, count, addresses
 */
function ws_mail_block_team_question($domain, $held, $api = false)
{
    $count = count($held);
    $list = implode(', ', array_slice($held, 0, 5)) . (($count > 5) ? ', …' : '');
    $vars = array('string' => $api
            ? 'Everyone at {var:1} includes {var:2} team address{suffix:1}: {var:3}. Send force=true to block them too.'
            : 'Everyone at {var:1} includes {var:2} team address{suffix:1}: {var:3}. Their e-mail will open no conversation and tell nobody either.',
        'vars' => array($domain, $count, $list), 'suffix' => ($count === 1) ? '' : 'es');

    return array(
        'title'     => lang(array('string' => 'Block everyone at {var:1}?', 'vars' => $domain)),
        'message'   => lang($vars),
        'button'    => lang('Block everyone'),
        'count'     => $count,
        'addresses' => $held,
    );
}

/**
 * Whether a person may block a mail's sender, and what would be stored.
 * This box asks who may answer in the conversation's place
 * (ws_mail_can_answer()); every box asks the Workspace settings right. Pure
 * but for the words.
 *
 * @param array      $item      ws_mail_items row
 * @param array|null $box       ws_mail_boxes row
 * @param bool       $can_answer
 * @param bool       $settings  the Workspace settings right
 * A domain that holds team addresses (ws_mail_block_team_held()) is
 * answered 409 with the question until the input carries force.
 *
 * @param array      $input     ws_mail_block_input()
 * @param string[]   $own       the site's mailbox addresses (ws_mail_box_addresses())
 * @param string[]   $team      the colleagues' addresses (ws_mail_team_addresses())
 * @return array ok, error, status (403 rights, 409 to confirm, 422 the mail), box_id, kind, value,
 *               confirm (null, or ws_mail_block_team_question() on a 409)
 */
function ws_mail_block_decide($item, $box, $can_answer, $settings, $input, $own = array(), $team = array())
{
    $refuse = function ($error, $status = 422) {
        return array('ok' => false, 'error' => $error, 'status' => $status, 'box_id' => 0, 'kind' => '', 'value' => '', 'confirm' => null);
    };

    if (!is_array($item) || !is_array($box) || ((string) $item['direction'] !== 'in') || ws_mail_box_is_phone($box)
        || ((int) ($item['user_id'] ?? 0) > 0) || ((int) ($item['blocked_at'] ?? 0) > 0)) {
        return $refuse(lang('This sender cannot be blocked.'));
    }

    if (!$can_answer) {
        return $refuse(lang('Only someone who may answer in this mailbox can block a sender.'), 403);
    }

    if (($input['scope'] === 'all') && !$settings) {
        return $refuse(lang('Blocking a sender for every mailbox needs the Workspace settings right.'), 403);
    }

    $value = ws_mail_block_value((string) $item['from_email'], $input['kind']);

    if ($value === '') {
        return $refuse(lang('This sender cannot be blocked.'));
    }

    if (ws_mail_block_holds_own($input['kind'], $value, $own)) {
        return $refuse(lang('A mailbox of this site cannot be blocked.'));
    }

    $decided = array(
        'ok'      => true,
        'error'   => '',
        'status'  => 200,
        'box_id'  => ($input['scope'] === 'all') ? 0 : (int) $box['id'],
        'kind'    => $input['kind'],
        'value'   => $value,
        'confirm' => null,
    );
    $held = ws_mail_block_team_held($input['kind'], $value, array_merge((array) $own, (array) $team));

    if ($held && empty($input['force'])) {
        $question = ws_mail_block_team_question($value, $held);
        $decided = array_merge($decided, array('ok' => false, 'error' => $question['message'], 'status' => 409, 'confirm' => $question));
    }

    return $decided;
}

/**
 * The Site Log line of a block or of Allow again. Pure but for the words.
 *
 * @param bool   $added
 * @param string $kind     address | domain
 * @param string $value
 * @param string $box_name '' for every mailbox
 * @return string
 */
function ws_mail_block_log_line($added, $kind, $value, $box_name)
{
    $what = ($kind === 'domain') ? '@' . $value : $value;

    if ($box_name === '') {
        return $added
            ? lang(array('string' => 'the sender {var:1} was blocked for every mailbox', 'vars' => $what))
            : lang(array('string' => 'the sender {var:1} was allowed again for every mailbox', 'vars' => $what));
    }

    return $added
        ? lang(array('string' => 'the sender {var:1} was blocked in the mailbox {var:2}', 'vars' => array($what, $box_name)))
        : lang(array('string' => 'the sender {var:1} was allowed again in the mailbox {var:2}', 'vars' => array($what, $box_name)));
}

/**
 * Whether a person may block a mail's sender, and what would be stored:
 * the checks of ws_mail_block_add(), made on their own so the API's dry
 * run meets the same refusals. A mail outside the channels the person
 * reads is a 404.
 *
 * @param array $viewer
 * @param int   $item_id
 * @param array $input  kind, scope
 * @return array ok, error, status, decided (ws_mail_block_decide()), box, exists (the block's id when it is there already)
 */
function ws_mail_block_add_check($viewer, $item_id, $input)
{
    $refuse = function ($error, $status) {
        return array('ok' => false, 'error' => $error, 'status' => $status, 'decided' => null, 'box' => null, 'exists' => 0);
    };

    if (!ws_mail_blocks_ready()) {
        return $refuse(lang('The database has not been upgraded yet.'), 503);
    }

    $item = db_item("SELECT * FROM ws_mail_items WHERE id = '" . (int) $item_id . "'");
    $conversation = ($item && ((int) $item['conversation_id'] > 0))
        ? db_item("SELECT * FROM ws_mail_conversations WHERE id = '" . (int) $item['conversation_id'] . "'") : null;
    $channel = $conversation ? ws_channel((int) $conversation['channel_id']) : null;
    $box = $item ? ws_mail_box((int) $item['box_id']) : null;
    // Team accounts only: a guest of the channel blocks nothing.
    $reads = !empty($viewer['member']) && $channel && ws_can_read_channel($viewer, $channel);

    // The pane's words as before the check was split out; the API answers
    // a 404 either way.
    if (!$reads) {
        return $refuse($item ? lang('Only someone who may answer in this mailbox can block a sender.') : lang('This sender cannot be blocked.'), 404);
    }

    $decided = ws_mail_block_decide($item, $box, ws_mail_can_answer($viewer, $channel), !empty($viewer['settings']), ws_mail_block_input($input),
        ws_mail_box_addresses(), ws_mail_team_addresses());

    if (!$decided['ok']) {
        // A 409 keeps what was decided, so its question reaches the caller.
        return ($decided['status'] === 409)
            ? array('ok' => false, 'error' => $decided['error'], 'status' => 409, 'decided' => $decided, 'box' => $box, 'exists' => 0)
            : $refuse($decided['error'], (int) $decided['status']);
    }

    $exists = (int) db_value("SELECT id FROM ws_mail_blocks WHERE box_id = '" . $decided['box_id'] . "' AND " . ws_mail_block_value_sql($decided['kind'], array($decided['value'])));

    return array('ok' => true, 'error' => '', 'status' => 200, 'decided' => $decided, 'box' => $box, 'exists' => $exists);
}

/**
 * Block sender, from a mail of the E-mails screen's pane.
 *
 * @param array $viewer
 * @param int   $item_id
 * @param array $input  kind, scope
 * @param string $username for the Site Log line
 * @return array ok, error, text (what happened, for the screen), block_id,
 *               confirm (the question when a domain holds team addresses and
 *               the input carries no force; null otherwise)
 */
function ws_mail_block_add($viewer, $item_id, $input, $username)
{
    $checked = ws_mail_block_add_check($viewer, $item_id, $input);

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => $checked['error'], 'text' => '', 'block_id' => 0,
            'confirm' => ((int) $checked['status'] === 409) ? $checked['decided']['confirm'] : null);
    }

    $decided = $checked['decided'];
    $block_id = $checked['exists'];

    if ($block_id === 0) {
        $written = db_q("INSERT INTO ws_mail_blocks (box_id, kind, value, created_by, created_at) VALUES (?, ?, ?, ?, ?)",
            array($decided['box_id'], $decided['kind'], $decided['value'], (int) $viewer['id'], time()));
        $block_id = $written ? (int) mysqli_insert_id(db::$con) : 0;

        // The unique key refused it: a second person's same block a moment
        // earlier, read back, or a value whose first 191 characters another
        // block holds, which blocks nothing.
        if ($block_id <= 0) {
            $block_id = (int) db_value("SELECT id FROM ws_mail_blocks WHERE box_id = '" . $decided['box_id'] . "' AND " . ws_mail_block_value_sql($decided['kind'], array($decided['value'])));

            return ($block_id > 0)
                ? array('ok' => true, 'error' => '', 'text' => lang('The sender is blocked. Their next e-mails open no conversation and tell nobody.'), 'block_id' => $block_id)
                : array('ok' => false, 'error' => lang('This sender could not be blocked.'), 'text' => '', 'block_id' => 0);
        }

        log_activity(ws_mail_block_log_line(true, $decided['kind'], $decided['value'], ($decided['box_id'] > 0) ? (string) $checked['box']['name'] : ''), $username);
    }

    return array('ok' => true, 'error' => '', 'text' => lang('The sender is blocked. Their next e-mails open no conversation and tell nobody.'), 'block_id' => $block_id);
}

/**
 * The block list, newest first, each with its mailbox's name ('' for every
 * mailbox).
 *
 * @param string $after the condition of a page after a cursor (api_list_after_sql())
 * @param int    $limit
 * @return array[]
 */
function ws_mail_blocks_list($after = '', $limit = WS_MAIL_BLOCK_LIST_MAX)
{
    if (!ws_mail_blocks_ready()) {
        return array();
    }

    return (array) db_items("SELECT k.id, k.box_id, k.kind, k.value, k.created_at, COALESCE(b.name, '') AS box_name
        FROM ws_mail_blocks k LEFT JOIN ws_mail_boxes b ON b.id = k.box_id
        WHERE k.id > 0" . $after . "
        ORDER BY k.id DESC LIMIT " . (int) $limit);
}

/**
 * Allow again, from the Mailboxes card: the block is removed and logged.
 * The card itself is behind the Workspace settings right.
 *
 * @param array  $viewer
 * @param int    $block_id
 * @param string $username
 * @return array ok, error
 */
function ws_mail_block_allow($viewer, $block_id, $username)
{
    if (!ws_mail_blocks_ready()) {
        return array('ok' => false, 'error' => lang('The database has not been upgraded yet.'));
    }

    if (empty($viewer['settings'])) {
        return array('ok' => false, 'error' => lang('You do not have access to Workspace settings.'));
    }

    $block = db_item("SELECT k.*, COALESCE(b.name, '') AS box_name FROM ws_mail_blocks k LEFT JOIN ws_mail_boxes b ON b.id = k.box_id
        WHERE k.id = '" . (int) $block_id . "'");

    if (!$block) {
        return array('ok' => false, 'error' => lang('That block could not be found.'));
    }

    db("DELETE FROM ws_mail_blocks WHERE id = '" . (int) $block['id'] . "'");
    log_activity(ws_mail_block_log_line(false, (string) $block['kind'], (string) $block['value'], ((int) $block['box_id'] > 0) ? (string) $block['box_name'] : ''), $username);

    return array('ok' => true, 'error' => '');
}

/**
 * The block list on the Mailboxes card: each blocked address or domain, the
 * mailbox it holds for, and Allow again, a submit button of the card's form.
 * Pure but for the words.
 *
 * @param array[] $blocks ws_mail_blocks_list()
 * @param string  $form   the settings pane's form id
 * @return string HTML, '' without blocks
 */
function ws_mail_blocks_html($blocks, $form)
{
    if (!$blocks) {
        return '';
    }

    $rows = '';

    foreach ($blocks as $block) {
        $what = ((string) $block['kind'] === 'domain') ? '@' . (string) $block['value'] : (string) $block['value'];
        $where = ((int) $block['box_id'] === 0)
            ? lang('Every mailbox')
            : ((trim((string) $block['box_name']) !== '') ? (string) $block['box_name'] : lang('A mailbox that was deleted'));
        $kind = ((string) $block['kind'] === 'domain') ? lang('The whole domain') : lang('This address');

        $rows .= '<div class="pg-list-row"><span class="pg-icon-tile pg-tone-gray" aria-hidden="true"><span class="bi bi-slash-circle"></span></span>'
            . '<div class="pg-list-row-main"><div class="pg-list-row-head"><span class="pg-list-row-title">' . h($what) . '</span>'
            . '<span class="pg-list-row-time">' . h(pg_short_time_text((int) $block['created_at'], 'date')) . '</span></div>'
            . '<div class="pg-list-row-text">' . h($kind) . ' · ' . h($where) . '</div>'
            . (($form !== '') ? '<div class="pg-list-row-actions"><button type="submit" name="ws_mail_allow" value="' . (int) $block['id'] . '" form="' . h($form) . '" class="pg-button pg-button-quiet pg-button-sm">'
                . h(lang('Allow again')) . '</button></div>' : '')
            . '</div></div>';
    }

    return '<div class="ws-mail-blocks mt-7" id="pgset-ws-mail-blocks"><div class="pg-title-section">' . h(lang('Blocked senders')) . '</div>'
        . '<p class="pg-card-sub">' . h(lang('E-mail from these senders opens no conversation, tells nobody and is kept for 30 days.')) . '</p>'
        . '<div>' . $rows . '</div></div>';
}

/**
 * Block sender offered on a pane's mails: an incoming mail of an e-mail box
 * (no delivery failure) when the person may answer there; every box only
 * with the Workspace settings right.
 *
 * @param array $pane   ws_mail_pane()
 * @param array $viewer
 * @return array the pane, each item with block: null or address, domain, every
 */
function ws_mail_block_pane($pane, $viewer)
{
    $box = ws_mail_box((int) $pane['conversation']['box_id']);
    $may = ws_mail_blocks_ready() && !empty($viewer['member']) && !empty($pane['can_post']) && is_array($box) && !ws_mail_box_is_phone($box);

    foreach ($pane['items'] as $index => $item) {
        $address = ws_mail_block_value((string) $item['from_email'], 'address');
        $offer = $may && ((string) $item['direction'] === 'in') && !ws_mail_item_is_bounce($item) && ($address !== '');

        $pane['items'][$index]['block'] = $offer ? array(
            'address' => $address,
            'domain'  => ws_mail_block_value($address, 'domain'),
            'every'   => !empty($viewer['settings']),
        ) : null;
    }

    return $pane;
}

/**
 * Block sender under a mail of the pane: the button and its form, opened in
 * place. The form posts ws_mail_block through the screen's script
 * (workspace_mail.js). Pure but for the words.
 *
 * @param array $item ws_mail_block_pane() item
 * @return string HTML, '' when not offered
 */
function ws_mail_block_item_html($item)
{
    if (empty($item['block'])) {
        return '';
    }

    $id = (int) $item['id'];
    $block = $item['block'];
    $seg = function ($name, $choices, $label) {
        // On a phone the choices stack and each one wraps inside its button
        // (.ws-mail-block .pg-seg-item) rather than widening the pane.
        $html = '<span class="pg-seg flex-wrap max-w-100" role="group" aria-label="' . h($label) . '" data-ws-mail-block-choice="' . h($name) . '">';
        $first = true;

        foreach ($choices as $value => $text) {
            $html .= '<button type="button" class="pg-seg-item max-w-100 min-w-0" aria-pressed="' . ($first ? 'true' : 'false') . '" data-value="' . h($value) . '">' . h($text) . '</button>';
            $first = false;
        }

        return $html . '</span>';
    };
    $scopes = array('box' => lang('This mailbox'));

    if ($block['every']) {
        $scopes['all'] = lang('Every mailbox');
    }

    return '<button type="button" class="pg-button pg-button-ghost pg-button-sm ms-3" data-bs-toggle="collapse" data-bs-target="#ws-mail-block-' . $id . '"'
        . ' aria-expanded="false" aria-controls="ws-mail-block-' . $id . '"><i class="bi bi-slash-circle" aria-hidden="true"></i>' . h(lang('Block sender')) . '</button>'
        . '<div class="collapse" id="ws-mail-block-' . $id . '"><form class="ws-mail-block pg-card-inner mt-2 p-3" data-ws-mail-block="' . $id . '">'
        . '<div class="pg-field-label">' . h(lang('Block')) . '</div>'
        . $seg('kind', array('address' => $block['address'], 'domain' => lang(array('string' => 'Everyone at {var:1}', 'vars' => $block['domain']))), lang('Block'))
        . '<div class="pg-field-label mt-3">' . h(lang('Where')) . '</div>'
        . $seg('scope', $scopes, lang('Where'))
        . '<div class="pg-field-help">' . h(lang('Their e-mail opens no conversation, tells nobody and gets no automatic answer. It is kept for 30 days.')) . '</div>'
        . '<div class="d-flex gap-2 mt-3"><button type="submit" class="pg-button pg-button-fill pg-button-sm">' . h(lang('Block sender')) . '</button>'
        . '<button type="button" class="pg-button pg-button-ghost pg-button-sm" data-bs-toggle="collapse" data-bs-target="#ws-mail-block-' . $id . '">' . h(lang('Cancel')) . '</button></div>'
        . '</form></div>';
}

/**
 * The mailboxes whose blocked mail this person sees in the "Blocked" view
 * and may bring in: those they may answer in (ws_mail_can_answer() in the
 * box's own channel or room), as for blocking in one box. A guest has none.
 *
 * @param array $viewer
 * @return int[] box ids
 */
function ws_mail_blocked_box_ids($viewer)
{
    static $cache = array();

    $key = ws_person_key($viewer['id'] ?? 0);

    if (isset($cache[$key])) {
        return $cache[$key];
    }

    $out = array();

    if (ws_mail_blocks_ready() && !empty($viewer['member'])) {
        foreach ((array) db_items("SELECT * FROM ws_mail_boxes ORDER BY name, id") as $box) {
            $channel = ws_mail_box_is_phone($box) ? null : ws_channel((int) $box['channel_id']);

            if ($channel && ws_can_read_channel($viewer, $channel) && ws_mail_can_answer($viewer, $channel)) {
                $out[] = (int) $box['id'];
            }
        }
    }

    return $cache[$key] = $out;
}

/**
 * The blocked mails of the person's mailboxes, newest first, each with its
 * box's name, narrowed as the toolbar's Mailbox and search ask.
 *
 * @param array $viewer
 * @param int   $limit
 * @param array $filters ws_mail_list_filters(): box, q
 * @return array[]
 */
function ws_mail_blocked_items($viewer, $limit = 200, $filters = array())
{
    $box_ids = ws_mail_blocked_box_ids($viewer);

    if ((int) ($filters['box'] ?? 0) > 0) {
        $box_ids = array_intersect($box_ids, array((int) $filters['box']));
    }

    if (!$box_ids) {
        return array();
    }

    // Only the head of a blocked mail is kept, so the search reads that.
    $search = ws_search_like_sql((string) ($filters['q'] ?? ''), array('i.from_name', 'i.from_email', 'i.subject'),
        function_exists('pg_list_search_connection_charset') ? pg_list_search_connection_charset() : '');

    return (array) db_items("SELECT i.id, i.box_id, i.from_email, i.from_name, i.subject, i.created_at, i.raw_path, b.name AS box_name
        FROM ws_mail_items i INNER JOIN ws_mail_boxes b ON b.id = i.box_id
        WHERE i.box_id IN (" . implode(',', array_map('intval', $box_ids)) . ") AND i.blocked_at > 0" . (($search !== '') ? ' AND ' . $search : '') . "
        ORDER BY i.id DESC
        LIMIT " . max(1, (int) $limit));
}

/**
 * The "Blocked" view's rows: sender, subject, mailbox and time, and "Not
 * blocked", which the screen's script posts (workspace_mail.js). Pure but
 * for the words.
 *
 * @param array[] $items ws_mail_blocked_items()
 * @param int     $now
 * @param bool    $searched the toolbar's search narrows them
 * @return string HTML
 */
function ws_mail_blocked_html($items, $now, $searched = false)
{
    $note = '<p class="pg-field-help px-3 my-3">' . h(lang(array('string' => 'Blocked e-mails are kept for {var:1} days, then deleted. "Move to the inbox" brings one in as a conversation; the sender stays blocked.', 'vars' => WS_MAIL_BLOCK_DAYS))) . '</p>';

    if (!$items) {
        return $note . '<p class="fg-secondary my-5 px-3">' . h($searched ? lang('Nothing matched your search. Try fewer or different words.') : lang('No blocked e-mail.')) . '</p>';
    }

    $html = '';

    foreach ($items as $item) {
        $who = (trim((string) $item['from_name']) !== '') ? (string) $item['from_name'] : (string) $item['from_email'];
        $subject = (trim((string) $item['subject']) !== '') ? (string) $item['subject'] : lang('(no subject)');

        $html .= '<div class="ws-mail-row" data-ws-mail-blocked="' . (int) $item['id'] . '">'
            . '<span class="ws-mail-row-head"><span class="ws-mail-who">' . h($who) . '</span>'
            . '<span class="ws-mail-time">' . h(ws_time_label((int) $item['created_at'])) . '</span></span>'
            . '<span class="ws-mail-subject">' . h($subject) . '</span>'
            . '<span class="ws-mail-row-meta">'
            . (($who !== (string) $item['from_email']) ? '<span>' . h((string) $item['from_email']) . '</span>' : '')
            . '<span>' . h((string) $item['box_name']) . '</span>'
            // Without its original a mail cannot be brought in (ws_mail_unblock_decide()).
            . (ws_mail_unblock_decide(array_merge($item, array('blocked_at' => 1)), array((int) $item['box_id']))['ok']
                ? '<button type="button" class="pg-button pg-button-quiet pg-button-sm ms-auto" data-ws-mail-unblock="' . (int) $item['id'] . '">'
                    . '<i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>' . h(lang('Move to the inbox')) . '</button>'
                : '')
            . '</span></div>';
    }

    return $note . '<div class="ws-mail-rows">' . $html . '</div>';
}

/**
 * Whether this person may bring a blocked mail in: it is still blocked, its
 * box is one of theirs (ws_mail_blocked_box_ids()) and its original is kept
 * under the mail folder. Pure but for the words.
 *
 * @param array|null $item    ws_mail_items row
 * @param int[]      $box_ids ws_mail_blocked_box_ids()
 * @return array ok, error
 */
function ws_mail_unblock_decide($item, $box_ids)
{
    if (!is_array($item) || ((int) ($item['blocked_at'] ?? 0) === 0)) {
        return array('ok' => false, 'error' => lang('This e-mail is no longer blocked.'));
    }

    if (!in_array((int) $item['box_id'], array_map('intval', (array) $box_ids), true)) {
        return array('ok' => false, 'error' => lang('Only someone who may answer in this mailbox can bring this e-mail in.'));
    }

    $path = (string) ($item['raw_path'] ?? '');

    if ((strpos($path, 'mail/') !== 0) || (strpos($path, '..') !== false)) {
        return array('ok' => false, 'error' => lang('The original of this e-mail is no longer kept, so it cannot be brought in.'));
    }

    return array('ok' => true, 'error' => '');
}

/**
 * The Site Log line of "Move to the inbox". Pure but for the words.
 *
 * @param string $from
 * @param string $box_name
 * @return string
 */
function ws_mail_unblock_log_line($from, $box_name)
{
    return lang(array('string' => 'a blocked e-mail from {var:1} was brought into {var:2}', 'vars' => array((string) $from, (string) $box_name)));
}

/**
 * "Move to the inbox": the kept row is deleted, then the mail's .eml goes through
 * ws_mail_ingest() past the block check, so it becomes a conversation as if
 * it had just come (card, notices, flows; never the automatic answer of a
 * mail older than the box's rules allow, which the ingest decides). The
 * sender stays on the block list. When the ingest takes nothing, the row
 * is put back as it was.
 *
 * @param array  $viewer
 * @param int    $item_id
 * @param string $username for the Site Log line
 * @return array ok, error, conversation_id
 */
function ws_mail_unblock($viewer, $item_id, $username)
{
    $refuse = function ($error) {
        return array('ok' => false, 'error' => $error, 'conversation_id' => 0);
    };

    if (!ws_mail_blocks_ready()) {
        return $refuse(lang('The database has not been upgraded yet.'));
    }

    $item = db_item("SELECT * FROM ws_mail_items WHERE id = '" . (int) $item_id . "'");
    $decided = ws_mail_unblock_decide($item ?: null, ws_mail_blocked_box_ids($viewer));

    if (!$decided['ok']) {
        return $refuse($decided['error']);
    }

    $box = ws_mail_box((int) $item['box_id']);
    $file = PG_FUNCTIONS_DIR . '/data/' . (string) $item['raw_path'];
    $raw = (is_array($box) && is_file($file)) ? @file_get_contents($file) : false;

    if (!is_string($raw) || ($raw === '')) {
        return $refuse(lang('The original of this e-mail is no longer kept, so it cannot be brought in.'));
    }

    // The row goes first: the ingest refuses a mail already kept in the box.
    db_q("DELETE FROM ws_mail_items WHERE id = ? AND blocked_at > 0", array((int) $item['id']));

    if (mysqli_affected_rows(db::$con) < 1) {
        return $refuse(lang('This e-mail is no longer blocked.'));
    }

    $result = ws_mail_ingest($raw, $box, array('past_block' => true));

    if ($result['status'] !== 'stored') {
        $columns = array_keys($item);

        db_q("INSERT INTO ws_mail_items (`" . implode('`, `', $columns) . "`) VALUES (" . implode(', ', array_fill(0, count($columns), '?')) . ")",
            array_values($item));

        return $refuse(lang('This e-mail could not be brought in. It stays blocked.'));
    }

    // A mail of the same month is written to the same .eml; an older one's
    // original is removed.
    $kept = (string) db_value("SELECT raw_path FROM ws_mail_items WHERE id = '" . (int) $result['item_id'] . "'");

    if ($kept !== (string) $item['raw_path']) {
        @unlink($file);
    }

    log_activity(ws_mail_unblock_log_line((string) $item['from_email'], (string) $box['name']), $username);

    return array('ok' => true, 'error' => '', 'conversation_id' => (int) $result['conversation_id']);
}
