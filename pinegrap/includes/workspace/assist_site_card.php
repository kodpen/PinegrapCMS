<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site Settings card "Assistant jobs in flows" (Assistants
 * and agents): the site's settings for the "Complete with an assistant" box
 * (assist_site.php) as rows of a name, one line of help and the control at
 * the row's end, and the day's count with "Stop all"; and the card "Do not
 * touch", the site's list of records no assistant job changes, with the
 * drawer that edits it. The fields are named ws_assist_* and join
 * the settings form by its id; includes/settings/workspace_assistants.save.php
 * reads them through ws_assist_site_input(). An administrator's cards: for
 * anybody else the fields are drawn disabled and not posted.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The drawer that edits the card "Do not touch". */
define('WS_ASSIST_SITE_NEVER_DRAWER', 'pgset-ws-assist-never');

/**
 * What the two cards show, read once: the settings, the day's count, the
 * "Do not touch" entries with their names as the viewer reads them, and
 * the ready areas an outside assistant may be given.
 *
 * @param array       $viewer
 * @param string|null $form the settings form's id
 * @return array|null null while the jobs' tables are missing
 */
function ws_assist_site_card_values($viewer, $form)
{
    if (!function_exists('ws_assist_ready') || !ws_assist_ready()) {
        return null;
    }

    $areas = array();

    foreach (ws_assist_areas() as $key => $area) {
        if ($area['ready']) {
            $areas[$key] = (string) $area['label'];
        }
    }

    return array(
        'settings' => ws_assist_site_settings(),
        'today'    => ws_assist_site_today(),
        'never'    => ws_assist_site_never_named($viewer),
        'areas'    => $areas,
        'admin'    => ((int) $viewer['role'] === 0),
        'form'     => (string) $form,
    );
}

/**
 * The card's markup. Pure but for lang().
 *
 * @param array $v ws_assist_site_card_values()
 * @return string HTML
 */
