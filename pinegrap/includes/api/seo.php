<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The SEO record, in the one shape every endpoint reports it in.
//
// page, products and product_groups carry the same score columns and share the
// seo_issue table, so this is written once here rather than three times in
// three resources.
//
// Nothing here calculates anything. The meta half of the record is written when
// a record is saved and by the nightly score job; the structure and link halves
// by the nightly analysis job, which renders each page and reads its markup.
// A read endpoint that recalculated would turn one listing into a site-wide
// re-scoring, so it reports what those passes left behind - including how long
// ago each half was examined, which is the part a client needs in order to know
// whether its own change has been taken into account yet.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

// The score engine lives in its own file rather than functions.php because the
// site does not need it on every request. Loaded on demand, once.
function api_seo_library() {

	static $loaded = false;

	if ($loaded) {

		return;

	}

	$directory = defined('PG_FUNCTIONS_DIR') ? PG_FUNCTIONS_DIR : dirname(dirname(dirname(__FILE__)));

	require_once($directory . '/seo.php');

	$loaded = true;

}

// page.seo_depth arrives with the same upgrade as the structure columns but in
// a statement of its own, so an installation interrupted between the two has
// one and not the other. Probed on its own for that reason, once per request.
function api_seo_depth_ready() {

	return pg_schema_has('page', 'seo_depth');

}

// The score columns for a record table, as a SELECT fragment ending in a comma.
//
// Columns that arrive with an upgrade are named only when they are there:
// selecting one that does not exist is a failed query, and these endpoints have
// to keep working on an installation that has not been upgraded yet. The
// substitutes keep every consumer below free of "is this column here" checks.
function api_seo_columns($prefix = '', $with_depth = false) {

	api_seo_library();

	$sql = $prefix . "seo_score, " . $prefix . "seo_analysis, " . $prefix . "seo_analysis_current,";

	$sql .= pg_seo_schema_ready()
		? " " . $prefix . "seo_flags, " . $prefix . "seo_checked_at, " . $prefix . "seo_meta_score,"
		: " '0' AS seo_flags, '0' AS seo_checked_at, NULL AS seo_meta_score,";

	$sql .= pg_seo_structure_schema_ready()
		? " " . $prefix . "seo_struct_score, " . $prefix . "seo_struct_current, " . $prefix . "seo_struct_checked_at,"
		: " NULL AS seo_struct_score, '0' AS seo_struct_current, '0' AS seo_struct_checked_at,";

	$sql .= pg_seo_link_schema_ready()
		? " " . $prefix . "seo_link_score, " . $prefix . "seo_speed_score,"
		: " NULL AS seo_link_score, NULL AS seo_speed_score,";

	if ($with_depth) {

		$sql .= api_seo_depth_ready() ? " " . $prefix . "seo_depth," : " NULL AS seo_depth,";

	}

	return $sql;

}

// Which failed checks the flag bitmask is holding, as stable codes. The codes
// are the client's contract and stay English; the translated sentences belong
// to the panel screens.
function api_seo_flag_codes($flags) {

	api_seo_library();

	$flags = (int)$flags;

	$out = array();

	if ($flags === 0) {

		return $out;

	}

	foreach (pg_seo_flag_defs() as $name => $bit) {

		if (($flags & $bit) === $bit) {

			$out[] = $name;

		}

	}

	return $out;

}

// The meta half of it: the failed checks of a stored analysis, each under its
// place among the analysis's checks. The record's own block and the site-wide
// list (resources/seo.php) both read it, so the two say the same.
//
// A form record's analysis names its problems by flag (pg_seo_record_analysis());
// each is told by the code of the check that raises the flag on a page.
function api_seo_meta_issues($analysis_json) {

	$analysis = json_decode((string)$analysis_json, true);

	$out = array();

	if (!is_array($analysis) || empty($analysis['checks'])) {

		return $out;

	}

	foreach ($analysis['checks'] as $place => $check) {

		if (!isset($check['c']) || !isset($check['s']) || $check['s'] === 'ok') {

			continue;

		}

		$code = (string)$check['c'];

		if ($code === 'record_flag') {

			$flag = array_search((int)($check['d']['flag'] ?? 0), pg_seo_flag_defs(), true);

			$code = api_seo_record_flag_codes()[$flag] ?? $code;

		}

		if (strpos($code, 'speed_') === 0) {

			continue;

		}

		$out[$place] = array(
			'source'   => 'meta',
			'code'     => $code,
			'severity' => ($check['s'] === 'fail') ? 'error' : 'warning',
			// "Description is empty" is about the text search results show,
			// not a product's long description.
			'label'    => pg_seo_check_label($check) . ((strpos($code, 'desc_') === 0) ? ' (meta_description)' : ''),
			'weight'   => isset($check['w']) ? (int)$check['w'] : 0,
			'earned'   => isset($check['e']) ? (int)$check['e'] : 0
		);

	}

	return $out;

}

