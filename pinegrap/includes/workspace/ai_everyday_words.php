<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the everyday words a request to Pinegrap AI is read by, where
 * more than one list needs them: the words of an e-mail conversation, the
 * longer words a stem is not to be found in, and the reading tools that find
 * the record of a kind of change. The groups of tools stand in
 * ws_ai_tool_groups(), the names of the kinds in ws_ai_change_kinds_words().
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
 * The words that call for the tools that read e-mail conversations. A flow's
 * job takes only those that name the mailbox or a conversation: "e-mail" in
 * its instruction is mostly a customer's address. Pure.
 *
 * @param bool $job a flow's job
 * @return string[]
 */
function ws_ai_mail_words($job = false)
{
    $words = array('gelen kutu', 'inbox', 'posta kutu', 'mailbox', 'e-postalar', 'e-mails', 'emails', 'yazışma', 'yazişma', 'yazisma', 'yazıştı', 'yaziştı', 'yazisti', 'mesajlaşma', 'mesajlasma', 'correspond', 'conversation with');

    return $job ? $words : array_merge($words, array('posta', 'mail'));
}

/**
 * The longer words that begin with a stem of the word lists and are another
 * word: "gönderim" (sending) is no "gönderi" (a submission), "yazışma"
 * (correspondence) no "yazı" (an article). Pure.
 *
 * @param string $stem small letters
 * @return string[] beginnings of words
 */
function ws_ai_other_words($stem)
{
    $written = array('yazış', 'yaziş', 'yazism', 'yazist', 'yazıcı', 'yazici');
    $sent = array('gönderim', 'gönderir', 'gönderip', 'gönderince', 'gönderiyor', 'gönderild', 'gönderilen', 'gönderilm', 'gönderilec');
    $others = array(
        'gönderi' => $sent,
        'gonderi' => str_replace('ö', 'o', $sent),
        'yazı'    => $written,
        'yazi'    => $written,
        'yaz'     => $written,
        'post'    => array('posta', 'poster'),
        'form'    => array('format', 'formül', 'formul'),
    );

    return $others[(string) $stem] ?? array();
}

/**
 * Is a stem in a text, in small letters, but for the words that are another
 * one. Pure.
 *
 * @param string $text
 * @param string $stem
 * @return bool
 */
function ws_ai_words_hold($text, $stem)
{
    $others = ws_ai_other_words($stem);

    return mb_strpos($others ? preg_replace('/(?<!\p{L})(?:' . implode('|', $others) . ')\p{L}*/u', ' ', $text) : $text, $stem) !== false;
}

/**
 * The groups of ws_ai_tool_groups() that find the records of the kinds a
 * request starts with, for the kinds search_records does not find or whose
 * list it does not give. Pure.
 *
 * @param string[] $kinds
 * @return string[]
 */
function ws_ai_change_kinds_reading($kinds)
{
    $reads = array(
        'mail'   => array('mail_state', 'mail_reply'),
        // The addresses not found are a report.
        'report' => array('redirect'),
        'site'   => array('redirect', 'short_link', 'menu_item', 'comment', 'folder', 'offer', 'gift_card', 'commission', 'cart_quote', 'subscription', 'return', 'product_attribute', 'shipping_method',
            'shipping_zone', 'tax_zone', 'country', 'currency', 'exchange_rates', 'arrival_date', 'ship_date_adjustment', 'verified_address', 'referral_source'),
        'module' => array('erp_account', 'erp_quote', 'erp_invoice', 'erp_make', 'calendar', 'calendar_day', 'calendar_event', 'event_location', 'booking', 'booking_room', 'booking_needs', 'campaign',
            'glossary_term', 'translation', 'record_translation', 'translation_update', 'plan_item', 'task_time', 'task_repeat', 'task_restore', 'board_column', 'board_statuses', 'board_field'),
        'runs'   => array('approval', 'flow_state'),
    );

    return array_keys(array_filter($reads, function ($of) use ($kinds) {
        return (bool) array_intersect($of, (array) $kinds);
    }));
}