function ws_assist_site_card_html($v)
{
    $s = $v['settings'];
    $admin = !empty($v['admin']);
    $off = $admin ? '' : ' disabled';
    $form = h((string) $v['form']);

    $row = function ($id, $name, $line, $control) {
        return '
                    <div class="pg-value-row flex-wrap">
                        <span class="pg-value-row-text" style="flex-basis: 12rem"><label class="pg-value-row-name" for="' . h($id) . '">' . h($name) . '</label><span class="pg-value-row-line" id="' . h($id) . '-help">' . h($line) . '</span></span>
                        ' . $control . '
                    </div>';
    };
    $select = function ($key, $choices) use ($s, $off) {
        $options = '';

        foreach ($choices as $value => $label) {
            $options .= '<option value="' . h($value) . '"' . (((string) $s[$key] === (string) $value) ? ' selected' : '') . '>' . h($label) . '</option>';
        }

        return '<select class="pg-input pg-input-sm w-auto" name="ws_assist_' . $key . '" id="ws_assist_' . $key . '" aria-describedby="ws_assist_' . $key . '-help"' . $off . '>' . $options . '</select>';
    };
    $switch = function ($key) use ($s, $off) {
        return '<input class="pg-switch" type="checkbox" name="ws_assist_' . $key . '" value="1" id="ws_assist_' . $key . '" aria-describedby="ws_assist_' . $key . '-help"' . (!empty($s[$key]) ? ' checked' : '') . $off . '>';
    };
    $number = function ($key, $max, $end = '') use ($s, $off) {
        $input = '<input type="number" inputmode="numeric" min="0" max="' . (int) $max . '" name="ws_assist_' . $key . '" id="ws_assist_' . $key . '" value="' . (int) $s[$key] . '" aria-describedby="ws_assist_' . $key . '-help"' . $off;

        return ($end !== '') ? '<span class="pg-input pg-input-sm w-auto">' . $input . ' size="4"><span class="pg-input-end">' . h($end) . '</span></span>' : $input . ' class="pg-input pg-input-sm w-auto">';
    };

    // The areas an outside assistant may read, shown while "Chosen areas" is.
    $checks = '';

    foreach ((array) $v['areas'] as $key => $label) {
        $checks .= '
                        <span class="d-inline-flex align-items-center gap-2"><input type="checkbox" class="pg-checkbox" name="ws_assist_outside_areas[]" value="' . h($key) . '" id="ws_assist_outside_' . h($key) . '"' . (in_array($key, $s['outside_areas'], true) ? ' checked' : '') . $off . '><label class="pg-text-2" for="ws_assist_outside_' . h($key) . '">' . h($label) . '</label></span>';
    }

    $today = (array) $v['today'];
    $stop = '<button type="submit" name="ws_assist_stop_all" value="1" form="' . $form . '" class="pg-button pg-button-danger pg-button-sm"'
        . (($admin && ((int) ($today['open'] ?? 0) + (int) ($today['carries'] ?? 0) > 0)) ? '' : ' disabled')
        . ' onclick="return confirm(' . h(json_encode(lang('Stop every assistant job of the flows now? What is done stays: changes applied are kept and proposals keep waiting on their cards.'))) . ');">'
        . '<i class="bi bi-stop-circle" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Stop all')) . '</span></button>';

    return '
    <div id="pgset-ws-assist" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 pg-title-section">' . h(lang('Assistant jobs in flows')) . '</div>
            <div class="card-body ws-assist-site">
                ' . ($admin ? '<input type="hidden" name="ws_assist_card" value="1"><input type="hidden" name="ws_assist_outside_card" value="1">' : '') . '
                <div class="d-flex align-items-start gap-3">
                    ' . $switch('on') . '
                    <div><label class="pg-text-2" for="ws_assist_on">' . h(lang('Flows may hand jobs to an assistant')) . '</label>
                    <div class="pg-field-help m-0" id="ws_assist_on-help">' . h(lang('Off, the box "Complete with an assistant" starts no job and leaves by its failed arrow.')) . '</div></div>
                </div>
                <div class="pg-card-inner mt-5">'
        . $row('ws_assist_ceiling', lang('Highest level'), lang('No flow goes past this'), $select('ceiling', array('read' => lang('Reads'), 'propose' => lang('Proposes'), 'apply' => lang('Applies (can be undone)'))))
        . $row('ws_assist_tier3', lang('Jobs that cannot be undone'), lang('Deletion, money, stock, who may open something, where mail goes'), $switch('tier3'))
        . $row('ws_assist_builders', lang('Who may build the box'), lang('A user (role 3) never'), $select('builders', array('managers' => lang('Managers and designers'), 'designers' => lang('Designers only'))))
        . $row('ws_assist_changes_day', lang('Changes a day'), lang('All flows together'), $number('changes_day', WS_ASSIST_SITE_CHANGES_DAY_MAX))
        . $row('ws_assist_ai_share', lang('Pinegrap AI token share'), lang('Flows spend at most this much of the day\'s allowance'), $number('ai_share', 100, '%'))
        . str_replace('<select ', '<select onchange="this.closest(\'.pg-value-row\').nextElementSibling.hidden = (this.value !== \'areas\');" ',
            $row('ws_assist_outside', lang('Content sent to outside assistants'), lang('Claude, model assistants, app agents'), $select('outside', array('all' => lang('Everything the job may read'), 'areas' => lang('Chosen areas'), 'none' => lang('Nothing')))))
        . '
                    <div class="pg-value-row flex-wrap gap-3 ws-assist-site-areas"' . (($s['outside'] === 'areas') ? '' : ' hidden') . ' role="group" aria-label="' . h(lang('Chosen areas')) . '">' . $checks . '
                    </div>
                    <div class="pg-value-row">
                        <span class="pg-value-row-text"><span class="pg-value-row-name">' . h(lang('Today')) . '</span><span class="pg-value-row-line">' . h(ws_assist_site_today_line($today)) . '</span></span>
                        ' . $stop . '
                    </div>
                </div>
                ' . ($admin ? '' : '<div class="pg-field-help">' . h(lang('Only an administrator can change this.')) . '</div>') . '
            </div>
        </div>
    </div>';
}

