<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Pinegrap AI's post tools (includes/workspace/ai_posts.php): the
 * homes of a site of each kind, the shape a post is read in, a draft that is
 * never live, the refusals, the card under the answer and a document
 * card's "Save as a draft post".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/auth.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_parity.php');

// A blog's fields as api_form_fields_present() gives them.
function workspace_ai_posts_test_fields()
{
	return array(
		array('name' => 'title', 'label' => 'Title', 'type' => 'text box', 'role' => 'title', 'required' => true, 'rich_text' => false, 'options' => array()),
		array('name' => 'body', 'label' => 'Body', 'type' => 'text area', 'role' => null, 'required' => false, 'rich_text' => true, 'options' => array()),
		array('name' => 'cover', 'label' => 'Cover', 'type' => 'file upload', 'role' => 'cover', 'required' => false, 'rich_text' => false, 'options' => array()),
		array('name' => 'date', 'label' => 'Date', 'type' => 'date', 'role' => null, 'required' => false, 'rich_text' => false, 'options' => array()),
		array('name' => 'tags', 'label' => 'Tags', 'type' => 'check box', 'role' => null, 'required' => false, 'rich_text' => false, 'options' => array(
			array('value' => 'news', 'publishes' => null),
			array('value' => 'guides', 'publishes' => null),
		)),
		array('name' => 'status', 'label' => 'Status', 'type' => 'pick list', 'role' => 'status', 'required' => false, 'rich_text' => false, 'options' => array(
			array('value' => 'Published', 'publishes' => true),
			array('value' => 'Draft', 'publishes' => false),
		)),
	);
}

// A site of the older kind (a form shown by a form item view page), one made
// in the Page Design Studio (the blog form, a collection, a plain form with a
// record page), and a form no page shows.
function test_ws_ai_posts_home_kinds()
{
	pg_assert_same('blog', ws_ai_posts_home_kind(12, 12, false, false), 'the blog form is a home before a page shows it');
	pg_assert_same('blog', ws_ai_posts_home_kind(12, 12, true, true), 'the blog form is a blog, collection or not');
	pg_assert_same('collection', ws_ai_posts_home_kind(14, 12, true, true), 'a collection with a record page');
	pg_assert_same('form', ws_ai_posts_home_kind(15, 12, false, true), 'a plain form with a record page (the older kind, or the Studio)');
	pg_assert_same('', ws_ai_posts_home_kind(16, 12, true, false), 'a collection no page shows is no home');
	pg_assert_same('', ws_ai_posts_home_kind(17, 0, false, false), 'a contact form is no home');
	pg_assert_same('', ws_ai_posts_home_kind(0, 0, false, false), 'no blog form: page 0 is never the blog');
}

function test_ws_ai_posts_home_present()
{
	$home = ws_ai_posts_home_present(array('page_id' => 12, 'name' => 'Blog', 'posts' => 7), 'blog', 'studio', workspace_ai_posts_test_fields());

	pg_assert_same(12, $home['home']);
	pg_assert_same('Blog', $home['name']);
	pg_assert_same('blog', $home['kind']);
	pg_assert_same('studio', $home['page']);
	pg_assert_same(7, $home['posts']);
	pg_assert_true($home['has_status'], 'the Status field is told');
	pg_assert_true($home['has_date'], 'a date field is told');
	pg_assert_same(6, count($home['fields']));
	pg_assert_same('title', $home['fields'][0]['role']);
	pg_assert_true($home['fields'][1]['rich_text'], 'the body is rich text');
	pg_assert_same(array('Published', 'Draft'), $home['fields'][5]['options']);

	$letters = array();

	foreach (range('A', 'Z') as $letter) {
		$letters[] = array('value' => $letter, 'publishes' => null);
	}

	$classic = ws_ai_posts_home_present(array('page_id' => 30, 'name' => 'News'), 'form', 'classic', array(
		array('name' => 'Subject', 'label' => str_repeat('L', 120), 'type' => 'text box', 'role' => null, 'options' => array()),
		array('name' => 'info1', 'label' => '', 'type' => 'information', 'role' => null, 'options' => array()),
		array('name' => 'letter', 'label' => 'Letter', 'type' => 'pick list', 'role' => null, 'options' => $letters),
	));

	pg_assert_same(2, count($classic['fields']), 'an information field takes no answer and is left out');
	pg_assert_same(80, mb_strlen($classic['fields'][0]['label']), 'a long label is cut');
	pg_assert_same(WS_AI_POSTS_OPTIONS_MAX, count($classic['fields'][1]['options']));
	pg_assert_same(26 - WS_AI_POSTS_OPTIONS_MAX, $classic['fields'][1]['more_options']);

	pg_assert_same('classic', $classic['page']);
	pg_assert_false($classic['has_status'], 'no Status field on a form of the older kind');
	pg_assert_false($classic['has_date']);
	pg_assert_false(isset($classic['fields'][0]['role']), 'no role is left out');
}

