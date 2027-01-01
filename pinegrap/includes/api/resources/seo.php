<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// What the SEO analysis found, across the whole site, and the addresses
// visitors asked for that nothing answers (the 404 log,
// includes/fn/not_found_log.php).
//
// The findings are already on every record this API returns - a page, a product
// and a group each carry their own seo block with their own issues. What was
// missing is the other way round: "show me everything that is wrong", which is
// how somebody actually works through them. A site with four hundred pages
// cannot be audited one GET at a time.
//
// Read-only, and it stays that way: a finding is produced by the analyser, and
// the way to clear one is to fix what it is about - through the page, product
// or group endpoint - and let the next analysis run notice.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {

	exit;

}

// One finding, with enough of the record attached to act on it.
function api_seo_issue_present($row, $names) {

	$type = (string)$row['entity_type'];

	$id = (int)$row['entity_id'];

	$key = $type . ':' . $id;

	// Found before the record's last change: the finding may be gone, so its
	// count and its detail are not given.
	// A meta finding carries its own mark: that half is scored at the save.
	$stale = isset($row['stale'])
		? !empty($row['stale'])
		: (!empty($names[$key]['stale']) && (strncmp((string)$row['code'], 'a11y_', 5) !== 0));

	return array(
		'entity_type' => $type,
		'entity_id'   => $id,
		'name'        => isset($names[$key]) ? $names[$key]['name'] : null,
		'url'         => isset($names[$key]) ? $names[$key]['url'] : null,
		'code'        => (string)$row['code'],
		'severity'    => (string)$row['severity'],
		// How many times the same thing was found on that record: eleven images
		// with no alt text is one finding with eleven occurrences, not eleven
		// findings.
		'occurrences' => $stale ? null : (int)$row['occurrences'],
		// Where it was found: meta for the title, the description and the other
		// fields, else the layer the markup came from.
		'source'      => (string)$row['source'],
		// Whatever the check had to say beyond its code: a percentage, a word
		// count, the offending address. Free text by design.
		'detail'      => $stale ? lang('Not analysed since the last change.') : (string)$row['detail'],
		'stale'       => $stale
	);

}

// What a finding may be about. record is a form record shown on a public record
// page (a blog post, a collection's record), audited as a page of its own; its
// id is the submission's.
function api_seo_issue_kinds() {

	return array('page', 'product', 'product_group', 'record');

}