/**
 * A record of the list as a row: its kind's icon, its name, its kind. Pure
 * but for lang().
 *
 * @param array $entry one of ws_assist_site_never_named()
 * @return string HTML
 */
function ws_assist_never_row_html($entry)
{
    $kinds = array(
        'page'    => array('bi-file-richtext', lang('Page')),
        'form'    => array('bi-ui-checks', lang('Form')),
        'product' => array('bi-box-seam', lang('Product')),
        'file'    => array('bi-file-earmark', lang('File')),
    );
    $kind = $kinds[$entry['type']] ?? array('bi-lock', '');

    return '
                    <div class="pg-value-row"><span class="pg-icon-tile pg-tone-gray" aria-hidden="true"><i class="bi ' . $kind[0] . '"></i></span>'
        . '<span class="pg-value-row-text"><span class="pg-value-row-name">' . h($entry['label']) . '</span>' . (($kind[1] !== '') ? '<span class="pg-value-row-line">' . h($kind[1]) . '</span>' : '') . '</span></div>';
}

/**
 * The card "Do not touch": what the site's list does and who may add to it,
 * its records, five of them, and Edit. Pure but for lang().
 *
 * @param array  $v    ws_assist_site_card_values() (keeper added: the Site
 *                     keeper is offered here)
 * @param string $all  set to every row when the list is cut, '' otherwise
 * @return string HTML
 */
function ws_assist_never_card_html($v, &$all = '')
{
    $all = '';
    $rows = array_map('ws_assist_never_row_html', array_values((array) $v['never']));
    $help = !empty($v['keeper'])
        ? lang('The assistant jobs of flows and the Site keeper read these records and never change them. A flow\'s box and a duty of the Site keeper can only add to this list.')
        : lang('The assistant jobs of flows read these records and never change them. A flow\'s box can only add to this list.');

    if (count($rows) > 5) {
        $all = '<div class="pg-card-inner">' . implode('', $rows) . '</div>';
    }

    return '
    <div id="pgset-ws-never" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 pg-title-section">' . h(lang('Do not touch')) . '</div>
            <div class="card-body">
                <div class="d-flex align-items-start justify-content-between gap-3 mb-3">
                    <p class="pg-text-2 fg-secondary mb-0">' . h($help) . '</p>
                    ' . (!empty($v['admin']) ? '<button type="button" class="pg-button pg-button-quiet pg-button-sm flex-shrink-0" data-bs-toggle="drawer" data-bs-target="#' . WS_ASSIST_SITE_NEVER_DRAWER . '" aria-controls="' . WS_ASSIST_SITE_NEVER_DRAWER . '">' . h(lang('Edit')) . '</button>' : '') . '
                </div>
                <div class="pg-card-inner">' . ($rows ? implode('', array_slice($rows, 0, 5)) : '<div class="pg-value-row pg-text-meta">' . h(lang('No record yet')) . '</div>') . '
                </div>
                ' . ws_assistants_show_all_html('ws-never', count($rows)) . '
                ' . (!empty($v['admin']) ? '' : '<div class="pg-field-help">' . h(lang('Only an administrator can change this.')) . '</div>') . '
            </div>
        </div>
    </div>';
}

/**
 * The folded row of "Do not touch": how many records are on it. Pure but
 * for lang().
 *
 * @param int $count
 * @return array line, pill, attention
 */
function ws_assistants_fold_never($count)
{
    $count = (int) $count;

    if ($count === 0) {
        $line = lang('No record yet');
    } elseif ($count === 1) {
        $line = lang('1 record is read and never changed');
    } else {
        $line = lang(array('string' => '{var:1} records are read and never changed', 'vars' => $count));
    }

    return array('line' => $line, 'pill' => null, 'attention' => false);
}

