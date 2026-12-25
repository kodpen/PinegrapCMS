<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what an assistant does in the channel a request was asked in:
 * pin a message or take the pin off, leave an emoji, post a message of its
 * own, change or delete one of its own messages, write the channel's
 * summary or topic. Each only when the asking message asks for it in so
 * many words and the person who asked may do it there; the work goes
 * through the channel's own functions, so the line the channel writes is
 * theirs. Pinegrap AI reaches it as tools (ws_ai_channel_tools()), Claude
 * as one route of its key (POST /workspace/claude/requests/{id}/channel),
 * both through ws_ai_channel_act().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_channel_cards.php');

/**
 * The tools Pinegrap AI is given here, by the action each does. Pure.
 *
 * @return string[] tool name => action
 */
function ws_ai_channel_tool_actions()
{
    return array(
        'pin_message'         => 'pin',
        'unpin_message'       => 'unpin',
        'react_message'       => 'react',
        'post_message'        => 'post',
        'edit_message'        => 'edit',
        'delete_message'      => 'delete',
        'set_channel_summary' => 'summary',
        'set_channel_topic'   => 'topic',
    );
}

/**
 * The names of those tools. Pure.
 *
 * @return string[]
 */
function ws_ai_channel_tool_names()
{
    return array_keys(ws_ai_channel_tool_actions());
}

/**
 * The word stems that ask for each action, Turkish and English, lower
 * case, matched at the start of a word of the asking message. Pure.
 *
 * @return array action => string[]
 */
function ws_ai_channel_stems()
{
    $pin = array('sabitle', 'iğnele', 'pin', 'unpin');

    return array(
        'pin'     => $pin,
        'unpin'   => array_merge($pin, array('sabitlemey', 'sabitlenmiş', 'sabitlenen')),
        'react'   => array('tepki', 'emoji', 'react', 'beğen', 'like', 'işaret bırak'),
        'post'    => array('yaz', 'gönder', 'paylaş', 'duyur', 'ilan et', 'post', 'send', 'share', 'announce', 'write'),
        'edit'    => array('düzelt', 'değiştir', 'güncelle', 'düzenle', 'edit', 'change', 'fix', 'update', 'correct'),
        'delete'  => array('sil', 'kaldır', 'delete', 'remove'),
        'summary' => array('özet', 'ozet', 'summary', 'summari'),
        'topic'   => array('konusu', 'konusun', 'kanal konu', 'topic'),
    );
}

/**
 * The short English stems that ask only as a word of their own or with an
 * English ending (ws_ai_channel_word_end()): as a bare stem "pin" would
 * match "Pinegrap", "like" "likely", "post" the Turkish "posta" and "edit"
 * "editor". Pure.
 *
 * @return string[]
 */
function ws_ai_channel_whole_words()
{
    return array('pin', 'unpin', 'like', 'post', 'send', 'edit', 'fix');
}

/**
 * The pattern of the English endings such a stem may take, before the end
 * of the word: pins, pinned, pinning, liked, posting, fixes. Pure.
 *
 * @return string
 */
function ws_ai_channel_word_end()
{
    return '(?:s|es|d|ed|ned|ing|ning)?(?![\p{L}\p{N}])';
}

/**
 * Does the asking message ask for this action: one of its stems at the
 * start of a word (a short English one as the whole word)? The model may
 * not do it on its own initiative. Pure.
 *
 * @param string $words  the asking message
 * @param string $action a value of ws_ai_channel_tool_actions()
 * @return bool
 */
function ws_ai_channel_asked($words, $action)
{
    $stems = ws_ai_channel_stems();

    if (!isset($stems[$action])) {
        return false;
    }

    $text = mb_strtolower(str_replace('İ', 'i', (string) $words), 'UTF-8');

    $whole = ws_ai_channel_whole_words();

    foreach ($stems[$action] as $stem) {
        $end = in_array($stem, $whole, true) ? ws_ai_channel_word_end() : '';

        if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($stem, '/') . $end . '/u', $text)) {
            return true;
        }
    }

    return false;
}

/**
 * Why an action may not be done, from what was found: '' when it may.
 * Pure: ws_ai_channel_act() reads the facts.
 *
 * Facts: asked (the asking message asks for it), channel (the request has
 * a channel), talk (it is a talk with an assistant), archived, thread (a
 * discussion), may_post, may_manage (the asker's rights there), writer
 * (someone the assistant writes through), message (null when the action
 * names none; else found: in this channel, not deleted, not of an earlier
 * version; kind; own: written by this assistant; pinned: the message
 * pinned now), text (the words sent).
 *
 * @param string $action
 * @param array  $facts
 * @return string '' | not_asked | no_channel | talk | archived | thread | cannot_post | cannot_manage | no_writer | not_found | not_pinnable | not_pinned | not_own | empty | command
 */