// A field left out starts as "New post" starts it, with its default value or
// its marked options; one sent empty stays empty.
function test_ws_ai_posts_draft_starts_as_new_post()
{
	$fields = array(
		array('name' => 'title', 'type' => 'text box', 'role' => 'title', 'default_value' => '', 'options' => array()),
		array('name' => 'status', 'type' => 'pick list', 'role' => 'status', 'default_value' => 'Live', 'options' => array(
			array('value' => 'Live', 'selected' => true, 'publishes' => true), array('value' => 'Draft', 'selected' => false, 'publishes' => false))),
		array('name' => 'arrival', 'type' => 'pick list', 'default_value' => 'Yes', 'options' => array(array('value' => 'Yes', 'selected' => false), array('value' => 'No', 'selected' => false))),
		array('name' => 'tags', 'type' => 'check box', 'default_value' => '', 'options' => array(array('value' => 'a', 'selected' => true), array('value' => 'b', 'selected' => false), array('value' => 'c', 'selected' => true))),
		array('name' => 'day', 'type' => 'date', 'format' => 'YYYY-MM-DD', 'default_value' => '05.06.2026', 'options' => array()),
		array('name' => 'info', 'type' => 'information', 'default_value' => 'x', 'options' => array()),
	);
	$sent = function ($values) use ($fields) {
		$out = array();

		foreach (ws_ai_posts_draft_input(9, $values, $fields)['values'] as $item) {
			$out[] = $item['name'] . '=' . $item['value'];
		}

		sort($out);

		return $out;
	};

	pg_assert_same(array('arrival=Yes', 'status=Draft', 'tags=a', 'tags=c', 'title=T'), $sent(array('title' => 'T')));
	pg_assert_same(array('arrival=No', 'status=Draft', 'tags=', 'title=T'), $sent(array('title' => 'T', 'arrival' => 'No', 'tags' => '')));
}

// Two homes or more: the assistant asks which; none: it says where a blog is
// made and makes none.
function test_ws_ai_posts_homes_note()
{
	pg_assert_contains('Make none yourself', ws_ai_posts_homes_note(0));
	pg_assert_contains('Page Design Studio', ws_ai_posts_homes_note(0));
	pg_assert_contains('read_posts', ws_ai_posts_homes_note(1));
	pg_assert_contains('ask which one', ws_ai_posts_homes_note(2));
	pg_assert_contains('do not draft', ws_ai_posts_homes_note(3));
}

function test_ws_ai_posts_body_shape()
{
	$html = '<h2>Why it <em>matters</em></h2><p>One two three.</p><h3>Steps</h3><ul><li>Four</li></ul><p><img src="/a.jpg"> <a href="/x">five</a></p>';
	$shape = ws_ai_posts_body_shape($html);

	pg_assert_same(array('h2: Why it matters', 'h3: Steps'), $shape['headings']);
	pg_assert_same(2, $shape['paragraphs']);
	pg_assert_same(1, $shape['pictures']);
	pg_assert_same(1, $shape['links']);
	pg_assert_same(1, $shape['lists']);
	pg_assert_same(9, $shape['words'], 'headings and text, words split by the tags');
	pg_assert_same(0, ws_ai_posts_body_shape('')['words']);
}

