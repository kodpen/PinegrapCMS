<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the job of a "Complete with an assistant" flow box makes:
 * a picture (draw_picture), a design of the Artifact Canvas (draw_canvas,
 * read_canvas, edit_canvas), with the free photos a design takes
 * (find_photos), and a document (write_document), a Markdown file. The drawing is the assistant windows' own; here each tool
 * passes the job's gate, the limits of the run and, as its file is written,
 * the right of who the flow runs for on the folder. A made thing is a file
 * under the job's work card, never posted and never public. The job names
 * them m1, m2 and keeps their list in its config (made). Loaded where a
 * job's tools are drawn up or run, or its card is drawn.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making_server.php');

/** How long a thing being made keeps its place in the run's number. */
define('WS_ASSIST_MADE_WAIT', 900);

/**
 * The tools of the area "Pictures and designs". Pure.
 *
 * @return string[]
 */
function ws_assist_making_names()
{
    return array('find_photos', 'draw_picture', 'draw_canvas', 'read_canvas', 'edit_canvas', 'read_3d_guide', 'draw_3d', 'write_document');
}

/* ---------------------------------------------------------------------------
   The folder
   --------------------------------------------------------------------------- */

/**
 * Why a person's flow may not save what it makes in a chosen folder, '' when
 * it may: one that is gone or in the Recycle Bin, one of the Workspace's
 * own, one any visitor may open, one they may not add files to. Asked as the
 * box is saved and again as each file is written.
 *
 * @param array $viewer id, role
 * @param int   $folder_id
 * @return string
 */
function ws_assist_made_folder_refusal($viewer, $folder_id)
{
    $folder_id = (int) $folder_id;

    // Without one of these the right cannot be told, so there is none.
    foreach (array('ws_folder_place', 'pg_workspace_folder_id', 'pg_folder_rights_parent', 'get_access_control_type', 'pg_folder_edit_access') as $needed) {
        if (!function_exists($needed)) {
            return lang('Files cannot be saved in this folder.');
        }
    }

    if (($folder_id <= 0) || (ws_folder_place($folder_id) !== 'live')) {
        return lang('The folder for what the assistant makes is gone. Choose another.');
    }

    if (!pg_folder_edit_access($folder_id, (int) ($viewer['id'] ?? 0), (int) ($viewer['role'] ?? 3))) {
        return lang('You may not add files to the folder for what the assistant makes.');
    }

    $workspace = (int) pg_workspace_folder_id();
    $seen = array();

    for ($at = $folder_id; ($at > 0) && !isset($seen[$at]); $at = (int) pg_folder_rights_parent($at)) {
        $seen[$at] = true;

        if ($at === $workspace) {
            return lang('The folder for what the assistant makes is one of the Workspace\'s own. Choose one of Files.');
        }
    }

    return ws_assist_made_folder_closed(get_access_control_type($folder_id)) ? ''
        : lang('Any visitor may open the folder for what the assistant makes. Choose a private one.');
}

/**
 * Whether a folder's access keeps passing visitors out. Pure.
 *
 * @param string $access get_access_control_type()
 * @return bool
 */
function ws_assist_made_folder_closed($access)
{
    return in_array((string) $access, array('private', 'membership', 'registration'), true);
}

/**
 * The folders the Limits tab offers for what the job makes: those of the
 * person's folders that keep passing visitors out.
 *
 * @param array[] $folders ws_assist_folders_offered()
 * @return array[] id, label
 */
function ws_assist_made_folders_offered($folders)
{
    return array_values(array_filter($folders, function ($folder) {
        return function_exists('get_access_control_type') && ws_assist_made_folder_closed(get_access_control_type((int) $folder['id']));
    }));
}

/**
 * Where a job's file goes now, by the right of who the flow runs for at this
 * moment: the box's folder, or the report channel's when none is chosen.
 *
 * @param array $job
 * @return array error, or actor, channel, folder (0 for the channel's)
 */
function ws_assist_made_place($job)
{
    // Everything kept about the person is read anew: a step takes minutes.
    ws_person_ask_again((int) $job['actor_id']);
    $actor = ws_ai_viewer((int) $job['actor_id']);

    if (!$actor) {
        return array('error' => 'The person the flow runs for is no longer a member of the workspace. Nothing was saved.');
    }

    $folder_id = (int) ws_assist_job_settings($job)['made_folder_id'];
    $channel = ws_channel((int) $job['channel_id']);

    if ($folder_id > 0) {
        $refused = ws_assist_made_folder_refusal($actor, $folder_id) !== '';
    } else {
        $refused = !$channel || !ws_can_post_channel($actor, $channel);
    }

    if ($refused) {
        // The card says which of the two it was (ws_assist_card_unsaved()).
        $open = ($folder_id > 0) && function_exists('get_access_control_type') && in_array(get_access_control_type($folder_id), array('public', 'guest'), true);
        ws_assist_log((int) $job['id'], 'refused', array('tool' => 'made_folder', 'action' => 'create', 'why' => $open ? 'public' : 'right'));

        return array('error' => 'Files of this job can no longer be saved: ' . ($open ? 'any visitor may open its folder now' : 'the person the flow runs for may not add files to its folder')
            . '. Nothing was saved; make nothing more and say so in your answer.');
    }

    return array('actor' => $actor, 'channel' => $channel, 'folder' => $folder_id);
}

/**
 * Who a job works for, as the drawing and picture functions take a person.
 *
 * @param int $user_id
 * @return array|null pg_load_user_row(), or the Site keeper's
 */
