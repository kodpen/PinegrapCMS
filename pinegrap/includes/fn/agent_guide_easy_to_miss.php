<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The guide's topic "Easy to miss" (includes/fn/agent_guide.php): what the
 * software can do on this site for the person it is read for, from the
 * register the panel's lines come from (includes/fn/easy_to_miss.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/easy_to_miss.php');

function pg_agent_guide_easy_to_miss_sections() {

	return pg_agent_guide_easy_to_miss_build(pg_easy_to_miss_shown(pg_agent_guide_panel_viewer()));

}

// A section for each of the $rows of the register, or one line saying that
// there is none.
function pg_agent_guide_easy_to_miss_build($rows) {

	$places = pg_easy_to_miss_places();
	$sections = array();

	foreach ($rows as $row) {

		$at = array();

		foreach ($row['places'] as $place) {

			$at[] = $places[$place];

		}

		$sections[] = array(
			'id'      => $row['id'],
			'heading' => ucfirst(str_replace('_', ' ', $row['id'])),
			'lines'   => array(
				$row['line'],
				'Shown in the panel: ' . implode('; ', $at) . '.',
				array('topic' => pg_agent_guide_split($row['recipe'])[0], 'text' => 'Recipe: ' . $row['recipe'])
			)
		);

	}

	if (empty($sections)) {

		$sections[] = array(
			'id'      => 'none',
			'heading' => 'Nothing to name',
			'lines'   => array('Nothing in this list applies to this site and this person\'s rights.')
		);

	}

	return $sections;

}