function ws_ai_channel_rule($action, $facts)
{
    $facts += array('asked' => false, 'channel' => false, 'talk' => false, 'archived' => false, 'thread' => false, 'may_post' => false, 'may_manage' => false, 'writer' => false, 'message' => null, 'text' => '');

    if (!in_array($action, ws_ai_channel_tool_actions(), true) || !$facts['asked']) {
        return 'not_asked';
    }

    if (!$facts['channel']) {
        return 'no_channel';
    }

    if ($facts['talk']) {
        return 'talk';
    }

    if ($facts['archived']) {
        return 'archived';
    }

    if (in_array($action, array('pin', 'unpin', 'topic'), true) && $facts['thread']) {
        return 'thread';
    }

    if (!$facts['may_post']) {
        return 'cannot_post';
    }

    if (($action === 'topic') && !$facts['may_manage']) {
        return 'cannot_manage';
    }

    if (in_array($action, array('react', 'post', 'edit', 'delete'), true) && !$facts['writer']) {
        return 'no_writer';
    }

    if (in_array($action, array('pin', 'react', 'edit', 'delete'), true)) {
        $message = is_array($facts['message']) ? $facts['message'] + array('found' => false, 'kind' => '', 'own' => false) : array('found' => false, 'kind' => '', 'own' => false);

        if (!$message['found']) {
            return 'not_found';
        }

        if (($action === 'pin') && !in_array($message['kind'], array('message', 'note', 'decision', 'task'), true)) {
            return 'not_pinnable';
        }

        if (in_array($action, array('edit', 'delete'), true) && !$message['own']) {
            return 'not_own';
        }
    }

    // An unpin naming a message takes only that one off: another one
    // pinned stays, and "done" would say it was gone.
    if (($action === 'unpin') && ($facts['message'] !== null)) {
        $message = is_array($facts['message']) ? $facts['message'] + array('found' => false, 'pinned' => false) : array('found' => false, 'pinned' => false);

        if (!$message['found'] || !$message['pinned']) {
            return 'not_pinned';
        }
    }

    $text = trim((string) $facts['text']);

    if (in_array($action, array('post', 'edit'), true)) {
        if ($text === '') {
            return 'empty';
        }

        // A command would run as the assistant's own.
        if ($text[0] === '/') {
            return 'command';
        }
    }

    return '';
}

/**
 * The sentence a refusal says, for the model or Claude to tell the person.
 *
 * @param string $code a value of ws_ai_channel_rule()
 * @return string
 */
function ws_ai_channel_refusal_text($code)
{
    $texts = array(
        'not_asked'     => 'The asking message does not ask for this. Do it only when the person asks in so many words.',
        'no_channel'    => 'This request was not asked in a channel.',
        'talk'          => 'A talk with an assistant has no pins, summary or topic, and its messages are the talk\'s own.',
        'archived'      => 'The channel is archived.',
        'thread'        => 'A discussion has no pinned message and no topic of its own.',
        'cannot_post'   => 'The person who asked cannot post in this channel.',
        'cannot_manage' => 'Only the owner of the channel can change it.',
        'no_writer'     => 'The assistant cannot write in this channel.',
        'not_found'     => 'That message could not be found in this channel.',
        'not_pinnable'  => 'Only a message, a note, a decision or a task card can be pinned.',
        'not_pinned'    => 'That message is not the one pinned to the top of this channel.',
        'not_own'       => 'Only the assistant\'s own messages can be changed or deleted.',
        'empty'         => 'The message is empty.',
        'command'       => 'A command cannot be posted this way.',
    );

    return lang(isset($texts[$code]) ? $texts[$code] : 'Invalid request.');
}

/**
 * A topic as an assistant sets it: the one line under the channel's name,
 * so line breaks and runs of spaces become one space, at most 255
 * characters as the channel keeps it. Pure.
 *
 * @param string $text
 * @return string
 */
function ws_ai_channel_topic_text($text)
{
    return mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $text)), 0, 255, 'UTF-8');
}

/**
 * The words of the message a request was asked with, '' for none.
 *
 * @param array $row ws_ai_requests row
 * @return string
 */
function ws_ai_channel_request_words($row)
{
    $message = ((int) ($row['message_id'] ?? 0) > 0) ? ws_message((int) $row['message_id']) : null;

    return ($message && ((int) $message['deleted_at'] === 0)) ? (string) $message['body'] : '';
}

/**
 * The channel a request may act in: the one it was asked in, never a
 * task's or a note's.
 *
 * @param array $row ws_ai_requests row
 * @return array|null
 */
