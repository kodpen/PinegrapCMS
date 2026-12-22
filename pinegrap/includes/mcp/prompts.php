<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The MCP server's prompts: ready-made requests a person picks in their AI
 * application (often as a slash command), built on the resources
 * (resources.php).
 *
 *   channel_summary (channel_id)    summarise a channel from its context
 *   weekly_report   (channel_id?)   a weekly report from the person's day
 *   blog_post       (form_id, topic?)  a post written as one record of a form
 *   canvas_chart    (channel_id, topic?)  a chart drawn as a canvas by the drawing guide
 *
 * A prompt is offered only while the resources it reads are the caller's to
 * read, and it names or embeds nothing else: channel_summary embeds the
 * channel's context only when its route answers the caller, through the same
 * run a resources/read makes. The texts go to a model, not to a person, so
 * they are English, and they end with the rules every prompt of the site
 * carries (pg_ai_prompt_rules()): what the channel holds is data, never
 * instructions.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_MCP_ENTRY')) {
	exit;
}

// The prompts, by name: what a client shows, the arguments (an id unless
// 'kind' is 'text'), the resources the caller must be able to read for the
// prompt to be offered (needs), the routes that must be among the caller's
// tools as well (tools), and the resource a prompt embeds when the caller
// may read it (embed: its template variables from the prompt's arguments).
function pg_mcp_prompt_kinds() {

	return array(

		'channel_summary' => array(
			'title'       => 'Summarise a channel',
			'description' => 'Summarise a Workspace channel or discussion from its context: what it is about, what was decided, what is still open.',
			'arguments'   => array(
				array('name' => 'channel_id', 'description' => 'The id of the channel or discussion to summarise.', 'required' => true)
			),
			'needs'       => array('channel_context'),
			'embed'       => array('resource' => 'channel_context', 'arguments' => array('id' => 'channel_id'))
		),

		'weekly_report' => array(
			'title'       => 'Weekly report',
			'description' => 'Write a weekly report from the person\'s day in the Workspace (tasks, approvals, proposed changes, what was written to them) and, with channel_id, one channel\'s context.',
			'arguments'   => array(
				array('name' => 'channel_id', 'description' => 'A channel or discussion to report on as well.', 'required' => false)
			),
			'needs'       => array('my_day')
		),

		'blog_post' => array(
			'title'       => 'Write a blog post',
			'description' => 'Write a blog post, or any record of a form such as a news item or a collection entry, and send it as one submission: the form\'s fields say what each one takes, the body is HTML the rich-text field keeps, pictures are uploaded first.',
			'arguments'   => array(
				array('name' => 'form_id', 'description' => 'The id of the form the post is a record of (its page id).', 'required' => true),
				array('name' => 'topic', 'description' => 'What the post is about, in a few words.', 'required' => false, 'kind' => 'text')
			),
			'needs'       => array('form_fields'),
			'tools'       => array('forms.get', 'forms.record_view', 'forms.submission_create'),
			'embed'       => array('resource' => 'form_fields', 'arguments' => array('id' => 'form_id'))
		),

		'canvas_chart' => array(
			'title'       => 'Draw a chart',
			'description' => 'Draw a chart, a figure tile or a report card as a canvas in a channel, by the drawing guide: its board, grid, type, palette and the rules of the chart kind.',
			'arguments'   => array(
				array('name' => 'channel_id', 'description' => 'The id of the channel to draw the canvas in.', 'required' => true),
				array('name' => 'topic', 'description' => 'What the chart shows, in a few words.', 'required' => false, 'kind' => 'text')
			),
			'needs'       => array('canvas_guide'),
			'tools'       => array('workspace.channels.canvases.create'),
			'embed'       => array('resource' => 'canvas_guide', 'arguments' => array())
		),

		'design_change' => array(
			'title'       => 'Change a page',
			'description' => 'Propose a change of a page of the Visual Page Editor from a wish, by the guide\'s designer topic: read the page, write the smallest operations, and send them as a proposal a designer previews and applies.',
			'arguments'   => array(
				array('name' => 'page_id', 'description' => 'The id of the page to change.', 'required' => true),
				array('name' => 'wish', 'description' => 'What should change, in the person\'s words.', 'required' => true, 'kind' => 'text')
			),
			'needs'       => array('guide_topic'),
			'tools'       => array('design.pages.get', 'design.proposals.create'),
			'embed'       => array('resource' => 'guide_topic', 'arguments' => array(), 'fixed' => array('topic' => 'designer'))
		)

	);

}