/**
 * The tool that finds a record of a kind of change which has no tag and
 * search_records does not read, as the model is told it. Each notes the ids
 * it gives (ws_ai_seen_record()), so propose_change takes them. Pure.
 *
 * @return string[] kind => tool
 */
function ws_ai_kind_finders()
{
    $message = 'read_channel, search_messages or read_module decisions';
    $parts = 'read_module task_parts';
    $board = 'read_module board_parts';

    return array(
        'redirect'       => 'read_report not_found (search: a part of the address)',
        'erp_make'       => 'read_module makes',
        'plan_item'      => 'read_module plan_items',
        'flow_state'     => 'read_flow',
        'keeper_rhythm'  => 'propose_change type keeper_rhythm without an id',
        'mail_state'     => 'list_mail',
        'own_plan'       => 'read_my_plans',
        'message_mark'   => $message,
        'message_task'   => $message,
        'approval'       => $message,
        'message_file'   => 'read_file',
        'task_note_edit' => $parts,
        'task_time'      => $parts,
        'task_restore'   => 'read_module task_bin',
        'board_column'   => $board,
        'board_field'    => $board,
        'board_statuses' => $board,
        'note_keep'      => 'read_record type note',
        'note_group'     => 'read_record type note',
        'group_members'  => 'search_records type contact_group',
    );
}

/**
 * The tool that finds a record of a kind for this person: the kind's own
 * (ws_ai_kind_finders()), else search_records under the kind's tag. Nothing
 * for a kind they may not change, so a refusal hints at no such record.
 *
 * @param string     $type
 * @param array|null $asker ws_ai_viewer()
 * @return string '' when none is told
 */
function ws_ai_kind_found_with($type, $asker)
{
    $types = ws_change_types();

    if (!$asker || !isset($types[$type]) || !ws_change_allowed($asker, $type)) {
        return '';
    }

    $tag = (string) $types[$type]['tag'];

    return ws_ai_kind_finders()[$type] ?? ((($tag !== '') && ($tag !== $type)) ? 'search_records type ' . $tag : '');
}

/**
 * The sentence a refusal ends with: where a record of the kind is found.
 *
 * @param string     $type
 * @param array|null $asker ws_ai_viewer()
 * @return string with a space in front, '' when nothing is told
 */
function ws_ai_kind_way_out($type, $asker)
{
    $with = ws_ai_kind_found_with($type, $asker);

    return ($with !== '') ? ' Find one with ' . $with . '.' : '';
}

/**
 * What a tool that reads records answers for a kind it does not read.
 *
 * @param string     $type
 * @param array|null $asker ws_ai_viewer()
 * @return string
 */
function ws_ai_kind_not_read($type, $asker)
{
    return 'Records of that kind cannot be read here.' . ws_ai_kind_way_out($type, $asker);
}

/**
 * What a proposal answers for an id the conversation never read.
 *
 * @param string     $type
 * @param array|null $asker ws_ai_viewer()
 * @return string
 */
function ws_ai_kind_guessed($type, $asker)
{
    if (!isset(ws_ai_kind_finders()[$type])) {
        return 'Do not guess ids. Call search_records first (for a product: type "product" and a word from its name), then call propose_change again with the id it gives.';
    }

    $with = ws_ai_kind_found_with($type, $asker);

    return ($with === '') ? 'Do not guess ids. ' . ws_ai_kind_not_read($type, $asker)
        : 'Do not guess ids. Call ' . $with . ' first, then call propose_change again with the id it gives.';
}

/**
 * What every proposing tool says of its reason, the line a card shows above
 * Apply. Pure.
 *
 * @return string
 */
function ws_ai_reason_told()
{
    return 'Why, in one line in the language of the request, for the person who presses Apply: no inner id (c43), no minor units.';
}
