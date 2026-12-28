<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Data tables of an account that is deleted. A table opens only while its
 * owner is on the team, so before an account goes each of its tables gets an
 * answer: handed over to a new owner, or deleted. Edit User, the users list
 * and the API ask the same and delete nothing until every table has its
 * answer. Tables left by accounts deleted earlier are listed on the Data
 * screen with the same choices.
 *
 * A table that belongs to a channel is the channel's and is not asked about;
 * one in the bin is left to the bin.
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
 * Loads the Workspace's functions, which hold the tables.
 *
 * @return bool false while the site has no tables
 */
function pg_user_tables_ready()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');

    return pg_user_ws_load() && ws_wtables_ready();
}

/**
 * The tables that need an answer before these accounts are deleted, the
 * latest changed first.
 *
 * @param int[] $user_ids
 * @return array[] table id => id, user_id, name, row_count, updated_at,
 *                 people, channels, site, pages (pg_user_tables_shape())
 */
function pg_user_tables_left(array $user_ids)
{
    $ids = array_filter(array_map('intval', $user_ids));

    if (!$ids || !pg_user_tables_ready()) {
        return array();
    }

    return pg_user_tables_read('(' . implode(' OR ', array_map(function ($id) {
        return '(' . ws_wtable_own_sql($id) . ')';
    }, $ids)) . ')');
}

/**
 * The condition on ws_wtables for a table whose owner's account is no longer
 * there and that belongs to no channel.
 *
 * @return string
 */
function pg_user_tables_gone_where()
{
    // The ways a table has no home, asked without its owner.
    $own = preg_replace("/^user_id = '0'/", '1 = 1', ws_wtable_own_sql(0));

    return $own . " AND NOT EXISTS (SELECT 1 FROM user u WHERE u.user_id = ws_wtables.user_id)";
}

/**
 * The tables left by accounts deleted earlier.
 *
 * @return array[] as pg_user_tables_left()
 */
function pg_user_tables_gone()
{
    return pg_user_tables_ready() ? pg_user_tables_read(pg_user_tables_gone_where()) : array();
}

/**
 * @return int how many tables were left by accounts deleted earlier
 */
function pg_user_tables_gone_count()
{
    return pg_user_tables_ready() ? (int) db_value("SELECT COUNT(*) FROM ws_wtables WHERE deleted_at = 0 AND " . pg_user_tables_gone_where()) : 0;
}

/**
 * Reads tables with what would go with each: the shares that reach somebody,
 * and the pages that show it.
 *
 * @param string $where on ws_wtables
 * @return array[]
 */