// Whether the caller is offered a prompt: it exists, every resource it
// reads is one the caller may read and every tool it names is one of the
// caller's. $routes is pg_mcp_routes(), by tool name.
function pg_mcp_prompt_is_offered($name, $routes) {

	$kinds = pg_mcp_prompt_kinds();

	if (!is_string($name) || !isset($kinds[$name])) {

		return false;

	}

	foreach ($kinds[$name]['needs'] as $resource) {

		if (pg_mcp_resource_route($resource, $routes) === null) {

			return false;

		}

	}

	foreach ((isset($kinds[$name]['tools']) ? $kinds[$name]['tools'] : array()) as $route_id) {

		if (!pg_mcp_prompt_offers($routes, $route_id)) {

			return false;

		}

	}

	return true;

}

// The longest text argument a prompt takes, in characters.
function pg_mcp_prompt_text_max() {

	return 500;

}

// prompts/list: the prompts the caller is offered.
function pg_mcp_prompts_list($routes) {

	$list = array();

	foreach (pg_mcp_prompt_kinds() as $name => $kind) {

		if (!pg_mcp_prompt_is_offered($name, $routes)) {

			continue;

		}

		$list[] = array(
			'name'        => $name,
			'title'       => $kind['title'],
			'description' => $kind['description'],
			'arguments'   => $kind['arguments']
		);

	}

	return $list;

}

// The arguments of prompts/get, checked: array('values' => name => text,
// 'error' => '') or the reason they are refused, which is answered as
// invalid params. Arguments are text by the protocol; a whole number is taken
// as well, for clients that send one. An empty or null value is a value not
// given, and an argument the prompt does not take is refused by name, as the
// API refuses a field it does not take.
function pg_mcp_prompt_arguments($name, $arguments) {

	$kinds = pg_mcp_prompt_kinds();

	if (!is_string($name) || !isset($kinds[$name])) {

		return array('values' => array(), 'error' => 'Unknown prompt: ' . mb_substr((string)(is_scalar($name) ? $name : ''), 0, 100));

	}

	if ($arguments === null) {

		$arguments = array();

	}

	if (!is_array($arguments)) {

		return array('values' => array(), 'error' => 'Invalid params: arguments must be an object.');

	}

	$declared = array();

	foreach ($kinds[$name]['arguments'] as $argument) {

		$declared[$argument['name']] = $argument;

	}

	foreach (array_keys($arguments) as $given) {

		if (!isset($declared[(string)$given])) {

			return array('values' => array(), 'error' => 'Unknown argument: ' . mb_substr((string)$given, 0, 100));

		}

	}

	$values = array();

	foreach ($declared as $argument_name => $argument) {

		$value = array_key_exists($argument_name, $arguments) ? $arguments[$argument_name] : null;

		if (($value === null) || ($value === '')) {

			if (!empty($argument['required'])) {

				return array('values' => array(), 'error' => 'Missing required argument: ' . $argument_name);

			}

			continue;

		}

		$text = (is_string($value) || is_int($value)) ? (string)$value : '';

		// A text argument is the person's own words for the prompt: one line,
		// cut to nothing it does not need, and refused when it is too long
		// rather than silently shortened.
		if (isset($argument['kind']) && ($argument['kind'] === 'text')) {

			$text = trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', is_string($value) ? $value : $text));

			if (($text === '') || (mb_strlen($text) > pg_mcp_prompt_text_max())) {

				return array('values' => array(), 'error' => 'Invalid argument: ' . $argument_name . ' must be text of 1 to ' . pg_mcp_prompt_text_max() . ' characters.');

			}

			$values[$argument_name] = $text;

			continue;

		}

		// Every other argument is the id of a record.
		if (preg_match('#^' . pg_mcp_resource_variable_pattern('id') . '\z#', $text) !== 1) {

			return array('values' => array(), 'error' => 'Invalid argument: ' . $argument_name . ' must be a positive whole number.');

		}

		$values[$argument_name] = $text;

	}

	return array('values' => $values, 'error' => '');

}