function test_ws_ai_posts_post_present()
{
	$long = str_repeat('a', WS_AI_POSTS_VALUE_MAX + 50);
	$post = ws_ai_posts_post_present(array(
		'id'           => 41,
		'submitted_at' => '2026-12-01T10:00:00Z',
		'url'          => 'https://example.com/blog/first',
		'values'       => array(
			array('name' => 'title', 'value' => 'First post'),
			array('name' => 'body', 'value' => '<h2>Intro</h2><p>Hello there.</p>'),
			array('name' => 'cover', 'value' => 'cover.jpg', 'url' => 'https://example.com/cover.jpg'),
			array('name' => 'tags', 'value' => 'news'),
			array('name' => 'tags', 'value' => 'guides'),
			array('name' => 'summary', 'value' => $long),
		),
	), workspace_ai_posts_test_fields());

	pg_assert_same(41, $post['id']);
	pg_assert_same('https://example.com/blog/first', $post['url']);
	pg_assert_same('First post', $post['values']['title']);
	pg_assert_same(array('h2: Intro'), $post['values']['body']['headings'], 'the body is read as its shape');
	pg_assert_false(isset($post['values']['body']['html']), 'never the whole body');
	pg_assert_same(array('picture' => 'https://example.com/cover.jpg'), $post['values']['cover']);
	pg_assert_same(array('news', 'guides'), $post['values']['tags'], 'a choice per item, kept as a list');
	pg_assert_same(WS_AI_POSTS_VALUE_MAX + 1, mb_strlen($post['values']['summary']), 'a long value is cut');
}

// A post tool's route runs as Pinegrap AI's key; a panel request that had no
// application has none again after it, or the rest of the request would be
// read as an API call (a talk and a direct message refuse one).
function test_ws_ai_posts_route_leaves_no_application()
{
	$before = api_current_app();
	$caller = array('app' => array('id' => 5, 'name' => 'Pinegrap AI', 'api_key' => 'k'), 'scopes' => array('forms:read'), 'owner' => array('id' => 1, 'username' => 'ada', 'role' => 0));

	try {
		api_current_app(false);
		pg_assert_same(null, api_current_app(), 'the application can be taken away');

		// Refused by the route's own input check, before any query.
		$done = ws_ai_posts_route_run('forms.submissions', array('id' => 12), array('limit' => 'many'), $caller);
		pg_assert_true(($done['status'] >= 400) && ($done['status'] < 500), 'the route ran and was refused');
		pg_assert_same(null, api_current_app(), 'a panel request has no application after it');

		api_current_app(array('id' => 9));
		ws_ai_posts_route_run('forms.submissions', array('id' => 12), array('limit' => 'many'), $caller);
		pg_assert_same(array('id' => 9), api_current_app(), 'an API request keeps its own');
	} finally {
		api_current_app(($before === null) ? false : $before);
	}
}

// A draft is saved for later and holds the Status option that does not
// publish, whatever the model sent.
function test_ws_ai_posts_draft_never_live()
{
	$input = ws_ai_posts_draft_input(12, array('title' => 'New', 'body' => '<p>Text</p>', 'status' => 'Published', 'tags' => array('news', 'guides'), 'cover' => '88'), workspace_ai_posts_test_fields());

	pg_assert_true(is_array($input));
	pg_assert_same(false, $input['complete'], 'saved for later');
	pg_assert_same(12, $input['id']);

	$status = array();
	$tags = array();
	$cover = null;

	foreach ($input['values'] as $item) {
		if ($item['name'] === 'status') {
			$status[] = $item['value'];
		}

		if ($item['name'] === 'tags') {
			$tags[] = $item['value'];
		}

		if ($item['name'] === 'cover') {
			$cover = $item;
		}
	}

	pg_assert_same(array('Draft'), $status, 'the Status field holds the option that does not publish, once');
	pg_assert_same(array('news', 'guides'), $tags, 'a choice is repeated per value');
	pg_assert_same(88, $cover['file_id'], 'a picture field by its file id');

	$plain = ws_ai_posts_draft_input(30, array('Subject' => 'Hi'), array(array('name' => 'Subject', 'type' => 'text box', 'role' => null)));

	pg_assert_same(false, $plain['complete'], 'a home with no Status field is saved for later too');
	pg_assert_same(array(array('name' => 'Subject', 'value' => 'Hi')), $plain['values']);
	pg_assert_same(array('name' => '', 'value' => ''), ws_ai_posts_draft_status(array(array('name' => 'Subject', 'type' => 'text box'))));
}