// The names and addresses of the records a page of findings points at, read one
// query per kind rather than one per finding.
function api_seo_issue_names($rows) {

	$wanted = array_fill_keys(api_seo_issue_kinds(), array());

	foreach ($rows as $row) {

		$type = (string)$row['entity_type'];

		if (isset($wanted[$type])) {

			$wanted[$type][(int)$row['entity_id']] = true;

		}

	}

	$base = URL_SCHEME . HOSTNAME_SETTING . PATH;

	$names = array();

	// As api_seo_stale() tells it, by each table's own change column.
	$stale = function ($changed) {

		return "((seo_struct_current = 0) OR (seo_struct_checked_at < " . $changed . ")) AS stale";

	};

	if (!empty($wanted['page'])) {

		foreach (api_rows("SELECT page_id, page_name, " . $stale('page_timestamp') . " FROM page
			WHERE page_id IN (" . implode(',', array_keys($wanted['page'])) . ")") as $row) {

			$names['page:' . (int)$row['page_id']] = array(
				'name' => $row['page_name'],
				'url'  => $base . encode_url_path($row['page_name']),
				'stale' => !empty($row['stale'])
			);

		}

	}

	if (!empty($wanted['product'])) {

		foreach (api_rows("SELECT id, name, " . $stale('timestamp') . " FROM products
			WHERE id IN (" . implode(',', array_keys($wanted['product'])) . ")") as $row) {

			$names['product:' . (int)$row['id']] = array('name' => $row['name'], 'url' => null, 'stale' => !empty($row['stale']));

		}

	}

	if (!empty($wanted['product_group'])) {

		foreach (api_rows("SELECT id, name, " . $stale('timestamp') . " FROM product_groups
			WHERE id IN (" . implode(',', array_keys($wanted['product_group'])) . ")") as $row) {

			$names['product_group:' . (int)$row['id']] = array('name' => $row['name'], 'url' => null, 'stale' => !empty($row['stale']));

		}

	}

	// A form record's title and address name may be a visitor's words, so it is
	// told by its address with the reference code alone.
	if (!empty($wanted['record']) && pg_schema_has('seo_record')) {

		foreach (api_rows("SELECT seo_record.submitted_form_id, forms.reference_code, page.page_name,
				((seo_record.seo_struct_current = 0) OR (seo_record.seo_struct_checked_at <= forms.last_modified_timestamp)) AS stale
			FROM seo_record
			INNER JOIN forms ON forms.id = seo_record.submitted_form_id
			LEFT JOIN page ON page.page_id = seo_record.page_id
			WHERE seo_record.submitted_form_id IN (" . implode(',', array_keys($wanted['record'])) . ")") as $row) {

			$names['record:' . (int)$row['submitted_form_id']] = array(
				'name' => null,
				'url'  => (((string)$row['page_name'] !== '') && ((string)$row['reference_code'] !== ''))
					? pg_sw_record_url($row['page_name'], $row['reference_code'], '', false, $base)
					: null,
				'stale' => !empty($row['stale'])
			);

		}

	}

	return $names;

}

// The rows of one kind whose stored analysis holds a meta finding, from the id
// on: entity_id, stale and seo_analysis, or the seo_record columns
// pg_seo_record_analysis() reads. Read as the panel's SEO summary reads them,
// without the Recycle Bin and archived folders. Every row holds at least one
// finding asked for, so a page of the list reads no more rows than it gives.
// '' when the kind has none to give.
function api_seo_meta_rows_sql($kind, $from_id, $params, $limit) {

	$code = isset($params['code']) ? (string)$params['code'] : '';

	$severity = isset($params['severity']) ? (string)$params['severity'] : '';

	if (($severity === 'notice') || (($code !== '') && (!preg_match('/^[a-z0-9_]+$/D', $code) || (strpos($code, 'speed_') === 0)))) {

		return '';

	}

	$table = array('page' => 'page', 'product' => 'products', 'product_group' => 'product_groups', 'record' => 'seo_record')[$kind];

	$id = $table . (array('page' => '.page_id', 'record' => '.submitted_form_id')[$kind] ?? '.id');

	$range = "(" . $id . " >= '" . (int)$from_id . "')" . (!empty($params['entity_id']) ? " AND (" . $id . " = '" . (int)$params['entity_id'] . "')" : '');

	$tail = " ORDER BY " . $id . " ASC LIMIT " . (int)$limit;

	if ($kind === 'record') {

		if (!pg_schema_has('seo_record')) {

			return '';

		}

		$flags = 0;

		foreach (api_seo_record_flag_codes() as $flag => $check) {

			if ((($code === '') || ($code === $check))
				&& (($severity === '') || (($severity === 'error') === in_array($flag, array('title_missing', 'desc_missing'), true)))) {

				$flags |= pg_seo_flag_defs()[$flag];

			}

		}

		if ($flags === 0) {

			return '';

		}

		return "SELECT " . $id . " AS entity_id, seo_record.seo_score, seo_record.seo_flags, seo_record.seo_checked_at, seo_record.seo_meta_score,
				((seo_record.seo_struct_current = 0) OR (seo_record.seo_struct_checked_at <= forms.last_modified_timestamp)) AS stale
			FROM seo_record
			INNER JOIN forms ON forms.id = seo_record.submitted_form_id
			WHERE " . $range . " AND (seo_record.seo_checked_at > 0) AND ((seo_record.seo_flags & " . $flags . ") <> 0)" . $tail;

	}

	$states = array('error' => 'fail', 'warning' => 'warn');

	return "SELECT " . $id . " AS entity_id, " . $table . ".seo_analysis, (" . $table . ".seo_analysis_current <> 1) AS stale
		FROM " . $table . (($kind === 'page') ? " LEFT JOIN folder ON page.page_folder = folder.folder_id" : '') . "
		WHERE " . $range . " AND (" . $table . ".seo_checked_at > 0)
			AND (" . $table . ".seo_analysis REGEXP '" . api_seo_meta_pattern($code, isset($states[$severity]) ? $states[$severity] : '') . "')"
		. (($kind === 'page')
			? " AND ((folder.folder_archived = '0') OR (folder.folder_archived IS NULL))" . pg_pages_bin_sql(pg_recycle_bin_folder_ids(), false)
			: pg_catalog_bin_live_sql($table))
		. $tail;

}

// A failed check in the JSON text pg_seo_recalculate() stores, for REGEXP: of
// one code or of any but speed_, in one state or in both. Pure.
function api_seo_meta_pattern($code, $state) {

	return '"c":"' . (($code !== '') ? $code : '([^s]|s[^p])[a-z_]*') . '","w":[0-9]+,"e":[0-9]+,"s":"' . (($state !== '') ? $state : '(fail|warn)') . '"';

}

// The meta findings of the site, shaped as seo_issue rows, at most $limit of
// them: by kind, then record, then the order of the checks. $from is where to
// start (kind: place in api_seo_issue_kinds(), id, check: first one to give);
// each row's own place is in its 'place'.
function api_seo_meta_rows($params, $from, $limit) {

	$out = array();

	if (!pg_seo_schema_ready()) {

		return $out;

	}

	$shop = defined('ECOMMERCE') && (ECOMMERCE == true);

	foreach (api_seo_issue_kinds() as $at => $kind) {

		if (($at < $from['kind'])
			|| (!empty($params['entity_type']) && ($params['entity_type'] !== $kind))
			|| (!$shop && in_array($kind, array('product', 'product_group'), true))) {

			continue;

		}

		$id = ($at === $from['kind']) ? $from['id'] : 0;

		do {

			$wanted = $limit - count($out);

			$sql = api_seo_meta_rows_sql($kind, $id, $params, $wanted);

			$rows = ($sql === '') ? array() : api_rows($sql);

			foreach ($rows as $row) {

				$id = (int)$row['entity_id'];

				$analysis = ($kind === 'record') ? pg_seo_record_analysis($row)['seo_analysis'] : $row['seo_analysis'];

				foreach (api_seo_meta_issues($analysis) as $place => $issue) {

					if ((($at === $from['kind']) && ($id === $from['id']) && ($place < $from['check']))
						|| (!empty($params['code']) && ($params['code'] !== $issue['code']))
						|| (!empty($params['severity']) && ($params['severity'] !== $issue['severity']))) {

						continue;

					}

					$out[] = array(
						'entity_type' => $kind,
						'entity_id'   => $id,
						'code'        => $issue['code'],
						'severity'    => $issue['severity'],
						'occurrences' => 1,
						'source'      => 'meta',
						'detail'      => $issue['label'],
						'stale'       => !empty($row['stale']),
						'place'       => array('kind' => $at, 'id' => $id, 'check' => $place)
					);

					if (count($out) === $limit) {

						return $out;

					}

				}

			}

			$id++;

		} while (count($rows) === $wanted);

	}

	return $out;

}

// The list gives the stored rows first, then the meta findings. A cursor of the
// second part starts with m. (base64url has no dot) and holds the next place.
function api_seo_issues_meta_cursor($place) {

	return 'm.' . api_cursor_encode(($place['kind'] * 1000) + $place['check'], $place['id']);

}

// That place, null when the cursor is not one of the second part.
function api_seo_issues_meta_place($cursor) {

	$parts = (strpos((string)$cursor, 'm.') === 0) ? api_cursor_decode(substr((string)$cursor, 2)) : null;

	return ($parts === null) ? null : array('kind' => (int)floor($parts['v'] / 1000), 'id' => $parts['i'], 'check' => $parts['v'] % 1000);

}

// The condition that keeps accessibility findings to the pages the
// accessibility report covers now, as the report screen, its PDF and the
// statement read them: a page moved to the Recycle Bin, made private or
// archived keeps its a11y_ rows until the next full pass ends. Empty when the
// listing is not of accessibility findings or is of another record type
// (the report writes page rows only). Pure.
function api_seo_issues_a11y_scope_sql($params, $covered_page_ids) {

	if (!isset($params['category']) || ($params['category'] !== 'a11y')) {

		return '';

	}

	if (isset($params['entity_type']) && ($params['entity_type'] !== '') && ($params['entity_type'] !== 'page')) {

		return '';

	}

	return pg_a11y_page_scope_sql('entity_id', $covered_page_ids);

}

function api_seo_issues_list($params) {

	// The analyser's own library, loaded the same way the page and product
	// endpoints load it - it is a root file, not part of the API's own set.
	api_seo_library();

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_record.php');

	// The findings table arrives with an upgrade. On an installation that has
	// not run it there is nothing to report, which is not the same as an error.
	if (!function_exists('pg_seo_structure_schema_ready') || !pg_seo_structure_schema_ready()) {

		api_ok_list(array(), 0, null);

	}

	$a11y = isset($params['category']) && ($params['category'] === 'a11y');

	// The accessibility report shares the table; its codes start with a11y_.
	$where = array("LEFT(code, 5) " . ($a11y ? "=" : "<>") . " 'a11y_'");

	// Where the meta findings go on, null while the stored rows are read.
	$place = null;

	if ($a11y) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/a11y.php');

		$a11y_scope = api_seo_issues_a11y_scope_sql($params, pg_a11y_covered_page_ids());

		if ($a11y_scope !== '') {

			$where[] = $a11y_scope;

		}

	}

	if (isset($params['entity_type']) && $params['entity_type'] !== '') {

		$where[] = "entity_type = '" . escape($params['entity_type']) . "'";

	}

	if (isset($params['entity_id']) && ((int)$params['entity_id'] > 0)) {

		$where[] = "entity_id = '" . (int)$params['entity_id'] . "'";

	}

	if (isset($params['severity']) && $params['severity'] !== '') {

		$where[] = "severity = '" . escape($params['severity']) . "'";

	}

	if (isset($params['code']) && $params['code'] !== '') {

		$where[] = "code = '" . escape($params['code']) . "'";

	}

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$place = $a11y ? null : api_seo_issues_meta_place($params['cursor']);

		$cursor = ($place === null) ? api_cursor_decode($params['cursor']) : null;

		if (($place === null) && ($cursor === null)) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		if ($cursor !== null) {

			$where[] = "id > '" . $cursor['i'] . "'";

		}

	}

	$where_sql = ' WHERE ' . implode(' AND ', $where);

	$limit = isset($params['limit']) ? (int)$params['limit'] : 50;

	$rows = ($place !== null) ? array() : api_rows("SELECT id, entity_type, entity_id, code, severity, occurrences, source, detail
		FROM seo_issue" . $where_sql . "
		ORDER BY id ASC
		LIMIT " . ($limit + 1));

	$next_cursor = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = $rows[count($rows) - 1];

		$next_cursor = api_cursor_encode((int)$last['id'], (int)$last['id']);

	} elseif (!$a11y) {

		$rows = array_merge($rows, api_seo_meta_rows($params, ($place !== null) ? $place : array('kind' => 0, 'id' => 0, 'check' => 0), $limit + 1 - count($rows)));

		if (count($rows) > $limit) {

			$next = array_pop($rows);

			$next_cursor = api_seo_issues_meta_cursor($next['place']);

		}

	}

	$names = api_seo_issue_names($rows);

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_seo_issue_present($row, $names);

	}

	api_ok_list($out, $limit, $next_cursor);

}

// One address of the 404 log. path is a short link name as it is stored, so it
// is the name to give POST /short-links to make the address a redirect; what
// answers it now, if anything, is in answered_by. path and referrer are what
// visitors asked for and came from: text from outside the site.
function api_seo_not_found_present($row, $base, $answers) {

	$path = (string)$row['path'];

	return array(
		'id'           => (int)$row['id'],
		'path'         => $path,
		'url'          => $base . encode_url_path($path),
		'hits'         => (int)$row['hit_count'],
		'crawler_hits' => (int)$row['crawler_hits'],
		'referrer'     => ((string)$row['referrer'] !== '') ? (string)$row['referrer'] : null,
		'answered_by'  => api_seo_not_found_answered_by(isset($answers[$path]) ? $answers[$path] : null),
		'first_seen'   => api_time($row['first_seen']),
		'last_seen'    => api_time($row['last_seen'])
	);

}

// What answers a logged address now, as the API names it, from
// pg_not_found_log_answers(): null while nothing does. language_directory:
// the first part is a language directory, so no short link can take the name
// (POST /short-links refuses it); the row is not one to make a redirect of.
// broken_short_link: a live short link has the name, but its page or file
// was deleted, so the router drops it and the address still answers 404.
function api_seo_not_found_answered_by($answer) {

	$names = array('redirect' => 'short_link', 'pattern' => 'short_link_pattern', 'binned' => 'recycled_short_link', 'gone' => 'broken_short_link', 'page' => 'page', 'file' => 'file', 'reserved' => 'language_directory');

	return (is_array($answer) && isset($names[$answer['state']])) ? $names[$answer['state']] : null;

}

// A cursor of GET /seo/not-found starts with the sort it was made for (h., l.
// or f.; base64url has no dot): its value is a hit count or a time, and read
// under another sort it would end the list early or start it again.
function api_seo_not_found_cursor_mark($sort) {

	$marks = array('hits' => 'h.', 'last_seen' => 'l.', 'first_seen' => 'f.');

	return isset($marks[$sort]) ? $marks[$sort] : 'h.';

}

// The cursor without its sort mark, or null when it was made for another sort.
function api_seo_not_found_cursor_parts($cursor, $sort) {

	$cursor = (string)$cursor;

	$mark = api_seo_not_found_cursor_mark($sort);

	return (strpos($cursor, $mark) === 0) ? (string)substr($cursor, strlen($mark)) : null;

}

// GET /seo/not-found: the 404 log, keyset paged on the sort the caller chose.
function api_seo_not_found_list($params) {

	$limit = isset($params['limit']) ? (int)$params['limit'] : 50;

	// The table arrives with the 2026.11.0 step (11.0.30); before it there is
	// nothing to report, which is not an error.
	if (!function_exists('pg_not_found_log_ready') || !pg_not_found_log_ready()) {

		api_ok_list(array(), $limit, null);

	}

	$sort = isset($params['sort']) ? (string)$params['sort'] : 'hits';

	$cursor = null;

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$parts = api_seo_not_found_cursor_parts($params['cursor'], $sort);

		$cursor = ($parts === null) ? null : api_cursor_decode($parts);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

	}

	$rows = api_rows(pg_not_found_log_page_sql($sort, isset($params['since']) ? (int)$params['since'] : 0, $cursor, $limit + 1, 0, '', isset($params['q']) ? (string)$params['q'] : ''));

	$has_more = (count($rows) > $limit);

	if ($has_more) {

		array_pop($rows);

	}

	$base = URL_SCHEME . HOSTNAME_SETTING . PATH;

	$answers = pg_not_found_log_answers(array_column($rows, 'path'));

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_seo_not_found_present($row, $base, $answers);

	}

	$next_cursor = null;

	if ($has_more && !empty($rows)) {

		$last = $rows[count($rows) - 1];

		$next_cursor = api_seo_not_found_cursor_mark($sort) . api_cursor_encode((int)$last[pg_not_found_log_sort_column($sort)], (int)$last['id']);

	}

	api_ok_list($out, $limit, $next_cursor);

}

// What api_seo_not_found_present() returns, declared for the OpenAPI document.
function api_seo_not_found_schema() {

	return array(
		'id'           => 'integer',
		'path'         => 'string',
		'url'          => 'string',
		'hits'         => 'integer',
		'crawler_hits' => 'integer',
		'referrer'     => 'string?',
		'answered_by'  => 'string?',
		'first_seen'   => 'string',
		'last_seen'    => 'string'
	);

}

// What api_seo_issue_present() returns, declared for the OpenAPI document.
function api_seo_issue_schema() {

	return array(
		'entity_type' => 'string',
		'entity_id'   => 'integer',
		'name'        => 'string?',
		'url'         => 'string?',
		'code'        => 'string',
		'severity'    => 'string',
		'occurrences' => 'integer?',
		'source'      => 'string',
		'detail'      => 'string',
		'stale'       => 'boolean'
	);

}