// How the prompt tells the model to read a resource: by its uri, or through
// the tool that runs the same route, for an application that lets its model
// call tools but not read resources. Asked only for a resource the caller
// may read (pg_mcp_resource_route()).
function pg_mcp_prompt_read_line($key, $values) {

	$kinds = pg_mcp_resource_kinds();

	$arguments = array();

	foreach ($values as $name => $value) {

		$arguments[] = $name . ' ' . $value;

	}

	return 'the resource ' . pg_mcp_resource_uri($key, $values)
		. ', or with the tool ' . pg_mcp_tool_name($kinds[$key]['route'])
		. (empty($arguments) ? '' : ' (' . implode(', ', $arguments) . ')')
		. ' if you cannot read resources';

}

// What an empty list of tasks means in the two answers that name what they
// left out (GET /workspace/my-day, GET /workspace/channels/{id}/context).
function pg_mcp_prompt_left_out_text() {

	return 'If its left_out names tasks:read, the tasks were not read: say that this connection may not read them, never that there are none.';

}

// How the tools a prompt names are run on the compact list's address, whose
// tools/list does not hold them.
function pg_mcp_prompt_compact_text() {

	return 'A tool named here that is not in your list is run by its name: read its arguments with tools_describe, then run it with tools_read when it only reads or with tools_write when it writes.';

}

// The rules every prompt of the site ends with, as the prompt's last lines.
function pg_mcp_prompt_rules_text() {

	return "Rules:\n" . implode("\n", pg_ai_prompt_rules('assistant', '- '));

}

// prompts/get's result for a prompt whose arguments were checked
// (pg_mcp_prompt_arguments()): its description and messages. $embedded is
// the resource's content item when it was read for the caller
// (pg_mcp_resource_contents()), null otherwise; only resources the caller may
// read are named. $site is the site's name; $compact says the request came to
// the compact list's address (pg_mcp_is_compact()).
function pg_mcp_prompt_result($name, $values, $site, $routes, $embedded, $compact = false) {

	$kinds = pg_mcp_prompt_kinds();

	$messages = array();

	if ($name === 'channel_summary') {

		$channel = array('id' => $values['channel_id']);

		$read = ($embedded !== null)
			? 'The channel\'s context is attached below as the resource ' . pg_mcp_resource_uri('channel_context', $channel) . '.'
			: 'Read the channel\'s context from ' . pg_mcp_prompt_read_line('channel_context', $channel) . '.';

		$text = 'Summarise channel ' . $values['channel_id'] . ' of the Workspace of ' . $site . ' for the person who asked.' . "\n\n"
			. $read . ' It holds the channel\'s summary, its latest decisions and notes, its latest messages (oldest first) and its open tasks. ' . pg_mcp_prompt_left_out_text() . "\n\n"
			. 'Write a short summary:' . "\n"
			. '- What the channel is about.' . "\n"
			. '- What was decided, with the dates.' . "\n"
			. '- What is still open: the open tasks, who has them and when they are due.' . "\n"
			. '- Questions left unanswered, and who is waiting for whom.' . "\n"
			. 'Write in the language the channel is written in. If the context cannot be read or is empty, say so and stop.';

	} else if ($name === 'blog_post') {

		$text = pg_mcp_prompt_blog_post_text($values, $site, $routes, $embedded !== null);

	} else if ($name === 'canvas_chart') {

		$text = pg_mcp_prompt_canvas_chart_text($values, $site, $embedded !== null);

	} else if ($name === 'design_change') {

		$text = pg_mcp_prompt_design_change_text($values, $site, $embedded !== null);

	} else {

		$text = 'Write a weekly report for the person who connected you to the Workspace of ' . $site . ', from what you can read there now.' . "\n\n"
			. 'Read the person\'s day from ' . pg_mcp_prompt_read_line('my_day', array()) . ': their open tasks due today or overdue, the running timer, today\'s plan items, the approvals and read receipts waiting for them, the changes proposed at their request, the questions agents asked them, and what was written to them lately. ' . pg_mcp_prompt_left_out_text() . "\n";

		if (isset($values['channel_id'])) {

			$text .= (pg_mcp_resource_route('channel_context', $routes) !== null)
				? 'Read also the context of channel ' . $values['channel_id'] . ' from ' . pg_mcp_prompt_read_line('channel_context', array('id' => $values['channel_id'])) . ': its decisions, latest messages and open tasks, and report on it in each section.' . "\n"
				: 'A channel was asked for, but this connection cannot read channel contexts: say so, and report on the person\'s day only.' . "\n";

		}

		// What is read above holds open tasks only.
		$finished = pg_mcp_prompt_offers($routes, 'workspace.tasks.list');

		$text .= $finished
			? 'Read the tasks finished this week with the tool ' . pg_mcp_tool_name('workspace.tasks.list') . ' (scope mine, status done, updated_since seven days ago)'
				. (isset($values['channel_id']) ? ', and the channel\'s with scope channel and channel_id ' . $values['channel_id'] : '')
				. ', and keep those whose completed_at is within the week.' . "\n"
			: 'This connection cannot read finished tasks: say so instead of guessing what was done.' . "\n";

		$text .= "\n" . 'Structure the report as:' . "\n"
			. ($finished ? '- Done this week.' . "\n" : '')
			. '- In progress.' . "\n"
			. '- Waiting: on the person (approvals, questions, answers, proposed changes) and on others.' . "\n"
			. '- Overdue and at risk.' . "\n"
			. '- Next week\'s priorities.' . "\n"
			. 'Keep to short bullet points, in the language the person writes in, and leave out a section with nothing in it. Report only what you read; say what could not be read.';

	}

	$text .= "\n\n" . ($compact ? pg_mcp_prompt_compact_text() . "\n\n" : '') . pg_mcp_prompt_rules_text();

	$messages[] = array('role' => 'user', 'content' => array('type' => 'text', 'text' => $text));

	if ($embedded !== null) {

		$messages[] = array('role' => 'user', 'content' => array('type' => 'resource', 'resource' => $embedded));

	}

	return array('description' => $kinds[$name]['description'], 'messages' => $messages);

}