function pg_user_tables_read($where)
{
    $rows = array();

    foreach ((array) db_items("SELECT * FROM ws_wtables WHERE deleted_at = 0 AND " . $where . " ORDER BY updated_at DESC, id DESC") as $row) {
        $rows[(int) $row['id']] = $row;
    }

    if (!$rows) {
        return array();
    }

    $shares = (array) db_items("SELECT s.table_id, s.target_type, c.name AS channel
        FROM ws_wtable_shares s
        LEFT JOIN ws_channels c ON s.target_type = 'channel' AND c.id = s.target_id
        LEFT JOIN user u ON s.target_type = 'user' AND u.user_id = s.target_id
        WHERE s.table_id IN (" . implode(',', array_keys($rows)) . ") AND (c.id IS NOT NULL OR u.user_id IS NOT NULL)
        ORDER BY c.name");

    return pg_user_tables_shape($rows, $shares, pg_user_tables_pages(array_keys($rows)));
}

/**
 * The pages that show each table in a Data widget, by name.
 *
 * @param int[] $table_ids
 * @return array table id => page names
 */
function pg_user_tables_pages(array $table_ids)
{
    $widgets = array();

    foreach ((array) db_items("SELECT id, system_region_config FROM shared_components WHERE system_region_config LIKE '%\"data\\_view\"%'") as $row) {
        $config = json_decode((string) $row['system_region_config'], true);
        $table_id = (is_array($config) && is_numeric($config['table'] ?? null)) ? (int) $config['table'] : 0;

        if (in_array($table_id, $table_ids, true)) {
            $widgets[(int) $row['id']] = $table_id;
        }
    }

    $pages = array();

    foreach ($widgets ? pg_shared_component_usage(array_keys($widgets)) : array() as $widget_id => $places) {
        foreach ($places as $place) {
            if (empty($place['binned']) && ((string) $place['page_name'] !== '')) {
                $pages[$widgets[(int) $widget_id]][(string) $place['page_name']] = (string) $place['page_name'];
            }
        }
    }

    return array_map('array_values', $pages);
}

/**
 * The rows as the question reads them. Pure.
 *
 * @param array[] $rows   table id => ws_wtables row
 * @param array[] $shares table_id, target_type, channel
 * @param array   $pages  table id => page names
 * @return array[] table id => id, user_id, name, row_count, updated_at, people
 *                 (how many it is shared with), channels (names), site (a
 *                 visitor or a member reaches it on the site), pages
 */
function pg_user_tables_shape(array $rows, array $shares, array $pages)
{
    $out = array();

    foreach ($rows as $id => $row) {
        $out[(int) $id] = array(
            'id'         => (int) $id,
            'user_id'    => (int) $row['user_id'],
            'name'       => (string) $row['name'],
            'row_count'  => (int) $row['row_count'],
            'updated_at' => (int) $row['updated_at'],
            'people'     => 0,
            'channels'   => array(),
            'site'       => ((int) ($row['site_view'] ?? 0) + (int) ($row['site_add'] ?? 0) + (int) ($row['site_update'] ?? 0) + (int) ($row['site_delete'] ?? 0)) > 0,
            'pages'      => (array) ($pages[$id] ?? array()),
        );
    }

    foreach ($shares as $share) {
        $id = (int) $share['table_id'];

        if (!isset($out[$id])) {
            continue;
        }

        if ((string) $share['target_type'] === 'channel') {
            $out[$id]['channels'][] = (string) $share['channel'];
        } else {
            $out[$id]['people']++;
        }
    }

    return $out;
}

/**
 * Whether others lose something with the table: it is shared, or the site
 * uses it. Its Delete then needs a tick of its own. Pure.
 *
 * @param array $table a row of pg_user_tables_shape()
 * @return bool
 */
function pg_user_tables_reaches(array $table)
{
    return ($table['people'] > 0) || $table['channels'] || $table['site'] || $table['pages'];
}

/**
 * What goes with a table when it is deleted, in words, '' for a private one.
 * Plain text. Pure.
 *
 * @param array $table
 * @return string
 */
function pg_user_tables_reach_text(array $table)
{
    $parts = array();

    if ($table['people'] > 0) {
        $parts[] = ($table['people'] === 1)
            ? lang('Shared with 1 person')
            : lang(array('string' => 'Shared with {var:1} people', 'vars' => pg_format_number($table['people'], 0)));
    }

    if ($table['channels']) {
        $parts[] = lang(array('string' => 'Shared in {var:1}', 'vars' => implode(', ', array_map(function ($name) {
            return '#' . $name;
        }, $table['channels']))));
    }

    if ($table['pages']) {
        $parts[] = lang(array('string' => 'Shown on the site: {var:1}', 'vars' => implode(', ', $table['pages'])));
    } elseif ($table['site']) {
        $parts[] = lang('Open on the site');
    }

    return implode(' · ', $parts);
}

/**
 * Who may get a table: the members of the team with the role Manager or
 * above, the person who deletes included.
 *
 * @param int[] $without the accounts that are being deleted
 * @return string[] user id => name
 */
function pg_user_tables_takers(array $without)
{
    return pg_user_tables_ready() ? pg_user_tables_takers_of(ws_team_members(), $without) : array();
}

/**
 * The same from the team's people. Pure.
 *
 * @param array[] $team    ws_team_members()
 * @param int[]   $without
 * @return string[] user id => name
 */
function pg_user_tables_takers_of(array $team, array $without)
{
    $without = array_map('intval', $without);
    $takers = array();

    foreach ($team as $person) {
        if (((int) $person['role'] <= 2) && !in_array((int) $person['id'], $without, true)) {
            $takers[(int) $person['id']] = (string) $person['name'];
        }
    }

    return $takers;
}

/**
 * Reads the answer for the tables. Pure.
 *
 * @param array[] $tables pg_user_tables_left()
 * @param array   $takers pg_user_tables_takers()
 * @param mixed   $given  table id => hand_over | delete
 * @param mixed   $to     the new owner's id
 * @param mixed   $sure   table id => '1', the tick of a Delete that others feel
 * @return array hand_over (ids), delete (ids), to, missing (ids without an
 *               answer), unsure (ids whose Delete lacks its tick), no_taker
 *               (bool), ok (bool)
 */
function pg_user_tables_answer(array $tables, array $takers, $given, $to, $sure)
{
    $given = is_array($given) ? $given : array();
    $sure = is_array($sure) ? $sure : array();
    $to = is_scalar($to) ? (int) $to : 0;
    $answer = array('hand_over' => array(), 'delete' => array(), 'to' => isset($takers[$to]) ? $to : 0, 'missing' => array(), 'unsure' => array());

    foreach ($tables as $id => $table) {
        $choice = $given[$id] ?? '';

        if ($choice === 'hand_over') {
            $answer['hand_over'][] = (int) $id;
        } elseif ($choice === 'delete') {
            $answer['delete'][] = (int) $id;

            if (pg_user_tables_reaches($table) && (($sure[$id] ?? '') !== '1')) {
                $answer['unsure'][] = (int) $id;
            }
        } else {
            $answer['missing'][] = (int) $id;
        }
    }

    $answer['no_taker'] = $answer['hand_over'] && ($answer['to'] === 0);
    $answer['ok'] = !$answer['missing'] && !$answer['unsure'] && !$answer['no_taker'];

    return $answer;
}

/**
 * What keeps an answer from being carried out, in words, '' for nothing.
 * Plain text.
 *
 * @param array   $answer pg_user_tables_answer()
 * @param array[] $tables
 * @return string
 */
function pg_user_tables_refusal(array $answer, array $tables)
{
    $names = function (array $ids) use ($tables) {
        return implode(', ', array_map(function ($id) use ($tables) {
            return $tables[$id]['name'];
        }, $ids));
    };

    if ($answer['missing']) {
        return lang(array('string' => 'Choose for each table whether it is handed over or deleted: {var:1}.', 'vars' => $names($answer['missing'])));
    }

    if ($answer['unsure']) {
        return lang(array('string' => 'Others use these tables too. Confirm that they are deleted: {var:1}.', 'vars' => $names($answer['unsure'])));
    }

    if ($answer['no_taker']) {
        return lang('Choose who gets the tables that are handed over: a member of the team with the role Manager or above.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_takeover.php');

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    return ws_wtable_take_room($answer['to'], count($answer['hand_over'])) ? '' : lang('The new owner has no room for that many tables. Choose somebody else.');
}

/**
 * Hands over what the answer hands over, of one owner or of all. Called
 * before the account is deleted.
 *
 * @param array    $answer
 * @param array[]  $tables
 * @param int      $by       who deletes the account
 * @param string   $log_as   the user name the Site Log names
 * @param int|null $owner_id only this owner's tables, null for all
 * @return int[] the ids handed over
 */
function pg_user_tables_hand_over(array $answer, array $tables, $by, $log_as, $owner_id = null)
{
    $of = array();

    foreach ($answer['hand_over'] as $id) {
        $of[$tables[$id]['user_id']][] = $tables[$id];
    }

    if (!$of || !pg_user_tables_ready()) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_takeover.php');
    $taken = array();

    foreach ($of as $user_id => $rows) {
        if (($owner_id === null) || ((int) $owner_id === (int) $user_id)) {
            $taken = array_merge($taken, ws_wtables_take($rows, $answer['to'], (int) $by, ($user_id > 0) ? ws_person_name($user_id) : '', $log_as));
        }
    }

    return $taken;
}

/**
 * Deletes for good what the answer deletes, of one owner or of all: a table
 * that got another owner or a channel meanwhile stays. Called after the
 * account is deleted.
 *
 * @param array    $answer
 * @param array[]  $tables
 * @param string   $log_as
 * @param int|null $owner_id
 * @return int how many were deleted
 */
function pg_user_tables_delete(array $answer, array $tables, $log_as, $owner_id = null)
{
    $count = 0;

    foreach ($answer['delete'] as $id) {
        $table = $tables[$id];

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
        if ((($owner_id !== null) && ((int) $owner_id !== $table['user_id']))
            || ((int) db_value("SELECT COUNT(*) FROM ws_wtables WHERE id = '" . (int) $id . "' AND " . ws_wtable_own_sql($table['user_id'])) !== 1)) {
            continue;
        }

        ws_wtable_delete_final($id);
        log_activity(lang(array('string' => 'workspace table ({var:1}) was deleted', 'vars' => $table['name'])), $log_as);
        $count++;
    }

    return $count;
}

/**
 * What was done, in words, '' for nothing. Plain text. Pure.
 *
 * @param int    $handed
 * @param int    $deleted
 * @param string $to_name
 * @return string
 */
function pg_user_tables_done_text($handed, $deleted, $to_name)
{
    $parts = array();

    if ($handed > 0) {
        $parts[] = lang(array('string' => 'Tables handed over to {var:2}: {var:1}.', 'vars' => array(pg_format_number($handed, 0), $to_name)));
    }

    if ($deleted > 0) {
        $parts[] = lang(array('string' => 'Tables deleted: {var:1}.', 'vars' => pg_format_number($deleted, 0)));
    }

    return implode(' ', $parts);
}

/**
 * The tables with their choices and the new owner's picker: fields tables[],
 * tables_sure[] and tables_to. Nothing is chosen at first. Pure.
 *
 * @param array[]  $tables
 * @param string[] $takers
 * @param array    $posted tables, tables_sure and tables_to as sent, to draw
 *                         them again
 * @param string[] $owners user id => name, named on a row when the tables are
 *                         of several people
 * @param bool     $all    every table has to have its answer
 * @return string HTML
 */
function pg_user_tables_fields(array $tables, array $takers, array $posted = array(), array $owners = array(), $all = true)
{
    $given = is_array($posted['tables'] ?? null) ? $posted['tables'] : array();
    $sure = is_array($posted['tables_sure'] ?? null) ? $posted['tables_sure'] : array();
    $to = is_scalar($posted['tables_to'] ?? '') ? (int) ($posted['tables_to'] ?? 0) : 0;
    $rows = '';

    foreach ($tables as $id => $table) {
        $choice = is_string($given[$id] ?? null) ? $given[$id] : '';
        $meta = array();

        if (isset($owners[$table['user_id']])) {
            $meta[] = $owners[$table['user_id']];
        }

        $meta[] = lang(array('string' => 'Rows: {var:1}', 'vars' => pg_format_number($table['row_count'], 0)));
        $meta[] = lang(array('string' => 'Last change: {var:1}', 'vars' => get_absolute_time(array('timestamp' => $table['updated_at'], 'format' => 'plain_text'))));
        $reach = pg_user_tables_reach_text($table);
        $seg = '';

        foreach (array('hand_over' => lang('Hand over'), 'delete' => lang('Delete')) as $value => $label) {
            $seg .= '<label class="pg-seg-item"><input type="radio" class="visually-hidden" name="tables[' . $id . ']" value="' . $value . '"' . ($all ? ' required' : '') . (($choice === $value) ? ' checked' : '') . '>' . h($label) . '</label>';
        }

        $rows .= '<div class="pg-card-inner-row flex-wrap" data-pg-table-left>'
            . '<div class="flex-grow-1 min-w-0"><div class="pg-text-2 text-break" id="tables_left_' . $id . '">' . h($table['name']) . '</div>'
            . '<div class="pg-text-meta">' . h(implode(' · ', $meta)) . '</div>'
            . (($reach !== '') ? '<div class="pg-text-meta text-break">' . h($reach) . '</div>'
                . '<label class="d-flex align-items-center gap-2 mt-3" data-pg-table-sure' . (($choice === 'delete') ? '' : ' hidden') . '><input type="checkbox" class="pg-checkbox flex-shrink-0" name="tables_sure[' . $id . ']" value="1"' . ((($choice === 'delete') && (($sure[$id] ?? '') === '1')) ? ' checked' : '') . '>'
                . '<span class="pg-text-2">' . h(lang('Delete it for everybody who uses it')) . '</span></label>' : '')
            . '</div>'
            . '<div class="pg-seg flex-shrink-0" role="radiogroup" aria-labelledby="tables_left_' . $id . '">' . $seg . '</div></div>';
    }

    $options = '<option value="">' . h(lang('Choose a colleague')) . '</option>';

    foreach ($takers as $id => $name) {
        $options .= '<option value="' . (int) $id . '"' . (((int) $id === $to) ? ' selected' : '') . '>' . h($name) . '</option>';
    }

    return '<div class="pg-card-inner mb-5" data-pg-tables-left>' . $rows . '</div>'
        . '<div class="mb-5" style="max-width:26rem"><label class="pg-field-label" for="tables_to">' . h(lang('New owner')) . '</label>'
        . '<select class="pg-input" id="tables_to" name="tables_to" data-pg-combobox data-placeholder="' . h(lang('Choose a colleague')) . '">' . $options . '</select>'
        . '<div class="pg-field-help">' . h(lang('For the tables that are handed over: a member of the team with the role Manager or above. Shares stay; a table nobody else opens arrives private.')) . '</div></div>'
        . '<script>
        document.querySelector("[data-pg-tables-left]").addEventListener("change", function (event) {
            var row = event.target.type === "radio" ? event.target.closest("[data-pg-table-left]") : null;
            var sure = row ? row.querySelector("[data-pg-table-sure]") : null;

            if (sure) {
                sure.hidden = event.target.value !== "delete";
                sure.querySelector("input").required = !sure.hidden;
            }
        });
        </script>';
}

/**
 * The view of the Data screen with the tables left by accounts deleted
 * earlier: the same choices, for as many of them as the person likes.
 *
 * @param array[] $tables pg_user_tables_gone()
 * @param string  $action the screen's address
 * @param array   $posted as pg_user_tables_fields()
 * @return string HTML
 */
function pg_user_tables_gone_view(array $tables, $action, array $posted = array())
{
    if (!$tables) {
        return '<p class="pg-text-2 fg-secondary">' . h(lang('No table is left by a deleted account.')) . '</p>';
    }

    return '
        <section class="pg-card p-5" aria-labelledby="tables_left_title">
            <h2 class="pg-title-section mb-2" id="tables_left_title">' . h(lang('Tables of deleted accounts')) . '</h2>
            <p class="pg-field-help mb-4">' . h(lang('Nobody can open these tables: the account of their owner was deleted. Hand each one over or delete it; one without a choice stays here.')) . '</p>
            <form action="' . h($action) . '" method="post">' . get_token_field() . '<input type="hidden" name="wt_action" value="tables_left">'
                . pg_user_tables_fields($tables, pg_user_tables_takers(array()), $posted, array(), false) . '
                <button type="submit" class="pg-button pg-button-fill">' . h(lang('Apply')) . '</button>
            </form>
        </section>';
}

/**
 * Carries out what was chosen for tables of deleted accounts.
 *
 * @param array  $posted tables, tables_to, tables_sure
 * @param int    $by
 * @param string $log_as
 * @return array ok (bool), text (what was done, or why nothing was)
 */
function pg_user_tables_gone_answer(array $posted, $by, $log_as)
{
    $given = is_array($posted['tables'] ?? null) ? $posted['tables'] : array();
    $tables = array_intersect_key(pg_user_tables_gone(), $given);

    if (!$tables) {
        return array('ok' => false, 'text' => lang('Choose for a table whether it is handed over or deleted.'));
    }

    $takers = pg_user_tables_takers(array());
    $answer = pg_user_tables_answer($tables, $takers, $given, $posted['tables_to'] ?? 0, $posted['tables_sure'] ?? null);
    $refusal = pg_user_tables_refusal($answer, $tables);

    if ($refusal !== '') {
        return array('ok' => false, 'text' => $refusal);
    }

    $handed = pg_user_tables_hand_over($answer, $tables, (int) $by, $log_as);
    $deleted = pg_user_tables_delete($answer, $tables, $log_as);
    $done = pg_user_tables_done_text(count($handed), $deleted, (string) ($takers[$answer['to']] ?? ''));

    return ($done !== '')
        ? array('ok' => true, 'text' => $done)
        : array('ok' => false, 'text' => lang('Somebody else has just decided about these tables.'));
}

/**
 * The screen a deletion shows while a table of the accounts has no answer: it
 * is sent back to where it came from with the answers. Ends the request.
 *
 * @param array    $tables
 * @param string[] $takers
 * @param array    $spec   action (the screen it is sent to), fields (name =>
 *                         value it was asked with), button (label), back (its
 *                         address), owners (user id => user name)
 * @param string   $refusal pg_user_tables_refusal(), '' the first time
 */
function pg_user_tables_ask(array $tables, array $takers, array $spec, $refusal)
{
    $hidden = '';

    foreach ($spec['fields'] as $name => $value) {
        $hidden .= '<input type="hidden" name="' . h($name) . '" value="' . h(is_scalar($value) ? (string) $value : '') . '">';
    }

    $several = count(array_unique(array_column($tables, 'user_id'))) > 1;
    $title = lang('What becomes of the tables?');

    echo pg_page_shell(array(
        'title'               => $title,
        'extra classes'       => 'users pg-measure-edit',
        'icon'                => 'account',
        'heading'             => h($title),
        'heading_description' => lang(array('string' => 'Nothing is deleted yet: {var:1}', 'vars' => implode(', ', $spec['owners']))),
        'breadcrumb'          => array(
            array('label' => lang('Users'), 'url' => 'view_users.php'),
            array('label' => $title),
        ),
        'help'                => 'users#create-edit-user',
    )) . '
<main id="content" class="container-fluid">
    ' . (($refusal !== '') ? '<div class="alert theme-danger small py-3 mb-5" role="alert">' . h($refusal) . '</div>' : '') . '
    <section class="pg-card p-5 mb-5" aria-labelledby="tables_left_title">
        <h2 class="pg-title-section mb-2" id="tables_left_title">' . h(lang('Data tables')) . '</h2>
        <p class="pg-field-help mb-4">' . h(lang('A table opens only while its owner is on the team. Hand each one over or delete it; a deleted table cannot be brought back.')) . '</p>
        <form action="' . h($spec['action']) . '" method="post">' . get_token_field() . $hidden
            . pg_user_tables_fields($tables, $takers, ($refusal !== '') ? $_POST : array(), $several ? $spec['owners'] : array()) . '
            <button type="submit" class="pg-button pg-button-danger">' . h($spec['button']) . '</button>
            <a class="pg-button pg-button-ghost" href="' . h($spec['back']) . '">' . h(lang('Cancel')) . '</a>
        </form>
    </section>
</main>
' . output_footer();
    exit;
}

/**
 * The answer for the accounts a panel screen deletes. While a table has none
 * the question is shown instead (pg_user_tables_ask()) and nothing of what
 * follows the call runs.
 *
 * @param int[] $user_ids the accounts that will be deleted
 * @param array $spec     action, fields, button, back
 * @return array tables, answer
 */
function pg_user_tables_answered(array $user_ids, array $spec)
{
    $tables = pg_user_tables_left($user_ids);

    if (!$tables) {
        return array('tables' => array(), 'answer' => pg_user_tables_answer(array(), array(), null, 0, null), 'to_name' => '');
    }

    $takers = pg_user_tables_takers($user_ids);
    $answer = pg_user_tables_answer($tables, $takers, $_POST['tables'] ?? null, $_POST['tables_to'] ?? 0, $_POST['tables_sure'] ?? null);
    $refusal = pg_user_tables_refusal($answer, $tables);

    if ($refusal !== '') {
        $spec['owners'] = array();

        foreach ((array) db_items("SELECT user_id, user_username FROM user WHERE user_id IN (" . implode(',', array_unique(array_column($tables, 'user_id'))) . ") ORDER BY user_username") as $row) {
            $spec['owners'][(int) $row['user_id']] = (string) $row['user_username'];
        }

        pg_user_tables_ask($tables, $takers, $spec, isset($_POST['tables']) ? $refusal : '');
    }

    return array('tables' => $tables, 'answer' => $answer, 'to_name' => (string) ($takers[$answer['to']] ?? ''));
}
