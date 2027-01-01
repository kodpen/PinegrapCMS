<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The guide an AI agent reads before it works on the site: a registry of
 * topics, each built from code by its own file (agent_guide_<topic>.php), and
 * the text, the topic list, the digest and the size limits every door reads -
 * GET /guide (includes/api/resources/guide.php) and the MCP server's
 * resource, tool and opening instructions.
 *
 * A topic's lines name tools as {tool:route.id}; the engine writes each as
 * the tool's name, and tests/agent_guide_test.php fails on a route id that is
 * no offered route. A caller's text names as callable only the tools its
 * routes hold (pg_agent_guide_line_for()). The guide is English, as tool
 * descriptions are: its reader is a model.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
	exit;
}

// The limits the tests hold the guide to, in bytes: the topic list, one
// topic's text, and the MCP server's opening instructions. A subject that
// needs more than a topic holds is a second topic.
function pg_agent_guide_sizes() {

	return array(
		'list'         => 1536,
		'topic'        => 4096,
		'instructions' => 3072
	);

}

// The topics, in the order they are listed. Each one:
//   title    the heading of its text
//   when     one sentence: when to read it
//   module   what must be on ('' for none): store, workspace, erp, or
//            drawing_3d while the site can make 3D drawings
//   tools    route id prefixes; beside start (and a topic with none), a topic
//            is listed only to a caller holding a tool that starts with one,
//            and those tools' descriptions end with "Guide: <topic>."
//   file     the builder, includes/fn/agent_guide_<id>.php, which declares
//            pg_agent_guide_<id>_sections(): a list of array('id' =>
//            [a-z_], 'heading' => text, 'lines' => list). A line is text, or
//            array('text' => ..., 'module' => ...) for a line kept only while
//            that module is on; 'topic' => id keeps a line that leads to that
//            topic or its sub-topics only for a reader it is listed to. A
//            topic whose file is not there is not listed.
//            The file may also declare pg_agent_guide_<id>_subtopics(): its
//            sub-topics, read as <id>/<name> (pg_agent_guide_subtopics()).
function pg_agent_guide_registry() {

	$topics = array(
		'start' => array(
			'title'  => 'Start here',
			'when'   => 'First: the site\'s parts, its tools, every call\'s rules.',
			'module' => '',
			'tools'  => array()
		),
		'designer' => array(
			'title'  => 'Visual Page Editor',
			'when'   => 'Before reading or changing a page\'s layout, look or text.',
			'module' => '',
			'tools'  => array('design.')
		),
		// Before content, whose files. holds its routes too.
		'3d' => array(
			'title'  => '3D drawings',
			'when'   => 'Before making one.',
			'module' => 'drawing_3d',
			'tools'  => array('files.drawings.3d_')
		),
		'content' => array(
			'title'  => 'Pages, folders and files',
			'when'   => 'Before changing page settings, folders or files.',
			'module' => '',
			'tools'  => array('pages.', 'folders.', 'files.')
		),
		'forms' => array(
			'title'  => 'Forms and collections',
			'when'   => 'Before writing a submission or record.',
			'module' => '',
			'tools'  => array('forms.')
		),
		'store' => array(
			'title'  => 'Store',
			'when'   => 'Before work on products, orders or store settings.',
			'module' => 'store',
			'tools'  => array('products.', 'product_groups.', 'inventory.', 'orders.', 'returns.', 'withdrawals.', 'store.')
		),
		'workspace' => array(
			'title'  => 'Workspace',
			'when'   => 'Before writing in channels, tasks or canvases.',
			'module' => 'workspace',
			'tools'  => array('workspace.')
		),
		'erp' => array(
			'title'  => 'Accounting',
			'when'   => 'Before work on accounts, invoices or stock.',
			'module' => 'erp',
			'tools'  => array('erp.')
		),
		'panel' => array(
			'title'  => 'The panel in a browser',
			'when'   => 'For the person\'s signed-in browser.',
			'module' => '',
			'tools'  => array()
		),
		'easy_to_miss' => array(
			'title'  => 'Easy to miss',
			'when'   => 'Features often overlooked.',
			'module' => '',
			'tools'  => array()
		)
	);

	foreach ($topics as $id => $topic) {

		$topics[$id]['file'] = PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_' . $id . '.php';

	}

	return $topics;

}