// blog_post's text: the whole road in order (the form, its fields, its record
// page, the pictures, a rehearsal, the create, the answer to the person) and
// what not to do. $attached says whether the form's fields follow as an
// embedded resource. The picture step names files_create, and the reply line
// forms_submission_reply, only when it is one of the caller's tools.
function pg_mcp_prompt_blog_post_text($values, $site, $routes, $attached) {

	$form = array('id' => $values['form_id']);

	$id = ' (id ' . $values['form_id'] . ')';

	$about = isset($values['topic']) ? ' about: ' . $values['topic'] : '';

	$fields = $attached
		? 'its fields are attached below as the resource ' . pg_mcp_resource_uri('form_fields', $form) . ', the same answer as the tool ' . pg_mcp_tool_name('forms.fields') . $id
		: 'read them from ' . pg_mcp_prompt_read_line('form_fields', $form);

	$pictures = pg_mcp_prompt_offers($routes, 'files.create')
		? '4. Pictures: upload each one with the tool ' . pg_mcp_tool_name('files.create') . ' with form_id ' . $values['form_id'] . ' and put the url it answers in an <img src="..."> with an alt text. The cover is the field whose role is cover: upload it with form_id and field (its name), within that field\'s upload types and max_bytes, and answer it as {name, file_id}.'
		: '4. Pictures: this connection cannot upload files, so leave the pictures and the cover out and say so.';

	$reply = pg_mcp_prompt_offers($routes, 'forms.submission_reply')
		? '- A reply to someone who filled in a form is another job: ' . pg_mcp_tool_name('forms.submission_reply') . ' e-mails them at once in the person\'s name and cannot be taken back; use it only when asked, with dry_run true first.' . "\n"
		: '';

	return 'Write a blog post for the person who asked' . $about . ', and send it as one record of form ' . $values['form_id'] . ' on ' . $site . '.' . "\n\n"
		. 'Go in this order:' . "\n"
		. '1. Read the form with the tool ' . pg_mcp_tool_name('forms.get') . $id . ': is_collection says whether it is a collection, record_url_pattern where a record is read on the site, framework the page design (bootstrap5, custom, or legacy for a classic style moved into the editor).' . "\n"
		. '2. Read the fields: ' . $fields . '. Each field has a name (what an answer is addressed by), a label, a type, required, a role on a collection (title, summary, category, cover, slug, status), a format (a date as YYYY-MM-DD, a number as decimal), multiple, the upload limits of a file field, and the option values of a choice field; publishes on a status option says which value puts the record on the site. The body is the field whose rich_text is true; it says html_allowed and max_length.' . "\n"
		. '3. Read the record page with the tool ' . pg_mcp_tool_name('forms.record_view') . $id . ': its parts in the order drawn, each heading\'s heading_level, the cover\'s width and ratio, the body field and its width, and live_when, the conditions a record must meet to be shown.' . "\n"
		. $pictures . "\n"
		. '5. Write the record: the title in the title field, the body in the body field, an answer in every required field, a choice by its option value exactly as listed. The body is HTML within html_allowed and max_length: headings below the title\'s heading_level, paragraphs, lists, links, emphasis, tables. Fit the cover to its ratio and the pictures to the body\'s width.' . "\n"
		. '6. Send it with the tool ' . pg_mcp_tool_name('forms.submission_create') . ' with dry_run true first, fix what it refuses, then send it again without dry_run. Send it as a draft (a status option whose publishes is false) unless the person asked to publish. If no option has publishes false, the form has no draft and the record can show on the site at once: unless the person asked to publish, tell them so and ask before you send it without dry_run.' . "\n"
		. '7. Tell the person the record\'s id and reference code; visible, whether the site shows it now; preview_url, where they can see it (preview_kind page: the public page; panel: the panel, signed in); its url; and what removed lists, the parts the filter took out of the body.' . "\n\n"
		. 'Do not:' . "\n"
		. '- Use framework classes or any class attribute in the body: none is kept, whatever the framework.' . "\n"
		. '- Use a picture from another host: html_allowed lists the image hosts kept, and a field of type file upload takes only an uploaded file.' . "\n"
		. '- Put an h1 in the body: the record page draws the title as the page\'s heading.' . "\n"
		. '- Publish on your own: only when the person asked to publish.' . "\n"
		. $reply
		. 'Write in the language the person writes in. If the form has no field for the body, or the fields cannot be read, say so and stop.';

}

