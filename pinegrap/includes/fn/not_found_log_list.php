<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The 404 log's list (view_not_found_log.php) on the list table driver
 * (includes/fn/list_table.php): its filters, its sort and its source
 * (pg_not_found_log_list_source()), which serves the screen, the driver's
 * list_table_rows action and the export alike.
 *
 * The screen prints the first rows; the next ones come in batches as the
 * list scrolls. What answers an address now (pg_not_found_log_answers()) is
 * so asked for the rows of a batch only.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * The choices of the "Who asked" filter; '' is everyone.
 *
 * @return array value => label
 */
function pg_not_found_log_list_who()
{
    return array(
        ''         => lang('Everyone'),
        'visitors' => lang('Visitors'),
        'crawlers' => lang('Search engines'),
    );
}

/**
 * The filters, each checked: one sent as a list, or a choice the screen does
 * not offer, counts as not given.
 *
 * @param array $input who, q
 * @return array who, q
 */
function pg_not_found_log_list_filters(array $input)
{
    $who = $input['who'] ?? '';

    return array(
        'who' => (is_string($who) && isset(pg_not_found_log_list_who()[$who])) ? $who : '',
        'q'   => pg_not_found_log_search_input($input['q'] ?? null),
    );
}

/**
 * The log as filtered: a removal posts to it and lands on it, and the short
 * link screens opened from a row come back to it (send_to).
 *
 * @param array $filters pg_not_found_log_list_filters()
 * @return string
 */
function pg_not_found_log_list_url(array $filters)
{
    $kept = array_filter($filters, 'strlen');

    return PATH . SOFTWARE_DIRECTORY . '/view_not_found_log.php' . ($kept ? '?' . http_build_query($kept) : '');
}

/**
 * The filters as pg_not_found_log_condition() takes them.
 *
 * @param array $filters pg_not_found_log_list_filters()
 * @return array
 */
function pg_not_found_log_list_asked(array $filters)
{
    return array(
        'since'   => pg_not_found_log_since(),
        'who'     => $filters['who'],
        'search'  => $filters['q'],
        'turkish' => pg_list_search_turkish_charset(),
    );
}

/**
 * The list's sort columns, their default and the kept sort.
 *
 * @return array sort_columns, sort_default, sort_levels
 */
function pg_not_found_log_list_sort()
{
    $sort_columns = array(
        'path'       => lang('Address'),
        'hits'       => (lang(array('string' => 'Requests (to the server)', 'if_known' => true)) ?? lang('Requests')),
        'crawlers'   => lang('Search engines'),
        'first_seen' => lang('First asked for'),
        'last_seen'  => lang('Last asked for'),
    );
    $sort_default = array('sort' => 'hits', 'order' => 'desc');

    return array(
        'sort_columns' => $sort_columns,
        'sort_default' => $sort_default,
        'sort_levels'  => pg_list_state('view_not_found_log', $sort_columns, $sort_default)['sorts'],
    );
}

/**
 * The list's columns. The keys that sort are the sort codes of
 * pg_not_found_log_list_sort(), so the sort menu and the headings name the
 * same sort.
 *
 * @return array key => spec, as pg_list_table_columns() takes them
 */
function pg_not_found_log_list_columns()
{
    return array(
        'path' => array('heading' => lang('Address'), 'sort' => 'path'),
        'hits' => array('heading' => (lang(array('string' => 'Requests (to the server)', 'if_known' => true)) ?? lang('Requests')), 'kind' => 'number', 'sort' => 'hit_count'),
        'crawlers' => array('heading' => lang('Search engines'), 'kind' => 'number', 'sort' => 'crawler_hits'),
        'referrer' => array('heading' => lang('Referrer')),
        'first_seen' => array('heading' => lang('First asked for'), 'kind' => 'date', 'sort' => 'first_seen'),
        'last_seen' => array('heading' => lang('Last asked for'), 'kind' => 'date', 'sort' => 'last_seen'),
        'actions' => array('heading' => lang('Action'), 'kind' => 'actions'),
    );
}

/**
 * The rows of a batch, each with what answers its address now. Pure.
 *
 * @param array  $records not_found_log rows
 * @param array  $answers pg_not_found_log_answers() of their addresses
 * @param string $log_url pg_not_found_log_list_url()
 * @return array rows as the list table driver takes them
 */
