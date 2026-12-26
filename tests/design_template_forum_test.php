<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Community Forum & Docs design template
 * (includes/design_templates/pinegrap-forum.php): the Forum Topics,
 * Community Docs and Forum Reports forms and their office-use-only fields,
 * the live rules every list and record view a visitor or a member opens
 * carries (a topic while its Status is not Hidden, a guide while it is
 * Live on the site, a report never), the members' own lists, the moderators'
 * pages, the one vocabulary of boards, kinds, statuses, sections and tags,
 * the sample topics and guides, the archives read from the address
 * (?board=, ?tag=, ?member=, ?section=), the links that carry a record's
 * value, the unanswered lists, the replies and the feedback drawn by the
 * Comments widget (the threads of the topic and guide pages, the lists of
 * recent replies on the home page, in My topics and on the moderators'
 * dashboard, and the comment e-mails), the two-sided threads of the desk,
 * inbox and report pages, the blog (its Blog Posts form and sample posts,
 * its lists, the post and its comments), the e-mail pages, the template's
 * own CSS, its landmarks and headings, its Turkish words and the installer
 * preview.
 * Pure: the template file is read as the template loader reads it, the
 * trees are walked and the comments widgets are drawn by the renderer's own
 * steps, with no database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/language_map.php');

// -- helpers -----------------------------------------------------------------

// The template file.
function _test_forum_file()
{
	return PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-forum.php';
}

// The template as the loader reads it, read once per run.
function _test_forum_tpl()
{
	static $tpl = null;
	if ($tpl === null) {
		$tpl = _pg_tpl_include(_test_forum_file());
	}
	return $tpl;
}

// The Turkish translations, as lang() reads them.
function _test_forum_tr()
{
	return pg_test_language_map();
}

// The pages of the template by key.
function _test_forum_pages()
{
	$out = array();
	foreach (_test_forum_tpl()['pages'] as $p) {
		$out[$p['key']] = $p;
	}
	return $out;
}

// -- the vocabulary, written here once more ------------------------------------

// The boards in menu order: key => the name the Board field stores.
function _test_forum_boards()
{
	return array(
		'getting_started' => lang('Getting Started'),
		'help' => lang('Questions & Help'),
		'ideas' => lang('Ideas & Feedback'),
		'show_and_tell' => lang('Show & Tell'),
		'tips' => lang('Tips & Tricks'),
		'general' => lang('General Discussion'),
	);
}

function _test_forum_kinds()
{
	return array(lang('Question'), lang('Discussion'));
}

function _test_forum_topic_statuses()
{
	return array(lang('Open'), lang('Solved'), lang('Closed'), lang('Hidden'));
}

// The sections of the docs in menu order: key => the name the Section field stores.
function _test_forum_sections()
{
	return array(
		'getting_started' => lang('Getting Started'),
		'how_to' => lang('How-to Guides'),
		'reference' => lang('Reference'),
		'troubleshooting' => lang('Troubleshooting'),
		'integrations' => lang('Integrations'),
		'release_notes' => lang('Release Notes'),
	);
}

function _test_forum_doc_statuses()
{
	return array(lang('Awaiting review'), lang('In review'), lang('Changes requested'), lang('Live on the site'), lang('Withdrawn'), lang('Not accepted'));
}

function _test_forum_report_reasons()
{
	return array(lang('Spam'), lang('Harassment or abuse'), lang('Off-topic'), lang('Wrong board'), lang('Something else'));
}

function _test_forum_report_statuses()
{
	return array(lang('Open'), lang('Resolved'), lang('Dismissed'));
}

function _test_forum_yes_no()
{
	return array(lang('No'), lang('Yes'));
}

// The people the editor and the preview show beside a sample row: names
// stay out of the sample texts.
function _test_forum_people()
{
	return array('Jordan Lee', 'Priya Raman', 'Marcus Bell', 'Elena Ortiz', 'Sam Whitaker');
}

// The rows that keep a record public.
function _test_forum_topic_live()
{
	return array('field' => 'status', 'operator' => 'is not equal to', 'value' => lang('Hidden'), 'dynamic_value' => '');
}

function _test_forum_doc_live()
{
	return array('field' => 'status', 'operator' => 'is equal to', 'value' => lang('Live on the site'), 'dynamic_value' => '');
}

// -- trees ---------------------------------------------------------------------

// The attributes of a node: name => value.
function _test_forum_attrs($node)
{
	$out = array();
	if (isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) {
		foreach ($node['props']['_attrs'] as $a) {
			if (is_array($a) && isset($a['name'])) {
				$out[(string) $a['name']] = isset($a['value']) ? (string) $a['value'] : '';
			}
		}
	}
	return $out;
}

// The classes of a node.
function _test_forum_classes($node)
{
	$class = (is_array($node) && isset($node['props']['cssClass']) && is_string($node['props']['cssClass'])) ? $node['props']['cssClass'] : '';
	return preg_split('/\s+/', trim($class), -1, PREG_SPLIT_NO_EMPTY);
}

// The tag of a node ('' when it has none).
function _test_forum_tag($node)
{
	return (is_array($node) && isset($node['props']['tag']) && is_string($node['props']['tag'])) ? strtolower($node['props']['tag']) : '';
}

// The flag a node shows under ('' when it always shows).
function _test_forum_flag($node)
{
	return (is_array($node) && isset($node['props']['_bindings']['eo_visible_if'])) ? (string) $node['props']['_bindings']['eo_visible_if'] : '';
}

// Every node of a tree, in document order.
function _test_forum_nodes($node)
{
	$out = array();
	if (!is_array($node)) {
		return $out;
	}
	if (isset($node['type']) || isset($node['props'])) {
		$out[] = $node;
	}
	if (!empty($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $child) {
			$out = array_merge($out, _test_forum_nodes($child));
		}
	}
	return $out;
}

// Every node of a tree with the classes and the flags of its ancestors:
// list of array(node, ancestor classes, ancestor flags, ancestor tags).
function _test_forum_nodes_in_context($node, $classes = array(), $flags = array(), $tags = array())
{
	$out = array();
	if (!is_array($node)) {
		return $out;
	}
	$out[] = array($node, $classes, $flags, $tags);
	$classes = array_merge($classes, _test_forum_classes($node));
	if (_test_forum_flag($node) !== '') {
		$flags[] = _test_forum_flag($node);
	}
	if (_test_forum_tag($node) !== '') {
		$tags[] = _test_forum_tag($node);
	}
	if (!empty($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $child) {
			$out = array_merge($out, _test_forum_nodes_in_context($child, $classes, $flags, $tags));
		}
	}
	return $out;
}

// A tree with every placed shared component and widget put in its place: a
// shared component by its tree, a widget by a 'widget' node holding its tree
// (none for a starter tree), named in props._widget.
function _test_forum_resolve($node)
{
	if (!is_array($node)) {
		return $node;
	}
	$tpl = _test_forum_tpl();
	if (isset($node['type']) && $node['type'] === 'shared_ref') {
		if (isset($node['props']['templateShared'])) {
			$key = $node['props']['templateShared'];
			return isset($tpl['shared'][$key]['tree']) ? _test_forum_resolve($tpl['shared'][$key]['tree']) : null;
		}
		if (isset($node['props']['templateWidget'])) {
			$key = $node['props']['templateWidget'];
			$tree = isset($tpl['widgets'][$key]['tree']) ? $tpl['widgets'][$key]['tree'] : null;
			return array('type' => 'widget', 'props' => array('_widget' => $key, 'starter' => !is_array($tree)),
				'children' => is_array($tree) ? array(_test_forum_resolve($tree)) : array());
		}
	}
	if (!empty($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $i => $child) {
			$node['children'][$i] = _test_forum_resolve($child);
		}
	}
	return $node;
}

// The keys of the widgets a resolved tree places, in order, once each.
function _test_forum_placed($resolved)
{
	$out = array();
	foreach (_test_forum_nodes($resolved) as $n) {
		if (isset($n['type']) && $n['type'] === 'widget' && !in_array($n['props']['_widget'], $out, true)) {
			$out[] = $n['props']['_widget'];
		}
	}
	return $out;
}

// The pages every visitor or member opens (every folder but 'private':
// 'public' and 'registration'), with their trees resolved.
function _test_forum_open_trees()
{
	$out = array();
	foreach (_test_forum_pages() as $key => $p) {
		if ($p['folder'] !== 'private') {
			$out[$key] = _test_forum_resolve($p['tree']);
		}
	}
	return $out;
}

// Every tree of the template: pages, widgets and shared components.
function _test_forum_all_trees()
{
	$tpl = _test_forum_tpl();
	$trees = array();
	foreach ($tpl['pages'] as $p) {
		$trees['page ' . $p['key']] = $p['tree'];
	}
	foreach ($tpl['widgets'] as $key => $w) {
		if (is_array($w['tree'])) {
			$trees['widget ' . $key] = $w['tree'];
		}
	}
	foreach ($tpl['shared'] as $key => $s) {
		$trees['shared ' . $key] = $s['tree'];
	}
	return $trees;
}

// Every node of every tree of the template.
function _test_forum_all_nodes()
{
	$nodes = array();
	foreach (_test_forum_all_trees() as $tree) {
		$nodes = array_merge($nodes, _test_forum_nodes($tree));
	}
	return $nodes;
}

// The text a visitor sees in a node: its own and its children's, leaving
// out what only a screen reader hears.
function _test_forum_visible_text($node)
{
	if (!is_array($node) || in_array('visually-hidden', _test_forum_classes($node), true)) {
		return '';
	}
	$text = isset($node['props']['text']) && is_string($node['props']['text']) ? $node['props']['text'] : '';
	foreach (!empty($node['children']) && is_array($node['children']) ? $node['children'] : array() as $child) {
		$text .= _test_forum_visible_text($child);
	}
	return trim($text);
}

// The addresses a node links to: its href prop and its href attribute.
function _test_forum_hrefs($node)
{
	$out = array();
	if (isset($node['props']['href']) && is_string($node['props']['href'])) {
		$out[] = $node['props']['href'];
	}
	$a = _test_forum_attrs($node);
	if (isset($a['href'])) {
		$out[] = $a['href'];
	}
	return $out;
}

// The loop of a widget tree and its parent: array(parent, loop), null when
// it has none.
function _test_forum_loop_parent($tree)
{
	$find = function ($node) use (&$find) {
		if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) {
			return null;
		}
		foreach ($node['children'] as $child) {
			if (is_array($child) && isset($child['type']) && $child['type'] === 'loop_area') {
				return array($node, $child);
			}
		}
		foreach ($node['children'] as $child) {
			$found = $find($child);
			if ($found !== null) {
				return $found;
			}
		}
		return null;
	};
	return $find($tree);
}

// -- the comments widgets ------------------------------------------------------

// Every node of a widget tree with what is around it: list of array(node,
// the flags of its ancestors, their action bindings, their tags, whether it
// sits in the loop area).
function _test_forum_widget_items($node, $flags = array(), $actions = array(), $tags = array(), $in_loop = false)
{
	$out = array();
	if (!is_array($node)) {
		return $out;
	}
	$out[] = array($node, $flags, $actions, $tags, $in_loop);
	if (_test_forum_flag($node) !== '') {
		$flags[] = _test_forum_flag($node);
	}
	if (isset($node['props']['_bindings']['action']) && is_string($node['props']['_bindings']['action'])) {
		$actions[] = $node['props']['_bindings']['action'];
	}
	if (_test_forum_tag($node) !== '') {
		$tags[] = _test_forum_tag($node);
	}
	$in_loop = $in_loop || (isset($node['type']) && $node['type'] === 'loop_area');
	if (!empty($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $child) {
			$out = array_merge($out, _test_forum_widget_items($child, $flags, $actions, $tags, $in_loop));
		}
	}
	return $out;
}

// The items of a widget tree whose binding $kind is $value.
function _test_forum_bound_items($tree, $kind, $value)
{
	$out = array();
	foreach (_test_forum_widget_items($tree) as $item) {
		if (isset($item[0]['props']['_bindings'][$kind]) && $item[0]['props']['_bindings'][$kind] === $value) {
			$out[] = $item;
		}
	}
	return $out;
}

// The public threads: where each sits, its options and its words.
function _test_forum_threads()
{
	return array(
		'topic_replies' => array(
			'page' => 'topic',
			'view' => 'topic_view',
			'options' => array('order' => 'oldest', 'featured' => 'first', 'layout' => 'threaded', 'max_depth' => 2, 'per_page' => 20, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => true),
			'rating' => false,
			'featured' => lang('Best answer'),
			'empty' => lang('No replies yet. Be the first to answer.'),
			'heading' => lang('Write a reply'),
			'sign_in' => lang('Sign in to reply.'),
			'submit' => lang('Post reply'),
			'watch_box' => lang('Follow this topic: e-mail me its new replies.'),
			'follow' => lang('Follow this topic'),
			'unfollow' => lang('Stop following this topic'),
			'close' => lang('Stop new replies'),
			'reopen' => lang('Allow new replies'),
		),
		'doc_feedback' => array(
			'page' => 'doc',
			'view' => 'doc_view',
			'options' => array('order' => 'newest', 'featured' => 'first', 'layout' => 'threaded', 'max_depth' => 1, 'per_page' => 10, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false),
			'rating' => true,
			'featured' => lang('Featured'),
			'empty' => lang('No feedback yet. Tell the next reader whether this guide helped you.'),
			'heading' => lang('Rate this guide'),
			'sign_in' => lang('Sign in to rate this guide.'),
			'submit' => lang('Send feedback'),
			'watch_box' => lang('Follow this guide: e-mail me its new feedback.'),
			'follow' => lang('Follow this guide'),
			'unfollow' => lang('Stop following this guide'),
			'close' => lang('Stop new feedback'),
			'reopen' => lang('Allow new feedback'),
		),
		// Following a post is said the way a topic's is: the store's "Notify
		// me" words are "haber ver" in Turkish, which the forum keeps out.
		'post_comments' => array(
			'page' => 'blog_post',
			'view' => 'blog_post',
			'options' => array('order' => 'oldest', 'featured' => 'first', 'layout' => 'threaded', 'max_depth' => 2, 'per_page' => 20, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false),
			'rating' => false,
			'featured' => lang('Featured'),
			'empty' => lang('No comments yet. Be the first to share your thoughts.'),
			'heading' => lang('Leave a comment'),
			'sign_in' => lang('Sign in to add your comment.'),
			'submit' => lang('Post comment'),
			'watch_box' => lang('Follow this post: e-mail me its new comments.'),
			'follow' => lang('Follow this post'),
			'unfollow' => lang('Stop following this post'),
			'close' => lang('Stop new comments'),
			'reopen' => lang('Allow new comments'),
		),
	);
}

// The two-sided threads: a conversation's answers, the messages between a
// guide's author and the moderators, the moderators' notes under a report.
function _test_forum_two_sided_threads()
{
	return array(
		'conversation_replies' => array(
			'page' => 'conversation',
			'rating' => false,
			'empty' => lang('No replies yet. Our answer will appear here.'),
			'heading' => lang('Write a reply'),
			'sign_in' => lang('Sign in to reply.'),
			'submit' => lang('Send reply'),
			'close' => lang('Stop new replies'),
			'reopen' => lang('Allow new replies'),
		),
		'doc_messages' => array(
			'page' => 'doc_submission',
			'rating' => false,
			'empty' => lang('No messages yet. Write the first one.'),
			'heading' => lang('Write a message'),
			'sign_in' => lang('Sign in to reply.'),
			'submit' => lang('Send message'),
			'close' => lang('Stop new messages'),
			'reopen' => lang('Allow new messages'),
		),
		'report_notes' => array(
			'page' => 'staff_report',
			'rating' => false,
			'empty' => lang('No notes yet.'),
			'heading' => lang('Add a note'),
			'sign_in' => lang('Sign in to reply.'),
			'submit' => lang('Add a note'),
			'close' => lang('Stop new notes'),
			'reopen' => lang('Allow new notes'),
		),
	);
}

// The four lists of recent replies: page, what they show, how many, in
// which order, whether they read the topic page alone (held to the board
// the address names).
function _test_forum_recent_lists()
{
	return array(
		'home_latest_replies' => array('home', 'published', 5, 'newest', false),
		'board_latest_replies' => array('board', 'published', 5, 'newest', true),
		'my_replies' => array('my_topics', 'mine', 10, 'newest', false),
		'staff_replies_waiting' => array('staff', 'pending', 10, 'oldest', false),
	);
}

// Draws a comments widget tree for a visitor, by the renderer's own steps
// (_render_system_widget_comments()), with a session of its own that is put
// back after.
function _test_forum_draw_thread($tree, $data)
{
	$saved = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array();
	pg_comments_drop_mode_bindings($tree, 'thread');
	_pg_inject_messages_node($tree, 'add_comment');
	pg_comments_stamp_form_messages($tree);
	$html = pg_comments_widget_draw($tree, $data);
	if ($saved === null) {
		unset($_SESSION);
	} else {
		$_SESSION = $saved;
	}
	return $html;
}

// What the renderer hands a thread's draw: the visitor ('member', 'staff'
// or 'out', signed out on a page that asks to sign in), the thread's rows in
// the widget's order and layout (pg_comments_widget_order()) and its words.
// Rows: comment 5 first (the oldest top-level comment), then comment 1, the
// featured answer, with a chain of replies under it, each answering the one
// before (2 answers 1, 3 answers 2, 4 answers 3).
function _test_forum_thread_data($key, $who)
{
	$threads = _test_forum_threads() + _test_forum_two_sided_threads();
	$thread = $threads[$key];
	$cfg = _test_forum_tpl()['widgets'][$key]['config'];
	$member = ($who !== 'out');
	$staff = ($who === 'staff');
	$raw = array(
		array('id' => '5', 'parent_id' => '0', 'published' => '1', 'featured' => '0', 'name' => 'Sam Whitaker', 'message' => 'An older answer'),
		array('id' => '1', 'parent_id' => '0', 'published' => '1', 'featured' => '1', 'name' => 'Priya Raman', 'message' => 'The answer that solved it'),
		array('id' => '2', 'parent_id' => '1', 'published' => '1', 'featured' => '0', 'name' => 'Jordan Lee', 'message' => 'Thanks, that worked'),
		array('id' => '3', 'parent_id' => '2', 'published' => '1', 'featured' => '0', 'name' => 'Marcus Bell', 'message' => 'Glad to hear it'),
		array('id' => '4', 'parent_id' => '3', 'published' => '1', 'featured' => '0', 'name' => 'Elena Ortiz', 'message' => 'Same here'),
	);
	$by_id = array();
	foreach ($raw as $r) {
		$by_id[(int) $r['id']] = $r;
	}
	$facts = array(
		'allow_new' => true,
		'signed_in' => $member,
		'require_login' => true,
		'count' => count($raw),
		'featured_mode' => 'first',
		'has_featured' => true,
		'staff' => $staff,
		'name_mode' => $staff ? 'typed' : 'fixed',
		'rating_on' => $thread['rating'],
		'files_on' => false,
		'watching_on' => true,
		'pages' => 1,
		'manage_watchers' => $staff,
	);
	$flags = pg_comments_widget_thread_flags($facts);
	$state = array('is_staff' => $staff, 'sees_pending' => $staff, 'own_ids' => array(), 'rating_on' => $thread['rating'], 'badge_label' => '');
	$rows = array();
	foreach (pg_comments_widget_order($raw, $cfg) as $entry) {
		$id = $entry['id'];
		$parent = ($entry['parent_id'] > 0) ? $by_id[$entry['parent_id']] : null;
		$rows[] = array(
			'id' => $id,
			'flags' => pg_comments_widget_row_flags($entry['row'], $entry['featured'], $state,
				array('depth' => $entry['depth'], 'quoted' => $entry['quoted'], 'replies' => $entry['replies'])),
			'values' => array(
				'__comment_id' => (string) $id,
				'__comment_anchor' => 'c-' . $id,
				'__comment_name' => $entry['row']['name'],
				'__comment_staff_name' => $staff ? 'user' . $id : '',
				'__comment_message_html' => $entry['row']['message'],
				'__comment_date' => '2 hours ago',
				'__comment_badge' => '',
				'__comment_status' => '',
				'__comment_edit_url' => $staff ? '/software/edit_comment.php?id=' . $id : '',
				'__comment_url' => '/topic?r=abc&comment=' . $id . '#c-' . $id,
				'__comment_reply_url' => $member ? '/topic?r=abc&reply_to=' . $id . '#software_add_comment' : '',
				'__comment_parent_id' => $parent ? (string) $parent['id'] : '',
				'__comment_parent_name' => $parent ? $parent['name'] : '',
				'__comment_parent_url' => $parent ? '#c-' . $parent['id'] : '',
				'__comment_quote' => ($parent && $entry['quoted']) ? 'Quoting ' . $parent['message'] : '',
				'__comment_depth' => (string) $entry['depth'],
				'__comment_reply_count' => (string) $entry['replies'],
			),
			'datetime' => '',
			'depth' => $entry['depth'],
			'reply_ok' => $member,
		);
	}
	$sections = array('comment_captcha' => '', 'comment_rating_input' => '', 'comment_publish' => '', 'comment_watchers' => '', 'comment_pagination' => '');
	if ($thread['rating'] && $flags['can_comment']) {
		$sections['comment_rating_input'] = pg_comments_rating_input_html(5);
	}
	if ($staff) {
		$sections['comment_publish'] = '<div class="pg-test-publish">Publish now</div>';
		$sections['comment_watchers'] = '<div class="pg-comment-watchers">The list</div>';
	}

	return array(
		'widget_id' => 7,
		'thread_flags' => $flags,
		'thread_values' => array(
			'__comments_title' => '5 replies',
			'__comments_count' => '5',
			'__comments_label' => 'Reply',
			'__comments_label_plural' => 'Replies',
			'__comments_intro' => 'Be kind.',
			'__comments_closed_message' => 'Closed for now.',
			'__comments_show_all_url' => '',
			'__comments_show_featured_url' => '',
			'__login_url' => $flags['must_sign_in'] ? '/login?send_to=%2Ftopic%23software_add_comment' : '',
			'__comment_author_name' => ($member && !$staff) ? 'Casey Morgan' : '',
			'__reply_to_name' => '',
			'__watcher_count_text' => '2 people get an e-mail when a reply is added.',
		),
		'rows' => $rows,
		'form' => array(
			'can_comment' => $flags['can_comment'],
			'action_url' => '/software/add_comment.php',
			'hidden_html' => $flags['can_comment'] ? pg_comments_form_hidden_html('', '/topic', 5, 'submitted_form', 3, 0) : '',
			'multipart' => false,
			'label_slot' => 'pg_comment_form_label',
			'watcher_checked' => true,
			'publish_default' => $staff ? 'now' : '',
			'state' => array('files_on' => false, 'watcher_box' => ($member && !$staff), 'name_mode' => $facts['name_mode'],
				'rating_on' => $thread['rating'], 'captcha_on' => false, 'can_publish' => $staff),
		),
		'controls' => array(
			'can_reply' => $member,
			'replying' => false,
			'cancel_url' => '/topic?r=abc#software_add_comment',
			'share_copied' => 'Link copied.',
			'share_prompt' => 'Copy the link to this comment:',
			'can_watch' => $flags['is_watching'] || $flags['not_watching'],
			'is_watcher' => false,
			'watch_action_url' => '/software/add_or_remove_watcher.php',
			'watch_hidden_html' => pg_comments_small_form_hidden_html('', '/topic', 5, 'submitted_form', 3, 'add'),
			'is_staff' => $staff,
			'allow_new' => true,
			'allow_action_url' => '/software/allow_or_disallow_new_comments.php',
			'allow_hidden_html' => pg_comments_small_form_hidden_html('', '/topic', 5, 'submitted_form', 3, 'disallow'),
		),
		'sections' => $sections,
		'slots' => array('pg_comment_form_message' => '', 'pg_comment_form_name' => '', 'pg_comment_form_name_options' => '', 'pg_comment_form_label' => 'reply'),
		'edit_chips' => $staff,
	);
}

// -- forms and views -----------------------------------------------------------

// The form widget each form page owns: its {{tab:}} => the widget's key.
function _test_forum_forms()
{
	return array(
		'{{tab:new_topic}}' => 'topic_form',
		'{{tab:doc_new}}' => 'doc_form',
		'{{tab:report}}' => 'report_form',
		'{{tab:contact}}' => 'contact_form',
		'{{tab:staff_entry}}' => 'staff_form',
		'{{tab:blog_new}}' => 'blog_form',
	);
}

// Whether a widget config lists records or shows one.
function _test_forum_is_view($cfg)
{
	return isset($cfg['regionType']) && in_array($cfg['regionType'], array('form_list_view', 'form_item_view'), true);
}

// The key of the form widget whose records a view shows ('' for none).
function _test_forum_form_of($cfg)
{
	$forms = _test_forum_forms();
	if (!_test_forum_is_view($cfg) || !isset($cfg['custom_form_page_id'], $forms[$cfg['custom_form_page_id']])) {
		return '';
	}
	return $forms[$cfg['custom_form_page_id']];
}

// Whether a list only counts: its loop area is empty, so it prints its
// surround with the number and reads no row.
function _test_forum_is_count_list($w)
{
	if (!isset($w['config']['regionType']) || $w['config']['regionType'] !== 'form_list_view' || !is_array($w['tree'])) {
		return false;
	}
	$found = _test_forum_loop_parent($w['tree']);
	return $found !== null && empty($found[1]['children']);
}

// Whether a view config carries a filter row.
function _test_forum_has_row($cfg, $row)
{
	foreach (isset($cfg['filters']) && is_array($cfg['filters']) ? $cfg['filters'] : array() as $f) {
		if (isset($f['field'], $f['operator'], $f['value']) && $f['field'] === $row['field'] && $f['operator'] === $row['operator']
			&& $f['value'] === $row['value'] && (isset($f['dynamic_value']) ? $f['dynamic_value'] : '') === $row['dynamic_value']) {
			return true;
		}
	}
	return false;
}

// The form control named $name in a tree, null when there is none.
function _test_forum_control($tree, $name)
{
	foreach (_test_forum_nodes($tree) as $n) {
		if (in_array(_test_forum_tag($n), array('input', 'select', 'textarea'), true)) {
			$a = _test_forum_attrs($n);
			if (isset($a['name']) && $a['name'] === $name) {
				return $n;
			}
		}
	}
	return null;
}

// The options of a select node: list of array(value, selected).
function _test_forum_options($select)
{
	$out = array();
	foreach (is_array($select) && isset($select['children']) ? $select['children'] : array() as $o) {
		if (_test_forum_tag($o) !== 'option') {
			continue;
		}
		$a = _test_forum_attrs($o);
		$value = isset($a['value']) ? $a['value'] : (isset($o['props']['text']) ? (string) $o['props']['text'] : '');
		$out[] = array($value, array_key_exists('selected', $a));
	}
	return $out;
}

// A form's controls as the form stores them.
function _test_forum_controls($form)
{
	return _pg_cf_controls(_test_forum_tpl()['widgets'][$form]['tree'], 0);
}

// The stored answers of a form's pick list or radio group $name.
function _test_forum_answers($form, $name)
{
	$controls = _test_forum_controls($form);
	$out = array();
	foreach (isset($controls[$name]) ? $controls[$name]['options'] : array() as $o) {
		$out[] = $o['value'];
	}
	return $out;
}

// The folder a form's file field keeps what is sent in, as the template
// names it.
function _test_forum_upload_folder($form, $name)
{
	$n = _test_forum_control(_test_forum_tpl()['widgets'][$form]['tree'], $name);
	return isset($n['props']['_cf']['upload_folder_id']) ? $n['props']['_cf']['upload_folder_id'] : null;
}