// Whether the site runs a module the registry names.
function pg_agent_guide_module_on($module) {

	switch ($module) {

		case '':
			return true;

		case 'store':
			return defined('ECOMMERCE') && (ECOMMERCE === true);

		case 'workspace':
			return defined('WORKSPACE_ENABLED') && (WORKSPACE_ENABLED == true);

		case 'erp':
			return defined('ERP_ENABLED') && (ERP_ENABLED == true);

		case 'drawing_3d':
			require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d.php');

			return pg_drawing_3d_offered();

	}

	return false;

}

// The modules on, from the list the registry names.
function pg_agent_guide_modules_on() {

	$on = array();

	foreach (array('store', 'workspace', 'erp', 'drawing_3d') as $module) {

		if (pg_agent_guide_module_on($module)) {

			$on[] = $module;

		}

	}

	return $on;

}

// The ids of the topics listed for a caller holding the routes $route_ids,
// on a site running $modules: a topic's builder file is there, its module is
// on, and - for a topic that names tool prefixes - the caller holds one of
// those tools. $registry is pg_agent_guide_registry().
function pg_agent_guide_listed($registry, $route_ids, $modules) {

	$listed = array();

	foreach ($registry as $id => $topic) {

		if (!is_file($topic['file'])) {

			continue;

		}

		if (($topic['module'] !== '') && !in_array($topic['module'], $modules, true)) {

			continue;

		}

		if (!empty($topic['tools']) && !pg_agent_guide_holds($topic['tools'], $route_ids)) {

			continue;

		}

		$listed[] = $id;

	}

	return $listed;

}

// The ids of the $routes a holder of $scopes may call: what decides the
// topics listed beside start (pg_agent_guide_listed()).
function pg_agent_guide_route_ids($routes, $scopes) {

	$ids = array();

	foreach ((array)$routes as $route) {

		if (isset($route['id'], $route['scope']) && api_has_scope($scopes, api_route_scope($route, $scopes))) {

			$ids[] = (string)$route['id'];

		}

	}

	return $ids;

}

// The ids of the topics listed for a signed-in panel user (validate_user()):
// the ones a connection of theirs could reach, by the routes whose scope
// api_owner_scopes() lets them hand on. It loads the API's schema.
function pg_agent_guide_panel_listed($user) {

	pg_api_panel_require('scopes');
	pg_api_panel_require('schema');

	return pg_agent_guide_listed(
		pg_agent_guide_registry(),
		pg_agent_guide_route_ids(api_schema(), api_owner_scopes($user)),
		pg_agent_guide_modules_on()
	);

}

// Whether one of $route_ids starts with one of $prefixes.
function pg_agent_guide_holds($prefixes, $route_ids) {

	foreach ($route_ids as $route_id) {

		foreach ($prefixes as $prefix) {

			if (strpos((string)$route_id, $prefix) === 0) {

				return true;

			}

		}

	}

	return false;

}

// The topic whose tools a route belongs to, among the $listed ids, or ''.
// pg_mcp_tool_guidance() ends such a tool's description with "Guide: <id>."
function pg_agent_guide_topic_of_route($registry, $listed, $route_id) {

	foreach ($listed as $id) {

		if (isset($registry[$id]) && !empty($registry[$id]['tools']) && pg_agent_guide_holds($registry[$id]['tools'], array($route_id))) {

			return $id;

		}

	}

	return '';

}

// A topic id split into the topic and its sub-topic's name: designer/hero
// is array('designer', 'hero'), start is array('start', '').
function pg_agent_guide_split($id) {

	$parts = explode('/', (string)$id, 2);

	return array($parts[0], isset($parts[1]) ? $parts[1] : '');

}

// Whether $id is written as a topic or a sub-topic id: a lowercase word (or
// 3d), or one, a slash and a name of lowercase letters and hyphens.
function pg_agent_guide_id_valid($id) {

	return preg_match('#^(?:3d|[a-z][a-z_]{0,31})(?:/[a-z][a-z-]{0,31})?\z#', (string)$id) === 1;

}

