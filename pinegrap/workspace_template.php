<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the screen a channel template is written on: what the pickers
 * show (name, description, icon, colour), the channel it suggests (who can
 * see it, the department), the summary, the pinned message and the welcome,
 * and its tasks and notes. ?id= opens one of the site's templates, ?copy= a
 * copy of any template (the built-in ones are changed that way), ?channel= a
 * draft taken from a channel, which is kept only once it is saved. The tasks
 * and notes are drawn by assets/js/workspace_templates.js and posted as JSON
 * in the body field; includes/workspace/templates.php checks and keeps them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

$viewer = ws_screen_gate($user);

if (!ws_templates_ready()) {
    output_error(lang('The workspace is not installed yet: the database has to be updated first.'));
}

if (!ws_can_write_templates($viewer)) {
    log_activity(lang('access denied to the workspace templates'), $_SESSION['sessionusername'] ?? '');
    output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

include_once('liveform.class.php');
$liveform = new liveform('workspace_template');

$self_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace_template.php';
$settings_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_settings_workspace_link('ws-templates');

$template = null;
$body_json = '';
$draft_from = '';
// The channel a draft was taken from: Back and Cancel return there, also
// after a refused Save (the form carries it as from_channel).
$from_channel = 0;

if ($_POST) {
    validate_token_field();

    // Every field of the form is one value. One posted as an array counts as
    // not given: (int) read an array id as 1 and saved over that template,
    // (string) wrote "Array" into the text fields.
    pg_request_single_values(array('id', 'name', 'description', 'icon', 'color', 'kind', 'department_id', 'summary', 'pinned', 'welcome', 'body', 'from_channel'));

    $from_channel = ((int) ($_POST['id'] ?? 0) === 0) ? (int) ($_POST['from_channel'] ?? 0) : 0;

    $data = array(
        'id'            => (int) ($_POST['id'] ?? 0),
        'name'          => (string) ($_POST['name'] ?? ''),
        'description'   => (string) ($_POST['description'] ?? ''),
        'icon'          => (string) ($_POST['icon'] ?? ''),
        'color'         => (int) ($_POST['color'] ?? 0),
        'kind'          => (string) ($_POST['kind'] ?? 'public'),
        'department_id' => (int) ($_POST['department_id'] ?? 0),
        'summary'       => (string) ($_POST['summary'] ?? ''),
        'pinned'        => (string) ($_POST['pinned'] ?? ''),
        'welcome'       => (string) ($_POST['welcome'] ?? ''),
        'body'          => (string) ($_POST['body'] ?? ''),
    );

    $saved = ws_template_save($viewer, $data);

    if ($saved['ok']) {
        $liveform->add_notice(lang(array('string' => 'The template was saved: {var:1}.', 'vars' => h(trim($data['name'])))));
        go($self_url . '?id=' . (int) $saved['id']);
    }

    $liveform->add_error($saved['error']);

    // Shown again as it was sent, the tasks and notes included, so nothing
    // typed is lost to a refusal.
    $current = ($data['id'] > 0) ? ws_template($data['id']) : null;
    $template = ws_template_normalise(array_merge($data, array(
        'id'   => $current ? (int) $current['id'] : 0,
        'uses' => $current ? (int) $current['uses'] : 0,
        'body' => '',
    )));
    $body_json = $data['body'];
} elseif (is_string($_GET['id'] ?? null) && ((int) $_GET['id'] > 0)) {
    $template = ws_template((int) $_GET['id']);

    if (!$template) {
        output_error(lang('That template could not be found.') . ' <a href="' . h($settings_url) . '">' . lang('Back') . '</a>');
    }
} elseif (is_string($_GET['copy'] ?? null) && ($_GET['copy'] !== '')) {
    $source = ws_template($_GET['copy']);

    if (!$source) {
        output_error(lang('That template could not be found.') . ' <a href="' . h($settings_url) . '">' . lang('Back') . '</a>');
    }

    $template = array_merge($source, array(
        'id'       => 0,
        'builtin'  => false,
        'name'     => mb_substr(lang(array('string' => '{var:1} (copy)', 'vars' => $source['name'])), 0, 100),
        'uses'     => 0,
        'archived' => false,
    ));
} elseif (is_string($_GET['channel'] ?? null) && ((int) $_GET['channel'] > 0)) {
    $channel = ws_channel((int) $_GET['channel']);

    if (!$channel || !ws_can_read_channel($viewer, $channel)) {
        output_error(lang('That channel could not be found.') . ' <a href="' . h($settings_url) . '">' . lang('Back') . '</a>');
    }

    $template = ws_template_from_channel($viewer, $channel);
    $draft_from = (string) $channel['name'];
    $from_channel = (int) $channel['id'];
}

if ($template === null) {
    $template = ws_template_normalise(array('id' => 0, 'kind' => 'public'));
}

if ($body_json === '') {
    $body_json = json_encode($template['body'], JSON_UNESCAPED_UNICODE);
}

$is_new = ((int) $template['id'] === 0);
$back_url = ws_template_back_url($is_new ? $from_channel : 0, OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/');
$back_title = lang('Channel templates');

if ($is_new && ($from_channel > 0)) {
    $back_channel = ws_channel($from_channel);
    $back_title = ($back_channel && ws_can_read_channel($viewer, $back_channel)) ? '#' . (string) $back_channel['name'] : lang('Back');
}

// The choices of the form.
$color_options = '<option value="0">' . h(lang('No colour')) . '</option>';

foreach (ws_palette() as $place => $color) {
    $color_options .= '<option value="' . (int) $place . '"' . (((int) $template['color'] === (int) $place) ? ' selected' : '') . '>' . h($color[1]) . '</option>';
}

$department_options = '<option value="0">' . h(lang('No department')) . '</option>';
$departments_js = array();

// An archived department, or a person who left the team, is offered only
// when the template or one of its tasks holds it, marked, so a plain Save
// keeps the stored choice instead of "No department" or "creator".
$all_departments = ws_departments(false, true);
$team_members = ws_team_members();
// After a refused Save the tasks are only in the posted JSON.
$kept_body = json_decode($body_json, true);
$kept = ws_template_kept_choices(array_merge($template, array('body' => is_array($kept_body) ? $kept_body : $template['body'])), $all_departments, array_map(function ($person) {
    return (int) $person['id'];
}, $team_members));

foreach ($all_departments as $department) {
    $department_name = (string) $department['name'];

    if ($department['archived']) {
        if (!in_array((int) $department['id'], $kept['department_ids'], true)) {
            continue;
        }

        $department_name .= ' ' . lang('(archived)');
    }

    $department_options .= '<option value="' . (int) $department['id'] . '"' . (((int) $template['department_id'] === (int) $department['id']) ? ' selected' : '') . '>' . h($department_name) . '</option>';
    $departments_js[] = array('id' => (int) $department['id'], 'name' => $department_name);
}

$people_js = array();

foreach ($team_members as $person) {
    $people_js[] = array('id' => (int) $person['id'], 'name' => (string) $person['name']);
}

foreach ($kept['user_ids'] as $kept_user_id) {
    $kept_name = ws_person_name($kept_user_id);

    if ($kept_name === '') {
        $kept_name = lang('User') . ' #' . $kept_user_id;
    }

    $people_js[] = array('id' => $kept_user_id, 'name' => $kept_name . ' ' . lang('(no longer in the team)'));
}

$kind_radio = function ($value, $label, $help) use ($template) {
    return '
        <div class="form-field">
            <input class="radio" type="radio" name="kind" id="ws_tpl_kind_' . h($value) . '" value="' . h($value) . '"' . (($template['kind'] === $value) ? ' checked' : '') . '>
            <label class="" for="ws_tpl_kind_' . h($value) . '">' . h($label) . '</label>
            <div class="pg-field-help mt-0">' . h($help) . '</div>
        </div>';
};

// The names of the tags in the three texts, for the writing box to show
// them as chips (the channel summary does the same, ws_channel_detail()).
$labels = array();
$tokens = ws_tokens($template['summary'] . "\n" . $template['pinned'] . "\n" . $template['welcome']);
$refs = ws_refs_resolve($viewer, $tokens);

foreach ($tokens as $token) {
    $key = $token['type'] . ':' . $token['id'];

    if (isset($refs[$key])) {
        $labels['<' . $token['sigil'] . $key . '>'] = $refs[$key]['label'];
    }
}

// What the script draws the tasks and notes from.
$editor_data = json_encode(array(
    'departments' => $departments_js,
    'people'      => $people_js,
    'priorities'  => ws_task_priorities(),
    'labels'      => (object) $labels,
), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

// The board columns the template carries: listed, not edited here; the
// body field keeps them as they came.
$column_rows = ws_template_columns_rows(is_array($kept_body) ? ($kept_body['columns'] ?? array()) : ($template['body']['columns'] ?? array()), ws_task_statuses());
$columns_card = '';

if (!empty($column_rows)) {
    $column_items = '';

    foreach ($column_rows as $row) {
        $column_items .= '<li class="d-flex align-items-center gap-3"><span class="ws-stage-chip" title="' . h($row['name']) . '"><span class="ws-cb-dot ws-cb-tone-' . h($row['tone']) . '"></span><span class="ws-stage-chip-name">' . h($row['name']) . '</span></span>' . (($row['line'] !== '') ? '<span class="small fg-secondary">' . h($row['line']) . '</span>' : '') . '</li>';
    }

    $columns_card = '
            <div class="card mb-7">
                <div class="card-header d-flex align-items-center gap-3">
                    <h2 class="h6 mb-0 ws-grow"><i class="bi bi-layout-three-columns me-1" aria-hidden="true"></i>' . h(lang('Board columns')) . '</h2>
                </div>
                <div class="card-body">
                    <p class="small fg-secondary">' . h(lang('A channel made from the template gets these columns on its Board tab; a board that already has columns of its own keeps them. They are changed on the board of a channel.')) . '</p>
                    <ul class="ws-tpl-columns list-unstyled d-flex flex-column gap-2 mb-0">' . $column_items . '</ul>
                </div>
            </div>
';
}

$counts = lang(array('string' => '{var:1} task{suffix:1} · {var:2} note{suffix:2}', 'vars' => array(count($template['body']['tasks']), count($template['body']['notes'])), 'suffix' => array((count($template['body']['tasks']) === 1) ? '' : 's', (count($template['body']['notes']) === 1) ? '' : 's')));
$icon = ($template['icon'] !== '') ? $template['icon'] : 'bi-layout-text-window';
$hex = ws_palette_hex($template['color']);

echo
pg_page_shell([
        'title' => $is_new ? lang('New channel template') : lang('Channel template'),
        'extra classes' => 'workspace workspace_template',
        'icon' => 'workspace',
        'heading' => $is_new ? lang('New channel template') : lang('Channel template'),
        'heading_description' => lang('The tasks, notes and texts a channel is set up with.'),
        'cancel' => array('enable' => 'true', 'url' => $back_url, 'title' => $back_title),
        'breadcrumb' => array(
            array('label' => lang('Channel templates'), 'url' => ws_template_back_url(0, OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/')),
            array('label' => $is_new ? lang('New channel template') : lang('Channel template')),
        ),
    ]) . '
<main id="content" class="container-fluid p-0">
<div class="ws-shell">
<div class="ws-shell-main">
    ' . ws_screen_messages($liveform) . '
    ' . (($draft_from !== '') ? '<div class="alert theme-info small">' . h(lang(array('string' => 'A draft made from #{var:1}: its open tasks, the notes shared in it, its summary and its pinned message. Nothing is kept until it is saved.', 'vars' => $draft_from))) . '</div>' : '') . '
    <form method="post" action="' . h($self_url) . '" id="ws-template-form" class="row g-7">
        ' . get_token_field() . '
        <input type="hidden" name="id" value="' . (int) $template['id'] . '">
        ' . ((($from_channel > 0) && $is_new) ? '<input type="hidden" name="from_channel" value="' . (int) $from_channel . '">' : '') . '
        <input type="hidden" name="body" id="ws-template-body" value="' . h($body_json) . '">

        <div class="col-12 lg:col-8 2xl:col-9 order-1">
            <div class="card mb-7">
                <div class="card-header"><h2 class="h6 mb-0"><i class="bi bi-card-heading me-1" aria-hidden="true"></i>' . h(lang('The template')) . '</h2></div>
                <div class="card-body">
                    <div class="row g-5">
                        <div class="col-12 md:col-6">
                            <label class="pg-field-label" for="ws_tpl_name">' . h(lang('Name')) . '</label>
                            <input class="pg-input" type="text" name="name" id="ws_tpl_name" maxlength="100" required value="' . h($template['name']) . '">
                        </div>
                        <div class="col-12 md:col-6">
                            <label class="pg-field-label" for="ws_tpl_description">' . h(lang('Description')) . '</label>
                            <input class="pg-input" type="text" name="description" id="ws_tpl_description" maxlength="255" value="' . h($template['description']) . '">
                        </div>
                        <div class="col-12 md:col-4">
                            <label class="pg-field-label" for="ws_tpl_icon">' . h(lang('Icon')) . '</label>
                            <label class="pg-input">
                                <i class="bi ' . h($icon) . '" id="ws_tpl_icon_preview" aria-hidden="true"></i>
                                <input type="text" name="icon" id="ws_tpl_icon" maxlength="40" placeholder="bi-briefcase" value="' . h($template['icon']) . '">
                            </label>
                            <div class="pg-field-help">' . h(lang('A Bootstrap Icons class, such as bi-briefcase.')) . ' ' . h(lang('A channel made from the template takes the icon only when it is one of the channel icons.')) . '</div>
                        </div>
                        <div class="col-12 md:col-4">
                            <label class="pg-field-label" for="ws_tpl_color">' . h(lang('Colour')) . '</label>
                            <select class="pg-input" name="color" id="ws_tpl_color">' . $color_options . '</select>
                        </div>
                        <div class="col-12 md:col-4">
                            <label class="pg-field-label" for="ws_tpl_department">' . h(lang('Department')) . '</label>
                            <select class="pg-input" name="department_id" id="ws_tpl_department">' . $department_options . '</select>
                            <div class="pg-field-help">' . h(lang('Suggested for the channel; a task given to the lead of the department goes to its lead.')) . '</div>
                        </div>
                        <div class="col-12">
                            <div class="pg-field-label">' . h(lang('Who can see it')) . '</div>
                            ' . $kind_radio('public', lang('Everyone in the team'), lang('Everyone in the team can find it, read it and join it.')) . '
                            ' . $kind_radio('private', lang('Private'), lang('Only the people invited see it. The owner can open it to everyone later.')) . '
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-7">
                <div class="card-header"><h2 class="h6 mb-0"><i class="bi bi-chat-left-text me-1" aria-hidden="true"></i>' . h(lang('Texts of the channel')) . '</h2></div>
                <div class="card-body">
                    <div class="mb-5">
                        <label class="pg-field-label" for="ws_tpl_summary">' . h(lang('Summary')) . '</label>
                        <textarea class="pg-input" name="summary" id="ws_tpl_summary" rows="4" data-ws-rich>' . h($template['summary']) . '</textarea>
                        <div class="pg-field-help">' . h(lang('Written into the channel\'s summary when it has none yet.')) . '</div>
                    </div>
                    <div class="mb-5">
                        <label class="pg-field-label" for="ws_tpl_pinned">' . h(lang('Pinned message')) . '</label>
                        <textarea class="pg-input" name="pinned" id="ws_tpl_pinned" rows="3" data-ws-rich>' . h($template['pinned']) . '</textarea>
                        <div class="pg-field-help">' . h(lang('Posted and pinned to the top of the channel when nothing is pinned there yet.')) . '</div>
                    </div>
                    <div>
                        <label class="pg-field-label" for="ws_tpl_welcome">' . h(lang('Welcome message')) . '</label>
                        <textarea class="pg-input" name="welcome" id="ws_tpl_welcome" rows="3" data-ws-rich>' . h($template['welcome']) . '</textarea>
                        <div class="pg-field-help">' . h(lang('The first message of a channel made from the template; left empty, there is none.')) . '</div>
                    </div>
                </div>
            </div>

' . $columns_card . '
            <div class="card mb-7">
                <div class="card-header d-flex align-items-center gap-3">
                    <h2 class="h6 mb-0 ws-grow"><i class="bi bi-check2-square me-1" aria-hidden="true"></i>' . h(lang('Tasks')) . '</h2>
                </div>
                <div class="card-body">
                    <p class="small fg-secondary">' . h(lang('Days are counted in calendar days from the day the template is applied; 0 is that day.')) . '</p>
                    <div id="ws-template-tasks" class="ws-tpl-list"><div class="ws-empty">' . h(lang('Loading…')) . '</div></div>
                </div>
            </div>

            <div class="card mb-7">
                <div class="card-header d-flex align-items-center gap-3">
                    <h2 class="h6 mb-0 ws-grow"><i class="bi bi-journal-text me-1" aria-hidden="true"></i>' . h(lang('Notes')) . '</h2>
                </div>
                <div class="card-body">
                    <p class="small fg-secondary">' . h(lang('Each note is written as the notes of whoever applies the template and shared in the channel.')) . '</p>
                    <div id="ws-template-notes" class="ws-tpl-list"><div class="ws-empty">' . h(lang('Loading…')) . '</div></div>
                </div>
            </div>
        </div>

        <div class="col-12 lg:col-4 2xl:col-3 order-2">
            <div class="position-sticky" style="top:3.3rem;">
                <div class="card mb-7">
                    <div class="card-body">
                        <div class="ws-tpl-row border-0 p-0">
                            <span class="ws-tpl-icon"' . (($hex !== '') ? ' style="background:' . h($hex) . '"' : '') . '><i class="bi ' . h($icon) . '" aria-hidden="true"></i></span>
                            <div class="ws-grow">
                                <div class="fw-semibold">' . h(($template['name'] !== '') ? $template['name'] : lang('New channel template')) . '</div>
                                <div class="small fg-secondary">' . h($counts) . '</div>
                            </div>
                        </div>
                        ' . (!$is_new ? '<hr><div class="small fg-secondary">' . h(lang(array('string' => 'used {var:1} time{suffix:1}', 'vars' => (int) $template['uses'], 'suffix' => ((int) $template['uses'] === 1) ? '' : 's'))) . '</div>' : '') . '
                        ' . (!empty($template['archived']) ? '<div class="mt-3"><span class="badge theme-secondary">' . h(lang('In the archive')) . '</span></div>' : '') . '
                    </div>
                </div>
            </div>
        </div>

        <!-- Sticky on the column, not the nav: a sticky box travels only
             inside its parent, and the row (the form) is as tall as the page. -->
        <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
            <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                <a class="pg-button pg-button-ghost pg-button-sm" href="' . h($back_url) . '">' . h(lang('Cancel')) . '</a>
                <button type="submit" name="submit_save" value="Save" class="pg-button pg-button-fill pg-button-sm"><i class="bi bi-check2" aria-hidden="true"></i>' . h(lang('Save the template')) . '</button>
            </nav>
        </div>
    </form>
    <script type="application/json" id="ws-template-data">' . $editor_data . '</script>
</div>
</div>
</main>
' . ws_screen_assets($viewer, 'template') .
output_footer();

$liveform->remove_form();