// The sample records of the form a page owns.
function _test_forum_samples($page_key)
{
	$pages = _test_forum_pages();
	return $pages[$page_key]['form']['sample_records'];
}

// The template's own CSS: the User Styles entry without the block rules.
function _test_forum_own_css()
{
	$tpl = _test_forum_tpl();
	$list = json_decode($tpl['assets']['css'], true);
	$css = '';
	foreach (is_array($list) ? $list : array() as $entry) {
		if (isset($entry['meta']) && $entry['meta'] === 'user-styles') {
			$css .= (string) $entry['content'];
		}
	}
	$source = _pg_designer_block_css_source();
	$css = str_replace($source['mark'] . "\n", '', $css);
	foreach ($source['rules'] as $rule) {
		$css = str_replace($rule . "\n", '', $css);
	}
	// The rules every template shares have a test of their own.
	$css = str_replace(pg_design_template_large_text_css() . "\n", '', $css);
	return $css;
}

// The selectors of a style sheet: comments and at-rule preludes left out.
function _test_forum_selectors($css)
{
	$plain = preg_replace('~/\*.*?\*/~s', '', $css);
	preg_match_all('/([^{}]+)\{/', $plain, $m);
	$out = array();
	foreach ($m[1] as $selector) {
		$selector = trim($selector);
		if ($selector !== '' && strpos($selector, '@') !== 0) {
			$out[] = $selector;
		}
	}
	return $out;
}

// A selector's specificity as one number: ids, classes and pseudo-classes,
// types and pseudo-elements.
function _test_forum_specificity($selector)
{
	$s = $selector;
	$elements = preg_match_all('/::[\w-]+/', $s);
	$s = preg_replace('/::[\w-]+/', ' ', $s);
	$ids = preg_match_all('/#[\w-]+/', $s);
	$s = preg_replace('/#[\w-]+/', ' ', $s);
	$classes = preg_match_all('/\.[\w-]+/', $s) + preg_match_all('/:[\w-]+(\([^)]*\))?/', $s);
	$s = preg_replace(array('/\.[\w-]+/', '/:[\w-]+(\([^)]*\))?/'), ' ', $s);
	$elements += preg_match_all('/[a-z][\w-]*/i', $s);
	return $ids * 10000 + $classes * 100 + $elements;
}

// The lang() literals of the template file, as written (\' unescaped).
function _test_forum_lang_literals()
{
	$source = (string) file_get_contents(_test_forum_file());
	preg_match_all("/\\blang\\('((?:[^'\\\\]|\\\\.)*)'\\)/", $source, $m);
	$out = array();
	foreach ($m[1] as $literal) {
		$out[] = strtr($literal, array("\\'" => "'", '\\\\' => '\\'));
	}
	return array_values(array_unique($out));
}

// The texts of a sample's rich text: its paragraphs, subheads, list items
// and code, decoded.
function _test_forum_rich_parts($html)
{
	preg_match_all('~<(p|h2|li|code)>(.*?)</\1>~s', $html, $m);
	$out = array();
	foreach ($m[2] as $part) {
		$out[] = html_entity_decode($part, ENT_QUOTES, 'UTF-8');
	}
	return $out;
}

// -- 1. the file ---------------------------------------------------------------

// The file loads without a notice (the runner turns one into an error),
// carries the template keys, and its order, look, palette and thumbnail are
// known to the platform and its own.
function test_forum_template_loads()
{
	$tpl = _test_forum_tpl();
	pg_assert_true(is_array($tpl), 'the template is an array');
	foreach (array('name', 'version', 'framework', 'order', 'icon', 'thumb', 'description', 'look', 'palette', 'highlights', 'folders', 'pages', 'widgets', 'shared', 'assets') as $key) {
		pg_assert_true(array_key_exists($key, $tpl), 'key ' . $key);
	}
	pg_assert_same(lang('Community Forum & Docs'), $tpl['name'], 'name');
	pg_assert_same(1, preg_match('/^\d+\.\d+\.\d+$/', $tpl['version']), 'version x.y.z');
	// 1.1.0: replies and feedback on the Comments widget, the lists of
	// recent replies and the comment e-mails drawn by it; 1.2.0: the board
	// page's latest replies, held to the board by a record filter; 1.3.0:
	// the inbox, desk and report threads on the Comments widget, and the
	// blog; 1.3.1: the conversation's answers labelled replies; 1.3.2:
	// readable alert links; 1.3.3: the report notes' own button words, a
	// guide's byline as its author; 1.3.4: the masthead's links from xl;
	// 1.4.0: the home's popular tags strip and motion.
	pg_assert_true(version_compare($tpl['version'], '1.4.0', '>='), 'version at least 1.4.0');
	pg_assert_same('bootstrap5', $tpl['framework'], 'framework');
	pg_assert_same(90, $tpl['order'], 'order');
	pg_assert_same('bi-chat-square-text', $tpl['icon'], 'icon');
	pg_assert_same('forum', $tpl['thumb'], 'thumb');
	pg_assert_same(array('look' => 'minimal', 'palette' => 'pine'), pg_design_template_theme($tpl), 'a built-in look and the first suggested palette');
	pg_assert_true(function_exists('_pg_design_thumb_forum'), 'the thumbnail is drawn by its own function');
	pg_assert_contains('<svg class="pg-design-thumb"', pg_design_thumb_svg('minimal', 'aurora', '', '', 'forum'), 'the thumbnail draws');
	pg_assert_same(4, count($tpl['highlights']), 'four highlights');
	pg_assert_true(trim($tpl['description']) !== '', 'a description');

	$orders = array();
	$themes = array();
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$other = _pg_tpl_include($file);
		if (!is_array($other)) {
			continue;
		}
		if (isset($other['order'])) {
			$orders[basename($file, '.php')] = (int) $other['order'];
		}
		$themes[basename($file, '.php')] = (isset($other['look']) ? $other['look'] : '') . '/' . (isset($other['palette']) ? $other['palette'] : '');
	}
	pg_assert_same(array('pinegrap-forum'), array_keys($orders, 90, true), 'order 90 is the forum\'s alone');
	pg_assert_same(array('pinegrap-forum'), array_keys($themes, 'minimal/aurora', true), 'no other template suggests minimal with aurora');
	pg_assert_true(isset(pg_design_templates()['pinegrap-forum']), 'the template is listed');
	pg_assert_same(61, count($tpl['pages']), '61 pages');

	// The folders: the template's root and its three folders, the private
	// one for the moderators.
	pg_assert_same(array('root', 'public', 'registration', 'private'), array_keys($tpl['folders']), 'the folders');
	pg_assert_same(array('name' => 'pinegrap_forum', 'access' => 'public'), $tpl['folders']['root'], 'the root folder');
	foreach (array('public' => 'public', 'registration' => 'registration', 'private' => 'private') as $key => $access) {
		pg_assert_same($access, $tpl['folders'][$key]['access'], $key . ' access');
		pg_assert_same('root', $tpl['folders'][$key]['parent'], $key . ' parent');
	}
}

// -- 2. placeholders -----------------------------------------------------------

// Every page, tab, folder, widget and shared component a placeholder names
// exists, and every widget sits on a page or on none.
function test_forum_placeholders_resolve()
{
	$tpl = _test_forum_tpl();
	$pages = _test_forum_pages();
	$json = json_encode(array($tpl['pages'], $tpl['widgets'], $tpl['shared']));

	preg_match_all('/\{\{(page|tab):([a-z0-9_-]+)\}\}/', $json, $m, PREG_SET_ORDER);
	pg_assert_true(count($m) > 100, 'page and tab placeholders found');
	foreach ($m as $x) {
		pg_assert_true(isset($pages[$x[2]]), '{{' . $x[1] . ':' . $x[2] . '}} names a page');
	}
	preg_match_all('/\{\{folder:([a-z0-9_-]+)\}\}/', $json, $m, PREG_SET_ORDER);
	pg_assert_true(count($m) >= 3, 'folder placeholders found');
	foreach ($m as $x) {
		pg_assert_true(isset($tpl['folders'][$x[1]]), '{{folder:' . $x[1] . '}} names a folder');
	}
	preg_match_all('/\{\{contact_group:([a-z0-9_-]+)\}\}/', $json, $m);
	pg_assert_same(array('newsletter'), array_values(array_unique($m[1])), 'one contact group is named');
	pg_assert_same(array('newsletter'), array_keys($tpl['contact_groups']), 'and the template makes it');
	preg_match_all('/"templateWidget":"([^"]+)"/', $json, $m);
	foreach ($m[1] as $key) {
		pg_assert_true(isset($tpl['widgets'][$key]), 'widget ' . $key . ' exists');
	}
	foreach ($tpl['widgets'] as $key => $w) {
		pg_assert_true(in_array($key, $m[1], true), 'widget ' . $key . ' is placed');
		pg_assert_true($w['page'] === '' || isset($pages[$w['page']]), 'widget ' . $key . ' page');
	}
	preg_match_all('/"templateShared":"([^"]+)"/', $json, $m);
	foreach ($m[1] as $key) {
		pg_assert_true(isset($tpl['shared'][$key]), 'shared ' . $key . ' exists');
	}
	foreach ($tpl['shared'] as $key => $s) {
		pg_assert_true(in_array($key, $m[1], true), 'shared ' . $key . ' is placed');
	}
	$names = array();
	foreach ($pages as $key => $p) {
		pg_assert_true(isset($tpl['folders'][$p['folder']]), 'page ' . $key . ' folder');
		pg_assert_false(isset($names[$p['name']]), 'page ' . $key . ' has an address of its own: ' . $p['name']);
		$names[$p['name']] = true;
	}
	pg_assert_same(count($tpl['pages']), count($pages), 'every page key is used once');
}

// -- 3. the live rules ---------------------------------------------------------

// Every list and record view placed on a page a visitor or a member opens
// shows topics only while they are not Hidden and guides only while they
// are Live on the site; a members' page shows a guide in another status only to
// the member who sent it; no such page shows a report or the staff
// directory; and nothing on a public page is anyone's own records.
function test_forum_public_views_carry_live_rules()
{
	$tpl = _test_forum_tpl();
	$pages = _test_forum_pages();
	$checked = array();
	foreach (_test_forum_open_trees() as $page_key => $tree) {
		$folder = $pages[$page_key]['folder'];
		foreach (_test_forum_placed($tree) as $key) {
			$cfg = $tpl['widgets'][$key]['config'];
			if (!_test_forum_is_view($cfg)) {
				continue;
			}
			$form = _test_forum_form_of($cfg);
			$submitter_only = isset($cfg['access_control']) && $cfg['access_control'] === 'submitter_only';
			$own = !empty($cfg['viewer_filter']) || $submitter_only;
			$where = $page_key . ' ' . $key;
			pg_assert_true($form !== '', $where . ' shows a form of the template');
			if ($folder === 'public') {
				pg_assert_false($own, $where . ': a public page shows nobody\'s own records');
			}
			pg_assert_false($form === 'report_form', $where . ': no report outside the moderators\' pages');
			pg_assert_false($form === 'staff_form', $where . ': the staff directory stays with the moderators');
			if ($form === 'topic_form') {
				pg_assert_true(_test_forum_has_row($cfg, _test_forum_topic_live()), $where . ' leaves hidden topics out');
				pg_assert_false($submitter_only, $where . ': a hidden topic opens for nobody, its author included');
				$checked[$key] = true;
			}
			if ($form === 'doc_form') {
				if ($folder === 'public') {
					pg_assert_true(_test_forum_has_row($cfg, _test_forum_doc_live()), $where . ' shows published guides only');
					$checked[$key] = true;
				} else {
					pg_assert_true($own, $where . ': a guide on the desk is the member\'s own');
				}
			}
			if (in_array($form, array('topic_form', 'doc_form'), true) && !empty($cfg['viewer_filter'])) {
				pg_assert_same(false, $cfg['viewer_filter_editor'], $where . ': a moderator\'s own page lists their own records too');
				$checked[$key] = true;
			}
		}
	}
	$want = array('home_count_topics', 'home_count_solved', 'home_count_guides', 'home_announcements', 'home_latest', 'home_unanswered',
		'home_popular', 'home_guides', 'forum_count', 'forum_pinned', 'forum_topics', 'board_head', 'board_pinned', 'board_topics',
		'tag_topics', 'member_topics', 'unanswered_topics', 'docs_count', 'docs_featured', 'docs_latest', 'docs_all', 'section_guides',
		'topic_view', 'topic_aside', 'doc_view', 'my_topics_started', 'my_topics_followed', 'my_docs_list', 'my_docs_live');
	foreach (array_keys(_test_forum_boards()) as $board) {
		$want[] = 'board_count_' . $board;
	}
	foreach (array_keys(_test_forum_sections()) as $section) {
		$want[] = 'doc_count_' . $section;
	}
	foreach ($want as $key) {
		pg_assert_true(isset($checked[$key]), $key . ' is checked');
	}

	// The check itself: a list without the live row is caught.
	$cfg = $tpl['widgets']['home_latest']['config'];
	$cfg['filters'] = array();
	pg_assert_false(_test_forum_has_row($cfg, _test_forum_topic_live()), 'a missing live row is caught');
}

// Every filter, search field and order of the views of the template's forms
// names a field of the form or a field every record has, with an operator
// and a dynamic value the renderer knows, and compares a pick list with one
// of its stored answers: a list whose filter misses shows nothing.
function test_forum_view_settings_name_real_fields()
{
	$tpl = _test_forum_tpl();
	$operators = array('contains', 'does not contain', 'is equal to', 'is not equal to',
		'is less than', 'is less than or equal to', 'is greater than', 'is greater than or equal to');
	$standard = pg_sw_standard_fields();
	$counters = pg_sw_form_order_counters();
	$rows = 0;
	foreach ($tpl['widgets'] as $key => $w) {
		$cfg = $w['config'];
		$form = _test_forum_form_of($cfg);
		if ($form === '') {
			continue;
		}
		$controls = _test_forum_controls($form);
		foreach (isset($cfg['filters']) ? $cfg['filters'] : array() as $f) {
			$rows++;
			pg_assert_true(isset($controls[$f['field']]) || isset($standard[$f['field']]), $key . ' filters on a field: ' . $f['field']);
			pg_assert_true(in_array($f['operator'], $operators, true), $key . ' filters with a known operator: ' . $f['operator']);
			$dynamic = isset($f['dynamic_value']) ? $f['dynamic_value'] : '';
			pg_assert_true(in_array($dynamic, array('', 'url parameter', 'days ago'), true), $key . ' dynamic value ' . $dynamic);
			if ($dynamic === 'url parameter') {
				pg_assert_same($f['dynamic_value_attribute'], pg_sw_url_param_name($f['dynamic_value_attribute']), $key . ' address parameter is accepted as it is');
			} elseif ($dynamic === '' && isset($controls[$f['field']]) && $controls[$f['field']]['options']) {
				$values = array();
				foreach ($controls[$f['field']]['options'] as $o) {
					$values[] = $o['value'];
				}
				pg_assert_true(in_array($f['value'], $values, true), $key . ' compares ' . $f['field'] . ' with a stored answer: ' . $f['value']);
			}
		}
		foreach (isset($cfg['search_fields']) ? $cfg['search_fields'] : array() as $field) {
			pg_assert_true(isset($controls[$field]) || $field === 'reference_code', $key . ' searches a field of the form: ' . $field);
		}
		foreach (array('order_by_field', 'order_by_2_field') as $order) {
			$field = isset($cfg[$order]) ? (string) $cfg[$order] : '';
			if ($field === '') {
				continue;
			}
			pg_assert_true(isset($controls[$field]) || isset($standard[$field]) || in_array($field, $counters, true), $key . ' orders by a field: ' . $field);
			if (in_array($field, array('number_of_views', 'number_of_comments', 'recent_views', 'newest_activity_date_and_time'), true)) {
				pg_assert_true(!empty($cfg['detail_page_id']), $key . ' reads ' . $field . ' for its detail page');
			}
		}
	}
	pg_assert_true($rows > 80, 'filter rows were checked');
}

// -- 4. private views ----------------------------------------------------------

// A guide on the desk, a report, a conversation and the e-mails open only
// for whoever sent the record and the moderators; the topic and the guide
// pages show their record by the live rule alone; the forms sit on the
// members' pages, with addresses by reference code; the moderators' pages
// are private.
function test_forum_private_views()
{
	$tpl = _test_forum_tpl();
	$pages = _test_forum_pages();
	$w = $tpl['widgets'];

	foreach (array('doc_submission_view' => 'registration', 'conversation' => 'registration', 'staff_report_view' => 'private') as $key => $folder) {
		pg_assert_same('submitter_only', $w[$key]['config']['access_control'], $key . ' access');
		pg_assert_true(empty($w[$key]['config']['filters']), $key . ' has no filters');
		pg_assert_same($folder, $pages[$w[$key]['page']]['folder'], $key . ' page folder');
	}
	foreach (array('topic_view' => _test_forum_topic_live(), 'topic_aside' => _test_forum_topic_live(), 'doc_view' => _test_forum_doc_live()) as $key => $live) {
		pg_assert_same('public', $w[$key]['config']['access_control'], $key . ' is public');
		pg_assert_same(array($live), $w[$key]['config']['filters'], $key . ' filters are the live rule');
		pg_assert_same('public', $pages[$w[$key]['page']]['folder'], $key . ' page folder');
	}
	pg_assert_same('title', $w['topic_view']['config']['title_field'], 'a topic\'s title is its page\'s title');
	pg_assert_same('title', $w['doc_view']['config']['title_field'], 'a guide\'s title is its page\'s title');

	foreach (array('new_topic', 'doc_new', 'report') as $key) {
		pg_assert_same('registration', $pages[$key]['folder'], $key . ' folder');
		pg_assert_same(0, $pages[$key]['form']['pretty_urls'], $key . ' addresses use the reference code');
	}
	foreach (array('my_account', 'profile', 'change_password', 'email_preferences', 'address_book', 'inbox', 'conversation',
		'my_topics', 'my_docs', 'doc_submission') as $key) {
		pg_assert_same('registration', $pages[$key]['folder'], $key . ' folder');
	}
	foreach (array('staff', 'staff_topics', 'staff_docs', 'staff_reports', 'staff_report', 'staff_directory', 'staff_entry', 'blog_new') as $key) {
		pg_assert_same('private', $pages[$key]['folder'], $key . ' folder');
		pg_assert_contains('"templateShared":"staff_bar"', json_encode($pages[$key]['tree']), $key . ' has the moderators\' bar');
	}

	// The members' own lists: their own records only, never every record
	// for whoever may edit the form.
	$own = array('my_topics_started' => array(true, false), 'my_topics_followed' => array(false, true),
		'my_docs_list' => array(true, false), 'my_docs_live' => array(true, false));
	foreach ($own as $key => $want) {
		$cfg = $w[$key]['config'];
		pg_assert_true(!empty($cfg['viewer_filter']), $key . ' lists the viewer\'s own');
		pg_assert_same($want[0], $cfg['viewer_filter_submitter'], $key . ' submitter');
		pg_assert_same($want[1], $cfg['viewer_filter_watcher'], $key . ' watcher');
		pg_assert_same(false, $cfg['viewer_filter_editor'], $key . ' editor');
		pg_assert_same('registration', $pages[$w[$key]['page']]['folder'], $key . ' page folder');
	}

	// A report is shown on the moderators' pages and in their e-mails
	// alone, and a viewer's own records on the members' pages alone.
	foreach ($w as $key => $widget) {
		$cfg = $widget['config'];
		if ($widget['page'] === '') {
			continue;
		}
		$folder = $pages[$widget['page']]['folder'];
		if (_test_forum_form_of($cfg) === 'report_form') {
			pg_assert_same('private', $folder, $key . ': a report view is private');
		}
		if (!empty($cfg['viewer_filter'])) {
			pg_assert_same('registration', $folder, $key . ': a viewer\'s own list is on a members\' page');
		}
		// A list of followed topics reads the followers of its detail page:
		// the topic page, whose record view shows the topics' form
		// (pg_sw_list_watcher_page_id()). Any other page has none of them.
		// The watcher audience is on unless the config switches it off, as
		// the renderer reads it.
		if (_test_forum_form_of($cfg) === 'topic_form' && !empty($cfg['viewer_filter'])
			&& (!isset($cfg['viewer_filter_watcher']) || !empty($cfg['viewer_filter_watcher']))) {
			pg_assert_same('{{tab:topic}}', $cfg['detail_page_id'], $key . ': followers of the topic page');
		}
	}
}

