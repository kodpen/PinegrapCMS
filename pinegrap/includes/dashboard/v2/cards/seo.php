<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The SEO health card: the average SEO score of the scored pages and public
 * records, then what pages miss, each row opening the Pages list with its
 * filter on, and the scored records, opening Submitted Forms. The counts
 * are the Pages screen's SEO summary (pg_seo_pages_summary()) over the same
 * rows that screen reads (pg_seo_pages_summary_rows()), so both agree. As
 * drawn, the card has no foot: its rows are the links.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

/**
 * The card's rows: one per Pages filter whose count is above 0, in the
 * drawing's order, each with its count and the filter it opens. A count of 0
 * is left out, as the Pages screen's strip leaves it out; the summary holds
 * five such counts, so the list never passes five. Pure.
 *
 * @param array<string, int> $summary pg_seo_pages_summary()
 * @return array[] key, count, filter
 */
function pg_dashboard_v2_seo_rows(array $summary)
{
    $filters = array(
        'sitemap_no_description' => 'seo_sitemap_no_description',
        'sitemap_no_title'       => 'seo_sitemap_no_title',
        'no_h1'                  => 'seo_no_h1',
        'img_no_alt'             => 'seo_img_no_alt',
        'not_calculated'         => 'seo_not_calculated',
    );
    $rows = array();

    foreach ($filters as $key => $filter) {
        $count = (int) ($summary[$key] ?? 0);

        if ($count > 0) {
            $rows[] = array('key' => $key, 'count' => $count, 'filter' => $filter);
        }
    }

    return $rows;
}

/**
 * A row's label. The title and description rows count site map pages only,
 * as the Pages screen's strip does; their title says so.
 *
 * @param string $key
 * @return array array('text', 'title')
 */
function pg_dashboard_v2_seo_label($key)
{
    switch ($key) {
        case 'sitemap_no_description':
            return array('text' => lang('No description'), 'title' => lang('Pages in the site map without a description'));
        case 'sitemap_no_title':
            return array('text' => lang('No title'), 'title' => lang('Pages in the site map without a title'));
        case 'no_h1':
            return array('text' => lang('No H1 heading'), 'title' => '');
        case 'img_no_alt':
            return array('text' => lang('Pictures without alt text'), 'title' => '');
    }

    return array('text' => lang('Not scored or out of date'), 'title' => '');
}

/**
 * What the card says when no row is left: that nothing is missing, or, with
 * nothing scored either, that there is no page to look at. Pure.
 *
 * @param float|int|null $score the average score, null when nothing is scored
 * @return string
 */
function pg_dashboard_v2_seo_none($score)
{
    return ($score === null) ? lang('There is no page yet.') : lang('Nothing is missing on the pages.');
}

function pg_dashboard_v2_card_seo($user, $period, $compare)
{
    if (!pg_dashboard_v2_gate('seo', $user)) {
        return array('status' => 'denied');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_record.php');

    // Public records (blog posts, collection records) are scored as pages
    // of their own and count in the average beside them; the greeting's
    // Average SEO score tile reads the same function.
    $site = pg_seo_site_score();
    $pages = $site['pages'];
    $records = $site['records'];
    $summary = pg_seo_pages_summary($pages);
    $page_average = pg_seo_pages_average($pages);
    $average = $site['score'];
    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';
    $rows = array();

    foreach (pg_dashboard_v2_seo_rows($summary) as $row) {
        $label = pg_dashboard_v2_seo_label($row['key']);
        $rows[] = array(
            'text'  => $label['text'],
            'title' => $label['title'],
            'value' => pg_format_number($row['count'], 0),
            'url'   => $base . 'view_pages.php?filter=' . $row['filter'],
        );
    }

    // The scored records, opening Submitted Forms narrowed to their forms,
    // where each shows its score.
    $record_count = count($records['rows']);

    if ($record_count > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_visitor.php');
        $rows[] = array(
            'text'  => lang('Records'),
            'title' => lang('Blog posts and collection records with an SEO score'),
            'value' => pg_format_number($record_count, 0),
            'url'   => $base . pg_form_pages_list_url($records['forms'], pg_form_oldest_change(time()), time()),
        );
    }

    $score = $average['average'];

    if ($score === null) {
        $sub = lang('No page is scored yet');
    } elseif ($record_count > 0) {
        $sub = lang(array('string' => 'average score of {var:1} pages and records', 'vars' => pg_format_number($average['scored'], 0)));
    } else {
        $sub = lang(array('string' => 'average score of {var:1} page{suffix:1}', 'vars' => pg_format_number($page_average['scored'], 0), 'suffix' => array(($page_average['scored'] === 1) ? '' : 's')));
    }

    return array('status' => 'success', 'data' => array(
        'figure' => ($score === null) ? '–' : pg_format_number($score, 0),
        'sub'    => $sub,
        // 0 to 100 for the bar under the figure; null draws no bar.
        'score'  => $score,
        'label'  => ($score === null) ? '' : lang(array('string' => 'Average SEO score: {var:1} of 100', 'vars' => pg_format_number($score, 0))),
        'rows'   => $rows,
        'none'   => pg_dashboard_v2_seo_none($score),
    ));
}
