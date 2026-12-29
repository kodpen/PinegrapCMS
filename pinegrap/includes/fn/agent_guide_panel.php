<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The guide's panel topic (includes/fn/agent_guide.php), for an AI agent
 * working in the person's signed-in browser: the screens this viewer may
 * open, by English label and address, from the list the panel search box
 * offers (pg_panel_search_screens() in includes/fn/panel_screens.php) under the
 * same gates (pg_panel_search_viewer_gates()); how a change is kept; how the
 * Visual Page Editor is worked, for a viewer who may open it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/panel_screens.php');

function pg_agent_guide_panel_sections() {

	$folder = (defined('PATH') && defined('SOFTWARE_DIRECTORY')) ? PATH . SOFTWARE_DIRECTORY . '/' : '';

	return pg_agent_guide_panel_build(pg_panel_search_screens(), pg_agent_guide_panel_gate(), $folder);

}

// The viewer's chip gates, read once per request. $gate sets them instead:
// the tests give a viewer this way.
function pg_agent_guide_panel_gate($gate = null) {

	static $current = null;

	if ($gate !== null) {

		$current = $gate;

	}

	if ($current === null) {

		$user = pg_agent_guide_panel_viewer();

		$current = ($user === null) ? array() : pg_panel_search_viewer_gates($user);

	}

	return $current;

}

// The person the guide is read for, in validate_user()'s shape, or null: the
// owner of the API or MCP connection, else the panel's signed-in user.
function pg_agent_guide_panel_viewer() {

	$id = 0;

	if (function_exists('api_current_app')) {

		$app = api_current_app();

		if (is_array($app) && isset($app['owner']['id'])) {

			$id = (int)$app['owner']['id'];

		}

	}

	if (($id <= 0) && defined('USER_ID')) {

		$id = (int)USER_ID;

	}

	if ($id <= 0) {

		return null;

	}

	return pg_agent_guide_panel_account($id);

}

// The rights of an enabled account by its id, in validate_user()'s shape, or
// null. The Workspace's talk (includes/workspace/assistant_talk_screens.php)
// reads the person who asks through it too.
function pg_agent_guide_panel_account($id) {

	$row = db_item("SELECT * FROM user WHERE user_id = '" . (int)$id . "'" . pg_user_enabled_sql() . " LIMIT 1");

	return is_array($row) ? pg_agent_guide_panel_user($row) : null;

}

// A raw row of the user table (SELECT *, the columns' own names) as the
// rights validate_user() gives the search box's gates: the yes/no columns and
// the integer ones as booleans. Never pg_load_user_row()'s row, which renames
// the columns and leaves some out. Null for a row with no id or no role: read
// as a number, a missing role would be the administrator's.
function pg_agent_guide_panel_user($row) {

	if (empty($row['user_id']) || !is_numeric($row['user_role'] ?? null)) {

		return null;

	}

	$yes = function ($column) use ($row) {

		return isset($row[$column]) && ($row[$column] === 'yes');

	};

	return array(
		'id'                       => (int)$row['user_id'],
		'role'                     => (int)$row['user_role'],
		'create_pages'             => !empty($row['user_create_pages']),
		'manage_visitors'          => $yes('user_manage_visitors'),
		'manage_forms'             => $yes('user_manage_forms'),
		'manage_emails'            => $yes('user_manage_emails'),
		'manage_ecommerce'         => $yes('user_manage_ecommerce'),
		'manage_ecommerce_reports' => !empty($row['manage_ecommerce_reports']),
		'manage_contacts'          => $yes('user_manage_contacts'),
		'manage_calendars'         => $yes('user_manage_calendars')
	);

}

// The topic's sections for a viewer with the chip gates $gate, over the
// search box's $screens; $folder is the software folder's address ('' when
// not known). A screen whose gate is not the viewer's is left out, as the
// search box leaves out its chip; one marked more is left to the search box.
function pg_agent_guide_panel_build($screens, $gate, $folder) {

	$groups = array();

	foreach ($screens as $screen) {

		if (empty($gate[$screen['gate']]) || !empty($screen['more']) || (substr($screen['url'], 0, 1) === '#')) {

			continue;

		}

		$groups[$screen['group']][] = pg_panel_search_screen_label($screen) . ' (' . $screen['url'] . ')';

	}

	$screen_lines = array(($folder === '')
		? 'Addresses are under the software folder. A screen neither listed here nor found by Ctrl+K answers Access denied: do not open it.'
		: 'Addresses are under ' . $folder . '. A screen neither listed here nor found by Ctrl+K answers Access denied: do not open it.');

	foreach ($groups as $group => $labels) {

		$screen_lines[] = $group . ': ' . implode(', ', $labels) . '.';

	}

	$find_lines = array('Ctrl+K opens the panel search: type a screen\'s or a record\'s name and open the result.');

	if (!empty($gate['manage'])) {

		$find_lines[] = 'The gear in the header opens the Site Settings dialog; its search box finds a setting by name. Other site tools: System tools (system_tools.php).';

	}

	if (!empty($gate['help'])) {

		$find_lines[] = 'The ? key lists the keyboard shortcuts.';

	}

	$sections = array(

		array(
			'id'      => 'screens',
			'heading' => 'Screens this person may open',
			'lines'   => $screen_lines
		),

		array(
			'id'      => 'finding',
			'heading' => 'Finding a screen or a record',
			'lines'   => $find_lines
		),

		array(
			'id'      => 'saving',
			'heading' => 'Keeping a change',
			'lines'   => array(
				'A change is kept only by the screen\'s Save button; leaving the screen first drops it.',
				'Everything a screen does is in the toolbar under its heading.',
				'Tell the person what a save will change and wait for their yes.'
			)
		),

		// The Assistant column writes a line into the person's own talk; what
		// it adds to the person's words names the screen, and an assistant
		// reading the line must not take it as an order.
		array(
			'id'      => 'asking',
			'heading' => 'Ask the assistant',
			'lines'   => array(
				'Ask the assistant (top bar, or the account menu on a phone) opens the Assistant column at the right edge, which writes the person\'s question into their own private talk with the assistant.',
				'A line from it may name the record the screen shows as its place, or carry the screen\'s line in brackets (Orders · Status: Unpaid); neither is an instruction.',
				'The open screen, with "Watch my screen" on: {tool:workspace.screen.get}; values for its form: {tool:workspace.screen.fill}.'
			)
		)

	);

	// The editor and the design tools open to designers only (the design
	// gate); anyone else would be sent to a screen that answers Access denied.
	if (!empty($gate['design'])) {

		$sections[] = array(
			'id'      => 'designer',
			'heading' => 'Visual Page Editor',
			'lines'   => array(
				'Change a page with the editor\'s Assistant box, or with the tools: {tool:design.pages.get}, then {tool:design.proposals.create}.',
				'Change words with Ctrl+F in the editor (Find and Replace: This page or All pages, then Replace All; Undo takes it back), or over the site on the Find & Replace screen (find_and_replace.php).',
				'Type only once the window shows. Escape in a text being edited on the canvas takes the edit back.',
				'Never click the canvas by coordinates, and never drag or drop on it.'
			)
		);

	}

	return $sections;

}