// My topics lists the live topics the member follows: the ones under whose
// reply form they ticked the box, by the follower kept on the topic page,
// never the ones they started (the list above) and never every topic for a
// moderator. The most recently active first; it does not page, the list of
// started topics does. The side card says the followed topics appear here.
function test_forum_my_topics_lists_followed_topics()
{
	$tpl = _test_forum_tpl();
	$pages = _test_forum_pages();
	$cfg = $tpl['widgets']['my_topics_followed']['config'];
	pg_assert_same('my_topics', $tpl['widgets']['my_topics_followed']['page'], 'on My topics');
	pg_assert_same('form_list_view', $cfg['regionType'], 'a form list');
	pg_assert_same('{{tab:new_topic}}', $cfg['custom_form_page_id'], 'of the Forum Topics form');
	pg_assert_same('{{tab:topic}}', $cfg['detail_page_id'], 'followers of the topic page, its rows open it');
	pg_assert_same(array(true, false, true, false),
		array($cfg['viewer_filter'], $cfg['viewer_filter_submitter'], $cfg['viewer_filter_watcher'], $cfg['viewer_filter_editor']),
		'the viewer filter on the watcher alone');
	pg_assert_same(array(_test_forum_topic_live()), $cfg['filters'], 'the live rule and nothing else');
	pg_assert_same(array('newest_activity_date_and_time', 'DESC'), array($cfg['order_by_field'], $cfg['order_by_direction']), 'the most recently active first');
	pg_assert_same($cfg['items_per_page'], $cfg['max_results'], 'it does not page');
	pg_assert_true($cfg['max_results'] > 0, 'a fixed number');
	pg_assert_true(isset($cfg['empty_message']) && $cfg['empty_message'] !== '', 'says how to follow a topic when empty');

	$placed = _test_forum_placed(_test_forum_resolve($pages['my_topics']['tree']));
	pg_assert_true(in_array('my_topics_followed', $placed, true), 'placed on My topics');
	pg_assert_true(array_search('my_topics_started', $placed, true) < array_search('my_topics_followed', $placed, true), 'after the topics the member started');

	$json = json_encode($pages['my_topics']['tree'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	pg_assert_contains(json_encode(lang('Topics you follow'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $json, 'its heading');
	pg_assert_contains('"aria-labelledby","value":"pf-followed"', $json, 'the section is named by its heading');
	pg_assert_contains(json_encode(lang('To follow someone else\'s topic, choose Follow this topic under its replies, or tick the box under the reply form when you reply: the topic then appears here, and its new replies come to you by e-mail.'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $json, 'the card says how to follow a topic and that followed topics appear here');
	pg_assert_contains(json_encode(lang('The topics you started, the topics you follow and your latest replies.'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $json, 'the lead names the member\'s replies too');
}

// -- 5. the forms --------------------------------------------------------------

// What a member fills in: the fields, their kinds, roles and limits, the
// pick lists' answers and the upload folders.
function test_forum_author_fields()
{
	$topic = _test_forum_controls('topic_form');
	pg_assert_same(array('board', 'kind', 'title', 'body', 'tags', 'attachment', 'guidelines', 'status', 'pinned', 'announcement', 'staff_note'), array_keys($topic), 'the Forum Topics fields, in order');
	pg_assert_same(array('pick list', true, 'category'), array($topic['board']['type'], $topic['board']['required'], $topic['board']['rss_field']), 'board');
	pg_assert_same(array_values(_test_forum_boards()), _test_forum_answers('topic_form', 'board'), 'the boards, in order');
	pg_assert_same(array('radio button', true), array($topic['kind']['type'], $topic['kind']['required']), 'kind');
	pg_assert_same(_test_forum_kinds(), _test_forum_answers('topic_form', 'kind'), 'the kinds');
	pg_assert_same(array('text box', true, 'title', 120), array($topic['title']['type'], $topic['title']['required'], $topic['title']['rss_field'], $topic['title']['maxlength']), 'title');
	pg_assert_same(array('text area', true, true), array($topic['body']['type'], $topic['body']['required'], $topic['body']['wysiwyg']), 'body is required rich text');
	pg_assert_same(array('text box', false), array($topic['tags']['type'], $topic['tags']['required']), 'tags');
	pg_assert_same(array('file upload', false, '{{folder:public}}'), array($topic['attachment']['type'], $topic['attachment']['required'], _test_forum_upload_folder('topic_form', 'attachment')), 'attachment');
	pg_assert_same(array('check box', true), array($topic['guidelines']['type'], $topic['guidelines']['required']), 'the guidelines box');

	$doc = _test_forum_controls('doc_form');
	pg_assert_same(array('section', 'title', 'summary', 'body', 'version', 'tags', 'attachment', 'byline', 'rights', 'status', 'featured', 'doc_order'), array_keys($doc), 'the Community Docs fields, in order');
	pg_assert_same(array('pick list', true, 'category'), array($doc['section']['type'], $doc['section']['required'], $doc['section']['rss_field']), 'section');
	pg_assert_same(array_values(_test_forum_sections()), _test_forum_answers('doc_form', 'section'), 'the sections, in order');
	pg_assert_same(array(true, 'title'), array($doc['title']['required'], $doc['title']['rss_field']), 'title');
	pg_assert_same(array('text area', true, 'description'), array($doc['summary']['type'], $doc['summary']['required'], $doc['summary']['rss_field']), 'summary');
	pg_assert_same(array('text area', true, true), array($doc['body']['type'], $doc['body']['required'], $doc['body']['wysiwyg']), 'body is required rich text');
	pg_assert_same(array('text box', false), array($doc['version']['type'], $doc['version']['required']), 'version');
	pg_assert_same(array('file upload', false, '{{folder:public}}'), array($doc['attachment']['type'], $doc['attachment']['required'], _test_forum_upload_folder('doc_form', 'attachment')), 'attachment');
	pg_assert_same(array('text box', true), array($doc['byline']['type'], $doc['byline']['required']), 'byline');
	pg_assert_same(array('check box', true), array($doc['rights']['type'], $doc['rights']['required']), 'the rights box');

	$report = _test_forum_controls('report_form');
	pg_assert_same(array('post', 'reason', 'details', 'status', 'staff_note'), array_keys($report), 'the Forum Reports fields, in order');
	pg_assert_same(array('text box', true, 'post'), array($report['post']['type'], $report['post']['required'], $report['post']['url_param']), 'post, filled from ?post=');
	pg_assert_same('post', pg_sw_url_param_name('post'), 'the post parameter is accepted as it is');
	pg_assert_same(array('pick list', true), array($report['reason']['type'], $report['reason']['required']), 'reason');
	pg_assert_same(_test_forum_report_reasons(), _test_forum_answers('report_form', 'reason'), 'the reasons');
	pg_assert_same(array('text area', false), array($report['details']['type'], $report['details']['required']), 'details');

	$contact = _test_forum_controls('contact_form');
	pg_assert_same(array('first_name', 'last_name', 'email', 'topic', 'message'), array_keys($contact), 'the contact fields');
	pg_assert_same('email_address', $contact['email']['contact_field'], 'the e-mail is the contact\'s');

	$news = _test_forum_controls('newsletter_form');
	pg_assert_same(array('email', 'consent'), array_keys($news), 'the newsletter\'s fields');
	pg_assert_same('email_address', $news['email']['contact_field'], 'the address becomes a contact');

	// Every label names a control of its form, and every hint the control
	// it describes.
	foreach (array('topic_form', 'doc_form', 'report_form', 'contact_form', 'newsletter_form', 'staff_form', 'blog_form') as $form) {
		$tree = _test_forum_tpl()['widgets'][$form]['tree'];
		$ids = array();
		foreach (_test_forum_nodes($tree) as $n) {
			if (!empty($n['props']['id'])) {
				$ids[$n['props']['id']] = _test_forum_tag($n);
			}
		}
		foreach (_test_forum_nodes($tree) as $n) {
			$a = _test_forum_attrs($n);
			if (_test_forum_tag($n) === 'label') {
				pg_assert_true(isset($a['for'], $ids[$a['for']]) && in_array($ids[$a['for']], array('input', 'select', 'textarea'), true), $form . ': a label names its control');
			}
			if (isset($a['aria-describedby'])) {
				pg_assert_true(isset($ids[$a['aria-describedby']]), $form . ': a hint is there for ' . $a['aria-describedby']);
			}
		}
	}
}

// The fields the moderators fill are office use only, each alone in a box
// with its label, store a default a member cannot change (a real option: an
// empty one is never stored, and the control panel would save the first
// answer on the next change), and leave nothing of themselves on a
// member's form.
function test_forum_office_fields()
{
	$tpl = _test_forum_tpl();
	$office = array(
		'topic_form' => array('status' => array('pick list', lang('Open')), 'pinned' => array('pick list', lang('No')),
			'announcement' => array('pick list', lang('No')), 'staff_note' => array('text area', '')),
		'doc_form' => array('status' => array('pick list', lang('Awaiting review')), 'featured' => array('pick list', lang('No')),
			'doc_order' => array('text box', '')),
		'report_form' => array('status' => array('pick list', lang('Open')), 'staff_note' => array('text area', '')),
	);
	$author = array(
		'topic_form' => array('board', 'kind', 'title', 'body', 'tags', 'attachment', 'guidelines'),
		'doc_form' => array('section', 'title', 'summary', 'body', 'version', 'tags', 'attachment', 'byline', 'rights'),
		'report_form' => array('post', 'reason', 'details'),
	);
	pg_assert_same(_test_forum_topic_statuses(), _test_forum_answers('topic_form', 'status'), 'the topic statuses');
	pg_assert_same(_test_forum_yes_no(), _test_forum_answers('topic_form', 'pinned'), 'pinned');
	pg_assert_same(_test_forum_yes_no(), _test_forum_answers('topic_form', 'announcement'), 'announcement');
	pg_assert_same(_test_forum_doc_statuses(), _test_forum_answers('doc_form', 'status'), 'the desk statuses');
	pg_assert_same(_test_forum_yes_no(), _test_forum_answers('doc_form', 'featured'), 'featured');
	pg_assert_same(_test_forum_report_statuses(), _test_forum_answers('report_form', 'status'), 'the report statuses');

	foreach ($office as $form => $fields) {
		$tree = $tpl['widgets'][$form]['tree'];
		$controls = _pg_cf_controls($tree, 0);
		foreach ($fields as $name => $want) {
			$n = _test_forum_control($tree, $name);
			pg_assert_true(is_array($n), $form . ' ' . $name . ' exists');
			pg_assert_true(isset($n['props']['_cf']['office_use_only']) && $n['props']['_cf']['office_use_only'] === true, $form . ' ' . $name . ' is office use only');
			pg_assert_false(array_key_exists('required', _test_forum_attrs($n)), $form . ' ' . $name . ' is not required');
			pg_assert_same($want[0], $controls[$name]['type'], $form . ' ' . $name . ' type');
			pg_assert_same($want[1], $controls[$name]['default_value'], $form . ' ' . $name . ' default');
			if (_test_forum_tag($n) === 'select') {
				$selected = 0;
				foreach (_test_forum_options($n) as $o) {
					pg_assert_true($o[0] !== '', $form . ' ' . $name . ' has no option whose value is empty');
					$selected += $o[1] ? 1 : 0;
				}
				pg_assert_same(1, $selected, $form . ' ' . $name . ' has one selected option');
			}
			pg_assert_false(isset(_test_forum_attrs($n)['aria-describedby']), $form . ' ' . $name . ' has no hint');
		}

		// Each office control sits alone in a box with its label.
		$walk = function ($node) use (&$walk, $fields, $form) {
			if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) {
				return;
			}
			foreach ($node['children'] as $child) {
				$a = _test_forum_attrs($child);
				if (in_array(_test_forum_tag($child), array('input', 'select', 'textarea'), true) && isset($a['name'], $fields[$a['name']])) {
					pg_assert_same('div', _test_forum_tag($node), $form . ' ' . $a['name'] . ' sits in a box');
					pg_assert_same(2, count($node['children']), $form . ' ' . $a['name'] . ' is alone with its label');
					$label = $node['children'][0];
					pg_assert_same('label', _test_forum_tag($label), $form . ' ' . $a['name'] . ' label first');
					pg_assert_same($child['props']['id'], _test_forum_attrs($label)['for'], $form . ' ' . $a['name'] . ' label names it');
				}
				$walk($child);
			}
		};
		$walk($tree);

		// What a member sees: the office controls, their labels and their
		// answers are gone, and nothing of them stands between the member's
		// last field and the CAPTCHA.
		$words = array();
		$map = array();
		foreach ($fields as $name => $want) {
			$words[] = $controls[$name]['label'];
			foreach ($controls[$name]['options'] as $o) {
				$words[] = $o['value'];
				$words[] = $o['label'];
			}
			$map[$name] = array('id' => count($map) + 1, 'office_use_only' => true, 'type' => $want[0], 'default_value' => '', 'folder_default' => false);
		}
		$member = $tree;
		pg_cf_apply_field_bindings($member, $map, null, 0, false);
		$nodes = _test_forum_nodes($member);
		$last_field = -1;
		$last_own = array();
		$captcha = -1;
		$submit = -1;
		foreach ($nodes as $i => $n) {
			if (isset($n['props']['text']) && is_string($n['props']['text'])) {
				pg_assert_false(in_array($n['props']['text'], $words, true), $form . ': no office label or answer left: ' . $n['props']['text']);
			}
			if (in_array(_test_forum_tag($n), array('input', 'select', 'textarea'), true)) {
				$a = _test_forum_attrs($n);
				pg_assert_false(isset($a['name']) && isset($fields[$a['name']]), $form . ': no office control left');
				if ($captcha < 0) {
					$last_field = $i;
					// The field's own label and hint may follow it.
					$last_own = array_filter(array(isset($n['props']['id']) ? $n['props']['id'] : '', isset($a['aria-describedby']) ? $a['aria-describedby'] : ''));
				}
			}
			if (isset($n['props']['_bindings']['section']) && $n['props']['_bindings']['section'] === 'captcha') {
				$captcha = $i;
			}
			if (_test_forum_tag($n) === 'button' && (_test_forum_attrs($n)['type'] ?? '') === 'submit') {
				$submit = $i;
			}
		}
		pg_assert_true($last_field >= 0 && $captcha > $last_field, $form . ': the CAPTCHA follows the member\'s fields');
		pg_assert_true($submit > $captcha, $form . ': the send button comes after the CAPTCHA');
		for ($i = $last_field + 1; $i < $captcha; $i++) {
			$tag = _test_forum_tag($nodes[$i]);
			$a = _test_forum_attrs($nodes[$i]);
			if (($tag === 'label' && isset($a['for']) && in_array($a['for'], $last_own, true))
				|| (isset($nodes[$i]['props']['id']) && in_array($nodes[$i]['props']['id'], $last_own, true))) {
				continue;
			}
			pg_assert_false(in_array($tag, array('fieldset', 'legend', 'label'), true), $form . ': no ' . $tag . ' before the CAPTCHA');
			pg_assert_false(in_array('form-text', _test_forum_classes($nodes[$i]), true), $form . ': no help text before the CAPTCHA');
		}
		foreach ($author[$form] as $name) {
			pg_assert_true(is_array(_test_forum_control($member, $name)), $form . ' ' . $name . ' stays on the member\'s form');
		}
	}
}

// Every form a visitor or a member sends carries the CAPTCHA node: a
// designed form shows the CAPTCHA only where its tree has that node.
function test_forum_forms_carry_captcha()
{
	$tpl = _test_forum_tpl();
	$has = function ($tree) {
		foreach (_test_forum_nodes($tree) as $n) {
			if (isset($n['props']['_bindings']['section']) && $n['props']['_bindings']['section'] === 'captcha') {
				return true;
			}
		}
		return false;
	};
	foreach (array('topic_form', 'doc_form', 'report_form', 'contact_form') as $key) {
		pg_assert_true($has($tpl['widgets'][$key]['tree']), $key . ' has a CAPTCHA');
	}
	$forms = 0;
	foreach (_test_forum_open_trees() as $page_key => $tree) {
		foreach (_test_forum_placed($tree) as $key) {
			if ($tpl['widgets'][$key]['config']['regionType'] === 'custom_form') {
				$forms++;
				pg_assert_true($has($tpl['widgets'][$key]['tree']), $page_key . ' ' . $key . ' has a CAPTCHA');
				pg_assert_same('page', $tpl['widgets'][$key]['config']['form_source'], $key . ' is its page\'s form');
			}
		}
	}
	pg_assert_same(5, $forms, 'five forms on the open pages');
}

// -- 6. one vocabulary -------------------------------------------------------

// The boards, the sections, the tags and the statuses are the same words in
// the forms, the links, the lists' filters and the sample records.
function test_forum_one_vocabulary()
{
	$tpl = _test_forum_tpl();
	$pages = _test_forum_pages();
	$boards = _test_forum_boards();
	$sections = _test_forum_sections();
	$all = json_encode(array($tpl['pages'], $tpl['widgets'], $tpl['shared']), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

	// Every board link names a board, every section link a section, every
	// status link a topic status.
	foreach (array('board' => array('board', $boards), 'docs_section' => array('section', $sections), 'staff_topics' => array('status', _test_forum_topic_statuses())) as $page => $x) {
		preg_match_all('/\{\{page:' . $page . '\}\}\?' . $x[0] . '=([^"#&]+)/', $all, $m);
		pg_assert_true(count($m[1]) >= 4, $page . ' links found');
		foreach ($m[1] as $encoded) {
			pg_assert_true(in_array(rawurldecode($encoded), $x[1], true), $page . ' link names one: ' . rawurldecode($encoded));
			pg_assert_same(rawurlencode(rawurldecode($encoded)), $encoded, $page . ' link is encoded: ' . $encoded);
		}
	}
	// Home, the board page and the forum's side column link every board;
	// the docs, a section and a guide every section.
	foreach (array('home' => 'board', 'board' => 'board', 'forum' => 'board', 'docs' => 'docs_section', 'docs_section' => 'docs_section', 'doc' => 'docs_section') as $page_key => $target) {
		$tree = json_encode(_test_forum_resolve($pages[$page_key]['tree']), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$param = ($target === 'board') ? 'board' : 'section';
		foreach (($target === 'board') ? $boards : $sections as $name) {
			pg_assert_contains('"{{page:' . $target . '}}?' . $param . '=' . rawurlencode($name) . '"', $tree, $page_key . ' links ' . $name);
		}
	}
	// Each board's and each section's count is its own.
	foreach ($boards as $key => $name) {
		pg_assert_true(_test_forum_has_row($tpl['widgets']['board_count_' . $key]['config'], array('field' => 'board', 'operator' => 'is equal to', 'value' => $name, 'dynamic_value' => '')), 'board_count_' . $key . ' counts its board');
	}
	foreach ($sections as $key => $name) {
		pg_assert_true(_test_forum_has_row($tpl['widgets']['doc_count_' . $key]['config'], array('field' => 'section', 'operator' => 'is equal to', 'value' => $name, 'dynamic_value' => '')), 'doc_count_' . $key . ' counts its section');
	}

	// The tags to pick from are words the sample topics carry: in English
	// each is one of a line's words as written there, and in Turkish it is
	// found in a line the way the tag page's "contains" finds it.
	$tr = _test_forum_tr();
	$lines = array();
	foreach (_test_forum_samples('new_topic') as $r) {
		$lines[] = $r['tags'];
	}
	preg_match_all('/\{\{page:tag\}\}\?tag=([^"#&]+)/', $all, $m);
	$tags = array_values(array_unique(array_map('rawurldecode', $m[1])));
	pg_assert_true(count($tags) >= 8, 'tag links found');
	foreach ($tags as $tag) {
		foreach (array('en' => null, 'tr' => $tr) as $lang => $map) {
			$word = ($map === null) ? $tag : (isset($map[$tag]) ? $map[$tag] : '');
			$found = false;
			foreach ($lines as $line) {
				$line = ($map === null) ? $line : (isset($map[$line]) ? $map[$line] : '');
				$words = array_map('trim', explode(',', $line));
				$found = $found || (($map === null) ? in_array($word, $words, true) : mb_stripos($line, $word, 0, 'UTF-8') !== false);
			}
			pg_assert_true($word !== '' && $found, 'the tag ' . $tag . ' is a word of a sample topic (' . $lang . ')');
		}
	}

	// The masthead links the forum, the docs, the guidelines and the search
	// in its bar and its drawer; every menu link names a page.
	$masthead = json_encode($tpl['shared']['masthead']['tree']);
	foreach (array('forum', 'docs', 'guidelines', 'search') as $key) {
		pg_assert_true(substr_count($masthead, '"{{page:' . $key . '}}"') >= 2, 'the masthead links ' . $key . ' in the bar and the drawer');
	}
	// Five main links, the theme, the language, the sign-in and Start a
	// topic do not fit one row at lg with a long site name: the bar shows
	// its links from xl, the menu button stays up to xl.
	$by_label = array();
	foreach (_test_forum_nodes($tpl['shared']['masthead']['tree']) as $n) {
		if (isset($n['props']['_label'])) {
			$by_label[$n['props']['_label']] = isset($n['props']['cssClass']) ? ' ' . $n['props']['cssClass'] . ' ' : '';
		}
	}
	pg_assert_contains(' d-none d-xl-block ', $by_label[lang('Main Links')] ?? '', 'the main links from xl');
	pg_assert_contains(' d-xl-none ', $by_label[lang('Menu Button')] ?? '', 'the menu button up to xl');
	pg_assert_contains(' me-auto me-xl-3 ', $by_label[lang('Brand')] ?? '', 'the brand pushes the account links right up to xl');
	pg_assert_false(strpos(implode('', $by_label), '-lg-') !== false, 'nothing in the masthead switches at lg');
	preg_match_all('/\{\{page:([a-z0-9_]+)\}\}/', $masthead . json_encode($tpl['shared']['footer']['tree']), $m);
	foreach (array_unique($m[1]) as $key) {
		pg_assert_true(isset($pages[$key]), 'a menu link names a page: ' . $key);
	}
}

// -- 7. sample records -------------------------------------------------------

// Eighteen topics across every board and both kinds: five solved, one
// closed, none hidden, two pinned, two announcements. No name, no date and
// no brand: the author is the account that sends a topic, and the seeder
// dates the samples when the template is opened.
function test_forum_sample_topics()
{
	$samples = _test_forum_samples('new_topic');
	$controls = _test_forum_controls('topic_form');
	$tr = _test_forum_tr();
	pg_assert_same(18, count($samples), 'eighteen topics');
	pg_assert_true(count($samples) <= 24, 'within the seeder\'s cap');

	$count = array('board' => array(), 'kind' => array(), 'status' => array(), 'pinned' => array(), 'announcement' => array());
	$titles = array();
	foreach ($samples as $i => $r) {
		foreach ($r as $field => $value) {
			pg_assert_true(isset($controls[$field]), 'topic ' . $i . ' ' . $field . ' is a field of the form');
			pg_assert_true(empty($controls[$field]['options']) || $controls[$field]['type'] === 'check box'
				|| in_array($value, array_column($controls[$field]['options'], 'value'), true), 'topic ' . $i . ' ' . $field . ' is an answer: ' . $value);
		}
		foreach ($controls as $name => $c) {
			if ($c['required']) {
				pg_assert_true(isset($r[$name]) && $r[$name] !== '', 'topic ' . $i . ' fills ' . $name);
			}
		}
		pg_assert_same('yes', $r['guidelines'], 'topic ' . $i . ' agreed to the guidelines');
		pg_assert_true(!isset($r['staff_note']) || $r['staff_note'] === '', 'topic ' . $i . ' has no staff note');
		foreach (array_keys($count) as $field) {
			$count[$field][$r[$field]] = isset($count[$field][$r[$field]]) ? $count[$field][$r[$field]] + 1 : 1;
		}
		pg_assert_false(isset($titles[$r['title']]), 'topic ' . $i . ' has a title of its own');
		$titles[$r['title']] = true;
		pg_assert_true(mb_strlen($r['title'], 'UTF-8') <= 120, 'topic ' . $i . ' title fits');
		pg_assert_true(isset($tr[$r['title']], $tr[$r['tags']]), 'topic ' . $i . ' title and tags have Turkish values');
		pg_assert_same(0, strpos($r['body'], '<p>'), 'topic ' . $i . ' starts with a paragraph');
		pg_assert_same(0, preg_match('~<(?!/?(p|h2|ul|ol|li|pre|code)>)~', $r['body']), 'topic ' . $i . ' has no other markup (escaped words)');
		foreach (_test_forum_rich_parts($r['body']) as $part) {
			pg_assert_true(isset($tr[$part]), 'topic ' . $i . ' text has a Turkish value: ' . $part);
		}
	}
	pg_assert_same(array_values(_test_forum_boards()), array_values(array_intersect(array_values(_test_forum_boards()), array_keys($count['board']))), 'every board has a topic');
	foreach (_test_forum_kinds() as $kind) {
		pg_assert_true(isset($count['kind'][$kind]), 'a ' . $kind . ' topic');
	}
	$statuses = _test_forum_topic_statuses();
	pg_assert_same(12, $count['status'][$statuses[0]], 'twelve open');
	pg_assert_same(5, $count['status'][$statuses[1]], 'five solved');
	pg_assert_same(1, $count['status'][$statuses[2]], 'one closed');
	pg_assert_false(isset($count['status'][$statuses[3]]), 'none hidden');
	pg_assert_same(2, $count['pinned'][lang('Yes')], 'two pinned');
	pg_assert_same(2, $count['announcement'][lang('Yes')], 'two announcements');
}

// Twelve published guides across every section, two featured, each with a
// two-digit order of its own in its section.
function test_forum_sample_guides()
{
	$samples = _test_forum_samples('doc_new');
	$controls = _test_forum_controls('doc_form');
	$tr = _test_forum_tr();
	pg_assert_same(12, count($samples), 'twelve guides');

	$sections = array();
	$featured = 0;
	$orders = array();
	foreach ($samples as $i => $r) {
		foreach ($r as $field => $value) {
			pg_assert_true(isset($controls[$field]), 'guide ' . $i . ' ' . $field . ' is a field of the form');
			pg_assert_true(empty($controls[$field]['options']) || $controls[$field]['type'] === 'check box'
				|| in_array($value, array_column($controls[$field]['options'], 'value'), true), 'guide ' . $i . ' ' . $field . ' is an answer: ' . $value);
		}
		foreach ($controls as $name => $c) {
			if ($c['required']) {
				pg_assert_true(isset($r[$name]) && $r[$name] !== '', 'guide ' . $i . ' fills ' . $name);
			}
		}
		pg_assert_same(lang('Live on the site'), $r['status'], 'guide ' . $i . ' is published');
		pg_assert_same('yes', $r['rights'], 'guide ' . $i . ' agreed to the rights');
		pg_assert_same(1, preg_match('/^\d{2}$/', $r['doc_order']), 'guide ' . $i . ' has a two-digit order');
		pg_assert_false(isset($orders[$r['section']][$r['doc_order']]), 'guide ' . $i . ' order is its own in its section');
		$orders[$r['section']][$r['doc_order']] = true;
		$sections[$r['section']] = true;
		$featured += ($r['featured'] === lang('Yes')) ? 1 : 0;
		pg_assert_true(in_array($r['byline'], array_merge(array(lang('The docs team')), array_map('lang', _test_forum_people())), true), 'guide ' . $i . ' is signed by the docs team or a member');
		foreach (array('title', 'summary', 'tags') as $field) {
			pg_assert_true(isset($tr[$r[$field]]), 'guide ' . $i . ' ' . $field . ' has a Turkish value');
		}
		pg_assert_same(0, strpos($r['body'], '<p>'), 'guide ' . $i . ' starts with a paragraph');
		pg_assert_same(0, preg_match('~<(?!/?(p|h2|ul|ol|li|pre|code)>)~', $r['body']), 'guide ' . $i . ' has no other markup (escaped words)');
		foreach (_test_forum_rich_parts($r['body']) as $part) {
			pg_assert_true(isset($tr[$part]), 'guide ' . $i . ' text has a Turkish value: ' . $part);
		}
	}
	pg_assert_same(count(_test_forum_sections()), count($sections), 'every section has a guide');
	pg_assert_same(2, $featured, 'two featured');
}

// No sample names a month, a year or a season, and no text of the template
// names a real brand; a person's name stays in the guides' byline.
function test_forum_samples_never_go_stale()
{
	$tr = _test_forum_tr();
	// Months as names ("may" is a verb), seasons and years.
	$dates = '/\b(January|February|March|April|May|June|July|August|September|October|November|December|(?i:spring|summer|autumn|winter)|(19|20)\d{2})\b/';
	$people = array();
	foreach (_test_forum_people() as $name) {
		foreach (array($name, isset($tr[$name]) ? $tr[$name] : $name) as $written) {
			foreach (preg_split('/\s+/u', $written) as $w) {
				$people[] = $w;
			}
		}
	}
	$checked = 0;
	foreach (array('new_topic', 'doc_new', 'blog_new') as $page) {
		foreach (_test_forum_samples($page) as $i => $r) {
			foreach ($r as $field => $value) {
				$checked++;
				pg_assert_same(0, preg_match($dates, $value), $page . ' sample ' . $i . ' ' . $field . ' names no month, year or season');
				$turkish = isset($tr[$value]) ? $tr[$value] : '';
				pg_assert_same(0, preg_match('/\b(Ocak|Şubat|Mart|Nisan|Mayıs|Haziran|Temmuz|Ağustos|Eylül|Ekim|Kasım|Aralık|(19|20)\d{2})\b/u', $turkish), $page . ' sample ' . $i . ' ' . $field . ' names no month or year in Turkish');
				if ($field === 'byline') {
					continue;
				}
				foreach ($people as $w) {
					pg_assert_same(0, preg_match('/\b' . preg_quote($w, '/') . '\b/u', $value), $page . ' sample ' . $i . ' ' . $field . ' names ' . $w);
				}
			}
		}
	}
	pg_assert_true($checked > 200, 'sample values were checked');

	$brands = '/\b(Evernote|Notion|Obsidian|OneNote|Todoist|Trello|Slack|Asana|Jira|Google|Gmail|Microsoft|Outlook|Apple|iPhone|iPad|iCloud|Android|Windows|macOS|Dropbox|GitHub|Discord|Reddit|Zoom|Chrome|Firefox|Safari)\b/';
	foreach (_test_forum_lang_literals() as $literal) {
		pg_assert_same(0, preg_match($brands, $literal), 'no brand in ' . $literal);
		if (isset($tr[$literal])) {
			pg_assert_same(0, preg_match($brands, $tr[$literal]), 'no brand in the Turkish of ' . $literal);
		}
	}
}

// -- 8. pagination -------------------------------------------------------------

// Lists on one page share the page number: one list per page pages at most.
// A count reads no row and never pages; a list that does not page shows as
// many records as it holds.
function test_forum_one_paginated_list_per_page()
{
	$tpl = _test_forum_tpl();
	$counts = 0;
	foreach ($tpl['widgets'] as $key => $w) {
		if (_test_forum_is_count_list($w)) {
			$counts++;
			pg_assert_same(0, $w['config']['max_results'], $key . ': a count is never capped');
			$found = _test_forum_loop_parent($w['tree']);
			pg_assert_same('has_records', _test_forum_flag($found[0]), $key . ': a count of nothing prints no empty sentence');
			pg_assert_contains('"__result_count"', json_encode($w['tree']), $key . ' prints its number');
		}
	}
	// The front page's three, a board's and a section's six each, the
	// forum's, a board's, the docs' and the dashboard's six.
	pg_assert_same(24, $counts, 'twenty-four counts');
	foreach (_test_forum_pages() as $page_key => $p) {
		$paged = array();
		foreach (_test_forum_placed(_test_forum_resolve($p['tree'])) as $key) {
			$w = $tpl['widgets'][$key];
			$cfg = $w['config'];
			if (!isset($cfg['regionType']) || $cfg['regionType'] !== 'form_list_view' || _test_forum_is_count_list($w)) {
				continue;
			}
			$max = isset($cfg['max_results']) ? (int) $cfg['max_results'] : 0;
			$ipp = isset($cfg['items_per_page']) ? (int) $cfg['items_per_page'] : 10;
			if ($max === 0 || $max > $ipp) {
				$paged[] = $key;
			} else {
				pg_assert_same($ipp, $max, $page_key . ' ' . $key . ': a list that does not page shows all it holds');
			}
		}
		pg_assert_true(count($paged) <= 1, $page_key . ' pages one list at most: ' . implode(', ', $paged));
	}
	foreach (array('forum_topics' => 20, 'board_topics' => 20, 'tag_topics' => 20, 'member_topics' => 20, 'unanswered_topics' => 20,
		'docs_all' => 12, 'section_guides' => 20, 'my_topics_started' => 20, 'my_docs_list' => 20, 'staff_topics_list' => 20,
		'staff_docs_all' => 20, 'staff_reports_all' => 20, 'blog_list' => 10) as $key => $ipp) {
		pg_assert_same(0, $tpl['widgets'][$key]['config']['max_results'], $key . ' pages through');
		pg_assert_same($ipp, $tpl['widgets'][$key]['config']['items_per_page'], $key . ' per page');
	}
}

// -- 9. the front page, the forum and the feeds ------------------------------

// A page's feed is its first list: the count of every live topic on the
// front page and the forum, a board's count on the board page, every
// published guide on the docs page. Then the front page's bands.
function test_forum_home_and_feeds()
{
	$tpl = _test_forum_tpl();
	$pages = _test_forum_pages();
	$w = $tpl['widgets'];
	$first = function ($page_key) use ($tpl, $pages) {
		foreach (_test_forum_placed(_test_forum_resolve($pages[$page_key]['tree'])) as $key) {
			if (isset($tpl['widgets'][$key]['config']['regionType']) && $tpl['widgets'][$key]['config']['regionType'] === 'form_list_view') {
				return $key;
			}
		}
		return '';
	};
	pg_assert_same('home_count_topics', $first('home'), 'the front page\'s feed is every live topic');
	pg_assert_same('forum_count', $first('forum'), 'the forum\'s feed is every live topic');
	pg_assert_same('board_head', $first('board'), 'a board\'s feed is the board\'s topics');
	pg_assert_same('docs_count', $first('docs'), 'the docs\' feed is every published guide');
	foreach (array('home_count_topics', 'forum_count') as $key) {
		pg_assert_same(array(_test_forum_topic_live()), $w[$key]['config']['filters'], $key . ' counts every live topic');
	}
	pg_assert_same(array(_test_forum_doc_live()), $w['docs_count']['config']['filters'], 'docs_count counts every published guide');
	pg_assert_contains('"{{page:board}}?rss=true"', json_encode($tpl['shared']['footer']['tree'], JSON_UNESCAPED_SLASHES), 'the footer links the topics\' feed');

	// The numbers strip, the announcements, the latest activity, the
	// unanswered topics, the week's most viewed and the featured guides.
	$home = _test_forum_resolve($pages['home']['tree']);
	$placed = _test_forum_placed($home);
	foreach (array('home_count_topics', 'home_count_solved', 'home_count_guides', 'home_announcements', 'home_latest', 'home_unanswered', 'home_popular', 'home_guides') as $key) {
		pg_assert_true(in_array($key, $placed, true), 'home places ' . $key);
		pg_assert_same('home', $w[$key]['page'], $key . ' is on home');
	}
	pg_assert_true(_test_forum_has_row($w['home_count_solved']['config'], array('field' => 'status', 'operator' => 'is equal to', 'value' => lang('Solved'), 'dynamic_value' => '')), 'the solved count');
	pg_assert_true(_test_forum_has_row($w['home_announcements']['config'], array('field' => 'announcement', 'operator' => 'is equal to', 'value' => lang('Yes'), 'dynamic_value' => '')), 'the announcements');
	pg_assert_true(_test_forum_has_row($w['home_guides']['config'], array('field' => 'featured', 'operator' => 'is equal to', 'value' => lang('Yes'), 'dynamic_value' => '')), 'the featured guides');
	foreach (array('home_announcements' => 3, 'home_latest' => 10, 'home_unanswered' => 5, 'home_popular' => 5, 'home_guides' => 3) as $key => $n) {
		pg_assert_same($n, $w[$key]['config']['max_results'], $key . ' max results');
	}
	pg_assert_same('newest_activity_date_and_time', $w['home_latest']['config']['order_by_field'], 'the latest activity first');
	$popular = $w['home_popular']['config'];
	pg_assert_same(array('recent_views', 7, '{{tab:topic}}'), array($popular['order_by_field'], $popular['order_recent_days'], $popular['detail_page_id']), 'the week\'s most viewed, counted on the topic page');
	pg_assert_true(_test_forum_has_row($popular, array('field' => 'number_of_views', 'operator' => 'is greater than', 'value' => '0', 'dynamic_value' => '')), 'a topic nobody opened is not popular');
	pg_assert_true(in_array('recent_views', pg_sw_form_order_counters(), true), 'recent_views is a counter order');

	// The bands of a list that may be empty leave the page with it.
	foreach (array('home_announcements', 'home_guides') as $key) {
		$band = null;
		foreach (_test_forum_nodes_in_context($home) as $item) {
			if (isset($item[0]['type']) && $item[0]['type'] === 'widget' && $item[0]['props']['_widget'] === $key) {
				$band = $item[1];
			}
		}
		pg_assert_true(is_array($band) && in_array('pf-vanish', $band, true), $key . ' sits in a band that leaves while it is empty');
	}
	pg_assert_contains('.pf-vanish:has(.pg-sw-empty){display:none}', _test_forum_own_css(), 'an empty band leaves');

	// The hero's search goes to the search page; Start a topic to its form.
	$form = null;
	foreach (_test_forum_nodes($home) as $n) {
		if (_test_forum_tag($n) === 'form' && (_test_forum_attrs($n)['action'] ?? '') === '{{page:search}}') {
			$form = $n;
			break;
		}
	}
	pg_assert_true(is_array($form), 'the hero searches the site');
	pg_assert_same(array('{{page:search}}', 'get', 'search'), array(_test_forum_attrs($form)['action'], _test_forum_attrs($form)['method'], _test_forum_attrs($form)['role']), 'the search form');
	pg_assert_true(is_array(_test_forum_control($form, 'query')), 'the search asks ?query=');
	pg_assert_contains('"href":"{{page:new_topic}}"', json_encode($pages['home']['tree'], JSON_UNESCAPED_SLASHES), 'the hero starts a topic');

	// The forum: pinned first, then every other live topic with a search.
	pg_assert_true(_test_forum_has_row($w['forum_pinned']['config'], array('field' => 'pinned', 'operator' => 'is equal to', 'value' => lang('Yes'), 'dynamic_value' => '')), 'the pinned topics');
	pg_assert_true(_test_forum_has_row($w['forum_topics']['config'], array('field' => 'pinned', 'operator' => 'is not equal to', 'value' => lang('Yes'), 'dynamic_value' => '')), 'every other topic');
	pg_assert_same(array('title', 'body', 'tags', 'board'), $w['forum_topics']['config']['search_fields'], 'the forum searches the title, the text, the tags and the board');
	pg_assert_same('newest_activity_date_and_time', $w['forum_topics']['config']['order_by_field'], 'the forum by newest activity');
	$lists = array();
	foreach (_test_forum_placed(_test_forum_resolve($pages['forum']['tree'])) as $key) {
		if ($w[$key]['config']['regionType'] === 'form_list_view') {
			$lists[] = $key;
		}
	}
	pg_assert_same(array('forum_count', 'forum_pinned', 'forum_topics'), $lists, 'the forum\'s lists, in order');

	// A pinned topic is marked: its rows sit on the tint under a pin.
	foreach (array('forum_pinned', 'board_pinned') as $key) {
		$json = json_encode($w[$key]['tree']);
		pg_assert_contains('pf-pinned pf-tint', $json, $key . ' rows sit on the tint');
		pg_assert_contains('bi-pin-angle-fill', $json, $key . ' shows the pin');
		pg_assert_true(_test_forum_has_row($w[$key]['config'], array('field' => 'pinned', 'operator' => 'is equal to', 'value' => lang('Yes'), 'dynamic_value' => '')), $key . ' lists the pinned topics');
	}
}

// -- 10. ids -------------------------------------------------------------------

// An id goes in props.id: the renderer drops one written as an attribute.
function test_forum_no_ids_in_attrs()
{
	$found = array();
	foreach (_test_forum_all_nodes() as $n) {
		if (isset(_test_forum_attrs($n)['id'])) {
			$found[] = _test_forum_attrs($n)['id'];
		}
	}
	pg_assert_same(array(), $found, 'no id in _attrs');
}

// -- 11. the archives ----------------------------------------------------------

// A board, a member, a tag and a section are read from the address; the
// name prints only in its own flagged block and the page's h1 stays static.
function test_forum_archives()
{
	$tpl = _test_forum_tpl();
	$pages = _test_forum_pages();
	$want = array(
		'board_head' => array('board', 'board', 'is equal to', 'board'),
		'board_pinned' => array('board', 'board', 'is equal to', 'board'),
		'board_topics' => array('board', 'board', 'is equal to', 'board'),
		'member_topics' => array('submitter_name', 'member', 'is equal to', 'member'),
		'tag_topics' => array('tags', 'tag', 'contains', 'tag'),
		'section_guides' => array('section', 'section', 'is equal to', 'docs_section'),
		'staff_topics_list' => array('status', 'status', 'is equal to', 'staff_topics'),
	);
	foreach ($want as $key => $x) {
		$w = $tpl['widgets'][$key];
		pg_assert_same($x[3], $w['page'], $key . ' page');
		$row = null;
		foreach ($w['config']['filters'] as $f) {
			if ($row === null && isset($f['dynamic_value']) && $f['dynamic_value'] === 'url parameter') {
				$row = $f;
			}
		}
		pg_assert_true(is_array($row), $key . ' reads the address');
		pg_assert_same(array($x[0], $x[2], $x[1]), array($row['field'], $row['operator'], $row['dynamic_value_attribute']), $key . ' field, operator and parameter');
		pg_assert_same($x[1], pg_sw_url_param_name($x[1]), $key . ' parameter name is accepted as it is');
	}
	$ids = array_filter($tpl['widgets']['member_topics']['config']['filters'], function ($f) { return $f['field'] === 'submitter_user_id'; });
	pg_assert_same(array('member_id'), array_column($ids, 'dynamic_value_attribute'), 'two members of one name have a page each');
	pg_assert_same(lang('Board: {value}'), $tpl['widgets']['board_head']['config']['filter_title'], 'a board\'s page title');
	pg_assert_same(lang('Topics started by {value}'), $tpl['widgets']['member_topics']['config']['filter_title'], 'a member\'s page title');
	pg_assert_same(lang('Docs: {value}'), $tpl['widgets']['section_guides']['config']['filter_title'], 'a section\'s page title');
	pg_assert_false(isset($tpl['widgets']['tag_topics']['config']['filter_title']), 'a tag is never a title ("contains" prints no value)');

	// The name heads its list only while the address names it: one flagged
	// block holds __filter_value, and the empty states are flagged too.
	foreach (array('board_head' => array('has_filter_value', 'has_records', 'no_records'), 'member_topics' => array('has_filter_value', 'no_records', 'no_filter_value'),
		'section_guides' => array('has_filter_value', 'no_records')) as $key => $flags) {
		$found = array();
		$name_in = '';
		foreach (_test_forum_nodes_in_context($tpl['widgets'][$key]['tree']) as $item) {
			if (_test_forum_flag($item[0]) !== '') {
				$found[] = _test_forum_flag($item[0]);
			}
			if (isset($item[0]['props']['_bindings']['text']) && $item[0]['props']['_bindings']['text'] === '__filter_value') {
				$name_in = implode(',', $item[2]);
				pg_assert_same('h2', _test_forum_tag($item[0]), $key . ' names the value in an h2');
			}
		}
		sort($found);
		sort($flags);
		pg_assert_same($flags, $found, $key . ' flagged blocks');
		pg_assert_same('has_filter_value', $name_in, $key . ' prints the value only while the address names it');
		pg_assert_false(isset($tpl['widgets'][$key]['config']['empty_message']), $key . ' has no empty sentence: its flagged block says it');
	}

	// The archive pages' h1 is static.
	foreach (array('board', 'member', 'tag', 'docs_section') as $page_key) {
		$h1 = 0;
		foreach (_test_forum_nodes_in_context(_test_forum_resolve($pages[$page_key]['tree'])) as $item) {
			if (_test_forum_tag($item[0]) === 'h1') {
				$h1++;
				pg_assert_same(array(), $item[2], $page_key . ' h1 is not flagged');
				pg_assert_false(isset($item[0]['props']['_bindings']), $page_key . ' h1 is static');
			}
		}
		pg_assert_same(1, $h1, 'one h1 on ' . $page_key);
	}

	// Every address of the tag page lists topics the other lists list.
	foreach (array('search' => false, 'sitemap' => false, 'noindex' => true) as $setting => $value) {
		pg_assert_same($value, $pages['tag'][$setting], 'tag ' . $setting);
	}
	pg_assert_same(false, $pages['member']['sitemap'], 'member pages come from the lists, not the sitemap');
	pg_assert_contains(json_encode(lang('The name on a topic comes from the profile of the member who started it.')), json_encode($pages['member']['tree']), 'the member page says where names come from');
	// A member's reply is signed with the profile's name when it is written
	// (pg_comment_member_name()), so the FAQ names replies beside topics.
	pg_assert_contains(json_encode(lang('The name on your topics and replies comes from your profile. Open My Account, choose My Profile and change your first and last name: every topic you started shows the new name, and your next replies are signed with it.')), json_encode($pages['faq']['tree']), 'the FAQ says replies carry the profile name');

	// A section's guides in reading order.
	$cfg = $tpl['widgets']['section_guides']['config'];
	pg_assert_same(array('doc_order', 'ASC', 'title', 'ASC'), array($cfg['order_by_field'], $cfg['order_by_direction'], $cfg['order_by_2_field'], $cfg['order_by_2_direction']), 'a section by its order, then by title');
}

// A link that carries a record's value to another page names a page of the
// template, a parameter the page reads and a value the record has, and sits
// where a record is drawn.
function test_forum_record_value_links()
{
	$tpl = _test_forum_tpl();
	$pages = _test_forum_pages();
	$standard = pg_sw_standard_fields();
	$reads = array('board' => array('board', 'board'), 'member' => array('member', 'member'), 'docs_section' => array('section', 'section'), 'report' => array('post', 'post'));
	$found = array();
	foreach ($tpl['widgets'] as $key => $w) {
		if (!is_array($w['tree'])) {
			continue;
		}
		$form = _test_forum_form_of($w['config']);
		foreach (_test_forum_nodes($w['tree']) as $n) {
			if (!isset($n['props']['_bindings']['href']) || $n['props']['_bindings']['href'] !== '__page_link') {
				continue;
			}
			pg_assert_true($form !== '', $key . ': a value link sits in a list or a record view');
			$spec = isset($n['props']['_bindParams']['href']) ? $n['props']['_bindParams']['href'] : array();
			pg_assert_same(1, preg_match('/^\{\{tab:([a-z0-9_]+)\}\}$/', isset($spec['page_id']) ? $spec['page_id'] : '', $m), $key . ': a value link names a template page');
			$target = $m[1];
			pg_assert_true(isset($pages[$target], $reads[$target]), $key . ': a value link opens a page that reads it: ' . $target);
			pg_assert_true(count($spec['params']) >= 1 && count($spec['params']) <= pg_sw_page_link_max(), $key . ': a value link sends a parameter');
			$controls = _test_forum_controls($form);
			foreach ($spec['params'] as $param) {
				// A name two members share is told apart by the account.
				if ($target === 'member' && $param['name'] === 'member_id') {
					pg_assert_same('submitter_user_id', $param['token'], $key . ': the account goes with the name');
					continue;
				}
				pg_assert_same($reads[$target][0], $param['name'], $key . ': ' . $target . ' reads ?' . $reads[$target][0] . '=');
				pg_assert_same($param['name'], pg_sw_url_param_name($param['name']), $key . ' parameter name accepted');
				pg_assert_true(isset($controls[$param['token']]) || isset($standard[$param['token']]), $key . ': the value is the record\'s: ' . $param['token']);
			}
			if ($target === 'member') pg_assert_same(array('member', 'member_id'), array_column($spec['params'], 'name'), $key . ': the name and the account');
			$found[$target] = true;
		}
	}
	ksort($found);
	pg_assert_same(array('board' => true, 'docs_section' => true, 'member' => true, 'report' => true), $found, 'value links to a board, a member, a section and the report form');
	// The report form takes the address it is opened with as its Post.
	pg_assert_same('post', _test_forum_controls('report_form')['post']['url_param'], 'the post field reads ?post=');
	// A member's name links to their topics in every topic row.
	foreach (array('home_latest', 'forum_topics', 'board_topics', 'tag_topics', 'unanswered_topics', 'topic_view') as $key) {
		pg_assert_contains('"page_id":"{{tab:member}}"', json_encode($tpl['widgets'][$key]['tree']), $key . ' links the member\'s topics');
		pg_assert_contains('"page_id":"{{tab:board}}"', json_encode($tpl['widgets'][$key]['tree']), $key . ' links the board');
	}
}

// -- 12. unanswered --------------------------------------------------------

// No reply yet is "number of comments is less than 1": a topic nobody has
// opened has no counter row, and "is equal to 0" would miss it.
function test_forum_unanswered_lists()
{
	$tpl = _test_forum_tpl();
	$users = array();
	foreach ($tpl['widgets'] as $key => $w) {
		foreach (isset($w['config']['filters']) ? $w['config']['filters'] : array() as $f) {
			if ($f['field'] !== 'number_of_comments') {
				continue;
			}
			pg_assert_same(array('is less than', '1'), array($f['operator'], $f['value']), $key . ': no reply is "less than 1"');
			pg_assert_false($f['operator'] === 'is equal to', $key . ' never "is equal to 0"');
			$users[] = $key;
		}
	}
	sort($users);
	pg_assert_same(array('home_unanswered', 'staff_count_unanswered', 'staff_unanswered', 'unanswered_topics'), $users, 'the unanswered lists');
	$cfg = $tpl['widgets']['unanswered_topics']['config'];
	pg_assert_same(array('submitted_date_and_time', 'ASC'), array($cfg['order_by_field'], $cfg['order_by_direction']), 'the oldest unanswered first');
	pg_assert_same('unanswered', $tpl['widgets']['unanswered_topics']['page'], 'the unanswered page');
}

// -- 13. e-mail pages ----------------------------------------------------------

function test_forum_email_pages()
{
	$tpl = _test_forum_tpl();
	$pages = _test_forum_pages();
	$keys = array_keys(pg_design_template_email_pages($tpl));
	sort($keys);
	$want = array('email_account_welcome', 'email_comment', 'email_doc_message', 'email_doc_new', 'email_doc_received', 'email_message_received', 'email_new_message',
		'email_newsletter_welcome', 'email_password_reset', 'email_reply', 'email_report_new', 'email_report_received', 'email_topic_new');
	pg_assert_same($want, $keys, 'the thirteen e-mail pages');
	foreach ($want as $key) {
		pg_assert_same('private', $pages[$key]['folder'], $key . ' folder');
		pg_assert_same(false, $pages[$key]['search'], $key . ' search');
		pg_assert_same(false, $pages[$key]['sitemap'], $key . ' sitemap');
		pg_assert_same(true, $pages[$key]['noindex'], $key . ' noindex');
	}

	$wired = 0;
	foreach ($tpl['widgets'] as $w) {
		$cfg = $w['config'];
		if ($cfg['regionType'] === 'registration') {
			pg_assert_same('{{tab:email_account_welcome}}', $cfg['welcome_email_page_id'], 'welcome page');
			pg_assert_true(trim($cfg['welcome_email_subject']) !== '', 'welcome subject');
			$wired++;
		} elseif ($cfg['regionType'] === 'forgot_password') {
			pg_assert_same('{{tab:email_password_reset}}', $cfg['reset_email_page_id'], 'reset page');
			pg_assert_true(trim($cfg['reset_email_subject']) !== '', 'reset subject');
			$wired++;
		}
	}
	pg_assert_same(2, $wired, 'registration and forgot password are wired');

	// The mail record views open only for the sender or a moderator, and
	// filter nothing (the server names the record).
	$mails = 0;
	foreach ($tpl['widgets'] as $key => $w) {
		if (strpos($w['page'], 'email_') === 0 && in_array($w['config']['regionType'], array('form_item_view', 'form_list_view'), true)) {
			$mails++;
			pg_assert_same('submitter_only', $w['config']['access_control'], $key . ' access');
			pg_assert_true(empty($w['config']['filters']), $key . ' filters');
		}
	}
	pg_assert_same(7, $mails, 'seven form e-mails');

	// Who gets which e-mail.
	$form = function ($key, $setting) use ($pages) {
		return isset($pages[$key]['form'][$setting]) ? $pages[$key]['form'][$setting] : null;
	};
	pg_assert_same('{{site_email}}', $form('new_topic', 'notify_email'), 'a new topic goes to the moderators');
	pg_assert_same('{{tab:email_topic_new}}', $form('new_topic', 'notify_page_id'), 'the new topic e-mail');
	pg_assert_same(null, $form('new_topic', 'confirm_page_id'), 'a topic\'s author gets no copy: it is live at once');
	pg_assert_same('{{tab:topic}}', $form('new_topic', 'confirmation_page_id'), 'a new topic opens on its own page');
	pg_assert_same('{{tab:email_doc_new}}', $form('doc_new', 'notify_page_id'), 'a new guide goes to the moderators');
	pg_assert_same('{{tab:email_doc_received}}', $form('doc_new', 'confirm_page_id'), 'its author gets a copy');
	pg_assert_same('{{tab:doc_submission}}', $form('doc_new', 'confirmation_page_id'), 'a guide\'s author lands on the desk');
	pg_assert_same('{{tab:email_report_new}}', $form('report', 'notify_page_id'), 'a report goes to the moderators');
	pg_assert_same('{{tab:email_report_received}}', $form('report', 'confirm_page_id'), 'the member who reported gets a copy');
	pg_assert_same('{{tab:email_new_message}}', $form('contact', 'notify_page_id'), 'a message goes to the moderators');
	pg_assert_same('{{tab:email_message_received}}', $form('contact', 'confirm_page_id'), 'its sender gets a copy');
	pg_assert_same('{{tab:conversation}}', $form('contact', 'confirmation_page_id'), 'a message opens its conversation');
	foreach (array('new_topic', 'doc_new', 'report', 'contact') as $key) {
		pg_assert_same('{{site_email}}', $form($key, 'notify_email'), $key . ' notifies the site address');
	}
}

// The newsletter: its page owns the form, whose addresses join the group
// the template makes; the device's notifications are asked for under it,
// and Publish switches on what the two need.
function test_forum_newsletter_and_push()
{
	$tpl = _test_forum_tpl();
	$pages = _test_forum_pages();
	$page = isset($pages['newsletter']) ? $pages['newsletter'] : array('form' => array(), 'tree' => array(), 'folder' => '');
	pg_assert_same('public', $page['folder'], 'the newsletter page is public');
	pg_assert_same('{{contact_group:newsletter}}', isset($page['form']['contact_group_id']) ? $page['form']['contact_group_id'] : null, 'its form fills the group');
	pg_assert_same('{{tab:email_newsletter_welcome}}', isset($page['form']['confirm_page_id']) ? $page['form']['confirm_page_id'] : null, 'a new subscriber is welcomed');
	pg_assert_same(true, isset($tpl['contact_groups']['newsletter']['subscription']) ? $tpl['contact_groups']['newsletter']['subscription'] : null, 'a group people leave by themselves');

	$tree = json_encode($page['tree'], JSON_UNESCAPED_UNICODE);
	foreach (array('data-pg-push', 'data-pg-push-ask', 'data-pg-push-on', 'data-pg-push-done', 'data-pg-push-stop', 'data-pg-push-blocked', 'data-pg-push-failed') as $mark) {
		pg_assert_same(1, substr_count($tree, '"name":"' . $mark . '"'), $mark . ' once');
	}
	pg_assert_true(strpos($tree, '"newsletter_form"') < strpos($tree, '"data-pg-push"'), 'after the form');
	pg_assert_contains('"id":"notifications"', $tree, 'the footer\'s anchor');
	$footer = json_encode($tpl['shared']['footer']['tree'], JSON_UNESCAPED_SLASHES);
	pg_assert_contains('"{{page:newsletter}}"', $footer, 'the footer leads to the newsletter');
	pg_assert_contains('"{{page:newsletter}}#notifications"', $footer, 'and to the notifications');

	pg_assert_same(array('forms', 'site_push'), isset($tpl['features']) ? $tpl['features'] : null, 'what Publish switches on');
}

// -- 14. private fields -------------------------------------------------------

// The moderators' own fields and the user name of an account never show on
// a page a visitor or a member opens, nor in an e-mail a member gets.
function test_forum_private_fields_stay_private()
{
	$tpl = _test_forum_tpl();
	$pages = _test_forum_pages();
	$office = array('submitter', 'last_modifier', 'staff_note', 'pinned', 'announcement', 'featured', 'doc_order');
	$trees = array();
	foreach (_test_forum_open_trees() as $key => $tree) {
		// A report's words are the moderators' alone on an open page.
		$trees[$key] = array($tree, array_merge($office, array('post', 'details')));
	}
	// An e-mail a member gets may repeat what they sent, nothing more.
	foreach (array('email_report_received', 'email_doc_received', 'email_message_received', 'email_reply', 'email_comment', 'email_doc_message') as $key) {
		$trees[$key] = array(_test_forum_resolve($pages[$key]['tree']), $office);
	}
	$checked = 0;
	foreach ($trees as $page_key => $pair) {
		list($tree, $private) = $pair;
		foreach (_test_forum_nodes($tree) as $n) {
			$bindings = isset($n['props']['_bindings']) && is_array($n['props']['_bindings']) ? $n['props']['_bindings'] : array();
			foreach (array('text', 'html', 'src', 'href', 'value') as $attr) {
				if (isset($bindings[$attr])) {
					$checked++;
					pg_assert_false(in_array($bindings[$attr], $private, true), $page_key . ' binds ' . $bindings[$attr]);
				}
			}
			foreach (isset($n['props']['_bindParams']) && is_array($n['props']['_bindParams']) ? $n['props']['_bindParams'] : array() as $spec) {
				foreach (isset($spec['params']) ? $spec['params'] : array() as $param) {
					pg_assert_false(in_array($param['token'], $private, true), $page_key . ' sends ' . $param['token'] . ' in an address');
				}
			}
			$props = isset($n['props']) && is_array($n['props']) ? $n['props'] : array();
			unset($props['_bindings']);
			$static = json_encode($props);
			foreach ($private as $field) {
				pg_assert_false(strpos($static, '^^' . $field . '^^') !== false, $page_key . ' prints ^^' . $field . '^^');
			}
		}
	}
	pg_assert_true($checked > 300, 'open bindings were checked');

	// The moderators read them where they work.
	pg_assert_contains('"staff_note"', json_encode($tpl['widgets']['staff_report_view']['tree']), 'the report shows the staff note');
	pg_assert_contains('"submitter"', json_encode($tpl['widgets']['email_topic_staff']['tree']), 'the moderators\' e-mail names the account');
	pg_assert_true(in_array('staff_note', $tpl['widgets']['staff_topics_list']['config']['search_fields'], true), 'every topic searches the staff note');
}

// -- 15. comments -------------------------------------------------------------

// Replies, feedback, a post's comments, messages and notes are comments of
// their record pages:
// each label a singular noun (the platform puts it in plural and into
// sentences), signed in, placed right under the page's record and headed by
// the record view while it shows a record. Every page draws them with the
// Comments widget, the fixed comments block is gone from all of them. Every
// page keeps its own comment settings.
function test_forum_comments()
{
	$tpl = _test_forum_tpl();
	$pages = _test_forum_pages();
	$want = array(
		'topic' => array(lang('reply'), 'topic_view', lang('Replies'), 'topic_replies'),
		'doc' => array(lang('Feedback'), 'doc_view', lang('Feedback'), 'doc_feedback'),
		'doc_submission' => array(lang('Message'), 'doc_submission_view', lang('Messages with the moderators'), 'doc_messages'),
		'conversation' => array(lang('reply'), 'conversation', lang('Replies'), 'conversation_replies'),
		'staff_report' => array(lang('Note'), 'staff_report_view', lang('Notes'), 'report_notes'),
		'blog_post' => array(lang('Comment'), 'blog_post', lang('Comments'), 'post_comments'),
	);
	$tr = _test_forum_tr();
	$found = array();
	foreach ($pages as $key => $p) {
		if (!isset($p['comments'])) {
			continue;
		}
		$found[] = $key;
		$c = $p['comments'];
		pg_assert_true(isset($want[$key]), $key . ' takes comments');
		if (!isset($want[$key])) {
			continue;
		}
		pg_assert_same($want[$key][0], $c['label'], $key . ' comment label');
		pg_assert_true(isset($tr[$c['label']]), $key . ' label has a Turkish value');
		pg_assert_same(true, $c['login'], $key . ' comments need sign-in');
		pg_assert_same(true, $c['allow_new'], $key . ' takes new comments');
		pg_assert_same(true, $c['show_date'], $key . ' dates them');
		// The keys the editor's export writes: no attachments, and the name
		// comes from the profile (no choice of name).
		pg_assert_true(array_key_exists('attachments', $c) && $c['attachments'] === false, $key . ' takes no attachments');
		pg_assert_true(array_key_exists('select_name', $c) && $c['select_name'] === false, $key . ' lets nobody choose a name');
		$settings = pg_design_template_page_comments($c, array());
		pg_assert_same(array(0, 0), array($settings['pg_comments_attachments'], $settings['pg_comments_select_name']), $key . ': both off in the page settings');

		// What the page places, in order: widgets, comments blocks.
		$order = array();
		$blocks = 0;
		foreach (_test_forum_nodes($p['tree']) as $n) {
			if (isset($n['type'], $n['props']['templateWidget']) && $n['type'] === 'shared_ref') {
				$order[] = $n['props']['templateWidget'];
			}
			if (isset($n['type'], $n['props']['regionType']) && $n['type'] === 'region' && $n['props']['regionType'] === 'comments_block') {
				$order[] = '#comments';
			}
		}
		foreach (_test_forum_nodes(_test_forum_resolve($p['tree'])) as $n) {
			$blocks += (isset($n['props']['regionType']) && $n['props']['regionType'] === 'comments_block') ? 1 : 0;
		}
		$threads = array();
		foreach ($order as $placed) {
			if ($placed !== '#comments' && isset($tpl['widgets'][$placed]['config']['regionType']) && $tpl['widgets'][$placed]['config']['regionType'] === 'comments') {
				$threads[] = $placed;
			}
		}
		if ($want[$key][3] !== '') {
			// The Comments widget, right under the record, and no block.
			pg_assert_same(0, $blocks, $key . ': no comments block anywhere');
			pg_assert_same(array($want[$key][3]), $threads, $key . ': one Comments widget');
			$at = array_search($want[$key][3], $order, true);
			pg_assert_same($want[$key][1], ($at !== false && $at > 0) ? $order[$at - 1] : null, $key . ': the widget comes right under the record');
			if (isset($tpl['widgets'][$want[$key][3]])) {
				pg_assert_same('comments', pg_sw_widget_kind($tpl['widgets'][$want[$key][3]]['config']), $key . ': a thread, not a list');
			}
			// The words over the form and in place of it while closed.
			foreach (array('message' => 'pg_comments_message', 'closed_message' => 'pg_comments_closed_message') as $word => $setting) {
				$text = isset($c[$word]) ? (string) $c[$word] : '';
				pg_assert_true($text !== '' && mb_strlen($text, 'UTF-8') <= 255, $key . ' ' . $word . ' is set and fits its column');
				pg_assert_true(isset($tr[$text]) && $tr[$text] !== '', $key . ' ' . $word . ' has a Turkish value');
				pg_assert_same($text, $settings[$setting], $key . ' ' . $word . ' reaches the page settings');
			}
		} else {
			// The comments block, right under the record.
			$at = array_search('#comments', $order, true);
			pg_assert_true($at !== false, $key . ' places a comments block');
			pg_assert_same($want[$key][1], ($at !== false && $at > 0) ? $order[$at - 1] : null, $key . ': the comments come right under the record');
			pg_assert_same(1, count(array_keys($order, '#comments', true)), $key . ': one comments block');
			pg_assert_same(1, $blocks, $key . ': and no other');
			pg_assert_same(array(), $threads, $key . ': no Comments widget');
		}

		// The heading over them leaves with a missing record.
		$headed = false;
		foreach (_test_forum_nodes_in_context($tpl['widgets'][$want[$key][1]]['tree']) as $item) {
			if (_test_forum_tag($item[0]) === 'h2' && isset($item[0]['props']['text']) && $item[0]['props']['text'] === $want[$key][2]) {
				$headed = in_array('record_found', $item[2], true);
			}
		}
		pg_assert_true($headed, $key . ' has the h2 ' . $want[$key][2] . ' with the record');
	}
	sort($found);
	pg_assert_same(array('blog_post', 'conversation', 'doc', 'doc_submission', 'staff_report', 'topic'), $found, 'six pages take comments');

	// Replies: published at once, mailed to the topic's followers; the
	// moderators follow them on their dashboard, not by e-mail.
	$c = $pages['topic']['comments'];
	pg_assert_same(true, $c['auto_publish'], 'replies are published at once');
	pg_assert_same('{{tab:email_comment}}', $c['email_page'], 'replies mail the followers');
	pg_assert_same('{{tab:email_reply}}', $pages['conversation']['comments']['email_page'], 'a conversation mails the answer');
	pg_assert_true(trim($c['email_subject']) !== '', 'the reply e-mail has a subject');
	pg_assert_false(isset($c['notify_email']), 'replies do not mail the moderators');
	pg_assert_true(empty($c['rating']), 'replies take no rating');
	pg_assert_same(lang('Your reply is signed with the name in your profile and appears at once.'), isset($c['message']) ? $c['message'] : null, 'the line over the reply form');
	pg_assert_same(lang('This topic takes no new replies.'), isset($c['closed_message']) ? $c['closed_message'] : null, 'a closed topic says so');
	// Feedback: a rating, held for the moderators, who hear of it.
	$c = $pages['doc']['comments'];
	pg_assert_same(array(true, false, '{{site_email}}', '{{tab:email_comment}}'), array($c['rating'], $c['auto_publish'], $c['notify_email'], $c['email_page']), 'feedback is rated and held');
	pg_assert_same(lang('Your feedback is signed with the name in your profile. A moderator reads it before it appears.'), isset($c['message']) ? $c['message'] : null, 'the line over the feedback form');
	pg_assert_same(lang('This guide takes no new feedback.'), isset($c['closed_message']) ? $c['closed_message'] : null, 'a closed guide says so');
	// The desk: messages mailed to the author and the moderators.
	$c = $pages['doc_submission']['comments'];
	pg_assert_same(array(true, '{{site_email}}', '{{tab:email_doc_message}}'), array($c['auto_publish'], $c['notify_email'], $c['email_page']), 'the desk\'s messages');
	// A report's notes are the moderators' own: never mailed.
	$c = $pages['staff_report']['comments'];
	pg_assert_same(true, $c['auto_publish'], 'notes are published at once');
	pg_assert_false(isset($c['email_page']) || isset($c['notify_email']), 'notes are never mailed');
	// A post's comments: published at once, mailed to the post's followers
	// and to the moderators, who see no list of them elsewhere.
	$c = $pages['blog_post']['comments'];
	pg_assert_same(array(true, '{{tab:email_comment}}', '{{site_email}}'), array($c['auto_publish'], $c['email_page'], $c['notify_email']), 'a post\'s comments');
	pg_assert_same(pg_comment_mail_subject(lang('There is a new comment on a post you follow'), 'title'), $c['email_subject'], 'the comment e-mail\'s subject');
	pg_assert_true(empty($c['rating']), 'comments take no rating');
	pg_assert_same(lang('Your comment is signed with the name in your profile and appears at once.'), isset($c['message']) ? $c['message'] : null, 'the line over the comment form');
	pg_assert_same(lang('This post takes no new comments.'), isset($c['closed_message']) ? $c['closed_message'] : null, 'a closed post says so');
}

// The topic page shows the topic, its replies and, beside them, what is
// known about it: two record views of the same topic under the same rule,
// the first giving the page its title, with the replies between them.
function test_forum_topic_page()
{
	$tpl = _test_forum_tpl();
	$pages = _test_forum_pages();
	$order = array();
	foreach (_test_forum_nodes($pages['topic']['tree']) as $n) {
		if (isset($n['type'], $n['props']['templateWidget']) && $n['type'] === 'shared_ref' && isset($tpl['widgets'][$n['props']['templateWidget']])
			&& in_array($tpl['widgets'][$n['props']['templateWidget']]['config']['regionType'], array('form_item_view', 'comments'), true)) {
			$order[] = $n['props']['templateWidget'];
		}
		if (isset($n['props']['regionType']) && $n['props']['regionType'] === 'comments_block') {
			$order[] = '#comments';
		}
	}
	pg_assert_same(array('topic_view', 'topic_replies', 'topic_aside'), $order, 'the topic, its replies, then the column about it');
	pg_assert_false(isset($tpl['widgets']['topic_aside']['config']['title_field']), 'only the first view names the page');
	// The replies sit in the main column's own box, left out of a print.
	$box = null;
	foreach (_test_forum_nodes_in_context($pages['topic']['tree']) as $item) {
		if (isset($item[0]['props']['templateWidget']) && $item[0]['props']['templateWidget'] === 'topic_replies') {
			$box = $item[1];
		}
	}
	pg_assert_true(is_array($box) && in_array('pf-replies', $box, true) && in_array('d-print-none', $box, true), 'the replies sit in .pf-replies, out of a print');

	// The column: the facts, a way to the board, Report a post with the
	// topic's address, and the guidelines; with no topic, ways to find one.
	$aside = $tpl['widgets']['topic_aside']['tree'];
	$json = json_encode($aside);
	foreach (array('"board"', '"status"', '"submitted_date_and_time"', '"newest_activity_date_and_time"', '"newest_comment_name"', '"number_of_comments"', '"number_of_views"') as $token) {
		pg_assert_contains($token, $json, 'the column binds ' . $token);
	}
	pg_assert_contains('"page_id":"{{tab:report}}","params":[{"name":"post","token":"form_item_view"}]', $json, 'Report a post opens with the topic\'s address');
	pg_assert_contains('"{{page:guidelines}}"', $json, 'the column links the guidelines');
	$flags = array();
	foreach (_test_forum_nodes($aside) as $n) {
		if (_test_forum_flag($n) !== '') {
			$flags[] = _test_forum_flag($n);
		}
	}
	pg_assert_same(array('record_not_found', 'record_found'), $flags, 'the column with a topic, and without one');

	// The topic: badges, the moderators' button, the author, the text, the
	// attachment and the tags.
	$json = json_encode($tpl['widgets']['topic_view']['tree']);
	foreach (array('"kind"', '"status"', '"title"', '"submitter_name"', '"body"', '"attachment"', '"tags"', '"__edit_url"', '"can_edit"') as $token) {
		pg_assert_contains($token, $json, 'the topic binds ' . $token);
	}
}

// The threads of the topic and guide pages: Comments widgets of their own,
// in the template's layout, with the options a forum needs (replies under
// the post they answer, the best answer first, pages of permalinks), the
// add-comment form, the watch box and the moderators' controls, each control
// bound where the renderer wires it.
function test_forum_reply_widgets()
{
	$tpl = _test_forum_tpl();
	foreach (_test_forum_threads() as $key => $thread) {
		pg_assert_true(isset($tpl['widgets'][$key]), $key . ' exists');
		if (!isset($tpl['widgets'][$key])) {
			continue;
		}
		$w = $tpl['widgets'][$key];
		$cfg = $w['config'];
		pg_assert_same($thread['page'], $w['page'], $key . ' page');
		pg_assert_same(lang('comments'), $w['slug'], $key . ' slug');
		pg_assert_true(is_array($w['tree']), $key . ' ships its tree, not the starter');
		pg_assert_same('comments', $cfg['regionType'], $key . ' is a comments widget');
		pg_assert_false(isset($cfg['mode']), $key . ' has no mode: a thread');
		pg_assert_same('comments', pg_sw_widget_kind($cfg), $key . ' kind');
		pg_assert_same($thread['options'], pg_comments_widget_options($cfg), $key . ' options');
		foreach (array('max_depth', 'per_page') as $number) {
			pg_assert_same($thread['options'][$number], $cfg[$number], $key . ' ' . $number . ' is a whole number, as the editor writes it');
		}
		$tree = $w['tree'];
		if (!is_array($tree)) {
			continue;
		}

		// One add-comment form, its Messages node first.
		$forms = _test_forum_bound_items($tree, 'action', 'comment_form');
		pg_assert_same(1, count($forms), $key . ': one comment form');
		if (count($forms) !== 1) {
			continue;
		}
		$form = $forms[0][0];
		pg_assert_same('form', _test_forum_tag($form), $key . ': the form is a form');
		pg_assert_same('can_comment', _test_forum_flag($form), $key . ': drawn for who may comment');
		pg_assert_false($forms[0][4], $key . ': the form is outside the loop');
		$first = isset($form['children'][0]) ? $form['children'][0] : null;
		pg_assert_same(array('content', 'messages'), array(isset($first['type']) ? $first['type'] : null, isset($first['props']['contentType']) ? $first['props']['contentType'] : null), $key . ': the form\'s Messages node comes first');

		// Its controls, each on its tag, inside the form, named by its label.
		$ids = array();
		foreach (_test_forum_nodes($form) as $n) {
			if (!empty($n['props']['id'])) {
				$ids[$n['props']['id']] = $n;
			}
		}
		foreach (array('comment_message' => 'textarea', 'comment_name' => 'input', 'comment_name_type' => 'select', 'comment_file' => 'input', 'comment_watcher' => 'input') as $value => $tag) {
			$items = _test_forum_bound_items($tree, 'value', $value);
			pg_assert_same(1, count($items), $key . ' binds ' . $value . ' once');
			if (count($items) !== 1) {
				continue;
			}
			$control = $items[0][0];
			pg_assert_same($tag, _test_forum_tag($control), $key . ' ' . $value . ' is a ' . $tag);
			pg_assert_true(in_array('comment_form', $items[0][2], true), $key . ' ' . $value . ' is in the form');
			$id = isset($control['props']['id']) ? $control['props']['id'] : '';
			pg_assert_true($id !== '', $key . ' ' . $value . ' has an id');
			$labelled = false;
			foreach (_test_forum_nodes($form) as $n) {
				if (_test_forum_tag($n) === 'label' && (_test_forum_attrs($n)['for'] ?? '') === $id) {
					$labelled = true;
				}
			}
			pg_assert_true($labelled, $key . ' ' . $value . ' has its label');
		}
		$watcher = _test_forum_bound_items($tree, 'value', 'comment_watcher');
		if ($watcher) {
			pg_assert_same('checkbox', _test_forum_attrs($watcher[0][0])['type'] ?? '', $key . ': the watch box is a check box');
			pg_assert_true(in_array('watching_on', $watcher[0][1], true), $key . ': the watch box shows while watching is on');
		}
		foreach (array('comment_name' => 'name_is_typed', 'comment_name_type' => 'name_is_chosen', 'comment_file' => 'files_on') as $value => $flag) {
			$items = _test_forum_bound_items($tree, 'value', $value);
			pg_assert_true($items && in_array($flag, $items[0][1], true), $key . ' ' . $value . ' shows when ' . $flag);
		}
		pg_assert_contains(json_encode($thread['watch_box'], JSON_UNESCAPED_UNICODE), json_encode($form, JSON_UNESCAPED_UNICODE), $key . ': the watch box says what following does');
		foreach (array('comment_captcha', 'comment_publish', 'comment_rating_input') as $section) {
			$items = _test_forum_bound_items($tree, 'section', $section);
			$want = ($section === 'comment_rating_input') ? ($thread['rating'] ? 1 : 0) : 1;
			pg_assert_same($want, count($items), $key . ' places ' . $section . ' ' . $want . ' time(s)');
			foreach ($items as $item) {
				pg_assert_true(in_array('comment_form', $item[2], true), $key . ' ' . $section . ' is in the form');
			}
		}
		$submit = _test_forum_bound_items($tree, 'action', 'comment_submit');
		pg_assert_same(1, count($submit), $key . ': one send button');
		if ($submit) {
			pg_assert_same(array('semantic', 'button'), array($submit[0][0]['type'], _test_forum_tag($submit[0][0])), $key . ': it is a button');
			pg_assert_true(in_array('comment_form', $submit[0][2], true), $key . ': in the form');
			pg_assert_same($thread['submit'], $submit[0][0]['props']['text'], $key . ': its words');
		}

		// In each comment: reply and share on links, Edit for the
		// moderators, the message, the quote of the post it answers.
		foreach (array('comment_reply' => lang('Reply'), 'comment_share' => lang('Share')) as $action => $text) {
			$items = _test_forum_bound_items($tree, 'action', $action);
			pg_assert_same(1, count($items), $key . ' places ' . $action . ' once');
			if ($items) {
				pg_assert_true($items[0][4], $key . ' ' . $action . ' is in the comment');
				pg_assert_same(array('content', 'link'), array($items[0][0]['type'], $items[0][0]['props']['contentType'] ?? ''), $key . ' ' . $action . ' is a link');
				pg_assert_same($text, $items[0][0]['props']['text'], $key . ' ' . $action . ' words');
			}
		}
		$edit = _test_forum_bound_items($tree, 'href', '__comment_edit_url');
		pg_assert_true(count($edit) === 1 && $edit[0][4] && (_test_forum_flag($edit[0][0]) === 'comment_can_edit' || in_array('comment_can_edit', $edit[0][1], true)), $key . ': Edit for whoever may edit, in the comment');
		$own = $thread['options']['own_edit'];
		pg_assert_same($own ? lang('Moderate') : lang('Edit'), $edit ? $edit[0][0]['props']['text'] : null, $key . ': the moderators\' link beside the writer\'s own Edit has another word');
		// The writer's own Edit and Delete and the edited mark, where the
		// widget's switch is on.
		foreach (array('comment_edit_own' => lang('Edit'), 'comment_delete_own' => lang('Delete')) as $action => $text) {
			$items = _test_forum_bound_items($tree, 'action', $action);
			pg_assert_same($own ? 1 : 0, count($items), $key . ' places ' . $action . ' with the switch');
			if ($items) {
				pg_assert_true($items[0][4], $key . ' ' . $action . ' is in the comment');
				pg_assert_same($text, $items[0][0]['props']['text'], $key . ' ' . $action . ' words');
			}
		}
		$message = _test_forum_bound_items($tree, 'text', '__comment_message_html');
		pg_assert_true(count($message) === 1 && $message[0][4], $key . ': the message in the comment');
		$quote = _test_forum_bound_items($tree, 'text', '__comment_quote');
		pg_assert_true(count($quote) === 1 && $quote[0][4] && in_array('comment_has_quote', $quote[0][1], true), $key . ': the quote, shown when the comment quotes one');
		$featured = 0;
		foreach (_test_forum_widget_items($tree) as $item) {
			if (_test_forum_flag($item[0]) === 'comment_is_featured') {
				$featured++;
				pg_assert_contains(json_encode($thread['featured'], JSON_UNESCAPED_UNICODE), json_encode($item[0], JSON_UNESCAPED_UNICODE), $key . ': the featured mark says ' . $thread['featured']);
			}
		}
		pg_assert_same(1, $featured, $key . ': one featured mark');

		// Around the comments: cancel while replying, the watch form, the
		// moderators' open-or-close form, the page links, the watcher list.
		$cancel = _test_forum_bound_items($tree, 'action', 'comment_reply_cancel');
		pg_assert_true(count($cancel) === 1 && !$cancel[0][4] && in_array('is_replying', $cancel[0][1], true), $key . ': cancel, while replying');
		// The Replying to box waits in the page with the hidden attribute
		// for the browser to show it; a display utility (!important, after
		// Bootstrap's [hidden] rule) would keep it on screen, empty.
		foreach (_test_forum_widget_items($tree) as $item) {
			if (_test_forum_flag($item[0]) !== 'is_replying' && !in_array('is_replying', $item[1], true)) {
				continue;
			}
			foreach (_test_forum_classes($item[0]) as $c) {
				pg_assert_same(0, preg_match('/^d-(none|inline|inline-block|block|grid|inline-grid|table|table-row|table-cell|flex|inline-flex)$/', $c), $key . ': no display utility in the Replying to box: ' . $c);
			}
		}
		$small_forms = array(
			'comment_watch_form' => array('comment_watch' => $thread['follow'], 'comment_unwatch' => $thread['unfollow']),
			'comment_allow_new_form' => array('comment_close' => $thread['close'], 'comment_reopen' => $thread['reopen']),
		);
		foreach ($small_forms as $action => $buttons) {
			$items = _test_forum_bound_items($tree, 'action', $action);
			pg_assert_true(count($items) === 1 && !$items[0][4] && _test_forum_tag($items[0][0]) === 'form', $key . ': ' . $action . ' outside the comments');
			foreach ($buttons as $button => $text) {
				$b = _test_forum_bound_items($tree, 'action', $button);
				pg_assert_true(count($b) === 1 && _test_forum_tag($b[0][0]) === 'button' && in_array($action, $b[0][2], true), $key . ': ' . $button . ' is a button of ' . $action);
				pg_assert_same($text, $b ? $b[0][0]['props']['text'] : null, $key . ' ' . $button . ' words');
			}
		}
		$staff = _test_forum_bound_items($tree, 'action', 'comment_allow_new_form');
		pg_assert_true($staff && in_array('is_staff', $staff[0][1], true), $key . ': the open-or-close form is the moderators\'');
		foreach (array('comment_pagination', 'comment_watchers') as $section) {
			$items = _test_forum_bound_items($tree, 'section', $section);
			pg_assert_true(count($items) === 1 && !$items[0][4] && !in_array('comment_form', $items[0][2], true), $key . ' places ' . $section . ' outside the comments and the form');
		}

		// One comment's card: an article of its own, drawn for every comment.
		$found = _test_forum_loop_parent($tree);
		pg_assert_true($found !== null && count($found[1]['children']) === 1, $key . ': one card repeats');
		if ($found !== null && $found[1]['children']) {
			$card = $found[1]['children'][0];
			pg_assert_same('article', _test_forum_tag($card), $key . ': the card is an article');
			pg_assert_true(in_array('pf-reply', _test_forum_classes($card), true), $key . ': the card is a .pf-reply');
			pg_assert_same('', _test_forum_flag($card), $key . ': the card carries no flag');
		}
		foreach (_test_forum_nodes($tree) as $n) {
			foreach (_test_forum_classes($n) as $c) {
				pg_assert_false(strpos($c, 'btn-outline-') === 0, $key . ': no outlined button: ' . $c);
			}
			pg_assert_false(isset($n['props']['href']) && $n['props']['href'] === '#software_add_comment', $key . ': no fixed link to the form');
		}
		pg_assert_contains(json_encode($thread['empty'], JSON_UNESCAPED_UNICODE), json_encode($tree, JSON_UNESCAPED_UNICODE), $key . ': says so while there is none');
		pg_assert_contains(json_encode($thread['sign_in'], JSON_UNESCAPED_UNICODE), json_encode($tree, JSON_UNESCAPED_UNICODE), $key . ': asks to sign in');
		pg_assert_contains(json_encode($thread['heading'], JSON_UNESCAPED_UNICODE), json_encode($tree, JSON_UNESCAPED_UNICODE), $key . ': heads its form');
	}
}

// The threads drawn as the renderer draws them, for a member, a visitor who
// is not signed in and a moderator: the replies under the post they answer,
// the deepest one quoting it, the best answer first, the form, the watch box
// and the moderators' controls.
function test_forum_reply_widgets_draw()
{
	$tpl = _test_forum_tpl();
	foreach (_test_forum_threads() as $key => $thread) {
		if (!isset($tpl['widgets'][$key]) || !is_array($tpl['widgets'][$key]['tree'])) {
			pg_assert_true(false, $key . ' is drawn');
			continue;
		}
		$tree = $tpl['widgets'][$key]['tree'];

		$data = _test_forum_thread_data($key, 'member');
		$html = _test_forum_draw_thread($tree, $data);
		pg_assert_contains('<form id="software_add_comment"', $html, $key . ': the member\'s form');
		pg_assert_contains('name="message"', $html, $key . ': the message box');
		pg_assert_contains('name="page_id" value="5"', $html, $key . ': the hidden fields');
		pg_assert_contains('id="c-1" data-pg-comment-depth="0"', $html, $key . ': the answer at the top level');
		pg_assert_contains('id="c-2" data-pg-comment-depth="1"', $html, $key . ': a reply under it');
		$replies = 0;
		$quoted = 0;
		foreach ($data['rows'] as $row) {
			$replies += ($row['depth'] > 0) ? 1 : 0;
			$quoted += $row['flags']['comment_has_quote'] ? 1 : 0;
		}
		pg_assert_same($thread['options']['max_depth'], max(array_column($data['rows'], 'depth')), $key . ': no reply deeper than ' . $thread['options']['max_depth']);
		pg_assert_true($quoted >= 1, $key . ': a reply at the cap quotes the post it answers');
		pg_assert_same($replies, substr_count($html, 'pf-reply-rule'), $key . ': the rule marks each reply, and no top-level comment');
		pg_assert_same($quoted, substr_count($html, h(lang('In reply to'))), $key . ': a reply at the cap names the post it answers');
		pg_assert_same($quoted, substr_count($html, 'Quoting '), $key . ': with its words');
		pg_assert_true(strpos($html, 'id="c-1"') < strpos($html, 'id="c-5"'), $key . ': the best answer before the older post');
		pg_assert_same(1, substr_count($html, '>' . h($thread['featured']) . '<'), $key . ': ' . $thread['featured'] . ' on the best answer only');
		pg_assert_contains('data-pg-comment-reply="1"', $html, $key . ': Reply on the answer');
		pg_assert_same(count($data['rows']), substr_count($html, 'data-pg-comment-share=""'), $key . ': Share on every post');
		pg_assert_contains('id="software_watcher"', $html, $key . ': the watch form');
		pg_assert_contains(h($thread['follow']), $html, $key . ': Follow');
		pg_assert_false(strpos($html, h($thread['unfollow'])), $key . ': not Stop following, for who does not follow');
		pg_assert_contains(h($thread['watch_box']), $html, $key . ': the box under the form');
		pg_assert_false(strpos($html, 'software_allow_or_disallow_new_comments'), $key . ': no moderators\' form for a member');
		pg_assert_false(strpos($html, 'edit_comment.php'), $key . ': no Edit for a member');
		pg_assert_contains(h(lang('Posting as')), $html, $key . ': the member posts under the profile\'s name');
		pg_assert_contains('Casey Morgan', $html, $key . ': which the form shows');
		pg_assert_same($thread['rating'], strpos($html, 'name="rating"') !== false, $key . ': stars ' . ($thread['rating'] ? 'asked' : 'not asked'));
		pg_assert_false(strpos($html, '^^'), $key . ': no token left');

		$out = _test_forum_draw_thread($tree, _test_forum_thread_data($key, 'out'));
		pg_assert_false(strpos($out, '<form'), $key . ': no form until signed in');
		pg_assert_contains(h($thread['sign_in']), $out, $key . ': asks to sign in');
		pg_assert_same(1, preg_match('#<a\b[^>]*href="/login\?send_to=%2Ftopic%23software_add_comment"[^>]*>#', $out, $m), $key . ': the sign-in link');
		pg_assert_contains('rel="nofollow"', isset($m[0]) ? $m[0] : '', $key . ': which search engines do not follow');
		pg_assert_false(strpos($out, 'data-pg-comment-reply='), $key . ': no Reply for a visitor');
		pg_assert_same(5, substr_count($out, 'data-pg-comment-share=""'), $key . ': Share still works');
		pg_assert_false(strpos($out, '^^'), $key . ': no token left');

		$staff = _test_forum_draw_thread($tree, _test_forum_thread_data($key, 'staff'));
		pg_assert_contains('id="software_allow_or_disallow_new_comments"', $staff, $key . ': the moderators\' form');
		pg_assert_contains(h($thread['close']), $staff, $key . ': ' . $thread['close']);
		pg_assert_false(strpos($staff, h($thread['reopen'])), $key . ': not ' . $thread['reopen'] . ' while open');
		pg_assert_contains('href="/software/edit_comment.php?id=1"', $staff, $key . ': Edit on each post');
		pg_assert_false(strpos($staff, 'pg-edit-chip'), $key . ': no second pencil beside the design\'s Edit');
		pg_assert_contains('>user1<', $staff, $key . ': the account behind the post');
		pg_assert_contains('Publish now', $staff, $key . ': the publish options');
		pg_assert_contains('The list', $staff, $key . ': the watcher list');
		pg_assert_false(strpos($staff, '^^'), $key . ': no token left');
	}
}

// The inbox, the desk and the report page draw their messages and notes
// with Comments widgets of their own: oldest first, flat, all on one page,
// never featured, and none of what a public thread has (Reply, Share, the
// quote, the featured mark, following): the two sides are e-mailed by the
// page's settings. The moderators keep Edit and the open-or-close form.
function test_forum_two_sided_threads()
{
	$tpl = _test_forum_tpl();
	$options = array('order' => 'oldest', 'featured' => 'none', 'layout' => 'flat', 'max_depth' => 1, 'per_page' => 0, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false);
	foreach (_test_forum_two_sided_threads() as $key => $thread) {
		pg_assert_true(isset($tpl['widgets'][$key]) && is_array($tpl['widgets'][$key]['tree']), $key . ' ships its tree');
		if (!isset($tpl['widgets'][$key]) || !is_array($tpl['widgets'][$key]['tree'])) {
			continue;
		}
		$w = $tpl['widgets'][$key];
		$tree = $w['tree'];
		pg_assert_same($thread['page'], $w['page'], $key . ' page');
		pg_assert_same(lang('comments'), $w['slug'], $key . ' slug');
		pg_assert_same('comments', pg_sw_widget_kind($w['config']), $key . ': a thread');
		pg_assert_same($options, pg_comments_widget_options($w['config']), $key . ' options');

		$forms = _test_forum_bound_items($tree, 'action', 'comment_form');
		pg_assert_true(count($forms) === 1 && _test_forum_flag($forms[0][0]) === 'can_comment' && !$forms[0][4], $key . ': one comment form, for who may comment, outside the loop');
		foreach (array('comment_message', 'comment_name', 'comment_name_type', 'comment_file') as $value) {
			pg_assert_same(1, count(_test_forum_bound_items($tree, 'value', $value)), $key . ' binds ' . $value . ' once');
		}
		$submit = _test_forum_bound_items($tree, 'action', 'comment_submit');
		pg_assert_true(count($submit) === 1 && $submit[0][0]['props']['text'] === $thread['submit'], $key . ': one send button saying ' . $thread['submit']);
		foreach (array(array('action', 'comment_reply'), array('action', 'comment_share'), array('action', 'comment_reply_cancel'), array('text', '__comment_quote'),
			array('value', 'comment_watcher'), array('action', 'comment_watch_form'), array('section', 'comment_watchers')) as $part) {
			pg_assert_same(array(), _test_forum_bound_items($tree, $part[0], $part[1]), $key . ': no ' . $part[1]);
		}
		foreach (_test_forum_widget_items($tree) as $item) {
			pg_assert_false(in_array(_test_forum_flag($item[0]), array('comment_is_featured', 'comment_has_quote', 'is_replying', 'watching_on'), true), $key . ': no part for ' . _test_forum_flag($item[0]));
		}
		$edit = _test_forum_bound_items($tree, 'href', '__comment_edit_url');
		pg_assert_true(count($edit) === 1 && $edit[0][4], $key . ': Edit in the comment');
		$allow = _test_forum_bound_items($tree, 'action', 'comment_allow_new_form');
		pg_assert_true(count($allow) === 1 && in_array('is_staff', $allow[0][1], true), $key . ': the moderators\' open-or-close form');
		foreach (array('empty', 'heading', 'sign_in') as $word) {
			pg_assert_contains(json_encode($thread[$word], JSON_UNESCAPED_UNICODE), json_encode($tree, JSON_UNESCAPED_UNICODE), $key . ': says ' . $word);
		}

		$data = _test_forum_thread_data($key, 'member');
		pg_assert_same(array(0), array_values(array_unique(array_column($data['rows'], 'depth'))), $key . ': every message at the top level');
		$html = _test_forum_draw_thread($tree, $data);
		pg_assert_contains('<form id="software_add_comment"', $html, $key . ': the member\'s form');
		pg_assert_contains(h($thread['submit']), $html, $key . ': its button');
		pg_assert_false(strpos($html, 'data-pg-comment-reply='), $key . ': no Reply');
		pg_assert_false(strpos($html, 'data-pg-comment-share='), $key . ': no Share');
		pg_assert_false(strpos($html, 'software_watcher'), $key . ': no follow form');
		pg_assert_false(strpos($html, 'edit_comment.php'), $key . ': no Edit for a member');
		pg_assert_false(strpos($html, '^^'), $key . ': no token left');

		$out = _test_forum_draw_thread($tree, _test_forum_thread_data($key, 'out'));
		pg_assert_false(strpos($out, '<form'), $key . ': no form until signed in');
		pg_assert_contains(h($thread['sign_in']), $out, $key . ': asks to sign in');

		$staff = _test_forum_draw_thread($tree, _test_forum_thread_data($key, 'staff'));
		pg_assert_contains('href="/software/edit_comment.php?id=1"', $staff, $key . ': Edit for a moderator');
		pg_assert_contains(h($thread['close']), $staff, $key . ': ' . $thread['close']);
		pg_assert_false(strpos($staff, '^^'), $key . ': no token left');
	}
}

// The lists of recent replies: the home page's published ones, the member's
// own on My topics and the ones awaiting approval on the dashboard, each
// reading the topic and guide pages, in a layout with nothing a list does
// not draw.
function test_forum_recent_lists()
{
	$tpl = _test_forum_tpl();
	$pages = _test_forum_pages();
	$off = pg_comments_mode_off_bindings('recent');
	foreach (_test_forum_recent_lists() as $key => $want) {
		pg_assert_true(isset($tpl['widgets'][$key]), $key . ' exists');
		if (!isset($tpl['widgets'][$key])) {
			continue;
		}
		$w = $tpl['widgets'][$key];
		$cfg = $w['config'];
		pg_assert_same('comments_recent', pg_sw_widget_kind($cfg), $key . ' is a list of recent comments');
		pg_assert_same($want[0], $w['page'], $key . ' page');
		pg_assert_same(lang('recent-comments'), $w['slug'], $key . ' slug');
		pg_assert_true(is_array($w['tree']), $key . ' ships its tree, not the starter');
		$board = $want[4];
		$board_filter = array('field' => 'board', 'operator' => 'is equal to', 'value' => '', 'dynamic_value' => 'url parameter', 'dynamic_value_attribute' => 'board');
		pg_assert_same($board ? array('{{tab:topic}}') : array('{{tab:topic}}', '{{tab:doc}}'), $cfg['recent_page_ids'], $key . ($board ? ' reads the topic page alone' : ' reads the topic and guide pages'));
		$resolved = $cfg;
		$resolved['recent_page_ids'] = $board ? array('11') : array('11', '12');
		pg_assert_same(array('show' => $want[1], 'page_ids' => $board ? array(11) : array(11, 12), 'limit' => $want[2], 'order' => $want[3], 'filters' => $board ? array($board_filter) : array()),
			pg_comments_recent_options($resolved), $key . ' options');
		pg_assert_false(isset($cfg['filters']), $key . ': no form list filters');
		pg_assert_same($board, isset($cfg['recent_filters']), $key . ($board ? ': held to the board' : ': no record filters'));

		// The source pages: tab keys when the template opens, their ids once
		// published.
		$filled = _pg_tpl_fill($cfg, array('tabs' => array('topic' => 'tplx_topic', 'doc' => 'tplx_doc')));
		pg_assert_same($board ? array('tab:tplx_topic') : array('tab:tplx_topic', 'tab:tplx_doc'), $filled['recent_page_ids'], $key . ': the editor\'s tabs when the template opens');
		require_once(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
		$published = pg_designer_resolve_tab_values($filled, array('tplx_topic' => 31, 'tplx_doc' => 32));
		pg_assert_same($board ? array(31) : array(31, 32), pg_comments_recent_options($published)['page_ids'], $key . ': their ids once published');
		if ($board) {
			pg_assert_same(array($board_filter), pg_comments_recent_options($published)['filters'], $key . ': the filter survives the install');
		}

		$tree = $w['tree'];
		if (!is_array($tree)) {
			continue;
		}
		foreach (_test_forum_widget_items($tree) as $item) {
			$n = $item[0];
			pg_assert_false(isset($n['props']['contentType']) && $n['props']['contentType'] === 'messages', $key . ': no Messages node');
			pg_assert_false(in_array(_test_forum_tag($n), array('form', 'input', 'select', 'textarea', 'button'), true), $key . ': no form or control');
			$b = isset($n['props']['_bindings']) && is_array($n['props']['_bindings']) ? $n['props']['_bindings'] : array();
			foreach (array('text', 'href', 'src') as $prop) {
				pg_assert_false(isset($b[$prop]) && in_array($b[$prop], $off['tokens'], true), $key . ': no thread token: ' . (isset($b[$prop]) ? $b[$prop] : ''));
			}
			pg_assert_false(isset($b['action']) && in_array($b['action'], $off['actions'], true), $key . ': no thread control');
			pg_assert_false(isset($b['section']) && in_array($b['section'], $off['sections'], true), $key . ': no thread section');
			pg_assert_false(isset($b['value']), $key . ': no form value');
			pg_assert_false(isset($b['eo_visible_if']) && in_array($b['eo_visible_if'], $off['flags'], true), $key . ': no thread flag: ' . (isset($b['eo_visible_if']) ? $b['eo_visible_if'] : ''));
		}
		$titles = 0;
		foreach (_test_forum_bound_items($tree, 'href', '__comment_url') as $item) {
			if (isset($item[0]['props']['_bindings']['text']) && $item[0]['props']['_bindings']['text'] === '__comment_thread_title') {
				$titles += $item[4] ? 1 : 0;
			}
		}
		pg_assert_same(1, $titles, $key . ': each reply links its topic or guide, at the reply');
		pg_assert_same(1, count(_test_forum_bound_items($tree, 'text', '__comment_name')), $key . ': who wrote it');
		pg_assert_same(1, count(_test_forum_bound_items($tree, 'text', '__comment_excerpt')), $key . ': the start of its words');
		$edit = _test_forum_bound_items($tree, 'href', '__comment_edit_url');
		if ($key === 'staff_replies_waiting') {
			pg_assert_true(count($edit) === 1 && $edit[0][4] && (_test_forum_flag($edit[0][0]) === 'comment_can_edit' || in_array('comment_can_edit', $edit[0][1], true)), $key . ': Publish or edit, for whoever may edit');
		} else {
			pg_assert_same(0, count($edit), $key . ': no Edit link');
		}
		$status = _test_forum_bound_items($tree, 'text', '__comment_status');
		pg_assert_same(($want[1] === 'published') ? 0 : 1, count($status), $key . ': the status of a reply awaiting approval');
		$empty = 0;
		foreach (_test_forum_widget_items($tree) as $item) {
			$empty += (_test_forum_flag($item[0]) === 'no_comments' && !$item[4]) ? 1 : 0;
		}
		pg_assert_same(1, $empty, $key . ': says so while there is none');

		// Placed on its page.
		pg_assert_true(in_array($key, _test_forum_placed(_test_forum_resolve($pages[$want[0]]['tree'])), true), $key . ' is placed on ' . $want[0]);
	}
	pg_assert_same('registration', $pages['my_topics']['folder'], 'My replies is a members\' page');
	pg_assert_same('private', $pages['staff']['folder'], 'the replies awaiting approval are the moderators\'');
	foreach (array('topic', 'doc') as $source) {
		pg_assert_true(isset($pages[$source]['comments']), $source . ' takes comments');
	}

	// On the dashboard: a section of its own and its jump link.
	$json = json_encode($pages['staff']['tree'], JSON_UNESCAPED_SLASHES);
	pg_assert_contains('"href":"#replies-waiting"', $json, 'the dashboard\'s jump list leads to it');
	$section = null;
	foreach (_test_forum_nodes_in_context($pages['staff']['tree']) as $item) {
		if (isset($item[0]['props']['templateWidget']) && $item[0]['props']['templateWidget'] === 'staff_replies_waiting') {
			$section = $item;
		}
	}
	$ids = array();
	foreach (_test_forum_nodes($pages['staff']['tree']) as $n) {
		if (!empty($n['props']['id']) && $n['props']['id'] === 'replies-waiting') {
			$ids[] = $n;
		}
	}
	pg_assert_same(1, count($ids), 'the dashboard\'s section replies-waiting');
	pg_assert_true($section !== null && $ids && strpos(json_encode($ids[0]), '"templateWidget":"staff_replies_waiting"') !== false, 'holds the list');
	pg_assert_contains(json_encode(lang('Replies awaiting approval'), JSON_UNESCAPED_UNICODE), json_encode($ids ? $ids[0] : null, JSON_UNESCAPED_UNICODE), 'under its heading');
	$desk = 0;
	foreach (_test_forum_nodes($pages['staff']['tree']) as $n) {
		$desk += (_test_forum_tag($n) === 'section' && isset(_test_forum_attrs($n)['aria-labelledby']) && strpos(_test_forum_attrs($n)['aria-labelledby'], 'pf-') === 0
			&& substr(_test_forum_attrs($n)['aria-labelledby'], -6) === '-title' && !empty($n['props']['id']) && $n['props']['id'] !== 'how-moderation-works') ? 1 : 0;
	}
	pg_assert_same(8, $desk, 'eight lists on the dashboard\'s desk');

	// On My topics: the section named by its heading, after the followed
	// topics.
	$json = json_encode($pages['my_topics']['tree'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	pg_assert_contains('"aria-labelledby","value":"pf-my-replies"', $json, 'My replies is named by its heading');
	pg_assert_contains('"id":"pf-my-replies"', $json, 'which is there');
	pg_assert_contains(json_encode(lang('Your replies'), JSON_UNESCAPED_UNICODE), $json, 'its heading');
	$placed = _test_forum_placed(_test_forum_resolve($pages['my_topics']['tree']));
	pg_assert_true(array_search('my_topics_followed', $placed, true) < array_search('my_replies', $placed, true), 'after the topics the member follows');

	// On the home page: a card in the side column.
	$card = null;
	foreach (_test_forum_nodes_in_context($pages['home']['tree']) as $item) {
		if (isset($item[0]['props']['templateWidget']) && $item[0]['props']['templateWidget'] === 'home_latest_replies') {
			$card = $item[1];
		}
	}
	pg_assert_true(is_array($card) && in_array('pf-card', $card, true), 'Latest replies sits in a card');
	pg_assert_contains(json_encode(lang('Latest replies'), JSON_UNESCAPED_UNICODE), json_encode($pages['home']['tree'], JSON_UNESCAPED_UNICODE), 'under its heading');
}

// The comment e-mails: the reply e-mail and the guide message e-mail place a
// Comments widget that draws the comment the e-mail names in the template's
// layout, its View or Reply link bound to the comment, before the System
// region that keeps the fixed markup for an e-mail the widget does not draw.
function test_forum_email_comment()
{
	$tpl = _test_forum_tpl();
	$pages = _test_forum_pages();
	pg_assert_true(isset($tpl['widgets']['email_comment']), 'the e-mail comment widget exists');
	if (!isset($tpl['widgets']['email_comment'])) {
		return;
	}
	$w = $tpl['widgets']['email_comment'];
	pg_assert_same('email_reply', $w['page'], 'its page');
	pg_assert_same(lang('comments'), $w['slug'], 'its slug');
	pg_assert_same('comments', pg_sw_widget_kind($w['config']), 'a thread widget, drawn for one comment');
	pg_assert_same(array('order' => 'oldest', 'featured' => 'none', 'layout' => 'flat', 'max_depth' => 1, 'per_page' => 0, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false), pg_comments_widget_options($w['config']), 'its options');
	pg_assert_true(is_array($w['tree']), 'it ships its tree');
	if (!is_array($w['tree'])) {
		return;
	}
	foreach (_test_forum_nodes($w['tree']) as $n) {
		pg_assert_false(isset($n['props']['contentType']) && $n['props']['contentType'] === 'messages', 'no Messages node in an e-mail');
		pg_assert_false(in_array(_test_forum_tag($n), array('form', 'input', 'select', 'textarea', 'button'), true), 'no form, field or button');
		pg_assert_false(isset($n['props']['_bindings']['action']), 'no control');
	}
	pg_assert_same('email_comment', $tpl['widgets']['email_post_comment']['page'], 'the followers\' e-mail has its own');
	pg_assert_same(array($w['config'], $w['tree']), array($tpl['widgets']['email_post_comment']['config'], $tpl['widgets']['email_post_comment']['tree']), 'drawn the same way');
	foreach (array('email_reply' => 'email_comment', 'email_doc_message' => 'email_comment', 'email_comment' => 'email_post_comment') as $key => $widget) {
		$order = array();
		foreach (_test_forum_nodes($pages[$key]['tree']) as $n) {
			if (isset($n['type'], $n['props']['templateWidget']) && $n['type'] === 'shared_ref') {
				$order[] = $n['props']['templateWidget'];
			}
			if (isset($n['type'], $n['props']['regionType']) && $n['type'] === 'region') {
				$order[] = '#' . $n['props']['regionType'];
			}
		}
		$at = array_search('#system', $order, true);
		pg_assert_true($at !== false, $key . ' keeps its System region');
		pg_assert_same($widget, ($at !== false && $at > 0) ? $order[$at - 1] : null, $key . ': the widget right before it');
	}

	// Drawn as an e-mail draws it (_pg_comments_widget_email()): the comment,
	// the post it answers and an absolute link to it.
	$page = array(
		'page_id' => '5', 'page_name' => 'topic', 'page_folder' => '1', 'page_type' => 'standard', 'comments' => '1', 'comments_label' => 'reply',
		'comments_message' => '', 'comments_rating' => '0', 'comments_allow_new_comments' => '1', 'comments_disallow_new_comment_message' => '',
		'comments_automatic_publish' => '1', 'comments_allow_user_to_select_name' => '0', 'comments_require_login_to_comment' => '1',
		'comments_allow_file_attachments' => '0', 'comments_show_submitted_date_and_time' => '1', 'comments_administrator_email_to_email_address' => '',
		'comments_administrator_email_conditional_administrators' => '0', 'comments_submitter_email_page_id' => '9', 'comments_watcher_email_page_id' => '9',
		'comments_watchers_managed_by_submitter' => '0',
	);
	$comment = array(
		'id' => '12', 'page_id' => '5', 'item_type' => 'submitted_form', 'item_id' => '3', 'name' => 'Jordan Lee', 'message' => 'That fixed it, thank you.',
		'file_name' => null, 'file_size' => null, 'published' => '1', 'publish_date_and_time' => '0000-00-00 00:00:00', 'publish_cancel' => '0',
		'featured' => '0', 'rating' => '0', 'verified_order_id' => '0', 'seller_reply' => '', 'seller_reply_at' => '0', 'username' => 'jordan',
		'user_role' => '3', 'user_id' => '4', 'user_badge' => '0', 'user_badge_label' => '', 'created_timestamp' => '1761300000', 'parent_id' => '9',
	);
	$parent = array_merge($comment, array('id' => '9', 'name' => 'Priya Raman', 'message' => 'Turn sync off and on again.', 'parent_id' => '0'));
	pg_assert_true(pg_comments_email_decision($comment, $page, 9), 'the topic\'s e-mail page draws its comment');
	$draw = function ($tree) use ($comment, $parent, $page, $w) {
		$saved = isset($_SESSION) ? $_SESSION : null;
		$_SESSION = array();
		$ctx = pg_sw_render_context(array('email' => true, 'page_id' => 9, 'comment_id' => 12));
		$data = pg_comments_email_draw_data($comment, $parent, $page, $w['config'], array(
			'widget_id' => 4,
			'allow_new' => true,
			'reply_ok' => true,
			'base' => 'https://example.com/topic',
			'query' => '?r=abc',
			'site' => 'https://example.com/',
			'dates' => array('date' => 'the date', 'seller_reply_date' => ''),
			'badge_label' => '',
		));
		pg_comments_email_strip($tree);
		pg_comments_drop_mode_bindings($tree, 'thread');
		$html = pg_comments_widget_draw($tree, $data);
		pg_sw_render_context($ctx);
		if ($saved === null) {
			unset($_SESSION);
		} else {
			$_SESSION = $saved;
		}
		return array($html, $data['rows'][0]['values']['__comment_url']);
	};
	list($html, $url) = $draw($w['tree']);
	pg_assert_same('https://example.com/topic?r=abc&comments=all&comment=12#c-12', $url, 'the comment\'s address');
	pg_assert_same(1, substr_count($html, ' id="c-12"'), 'the comment, once');
	pg_assert_contains('href="' . h($url) . '"', $html, 'View or Reply opens it');
	pg_assert_contains(h(lang('View or Reply')), $html, 'its words');
	pg_assert_contains('Turn sync off and on again.', $html, 'the post it answers');
	pg_assert_contains('Priya Raman', $html, 'who wrote that one');
	pg_assert_contains('That fixed it, thank you.', $html, 'the comment\'s words');
	pg_assert_contains('the date', $html, 'its date');
	pg_assert_false(strpos($html, '<form'), 'no form');
	pg_assert_false(strpos($html, '^^'), 'no token left');
	pg_assert_true(pg_comments_email_drew($html, 12, $url), 'the e-mail takes the widget\'s comment');

	// Without the link to the comment the e-mail keeps its fixed markup,
	// with its own View or Reply link.
	$bare = $w['tree'];
	$found = _test_forum_loop_parent($bare);
	$links = 0;
	foreach (_test_forum_bound_items($bare, 'href', '__comment_url') as $item) {
		$links += $item[4] ? 1 : 0;
		pg_assert_true($item[1] === array() && _test_forum_flag($item[0]) === '', 'no flag over the link to the comment');
	}
	pg_assert_same(1, $links, 'one link to the comment, in the comment');
	$strip = function (&$node) use (&$strip) {
		if (empty($node['children']) || !is_array($node['children'])) {
			return;
		}
		$kept = array();
		foreach ($node['children'] as $child) {
			if (strpos(json_encode($child), '"href":"__comment_url"') !== false && strpos(json_encode($child), 'loop_area') === false) {
				continue;
			}
			$strip($child);
			$kept[] = $child;
		}
		$node['children'] = $kept;
	};
	$strip($bare);
	list($without) = $draw($bare);
	pg_assert_contains(' id="c-12"', $without, 'the comment without its link');
	pg_assert_false(pg_comments_email_drew($without, 12, $url), 'is not taken: the fixed markup goes out');
	pg_assert_true($found !== null, 'the card repeats in a loop');
}

// The board page's latest replies: the topic page's replies held to the
// board the address names by the same filter as the board's topics, so a
// board shows the replies of the topics it lists; the topic page's record
// view keeps a hidden topic's replies out. A list with record filters is
// read only on its one record source, which this is.
function test_forum_board_latest_replies()
{
	$tpl = _test_forum_tpl();
	$pages = _test_forum_pages();
	$w = $tpl['widgets']['board_latest_replies'];
	$filter = $w['config']['recent_filters'][0];
	pg_assert_true(in_array($filter, $tpl['widgets']['board_topics']['config']['filters'], true), 'the board topics\' own address filter');
	pg_assert_same('board', $filter['dynamic_value_attribute'], 'read from ?board=');
	pg_assert_true(pg_comments_recent_source_decision(array('exists' => true, 'view' => true, 'comments_on' => true, 'page_type' => 'standard', 'record' => true,
		'form_id' => 31, 'show' => 'published', 'list_filters' => true, 'sources' => count($w['config']['recent_page_ids'])))['use'], 'applied on its one record source');
	$empty = array();
	foreach (_test_forum_nodes($w['tree']) as $n) {
		if (_test_forum_flag($n) === 'no_comments') {
			$empty[] = isset($n['props']['text']) ? $n['props']['text'] : '';
		}
	}
	pg_assert_same(array(lang('No replies yet.')), $empty, 'without a reply it says so, in words that fit every board too (no ?board=)');

	$placed = _test_forum_placed(_test_forum_resolve($pages['board']['tree']));
	$at = array_search('board_latest_replies', $placed, true);
	pg_assert_true($at !== false, 'placed on the board page');
	pg_assert_true(($at !== false) && ($at > array_search('board_topics', $placed, true)), 'after the board\'s topics');
}

// Every flag a comments widget of the template shows a part for is one its
// mode sets: a flag the mode leaves out is off, so the part would never show
// (fail closed).
function test_forum_widget_flags_fit_their_mode()
{
	$tpl = _test_forum_tpl();
	$row = array_keys(pg_comments_widget_row_flags(array('id' => '1'), false, array()));
	$thread = array_merge(array_keys(pg_comments_widget_thread_flags(array())), $row);
	$recent = array_merge(array_keys(pg_comments_recent_flags(array())), $row, array_keys(pg_comments_recent_row_flags('page')));
	$off = array('comments' => pg_comments_mode_off_bindings('thread')['flags'], 'comments_recent' => pg_comments_mode_off_bindings('recent')['flags']);
	$checked = array();
	foreach ($tpl['widgets'] as $key => $w) {
		if (!isset($w['config']['regionType']) || $w['config']['regionType'] !== 'comments') {
			continue;
		}
		$kind = pg_sw_widget_kind($w['config']);
		pg_assert_true(is_array($w['tree']), $key . ' ships its tree');
		if (!is_array($w['tree'])) {
			continue;
		}
		$checked[$key] = $kind;
		foreach (_test_forum_nodes($w['tree']) as $n) {
			$flag = _test_forum_flag($n);
			if ($flag === '') {
				continue;
			}
			pg_assert_true(in_array($flag, ($kind === 'comments_recent') ? $recent : $thread, true), $key . ': ' . $flag . ' is a flag of its mode');
			pg_assert_false(in_array($flag, $off[$kind], true), $key . ': ' . $flag . ' is not left out by its mode');
		}
	}
	ksort($checked);
	pg_assert_same(array('board_latest_replies' => 'comments_recent', 'conversation_replies' => 'comments', 'doc_feedback' => 'comments', 'doc_messages' => 'comments',
		'email_comment' => 'comments', 'email_post_comment' => 'comments', 'home_latest_replies' => 'comments_recent', 'my_replies' => 'comments_recent', 'post_comments' => 'comments',
		'report_notes' => 'comments', 'staff_replies_waiting' => 'comments_recent', 'topic_replies' => 'comments'), $checked, 'the twelve comments widgets');
}

// What the FAQ says about replies: how to follow a topic, how a best answer
// is shown, where feedback waits, how to answer one reply or point at it.
function test_forum_faq_on_replies()
{
	$pages = _test_forum_pages();
	$answers = array();
	$groups = array();
	$walk = function ($node, $group) use (&$walk, &$answers, &$groups) {
		if (!is_array($node)) {
			return;
		}
		if (isset($node['props']['_label']) && $node['props']['_label'] === lang('Posting and Replying')) {
			$group = 'posting';
		}
		if (!empty($node['props']['id']) && preg_match('/^pf-faq-(\d+)$/', $node['props']['id'], $m)) {
			$texts = array();
			foreach (_test_forum_nodes($node) as $n) {
				if (isset($n['props']['contentType']) && $n['props']['contentType'] === 'paragraph') {
					$texts[] = $n['props']['text'];
				}
			}
			$answers[(int) $m[1]] = implode(' ', $texts);
			$groups[(int) $m[1]] = $group;
		}
		foreach (!empty($node['children']) && is_array($node['children']) ? $node['children'] : array() as $child) {
			$walk($child, $group);
		}
	};
	$walk($pages['faq']['tree'], '');
	pg_assert_same(lang('Yes: you follow every topic you start, so each new reply comes to you by e-mail; choose Stop following this topic under the replies to end that. To follow another topic, choose Follow this topic under its replies, or tick the box under the reply form when you reply.'), $answers[3] ?? null, 'question 3: following a topic');
	pg_assert_same(lang('The question of the topic has an answer. When a reply solves your question, say so in a reply: a moderator marks the topic as solved and shows that reply first, as the best answer.'), $answers[5] ?? null, 'question 5: the best answer');
	pg_assert_same(lang('Feedback on guides appears once a moderator has read it. Until then you find it under Your replies in My topics, marked Awaiting approval. Questions get the quickest answer as a topic in the forum.'), $answers[12] ?? null, 'question 12: feedback waiting');
	pg_assert_same(lang('Choose Reply under it: your answer goes right under it, and deep in a thread it quotes it. Share copies a link that opens the topic at that reply: paste it in a reply, or in a report to the moderators.'), $answers[13] ?? null, 'question 13: answering one reply');
	pg_assert_same('posting', $groups[13] ?? null, 'question 13 is about posting and replying');
	pg_assert_contains(json_encode(lang('How do I answer one reply, or point someone to it?'), JSON_UNESCAPED_UNICODE), json_encode($pages['faq']['tree'], JSON_UNESCAPED_UNICODE), 'its question');
	pg_assert_same(13, count($answers), 'thirteen questions');
}

// -- 16. installer preview ----------------------------------------------------

function test_forum_preview_html()
{
	$tpl = pg_design_templates()['pinegrap-forum'];
	$preview = array_keys(pg_design_template_preview_pages($tpl));
	sort($preview);
	$want = array('about', 'accessibility', 'blog', 'board', 'contact', 'docs', 'docs_section', 'faq', 'forum', 'guidelines', 'home', 'newsletter',
		'privacy', 'search', 'terms', 'unanswered');
	pg_assert_same($want, $preview, 'the preview pages');

	foreach ($want as $key) {
		$html = pg_design_template_preview_html('pinegrap-forum', $key);
		pg_assert_true($html !== '', $key . ' renders');
		pg_assert_false(strpos(preg_replace('/href="[^"]*"/', '', $html), '^^') !== false, $key . ' has no ^^ outside an address');
	}
	$html = pg_design_template_preview_html('pinegrap-forum', 'home');
	pg_assert_contains('<style id="pg-user-styles">', $html, 'home prints User Styles');
	pg_assert_contains('fonts.googleapis.com/css2?family=Figtree', $html, 'home links Figtree');
	pg_assert_contains('family=JetBrains%20Mono', $html, 'home links JetBrains Mono');
	pg_assert_contains('pf-brand', $html, 'home has the brand');
	pg_assert_contains('pf-stat', $html, 'home has the numbers');
	pg_assert_contains('pf-board', $html, 'home has the boards');
	pg_assert_contains(h(lang('How can we help?')), $html, 'home has its h1');
	pg_assert_contains(h(lang('Forum')), pg_design_template_preview_html('pinegrap-forum', 'forum'), 'the forum has its h1');
	pg_assert_contains(h(lang('Boards')), pg_design_template_preview_html('pinegrap-forum', 'board'), 'the board page has its h1');
	// The blog's newest posts on home, and every post on the blog page,
	// each card with its sample cover.
	pg_assert_contains(h(lang('From the blog')), $html, 'home has the blog\'s newest posts');
	pg_assert_contains('pinegrap-forum-post-1/1200/675', $html, 'drawn as cards with their cover');
	$blog = pg_design_template_preview_html('pinegrap-forum', 'blog');
	pg_assert_contains(h(lang('Blog')), $blog, 'the blog has its h1');
	pg_assert_contains('pf-card-link', $blog, 'the blog draws its post cards');
	// The Comments widgets ship their trees: home keeps its Latest replies
	// and the e-mails their comment card in the preview, which leaves out a
	// page with a widget the editor builds.
	pg_assert_contains(h(lang('Latest replies')), $html, 'home has its latest replies');
	pg_assert_contains('pf-compact', $html, 'drawn as a short list');
	pg_assert_same(13, count(pg_design_template_email_pages($tpl)), 'the thirteen e-mails stay in the preview');
	pg_assert_contains(h(lang('View or Reply')), pg_design_template_preview_html('pinegrap-forum', 'email_reply'), 'the reply e-mail shows its comment card');
	pg_assert_contains(h(lang('View or Reply')), pg_design_template_preview_html('pinegrap-forum', 'email_comment'), 'so does the comment e-mail');
	pg_assert_contains(h(lang('View or Reply')), pg_design_template_preview_html('pinegrap-forum', 'email_doc_message'), 'so does the guide message e-mail');
	$kinds = pg_design_template_starter_kinds($tpl, true);
	pg_assert_false(in_array('comments', $kinds, true) || in_array('comments_recent', $kinds, true), 'no comments widget is left to the editor\'s starter');

	foreach (array_keys(pg_design_template_email_pages($tpl)) as $key) {
		$html = pg_design_template_preview_html('pinegrap-forum', $key);
		pg_assert_true($html !== '', $key . ' renders');
		pg_assert_contains('pg-user-styles', $html, $key . ' prints User Styles');
		pg_assert_false(strpos(preg_replace('/href="[^"]*"/', '', $html), '^^') !== false, $key . ' has no ^^ outside an address');
	}
}

// -- 17. the template's own CSS ----------------------------------------------

function test_forum_css()
{
	$tpl = _test_forum_tpl();
	$own = _test_forum_own_css();
	pg_assert_true(strlen($own) > 8000, 'own CSS found');
	$plain = preg_replace('~/\*.*?\*/~s', '', $own);
	$nodes = _test_forum_all_nodes();

	// Every pf- class a tree uses has a rule, and every rule is used; no
	// class of another template; no block rule is shipped or used.
	$used = array();
	foreach ($nodes as $n) {
		foreach (_test_forum_classes($n) as $c) {
			if (strpos($c, 'pf-') === 0) {
				$used[$c] = true;
			}
			pg_assert_same(0, preg_match('/^(pn|pm)-/', $c), 'no class of another template: ' . $c);
		}
	}
	foreach (array('pf-topic', 'pf-topics', 'pf-badge', 'pf-card', 'pf-tint', 'pf-post', 'pf-vanish', 'pf-stat', 'pf-board', 'pf-fact', 'pf-sticky', 'pf-person') as $c) {
		pg_assert_true(isset($used[$c]), $c . ' is used');
	}
	foreach (array_keys($used) as $c) {
		pg_assert_same(1, preg_match('/\.' . preg_quote($c, '/') . '(?![\w-])/', $own), $c . ' has a rule');
	}
	preg_match_all('/\.(pf-[a-z0-9-]+)/', $plain, $m);
	foreach (array_unique($m[1]) as $c) {
		pg_assert_true(isset($used[$c]), 'the rule for ' . $c . ' is used');
	}
	pg_assert_same(0, preg_match('/\.(pn|pm)-/', $own), 'no class of another template in the CSS');
	$block_classes = array_keys(_pg_designer_block_css_source()['rules']);
	pg_assert_true(count($block_classes) > 10, 'block rules found');
	foreach ($nodes as $n) {
		foreach (_test_forum_classes($n) as $c) {
			pg_assert_false(in_array($c, $block_classes, true), 'no block rule is used: ' . $c);
		}
	}

	// Fonts: the two the font picker offers.
	$fonts = json_decode($tpl['assets']['fonts'], true);
	$families = array();
	foreach ($fonts as $font) {
		$families[] = $font['family'];
	}
	pg_assert_same(array('Figtree', 'JetBrains Mono'), $families, 'Figtree and JetBrains Mono');
	$picker = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_google_fonts.js');
	foreach ($families as $family) {
		pg_assert_true(strpos($picker, "'" . $family . "'") !== false, $family . ' is in the font picker');
	}
	pg_assert_contains('code,kbd,pre,samp{font-family:var(--pf-mono)}', $own, 'code is set in the mono font');

	// Colours: tokens only, every palette colour with a fallback, a mix
	// only under @supports, after its plain fallback.
	pg_assert_same(0, preg_match('/var\(\s*--pg-[\w-]*-fg\s*\)/', $own), 'every --pg-*-fg has a fallback');
	$values = preg_replace('/@supports\s*\([^{]*\)\s*\{/', '@supports{', $plain);
	pg_assert_same(0, preg_match('/#[0-9a-fA-F]{3,8}\b/', $values), 'no hex colour');
	pg_assert_same(0, preg_match('/\b(rgba?|hsla?)\(/i', $values), 'no rgb() or hsl()');
	pg_assert_same(0, preg_match('/(?<![\w-])(red|blue|green|white|black|gray|grey|silver|maroon|purple|fuchsia|lime|olive|yellow|navy|teal|aqua|orange|pink|brown|gold|transparent)(?![\w-])/i', $values), 'no named colour');
	foreach (explode("\n", $plain) as $line) {
		if (strpos($line, 'color-mix(') !== false) {
			pg_assert_same(0, strpos($line, '@supports'), 'color-mix() only under @supports: ' . $line);
		}
	}
	$fallback = strpos($own, '.pf-tint{background-color:var(--bs-tertiary-bg)}');
	$mix = strpos($own, '{.pf-tint{background-color:color-mix(');
	pg_assert_true($fallback !== false && $mix !== false && $fallback < $mix, 'the tint falls back to the tertiary background first');
	pg_assert_true(strpos($own, '.pf-card{') < $fallback, 'the tint comes after the card, so a tinted card keeps it');
	pg_assert_contains('--pf-accent:var(--pg-primary-fg,var(--bs-link-color))', $own, 'the accent falls back');

	// Selectors: descendants and pseudo-classes only.
	pg_assert_false(strpos($own, '!important') !== false, 'no !important');
	pg_assert_false(strpos($own, ':first-child') !== false, 'no :first-child (the edit chip may come first)');
	pg_assert_false(strpos($own, ':last-child') !== false, 'no :last-child');
	$selectors = _test_forum_selectors($own);
	pg_assert_true(count($selectors) > 80, 'selectors found');
	foreach ($selectors as $selector) {
		pg_assert_same(0, preg_match('/[>+~]/', $selector), 'no combinator in ' . $selector);
	}

	// What a member writes stays in its box; the links raised over a row's
	// stretched title stay clickable.
	pg_assert_same(1, preg_match('/\.pf-post\{[^}]*position:relative[^}]*contain:paint[^}]*\}/', $plain), '.pf-post contains what a member writes');
	foreach (array('.pf-badge-board', '.pf-person') as $raised) {
		pg_assert_same(1, preg_match('/' . preg_quote($raised, '/') . '\{[^}]*position:relative;z-index:2/', $plain), $raised . ' is raised over the row\'s link');
	}
	pg_assert_contains('.pf-replies .alert a:not(.btn){color:var(--bs-alert-link-color)}', $own, 'notice links in the replies are readable');
	// A reply: its rule, its body, a deeper reply's indent and the 44px
	// targets of its Reply, Share and Edit links.
	foreach (array('pf-reply', 'pf-reply-rule', 'pf-reply-body', 'pf-reply-actions') as $c) {
		pg_assert_true(isset($used[$c]), $c . ' is used');
		pg_assert_same(1, preg_match('/(^|\n)\.' . preg_quote($c, '/') . '\{/', $own), $c . ' has a rule of its own');
	}
	pg_assert_contains('.pf-reply[data-pg-comment-depth="2"]{', $own, 'a reply two deep is indented by the depth the server writes');
	pg_assert_contains('@media (min-width:768px){.pf-reply[data-pg-comment-depth="2"]{', $own, 'more from md');
	pg_assert_same(1, preg_match('/\.pf-reply-actions a\{[^}]*min-height:2\.75rem/', $own), 'a reply\'s links are 44px targets');
	pg_assert_contains('.pf-topic.pg-edit-host,', $own, 'a row with the moderators\' pencil makes room for it');
	// A guide card's pencil goes into the column around it: the card makes
	// room for it too.
	$card_lists = 0;
	foreach ($tpl['widgets'] as $key => $w) {
		$found = is_array($w['tree']) ? _test_forum_loop_parent($w['tree']) : null;
		foreach ($found !== null ? $found[1]['children'] : array() as $item) {
			$inner = array();
			foreach (_test_forum_nodes($item) as $n) {
				$inner = array_merge($inner, _test_forum_classes($n));
			}
			if (in_array('col', _test_forum_classes($item), true) && in_array('pf-card-link', $inner, true)) {
				$card_lists++;
			}
		}
	}
	pg_assert_true($card_lists >= 3, 'the guide card lists are found');
	pg_assert_contains('.pg-edit-host .pf-card-link{padding-inline-start:2.75rem}', $own, 'a guide card makes room for the pencil');
	// The topic page's aside stays in view only on a screen tall enough to
	// show all of it.
	pg_assert_contains('@media (min-width:992px) and (min-height:56rem){.pf-sticky{position:sticky;', $own, 'the aside is sticky only where it fits');
	pg_assert_false(strpos($own, '@media (min-width:992px){.pf-sticky') !== false, 'never sticky on a short screen');
	// The home page's numbers: two in a row on a phone, so a count of
	// thousands keeps inside its card.
	$home = json_encode(_test_forum_pages()['home']['tree']);
	pg_assert_false(strpos($home, '"cssClass":"col-4"') !== false, 'no three numbers in a row on a phone');
	pg_assert_same(2, substr_count($home, 'col-6 col-sm-4'), 'two numbers share a row on a phone');
	pg_assert_same(1, substr_count($home, 'col-12 col-sm-4'), 'the third takes the row below');

	// Outlined buttons carry no words; the language switcher is filled; a
	// record's first element is no grid row (the edit chip goes into it).
	foreach ($nodes as $n) {
		$classes = _test_forum_classes($n);
		foreach ($classes as $c) {
			if (strpos($c, 'btn-outline-') === 0) {
				pg_assert_same('', _test_forum_visible_text($n), 'an outlined button has no words: ' . implode(' ', $classes));
			}
		}
		if (isset($n['type'], $n['props']['componentType']) && $n['type'] === 'component' && $n['props']['componentType'] === 'language_switcher') {
			pg_assert_false(!empty($n['props']['outline']), 'the language switcher is not an outlined button');
		}
	}
	foreach ($tpl['widgets'] as $key => $w) {
		if (!is_array($w['tree']) || !isset($w['config']['regionType']) || $w['config']['regionType'] !== 'form_list_view') {
			continue;
		}
		$found = _test_forum_loop_parent($w['tree']);
		foreach ($found !== null ? $found[1]['children'] : array() as $item) {
			pg_assert_false(in_array('row', _test_forum_classes($item), true) || (isset($item['type']) && $item['type'] === 'row'),
				$key . ': a record\'s first element is not a row');
		}
	}
	// A list prints its page links after its rows: only the site search,
	// whose renderer fills it, has a slot for them.
	$slots = array();
	foreach (_test_forum_all_trees() as $name => $tree) {
		foreach (_test_forum_nodes($tree) as $n) {
			if (isset($n['props']['_bindings']['section']) && $n['props']['_bindings']['section'] === 'pagination') {
				$slots[] = $name;
			}
		}
	}
	pg_assert_same(array('widget site_search'), $slots, 'only the site search has a page links slot');
}

// Focus is an ink outline on every button, field, check box, page link and
// close button, on the main links and the underlined navs, and on the
// masthead's bare buttons: Bootstrap's half-clear shadow all but vanishes
// on the tint and in the dark theme.
function test_forum_focus_rings()
{
	$tpl = _test_forum_tpl();
	$own = _test_forum_own_css();
	pg_assert_same(1, preg_match('/(^|\n)body \.btn:focus-visible\{outline:2px solid var\(--bs-emphasis-color\);[^}]*box-shadow:none\}/', $own), 'every button shows its focus');
	pg_assert_same(1, preg_match('/(^|\n)body \.form-control:focus,body \.form-select:focus\{outline:2px solid var\(--bs-emphasis-color\)[^}]*\}/', $own), 'every field shows its focus');
	pg_assert_same(1, preg_match('/(^|\n)body \.form-check-input:focus-visible\{outline:2px solid var\(--bs-emphasis-color\)[^}]*\}/', $own), 'every check box shows its focus');
	pg_assert_same(1, preg_match('/(^|\n)body \.page-link:focus-visible,body \.btn-close:focus-visible\{outline:2px solid var\(--bs-emphasis-color\);[^}]*box-shadow:none\}/', $own), 'page links and the close button show their focus');
	pg_assert_true(_test_forum_specificity('body .btn:focus-visible') > _test_forum_specificity('.btn:focus-visible'), 'the ring outranks the theme rule');
	pg_assert_same(1, preg_match('/\.pf-navlink:focus-visible\{[^}]*outline:2px solid[^}]*\}/', $own), 'the main links show their focus');
	pg_assert_same(1, preg_match('/\.nav-underline \.nav-link:focus-visible\{[^}]*outline:2px solid[^}]*\}/', $own), 'the underlined navs show their focus');
	pg_assert_contains('.pf-tag:focus-visible{outline:2px solid', $own, 'a tag shows its focus');
	// The FAQ's accordion buttons: an inset ring, which the next item
	// cannot cover, in place of Bootstrap's faint shadow.
	pg_assert_same(1, preg_match('/(^|\n)body \.accordion-button:focus-visible\{outline:2px solid var\(--bs-emphasis-color\);outline-offset:-2px;box-shadow:none\}/', $own), 'an accordion button shows its focus');
	$accordions = 0;
	foreach (_test_forum_all_trees() as $where => $tree) {
		foreach (_test_forum_nodes($tree) as $n) {
			$accordions += in_array('accordion-button', _test_forum_classes($n), true) ? 1 : 0;
		}
	}
	pg_assert_true($accordions >= 12, 'the FAQ\'s accordion buttons are found');

	// Every nav link is a main link or sits in an underlined nav.
	$links = 0;
	foreach (_test_forum_all_trees() as $where => $tree) {
		foreach (_test_forum_nodes_in_context($tree) as $item) {
			$classes = _test_forum_classes($item[0]);
			if (!in_array('nav-link', $classes, true)) {
				continue;
			}
			$links++;
			pg_assert_true(in_array('pf-navlink', $classes, true) || in_array('nav-underline', $item[1], true), $where . ': a nav link has a focus ring of its own');
		}
	}
	pg_assert_true($links >= 10, 'nav links checked');

	// A button without a colour variant in a shared part sits in a part
	// whose own CSS draws its ring.
	$found = 0;
	foreach ($tpl['shared'] as $key => $s) {
		$root = array();
		foreach (_test_forum_classes($s['tree']) as $c) {
			if (strpos($c, 'pf-') === 0) {
				$root[] = $c;
			}
		}
		foreach (_test_forum_nodes($s['tree']) as $n) {
			$classes = _test_forum_classes($n);
			if (!in_array('btn', $classes, true) || preg_grep('/^btn-(primary|secondary|success|danger|warning|info|light|dark|link|outline-[a-z]+)$/', $classes)) {
				continue;
			}
			$found++;
			$covered = false;
			foreach ($root as $c) {
				$covered = $covered || strpos($own, '.' . $c . ' .btn:focus-visible') !== false;
			}
			pg_assert_true($covered, $key . ': a button without a variant has a focus ring (' . implode(' ', $classes) . ')');
		}
	}
	pg_assert_true($found >= 1, 'the masthead\'s menu button is checked');
}

// -- 18. e-mail colours and frames -------------------------------------------

// Every var() in an e-mail's inline style carries its own fallback, no
// e-mail sets capitals by CSS, and every frame stays light in the dark
// theme.
function test_forum_email_var_fallbacks()
{
	$tpl = _test_forum_tpl();
	$pages = _test_forum_pages();
	$trees = array($tpl['shared']['email_header']['tree'], $tpl['shared']['email_footer']['tree']);
	foreach (array_keys(pg_design_template_email_pages($tpl)) as $key) {
		$trees[] = $pages[$key]['tree'];
	}
	foreach ($tpl['widgets'] as $w) {
		if (strpos($w['page'], 'email_') === 0 && is_array($w['tree'])) {
			$trees[] = $w['tree'];
		}
	}
	$styles = 0;
	foreach ($trees as $tree) {
		foreach (_test_forum_nodes($tree) as $n) {
			$a = _test_forum_attrs($n);
			if (isset($a['style'])) {
				$styles++;
				pg_assert_same(0, preg_match('/var\(\s*--[\w-]+\s*\)/', $a['style']), 'var() fallback in ' . $a['style']);
				// A mail document is lang="en": CSS capitals would print a
				// Turkish i as a dotless I.
				pg_assert_same(0, preg_match('/text-transform\s*:\s*uppercase/', $a['style']), 'no CSS capitals in ' . $a['style']);
			}
			foreach (array('text-uppercase', 'pf-kicker', 'pf-label') as $c) {
				pg_assert_false(in_array($c, _test_forum_classes($n), true), 'no ' . $c . ' in an e-mail');
			}
		}
	}
	pg_assert_true($styles > 60, 'e-mail styles found');

	$frames = 0;
	foreach (array_keys(pg_design_template_email_pages($tpl)) as $key) {
		$frame = isset($pages[$key]['tree']['children'][0]) ? $pages[$key]['tree']['children'][0] : null;
		pg_assert_same(lang('E-mail Frame'), isset($frame['props']['_label']) ? $frame['props']['_label'] : null, $key . ' has the e-mail frame');
		pg_assert_same('light', _test_forum_attrs($frame)['data-bs-theme'] ?? null, $key . ': the frame is light');
		$frames++;
	}
	pg_assert_same(13, $frames, 'every e-mail page is checked');

	// A report's post reaches the moderators as text: it is what a member typed.
	foreach (_test_forum_all_trees() as $name => $tree) {
		foreach (_test_forum_nodes($tree) as $n) {
			if (isset($n['props']['_bindings']['href'])) {
				pg_assert_false(in_array($n['props']['_bindings']['href'], array('post', 'details', 'message', 'tags', 'version'), true), $name . ' links a typed value');
			}
			foreach (_test_forum_hrefs($n) as $href) {
				pg_assert_false(strpos($href, '^^post^^') !== false, $name . ' links ^^post^^');
			}
		}
	}
}

// -- 19. landmarks, headings and pictures ------------------------------------

// Landmarks are named and never nested; every page has one h1 where no
// starter widget draws its own layout, with no heading level skipped and no
// h2 said twice; nothing before the h1 is a heading; every name, label,
// description and jump link points at an element the page has; a list
// picture has an empty alt.
function test_forum_landmarks_and_headings()
{
	$tpl = _test_forum_tpl();
	$pages = _test_forum_pages();

	foreach ($pages as $key => $p) {
		$resolved = _test_forum_resolve($p['tree']);
		$items = _test_forum_nodes_in_context($resolved);
		$starter = false;
		$h1 = 0;
		$last = 0;
		$h2 = array();
		$ids = array();
		foreach ($items as $item) {
			$n = $item[0];
			if (isset($n['type']) && $n['type'] === 'widget' && !empty($n['props']['starter'])) {
				$starter = true;
			}
			if (!empty($n['props']['id'])) {
				$ids[$n['props']['id']] = true;
			}
			$tag = _test_forum_tag($n);
			// A complementary landmark is named, and never inside another.
			if ($tag === 'aside') {
				$a = _test_forum_attrs($n);
				pg_assert_true(isset($a['aria-label']) || isset($a['aria-labelledby']), $key . ': an aside is named');
				pg_assert_false(in_array('aside', $item[3], true), $key . ': no aside inside an aside');
			}
			if ($tag === 'nav') {
				$a = _test_forum_attrs($n);
				pg_assert_true(isset($a['aria-label']) || isset($a['aria-labelledby']), $key . ': a nav is named');
			}
			if (!preg_match('/^h([1-6])$/', $tag, $m) || array_intersect(array('record_not_found', 'no_records', 'no_filter_value'), $item[2])) {
				continue;
			}
			$level = (int) $m[1];
			$h1 += ($level === 1) ? 1 : 0;
			if (!$starter && strpos($key, 'email_') !== 0) {
				pg_assert_true($last > 0 || $level === 1, $key . ': the first heading is the h1, not h' . $level . ' ' . _test_forum_visible_text($n));
			}
			pg_assert_true($last === 0 || $level <= $last + 1, $key . ': no heading level skipped before ' . _test_forum_visible_text($n));
			$last = $level;
			if ($level === 2) {
				$text = _test_forum_visible_text($n);
				pg_assert_false($text !== '' && isset($h2[$text]), $key . ': the heading "' . $text . '" is used once');
				$h2[$text] = true;
			}
		}
		if ($starter) {
			pg_assert_true($h1 <= 1, $key . ' has at most one h1');
		} else {
			pg_assert_same(1, $h1, $key . ' has one h1');
		}

		// Every reference names an element of the page.
		foreach (_test_forum_nodes($resolved) as $n) {
			$a = _test_forum_attrs($n);
			foreach (array('aria-labelledby', 'aria-describedby', 'aria-controls', 'for') as $ref) {
				if (isset($a[$ref])) {
					pg_assert_true(isset($ids[$a[$ref]]), $key . ': ' . $ref . ' ' . $a[$ref] . ' is on the page');
				}
			}
			foreach (_test_forum_hrefs($n) as $href) {
				if (strlen($href) > 1 && $href[0] === '#') {
					pg_assert_true(isset($ids[substr($href, 1)]), $key . ': the jump link ' . $href . ' has its target');
				}
			}
			if ((isset($n['props']['contentType']) && $n['props']['contentType'] === 'image') || _test_forum_tag($n) === 'img') {
				pg_assert_true(array_key_exists('alt', $n['props']), $key . ': a picture has an alt');
			}
		}
		// The skip link lands on the main content.
		if (strpos($key, 'email_') !== 0) {
			pg_assert_true(isset($ids['main']), $key . ' has #main');
		}
	}

	// Nothing before the page's h1 is a heading: the masthead and the bar
	// come first in the source. The bar links distinct pages.
	foreach (array('masthead', 'staff_bar') as $key) {
		foreach (_test_forum_nodes(_test_forum_resolve($tpl['shared'][$key]['tree'])) as $n) {
			pg_assert_same(0, preg_match('/^h[1-6]$/', _test_forum_tag($n)), $key . ' holds no heading');
		}
	}
	pg_assert_same(0, preg_match('/"href":"[^"]*#/', json_encode($tpl['shared']['staff_bar']['tree'])), 'the staff bar has no # link');
	pg_assert_contains('"href":"#main"', json_encode($tpl['shared']['masthead']['tree']), 'the masthead skips to the main content');

	// A list picture has an empty alt: the name beside it says who it is.
	$pictures = 0;
	foreach ($tpl['widgets'] as $w) {
		if ($w['config']['regionType'] !== 'form_list_view' || !is_array($w['tree'])) {
			continue;
		}
		foreach (_test_forum_nodes_in_context($w['tree']) as $item) {
			$n = $item[0];
			if ((isset($n['props']['contentType']) && $n['props']['contentType'] === 'image') || _test_forum_tag($n) === 'img') {
				$pictures++;
				pg_assert_same('', isset($n['props']['alt']) ? $n['props']['alt'] : null, 'a list picture has an empty alt');
				pg_assert_false(isset($n['props']['_bindings']['alt']), 'a list picture binds no alt');
			}
		}
	}
	pg_assert_true($pictures >= 1, 'list pictures found');
}

// The sign-in, sign-up and reset forms sit in a band, the same distance
// under the masthead as the other pages.
function test_forum_sign_forms_sit_in_a_band()
{
	$found = 0;
	foreach (_test_forum_pages() as $key => $p) {
		foreach (_test_forum_nodes_in_context($p['tree']) as $item) {
			$n = $item[0];
			if (isset($n['type'], $n['props']['templateWidget']) && $n['type'] === 'shared_ref'
				&& in_array($n['props']['templateWidget'], array('login', 'register', 'forgot_password', 'set_password'), true)) {
				$found++;
				pg_assert_true(in_array('pf-band', $item[1], true), $key . ': the form sits in a band');
			}
		}
	}
	pg_assert_same(4, $found, 'the sign-in, sign-up, reset and set password forms are checked');
}

// -- 20. search sections ------------------------------------------------------

// Every part of a page the site search points at is marked once, on its own
// page, and a page the search leaves out marks none.
function test_forum_search_sections()
{
	$pages = _test_forum_pages();
	$source = (string) file_get_contents(_test_forum_file());
	preg_match_all("/'#([a-z0-9-]+)'\\s*=>\\s*array\\('\\1'/", $source, $m);
	pg_assert_true(count($m[1]) >= 15, 'search sections found');
	$marked = array();
	foreach ($pages as $key => $p) {
		foreach (_test_forum_nodes($p['tree']) as $n) {
			if (!empty($n['props']['searchSection'])) {
				pg_assert_true(!empty($n['props']['id']), $key . ': a search section has an anchor');
				pg_assert_false(isset($marked[$n['props']['id']]), $key . ': the search section ' . $n['props']['id'] . ' is marked once');
				$marked[$n['props']['id']] = $key;
				pg_assert_false(isset($p['search']) && $p['search'] === false, $key . ' is left out of the search, yet marks a part');
			}
		}
	}
	foreach ($m[1] as $id) {
		pg_assert_true(isset($marked[$id]), 'the search section #' . $id . ' is placed');
	}
	pg_assert_same('contact', isset($marked['contact-details']) ? $marked['contact-details'] : null, 'the contact details are found by their layer name');
	for ($n = 1; $n <= 13; $n++) {
		pg_assert_same('faq', isset($marked['pf-faq-' . $n . '-item']) ? $marked['pf-faq-' . $n . '-item'] : null, 'question ' . $n . ' of the FAQ is a search section');
	}
	pg_assert_same('home', $marked['boards'], 'the boards of the front page');
	pg_assert_same('board', $marked['all-boards'], 'the boards of the board page');
}

// -- 21. the moderators -------------------------------------------------------

// The dashboard counts what is waiting and lists it; its note says which
// folders a moderator needs and names the control panel's own words, in
// English and in Turkish; a hidden topic's row opens no page.
function test_forum_moderation()
{
	$tpl = _test_forum_tpl();
	$pages = _test_forum_pages();
	$tr = _test_forum_tr();
	$staff = _test_forum_resolve($pages['staff']['tree']);
	$placed = _test_forum_placed($staff);
	foreach (array('staff_count_open', 'staff_count_unanswered', 'staff_count_solved', 'staff_count_hidden', 'staff_count_reports', 'staff_count_guides',
		'staff_reports_waiting', 'staff_guides_waiting', 'staff_replies_waiting', 'staff_new_topics', 'staff_unanswered', 'staff_popular', 'staff_solved', 'staff_hidden') as $key) {
		pg_assert_true(in_array($key, $placed, true), 'the dashboard places ' . $key);
	}
	$w = $tpl['widgets'];
	pg_assert_same(array(_test_forum_topic_live(), array('field' => 'submitted_date_and_time', 'operator' => 'is greater than or equal to', 'value' => '', 'dynamic_value' => 'days ago', 'dynamic_value_attribute' => 7)),
		$w['staff_new_topics']['config']['filters'], 'new topics: the live ones of the last seven days');
	pg_assert_same(array('recent_views', 7), array($w['staff_popular']['config']['order_by_field'], $w['staff_popular']['config']['order_recent_days']), 'most viewed this week');
	pg_assert_true(_test_forum_has_row($w['staff_hidden']['config'], array('field' => 'status', 'operator' => 'is equal to', 'value' => lang('Hidden'), 'dynamic_value' => '')), 'the hidden topics');
	pg_assert_true(_test_forum_has_row($w['staff_reports_waiting']['config'], array('field' => 'status', 'operator' => 'is equal to', 'value' => lang('Open'), 'dynamic_value' => '')), 'the open reports');
	pg_assert_true(_test_forum_has_row($w['staff_guides_waiting']['config'], array('field' => 'status', 'operator' => 'is equal to', 'value' => lang('Awaiting review'), 'dynamic_value' => '')), 'the guides awaiting review');
	foreach (_test_forum_nodes($w['staff_hidden']['tree']) as $n) {
		pg_assert_false(isset($n['props']['_bindings']['href']) && $n['props']['_bindings']['href'] === 'form_item_view', 'a hidden topic\'s row opens no page that would not show it');
	}
	// Any list of topics that may hold a hidden one (no live rule, and no
	// fixed Status other than Hidden) links no row to the topic page, which
	// would say the topic is not available: the topics desk, whose ?status=
	// may be Hidden, the hidden topics, and the new topic's e-mail to the
	// moderators (sent while the topic is Open).
	$may_hide = array();
	foreach ($w as $key => $widget) {
		$cfg = $widget['config'];
		if (!_test_forum_is_view($cfg) || _test_forum_form_of($cfg) !== 'topic_form' || _test_forum_has_row($cfg, _test_forum_topic_live())) {
			continue;
		}
		$fixed = false;
		foreach (isset($cfg['filters']) ? $cfg['filters'] : array() as $row) {
			$fixed = $fixed || ($row['field'] === 'status' && $row['operator'] === 'is equal to' && $row['dynamic_value'] === '' && $row['value'] !== lang('Hidden'));
		}
		if ($fixed) {
			continue;
		}
		$may_hide[] = $key;
		foreach (_test_forum_nodes($widget['tree']) as $n) {
			pg_assert_false(isset($n['props']['_bindings']['href']) && $n['props']['_bindings']['href'] === 'form_item_view', $key . ': a row that may be hidden opens no topic page');
		}
	}
	sort($may_hide);
	pg_assert_same(array('email_topic_staff', 'staff_count_hidden', 'staff_hidden', 'staff_topics_list'), $may_hide, 'the topic lists that may hold a hidden topic');
	foreach (array('staff_docs_waiting', 'staff_docs_in_review', 'staff_docs_changes', 'staff_docs_published', 'staff_docs_all') as $key) {
		pg_assert_same('staff_docs', $w[$key]['page'], $key . ' is on the docs desk');
	}
	foreach (array('staff_reports_open', 'staff_reports_resolved', 'staff_reports_dismissed', 'staff_reports_all') as $key) {
		pg_assert_same('staff_reports', $w[$key]['page'], $key . ' is on the reported posts');
		pg_assert_same('{{tab:staff_report}}', $w[$key]['config']['detail_page_id'], $key . ' opens the report\'s page');
	}

	// The shortcuts: the panel's Comments screen and its submitted forms.
	$json = json_encode($pages['staff']['tree'], JSON_UNESCAPED_SLASHES);
	foreach (array('/view_comments.php', '/view_submitted_forms.php', '/welcome.php') as $screen) {
		pg_assert_contains($screen . '"', $json, 'the dashboard opens ' . $screen);
	}

	// How moderation works.
	$note = '';
	foreach (_test_forum_nodes($pages['staff']['tree']) as $n) {
		if (_test_forum_tag($n) === 'li' && isset($n['props']['_label']) && $n['props']['_label'] === lang('Note') && isset($n['props']['text'])) {
			$note .= ' ' . $n['props']['text'];
		}
	}
	pg_assert_true(strlen($note) > 2000, 'the note is found');
	foreach (array('private', 'registration', 'public', 'Content and Forms', 'Reach the data submitted through forms', 'Users',
		'Hidden', 'Solved', 'Pinned', 'Announcement', 'Comments', 'doc_order', 'two digits', 'Update Search Index', 'profile',
		'first and last name', 'Member', 'name box', 'My Profile', 'Hide from the visitor (staff only)', 'Featured', 'Stop new replies',
		'Latest replies', 'Replies awaiting approval') as $words) {
		pg_assert_contains($words, $note, 'the note says ' . $words);
	}
	// A member's reply is signed with the profile's name, never the login
	// user name (pg_comment_member_name()); the note says no other.
	foreach (array('user name', 'username') as $words) {
		pg_assert_false(stripos($note, $words) !== false, 'the note does not say ' . $words);
	}
	// Every field the note says never to rename is a field of a form.
	pg_assert_same(1, preg_match('/fields named ([a-z_, ]+) or ([a-z_]+), nor/', $note, $m), 'the note names the fields');
	$named = array_merge(array_map('trim', explode(',', $m[1])), array($m[2]));
	$fields = array_merge(_test_forum_controls('topic_form'), _test_forum_controls('doc_form'), _test_forum_controls('report_form'));
	foreach ($named as $field) {
		pg_assert_true(isset($fields[$field]), 'the note names a field of a form: ' . $field);
	}
	// In Turkish, the note names the panel in the panel's own words.
	$turkish = '';
	foreach (_test_forum_nodes($pages['staff']['tree']) as $n) {
		if (_test_forum_tag($n) === 'li' && isset($n['props']['_label']) && $n['props']['_label'] === lang('Note') && isset($tr[$n['props']['text']])) {
			$turkish .= ' ' . $tr[$n['props']['text']];
		}
	}
	foreach (array('Content and Forms', 'Reach the data submitted through forms', 'Update Search Index', 'Comments', 'Users', 'My Profile', 'Featured') as $label) {
		pg_assert_true(isset($tr[$label]) && mb_stripos($turkish, $tr[$label], 0, 'UTF-8') !== false, 'the Turkish note says ' . (isset($tr[$label]) ? $tr[$label] : $label));
	}
}

// -- 22. Turkish ----------------------------------------------------------------

// Every text has a Turkish value; the answers of every pick list stay
// apart in Turkish (a filter compares the stored word); a board's, a
// section's and a tag's name go into an address whole, in both languages;
// every page has a plain Turkish address of its own.
function test_forum_turkish()
{
	$tr = _test_forum_tr();
	$literals = _test_forum_lang_literals();
	pg_assert_true(count($literals) > 900, 'lang() literals found');
	$missing = array();
	foreach ($literals as $key) {
		if (!isset($tr[$key]) || trim($tr[$key]) === '') {
			$missing[] = $key;
		}
	}
	pg_assert_same(array(), $missing, 'every literal has a Turkish value');

	foreach (array('board' => array_values(_test_forum_boards()), 'kind' => _test_forum_kinds(), 'topic status' => _test_forum_topic_statuses(),
		'section' => array_values(_test_forum_sections()), 'desk status' => _test_forum_doc_statuses(), 'reason' => _test_forum_report_reasons(),
		'report status' => _test_forum_report_statuses(), 'yes or no' => _test_forum_yes_no()) as $list => $values) {
		$turkish = array();
		foreach ($values as $value) {
			$turkish[] = mb_strtolower(isset($tr[$value]) ? $tr[$value] : $value, 'UTF-8');
		}
		pg_assert_same(count($values), count(array_unique($turkish)), 'the ' . $list . ' answers differ in Turkish');
	}

	$tpl = _test_forum_tpl();
	$json = json_encode(array($tpl['pages'], $tpl['widgets'], $tpl['shared']), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	preg_match_all('/\{\{page:tag\}\}\?tag=([^"#&]+)/', $json, $m);
	$names = array_merge(array_values(_test_forum_boards()), array_values(_test_forum_sections()), array_map('rawurldecode', $m[1]));
	foreach ($names as $name) {
		foreach (array($name, isset($tr[$name]) ? $tr[$name] : $name) as $value) {
			pg_assert_same($value, pg_sw_url_param_value(array('x' => $value), 'x'), 'a name goes into an address whole: ' . $value);
		}
	}

	// Turkish words that mean something else in this template or in the
	// panel: haber (news; the magazine's rule too), bildirim (the panel's
	// notifications; a report is a şikâyet, while geri bildirim is feedback
	// and the verb bildir stays for telling the moderators), a bare rehber
	// for the template's own team list (a rehber is a guide in the docs;
	// the shared staff directory keys keep theirs), and "açılan" for a view
	// (a topic is açılan when it is started).
	foreach ($literals as $key) {
		$value = isset($tr[$key]) ? $tr[$key] : '';
		pg_assert_same(0, preg_match('/haber/iu', $value), 'no "haber": ' . $key);
		if (preg_match('/report/i', $key)) {
			pg_assert_same(0, preg_match('/bildirim/iu', preg_replace('/geri bildirim/iu', '', $value)), 'a report is no notification: ' . $key);
		}
		if (preg_match('/\b(viewed|views?)\b/i', $key)) {
			pg_assert_same(0, preg_match('/açılan/u', $value), 'a view is no start: ' . $key);
		}
		if (preg_match('/directory/i', $key) && preg_match('/team/i', $key)) {
			pg_assert_same(0, preg_match('/(^|[^a-zçğıöşü])rehber/iu', preg_replace('/personel rehber/iu', '', $value)), 'the team list is no guide: ' . $key);
		}
	}
	// lang('Reply') is a verb in Turkish (Yanıtla): only the link that
	// answers a post says it, never a comment label (the platform would
	// print "Yanıtla ekle").
	$verbs = 0;
	foreach (_test_forum_all_nodes() as $n) {
		if (isset($n['props']['text']) && $n['props']['text'] === lang('Reply')) {
			$verbs++;
			pg_assert_same('comment_reply', isset($n['props']['_bindings']['action']) ? $n['props']['_bindings']['action'] : null, 'Reply answers a post');
		}
	}
	pg_assert_true($verbs >= 2, 'the reply links say Reply');
	foreach (_test_forum_pages() as $key => $p) {
		pg_assert_false(isset($p['comments']['label']) && $p['comments']['label'] === lang('Reply'), $key . ': no comment label is the verb');
	}

	$seen = array();
	foreach (_test_forum_pages() as $key => $p) {
		$slug = isset($tr[$p['name']]) ? $tr[$p['name']] : $p['name'];
		pg_assert_same(1, preg_match('/^[a-z0-9-]+$/', $slug), $key . ' Turkish address is plain: ' . $slug);
		pg_assert_false(isset($seen[$slug]), $key . ' Turkish address is its own: ' . $slug);
		$seen[$slug] = true;
	}
}

// -- 23. the blog -------------------------------------------------------------

// The blog every template carries, in the forum's look: the blog page with
// every post and a search, the post with its comments, and the moderators'
// page that writes a post. Its links from the masthead, the footer, the
// staff bar and the dashboard.
function test_forum_blog_pages()
{
	$tpl = _test_forum_tpl();
	$pages = _test_forum_pages();
	foreach (array('blog' => 'public', 'blog_post' => 'public', 'blog_new' => 'private') as $key => $folder) {
		pg_assert_true(isset($pages[$key]), $key . ' exists');
		pg_assert_same($folder, isset($pages[$key]) ? $pages[$key]['folder'] : null, $key . ' folder');
	}
	// The blog is a page of the site search and the sitemap; a bare post
	// address is "not found", so its posts reach the sitemap by the lists.
	pg_assert_false(isset($pages['blog']['search']) || isset($pages['blog']['sitemap']) || isset($pages['blog']['noindex']), 'the blog is searched and indexed');
	pg_assert_same(false, $pages['blog_post']['sitemap'], 'a post page stays out of the sitemap');
	pg_assert_false(isset($pages['blog_post']['noindex']), 'a post is indexed');
	foreach (array('search' => false, 'sitemap' => false, 'noindex' => true) as $setting => $value) {
		pg_assert_same($value, $pages['blog_new'][$setting], 'blog_new ' . $setting);
	}
	pg_assert_contains('"templateShared":"staff_bar"', json_encode($pages['blog_new']['tree']), 'blog_new has the moderators\' bar');

	// What each page places, in order.
	$placed = function ($key) use ($pages) {
		return _test_forum_placed(_test_forum_resolve($pages[$key]['tree']));
	};
	$lists = function ($key) use ($tpl, $placed) {
		$out = array();
		foreach ($placed($key) as $w) {
			if (in_array($tpl['widgets'][$w]['config']['regionType'], array('form_list_view', 'form_item_view', 'comments', 'custom_form'), true)) {
				$out[] = $w;
			}
		}
		return $out;
	};
	pg_assert_same(array('blog_list'), $lists('blog'), 'the blog lists every post: its first list, so its feed');
	pg_assert_same(array('blog_post', 'post_comments'), $lists('blog_post'), 'the post, then its comments');
	pg_assert_same(array('blog_form'), $lists('blog_new'), 'the form on its page');
	$home = $placed('home');
	pg_assert_true(in_array('home_posts', $home, true), 'home shows the newest posts');
	pg_assert_true(array_search('home_guides', $home, true) < array_search('home_posts', $home, true), 'after the featured guides');
	pg_assert_same('home_count_topics', $lists('home')[0], 'the front page\'s feed stays every live topic');

	// Home's posts sit in a band that leaves while there is none, under a
	// heading that links the blog.
	$band = null;
	foreach (_test_forum_nodes_in_context(_test_forum_resolve($pages['home']['tree'])) as $item) {
		if (isset($item[0]['type']) && $item[0]['type'] === 'widget' && $item[0]['props']['_widget'] === 'home_posts') {
			$band = $item[1];
		}
	}
	pg_assert_true(is_array($band) && in_array('pf-vanish', $band, true), 'home_posts sits in a band that leaves while it is empty');
	pg_assert_contains(json_encode(lang('From the blog'), JSON_UNESCAPED_UNICODE), json_encode($pages['home']['tree'], JSON_UNESCAPED_UNICODE), 'under its heading');
	pg_assert_contains('"href":"{{page:blog}}"', json_encode($pages['home']['tree'], JSON_UNESCAPED_SLASHES), 'which links the blog');

	// The post and its comments in the main column, the comments in
	// .pf-replies (left out of a print); a named side column beside them.
	$box = null;
	foreach (_test_forum_nodes_in_context($pages['blog_post']['tree']) as $item) {
		if (isset($item[0]['props']['templateWidget']) && $item[0]['props']['templateWidget'] === 'post_comments') {
			$box = $item[1];
		}
	}
	pg_assert_true(is_array($box) && in_array('pf-replies', $box, true) && in_array('d-print-none', $box, true), 'the comments sit in .pf-replies, out of a print');
	foreach (array('blog', 'blog_post') as $key) {
		pg_assert_contains('"aria-label","value":' . json_encode(lang('More from the community'), JSON_UNESCAPED_UNICODE), json_encode($pages[$key]['tree'], JSON_UNESCAPED_UNICODE), $key . ' has its named side column');
	}

	// The links: the masthead's bar and drawer and the footer link the blog;
	// the staff bar and the dashboard the page that writes a post.
	pg_assert_same(2, substr_count(json_encode($tpl['shared']['masthead']['tree']), '"{{page:blog}}"'), 'the masthead links the blog in its bar and its drawer');
	pg_assert_same(1, substr_count(json_encode($tpl['shared']['footer']['tree']), '"{{page:blog}}"'), 'the footer links the blog');
	pg_assert_contains('"{{page:blog_new}}"', json_encode($tpl['shared']['staff_bar']['tree']), 'the staff bar links New Blog Post');
	pg_assert_contains('"{{page:blog_new}}"', json_encode($pages['staff']['tree']), 'the dashboard has its shortcut');
	pg_assert_contains(json_encode(lang('New Blog Post'), JSON_UNESCAPED_UNICODE), json_encode($pages['staff']['tree'], JSON_UNESCAPED_UNICODE), 'named New Blog Post');
	// The followers' e-mail is the one a post's comments go by.
	pg_assert_contains(json_encode(lang('Something new was written on a page you follow. You can read it below and answer it on the page.'), JSON_UNESCAPED_UNICODE),
		json_encode($pages['email_comment']['tree'], JSON_UNESCAPED_UNICODE), 'the comment e-mail says it is a page they follow');
}

// The Blog Posts form: a collection the moderators fill, its fields with
// their roles, the posts it opens with and the cover a shared post shows.
function test_forum_blog_form()
{
	$tpl = _test_forum_tpl();
	$pages = _test_forum_pages();
	$form = $pages['blog_new']['form'];
	pg_assert_same(lang('Blog Posts'), $form['form_name'], 'the form every template carries');
	pg_assert_same(1, $form['collection'], 'a collection');
	pg_assert_same(lang('The post is published.'), $form['confirmation_message'], 'its confirmation');
	pg_assert_same('{{tab:blog}}', $form['confirmation_page_id'], 'sent, it opens the blog');
	pg_assert_same('cover_image', $form['share_image_field'], 'the cover is the picture a shared post shows');
	pg_assert_same('field:byline', $pages['doc_new']['form']['schema_author'] ?? null, 'a guide\'s structured-data author is the byline the page shows');
	pg_assert_false(isset($form['notify_page_id']) || isset($form['confirm_page_id']), 'a post sends no e-mail');

	$w = $tpl['widgets']['blog_form'];
	pg_assert_same(array('blog_new', 'custom_form', 'page'), array($w['page'], $w['config']['regionType'], $w['config']['form_source']), 'the form widget of its page');
	$c = _test_forum_controls('blog_form');
	pg_assert_same(array('title', 'summary', 'cover_image', 'content'), array_keys($c), 'the Blog Posts fields, in order');
	pg_assert_same(array('text box', true, 'title', 150), array($c['title']['type'], $c['title']['required'], $c['title']['rss_field'], $c['title']['maxlength']), 'title');
	pg_assert_same(array('text area', true, 'description'), array($c['summary']['type'], $c['summary']['required'], $c['summary']['rss_field']), 'summary');
	pg_assert_same(array('file upload', false, 'media', '{{folder:public}}'), array($c['cover_image']['type'], $c['cover_image']['required'], $c['cover_image']['rss_field'], _test_forum_upload_folder('blog_form', 'cover_image')), 'the cover, kept in the public folder');
	pg_assert_same('image', _test_forum_control($w['tree'], 'cover_image')['props']['_cf']['kind'] ?? null, 'the cover takes pictures only');
	pg_assert_same(array('text area', true, true), array($c['content']['type'], $c['content']['required'], $c['content']['wysiwyg']), 'the text is required rich text, like a topic\'s');
	pg_assert_contains('"submit"', json_encode($w['tree']), 'a send button');

	// The posts it opens with: four, every value a field of the form, the
	// text as the rich-text field stores it, each with a cover of its own.
	$samples = _test_forum_samples('blog_new');
	$tr = _test_forum_tr();
	pg_assert_same(4, count($samples), 'four sample posts');
	$titles = array();
	foreach ($samples as $i => $r) {
		pg_assert_same(array('title', 'summary', 'cover_image', 'content'), array_keys($r), 'post ' . $i . ' fills every field');
		foreach ($c as $name => $control) {
			if ($control['required']) {
				pg_assert_true(isset($r[$name]) && $r[$name] !== '', 'post ' . $i . ' fills ' . $name);
			}
		}
		pg_assert_false(isset($titles[$r['title']]), 'post ' . $i . ' has a title of its own');
		$titles[$r['title']] = true;
		pg_assert_true(mb_strlen($r['title'], 'UTF-8') <= 150, 'post ' . $i . ' title fits');
		pg_assert_same('https://picsum.photos/seed/pinegrap-forum-post-' . ($i + 1) . '/1200/675.jpg', $r['cover_image'], 'post ' . $i . ' cover');
		pg_assert_true(isset($tr[$r['title']], $tr[$r['summary']]), 'post ' . $i . ' title and summary have Turkish values');
		pg_assert_same(0, strpos($r['content'], '<p>'), 'post ' . $i . ' starts with a paragraph');
		pg_assert_same(0, preg_match('~<(?!/?(p|h2|ul|ol|li|pre|code)>)~', $r['content']), 'post ' . $i . ' has no other markup (escaped words)');
		$parts = _test_forum_rich_parts($r['content']);
		pg_assert_true(count($parts) >= 3, 'post ' . $i . ' has a text');
		foreach ($parts as $part) {
			pg_assert_true(isset($tr[$part]), 'post ' . $i . ' text has a Turkish value: ' . $part);
		}
	}
	// The round-up names the sample guides by their own titles.
	$guides = array();
	foreach (_test_forum_samples('doc_new') as $g) {
		$guides[] = $g['title'];
	}
	preg_match_all('~<li>(.*?)</li>~s', $samples[2]['content'], $m);
	pg_assert_true(count($m[1]) === 4 && !array_diff(array_map('htmlspecialchars_decode', $m[1]), $guides), 'the round-up lists four sample guides');
}

// The blog's lists and its post: every post, the newest first, each card
// opening the post; the post anybody may read, with the heading of its
// comments while it shows one.
function test_forum_blog_widgets()
{
	$tpl = _test_forum_tpl();
	$w = $tpl['widgets'];
	$base = array('regionType' => 'form_list_view', 'custom_form_page_id' => '{{tab:blog_new}}', 'detail_page_id' => '{{tab:blog_post}}',
		'order_by_field' => 'submitted_date_and_time', 'order_by_direction' => 'DESC');
	foreach (array('home_posts' => array('home', 3, 3, false), 'blog_list' => array('blog', 10, 0, true)) as $key => $want) {
		$cfg = $w[$key]['config'];
		pg_assert_same($want[0], $w[$key]['page'], $key . ' page');
		pg_assert_same(lang('form-list'), $w[$key]['slug'], $key . ' slug');
		pg_assert_same($base, array_intersect_key($cfg, $base), $key . ': the posts, the newest first, each opening its page');
		pg_assert_same(array($want[1], $want[2]), array($cfg['items_per_page'], $cfg['max_results']), $key . ' how many');
		pg_assert_false(isset($cfg['filters']), $key . ': every post is public');
		pg_assert_same($want[3], !empty($cfg['search_enabled']), $key . ' search');
		pg_assert_true(isset($cfg['empty_message']) && $cfg['empty_message'] !== '', $key . ' says so while there is none');
		// The cards sit in a list, so the search and the page links stand
		// before and after it, not in the grid as columns.
		$found = _test_forum_loop_parent($w[$key]['tree']);
		pg_assert_true($found !== null && _test_forum_tag($found[0]) === 'ul' && in_array('row', _test_forum_classes($found[0]), true), $key . ': a list of cards in a grid');
		$card = ($found !== null && $found[1]['children']) ? $found[1]['children'][0] : null;
		pg_assert_same('li', _test_forum_tag($card), $key . ': one card a list item');
		$json = json_encode($w[$key]['tree']);
		foreach (array('"text":"title","href":"form_item_view"', '"src":"cover_image"', '"text":"summary"', '"text":"submitted_date_and_time"') as $binding) {
			pg_assert_contains($binding, $json, $key . ' binds ' . $binding);
		}
	}
	pg_assert_same(array('title', 'summary', 'content'), $w['blog_list']['config']['search_fields'], 'the blog searches the title, the summary and the text');
	pg_assert_same(lang('No posts found. Try other words.'), $w['blog_list']['config']['empty_message'], 'a search that finds nothing says so');

	$cfg = $w['blog_post']['config'];
	pg_assert_same('blog_post', $w['blog_post']['page'], 'the post view\'s page');
	pg_assert_same(array('form_item_view', '{{tab:blog_new}}', 'public', 'title'), array($cfg['regionType'], $cfg['custom_form_page_id'], $cfg['access_control'], $cfg['title_field']), 'the post: public, its title the page\'s');
	pg_assert_false(isset($cfg['filters']), 'every post shows');
	pg_assert_true(isset($cfg['not_found_message']) && $cfg['not_found_message'] !== '', 'a missing post says so');
	$heads = array();
	foreach (_test_forum_nodes_in_context($w['blog_post']['tree']) as $item) {
		if (preg_match('/^h[1-6]$/', _test_forum_tag($item[0]))) {
			$bound = isset($item[0]['props']['_bindings']['text']) ? $item[0]['props']['_bindings']['text'] : '';
			$heads[] = _test_forum_tag($item[0]) . ' ' . ($bound !== '' ? '^' . $bound : $item[0]['props']['text']) . ' ' . implode(',', $item[2]);
		}
	}
	pg_assert_same(array('h1 ' . lang('Post not found') . ' record_not_found', 'h1 ^title record_found', 'h2 ' . lang('Comments') . ' record_found'), $heads, 'the post\'s h1 and the heading of its comments, or the missing post\'s h1');
	$json = json_encode($w['blog_post']['tree']);
	foreach (array('"summary"', '"submitter_name"', '"submitted_date_and_time"', '"cover_image"', '"content"', '"__edit_url"', '"can_edit"') as $token) {
		pg_assert_contains($token, $json, 'the post binds ' . $token);
	}
	pg_assert_contains('pf-post pf-measure', $json, 'the text in the template\'s box, at a reading measure');
}