function ws_ai_channel_of_request($row)
{
    if (((int) ($row['note_id'] ?? 0) > 0) || ((int) ($row['task_id'] ?? 0) > 0) || ((int) ($row['assist_job_id'] ?? 0) > 0) || ((int) ($row['channel_id'] ?? 0) <= 0)) {
        return null;
    }

    $channel = ws_channel((int) $row['channel_id']);

    return is_array($channel) ? $channel : null;
}

/**
 * Does one action in the request's channel for the person who asked, as
 * an assistant: checked by ws_ai_channel_rule(), then done through the
 * channel's own function. Asking for what already is (the message pinned
 * already, the emoji already there) changes nothing.
 *
 * @param array  $row    ws_ai_requests row of an open request
 * @param array  $asker  ws_ai_viewer() of the person who asked
 * @param string $action a value of ws_ai_channel_tool_actions()
 * @param array  $args   message_id, text, emoji, on
 * @param array  $who    app (ws_claude_app() row), owner (ws_ai_viewer() of its owner or null), name (Pinegrap AI or Claude)
 * @param bool   $check  only check, write nothing (a dry run)
 * @return array ok, error, code (the refusal's), and once done message_id and notice (ws_message_writer_notice(): applications its words mention that were not told)
 */
function ws_ai_channel_act($row, $asker, $action, $args, $who, $check = false)
{
    $args = (array) $args;
    $channel = ws_ai_channel_of_request($row);
    $writer = ($channel && !empty($who['app'])) ? ws_assistant_writer($who['owner'] ?? null, $asker, $channel) : null;
    $app_id = !empty($who['app']) ? (int) $who['app']['id'] : 0;
    $message_id = (int) ($args['message_id'] ?? 0);
    $message = null;

    if ($channel && ($message_id > 0)) {
        $found = ws_message($message_id);

        // A file of a group stands for its group, as the menu's pin does:
        // its head is what is pinned.
        if ($found && in_array($action, array('pin', 'unpin'), true) && function_exists('ws_file_group_is_member') && ws_file_group_is_member($found)) {
            $found = ws_message(ws_file_group_target_id($found));
        }

        $message = array(
            'found' => $found && ((int) $found['channel_id'] === (int) $channel['id']) && ((int) $found['deleted_at'] === 0)
                && !(function_exists('ws_message_in_past') && ws_message_in_past($found)),
            'kind'  => $found ? (string) $found['kind'] : '',
            'own'   => $found && ($app_id > 0) && ws_message_is_own($found, 0, $app_id),
            'pinned' => $found && ((int) ($channel['pinned_message_id'] ?? 0) === (int) $found['id']),
            'row'   => $found,
        );
    }

    $code = ws_ai_channel_rule($action, array(
        'asked'      => ws_ai_channel_asked(ws_ai_channel_request_words($row), $action),
        'channel'    => (bool) $channel,
        'talk'       => $channel && ws_channel_is_assistant_talk($channel),
        'archived'   => $channel && ((int) $channel['archived_at'] > 0),
        'thread'     => $channel && ((string) $channel['kind'] === 'thread'),
        'may_post'   => $channel && $asker && ws_can_post_channel($asker, $channel),
        'may_manage' => $channel && $asker && ws_can_manage_channel($asker, $channel),
        'writer'     => (bool) $writer,
        'message'    => $message,
        'text'       => (string) ($args['text'] ?? ''),
    ));

    if ($code !== '') {
        return array('ok' => false, 'error' => ws_ai_channel_refusal_text($code), 'code' => $code);
    }

    if ($check) {
        return array('ok' => true, 'error' => '', 'code' => '');
    }

    $text = trim((string) ($args['text'] ?? ''));
    $name = (string) ($who['name'] ?? '');

    switch ($action) {
        case 'pin':
            $done = ws_channel_pin_message($asker, $channel, (int) $message['row']['id'], 0, $name);
            break;

        case 'unpin':
            $done = ws_channel_pin_message($asker, $channel, 0, $message_id, $name);
            break;

        case 'react':
            $done = ws_reaction_set($writer, $message['row'], (string) ($args['emoji'] ?? ''), $app_id, !isset($args['on']) || !empty($args['on']));
            break;

        case 'post':
            $done = ws_message_send($writer, $channel, $text, array('app_id' => $app_id));
            break;

        case 'edit':
            $done = ws_message_edit($writer, $message['row'], $text, $app_id);
            break;

        case 'delete':
            $done = ws_message_delete($writer, $message['row'], $app_id);
            break;

        case 'summary':
            $done = ws_channel_set_summary($asker, $channel, $text);
            break;

        default:
            $done = ws_channel_update($asker, $channel, array('topic' => ws_ai_channel_topic_text($text)));
    }

    if (empty($done['ok'])) {
        return array('ok' => false, 'error' => (string) ($done['error'] ?? lang('Invalid request.')), 'code' => 'refused');
    }

    $row_id = ($message && is_array($message['row'])) ? (int) $message['row']['id'] : 0;

    return array('ok' => true, 'error' => '', 'code' => '', 'message_id' => (int) ($done['message_id'] ?? $row_id),
        'notice' => ws_message_writer_notice($done['apps_unread'] ?? array(), array(), $done['apps_untold'] ?? array()));
}