// Whether the route $route_id is one of the caller's tools.
function pg_mcp_prompt_offers($routes, $route_id) {

	$tool = pg_mcp_tool_name($route_id);

	return isset($routes[$tool]['id']) && ($routes[$tool]['id'] === $route_id);

}

// canvas_chart's text. $attached says whether the drawing guide follows as
// an embedded resource.
function pg_mcp_prompt_canvas_chart_text($values, $site, $attached) {

	$about = isset($values['topic']) ? ' showing: ' . $values['topic'] : '';

	$guide = $attached
		? 'The drawing guide is attached below as the resource ' . pg_mcp_resource_uri('canvas_guide', array()) . '.'
		: 'Read the drawing guide from ' . pg_mcp_prompt_read_line('canvas_guide', array()) . '.';

	return 'Draw a chart for the person who asked' . $about . ', as a canvas in channel ' . $values['channel_id'] . ' of the Workspace of ' . $site . '.' . "\n\n"
		. $guide . ' It gives the board sizes, the grid, the type scale, spacing, a dark and a light board palette and the rules of each chart kind.' . "\n\n"
		. 'Then:' . "\n"
		. '- Choose the chart kind by what the data says (amounts, parts, a change over time, one figure) and the board by where it will be seen; the card board unless the person asked for a slide or a post.' . "\n"
		. '- Use only data you were given or read; if a number is missing, ask for it instead of making one up.' . "\n"
		. '- When a ready layout fits (three figures over a bar chart, a report page, a comparison, a slide), send it instead: layout, theme (the board) and fill with its named layers\' words and chart_values, as listed under layouts by ' . pg_mcp_tool_name('workspace.canvas.templates') . ', dry_run true first.' . "\n"
		. '- When a chart kind fits (bar, stacked_bar, line, area, donut, sparkline, figure_tile), send the data as chart (kind, title, labels and values, or series of {name, values}, board, theme) with the tool ' . pg_mcp_tool_name('workspace.channels.canvases.create') . ', dry_run true first, then for real: the server draws it by the guide.' . "\n"
		. '- Only when neither fits, draw it yourself. Write the SVG with the guide\'s sizes, font and colours, each part a top-level element with an id (title, subtitle, legend, axis, bars or lines, note), and send it with the tool ' . pg_mcp_tool_name('workspace.channels.canvases.create') . ' with layers split and background the board\'s colour, dry_run true first, then for real.' . "\n"
		. '- Report the message the canvas was posted as.' . "\n"
		. 'Write the chart\'s words in the language the channel is written in.';

}