// A topic's sub-topics, as its builder file declares them in
// pg_agent_guide_<id>_subtopics() (name => title, when, builder): keyed by
// their full id <id>/<name>, in the declared order. Each builder function
// returns the sub-topic's sections as a topic's builder does. array() for a
// topic with none.
function pg_agent_guide_subtopics($registry, $id) {

	if (!isset($registry[$id]) || !is_file($registry[$id]['file'])) {

		return array();

	}

	require_once($registry[$id]['file']);

	$declare = 'pg_agent_guide_' . $id . '_subtopics';

	if (!function_exists($declare)) {

		return array();

	}

	$subtopics = array();

	foreach ((array)call_user_func($declare) as $name => $subtopic) {

		$subtopics[$id . '/' . $name] = $subtopic;

	}

	return $subtopics;

}

// The title and when of a topic or a sub-topic, or null when there is none.
function pg_agent_guide_about($registry, $id) {

	list($topic, $name) = pg_agent_guide_split($id);

	if ($name === '') {

		return isset($registry[$topic]) ? array('title' => $registry[$topic]['title'], 'when' => $registry[$topic]['when']) : null;

	}

	$subtopics = pg_agent_guide_subtopics($registry, $topic);

	return isset($subtopics[$id]) ? array('title' => $subtopics[$id]['title'], 'when' => $subtopics[$id]['when']) : null;

}

// A topic's or a sub-topic's sections as its builder declares them, or null
// when its file or its builder is not there. Each builder file is loaded
// once, on first use.
function pg_agent_guide_sections($registry, $id) {

	list($topic, $name) = pg_agent_guide_split($id);

	if ($name !== '') {

		$subtopics = pg_agent_guide_subtopics($registry, $topic);

		if (!isset($subtopics[$id]) || !function_exists($subtopics[$id]['builder'])) {

			return null;

		}

		return call_user_func($subtopics[$id]['builder']);

	}

	if (!isset($registry[$id]) || !is_file($registry[$id]['file'])) {

		return null;

	}

	require_once($registry[$id]['file']);

	$builder = 'pg_agent_guide_' . $id . '_sections';

	return function_exists($builder) ? call_user_func($builder) : null;

}

// The name a tool goes by over MCP: the route id with its dots as
// underscores, as pg_mcp_tool_name() writes it.
function pg_agent_guide_tool_name($route_id) {

	return substr((string)preg_replace('/[^A-Za-z0-9_\-]/', '_', (string)$route_id), 0, 64);

}

// A line with its {tool:route.id} marks written as tool names.
function pg_agent_guide_line($text) {

	return (string)preg_replace_callback('/\{tool:([a-z0-9_.]+)\}/', function ($found) {

		return pg_agent_guide_tool_name($found[1]);

	}, (string)$text);

}

// A line as a caller holding $route_ids reads it, or null when it is left
// out. Each tool the caller holds is written as its name; one it does not
// hold is followed by " (not on this connection)", and a line naming only
// such tools is left out. A line naming no tool is unchanged. $route_ids
// null (the panel's page) writes every tool as pg_agent_guide_line() does.
function pg_agent_guide_line_for($text, $route_ids) {

	if ($route_ids === null) {

		return pg_agent_guide_line($text);

	}

	$held = array_flip(array_map('strval', (array)$route_ids));

	$counts = array('held' => 0, 'other' => 0);

	$line = (string)preg_replace_callback('/\{tool:([a-z0-9_.]+)\}/', function ($found) use ($held, &$counts) {

		if (isset($held[$found[1]])) {

			$counts['held']++;

			return pg_agent_guide_tool_name($found[1]);

		}

		$counts['other']++;

		return pg_agent_guide_tool_name($found[1]) . ' (not on this connection)';

	}, (string)$text);

	if (($counts['other'] > 0) && ($counts['held'] === 0)) {

		return null;

	}

	return $line;

}

// The route ids the lines of $sections name, each once.
function pg_agent_guide_named_routes($sections) {

	$named = array();

	foreach ((array)$sections as $section) {

		foreach ($section['lines'] as $line) {

			$text = is_array($line) ? $line['text'] : $line;

			if (preg_match_all('/\{tool:([a-z0-9_.]+)\}/', (string)$text, $found)) {

				foreach ($found[1] as $route_id) {

					$named[$route_id] = true;

				}

			}

		}

	}

	return array_keys($named);

}