function pg_not_found_log_list_rows(array $records, array $answers, $log_url)
{
    $list_rows = array();

    // The address, its note and the referrer wrap inside a bounded width
    // (.pg-404-cell-wrap), so a long address or the Recycle Bin note does not
    // push the counts and dates off the screen.
    foreach ($records as $row) {
        $path = (string) $row['path'];
        $answer = isset($answers[$path]) ? $answers[$path] : null;
        $address = OUTPUT_PATH . h($path);

        $output_state = '';
        $output_create = '';

        if ($answer === null) {
            $output_create = '<a class="m-1 btn-data-control btn btn-outline theme-primary border-2" href="' . h(pg_not_found_log_redirect_url($path, $log_url)) . '" title="' . h(lang('Create redirect')) . '" aria-label="' . h(lang('Create redirect')) . '"><i class="bi bi-signpost-split" aria-hidden="true"></i></a>';
        } elseif (($answer['state'] === 'redirect') || ($answer['state'] === 'pattern')) {
            // A short link answers the address now (a * pattern only once no page
            // does): no new 404 comes, and an exact link would take it from the
            // pattern.
            $output_state = ' <span class="badge rounded-pill badge-subtle theme-secondary border">' . h(($answer['state'] === 'pattern') ? lang('Wildcard') : lang('Short link')) . '</span>';
        } elseif ($answer['state'] === 'reserved') {
            $output_state = '<div class="small fg-secondary">' . h(lang('This address starts with a language directory, so a short link cannot have this name.')) . '</div>';
        } elseif ($answer['state'] === 'gone') {
            // The router drops a link whose page or file was deleted, so the
            // address still answers 404 until the link gets a destination.
            $output_state = '<div class="small fg-secondary">' . h(!empty($answer['pattern'])
                ? lang('A wildcard short link matches this address, but its page or file was deleted: give it a new destination.')
                : lang('A short link has this name, but its page or file was deleted: give it a new destination.')) . '</div>';
        } elseif ($answer['state'] === 'binned') {
            $output_state = '<div class="small fg-secondary">' . h(lang('A short link in the Recycle Bin has this name: restore it, or delete it for good, in the File Manager.')) . '</div>';
        } else {
            $output_state = ' <span class="badge rounded-pill badge-subtle theme-secondary border">' . h(($answer['state'] === 'page') ? lang('A page answers now') : lang('A file answers now')) . '</span>';
        }

        // A short link the operator edits: one that answers the address, or one
        // whose page or file was deleted.
        if (($answer !== null) && in_array($answer['state'], array('redirect', 'pattern', 'gone'), true)) {
            $output_create = '<a class="m-1 btn-data-control btn btn-outline theme-primary border-2" href="edit_short_link.php?id=' . (int) $answer['id'] . h('&send_to=' . urlencode($log_url)) . '" title="' . h(lang('Edit')) . '" aria-label="' . h(lang('Edit')) . '"><i class="bi bi-pencil" aria-hidden="true"></i></a>';
        }

        $hits = (int) $row['hit_count'];
        $crawler_hits = (int) $row['crawler_hits'];
        $referrer = (string) $row['referrer'];

        $list_rows[] = array(
            'id' => (int) $row['id'],
            'cells' => array(
                // The file writes the address alone, not the state note beside it,
                // and the whole referrer the cell cuts.
                'path' => pg_list_cell_export(pg_list_cell('<div class="pg-404-cell-wrap"><span class="font-monospace text-break">' . $address . '</span>' . $output_state . '</div>', 'align-middle'), 'text', PATH . $path),
                'hits' => pg_list_cell_export(pg_list_cell(pg_format_number($hits, 0), 'align-middle'), 'number', (int) $hits),
                // The file writes 0 where the screen shows a dash: a count sums.
                'crawlers' => pg_list_cell_export(pg_list_cell(($crawler_hits > 0) ? pg_format_number($crawler_hits, 0) : '<span class="fg-secondary">-</span>', 'align-middle'), 'number', (int) $crawler_hits),
                'referrer' => pg_list_cell_export(pg_list_cell(($referrer !== '') ? '<div class="text-break pg-404-cell-wrap">' . h(mb_substr($referrer, 0, 90, 'UTF-8')) . ((mb_strlen($referrer, 'UTF-8') > 90) ? '…' : '') . '</div>' : '<span class="fg-secondary">-</span>', 'align-middle small'), 'text', $referrer),
                'first_seen' => pg_list_table_when_cell((int) $row['first_seen']),
                'last_seen' => pg_list_table_when_cell((int) $row['last_seen']),
                'actions' => pg_list_cell($output_create
                    . '<a class="m-1 btn-data-control btn btn-outline theme-secondary border-2" href="' . OUTPUT_PATH . h(encode_url_path($path)) . '" target="_blank" rel="noopener" title="' . h(lang('Visit')) . '" aria-label="' . h(lang('Visit')) . '"><i class="bi bi-link" aria-hidden="true"></i></a>'
                    . '<button type="button" class="m-1 btn-data-control btn btn-outline theme-danger border-2 no-submit pg-404-delete" data-id="' . (int) $row['id'] . '" data-path="' . h($path) . '" title="' . h(lang('Delete')) . '" aria-label="' . h(lang('Delete')) . '"><i class="bi bi-trash" aria-hidden="true"></i></button>', 'align-middle text-nowrap'),
            ),
        );
    }

    return $list_rows;
}

/**
 * The log as the list table driver reads it. The screen's gate is the
 * source's, asked again on every batch: an account that is no manager, or a
 * database without the table, gets null.
 *
 * @param array $user   the signed-in user
 * @param array $params array('filters' => who, q)
 * @return array|null pg_list_table_source(), or null when the user may not
 *                    open the list
 */
function pg_not_found_log_list_source($user, $params)
{
    if (!isset($user['role']) || !is_numeric($user['role']) || ((int) $user['role'] > 2) || !pg_not_found_log_ready()) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

    $filters = pg_not_found_log_list_filters((is_array($params) && isset($params['filters']) && is_array($params['filters'])) ? $params['filters'] : array());
    $condition = pg_not_found_log_condition(pg_not_found_log_list_asked($filters));
    $log_url = pg_not_found_log_list_url($filters);

    return pg_list_table_source(array(
        'list' => 'view_not_found_log',
        'columns' => pg_not_found_log_list_columns(),
        'from' => 'not_found_log',
        'where' => $condition['sql'],
        'params' => $condition['params'],
        'id' => 'id',
        'select' => 'id, path, referrer, hit_count, crawler_hits, first_seen, last_seen',
        'levels' => pg_not_found_log_list_sort()['sort_levels'],
        'created' => 'first_seen',
        'rows' => function ($records) use ($log_url) {
            return pg_not_found_log_list_rows($records, pg_not_found_log_answers(array_column($records, 'path')), $log_url);
        },
        'params_out' => array('filters' => $filters),
    ));
}
