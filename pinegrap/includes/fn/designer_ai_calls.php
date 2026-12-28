<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The calls of the Page Design Studio's Assistant tab (pg_design_ai_panel(),
 * includes/designer_ai.php) and whose requests they work on. A request is
 * read by the person who asked. A proposal left in a channel is a change
 * waiting on its page: every designer may see and apply it, and the words of
 * the request behind it go to who reads the channel. Every call is listed
 * here with the ids it takes, and goes through pg_design_ai_call_open()
 * before anything is done; a call that is not listed is not run.
 *
 * The functions take the person as id and role; an application adds its own
 * id as app_id beside its owner's.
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
 * The tab's calls, each with the fields that name a request, a proposal or
 * a picture of one, and who may use it:
 *
 *   own         the request of the person who calls
 *   own_or_none the same, where 0 names none
 *   words       their own, or one asked in a channel they read, with a
 *               proposal left there: the call answers the request's words
 *   changes     their own, or one with a proposal left in a channel: the
 *               call answers its proposals (pg_design_ai_change_for())
 *   proposal    one such proposal
 *   picture     the picture file of such a proposal
 *   left_out    asked by the call itself, which answers without the
 *               request where it is not open (pg_design_ai_linked_request())
 *
 * @return array call => field => who
 */
function pg_design_ai_call_ids()
{
    return array(
        'ai_tab_open'         => array(),
        'ai_state'            => array('proposal_id' => 'left_out'),
        'ai_give'             => array(),
        'ai_ask'              => array('continues' => 'own_or_none', 'mends' => 'own_or_none'),
        'ai_attach_folder'    => array(),
        'ai_attach_check'     => array(),
        'ai_picture_take'     => array('file_id' => 'picture'),
        'ai_screen'           => array(),
        'ai_status'           => array('request_id' => 'words'),
        'ai_short'            => array(),
        'ai_console_result'   => array('request_id' => 'own'),
        'ai_look_check'       => array('request_id' => 'own'),
        'ai_cancel'           => array('request_id' => 'own'),
        'ai_compress'         => array('request_id' => 'own_or_none'),
        'ai_earlier'          => array(),
        'ai_new_conversation' => array(),
        'ai_apply'            => array('proposal_id' => 'proposal'),
        'ai_apply_page'       => array('proposal_id' => 'proposal'),
        'ai_preview'          => array('proposal_id' => 'proposal'),
        'ai_preview_page'     => array('proposal_id' => 'proposal'),
        'ai_check_tree'       => array('proposal_id' => 'proposal'),
        'ai_check_save'       => array('proposal_id' => 'proposal'),
        'ai_dismiss'          => array('proposal_id' => 'proposal'),
        'ai_set'              => array('request_id' => 'changes'),
        'ai_set_apply'        => array('request_id' => 'changes'),
        'ai_set_revert'       => array('request_id' => 'changes'),
    );
}

/**
 * Whether a call may go on: every id it takes is open to the person. An id
 * that is not there is as closed as one that is not open, so both get one
 * answer (pg_design_ai_panel()).
 *
 * @param array  $user
 * @param string $sub     the call, one of pg_design_ai_call_ids()
 * @param array  $request the decoded request body
 * @return bool
 */
function pg_design_ai_call_open($user, $sub, $request)
{
    $calls = pg_design_ai_call_ids();

    if (!isset($calls[$sub])) {
        return false;
    }

    foreach ($calls[$sub] as $field => $who) {
        $id = (int) ($request[$field] ?? 0);

        if (($who === 'left_out') || (($who === 'own_or_none') && ($id <= 0))) {
            continue;
        }

        if ($id <= 0) {
            return false;
        }

        if ($who === 'proposal') {
            $row = pg_design_ai_proposal($id);
            $open = $row && pg_design_ai_proposal_open($user, $row);
        } elseif ($who === 'picture') {
            $open = pg_design_ai_picture_open($user, $id);
        } else {
            $open = pg_design_ai_request_open($user, $id, $who);
        }

        if (!$open) {
            return false;
        }
    }

    return true;
}