// The flags a form record keeps of its meta checks => the check's code.
function api_seo_record_flag_codes() {

	return array(
		'title_missing' => 'title_present',
		'title_short'   => 'title_length',
		'title_long'    => 'title_length',
		'title_filler'  => 'title_distinct',
		'desc_missing'  => 'desc_present',
		'desc_short'    => 'desc_length',
		'desc_long'     => 'desc_length',
		'url_non_ascii' => 'slug'
	);

}

// Everything wrong with the record, from both halves of it.
//
// The meta half is the checks array inside seo_analysis, written whenever the
// record is scored. The structure and link halves are rows in seo_issue,
// written by the analysis job. The panel's own detail screen merges exactly
// these two sources; a client asking "what should I fix" gets the same list.
//
// Speed checks are left out. They describe how the page is delivered rather
// than what is written on it, and nothing a client can write here moves them.
function api_seo_issues($type, $id, $analysis_json) {

	api_seo_library();

	$out = array_values(api_seo_meta_issues($analysis_json));

	if (pg_seo_structure_schema_ready()) {

		foreach (pg_seo_load_issues($type, (int)$id) as $issue) {

			$code = (string)$issue['code'];

			// Link findings are told apart by their code rather than by the
			// scope column, which records which pass wrote the row and not what
			// the row is about.
			$source = ((strpos($code, 'link_') === 0) || ($code === 'orphan_page')) ? 'links' : 'structure';

			$entry = array(
				'source'      => $source,
				'code'        => $code,
				'severity'    => $issue['severity'],
				'label'       => pg_seo_issue_label($code, $issue['occurrences'], $issue['detail']),
				'occurrences' => (int)$issue['occurrences'],
				'detail'      => $issue['detail']
			);

			// Where the markup came from: the record itself, a common region, a
			// style. Empty for a finding the analyser could not attribute.
			if (isset($issue['source']) && ($issue['source'] !== '')) {

				$entry['layer'] = $issue['source'];

			}

			$out[] = $entry;

		}

	}

	return $out;

}

// Which halves of a record's stored analysis are no longer about the record:
// changed since, or never looked at. The structure pass takes a record saved
// after its last look as due without a mark of its own, so the two moments are
// compared here as it compares them (seo_structure.php). Pure but for the
// probes of the columns.
function api_seo_stale($row) {

	api_seo_library();

	$saved = isset($row['page_timestamp']) ? $row['page_timestamp'] : (isset($row['timestamp']) ? $row['timestamp'] : 0);

	return array(
		'meta'      => ((int)$row['seo_analysis_current'] !== 1) || !pg_seo_row_scored($row),
		'structure' => pg_seo_structure_schema_ready()
			&& (((int)$row['seo_struct_current'] !== 1) || ((int)$row['seo_struct_checked_at'] < (int)$saved))
	);

}

// Why figures are missing from the block, null when none is.
function api_seo_note($row, $stale) {

	if (!$stale['meta'] && !$stale['structure']) {

		return null;

	}

	if (!pg_seo_row_scored($row)) {

		return lang('Not analysed yet, so there is no score and no finding. This says nothing about what the record holds: read its fields.');

	}

	return $stale['meta']
		? lang('Not analysed since the last change, so there is no score and no finding of its texts. This says nothing about what the record holds: read its fields.')
		: lang('The structure and the links were not analysed since the last change, so their scores and findings are left out.');

}