// One section as Markdown: its heading with its id, then a line each. A
// line kept for a module that is off is left out, and so is one naming only
// tools a caller holding $route_ids may not call (null: every tool, as the
// panel's page reads it). A line that leads to a topic not among $listed is
// left out too, as that topic answers not found (null: every line). A section
// left with no line is '', heading and all.
function pg_agent_guide_section_text($section, $modules, $route_ids = null, $listed = null) {

	$lines = '';

	foreach ($section['lines'] as $line) {

		if (is_array($line)) {

			if (!empty($line['module']) && !in_array($line['module'], $modules, true)) {

				continue;

			}

			if (!empty($line['topic']) && ($listed !== null) && !in_array($line['topic'], $listed, true)) {

				continue;

			}

			$line = $line['text'];

		}

		$line = pg_agent_guide_line_for($line, $route_ids);

		if ($line !== null) {

			$lines .= '- ' . $line . "\n";

		}

	}

	if ($lines === '') {

		return '';

	}

	return '## ' . $section['heading'] . ' (#' . $section['id'] . ")\n" . $lines;

}

// A topic's whole text, or one section of it ($section_id), or null when the
// topic has no sections or the section is not one of them, as a caller
// holding $route_ids reads it (null: every tool). $missing (api_missing_map())
// closes it with the tools it names that the caller lacks a permission for.
// $listed is the ids of the topics open to the caller (null: every topic).
function pg_agent_guide_topic_text($registry, $id, $modules, $section_id = '', $route_ids = null, $missing = array(), $listed = null) {

	$sections = pg_agent_guide_sections($registry, $id);

	if (!is_array($sections)) {

		return null;

	}

	$parts = array();

	$read = array();

	foreach ($sections as $section) {

		if (($section_id === '') || ($section['id'] === $section_id)) {

			$read[] = $section;

			$part = pg_agent_guide_section_text($section, $modules, $route_ids, $listed);

			if ($part !== '') {

				$parts[] = $part;

			}

		}

	}

	$lacking = pg_agent_guide_missing_text($missing, pg_agent_guide_named_routes($read));

	if ($lacking !== '') {

		$parts[] = $lacking;

	}

	if (empty($parts)) {

		return null;

	}

	$about = pg_agent_guide_about($registry, $id);

	$head = ($section_id === '') ? '# ' . $about['title'] . "\n" . $about['when'] . "\n\n" : '';

	return $head . implode("\n", $parts);

}

// The topic list as Markdown: a line each with the id to ask for, the title
// and when to read it, and under a topic a line for each of its sub-topics
// with its id and title.
function pg_agent_guide_list_text($registry, $listed) {

	return "# Guide topics\nRead start first; an area's topic before work in it.\n\n" . implode('', pg_agent_guide_list_lines($registry, $listed));

}

// The lines of the topic list, by the id each one names.
function pg_agent_guide_list_lines($registry, $listed) {

	$lines = array();

	foreach ($listed as $id) {

		$lines[$id] = '- ' . $id . ': ' . $registry[$id]['title'] . '. ' . $registry[$id]['when'] . "\n";

		foreach (pg_agent_guide_subtopics($registry, $id) as $sub_id => $subtopic) {

			$lines[$sub_id] = '  - ' . $sub_id . ': ' . $subtopic['title'] . ".\n";

		}

	}

	return $lines;

}

// What of $route_ids a caller lacks, as the lines that close a topic: under
// where a person gives the permission, a line for each permission with the
// tools that need it. '' when the caller lacks none of them. $missing is
// api_missing_map(), route id => array('label', 'permission', 'where', ...).
function pg_agent_guide_missing_text($missing, $route_ids) {

	$places = array();

	foreach ((array)$route_ids as $route_id) {

		if (isset($missing[$route_id])) {

			$entry = $missing[$route_id];

			$places[$entry['where']][$entry['label'] . ' (' . $entry['permission'] . ')'][] = pg_agent_guide_tool_name($route_id);

		}

	}

	if (empty($places)) {

		return '';

	}

	$text = "## Not on this connection\n";

	foreach ($places as $where => $permissions) {

		$text .= 'Needs a permission this connection lacks. ' . $where . "\n";

		foreach ($permissions as $permission => $tools) {

			$text .= '- ' . $permission . ': ' . implode(', ', $tools) . "\n";

		}

	}

	return $text;

}