/**
 * Whether a request is open to a person, as pg_design_ai_call_ids() names it.
 *
 * @param array  $user
 * @param int    $id
 * @param string $who own | own_or_none | words | changes
 * @return bool
 */
function pg_design_ai_request_open($user, $id, $who)
{
    $request = pg_design_ai_request($id);

    if (!$request) {
        return false;
    }

    if ((int) $request['requested_by'] === (int) $user['id']) {
        return true;
    }

    foreach (in_array($who, array('words', 'changes'), true) ? pg_design_ai_set_rows($id) : array() as $row) {
        if (($who === 'words') ? pg_design_ai_words_open($user, $row, $request) : pg_design_ai_left_in_channel($row, $request)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a proposal is open to a designer: their own request's, one left
 * in a channel, or one an application made with nobody's request; to an
 * application its own.
 *
 * @param array $user
 * @param array $row  design_proposals
 * @return bool
 */
function pg_design_ai_proposal_open($user, $row)
{
    if (((int) $row['request_id'] <= 0) || ((int) $row['requested_by'] === (int) $user['id']) || pg_design_ai_made_by($user, $row)) {
        return true;
    }

    return pg_design_ai_left_in_channel($row, pg_design_ai_request((int) $row['request_id']));
}

/**
 * The application a proposal belongs to: the one that sent it over the Site
 * API. One the site's own assistant (Pinegrap AI, a model assistant) made for
 * a request is the person's who asked, so it belongs to none, whichever
 * application that assistant writes through. A new row is stored by this
 * (pg_design_ai_proposal_create()) and every row is read by it.
 *
 * @param array $row design_proposals: request_id, agent, app_id
 * @return int 0 for none
 */
function pg_design_ai_proposal_app($row)
{
    return (((int) $row['request_id'] > 0) && pg_design_ai_in_steps($row['agent'])) ? 0 : (int) $row['app_id'];
}

/**
 * Whether the application that asks made the proposal.
 *
 * @param array $user with app_id, for an application
 * @param array $row  design_proposals
 * @return bool
 */
function pg_design_ai_made_by($user, $row)
{
    return ((int) ($user['app_id'] ?? 0) > 0) && (pg_design_ai_proposal_app($row) === (int) $user['app_id']);
}

/**
 * The proposals of a list that are open (pg_design_ai_proposal_open()), in
 * their order. The proposals of one place are asked about once.
 *
 * @param array   $user
 * @param array[] $rows design_proposals: request_id, requested_by, agent, app_id, channel_id, message_id
 * @return array[]
 */
function pg_design_ai_proposals_open($user, $rows)
{
    $asked = array();
    $out = array();

    foreach ($rows as $row) {
        $place = implode('|', array((int) $row['request_id'], (int) $row['requested_by'], pg_design_ai_proposal_app($row), (int) $row['channel_id'], (int) $row['message_id']));

        if (!isset($asked[$place])) {
            $asked[$place] = pg_design_ai_proposal_open($user, $row);
        }

        if ($asked[$place]) {
            $out[] = $row;
        }
    }

    return $out;
}

/**
 * Whether a proposal stands in a channel. One made on a task or in a note
 * stands in the asker's own talk with the assistant, which is theirs.
 *
 * @param array      $row     design_proposals
 * @param array|null $request ws_ai_requests: the request it was made in
 * @return bool
 */
function pg_design_ai_left_in_channel($row, $request)
{
    if (!$request || ((int) $row['message_id'] <= 0) || ((int) ($request['note_id'] ?? 0) > 0) || ((int) ($request['task_id'] ?? 0) > 0)) {
        return false;
    }

    // The Workspace's gates alone, not the module.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/access.php');
    $channel = ws_channel((int) $row['channel_id']);

    return $channel && !ws_channel_is_assistant_talk($channel);
}

/**
 * Whether a person reads the words of the request behind a proposal: their
 * own, a public channel's, or those of another channel they read; an
 * application the ones of its own proposal.
 *
 * @param array      $user
 * @param array      $row     design_proposals
 * @param array|null $request ws_ai_requests: the request it was made in
 * @return bool
 */
function pg_design_ai_words_open($user, $row, $request)
{
    if (((int) $row['request_id'] <= 0) || ((int) ($request ? $request['requested_by'] : $row['requested_by']) === (int) $user['id']) || pg_design_ai_made_by($user, $row)) {
        return true;
    }

    if (!pg_design_ai_left_in_channel($row, $request)) {
        return false;
    }

    $channel = ws_channel((int) $row['channel_id']);

    return ((string) $channel['kind'] === 'public') || (pg_design_ai_workspace() && ws_can_read_channel(ws_rights($user), $channel));
}

/**
 * A proposal as a call answers it to a person: its summary is the answer's
 * first words, left out for who does not read them.
 *
 * @param array      $user
 * @param array|null $item pg_design_ai_proposal_present() or pg_design_ai_set_item()
 * @return array|null
 */
function pg_design_ai_change_for($user, $item)
{
    if (!is_array($item) || ((string) ($item['summary'] ?? '') === '')) {
        return $item;
    }

    $row = pg_design_ai_proposal((int) $item['id']);

    if (!$row || !pg_design_ai_words_open($user, $row, pg_design_ai_request((int) $row['request_id']))) {
        $item['summary'] = '';
    }

    return $item;
}

/**
 * The proposals of one request as a call answers them to a person
 * (pg_design_ai_change_for(), asked once for all).
 *
 * @param array   $user
 * @param int     $request_id
 * @param array[] $items
 * @return array[]
 */
function pg_design_ai_changes_for($user, $request_id, $items)
{
    if (!pg_design_ai_request_open($user, $request_id, 'words')) {
        foreach ($items as $i => $item) {
            $items[$i]['summary'] = '';
        }
    }

    return $items;
}

/**
 * A request's card for a designer who does not read its channel: the change
 * waiting on the page, with none of the words around it. What is kept is
 * named, so a field added to the card is left out until it is named here.
 *
 * @param array $card pg_design_ai_request_present()
 * @return array the same fields, the ones left out empty
 */
function pg_design_ai_card_change_only($card)
{
    $kept = array('id', 'agent', 'status', 'scope', 'node_id', 'created_at', 'answered_at', 'proposals');

    foreach ($card as $field => $value) {
        if (!in_array($field, $kept, true)) {
            $card[$field] = is_string($value) ? '' : (is_bool($value) ? false : (is_int($value) ? 0 : (($field === 'work') || ($field === 'attachments') ? array() : null)));
        }
    }

    foreach ($card['proposals'] as $i => $item) {
        $card['proposals'][$i]['summary'] = '';
    }

    $card['prompt'] = lang('A channel you do not read');

    return $card;
}

/**
 * Whether a picture an assistant drew is open to a person: drawn for their
 * own request (the version is kept in the asker's name), or placed by a
 * proposal that is open to them.
 *
 * @param array $user
 * @param int   $file_id
 * @return bool
 */
function pg_design_ai_picture_open($user, $file_id)
{
    pg_picture_load();

    $name = (string) db_value("SELECT name FROM files WHERE id = '" . (int) $file_id . "'");
    $newest = (($name !== '') && pg_file_versions_ready()) ? pg_file_versions_newest((int) $file_id) : null;

    if (!$newest) {
        return false;
    }

    if ((int) $newest['user_id'] === (int) $user['id']) {
        return true;
    }

    // The proposal is made after its picture; a day is left for two clocks.
    $rows = (array) db_items("SELECT * FROM design_proposals
        WHERE created_at >= '" . max(0, (int) $newest['created_at'] - 86400) . "' AND " . PG_DESIGN_AI_ROWS . "
            AND ops LIKE '%" . e(escape_like(encode_url_path($name))) . "%' ORDER BY id DESC");

    foreach ($rows as $row) {
        foreach (pg_design_ai_picture_placed_srcs((array) pg_design_ai_ops_in($row['ops'])) as $placed) {
            if ((pg_design_ai_picture_file_name($placed['src']) === $name) && pg_design_ai_proposal_open($user, $row)) {
                return true;
            }
        }
    }

    return false;
}