function ws_assist_actor_row($user_id)
{
    if (!pg_user_id_is_keeper($user_id)) {
        return pg_load_user_row((int) $user_id);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');

    return ws_site_keeper_user_row();
}

/* ---------------------------------------------------------------------------
   The list and its limits
   --------------------------------------------------------------------------- */

/**
 * What stops a job from making one more thing. Pure.
 *
 * @param int  $made      the run's made things, one being made with them
 * @param int  $max       "Made things a run"
 * @param bool $day_spent the site's day (or the assistant's month) is used up
 * @param int  $spent     the job's tokens so far
 * @param int  $budget    its token budget, 0 for none
 * @return array why ('' for nothing, made | tokens | budget), error
 */
function ws_assist_made_refusal($made, $max, $day_spent, $spent, $budget)
{
    if ($day_spent) {
        return array('why' => 'tokens', 'error' => 'The assistant\'s allowance is used up for now. Make nothing more; call answer.');
    }

    if (((int) $budget > 0) && ((int) $spent >= (int) $budget)) {
        return array('why' => 'budget', 'error' => 'This job\'s token budget is spent. Make nothing more; call answer.');
    }

    if ((int) $made >= (int) $max) {
        return array('why' => 'made', 'error' => 'This job has reached its limit of ' . (int) $max . ' made things. Make nothing more; use those there are and call answer.');
    }

    return array('why' => '', 'error' => '');
}

/**
 * A job's made things that stand, the ones being made left out. Pure.
 *
 * @param array  $config the job's config, decoded
 * @param string $list   made, live_pages (assist_live.php), or posts
 *                       (assist_work.php), which are records and no files
 * @return array[]
 */
function ws_assist_made_done($config, $list = 'made')
{
    return array_values(array_filter((array) (is_array($config) ? ($config[$list] ?? array()) : array()), function ($one) {
        return is_array($one) && ((string) ($one['token'] ?? '') === '') && (((int) ($one['file_id'] ?? 0) > 0) || ((int) ($one['record_id'] ?? 0) > 0));
    }));
}

/**
 * Takes a place in the list for a thing about to be made. The same call seen
 * again (its key: the request and its place there; or its sum: the same tool
 * with the same words) answers the thing that stands, so a step repeated by
 * a second worker or a run tried again makes nothing twice. One still being
 * made under this key is taken over: its first worker finds its token gone
 * and throws its file away. Pure.
 *
 * @param array[] $made  the config's made
 * @param array   $want  key, sum, token, kind
 * @param int     $max
 * @param int     $now
 * @return array made (the new list), had (the thing that stands, or null),
 *               full (bool), left (a file its first worker left, or 0)
 */
function ws_assist_made_reserve($made, $want, $max, $now)
{
    $out = array('made' => array(), 'had' => null, 'full' => false, 'left' => 0);
    $number = 0;

    foreach (array_values((array) $made) as $one) {
        $number = max($number, (int) substr((string) $one['id'], 1));
        $done = ((string) ($one['token'] ?? '') === '');

        if ($done && (((string) $one['key'] === (string) $want['key']) || ((string) $one['sum'] === (string) $want['sum']))) {
            $out['had'] = $out['had'] ?? $one;
        }

        // Taken over, or left behind by a worker that never came back.
        if (!$done && (((string) $one['key'] === (string) $want['key']) || ((int) $one['time'] + WS_ASSIST_MADE_WAIT < (int) $now))) {
            $out['left'] = ((string) $one['key'] === (string) $want['key']) ? (int) ($one['file_id'] ?? 0) : $out['left'];
            continue;
        }

        $out['made'][] = $one;
    }

    if ($out['had'] !== null) {
        $out['made'] = array_values((array) $made);
        $out['left'] = 0;

        return $out;
    }

    if (count($out['made']) >= (int) $max) {
        $out['full'] = true;

        return $out;
    }

    $out['made'][] = array('id' => 'm' . ($number + 1), 'key' => (string) $want['key'], 'sum' => (string) $want['sum'], 'token' => (string) $want['token'],
        'kind' => (string) $want['kind'], 'file_id' => 0, 'time' => (int) $now);

    return $out;
}

/**
 * The list with the thing a token holds changed by $with, or taken out
 * ($with null); unchanged when the token holds none. Pure.
 *
 * @param array[]    $made
 * @param string     $token
 * @param array|null $with
 * @return array made, held (the entry as it is now, null for none)
 */
function ws_assist_made_change($made, $token, $with)
{
    $made = array_values((array) $made);

    foreach ($made as $at => $one) {
        if (((string) $token !== '') && ((string) ($one['token'] ?? '') === (string) $token)) {
            if ($with === null) {
                unset($made[$at]);

                return array('made' => array_values($made), 'held' => $one);
            }

            $made[$at] = $with + $one;

            return array('made' => $made, 'held' => $made[$at]);
        }
    }

    return array('made' => $made, 'held' => null);
}

/**
 * ws_assist_made_change() on the job as it stands in the database.
 *
 * @param int        $job_id
 * @param string     $token
 * @param array|null $with
 * @param string     $list   made | live_pages | posts
 * @return array|null the entry, null when the token holds none any more
 */
function ws_assist_made_write($job_id, $token, $with, $list = 'made')
{
    $held = null;
    $written = ws_assist_config_change((int) $job_id, function ($config) use ($token, $with, $list, &$held) {
        $changed = ws_assist_made_change($config[$list] ?? array(), $token, $with);
        $held = $changed['held'];
        $config[$list] = $changed['made'];

        return $config;
    });

    return $written ? $held : null;
}

/**
 * The lines that tell a request what the job has made before it, '' for
 * nothing: the second assistant's, the next record's or a run's tried again.
 * Pure.
 *
 * @param array $config the job's config, decoded
 * @return string
 */
function ws_assist_made_brief($config)
{
    $lines = array();

    foreach (ws_assist_made_done($config) as $one) {
        $lines[] = '- ' . $one['id'] . ': ' . (array('design' => 'a design', 'document' => 'a document')[$one['kind']] ?? 'a picture') . ', ' . (string) ($one['name'] ?? '');
    }

    foreach (ws_assist_made_done($config, 'live_pages') as $one) {
        $lines[] = '- a live page in message ' . (int) $one['message_id'] . ', ' . (string) $one['name'];
    }

    foreach (ws_assist_made_done($config, 'posts') as $one) {
        $lines[] = '- a draft post ' . (int) $one['record_id'] . ' in ' . (string) $one['home'] . ', ' . (string) $one['name'];
    }

    return $lines ? "\n\nThis run has made these already, kept under its card; do not make them again:\n" . pg_ai_data_block('made', implode("\n", $lines)) : '';
}

/**
 * Whether the tokens the job's assistant may spend now are used up: Pinegrap
 * AI's day and the flows' share of it, or a model assistant's month.
 *
 * @param string $assistant ai | model:N | app:N
 * @param bool   $keeper    a job of the Site keeper, which the flows' share does not hold
 *                          and which goes on with its extra allowance
 * @return bool
 */
function ws_assist_made_day_spent($assistant, $keeper = false)
{
    if ((string) $assistant === 'ai') {
        $spent = ws_assist_tokens_spent('', function_exists('pg_ai_quota') ? pg_ai_quota() : null, time());

        if ($keeper && $spent) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gateway.php');

            return !ws_keeper_extra_lasts();
        }

        return $spent || (!$keeper && ws_assist_site_ai_spent());
    }

    $model = (strpos((string) $assistant, 'model:') === 0) ? ws_model_agent_row(ws_model_agent_id_of((string) $assistant)) : null;

    return $model && (ws_assist_tokens_spent(ws_agent_token_refusal($model), null));
}

/* ---------------------------------------------------------------------------
   The tools
   --------------------------------------------------------------------------- */

/**
 * The making tools of a job, none where its box or the site turns the area
 * off, free photos and documents where this server draws nothing. The windows'
 * own words, with a design named by its id (m1) instead of a message.
 *
 * @param array $job
 * @return array[]
 */