// Every permission a caller lacks, as the lines that close the topic list:
// a line for each place it is given, naming the areas and their halves.
function pg_agent_guide_missing_list_text($missing) {

	$places = array();

	foreach ((array)$missing as $entry) {

		$places[$entry['where']][$entry['group']][$entry['half']] = true;

	}

	if (empty($places)) {

		return '';

	}

	$text = "\n# Permissions this connection lacks\n";

	foreach ($places as $where => $groups) {

		$names = array();

		foreach ($groups as $group => $halves) {

			ksort($halves);

			$names[] = $group . ' (' . implode(', ', array_keys($halves)) . ')';

		}

		$text .= '- ' . implode(', ', $names) . '. ' . $where . "\n";

	}

	return $text;

}

// What a caller can ask for instead of a $topic or $section the guide does not
// give them: array('kind' => ..., 'lines' => id => its line), where kind is
//   sections  the topic is open to them: its sections, without the ones left
//             with no line for this caller;
//   recipes   the topic is open and has no such sub-topic: the ones it has;
//   topics    anything else: the topic list. A topic that is there but not
//             listed to the caller is answered so too, as any unknown one.
// The arguments are pg_agent_guide_answer()'s. What was asked is not in it.
function pg_agent_guide_choices($registry, $listed, $modules, $topic, $section = '', $route_ids = null) {

	$parent = pg_agent_guide_split($topic)[0];

	if (in_array($parent, $listed, true)) {

		$lines = array();

		if (pg_agent_guide_about($registry, $topic) === null) {

			foreach (pg_agent_guide_subtopics($registry, $parent) as $id => $subtopic) {

				$lines[$id] = '- ' . $id . ': ' . $subtopic['title'] . ".\n";

			}

			$kind = 'recipes';

		} else {

			foreach (($section !== '') ? (array)pg_agent_guide_sections($registry, $topic) : array() as $entry) {

				if (pg_agent_guide_section_text($entry, $modules, $route_ids, $listed) !== '') {

					$lines[$entry['id']] = '- ' . $entry['id'] . ': ' . $entry['heading'] . ".\n";

				}

			}

			$kind = 'sections';

		}

		if (!empty($lines)) {

			return array('kind' => $kind, 'lines' => $lines);

		}

	}

	return array('kind' => 'topics', 'lines' => pg_agent_guide_list_lines($registry, $listed));

}

// The choices (pg_agent_guide_choices()) as the sentence and the list that
// follow a refusal's own sentence.
function pg_agent_guide_choices_text($choices) {

	$leads = array(
		'topics'   => lang('The guide topics you can read:'),
		'recipes'  => lang('The recipes of this guide topic:'),
		'sections' => lang('The sections of this guide topic:')
	);

	return $leads[$choices['kind']] . "\n" . rtrim(implode('', $choices['lines']));

}

// The digest of a text: it changes whenever the text does, so a reader that
// kept an answer knows whether it is still the one.
function pg_agent_guide_digest($text) {

	return substr(hash('sha256', (string)$text), 0, 16);

}

// What a door answers: the list without $topic, a topic, or one section.
// array('status' => 200, 'body' => ...) or array('status' => 404, 'what' =>
// 'topic' or 'section') for a topic that is not listed or a section it does
// not have. A sub-topic (designer/hero) is open to whoever its topic is
// listed to. A topic's text is the one a caller holding $route_ids reads
// (null: every tool, as the panel's page gives it). $missing is the tools that
// caller lacks a permission for (api_missing_map()), named with where each
// permission is ticked.
function pg_agent_guide_answer($registry, $listed, $modules, $topic = '', $section = '', $route_ids = null, $missing = array()) {

	if ($topic === '') {

		$text = pg_agent_guide_list_text($registry, $listed) . pg_agent_guide_missing_list_text($missing);

	} else {

		$open = in_array(pg_agent_guide_split($topic)[0], $listed, true) && (pg_agent_guide_about($registry, $topic) !== null);

		$text = $open ? pg_agent_guide_topic_text($registry, $topic, $modules, $section, $route_ids, $missing, $listed) : null;

		if ($text === null) {

			return array('status' => 404, 'what' => (($section !== '') && $open) ? 'section' : 'topic');

		}

	}

	return array('status' => 200, 'body' => array(
		'version' => defined('VERSION') ? (string)VERSION : '',
		'digest'  => pg_agent_guide_digest($text),
		'topic'   => ($topic === '') ? null : $topic,
		'section' => ($section === '') ? null : $section,
		'topics'  => $listed,
		'text'    => $text
	));

}
