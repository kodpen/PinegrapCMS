<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The pages section of the Visitors overview: one table per page joining
 * what Google says about it (impressions, clicks, click rate, position from
 * seo_search_daily) with what the site counted (visits as a landing page,
 * forms and orders of those visits, page views from the content rollup) and
 * the page's SEO score, from pg_visitor_pages()
 * (includes/fn/visitor_pages.php). Rows only one side knows stay in. While the site is
 * linked to Search Console every figure covers the Google window (the
 * period's length, ending on the latest day Google has published); else the
 * overview period, without the Google columns.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_VISITORS_SCREEN')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_pages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_records.php');
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/cards.php');

/**
 * How many pages the table holds.
 */
const PG_VISITORS_PAGES_TOP = 25;

/**
 * How many of them show before its "Show all" button.
 */
const PG_VISITORS_PAGES_ROWS = 10;

/**
 * The column the table is sorted by: clicks (only when linked), visits or
 * score; anything else is clicks when linked, else visits. Pure.
 *
 * @param mixed $asked  the request's value
 * @param bool  $linked
 * @return string
 */
function pg_visitors_pages_sort_key($asked, $linked)
{
    if (($asked === 'visits') || ($asked === 'score')) {
        return $asked;
    }

    return $linked ? 'clicks' : 'visits';
}

/**
 * The SEO score cell: the number in its band's colour, linked to the page's
 * edit screen (a record's: Edit Submitted Form) where its SEO panel is; a
 * dash when there is no score. No link when the row says the reader cannot
 * open that screen (pg_visitors_pages_mark_opens()).
 *
 * @param array $row pg_visitor_pages_join() row, may carry 'opens'
 * @return array pg_visitors_table() cell
 */
function pg_visitors_pages_score_cell(array $row)
{
    if ($row['score'] === null) {
        $text = '<span class="fg-secondary">–</span>';
    } else {
        $color = pg_seo_score_color((int) $row['score']);
        $class = ($color['class'] !== '') ? ' fg-' . $color['class'] : '';
        $style = ($color['ink'] !== '') ? ' style="color:' . h($color['ink']) . '"' : '';
        $text = '<span class="fw-semibold' . $class . '"' . $style . '>' . (int) $row['score'] . '</span>';
    }

    // A record's row opens the record's own screen, where its SEO panel is.
    if (($row['opens'] ?? true) === false) {
        return array('html' => $text, 'sort' => ($row['score'] === null) ? -1 : (int) $row['score']);
    } elseif (!empty($row['record_id'])) {
        $text = '<a href="edit_submitted_form.php?id=' . (int) $row['record_id'] . '" class="text-decoration-none" title="' . h(lang('SEO Detail')) . '">' . $text . '</a>';
    } elseif ($row['page_id'] > 0) {
        $text = '<a href="edit_page.php?id=' . (int) $row['page_id'] . '" class="text-decoration-none" title="' . h(lang('SEO Detail')) . '">' . $text . '</a>';
    }

    return array('html' => $text, 'sort' => ($row['score'] === null) ? -1 : (int) $row['score']);
}

/**
 * The rows with 'opens': whether the reader may open the screen the score
 * links to. Edit Page asks for edit access to the page's folder; Edit
 * Submitted Form for that on the form's page and for the forms right. Pure.
 *
 * @param array    $rows           pg_visitor_pages_join() rows
 * @param array    $page_folders   page id => folder id
 * @param array    $record_folders record id => folder id of the form's page
 * @param callable $can_edit       takes a folder id
 * @param bool     $manage_forms
 * @return array
 */
function pg_visitors_pages_mark_opens(array $rows, array $page_folders, array $record_folders, $can_edit, $manage_forms)
{
    foreach ($rows as $key => $row) {
        $record_id = (int) ($row['record_id'] ?? 0);
        $folder_id = ($record_id > 0) ? ($record_folders[$record_id] ?? 0) : ($page_folders[(int) ($row['page_id'] ?? 0)] ?? 0);

        $rows[$key]['opens'] = ((int) $folder_id > 0) && (($record_id === 0) || $manage_forms) && (bool) $can_edit((int) $folder_id);
    }

    return $rows;
}

/**
 * pg_visitors_pages_mark_opens() for the signed-in person; a role above User
 * opens every row.
 *
 * @param array $rows
 * @param array $user validate_user()
 * @return array
 */