function test_ws_ai_posts_draft_refusals()
{
	pg_assert_contains('values must be', ws_ai_posts_draft_input(12, array(), workspace_ai_posts_test_fields()));
	pg_assert_contains('values must be', ws_ai_posts_draft_input(12, 'text', workspace_ai_posts_test_fields()));
	pg_assert_contains('"cover" takes the id of a file', ws_ai_posts_draft_input(12, array('title' => 'New', 'cover' => 'https://example.com/a.jpg'), workspace_ai_posts_test_fields()), 'a picture that would be left out is told');
	pg_assert_true(is_array(ws_ai_posts_draft_input(12, array('title' => 'New', 'cover' => ''), workspace_ai_posts_test_fields())), 'no picture');
	pg_assert_same(88, ws_ai_posts_draft_input(12, array('cover' => array(88)), workspace_ai_posts_test_fields())['values'][0]['file_id'] ?? 0, 'one id in a list');
	pg_assert_contains('"author" is not a field', ws_ai_posts_draft_input(12, array('author' => 'x'), workspace_ai_posts_test_fields()));

	$app = ws_ai_posts_scope_refusal('forms:write', false);
	pg_assert_contains('forms:write', $app);
	pg_assert_contains('Site Settings > Assistants and agents', $app, 'says where the permission is granted');
	pg_assert_contains('Nothing was written', $app);
	pg_assert_contains('Nothing was read', ws_ai_posts_scope_refusal('forms:read', false));
	pg_assert_contains('The person who asked may not add records', ws_ai_posts_scope_refusal('forms:write', true));
}

function test_ws_ai_posts_title()
{
	$fields = workspace_ai_posts_test_fields();

	pg_assert_same('New post', ws_ai_posts_title(array('body' => '<p>x</p>', 'title' => ' New post '), $fields));
	pg_assert_same('Hello', ws_ai_posts_title(array('Subject' => 'Hello'), array()));
	pg_assert_same('Short', ws_ai_posts_title(array('body' => '<p>x</p>', 'other' => 'Short'), array()));
	pg_assert_same('', ws_ai_posts_title(array(), $fields));
}

// The card: "Draft · Post: <title>", the home, Open; nothing to apply.
function test_ws_ai_posts_card()
{
	$card = ws_ai_posts_card(array('id' => 5, 'title' => 'New post', 'home' => 'Blog', 'url' => 'https://example.com/panel/edit_submitted_form.php?id=5'));

	pg_assert_same('Draft', $card['action']);
	pg_assert_same('Post', $card['kind']);
	pg_assert_same('New post', $card['name']);
	pg_assert_same('Blog', $card['rows'][0]['to']);
	pg_assert_same('applied', $card['status'], 'drawn decided: no Apply, no Dismiss');
	pg_assert_false($card['can_apply']);
	pg_assert_false($card['can_undo']);
	pg_assert_same('Open the post', $card['flow_link']);
	pg_assert_same('https://example.com/panel/edit_submitted_form.php?id=5', $card['flow_url']);
	pg_assert_same(1, count(ws_ai_posts_cards(array('posts' => array(array('title' => 'A')), 'lines' => array()))));
	pg_assert_same(array(), ws_ai_posts_cards(array('lines' => array())));
}