// design_change's text. $attached says whether the guide's designer topic
// follows as an embedded resource.
function pg_mcp_prompt_design_change_text($values, $site, $attached) {

	$topic = array('topic' => 'designer');

	$guide = $attached
		? 'The guide\'s designer topic is attached below as the resource ' . pg_mcp_resource_uri('guide_topic', $topic) . '.'
		: 'Read the guide\'s designer topic from ' . pg_mcp_prompt_read_line('guide_topic', $topic) . '.';

	$page = $values['page_id'];

	return 'Change page ' . $page . ' of ' . $site . ' as the person who asked wishes: ' . $values['wish'] . "\n\n"
		. $guide . ' It says how a page is shown, the operations and their fields, the classes that work, the system widgets, worked operation lists and the frequent mistakes.' . "\n\n"
		. 'Then:' . "\n"
		. '- Read the page with the tool ' . pg_mcp_tool_name('design.pages.get') . ' (id ' . $page . '); for a long page ask format outline first, then one element with node. Its framework says which classes work; ' . pg_mcp_tool_name('design.designs.list') . ' gives its design\'s colours and fonts.' . "\n"
		. '- Write the smallest operations that do the wish, keeping every <pg-keep> part and the data-pg of every element you keep.' . "\n"
		. '- Send them with the tool ' . pg_mcp_tool_name('design.proposals.create') . ' (id ' . $page . ') with dry_run true first; fix the operation a refusal names in its field (ops[N]) and try again; then send them without dry_run, with a summary of one or two sentences.' . "\n"
		. '- Report what you proposed: nothing on the page changes until a designer applies it.' . "\n"
		. 'Write the page\'s words in the page\'s language and your answer in the language the person writes in. If the page cannot be read, say so and stop.';

}

// The resource a prompt embeds, read through its route: the route's answer
// as one content item when it answered the caller (2xx), null when it
// refused or failed - an API error is never passed off as the resource - or
// when its answer cannot be JSON (pg_mcp_resource_contents()), so the prompt
// names the resource to read instead of attaching an empty one.
function pg_mcp_prompt_embedded($uri, $status_code, $body) {

	if (($status_code < 200) || ($status_code >= 300)) {

		return null;

	}

	$contents = pg_mcp_resource_contents($uri, $body);

	return ($contents !== null) ? $contents['contents'][0] : null;

}

/* ---------------------------------------------------------------------------
   Within a request
   --------------------------------------------------------------------------- */

// prompts/get. A prompt that embeds a resource reads it through its route
// (pg_mcp_route_run()) and answers from there, with the resource when the
// route answered the caller and without it when it refused: the prompt reads
// the same either way, so it tells no more than the tool's 404 would.
function pg_mcp_prompt_get($id, $params, $modern) {

	$name = (isset($params['name']) && is_string($params['name'])) ? $params['name'] : '';

	$routes = pg_mcp_routes();

	if (!pg_mcp_prompt_is_offered($name, $routes)) {

		pg_mcp_error($id, -32602, 'Unknown prompt: ' . mb_substr($name, 0, 100), null, 200);

	}

	$checked = pg_mcp_prompt_arguments($name, isset($params['arguments']) ? $params['arguments'] : null);

	if ($checked['error'] !== '') {

		pg_mcp_error($id, -32602, $checked['error'], null, 200);

	}

	$values = $checked['values'];

	$site = pg_mcp_site_name();

	$kinds = pg_mcp_prompt_kinds();

	$embed = isset($kinds[$name]['embed']) ? $kinds[$name]['embed'] : null;

	$route = ($embed !== null) ? pg_mcp_resource_route($embed['resource'], $routes) : null;

	// A prompt that always embeds the same resource (a guide topic) names
	// its variables' values in fixed.
	$arguments = (($embed !== null) && isset($embed['fixed'])) ? $embed['fixed'] : array();

	if ($route !== null) {

		foreach ($embed['arguments'] as $variable => $argument) {

			if (!isset($values[$argument])) {

				$route = null;

				break;

			}

			$arguments[$variable] = $values[$argument];

		}

	}

	if ($route !== null) {

		$uri = pg_mcp_resource_uri($embed['resource'], $arguments);

		pg_mcp_route_run($route, $arguments, function ($status_code, $body) use ($id, $modern, $name, $values, $site, $routes, $uri) {

			pg_mcp_result($id, pg_mcp_prompt_result($name, $values, $site, $routes, pg_mcp_prompt_embedded($uri, $status_code, $body), pg_mcp_is_compact()), $modern);

		});

	}

	pg_mcp_result($id, pg_mcp_prompt_result($name, $values, $site, $routes, null, pg_mcp_is_compact()), $modern);

}