function pg_visitors_pages_opens_for(array $rows, array $user)
{
    if ((int) $user['role'] < 3) {
        return $rows;
    }

    $ids = function ($column) use ($rows) {
        return implode(',', array_filter(array_map('intval', array_column($rows, $column)))) ?: '0';
    };
    $folders = array('page' => array(), 'record' => array());

    foreach ((array) db_items("SELECT page_id, page_folder FROM page WHERE page_id IN (" . $ids('page_id') . ")") as $page) {
        $folders['page'][(int) $page['page_id']] = (int) $page['page_folder'];
    }

    foreach ((array) db_items("SELECT forms.id, page.page_folder FROM forms INNER JOIN page ON page.page_id = forms.page_id WHERE forms.id IN (" . $ids('record_id') . ")") as $record) {
        $folders['record'][(int) $record['id']] = (int) $record['page_folder'];
    }

    return pg_visitors_pages_mark_opens($rows, $folders['page'], $folders['record'], function ($folder_id) use ($user) {
        return pg_folder_edit_access($folder_id, (int) $user['id'], (int) $user['role']) == true;
    }, $user['manage_forms'] == true);
}

/**
 * A figure cell, or a dash when the figure is missing.
 *
 * @param int|float|null $value
 * @param string         $text the figure as shown
 * @return array pg_visitors_table() cell
 */
function pg_visitors_pages_figure($value, $text)
{
    if ($value === null) {
        return array('html' => '–', 'sort' => -1);
    }

    return array('html' => h($text), 'sort' => (string) $value);
}

/**
 * The table.
 *
 * @param array  $rows      pg_visitor_pages_sort() rows, cut to the top
 * @param bool   $linked    with the Google columns
 * @param bool   $ecommerce with the orders column
 * @param string $base      the site's address, ending in '/'
 * @param string $google    pg_visitor_pages_google_heading(): a heading row
 *                          over the Google columns, '' for none
 * @param array  $parts     pg_visitors_card_table() parts: the sort switch, the note
 * @return string HTML
 */
function pg_visitors_pages_table(array $rows, $linked, $ecommerce, $base, $google = '', array $parts = array())
{
    $headings = array(lang('Page'));

    if ($linked) {
        $headings[] = array('label' => lang('Impressions'), 'end' => true);
        $headings[] = array('label' => lang('Clicks'), 'end' => true);
        $headings[] = array('label' => lang('Click rate'), 'end' => true);
        $headings[] = array('label' => lang('Avg. position'), 'end' => true);
    }

    $headings[] = array('label' => lang('Visits'), 'end' => true);
    $headings[] = array('label' => lang('Page views'), 'end' => true);
    $headings[] = array('label' => lang('Forms'), 'end' => true);

    if ($ecommerce) {
        $headings[] = array('label' => lang('Orders'), 'end' => true);
    }

    $headings[] = array('label' => lang('SEO Score'), 'end' => true);

    $body = array();

    foreach ($rows as $row) {
        $key = (string) $row['key'];
        $label = ($key === '') ? lang('Homepage') : '/' . $key;
        $title = isset($row['title']) ? (string) $row['title'] : '';
        $form_name = isset($row['form_name']) ? (string) $row['form_name'] : '';

        // A record's address keeps its code as the query; a record is
        // named by its title, its form on a quieter line.
        $url = pg_visitor_record_is_address($key)
            ? pg_visitor_record_address_url($base, $key, isset($row['reference_code']) ? (string) $row['reference_code'] : '')
            : $base . (($key === '') ? '' : encode_url_path($key));

        $cells = array(array(
            'html' => '<a href="' . h($url) . '" target="_blank" rel="noopener" class="text-break">' . h(($title !== '') ? $title : $label) . '</a>'
                . (($form_name !== '') ? '<span class="pg-visitors-cell-note text-break">' . h($form_name) . '</span>' : ''),
            'sort' => ($title !== '') ? $title : $key,
        ));

        if ($linked) {
            $cells[] = pg_visitors_pages_figure($row['impressions'], pg_format_number((int) $row['impressions'], 0));
            $cells[] = pg_visitors_pages_figure($row['clicks'], pg_format_number((int) $row['clicks'], 0));
            $cells[] = pg_visitors_pages_figure($row['ctr'], pg_visitors_percent((float) $row['ctr'] * 100, 1));
            $cells[] = pg_visitors_pages_figure($row['position'], pg_format_number((float) $row['position'], 1));
        }

        $cells[] = array('html' => h(pg_format_number($row['visits'], 0)), 'sort' => $row['visits']);
        $cells[] = array('html' => h(pg_format_number($row['page_views'], 0)), 'sort' => $row['page_views']);
        $cells[] = array('html' => h(pg_format_number($row['forms'], 0)), 'sort' => $row['forms']);

        if ($ecommerce) {
            $cells[] = array('html' => h(pg_format_number($row['orders'], 0)), 'sort' => $row['orders']);
        }

        $cells[] = pg_visitors_pages_score_cell($row);

        $body[] = $cells;
    }

    $opts = array('id' => 'pages_table', 'limit' => PG_VISITORS_PAGES_ROWS);

    if ($linked && ((string) $google !== '')) {
        $opts['groups'] = array(
            array('label' => '', 'span' => 1),
            array('label' => (string) $google, 'span' => 4),
            array('label' => '', 'span' => count($headings) - 5),
        );
    }

    return pg_visitors_card_table(lang('Pages and Google'), $headings, $body, $opts, '', $parts);
}