// A draft kept as a submitted form opens the panel's record screen, which
// exists; a card kept with the old view_submitted_form.php address opens it
// too; a published post's public page and a draft page's editor are left as
// they are.
function test_ws_ai_posts_open_url()
{
	pg_assert_true(is_file(dirname(__DIR__) . '/pinegrap/edit_submitted_form.php'), 'the record screen is a panel file');
	pg_assert_false(is_file(dirname(__DIR__) . '/pinegrap/view_submitted_form.php'), 'the old address names no file');

	pg_assert_same(5, ws_ai_posts_record_id('https://example.com/pinegrap/edit_submitted_form.php?id=5'));
	pg_assert_same(5, ws_ai_posts_record_id('https://example.com/pinegrap/view_submitted_form.php?id=5'));
	pg_assert_same(0, ws_ai_posts_record_id('https://example.com/blog/hello'), 'a published post');
	pg_assert_same(0, ws_ai_posts_record_id('/pinegrap/edit_page.php?id=4'), 'a draft page');

	pg_assert_same('https://example.com/pinegrap/edit_submitted_form.php?id=5', ws_ai_posts_open_url('https://example.com/pinegrap/view_submitted_form.php?id=5'), 'kept before the fix');
	pg_assert_same('https://example.com/pinegrap/edit_submitted_form.php?id=5', ws_ai_posts_open_url('https://example.com/pinegrap/edit_submitted_form.php?id=5'));
	pg_assert_same('https://example.com/blog/hello', ws_ai_posts_open_url('https://example.com/blog/hello'), 'a published post opens its page');
	pg_assert_same('/pinegrap/edit_page.php?id=4', ws_ai_posts_open_url('/pinegrap/edit_page.php?id=4'));

	$old = ws_ai_posts_card(array('id' => 5, 'title' => 'A', 'home' => 'Blog', 'url' => 'https://example.com/pinegrap/view_submitted_form.php?id=5'));
	pg_assert_same('https://example.com/pinegrap/edit_submitted_form.php?id=5', $old['flow_url'], 'an earlier card opens too');

	$live = api_form_submission_preview('https://example.com/blog/hello', true, 5, 'https://example.com/pinegrap/');
	pg_assert_same('https://example.com/blog/hello', ws_ai_posts_card(array('url' => $live['url']))['flow_url'], 'published: the public page');
	$draft = api_form_submission_preview('https://example.com/blog/hello', false, 5, 'https://example.com/pinegrap/');
	pg_assert_same('https://example.com/pinegrap/edit_submitted_form.php?id=5', ws_ai_posts_card(array('url' => $draft['url']))['flow_url'], 'a draft: the record screen');
}

// A reader who may not open the record gets no Open and is told where the
// draft is kept; a manager opens it without a folder check.
function test_ws_ai_posts_card_reader_may_not_open()
{
	$post = array('id' => 5, 'title' => 'A', 'home' => 'Blog', 'url' => 'https://example.com/pinegrap/edit_submitted_form.php?id=5');
	$card = ws_ai_posts_card($post, false);

	pg_assert_same('', $card['flow_url']);
	pg_assert_same('', $card['flow_link']);
	pg_assert_contains('Submitted Forms', $card['line']);
	pg_assert_same('Blog', $card['rows'][0]['to'], 'the home is still named');

	pg_assert_true(ws_ai_posts_reader_opens(array('id' => 1, 'role' => 2, 'forms' => true), $post['url']), 'a manager');
	pg_assert_false(ws_ai_posts_reader_opens(array('id' => 1, 'role' => 3, 'forms' => false), $post['url']), 'no forms right');
	pg_assert_true(ws_ai_posts_reader_opens(array('id' => 1, 'role' => 3, 'forms' => false), '/pinegrap/edit_page.php?id=4'), 'a page decides itself');
}

