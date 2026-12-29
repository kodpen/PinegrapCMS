<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * GET /site-content: the site's published pages and records as any visitor
 * may open them, by title, address, language, date, summary and key words,
 * or the nearest ones to a subject or a text first
 * (includes/fn/site_content.php). Pinegrap AI reads the same route as the
 * kind site_content of read_site.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {

	exit;

}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_content.php');

// GET /site-content.
function api_pages_content($params) {

	$after = 0;

	if (isset($params['cursor']) && ($params['cursor'] !== '')) {

		$cursor = api_cursor_decode($params['cursor']);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		// Below 0 past the search index (pg_site_content_list()).
		$after = (int)$cursor['i'];

	}

	$limit = isset($params['limit']) ? (int)$params['limit'] : 20;

	$read = pg_site_content_list((string)($params['about'] ?? ''), $limit, $after);

	api_ok_list(array_map(function ($row) {

		return array('date' => api_time($row['date'])) + $row;

	}, $read['rows']), $limit, ($read['next'] !== 0) ? api_cursor_encode(0, $read['next']) : null);

}

function api_site_content_schema() {

	return array(
		'title'    => 'string',
		'url'      => 'string',
		'kind'     => 'string',
		'language' => 'string',
		'date'     => 'datetime?',
		'summary'  => 'string',
		'keywords' => 'string[]'
	);

}