/**
 * The sort switch: a segmented control of links that keep the period and
 * change the column.
 *
 * @param array  $period pg_visitor_period()
 * @param string $by     the column now
 * @param bool   $linked
 * @return string HTML
 */
function pg_visitors_pages_sort_links(array $period, $by, $linked)
{
    $choices = array();

    if ($linked) {
        $choices['clicks'] = lang('Clicks');
    }

    $choices['visits'] = lang('Visits');
    $choices['score'] = lang('SEO Score');

    $links = '';

    foreach ($choices as $value => $label) {
        $href = pg_visitors_section_url('pages', pg_visitor_period_query($period) . '&pages_sort=' . rawurlencode($value));
        $active = ($value === $by);

        $links .= '<a class="pg-seg-item' . ($active ? ' is-active" aria-current="true"' : '"') . ' href="' . h($href) . '">' . h($label) . '</a>';
    }

    return '<span class="pg-report-frame-note" aria-hidden="true">' . h(lang('Sort by')) . '</span>'
        . '<div class="pg-seg" role="group" aria-label="' . h(lang('Sort by')) . '">' . $links . '</div>';
}

/**
 * The section.
 *
 * @param array $period pg_visitor_period()
 * @param array $user   validate_user()
 * @return string HTML
 */
function pg_visitors_section_pages(array $period, array $user)
{
    if (!function_exists('pg_visitor_breakdown')) {
        return '';
    }

    $linked = pg_gsc_linked() && (pg_gsc_latest_day() !== '');
    $ecommerce = defined('ECOMMERCE') && ECOMMERCE;
    $site_url = pg_gsc_site_url();

    // Linked: the Google window, so a page's clicks and visits cover the
    // same days. Else, or when the period ends before the first day Google
    // was read, the period itself, today up to now, without Google columns.
    $google = false;

    if ($linked) {
        $window = pg_visitor_pages_window((string) $period['to'], (int) $period['days']);
        $google = !empty($window['google']);
    }

    if ($google) {
        $from = $window['from'];
        $to = $window['to'];
        $answer = pg_visitor_pages($from, $to, true, $user);
    } else {
        $from = (string) $period['from'];
        $to = (string) $period['to'];
        $answer = pg_visitor_pages((int) $period['from_ts'], (int) $period['to_ts'] - 1, false, $user);
    }

    $rows = $answer['rows'];

    if (!$rows) {
        return pg_visitors_cards('pages', lang('Pages and Google'), pg_visitors_card(lang('Pages and Google'), pg_visitors_empty()));
    }

    $by = pg_visitors_pages_sort_key(isset($_GET['pages_sort']) ? $_GET['pages_sort'] : '', $google);
    $top = array_slice(pg_visitor_pages_sort($rows, $by), 0, PG_VISITORS_PAGES_TOP, true);
    $top = pg_visitors_pages_opens_for($top, $user);

    $range = prepare_form_data_for_output($from, 'date', false)
        . (($from === $to) ? '' : ' – ' . prepare_form_data_for_output($to, 'date', false));

    // A clipped window names its days over the Google columns; the note
    // then only says the site's columns count the same days.
    $heading = $google ? pg_visitor_pages_google_heading($window) : '';

    if ($heading !== '') {
        $note = lang('Visits, views, forms and orders count the same days.');
    } elseif ($google) {
        $note = lang(array('string' => 'Every figure covers {var:1}, the days Google has published.', 'vars' => array($range)));
    } elseif ($linked) {
        $note = lang(array('string' => 'Google has no figures for {var:1}, so the Google columns are left out.', 'vars' => array($range)));
    } else {
        $note = lang('The site is not linked to Search Console, so the Google columns are left out.');
    }

    $base = rtrim($site_url !== '' ? $site_url : ((defined('URL_SCHEME') ? URL_SCHEME : '') . (defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '') . (defined('PATH') ? PATH : '/')), '/') . '/';

    $parts = array(
        'end'  => pg_visitors_pages_sort_links($period, $by, $google),
        'foot' => '<p class="pg-visitors-note">' . h($note)
            . (!$linked ? ' <a class="pg-visitors-link" href="search_console.php">' . h(lang('Set up Search Console')) . '</a>' : '') . '</p>',
    );

    return pg_visitors_cards('pages', lang('Pages and Google'), pg_visitors_pages_table($top, $google, $ecommerce, $base, $heading, $parts));
}