// The tools are Pinegrap AI's, grouped, and stand in the register's forms
// family, whose routes Claude reaches over MCP.
function test_ws_ai_posts_registered()
{
	$names = ws_ai_tool_names();
	$groups = ws_ai_tool_groups();

	foreach (ws_ai_posts_tool_names() as $name) {
		pg_assert_true(in_array($name, $names, true), $name . ' is in ws_ai_tool_names()');
		pg_assert_true(in_array($name, $groups['post']['tools'], true), $name . ' is in the post group');
	}

	$families = ws_ai_parity();

	foreach (ws_ai_posts_tool_names() as $name) {
		pg_assert_true(in_array($name, $families['forms']['tools'], true), $name . ' is in the forms family');
	}

	pg_assert_same('forms', ws_ai_parity_family_of('forms.submission_create', $families), 'Claude\'s route of draft_post');
	pg_assert_same('forms', ws_ai_parity_family_of('forms.submissions', $families), 'Claude\'s route of read_posts');
	pg_assert_true(in_array('post', ws_ai_tool_groups_called('Bloga bir makale yaz', false, array()), true), 'a Turkish request calls the group');
}

// The draft goes through the API's own create route, never a write of its
// own, and the input the route gets is the one tested above.
function test_ws_ai_posts_draft_route()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/ai_posts.php');

	pg_assert_contains("ws_ai_posts_route_run('forms.submission_create'", $source);
	pg_assert_contains("ws_ai_posts_draft_input((int) \$home['home'], \$values", $source);
	$code = (string) preg_replace('~/\*.*?\*/~s', '', $source);

	// draft_post, a document card's "Save as a draft post" and a flow's
	// "Write a post" box (flow_post_box.php) share it.
	pg_assert_same(3, substr_count($code, 'ws_ai_posts_save('), 'the writer and its two callers here');
	pg_assert_contains('ws_ai_posts_save($asker, $caller, $home, $values);', $source, 'draft_post never passes live');
	pg_assert_contains('ws_ai_posts_save($viewer, $all[\'caller\'], $home, $values);', $source, 'nor does a document card');
	pg_assert_same(2, substr_count($code, 'ws_ai_posts_write('), 'a form is written there alone');
	pg_assert_same(1, substr_count($code, 'ws_ai_post_pages_write('), 'and an article page');

	// An article page goes through the new page change, checked then written.
	$pages = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/ai_post_pages.php');
	pg_assert_contains("ws_change_check(\$viewer, 'page_new', 'create', null", $pages);
	pg_assert_contains("ws_change_write(\$viewer, 'page_new', 'create', null", $pages);
	pg_assert_false(strpos($pages, 'pg_designer_save_page(') !== false, 'no second page write path');
	pg_assert_false(strpos($source, 'pg_submitted_form_create(') !== false, 'no second write path');
	pg_assert_false(strpos($source, "'complete' => true") !== false, 'never complete');
}

// A document fills the title field and the body: by role, else by name,
// else the first text box; the rich text field before a plain text area.
function test_ws_ai_posts_document_fields()
{
	pg_assert_same(array('title' => 'title', 'body' => 'body'), ws_ai_posts_document_fields(workspace_ai_posts_test_fields()), 'by role and rich text');

	$plain = array(
		array('name' => 'name', 'type' => 'text box'),
		array('name' => 'Subject', 'type' => 'text box'),
		array('name' => 'note', 'type' => 'text area'),
	);
	pg_assert_same(array('title' => 'Subject', 'body' => 'note'), ws_ai_posts_document_fields($plain), 'by name, a text area');

	$box = array(array('name' => 'headline', 'type' => 'text box'), array('name' => 'text', 'type' => 'text area'));
	pg_assert_same('headline', ws_ai_posts_document_fields($box)['title'], 'the first text box');
	pg_assert_same('', ws_ai_posts_document_fields(array(array('name' => 'title', 'type' => 'text box')))['body'], 'no body field');
}

// The Markdown is drawn as HTML; a first heading repeating the title goes,
// another stays.
function test_ws_ai_posts_document_body()
{
	$html = ws_ai_posts_document_body("# Winter plan\n\nTwo **weeks**.\n\n## Steps\n\n- one", 'Winter plan');

	pg_assert_false(strpos($html, 'Winter plan') !== false, 'the title heading is left out');
	pg_assert_contains('<strong>weeks</strong>', $html);
	pg_assert_contains('<h2', $html);
	pg_assert_contains('<li>', $html);
	pg_assert_contains('Other', ws_ai_posts_document_body("# Other\n\nText", 'Winter plan'));
	pg_assert_false(strpos(ws_ai_posts_document_body('<script>x</script>', ''), '<script>') !== false, 'no raw HTML');
}