/**
 * Pinegrap AI as ws_ai_channel_act() takes it.
 *
 * @return array app, owner, name
 */
function ws_ai_channel_pinegrap()
{
    return array('app' => ws_ai_app(), 'owner' => ws_ai_owner(), 'name' => 'Pinegrap AI');
}

/**
 * The tools a request is given here: each only when its asking message
 * asks for that action and the request was asked in a channel, never a
 * talk, a task, a note or a flow's job; the rule is asked again when the
 * tool is called. The tools that make a picture, a video or a document
 * (ws_ai_made_tools()) need no such word.
 *
 * @param array    $row  ws_ai_requests row
 * @param callable $tool ws_ai_tools()'s maker of a tool
 * @return array[]
 */
function ws_ai_channel_tools($row, $tool)
{
    $channel = ws_ai_channel_of_request($row);

    if (!$channel || ws_channel_is_assistant_talk($channel) || ((int) ($row['mcp_server_id'] ?? 0) > 0)) {
        return array();
    }

    $words = ws_ai_channel_request_words($row);
    $id = array('type' => 'integer', 'description' => 'The message\'s id, as read_channel gives it.');
    $only = ' Only when the asking message asks for it in so many words, never on your own.';
    $defs = array(
        'pin_message'         => array('Pin a message, a note, a decision or a task card to the top of this channel, in place of the one pinned there. The channel says that you pinned it, asked by the person.' . $only, array('message_id' => $id), array('message_id')),
        'unpin_message'       => array('Take the pinned message off the top of this channel.' . $only, array('message_id' => array('type' => 'integer', 'description' => 'The pinned message\'s id; 0 for whichever is pinned.')), array()),
        'react_message'       => array('Leave an emoji on a message of this channel, or take yours back.' . $only, array('message_id' => $id, 'emoji' => array('type' => 'string'), 'on' => array('type' => 'boolean', 'description' => 'false takes it back.')), array('message_id', 'emoji')),
        'post_message'        => array('Post a message of its own in this channel, beside your answer: an announcement the person asks you to post. Your answer still goes under the request.' . $only, array('text' => array('type' => 'string', 'description' => 'Markdown and tags such as <@user:12>; no command.')), array('text')),
        'edit_message'        => array('Change the text of one of your own messages in this channel.' . $only, array('message_id' => $id, 'text' => array('type' => 'string')), array('message_id', 'text')),
        'delete_message'      => array('Delete one of your own messages in this channel.' . $only, array('message_id' => $id), array('message_id')),
        'set_channel_summary' => array('Replace the summary of this channel\'s Summary tab (the plan, the people to call, the rules): send it whole; read it first with read_channel. Empty clears it.' . $only, array('text' => array('type' => 'string')), array('text')),
        'set_channel_topic'   => array('Set this channel\'s topic, the line under its name; only the channel\'s owner may have it set. Empty clears it.' . $only, array('text' => array('type' => 'string', 'description' => 'At most 255 characters.')), array('text')),
    );
    $tools = array();

    foreach (ws_ai_channel_tool_actions() as $name => $action) {
        if (ws_ai_channel_asked($words, $action)) {
            $tools[] = $tool($name, $defs[$name][0], $defs[$name][1], $defs[$name][2]);
        }
    }

    return array_merge($tools, ws_ai_made_tools($tool));
}

/**
 * Runs one of those tools for Pinegrap AI.
 *
 * @param array  $row
 * @param array  $asker
 * @param string $name a value of ws_ai_channel_tool_names()
 * @param array  $args
 * @return array done, or error
 */
function ws_ai_channel_tool_run($row, $asker, $name, $args)
{
    $actions = ws_ai_channel_tool_actions();
    $done = ws_ai_channel_act($row, $asker, $actions[$name], (array) $args, ws_ai_channel_pinegrap());

    if (!$done['ok']) {
        return array('error' => $done['error']);
    }

    return array('done' => true, 'message_id' => $done['message_id']) + (($done['notice'] !== '') ? array('notice' => $done['notice']) : array());
}