function ws_assist_making_tools($job)
{
    if (!in_array(ws_assist_gate($job, '', 'make', 0, array(), 'makes'), array('propose', 'apply'), true)) {
        return array();
    }

    ws_assist_making_load();

    $plain = function ($name, $description, $properties, $required) {
        return array('type' => 'function', 'function' => array(
            'name'        => $name,
            'description' => $description,
            'parameters'  => array('type' => 'object', 'properties' => (object) $properties, 'required' => array_values($required)),
        ));
    };
    $tool = function ($name, $description, $properties, $required) use ($plain) {
        list($description, $properties, $required) = ws_assist_making_words($name, $description, $properties, $required);

        return $plain($name, $description, $properties, $required);
    };
    $picture = ws_talk_picture_tool($tool, 'job');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');
    $photos = ws_canvas_ai_photo_tool($tool);

    // The Site keeper knows a photo by its number alone.
    if (pg_user_id_is_keeper($job['actor_id'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_photo.php');
        $photos = ws_keeper_photo_tool($photos);
    }

    $photos['function']['description'] .= ws_assist_picture_words();
    $document = ws_talk_document_tool($plain);
    $document['function']['description'] = 'Write a document the job asks for (a report, a letter, a list, a plan) as a file kept under this job\'s card, not posted. Markdown is kept. Do not repeat its text in the answer. At most ' . WS_TALK_DOCUMENT_MAX . ' characters.';
    $document['function']['parameters']['properties']->title['description'] = 'The document\'s title, short, in the language of the job.';
    $closed = ws_assist_making_closed();

    if ($closed !== '') {
        $photos['function']['description'] .= ' ' . $closed;

        return array($photos, $document);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_languages.php');
    $tools = ws_assist_pl_tools(array_merge(array($photos), $picture ? array($picture) : array(), ws_canvas_ai_tools($tool), array($document)), ws_assist_pl_languages());
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d.php');

    if (pg_drawing_3d_offered()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_drawing.php');

        return ws_assist_drawing_tools($tools, $tool);
    }

    return $tools;
}

/**
 * The files the making tools are drawn up and run with.
 */
function ws_assist_making_load()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
    ws_ai_cards_load();
    ws_talk_picture_load();
}

/**
 * A window's tool in a job's words: nothing is posted in a channel, and a
 * design is named by the id the job gave it. Pure.
 *
 * @param string   $name
 * @param string   $description
 * @param array    $properties
 * @param string[] $required
 * @return array description, properties, required
 */
function ws_assist_making_words($name, $description, $properties, $required)
{
    $properties = (array) $properties;
    $kept = ' It is saved as a file under this job\'s card, not posted; its id (m1, m2) names it afterwards.';

    switch ($name) {
        case 'draw_canvas':
            $description = str_replace(
                array('Post a picture into the channel, drawn as SVG,', ' It is posted under the request as a canvas people open in the image editor with its layers.'),
                array('Make a design, drawn as SVG,', $kept . ' People open it in the Artifact Canvas with its layers.'),
                $description
            );
            unset($properties['text']);
            break;

        case 'read_canvas':
        case 'edit_canvas':
            $description = str_replace(
                array('a canvas of this channel, an assistant\'s or a person\'s:', 'a canvas of this channel in place, only when the request asks to change it.'),
                array('a design or a picture made in this job:', 'a design or a picture made in this job, in place.'),
                $description
            );
            unset($properties['message_id']);
            $properties = array('made' => array('type' => 'string', 'description' => 'Its id in this job, such as m1.')) + $properties;
            $required = array_merge(array('made'), array_diff($required, array('message_id')));
            break;
    }

    // The files a job's drawing may take are its own, not a channel's.
    $files = array('file_id of a file of this channel' => 'file, the id of a picture made in this job', 'a file of this channel (its address as the message gives it)' => 'a picture made in this job (its url)',
        'files of this channel' => 'files made in this job');
    array_walk_recursive($properties, function (&$value) use ($files) {
        $value = is_string($value) ? strtr($value, $files) : $value;
    });

    return array(strtr($description, $files), $properties, $required);
}

/**
 * Runs a making tool of a job: its gate, then the run's limits, then the
 * drawing; the folder's right is asked as the file is written.
 *
 * @param array  $row   the request
 * @param array  $state by reference: made_n, limit_logged, photos
 * @param array  $job
 * @param string $name
 * @param array  $args
 * @return array what the model is told
 */
function ws_assist_making_run($row, &$state, $job, $name, $args)
{
    // The second pair of eyes makes nothing.
    if (ws_assist_second_is($row) || !in_array($name, ws_assist_making_names(), true)) {
        return array('error' => 'There is no tool named ' . $name . ' in this job.');
    }

    if (!in_array(ws_assist_gate($job, '', 'make', 0, array(), 'makes'), array('propose', 'apply'), true)) {
        ws_assist_log((int) $job['id'], 'refused', array('tool' => $name, 'action' => 'create'));

        return array('error' => 'Outside the job\'s permission: this job makes no pictures or designs. Leave it and go on.');
    }

    ws_person_ask_again((int) $job['actor_id']);
    $actor = ws_ai_viewer((int) $job['actor_id']);

    if (!$actor) {
        return array('error' => 'The person the flow runs for is no longer a member of the workspace.');
    }

    ws_assist_making_load();
    $args = (array) $args;

    if (($name === 'find_photos') && pg_user_id_is_keeper($job['actor_id'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_photo.php');

        return ws_keeper_photo_search($job, $args);
    }

    if ($name === 'find_photos') {
        $found = ws_canvas_ai_photo_search($args);
        unset($found['code']);

        return $found;
    }

    // Drawing may be paused between two steps of a run; a document draws nothing.
    $closed = ($name === 'write_document') ? '' : ws_assist_making_closed();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making_server.php');

    if ($closed !== '') {
        return ws_assist_making_refused_keep($job, 'closed', array('error' => $closed . ' Do not try again.'));
    }

    $config = json_decode((string) $job['config'], true);
    $config = is_array($config) ? $config : array();

    if ($name === 'read_canvas') {
        $read = ws_assist_making_read($config, $actor, $args);

        // "Make the tag green" names no 3D: its tools come with the layer.
        if (array_filter(array_column((array) ($read['layers'] ?? array()), 'drawing3d'))) {
            $state['tools_loaded'] = array_values(array_unique(array_merge((array) ($state['tools_loaded'] ?? array()), array('make', 'drawing3d'))));
        }

        return $read;
    }

    if ($name === 'read_3d_guide') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_drawing.php');

        return ws_assist_drawing_run($row, $state, $config, $actor, $name, $args);
    }

    // A trial draws nothing and says so (assist_trial.php).
    if (!empty($job['trial'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_trial.php');

        return ws_assist_trial_made($state, $job, $name, $args) ?? ws_assist_trial_held($job, $name, $args, $state);
    }

    // A design changed is no new thing: only the tokens hold it.
    $refusal = ws_assist_made_spent($row, $state, $job, $config);

    if ($refusal !== null) {
        return ($name === 'write_document') ? $refusal : ws_assist_making_refused_keep($job, 'spent', $refusal);
    }

    if ($name === 'edit_canvas') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_languages.php');

        return ws_assist_pl_edit($job, $config, $actor, $args, function () use ($row, &$state, $job, $config, $actor, $args) {
            return ws_assist_making_edit($row, $state, $job, $config, $actor, $args);
        });
    }

    if ($name === 'draw_3d') {
        $max = ws_assist_made_room($job, $config, 'made');

        // A draft for a design there is no more room for would be for nothing.
        if ((trim((string) (is_scalar($args['made'] ?? null) ? $args['made'] : '')) === '') && (count(ws_assist_made_done($config)) >= $max)) {
            return ws_assist_made_stop($state, $job, ws_assist_made_refusal($max, $max, false, 0, 0));
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_drawing.php');

        return ws_assist_making_refused_keep($job, 'failed', ws_assist_drawing_run($row, $state, $config, $actor, $name, $args));
    }

    $token = bin2hex(random_bytes(8));
    $place = ws_assist_made_begin($row, $state, $job, $name, $args, array(
        'key'   => (int) $row['id'] . ':' . (int) ($state['made_n'] ?? 0),
        'token' => $token,
        'kind'  => array('draw_canvas' => 'design', 'write_document' => 'document')[$name] ?? 'picture',
    ));

    if (isset($place['error'])) {
        return $place;
    }

    if ($place['had'] !== null) {
        $state['made_n'] = (int) ($state['made_n'] ?? 0) + 1;

        return ws_assist_made_answer($place['had'], 'It was made earlier in this run and is not made again. Call ' . $name . ' again only for another one.');
    }

    if ($place['left'] > 0) {
        ws_assist_made_discard($place['left']);
    }

    $made = ($name === 'draw_canvas') ? ws_assist_making_design($row, $job, $config, $actor, $args)
        : (($name === 'write_document') ? ws_assist_making_document($args) : ws_assist_making_picture($job, $config, $actor, $args));
    // What it shows, for whoever cannot see it where it is put.
    $shows = array_filter(array_map('trim', array_filter(array($args['alt'] ?? '', $args['name'] ?? ''), 'is_string')), 'strlen');
    $made += array('alt' => mb_substr((string) reset($shows), 0, 250));
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_languages.php');
    $words = ws_assist_pl_of($made['doc'] ?? null, $args['words_in'] ?? null);
    $made['more'] = (array) ($made['more'] ?? array()) + ($words['words'] ? array('words_in' => $words['words']) : array())
        + (empty($made['beside']) ? array() : array('drew' => ws_assist_pl_drew_sums($made['beside'])));
    $kept = isset($made['error']) ? $made : ws_assist_making_keep($job, $token, $made);

    if (isset($kept['error'])) {
        ws_assist_made_write((int) $job['id'], $token, null);

        if (!empty($made['placing'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_drawing.php');
            ws_assist_drawing_undo($row, $made);
        }

        return ($name === 'write_document') ? array('error' => $kept['error']) : ws_assist_making_refused_keep($job, 'failed', array('error' => $kept['error']));
    }

    $state['made_n'] = (int) ($state['made_n'] ?? 0) + 1;

    return ws_assist_made_answer($kept, '') + ($made['words'] ?? array()) + $words['told'];
}

/**
 * How many things of one list a run may still hold: "Made things a run"
 * counts pictures, designs, documents, live pages and drafted posts together.
 *
 * @param array  $job
 * @param array  $config the job's config, decoded
 * @param string $list   made | live_pages | posts
 * @return int
 */
function ws_assist_made_room($job, $config, $list)
{
    $others = 0;

    foreach (array_diff(array('made', 'live_pages', 'posts'), array($list)) as $other) {
        $others += count(ws_assist_made_done($config, $other));
    }

    return max(0, (int) ws_assist_job_settings($job)['made_max'] - $others);
}

/**
 * "Made things a run" in a trial, which makes nothing: each new thing takes a
 * place in the conversation, so the trial is stopped where a run would be.
 * The same thing asked again takes none, nor does a change of one.
 *
 * @param array  $state by reference: trial_made, made_logged
 * @param array  $job
 * @param string $name  the tool
 * @param array  $args
 * @return array|null error, null while there is room
 */
function ws_assist_trial_made(&$state, $job, $name, $args)
{
    if (($name === 'edit_canvas') || (($name === 'draw_3d') && is_scalar($args['made'] ?? null) && (trim((string) $args['made']) !== ''))) {
        return null;
    }

    $had = (array) ($state['trial_made'] ?? array());
    $key = sha1($name . "\n" . json_encode($args));
    $refusal = ws_assist_made_refusal(count($had), ws_assist_job_settings($job)['made_max'], false, 0, 0);

    if (!isset($had[$key]) && ($refusal['why'] !== '')) {
        return ws_assist_made_stop($state, $job, $refusal);
    }

    $state['trial_made'] = array($key => 1) + $had;

    return null;
}

/**
 * A limit told to the model, and once to the job record.
 *
 * @param array $state   by reference: made_logged
 * @param array $job
 * @param array $refusal ws_assist_made_refusal()
 * @return array error
 */
function ws_assist_made_stop(&$state, $job, $refusal)
{
    if (empty($state['made_logged'])) {
        $state['made_logged'] = 1;
        ws_assist_log((int) $job['id'], 'stopped', array('why' => $refusal['why']));
    }

    return array('error' => $refusal['error']);
}

/**
 * The refusal of a job whose tokens are spent, null while they are not.
 *
 * @param array $row
 * @param array $state  by reference
 * @param array $job
 * @param array $config the job's config, decoded
 * @return array|null error
 */
function ws_assist_made_spent($row, &$state, $job, $config)
{
    $spent = (int) $job['tokens_in'] + (int) $job['tokens_out']
        + (int) db_value("SELECT tokens_in + tokens_out FROM ws_ai_requests WHERE id = '" . (int) $row['id'] . "' AND status IN ('queued', 'sent', 'running')");
    // The Site keeper's ceiling and share were asked before this call
    // (ws_keeper_job_stop()).
    $keeper = pg_user_id_is_keeper($job['actor_id']);
    $refusal = ws_assist_made_refusal(0, 1, ws_assist_made_day_spent((string) $job['assistant'], $keeper), $spent, $keeper ? 0 : (int) ($config['token_budget'] ?? 0));

    return ($refusal['why'] !== '') ? ws_assist_made_stop($state, $job, $refusal) : null;
}

/**
 * Takes a place in the run's list for a thing about to be made, past the
 * tokens and "Made things a run" (ws_assist_made_reserve()).
 *
 * @param array  $row
 * @param array  $state by reference
 * @param array  $job
 * @param string $name  the tool
 * @param array  $args
 * @param array  $want  key, token, kind
 * @param string $list  made | live_pages | posts
 * @return array error, or ws_assist_made_reserve()'s
 */
function ws_assist_made_begin($row, &$state, $job, $name, $args, $want, $list = 'made')
{
    $config = json_decode((string) $job['config'], true);
    $refusal = ws_assist_made_spent($row, $state, $job, is_array($config) ? $config : array());

    if ($refusal !== null) {
        return $refusal;
    }

    $want['sum'] = sha1($name . "\n" . json_encode($args));
    $place = null;
    $written = ws_assist_config_change((int) $job['id'], function ($config) use ($want, $job, $list, &$place) {
        $place = ws_assist_made_reserve($config[$list] ?? array(), $want, ws_assist_made_room($job, $config, $list), time());
        $config[$list] = $place['made'];

        return $config;
    });

    if (!$written) {
        return array('error' => 'The job is busy. Call ' . $name . ' again.');
    }

    if ($place['full']) {
        $max = (int) ws_assist_job_settings($job)['made_max'];

        return ws_assist_made_stop($state, $job, ws_assist_made_refusal($max, $max, false, 0, 0));
    }

    return $place;
}

/**
 * What the model is told of a made thing. Pure but for PATH.
 *
 * @param array  $one  the config's entry
 * @param string $note
 * @return array
 */
function ws_assist_made_answer($one, $note)
{
    return array(
        'ok'      => true,
        'made'    => (string) $one['id'],
        'kind'    => (string) $one['kind'],
        'name'    => (string) ($one['name'] ?? ''),
        'url'     => PATH . encode_url_path((string) ($one['name'] ?? '')),
        'width'   => (int) ($one['width'] ?? 0),
        'height'  => (int) ($one['height'] ?? 0),
        'version' => 1,
        'note'    => ($note !== '') ? $note : 'Saved under this job\'s card. Do not make it again.',
    );
}

/* ---------------------------------------------------------------------------
   Drawing
   --------------------------------------------------------------------------- */

/**
 * Whether a file a job made is closed to who the flow runs for. The Site
 * keeper reads no channel, the one it reports to included, and what its job
 * makes lies in that channel's folder: a file it made itself stays open to it
 * there, and there alone. Asked only of the files in the job's own list and of
 * the pictures its designs hold, which lie beside them.
 *
 * @param int   $file_id
 * @param array $person id
 * @return bool
 */
function ws_assist_made_closed($file_id, $person)
{
    if (!pg_file_refused((int) $file_id, $person)) {
        return false;
    }

    if (!pg_user_id_is_keeper($person['id'] ?? 0)) {
        return true;
    }

    $channel_id = (int) (ws_ai_viewer((int) $person['id'])['report_channel'] ?? 0);

    return ($channel_id <= 0) || !db_value("SELECT id FROM ws_channels WHERE id = '" . $channel_id . "' AND folder_id > 0
        AND folder_id = (SELECT f.folder FROM files f WHERE f.id = '" . (int) $file_id . "' AND f.user = '" . (int) $person['id'] . "')");
}

/**
 * The files a job's drawings may take: what it made itself, and where the
 * box's Files area is not off the pictures of Files its person may open and
 * those the report channel's messages carry.
 *
 * @param array $job
 * @param array $config the job's config, decoded
 * @param array $actor
 * @return array made (id => file id), of (m1 or a made file's name or id =>
 *               file id or 0), by_op, by_href (resolvers), path (address => local copy)
 */
function ws_assist_making_files($job, $config, $actor)
{
    $made = array();

    foreach (ws_assist_made_done($config) as $one) {
        // A picture taken from a source is never drawn into one of its own,
        // which would stand without the source's name.
        if (empty($one['from']) && !ws_assist_made_closed((int) $one['file_id'], $actor)) {
            $made[(string) $one['id']] = (int) $one['file_id'];
        }
    }

    $by_name = function ($name) {
        return (int) db_value("SELECT id FROM files WHERE name = '" . e((string) $name) . "' LIMIT 1");
    };
    $of = function ($value) use ($made, $by_name) {
        $value = is_scalar($value) ? trim((string) $value) : '';

        if (isset($made[$value])) {
            return $made[$value];
        }

        $id = ctype_digit($value) ? (int) $value : (($value !== '') ? $by_name(rawurldecode(basename((string) parse_url($value, PHP_URL_PATH)))) : 0);

        return in_array($id, $made, true) ? $id : 0;
    };
    $row = function ($id) {
        $name = (string) db_value("SELECT name FROM files WHERE id = '" . (int) $id . "'");
        $path = ($name !== '') ? pg_file_local_copy((int) $id) : '';
        // getimagesize('') throws from PHP 8 on, which @ does not hold back.
        $size = is_file($path) ? @getimagesize($path) : false;

        return $size ? array('id' => (int) $id, 'url' => PATH . encode_url_path($name), 'width' => (int) $size[0], 'height' => (int) $size[1]) : null;
    };
    $open = (ws_assist_gate($job, '', 'read', 0, array(), 'files') !== 'off');
    $channel = ws_channel((int) $job['channel_id']);
    $carried = $open && $channel && ws_can_read_channel($actor, $channel);
    $files = $open ? ws_talk_canvas_design_files(ws_talk_canvas_file_reader($actor), $by_name) : null;
    $by_op = function ($op) use ($of, $row, $files, $carried, $channel) {
        $mine = $of($op['file_id'] ?? ($op['file'] ?? ''));

        if ($mine > 0) {
            return $row($mine);
        }

        $found = $files ? $files($op) : null;

        return is_array($found) ? $found : ($carried ? call_user_func(ws_canvas_write_file_resolver((int) $channel['id'], false), $op) : null);
    };

    return array(
        'made'    => $made,
        'of'      => $of,
        'row'     => $row,
        'open'    => $open,
        'by_op'   => $by_op,
        'by_href' => function ($href) use ($by_op, $of, $row, $files, $carried, $channel) {
            $name = ws_canvas_split_file_name($href, defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '', PATH);

            if ($name === '') {
                return null;
            }

            $mine = $of($name);

            if ($mine > 0) {
                return $row($mine);
            }

            $found = $files ? $files(array('file' => PATH . encode_url_path($name))) : null;

            return is_array($found) ? $found : ($carried ? call_user_func(ws_canvas_split_resolver((int) $channel['id'], false), $href) : null);
        },
        // A picture is drawn into the file only when its person may open it;
        // $known are those a design held before or takes with this change.
        'path'    => function ($known = array()) use ($made, $open, $by_name, $actor) {
            return function ($src) use ($known, $made, $open, $by_name, $actor) {
                $name = ws_canvas_split_file_name($src, defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '', PATH);
                $id = ($name !== '') ? $by_name($name) : 0;

                $own = in_array($id, $made, true) || in_array((string) $src, $known, true);

                if (($id <= 0) || (!$open && !$own) || ($own ? ws_assist_made_closed($id, $actor) : pg_file_refused($id, $actor))) {
                    return '';
                }

                return pg_file_local_copy($id);
            };
        },
    );
}

/**
 * A picture for a job, drawn and kept nowhere yet.
 *
 * @param array $job
 * @param array $config
 * @param array $actor
 * @param array $args
 * @return array error; or name, doc, png, width, height
 */
function ws_assist_making_picture($job, $config, $actor, $args)
{
    if (!ws_talk_picture_load()) {
        return array('error' => 'A picture cannot be drawn on this site.');
    }

    $user = ws_assist_actor_row((int) $actor['id']);
    $files = ws_assist_making_files($job, $config, $actor);
    $base = null;

    if (is_scalar($args['file'] ?? null) && (trim((string) $args['file']) !== '')) {
        $mine = $files['of']($args['file']);
        $base = ($mine > 0) ? $files['row']($mine) : ($files['open'] ? pg_design_ai_picture_base($user, $args['file']) : null);

        if (!$base) {
            return array('error' => 'file is not a picture this job can use; give the id of one made in this job (m1)' . ($files['open'] ? ' or the id or address of a picture of Files' : '') . '. Nothing was drawn.');
        }
    }

    $made = ws_talk_picture_made($user, $args, $base);

    if (isset($made['error'])) {
        return $made;
    }

    if ($made['pending']) {
        return array('error' => ws_assist_making_undrawn($made['doc'], function ($src) use ($base) {
            return ($base && ((string) $src === (string) $base['url'])) ? pg_file_local_copy($base['id']) : '';
        }));
    }

    return $made;
}

/**
 * A document for a job, as a Markdown file kept nowhere yet: its title is the
 * file's name and its first heading.
 *
 * @param array $args title, text
 * @return array error; or name, bytes, width, height
 */
function ws_assist_making_document($args)
{
    $document = ws_talk_document_clean($args);

    if (!$document) {
        return array('error' => 'The document is empty or longer than ' . WS_TALK_DOCUMENT_MAX . ' characters. Nothing was saved; shorten it or split it in two.');
    }

    $base = trim((string) preg_replace('/[\\\\\/:*?"<>|\s\x00-\x1f]+/u', ' ', $document['title']), " .\t");
    $head = (strpos($document['text'], '# ') === 0) ? '' : '# ' . $document['title'] . "\n\n";

    return array('name' => mb_substr(($base !== '') ? $base : lang('Document'), 0, 120) . '.md', 'bytes' => $head . $document['text'] . "\n", 'width' => 0, 'height' => 0);
}

/**
 * A design for a job, drawn and kept nowhere yet but for the pictures of its
 * 3D drawings.
 *
 * @param array $row
 * @param array $job
 * @param array $config
 * @param array $actor
 * @param array $args
 * @return array error; or name, doc, png, width, height, words, and beside,
 *               placing (ws_assist_drawing_keep())
 */
function ws_assist_making_design($row, $job, $config, $actor, $args)
{
    $chart = ws_canvas_ai_chart($args['chart'] ?? null);

    if (isset($chart['error'])) {
        return $chart;
    }

    $files = ws_assist_making_files($job, $config, $actor);
    $channel = ws_channel((int) $job['channel_id']);
    $mode = ($chart !== null) ? 'split' : ws_canvas_split_mode($args['layers'] ?? null);
    $drawn = ($chart !== null) ? ws_canvas_chart_svg($chart, ws_canvas_chart_channel_tone($channel)) : array('svg' => (string) ($args['svg'] ?? ''), 'background' => (string) ($args['background'] ?? ''));
    $kept = array();

    if (($args['drawing'] ?? '') !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_drawing.php');
        $made = ws_assist_drawing_design($row, $job, $args, $files);
        $kept = array_intersect_key($made, array('beside' => 1, 'placing' => 1));

        if ($made['error'] !== '') {
            return array('error' => $made['error']);
        }
    } else {
        $made = ($mode === null) ? array('error' => 'layers')
            : ws_canvas_from_svg($drawn['svg'], $drawn['background'], ($mode === 'words') ? 'words' : ($mode === 'split'), $files['by_href']);

        if ($made['error'] !== '') {
            return array('error' => ws_canvas_from_svg_error_text($made['error']));
        }
    }

    $doc = $made['doc'];
    $doc->by = (object) ws_canvas_ai_by(ws_model_running(), null);
    $doc->picture = 'server';

    if (ws_canvas_doc_json($doc) === '') {
        return $kept + array('error' => pg_image_editor_canvas_layers_why_text(pg_image_editor_canvas_unkept_why($doc)));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_drawing.php');
    $known = $kept ? ws_assist_making_sources(json_decode((string) json_encode($doc), true)) : array();
    $drawn = pg_picture_drawing_canvas(json_decode((string) json_encode($doc)), $files['path']($known));

    if ($drawn['pending']) {
        return $kept + array('error' => ws_assist_making_undrawn($doc, $files['path']($known)));
    }

    return $kept + array('name' => ws_canvas_file_name($args['name'] ?? ''), 'doc' => $doc, 'png' => $drawn['data'],
        'width' => (int) $doc->artboard->width, 'height' => (int) $doc->artboard->height, 'words' => $made['words'] ?? array());
}

/**
 * Saves a drawn thing or a document in the job's folder and in its list, while the job is
 * open and the token still holds its place; else the file is taken away.
 *
 * @param array  $job
 * @param string $token
 * @param array  $made name, doc and png, or bytes of a document or a picture;
 *                     width, height, alt, more (kept in the entry as given)
 * @return array error, or the config's entry
 */
function ws_assist_making_keep($job, $token, $made)
{
    pg_picture_load();

    $job_id = (int) $job['id'];

    if ((string) db_value("SELECT status FROM ws_assist_jobs WHERE id = '" . $job_id . "'") !== 'running') {
        return array('error' => 'The job is no longer open. Nothing was saved.');
    }

    $bytes = $made['bytes'] ?? $made['png'];
    $checked = ws_upload_inspect($made['name'], $bytes);

    if (!$checked['ok']) {
        return array('error' => $checked['error'] . ' Nothing was saved.');
    }

    $place = ws_assist_made_place($job);

    if (isset($place['error'])) {
        return $place;
    }

    $user_id = (int) $place['actor']['id'];
    $stored = ($place['folder'] > 0)
        ? ws_store_file_in($place['folder'], 0, $checked['name'], $checked['extension'], $bytes, $user_id)
        : ws_store_file_bytes($place['channel'], $checked['name'], $checked['extension'], $bytes, $user_id);

    if (!$stored['ok']) {
        return array('error' => 'The file could not be saved.');
    }

    $file_id = (int) $stored['file_id'];

    // Named in the list first: whoever takes the place over clears it away.
    if (!ws_assist_made_write($job_id, $token, array('file_id' => $file_id))) {
        ws_assist_made_discard($file_id);

        return array('error' => 'Another worker took this step over. Go on.');
    }

    // A file of Files enters the site's translation, a channel's does not.
    if (isset($made['doc']) && !pg_image_editor_canvas_keep($file_id, json_decode((string) json_encode($made['doc'])), $user_id, 'agent', $place['folder'] > 0)) {
        ws_assist_made_discard($file_id);

        return array('error' => 'The layers could not be kept. Nothing was saved.');
    }

    $kept = ws_assist_made_write($job_id, $token, array(
        'token'  => '',
        'name'   => (string) db_value("SELECT name FROM files WHERE id = '" . $file_id . "'"),
        'width'  => (int) $made['width'],
        'height' => (int) $made['height'],
        'alt'    => (string) ($made['alt'] ?? ''),
        'time'   => time(),
    ) + (array) ($made['more'] ?? array()));

    if (!$kept) {
        ws_assist_made_discard($file_id);

        return array('error' => 'Another worker took this step over. Go on.');
    }

    ws_assist_log($job_id, 'made', array('id' => (string) $kept['id'], 'thing' => (string) $kept['kind'], 'file' => $file_id));

    return $kept;
}

/**
 * Takes away a file that never came into the list, with its layers.
 *
 * @param int $file_id
 */
function ws_assist_made_discard($file_id)
{
    pg_picture_load();

    pg_file_versions_delete_file((int) $file_id);
    ws_upload_discard((int) $file_id);
}

/* ---------------------------------------------------------------------------
   Reading and changing
   --------------------------------------------------------------------------- */

/**
 * A thing of the job by its id, as its person may open it now.
 *
 * @param array $config
 * @param array $actor
 * @param mixed $id m1
 * @return array error, or one (the entry), file_id, doc, version
 */
function ws_assist_making_target($config, $actor, $id)
{
    foreach (ws_assist_made_done($config) as $one) {
        if (!is_scalar($id) || ((string) $one['id'] !== trim((string) $id)) || ws_assist_made_closed((int) $one['file_id'], $actor)) {
            continue;
        }

        $doc = ws_canvas_open_doc((int) $one['file_id']);
        $newest = $doc ? pg_file_versions_newest((int) $one['file_id']) : null;

        return ($doc && $newest) ? array('one' => $one, 'file_id' => (int) $one['file_id'], 'doc' => json_decode((string) json_encode($doc), true), 'version' => (int) $newest['version_no'])
            : array('error' => 'Its layers cannot be read any more.');
    }

    return array('error' => 'This job made nothing with that id. A job reads and changes only what it made itself (m1, m2).');
}

/**
 * read_canvas of a job.
 *
 * @param array $config
 * @param array $actor
 * @param array $args made
 * @return array
 */
function ws_assist_making_read($config, $actor, $args)
{
    $target = ws_assist_making_target($config, $actor, $args['made'] ?? '');

    if (isset($target['error'])) {
        return $target;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_times.php');
    $read = ws_ai_times_versions(ws_canvas_ai_read(array('id' => 0, 'file_id' => $target['file_id']), $target['doc']));
    unset($read['message_id'], $read['file']);

    return array('made' => (string) $target['one']['id']) + $read;
}

/**
 * edit_canvas of a job: the windows' operations on a thing it made, kept
 * only once this server has drawn the result and the folder is still open to
 * who the flow runs for.
 *
 * @param array $row
 * @param array $state by reference
 * @param array $job
 * @param array $config
 * @param array $actor
 * @param array $args  made, version, operations
 * @return array
 */
function ws_assist_making_edit($row, &$state, $job, $config, $actor, $args)
{
    $target = ws_assist_making_target($config, $actor, $args['made'] ?? '');

    if (isset($target['error'])) {
        return $target;
    }

    $changed = function ($version) {
        return array('error' => 'The canvas changed since: its newest version is ' . (int) $version . '. Read it again with read_canvas.');
    };

    if ((int) ($args['version'] ?? 0) !== $target['version']) {
        return $changed($target['version']);
    }

    $operations = ws_canvas_ai_operations($args['operations'] ?? null);

    if ($operations === null) {
        return array('error' => 'Write operations as a JSON list of objects, each with its op.');
    }

    $drawings = null;
    $placing = 0;

    if (ws_canvas_ai_drawing_near((int) $row['id'], $operations)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_drawing.php');
        $drawings = ws_canvas_design3d_known((int) $row['id'], $operations);
        $placing = ws_canvas_design3d_count($operations);
    }

    foreach ($operations as $n => $op) {
        // Unsplash's photos stay at their source, where only a browser draws them.
        if (ws_canvas_ai_photo_is($op) && (($op['source'] ?? '') === 'unsplash')) {
            return array('error' => 'Operation ' . (int) $n . ': a job places photos of openverse only. Nothing was changed.');
        }
    }

    // Asked before a photo is downloaded into the folder, and again before
    // the change is written.
    $place = ws_assist_made_place($job);

    if (isset($place['error'])) {
        return $place;
    }

    $folder = (int) db_value("SELECT folder FROM files WHERE id = '" . $target['file_id'] . "'");
    $home = ($place['folder'] > 0) ? $place['folder'] : (int) ws_channel_folder_id($place['channel'], (int) $actor['id'], false);

    if (($folder <= 0) || ($folder !== $home)) {
        return array('error' => 'Somebody moved ' . $target['one']['id'] . ' to another folder, so this job no longer changes it.');
    }

    $photos = ws_canvas_ai_photo_edit_ops($operations, ws_canvas_ai_photo_had($row, $state));

    if ($photos['error'] !== '') {
        return array('error' => $photos['error']);
    }

    $files = ws_assist_making_files($job, $config, $actor);
    // A data layer shows a table's rows: no more than the box may read.
    $tables = (ws_assist_gate($job, '', 'read', 0, array(), 'workspace') !== 'off') ? ws_canvas_data_table_resolver($actor) : function () {
        return null;
    };
    $apply = function ($pictures) use ($target, $photos, $files, $place, $tables, $drawings) {
        return ws_canvas_edit_apply($target['doc'], $photos['operations'], $files['by_href'], ws_canvas_ai_photo_resolver($pictures, $files['by_op']), ws_canvas_chart_channel_tone($place['channel']), $tables, $drawings);
    };
    $pictures = ws_canvas_ai_photo_pictures($photos['found'], false);
    $edited = $apply($pictures);
    $kept = array();
    $laid = array();
    // An edit that does not go through leaves no downloaded photo and no
    // picture of a drawing behind.
    $undo = function ($answer) use (&$kept, &$laid, $row) {
        if ($laid) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_drawing.php');
            ws_assist_drawing_undo($row, $laid);
        }

        foreach ($kept as $file_id) {
            ws_assist_made_discard($file_id);
        }

        return $answer;
    };

    if (($edited['error'] === '') && $photos['found']) {
        $pictures = ws_canvas_ai_photo_pictures($photos['found'], true, $folder, $actor);

        if ($pictures === null) {
            return array('error' => 'A photo could not be downloaded and kept; try again later. Nothing was changed.');
        }

        $kept = array_filter(array_map('intval', array_column($pictures, 'id')));
        $edited = $apply($pictures);
    }

    if ($edited['error'] !== '') {
        return $undo(array('error' => (($edited['index'] >= 0) ? 'Operation ' . $edited['index'] . ': ' : '')
            . (($edited['error'] === 'picture') ? 'The picture is one made in this job (file m1)' . ($files['open'] ? ' or a file of Files, named by file_id or its address.' : '.') : str_replace('draw_3d: message_id, from', 'draw_3d: made, from', ws_canvas_edit_error_text($edited['error'])))));
    }

    $doc = ws_canvas_edit_doc_object($edited['doc']);

    if ($doc !== null) {
        $doc->by = (object) ws_canvas_ai_by(ws_model_running(), null);
    }

    if (($doc === null) || (ws_canvas_doc_json($doc) === '')) {
        return $undo(array('error' => pg_image_editor_canvas_layers_why_text(pg_image_editor_canvas_unkept_why($doc))));
    }

    if ($placing > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_drawing.php');
        $laid = ws_assist_drawing_keep($row, $doc, $placing, $folder, $actor);

        if (isset($laid['error'])) {
            $refused = $laid['error'];
            $laid = array();

            return $undo(array('error' => $refused));
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_drawing.php');
    $known = array_merge(ws_assist_making_sources($target['doc']), ($placing > 0) ? ws_assist_making_sources(json_decode((string) json_encode($doc), true)) : array(), array_column((array) $pictures, 'url'), array_column((array) $pictures, 'src'));
    $png = pg_picture_drawing_render(json_decode((string) json_encode($doc)), $files['path']($known));

    if ($png === '') {
        return $undo(array('error' => ws_assist_making_undrawn($doc, $files['path']($known))));
    }

    $place = ws_assist_made_place($job);

    if (isset($place['error'])) {
        return $undo($place);
    }

    $why = '';

    if (!pg_image_editor_canvas_keep($target['file_id'], $doc, (int) $actor['id'], 'agent', $place['folder'] > 0, $target['version'], $why)) {
        $newest = pg_file_versions_newest($target['file_id']);

        return $undo(($newest && ((int) $newest['version_no'] !== $target['version'])) ? $changed($newest['version_no'])
            : array('error' => 'The canvas was not changed. ' . pg_image_editor_canvas_layers_why_text($why)));
    }

    pg_file_versions_prune($target['file_id']);
    ws_canvas_draw_now(array('id' => 0, 'channel_id' => (int) $job['channel_id'], 'file_id' => $target['file_id']), $png);

    if ($photos['found']) {
        ws_canvas_ai_photo_added($row, $state, count($photos['found']));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_languages.php');
    ws_assist_pl_drew_note((int) $job['id'], (string) $target['one']['id'], $laid['beside'] ?? array());
    ws_assist_log((int) $job['id'], 'made', array('id' => (string) $target['one']['id'], 'thing' => (string) $target['one']['kind'], 'file' => $target['file_id'], 'changed' => 1));
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_empty_frames.php');

    return array('ok' => true, 'made' => (string) $target['one']['id'], 'version' => $target['version'] + 1)
        + ws_canvas_empty_frames_told(count(ws_canvas_empty_frames($doc))) + ($edited['words'] ?? array());
}

/**
 * The addresses of every picture a document holds, in any scene. Pure.
 *
 * @param mixed $doc decoded as arrays
 * @return string[]
 */
function ws_assist_making_sources($doc)
{
    $out = array();

    if (is_array($doc)) {
        array_walk_recursive($doc, function ($value, $key) use (&$out) {
            if (($key === 'src') && is_string($value)) {
                $out[] = $value;
            }
        });
    }

    return $out;
}

/* ---------------------------------------------------------------------------
   The card's part "Made"
   --------------------------------------------------------------------------- */

/**
 * The part "Made" of the cards on a page for one reader: a thing they may
 * not open says that it is there and nothing else of it. One read of the
 * files for all cards.
 *
 * @param array $viewer
 * @param array $configs job id => its config, decoded
 * @return array job id => rows for ws_assist_made_html()
 */
function ws_assist_made_rows($viewer, $configs)
{
    $made = array_filter(array_map('ws_assist_made_done', (array) $configs));
    $ids = array();
    $posts = array();

    foreach ((array) $configs as $job_id => $config) {
        if (!empty($config['posts'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_work.php');
            $posts[$job_id] = ws_assist_work_post_rows($viewer, $config);
        }
    }

    foreach ($made as $list) {
        $ids = array_merge($ids, array_map('intval', array_column($list, 'file_id')));
    }

    if (!$ids) {
        return $posts;
    }

    $ids = array_values(array_unique($ids));
    $refusals = function_exists('pg_files_refusals') ? pg_files_refusals($ids, $viewer) : array_fill_keys($ids, 'unknown');
    $open = array_values(array_diff($ids, array_map('intval', array_keys($refusals))));
    $files = array();

    foreach ($open ? (array) db_items("SELECT id, name, folder FROM files WHERE id IN (" . implode(',', $open) . ")") : array() as $file) {
        $files[(int) $file['id']] = $file + array('edit' => function_exists('pg_folder_edit_access')
            && pg_folder_edit_access((int) $file['folder'], (int) $viewer['id'], (int) $viewer['role']));
    }

    $out = array();

    foreach ($made as $job_id => $list) {
        foreach ($list as $one) {
            $out[$job_id][] = ws_assist_made_row($one, $files[(int) $one['file_id']] ?? null, (string) ($refusals[(int) $one['file_id']] ?? ''));
        }
    }

    foreach ($posts as $job_id => $rows) {
        $out[$job_id] = array_merge($out[$job_id] ?? array(), $rows);
    }

    return $out;
}

/**
 * One made thing as its card shows it. Pure but for lang() and PATH.
 *
 * @param array      $one    the config's entry
 * @param array|null $file   name, edit; null for one the reader may not open
 * @param string     $reason pg_files_refusals()'s
 * @return array title, line, thumb, url, edit, icon
 */
function ws_assist_made_row($one, $file, $reason)
{
    $design = ((string) $one['kind'] === 'design');
    $document = ((string) $one['kind'] === 'document');
    $row = array('icon' => $document ? 'bi-file-earmark-text' : ($design ? 'bi-vector-pen' : 'bi-image'), 'thumb' => '', 'url' => '', 'edit' => '',
        'title' => $document ? lang('A document') : ($design ? lang('A design') : lang('A picture')));

    if (!is_array($file)) {
        return $row + array('line' => in_array($reason, array('missing', 'bin'), true) ? lang('Its file was deleted.') : lang('You may not open its folder.'));
    }

    $url = PATH . encode_url_path((string) $file['name']);

    return array(
        // A canvas file's own name ends in the number that keeps it single.
        'title' => function_exists('pg_row_own_name') ? pg_row_own_name((string) $file['name'], (int) $one['file_id']) : (string) $file['name'],
        'thumb' => $document ? '' : ws_file_thumb_url($url),
        'url'   => $url,
        'edit'  => (!$document && !empty($file['edit'])) ? 'view_folders.php?file=' . (int) $one['file_id'] . '&canvas=1' : '',
        'line'  => $document ? lang('Document') : ($design ? lang('Design') : lang('Picture')) . ' · ' . (int) ($one['width'] ?? 0) . ' × ' . (int) ($one['height'] ?? 0),
    ) + $row;
}

/**
 * The part's markup, '' for nothing made.
 *
 * @param array[] $rows ws_assist_made_rows() of one job
 * @param string  $base the panel's address, ending in /
 * @return string
 */
function ws_assist_made_html($rows, $base)
{
    if (!$rows) {
        return '';
    }

    $html = '';

    foreach ($rows as $row) {
        $side = '';

        if ($row['edit'] !== '') {
            $side = '<a class="pg-button pg-button-ghost pg-button-sm" href="' . h($base . $row['edit']) . '">' . h(lang('Open in Artifact Canvas')) . '</a>';
        } elseif ($row['url'] !== '') {
            $side = '<a class="pg-button pg-button-ghost pg-button-sm" href="' . h($row['url']) . '" target="_blank" rel="noopener">' . h(lang('Open it')) . '</a>';
        }

        $html .= '<div class="pg-card-inner-row ws-assist-row ws-assist-made-row" role="listitem">'
            . (($row['thumb'] !== '')
                ? '<img class="ws-assist-made-thumb" src="' . h($row['thumb']) . '" alt="" width="56" height="40" loading="lazy">'
                : '<span class="pg-icon-tile"><i class="bi ' . h($row['icon']) . '" aria-hidden="true"></i></span>')
            . '<div class="ws-assist-row-text"><strong class="ws-assist-row-title" title="' . h($row['title']) . '">' . h($row['title']) . '</strong>'
            . '<span class="pg-text-meta ws-assist-row-line">' . h($row['line']) . '</span></div>'
            . '<div class="ws-assist-row-side">' . $side . '</div></div>';
    }

    return '<div class="ws-assist-made"><span class="pg-text-meta ws-assist-made-head">' . h(lang('Made')) . '</span>'
        . '<div class="ws-assist-rows" role="list" aria-label="' . h(lang('Made')) . '">' . $html . '</div></div>';
}