/**
 * The drawer "Do not touch": the site's entries, each a ticked box (untick
 * to take it off), and a search field adding a page, form, product or file
 * by its name. Its fields join the settings form; Save in its foot saves
 * the pane.
 *
 * @param array $v         ws_assist_site_card_values()
 * @param bool  $in_dialog
 * @return string HTML
 */
function ws_settings_assist_never_drawer($v, $in_dialog)
{
    $form = h((string) $v['form']);
    $rows = '';
    $was = array();

    foreach ((array) $v['never'] as $index => $entry) {
        $was[] = $entry['type'] . ':' . (int) $entry['id'];
        $rows .= '
                        <div class="pg-value-row"><input type="checkbox" class="pg-checkbox" form="' . $form . '" name="ws_assist_never[]" value="' . h($entry['type'] . ':' . (int) $entry['id']) . '" id="ws_assist_never_' . (int) $index . '" checked>'
            . '<label class="pg-value-row-text pg-text-2" for="ws_assist_never_' . (int) $index . '">' . h($entry['label']) . '</label></div>';
    }

    $body = '
                    <input type="hidden" form="' . $form . '" name="ws_assist_never_list" value="1">
                    <input type="hidden" form="' . $form . '" name="ws_assist_never[]" value="' . h('was:' . implode(',', $was)) . '">
                    <p class="pg-field-help mt-0">' . h(lang('No assistant job changes these records, whatever its box allows; they are still read.')) . '</p>
                    <div class="pg-card-inner mb-5">' . (($rows !== '') ? $rows : '<div class="pg-value-row pg-text-meta">' . h(lang('No record yet')) . '</div>') . '
                    </div>
                    <label class="pg-field-label" for="ws_assist_never_add">' . h(lang('Add a record')) . '</label>
                    <select class="pg-input" form="' . $form . '" name="ws_assist_never_add" id="ws_assist_never_add" data-pg-combobox data-pg-source="workspace_assist_find.php" data-pg-min-length="2" data-placeholder="' . h(lang('Search pages, forms, products and files')) . '"><option value=""></option></select>' . pg_fields_script() . '
                    <div class="pg-field-help">' . h(lang('Untick a record to take it off the list; Save keeps the change.')) . '</div>';

    return pg_settings_drawer(WS_ASSIST_SITE_NEVER_DRAWER, h(lang('Do not touch')), $body, $in_dialog,
        '<button type="submit" form="' . $form . '" class="pg-button pg-button-fill pg-button-sm">' . h(lang('Save')) . '</button>');
}

/**
 * Writes what the card posted, when it differs from what is stored, and
 * logs it. Returns the sentence to warn with, '' when all went well.
 *
 * @param array $settings ws_assist_site_input()
 * @return string
 */
function ws_assist_site_card_save($settings)
{
    if ($settings === ws_assist_site_settings()) {
        return '';
    }

    if (!ws_assist_site_save($settings)) {
        return lang('The settings of the assistant jobs could not be saved.');
    }

    log_activity(lang('the settings of the assistant jobs in flows were changed'), (string) ($_SESSION['sessionusername'] ?? ''));

    return '';
}

/**
 * The card's folded row: whether jobs run, and the day so far. Pure but
 * for lang().
 *
 * @param array $settings ws_assist_site_normalize()
 * @param array $today    ws_assist_site_today()
 * @return array line, pill, attention
 */
function ws_assistants_fold_assist($settings, $today)
{
    if (empty($settings['on'])) {
        return array('line' => lang('No flow starts an assistant\'s job'), 'pill' => array(lang('Off'), 'pg-tone-gray'), 'attention' => false);
    }

    $open = (int) ($today['open'] ?? 0);

    return array('line' => ws_assist_site_today_line($today), 'pill' => ($open > 0) ? array(lang(array('string' => '{var:1} open', 'vars' => $open)), 'pg-tone-blue') : null, 'attention' => false);
}