// The flags the structure pass finds, as bits of seo_flags.
function api_seo_structure_flags() {

	return array_sum(array_intersect_key(pg_seo_flag_defs(), array_flip(array(
		'struct_error', 'struct_warning', 'no_h1', 'multi_h1', 'img_no_alt', 'thin_content', 'broken_internal_link', 'orphan'
	))));

}

// $type is the entity type the findings are filed under: page, product or
// product_group.
//
// What a stale half found is about the record as it was, so it is left out
// and said to be: a description filled in since the analysis would otherwise
// be told as empty.
function api_seo_block($type, $id, $row, $with_issues = false) {

	api_seo_library();

	$stale = api_seo_stale($row);

	$flags = $stale['meta'] ? 0 : ((int)$row['seo_flags'] & ($stale['structure'] ? ~api_seo_structure_flags() : ~0));

	$block = array(
		'score'  => $stale['meta'] ? null : (int)$row['seo_score'],
		'scores' => array(
			'meta'      => ($stale['meta'] || ($row['seo_meta_score'] === null)) ? null : (int)$row['seo_meta_score'],
			'structure' => ($stale['structure'] || ($row['seo_struct_score'] === null)) ? null : (int)$row['seo_struct_score'],
			'links'     => ($stale['structure'] || ($row['seo_link_score'] === null)) ? null : (int)$row['seo_link_score'],
			'speed'     => ($row['seo_speed_score'] === null) ? null : (int)$row['seo_speed_score']
		),
		'scored_at'   => api_time($row['seo_checked_at']),
		'analyzed_at' => api_time($row['seo_struct_checked_at']),

		// Which half is waiting for a recalculation. A write refreshes the meta
		// half at once; the structure half belongs to the nightly job, so a
		// client that has just fixed a heading sees stale.structure true until
		// that job runs and knows not to write the same fix again.
		'stale' => $stale,
		'note'  => api_seo_note($row, $stale),
		'flags' => api_seo_flag_codes($flags)
	);

	// Only pages carry it: how many clicks from the home page the record is.
	if (array_key_exists('seo_depth', $row)) {

		$block['depth'] = ($row['seo_depth'] === null) ? null : (int)$row['seo_depth'];

	}

	if ($with_issues) {

		$block['issues'] = array_values(array_filter(api_seo_issues($type, $id, $row['seo_analysis']), function ($issue) use ($stale) {

			return !$stale[($issue['source'] === 'meta') ? 'meta' : 'structure'];

		}));

	}

	return $block;

}

/**
 * What api_seo_block() returns, for the OpenAPI document.
 *
 * Declared beside the function that builds it so the two are read together;
 * tools/check_api_schema.php compares the two key lists.
 *
 * @return array
 */
function api_seo_schema()
{
    return array(
        'score'  => 'integer?',
        'scores' => array(
            'meta'      => 'integer?',
            'structure' => 'integer?',
            'links'     => 'integer?',
            'speed'     => 'integer?'
        ),
        'scored_at'   => 'datetime?',
        'analyzed_at' => 'datetime?',
        'stale' => array(
            'meta'      => 'boolean',
            'structure' => 'boolean'
        ),
        // Why scores and findings are left out, in the site's language.
        'note'   => 'string?',
        'flags'  => 'string[]',
        'depth'  => 'integer?',
        // What api_seo_issues() puts in a row. Every row has source, code,
        // severity and label; the rest belong to one kind of row and are left
        // out of the other.
        'issues' => array(array(
            // meta, structure or links: which half of the record found it.
            'source'      => 'string',
            'code'        => 'string',
            // error or warning; a structure or link row may also say notice.
            'severity'    => 'string',
            // The finding in words, in the site's language.
            'label'       => 'string',
            // Meta rows only: the points the check is worth and those it got.
            'weight'      => 'integer',
            'earned'      => 'integer',
            // Structure and link rows only: how many times it was found, and
            // the analyser's note on where.
            'occurrences' => 'integer',
            'detail'      => 'string',
            // Structure and link rows only, when known: where the markup came
            // from (the record, a common region, a style).
            'layer'       => 'string'
        ))
    );
}