// The values a document writes, and a home with no body field takes none;
// the draft input built from them is never live.
function test_ws_ai_posts_document_values()
{
	$fields = workspace_ai_posts_test_fields();
	$values = ws_ai_posts_document_values($fields, '  Winter plan ', "# Winter plan\n\nText");

	pg_assert_same(array('title', 'body'), array_keys($values));
	pg_assert_same('Winter plan', $values['title']);
	pg_assert_same(null, ws_ai_posts_document_values(array(array('name' => 'title', 'type' => 'text box')), 'A', 'B'), 'no body field');

	pg_assert_contains('<p>', $values['body'], 'a rich text body is HTML');

	// A plain text area shows what it holds letter by letter: no tags.
	$plain = array(array('name' => 'title', 'type' => 'text box'), array('name' => 'note', 'type' => 'text area'));
	$text = ws_ai_posts_document_values($plain, 'Winter plan', "# Winter plan\n\nTwo **weeks** & a day,\nthen 1 < 2.\n\n## Steps\n\n- one\n- [two](https://example.com/two)");
	pg_assert_same("Two weeks & a day,\nthen 1 < 2.\n\nSteps\n\n- one\n- two (https://example.com/two)", $text['note']);

	pg_assert_same("1. a\n2. b\n\nA | B\n1 | 2", ws_ai_posts_document_plain(ws_ai_posts_document_body("1. a\n2. b\n\n| A | B |\n|---|---|\n| 1 | 2 |", '')), 'numbers and a table');

	$input = ws_ai_posts_draft_input(7, $values, $fields);

	pg_assert_false($input['complete'], 'saved for later');
	pg_assert_same(array('name' => 'status', 'value' => 'Draft'), end($input['values']), 'the draft status');
}

// The card's offer: none without a home; one or more homes with the
// window's words.
function test_ws_ai_posts_document_offer()
{
	pg_assert_same(null, ws_ai_posts_document_offer(array()));

	$offer = ws_ai_posts_document_offer(array(array('id' => 3, 'name' => 'Blog'), array('id' => 9, 'name' => 'News')));

	pg_assert_same(2, count($offer['homes']));
	pg_assert_same('Save as a draft post', $offer['words']['save']);

	foreach (array('save', 'where', 'title', 'line', 'go', 'done', 'open') as $key) {
		pg_assert_true(isset($offer['words'][$key]) && ($offer['words'][$key] !== ''), $key . ' is said');
	}
}

function test_ws_ai_posts_box_is_never_ticked_by_an_assistant()
{
	$box = function ($options) { return array(array('name' => 'rights', 'type' => 'check box', 'options' => array_fill(0, $options, array('value' => 'yes')))); };

	pg_assert_contains('"rights" is a statement only a person ticks', ws_ai_posts_box_refusal($box(1), array('rights' => array('yes'))));
	pg_assert_contains('Leave it out', ws_ai_posts_box_refusal($box(1), array('rights' => 'yes')));
	pg_assert_same('', ws_ai_posts_box_refusal($box(1), array('title' => 'A', 'rights' => '')));
	pg_assert_same('', ws_ai_posts_box_refusal($box(1), array('rights' => array())));
	pg_assert_same('', ws_ai_posts_box_refusal($box(4), array('rights' => array('yes'))), 'one of several choices is an answer');
	pg_assert_same('', ws_ai_posts_box_refusal(array(), 'text'));

	// Both ways an assistant writes a post; a person's flow box ticks what they set.
	pg_assert_contains('ws_ai_posts_box_refusal(', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api_assistant_tools.php'));
	pg_assert_same(2, substr_count(pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/ai_posts.php'), 'ws_ai_posts_box_refusal('));
}
