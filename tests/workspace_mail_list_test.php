<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Workspace E-mails screen (includes/workspace/mail_list.php,
 * mail_pane.php, mail_reads.php, messages_mail.php): the filters read from
 * the address, the query's conditions, the rows, Load more, the toolbar,
 * the reading pane, the unread rule and the wiring. Reading the
 * conversations, the channels and the marks needs the database and is not
 * run here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_parse.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_pane.php');

// The filters of a list, defaults but for the changes.
function workspace_mail_list_test_filters($changes = array())
{
	return array_merge(array('view' => 'all', 'status' => 'all', 'holder' => 'all', 'overdue' => false, 'box' => 0, 'transport' => '', 'priority' => 0, 'q' => '', 'before' => null), $changes);
}

function test_workspace_mail_list_filters()
{
	pg_assert_same(array('view' => 'incoming', 'status' => 'open', 'holder' => 'all', 'overdue' => false, 'box' => 0, 'transport' => '', 'priority' => 0, 'q' => '', 'before' => null),
		ws_mail_list_filters(array()), 'open incoming conversations of anybody');
	pg_assert_same(array('view' => 'incoming', 'status' => 'all', 'holder' => 'me', 'overdue' => true, 'box' => 2, 'transport' => '', 'priority' => 0, 'q' => 'kargo', 'before' => array(500, 9)),
		ws_mail_list_filters(array('status' => 'all', 'holder' => 'me', 'overdue' => '1', 'box' => '2', 'q' => '  kargo ', 'before' => '500-9')));
	pg_assert_same(array('view' => 'incoming', 'status' => 'open', 'holder' => 'all', 'overdue' => false, 'box' => 0, 'transport' => '', 'priority' => 0, 'q' => '', 'before' => null),
		ws_mail_list_filters(array('view' => 'spam', 'status' => 'spam', 'holder' => array('me'), 'overdue' => 'yes', 'box' => '-1', 'q' => array('x'), 'before' => '1-2-3')), 'unknown words fall back');

	pg_assert_same('all', ws_mail_list_filters(array('view' => 'sent'))['status'], 'Sent shows every status by default');
	pg_assert_same('all', ws_mail_list_filters(array('view' => 'unsent'))['status'], 'so does Not sent');
	pg_assert_same(WS_MAIL_LIST_QUERY_MAX, mb_strlen(ws_mail_list_filters(array('q' => str_repeat('ş', 300)))['q']), 'a long search is cut');
}

function test_workspace_mail_list_cursor()
{
	pg_assert_same(array(1700000000, 42), ws_mail_list_cursor('1700000000-42'));
	pg_assert_same(null, ws_mail_list_cursor(''));
	pg_assert_same(null, ws_mail_list_cursor('5-x'));
	pg_assert_same(null, ws_mail_list_cursor(array('5-1')));
}

function test_workspace_mail_list_query()
{
	pg_assert_same('', ws_mail_list_query(ws_mail_list_filters(array())), 'defaults leave the address bare');
	pg_assert_same('view=sent&holder=me&box=2&q=kargo&before=500-9', ws_mail_list_query(ws_mail_list_filters(array('view' => 'sent', 'holder' => 'me', 'box' => '2', 'q' => 'kargo')), array('before' => '500-9')));
	pg_assert_same('view=unsent&status=open', ws_mail_list_query(ws_mail_list_filters(array('view' => 'unsent', 'status' => 'open'))), 'a status other than the view\'s default stays');
}

function test_workspace_mail_list_where()
{
	pg_assert_same('', ws_mail_list_where(ws_mail_list_filters(array()), 7, array()), 'no channel read: nothing');
	pg_assert_same("channel_id IN (3,5) AND message_id > 0 AND status = 'open' AND last_in_at > 0", ws_mail_list_where(ws_mail_list_filters(array()), 7, array(3, '5', 0)), 'Incoming');
	pg_assert_same("channel_id IN (3) AND message_id > 0 AND assignee_id = '7'", ws_mail_list_where(workspace_mail_list_test_filters(array('holder' => 'me')), 7, array(3)));
	pg_assert_same("channel_id IN (3) AND message_id > 0 AND status = 'waiting' AND assignee_id = 0", ws_mail_list_where(workspace_mail_list_test_filters(array('status' => 'waiting', 'holder' => 'none')), 7, array(3)));
	pg_assert_same("channel_id IN (3) AND message_id > 0 AND first_reply_at = 0 AND status <> 'closed'", ws_mail_list_where(workspace_mail_list_test_filters(array('overdue' => true)), 7, array(3)), 'only the unanswered can be overdue');
	pg_assert_same("channel_id IN (3) AND message_id > 0 AND box_id = '2'", ws_mail_list_where(workspace_mail_list_test_filters(array('box' => 2)), 7, array(3)), 'one mailbox');

	$sent = ws_mail_list_where(workspace_mail_list_test_filters(array('view' => 'sent')), 7, array(3));
	pg_assert_contains("i.direction = 'out' AND i.send_state IN ('', 'sent', 'external'))", $sent, 'Sent: an answer that left, one from before the send state, or one read from the Sent folder');
	pg_assert_contains("i.send_state IN ('queued', 'failed', 'later'))", ws_mail_list_where(workspace_mail_list_test_filters(array('view' => 'unsent')), 7, array(3)), 'Not sent: one waiting, refused or set for later');

	$search = ws_mail_list_where(workspace_mail_list_test_filters(array('q' => "kar'go")), 7, array(3), '');
	pg_assert_contains("subject LIKE '%kar\\'go%'", $search, 'the subject, escaped');
	pg_assert_contains("customer_email LIKE", $search, 'the customer');
	pg_assert_contains("EXISTS (SELECT 1 FROM ws_mail_items i WHERE i.conversation_id = ws_mail_conversations.id AND (", $search, 'or one of its mails');
	pg_assert_contains("i.body_text LIKE '%kar\\'go%'", $search, 'by its text');

	pg_assert_contains("(GREATEST(last_in_at, last_out_at) < '500' OR (GREATEST(last_in_at, last_out_at) = '500' AND id < '9'))",
		ws_mail_list_where(workspace_mail_list_test_filters(array('before' => array(500, 9))), 7, array(3)), 'the next page after the cursor');
}

// A row of ws_mail_list().
function workspace_mail_list_test_row($changes = array())
{
	return array_merge(array('id' => 4, 'channel_id' => 3, 'message_id' => 90, 'subject' => 'Order <late>', 'customer_name' => 'Ayşe', 'customer_email' => 'ayse@example.com',
		'status' => 'open', 'assignee_id' => 7, 'assignee_name' => 'Deniz', 'first_in_at' => 100, 'first_reply_at' => 0, 'last_in_at' => 100, 'last_out_at' => 0,
		'box_name' => 'Support', 'channel_name' => 'support', 'first_reply_hours' => 1, 'overdue' => true,
		'mails' => 3, 'snippet' => 'Where is <it>?', 'unread' => true, 'unsent' => ''), $changes);
}

// First answer overdue is asked per box and priority in the query itself: read
// among the newest candidates only, a late conversation behind them was missed.
function test_workspace_mail_list_overdue_sql()
{
	$now = 1000000;
	$boxes = array(
		1 => array('hours' => 10, 'priority_hours' => array(1 => 0, 3 => 0, 4 => 2)),
		2 => array('hours' => 0, 'priority_hours' => array(1 => 0, 3 => 0, 4 => 0)),
		3 => array('hours' => 5, 'priority_hours' => array()),
	);

	pg_assert_same("(first_in_at > 0 AND ((box_id = '1' AND ((priority = '4' AND first_in_at < '992800') OR (priority NOT IN (4) AND first_in_at < '964000')))"
		. " OR (box_id = '3' AND ((first_in_at < '982000')))))", ws_mail_list_overdue_sql($boxes, $now), 'each box by its target, a priority by its own');
	pg_assert_same("(first_in_at > 0 AND ((box_id = '1' AND ((first_in_at < '964000'))) OR (box_id = '3' AND ((first_in_at < '982000')))))",
		ws_mail_list_overdue_sql($boxes, $now, false), 'without the priority column');
	pg_assert_same('(1 = 0)', ws_mail_list_overdue_sql(array(2 => $boxes[2]), $now), 'no target: nothing is late');
	pg_assert_same('(1 = 0)', ws_mail_list_overdue_sql(array(), $now), 'no box');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/mail_list.php');
	pg_assert_contains("\$where .= ' AND ' . ws_mail_list_overdue_sql(\$boxes, \$now", $source, 'the list asks it');
}

function test_workspace_mail_list_page_url()
{
	pg_assert_same('messages_mail.php?conversation=4', ws_mail_list_page_url(workspace_mail_list_test_filters(array('view' => 'incoming', 'status' => 'open')), 4), 'a row of the first page');
	pg_assert_same('messages_mail.php', ws_mail_list_page_url(workspace_mail_list_test_filters(array('view' => 'incoming', 'status' => 'open'))), 'Close: the list as it was');

	$filters = ws_mail_list_filters(array('view' => 'sent', 'q' => 'kargo', 'box' => '2', 'before' => '500-9'));
	pg_assert_same('messages_mail.php?view=sent&box=2&q=kargo&before=500-9&conversation=11', ws_mail_list_page_url($filters, 11), 'the filters and the page the row is on');
	pg_assert_same('messages_mail.php?view=sent&box=2&q=kargo&before=500-9', ws_mail_list_page_url($filters, 0));
}

function test_workspace_mail_list_rows_html()
{
	$html = ws_mail_list_rows_html(array(workspace_mail_list_test_row()), workspace_mail_list_test_filters(array('view' => 'incoming', 'status' => 'open')), 100000);

	pg_assert_contains('<a href="messages_mail.php?conversation=4" class="ws-mail-row ws-mail-unread ws-mail-overdue" data-ws-mail-row="4">', $html, 'opens the mail on this screen');
	pg_assert_same(false, strpos($html, 'workspace.php?channel='), 'never a channel');
	pg_assert_contains('<span class="ws-mail-row-head"><span class="pg-unread-dot" aria-hidden="true"></span><span class="ws-mail-who">', $html, 'an unread row starts with the accent dot, no edge');
	pg_assert_contains('class="ws-mail-row ws-mail-unread ws-mail-overdue" aria-current="true" data-ws-mail-row="4">',
		ws_mail_list_rows_html(array(workspace_mail_list_test_row()), workspace_mail_list_test_filters(), 100000, 4), 'the row whose mail is open');
	pg_assert_contains('href="messages_mail.php?view=sent&amp;before=500-9&amp;conversation=4"',
		ws_mail_list_rows_html(array(workspace_mail_list_test_row()), ws_mail_list_filters(array('view' => 'sent', 'before' => '500-9')), 100000), 'a row read by Load more keeps its page');
	pg_assert_contains('Order &lt;late&gt;', $html, 'the subject as text');
	pg_assert_contains('Where is &lt;it&gt;?', $html, 'the newest mail\'s words');
	pg_assert_contains('<span class="ws-mail-who">Ayşe</span><span class="visually-hidden">' . h(lang('Unread')) . '</span>', $html, 'unread, said to a screen reader');
	pg_assert_contains('>3</span>', $html, 'how many mails');
	pg_assert_contains('Deniz', $html);
	pg_assert_contains(h(lang('First answer overdue')), $html);
	pg_assert_contains('#support', $html);
	pg_assert_same(false, strpos($html, h(lang('Not sent'))), 'nothing waits');

	$read = ws_mail_list_rows_html(array(workspace_mail_list_test_row(array('subject' => ' ', 'customer_name' => '', 'overdue' => false, 'unread' => false, 'mails' => 1, 'unsent' => 'failed'))), workspace_mail_list_test_filters(), 100);
	pg_assert_contains('class="ws-mail-row" data-ws-mail-row="4"', $read, 'read and in time');
	pg_assert_contains(h(lang('(no subject)')), $read);
	pg_assert_contains('<span class="ws-mail-who">ayse@example.com</span>', $read, 'the address without a name');
	pg_assert_contains('<span class="badge theme-danger">' . h(lang('Not sent')) . '</span>', $read);
	pg_assert_contains(h(lang('Waiting to be sent')), ws_mail_list_rows_html(array(workspace_mail_list_test_row(array('unsent' => 'waiting'))), workspace_mail_list_test_filters(), 100));
}

function test_workspace_mail_list_html_and_more()
{
	$filters = ws_mail_list_filters(array('view' => 'sent', 'q' => 'kargo'));

	pg_assert_contains(h(lang('No e-mail conversation matches.')), ws_mail_list_html(array('rows' => array(), 'next' => ''), $filters, 1000));

	$html = ws_mail_list_html(array('rows' => array(workspace_mail_list_test_row()), 'next' => '500-9'), $filters, 1000);
	pg_assert_contains('<div class="ws-mail-rows" data-ws-mail-rows>', $html);
	pg_assert_contains('data-ws-mail-more href="messages_mail.php?view=sent&amp;q=kargo&amp;before=500-9">' . h(lang('Load more')) . '</a>', $html, 'the next page keeps the view and search');
	pg_assert_same('', ws_mail_list_more_html($filters, ''), 'the last page');
}

function test_workspace_mail_list_filter_links()
{
	$saved = $_GET;
	$_GET = array('status' => 'waiting', 'holder' => 'me');
	$html = ws_mail_list_filters_html(ws_mail_list_filters($_GET));

	// One toolbar: Status and Held by are selects, each keeping the other.
	pg_assert_contains('<nav id="button_bar" class="pg-toolbar pg-toolbar-rows"', $html, 'the screen toolbar');
	pg_assert_same(false, strpos($html, 'rounded-pill"'), 'no pill rows');
	pg_assert_true((bool) preg_match('/<select id="pg_filter_status" name="status"[^>]*>/', $html), 'status select');
	pg_assert_contains('<option value="waiting" selected>', $html, 'the chosen status');
	pg_assert_contains('<option value="me" selected>', $html, 'the chosen holder');
	pg_assert_contains('<input type="hidden" name="holder" value="me">', $html, 'a status keeps the holder');
	pg_assert_contains('<input type="hidden" name="status" value="waiting">', $html, 'a holder keeps the status');
	pg_assert_same(false, strpos($html, 'name="box"'), 'one mailbox: no mailbox filter');
	pg_assert_contains('aria-pressed="false" href="messages_mail.php?status=waiting&amp;holder=me&amp;overdue=1"', $html, 'overdue switched on');

	// The views: each starts with its own status and keeps the holder.
	pg_assert_contains('active" aria-current="page" href="messages_mail.php?holder=me">', $html, 'Incoming is the view');
	pg_assert_contains('href="messages_mail.php?view=sent&amp;holder=me">', $html, 'Sent');
	pg_assert_contains('href="messages_mail.php?view=unsent&amp;holder=me">', $html, 'Not sent');

	// The search keeps the other words; Mark all as read is a button for the script.
	pg_assert_contains('<input type="search" class="form-ghost" name="q" value=""', $html);
	pg_assert_contains('data-ws-mail-read-all>', $html);

	$_GET = array('status' => 'waiting', 'holder' => 'me', 'overdue' => '1', 'box' => '2');
	$html = ws_mail_list_filters_html(ws_mail_list_filters($_GET), array(1 => 'Sales', 2 => 'Support'));
	pg_assert_contains('aria-pressed="true" href="messages_mail.php?status=waiting&amp;holder=me&amp;box=2"', $html, 'overdue switched off');
	pg_assert_contains('<input type="hidden" name="overdue" value="1">', $html, 'a select keeps overdue');
	pg_assert_contains('<option value="2" selected>Support</option>', $html, 'two mailboxes: the filter');
	pg_assert_contains('<input type="hidden" name="box" value="2">', $html, 'the search keeps the mailbox');
	$_GET = $saved;
}

function test_workspace_mail_unread_rule()
{
	pg_assert_true(ws_mail_unread(10, 5, 8), 'a mail past the mark and the floor');
	pg_assert_false(ws_mail_unread(8, 5, 8), 'the floor covers it');
	pg_assert_false(ws_mail_unread(10, 12, 0), 'the mark covers it');
	pg_assert_false(ws_mail_unread(0, 0, 0), 'no incoming mail');

	$sql = ws_mail_unread_sql(7, 30);
	pg_assert_contains("(SELECT MAX(i.id) FROM ws_mail_items i WHERE i.conversation_id = ws_mail_conversations.id AND i.direction = 'in') > GREATEST(30, ", $sql, 'the floor is a number, so MySQL 8 compares GREATEST() as integers');
	pg_assert_false(strpos($sql, "GREATEST('") !== false, 'no quoted floor: a string beside an integer is compared as text');
	pg_assert_contains("r.user_id = '7'), 0))", $sql);

	pg_assert_same(array(11, 12), ws_mail_read_item_ids(array(
		array('sender_kind' => 'mail', 'sender_id' => 11), array('sender_kind' => 'user', 'sender_id' => 5),
		array('sender_kind' => 'mail', 'sender_id' => 12), array('sender_kind' => 'mail', 'sender_id' => 11), array('sender_kind' => 'mail', 'sender_id' => 0),
	)), 'the mails behind the shown messages, once each');
}

function test_workspace_mail_pane_html()
{
	$item = array('id' => 1, 'direction' => 'in', 'from_name' => 'Ayşe', 'from_email' => 'ayse@example.com', 'to_list' => 'support@example.com', 'cc_list' => '',
		'body_text' => "Hello <b>\nthere", 'refused_files' => "virus.exe", 'user_id' => 0, 'sent_at' => 0, 'created_at' => 100, 'send_state' => '', 'send_error' => '',
		'files' => array(array('name' => 'bill.pdf', 'url' => '/files/bill.pdf')), 'bounces' => array());
	$out = array_merge($item, array('id' => 2, 'direction' => 'out', 'from_name' => 'Deniz', 'from_email' => 'support@example.com', 'to_list' => 'ayse@example.com',
		'cc_list' => 'boss@example.com', 'body_text' => 'On its way.', 'refused_files' => '', 'user_id' => 7, 'send_state' => 'failed', 'send_error' => 'Mailbox full',
		'files' => array(), 'bounces' => array(array('to_list' => 'ayse@example.com', 'body_text' => '5.2.2 full'))));
	$pane = array(
		'conversation' => array('id' => 4, 'channel_id' => 3, 'message_id' => 90, 'subject' => 'Order <late>', 'customer_name' => 'Ayşe', 'customer_email' => 'ayse@example.com'),
		'channel'      => array('id' => 3, 'name' => 'support'),
		'box_name'     => 'Support',
		'can_post'     => true,
		'items'        => array($item, $out, array_merge($out, array('id' => 3, 'user_id' => 0, 'send_state' => 'queued', 'bounces' => array())),
			array_merge($out, array('id' => 5, 'send_state' => 'sent', 'send_error' => '', 'bounces' => array()))),
		'last_id'      => 3,
	);
	$html = ws_mail_pane_html($pane, '/pg/');

	pg_assert_contains('<h2 class="h5 mb-1 text-break" tabindex="-1">Order &lt;late&gt;</h2>', $html, 'the subject as text, a run with no space breaking inside the pane');
	pg_assert_contains('<div class="small fg-secondary text-break">Ayşe &lt;ayse@example.com&gt; · Support</div>', $html, 'customer and mailbox on the muted line, the channel left it; a long address breaks too');
	pg_assert_contains('<div class="mt-1">' . ws_mail_pane_channel_pill('support', '/pg/workspace.php?channel=3&message=90') . '</div>', $html, 'the channel as a pill under it');
	pg_assert_contains('href="/pg/workspace.php?channel=3&amp;message=90"', $html, 'the card in its channel');
	pg_assert_contains('<article class="ws-mail-item ws-mail-in text-break">', $html);
	pg_assert_contains('<article class="ws-mail-item ws-mail-out text-break">', $html);
	pg_assert_contains('Hello &lt;b&gt;<br>' . "\n" . 'there', $html, 'the text escaped, its lines kept');
	pg_assert_contains('<a href="/files/bill.pdf" target="_blank" rel="noopener">bill.pdf</a>', $html, 'its files');
	pg_assert_contains(h(lang(array('string' => 'Not taken in: {var:1}', 'vars' => 'virus.exe'))), $html, 'the files not taken in');
	pg_assert_contains(h(lang('Cc')) . ': boss@example.com', $html);
	pg_assert_contains(h(lang('Not sent')) . '</span> <span class="ms-1">Mailbox full</span>', $html, 'why it was not sent');
	pg_assert_same(false, strpos($html, h(lang('Sent by e-mail'))), 'a mail that left gets no badge');
	pg_assert_contains(h(lang(array('string' => 'Not delivered to {var:1}.', 'vars' => 'ayse@example.com'))) . ' 5.2.2 full', $html, 'the delivery failure under its answer');
	pg_assert_contains(h(lang('Waiting to be sent')), $html);
	pg_assert_contains(h(lang('Automatic answer')), $html, 'the box\'s own answer');
	pg_assert_same(false, strpos($html, h(lang(array('string' => 'The newest {var:1} e-mails are shown; the channel has them all.', 'vars' => WS_MAIL_PANE_MAX)))), 'all of them are shown');
	pg_assert_same(false, strpos($html, 'data-ws-mail-close'), 'the script draws its own Close');

	// The pane the server draws for the screen's address (?conversation=).
	$page = ws_mail_pane_page_html($pane, '/pg/', 'messages_mail.php?view=sent');
	pg_assert_contains('<h2 class="h5 mb-1 text-break" tabindex="-1">Order &lt;late&gt;</h2>', $page, 'the same pane');
	pg_assert_contains('href="/pg/workspace.php?channel=3&amp;message=90"', $page, 'Open in channel stays');
	pg_assert_contains('<a class="pg-button pg-button-ghost pg-button-sm" href="messages_mail.php?view=sent" data-ws-mail-close>', $page, 'Close leads back to the list');

	$missing = ws_mail_pane_page_html(null, '/pg/', 'messages_mail.php');
	pg_assert_contains('<p class="ws-empty">' . h(lang('This conversation cannot be opened.')) . '</p>', $missing, 'one it may not read');
	pg_assert_contains('href="messages_mail.php" data-ws-mail-close', $missing);

	// With the Workspace off no channel opens, so none is named.
	$off = ws_mail_pane_html($pane, '/pg/', '', false);

	pg_assert_contains('Ayşe &lt;ayse@example.com&gt; · Support</div>', $off);
	pg_assert_same(false, strpos($off, 'ws-mail-pane-channel'), 'no pill');
	pg_assert_same(false, strpos($off, '#support'), 'no channel name');

	// A WhatsApp or SMS conversation has a number and no address: no empty "<>".
	$phone = $pane;
	$phone['conversation'] = array_merge($pane['conversation'], array('customer_email' => '', 'customer_phone' => '905551112233'));
	pg_assert_contains('<div class="small fg-secondary text-break">Ayşe +905551112233 · Support</div>', ws_mail_pane_html($phone, '/pg/'), 'the number beside the name');
	$phone['conversation']['customer_phone'] = '';
	pg_assert_contains('<div class="small fg-secondary text-break">Ayşe · Support</div>', ws_mail_pane_html($phone, '/pg/'), 'the name alone');
}

function test_workspace_mail_pane_channel_pill()
{
	$text = lang(array('string' => 'In #{var:1}', 'vars' => 'sales'));

	pg_assert_same('<a class="pg-pill pg-tone-blue ws-mail-pane-channel" href="/pg/workspace.php?channel=3&amp;message=90" title="' . h($text) . '">'
		. '<span class="ws-mail-pane-channel-text">' . h($text) . '</span></a>',
		ws_mail_pane_channel_pill('sales', '/pg/workspace.php?channel=3&message=90'), 'a link to the card in its channel, the whole words in its title');
	pg_assert_contains('In #sales', lang(array('string' => 'In #{var:1}', 'vars' => 'sales', 'language' => 'en')), 'the English words');
	pg_assert_contains('#sales', lang(array('string' => 'In #{var:1}', 'vars' => 'sales', 'language' => 'tr')), 'the Turkish words name it too');
	pg_assert_true(lang(array('string' => 'In #{var:1}', 'language' => 'tr', 'if_known' => true)) !== null, 'translated');

	$odd = ws_mail_pane_channel_pill('<b>"x"</b>', '/pg/workspace.php?channel=3&message=90" onclick="x');

	pg_assert_contains('#&lt;b&gt;&quot;x&quot;&lt;/b&gt;', $odd, 'the name escaped');
	pg_assert_same(false, strpos($odd, '<b>'), 'no markup from the name');
	pg_assert_contains('message=90&quot; onclick=&quot;x"', $odd, 'the address escaped');
}

function test_workspace_mail_side_count()
{
	$nav = ws_side_nav(array('tools' => array(
		array('key' => 'mail', 'label' => 'E-mails', 'icon' => 'bi-envelope', 'url' => '/m', 'count' => 3),
		array('key' => 'tasks', 'label' => 'My Tasks', 'icon' => 'bi-check2-square', 'url' => '/t'),
	)));

	pg_assert_same(3, $nav['tools'][0]['count'], 'the unread number on the tile');
	pg_assert_false(isset($nav['tools'][1]['count']), 'no number, no key');

	$groups = ws_nav_groups(array('role' => 1, 'settings' => true), array('base' => '/pg/', 'mail' => true, 'mail_unread' => 5));
	$mail = array_values(array_filter($groups['tools'], function ($item) {
		return $item['key'] === 'mail';
	}));
	pg_assert_same(array(), $mail, 'E-mail left the Workspace list: its count is on the Communication row');
	pg_assert_contains("\$menu_items[9]['badge'] = pg_messages_mail_unread(\$user);", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/output.php'), 'the menu row carries the number');
}

function test_workspace_mail_list_wiring()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/messages_mail.php');
	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/mail_list.php');
	$actions = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_mail.js');
	$boot = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$side = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_side.js');

	pg_assert_contains('$viewer = ws_screen_gate($user, false, true);', $page, 'members only');
	pg_assert_contains('ws_mail_list($viewer, $filters, $now)', $page);
	pg_assert_contains("ws_screen_assets(\$viewer, 'mail', array('mail' => array('strings' => ws_mail_screen_js_strings() + ws_mail_menu_js_strings())))", $page, 'the script and its words, with the pin\'s');
	pg_assert_contains('data-ws-mail-pane', $page, 'the pane beside the list');
	pg_assert_contains('$pane = ws_mail_pane_page_html(ws_mail_pane_open($viewer, $open), $base, ws_mail_list_page_url($filters), ws_enabled());', $page, 'the address\'s conversation drawn by the server');
	pg_assert_true(strpos($page, 'ws_mail_pane_open($viewer, $open)') < strpos($page, '$list = ws_mail_list($viewer, $filters, $now);'), 'read before the list and the menu count are drawn');
	pg_assert_contains("(\$pane !== '') ? '' : ' hidden'", $page, 'shown when drawn');
	pg_assert_contains('$pane = ws_mail_pane_open($viewer, (int) ($request[\'conversation_id\'] ?? 0));', $actions, 'the script opens it the same way');
	pg_assert_contains("if (pane.querySelector('h2')) {\n                current = start;", str_replace("\r\n", "\n", $script), 'the script takes over the drawn pane without a loading line');
	pg_assert_contains("target.hasAttribute('data-ws-mail-close')", $script, 'the server\'s Close closes in place');
	pg_assert_contains('if ($channel && ws_can_read_channel($viewer, $channel)) {', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php'), 'a channel decides, not a box (ws_mail_list_channels())');
	pg_assert_same('', ws_side_screen('/pinegrap/workspace_mail.php'), 'E-mail is read in Communication, not a Workspace screen');

	pg_assert_contains("case 'ws_mail_pane':", $actions);
	pg_assert_contains("case 'ws_mail_rows':", $actions);
	pg_assert_contains("case 'ws_mail_read_all':", $actions);
	pg_assert_same(3, substr_count($actions, 'ws_mail_read_rows($viewer, $rows);'), 'a card shown in its channel is read, on opening, on the next sync and on reading on');
	pg_assert_contains('\'view\'   => (string) ($params[\'view\'] ?? \'all\'),', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_mail.php'), 'the API keeps every conversation unless a view is asked');

	pg_assert_contains("window.PGWsMail.screen(root, featureHelpers());", $boot, 'the screen starts the list');
	pg_assert_contains("h.api('ws_mail_pane', { conversation_id: id })", $script);
	pg_assert_contains("replyForm(message, view, h);", $script, 'Reply still opens the drawer');
	pg_assert_contains("(item.key === 'tasks') ? due : (item.count || 0)", $side, 'the cell draws the number');
}

function test_workspace_mail_list_follows_pane()
{
	$filters = workspace_mail_list_test_filters();
	$list = array('rows' => array(workspace_mail_list_test_row()), 'next' => '500-9');

	$page = ws_mail_rows_answer($list, $filters, 1000, false, 0);
	pg_assert_same(array('html', 'more'), array_keys($page), 'Load more: the rows and the next link');
	pg_assert_same(ws_mail_list_rows_html($list['rows'], $filters, 1000), $page['html']);

	$whole = ws_mail_rows_answer($list, $filters, 1000, true, 7);
	pg_assert_same(array('list'), array_keys($whole), 'after a change in the pane: the whole list');
	pg_assert_same(ws_mail_list_html($list, $filters, 1000, 7), $whole['list'], 'the open conversation stays marked');
	pg_assert_contains(h(lang('No e-mail conversation matches.')), ws_mail_rows_answer(array('rows' => array(), 'next' => ''), $filters, 1000, true, 7)['list'], 'the last row gone');

	pg_assert_same(array(), ws_mail_rows_answer($list, workspace_mail_list_test_filters(array('view' => 'drafts')), 1000, true, 7), 'the Drafts view keeps its own list');
	pg_assert_same(array(), ws_mail_rows_answer($list, workspace_mail_list_test_filters(array('view' => 'blocked')), 1000, true, 7), 'so does Blocked');

	$strings = ws_mail_screen_js_strings();
	pg_assert_true(isset($strings['state_saved'], $strings['holder_saved']), 'the notices of a kept change');

	$script = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_mail.js'));
	$actions = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	pg_assert_contains("h.api('ws_mail_rows', data).then(function (result) {\n                var list = root.querySelector('.ws-mail-list');", $script, 'the list asked again with the address\'s filters');
	pg_assert_contains('ws_mail_rows_answer($list, $filters, time(), !empty($request[\'whole\']), (int) ($request[\'conversation\'] ?? 0))', $actions);
}

function test_workspace_mail_pane_on_a_phone()
{
	$css = str_replace("\r\n", "\n", (string) pg_css_bundle_text('assets/css/backend.min.css'));
	$script = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_mail.js'));
	$phone = substr($css, (int) strpos($css, '@media (max-width: 767.98px) {' . "\n" . '  .ws-mail-reading .ws-mail-columns {'));

	pg_assert_contains(".ws-mail-reading > #button_bar.pg-toolbar,\n  .ws-mail-reading > .ws-mail-check-line {\n    display: none;", $phone, 'the toolbar folds away while a mail is read on a phone');
	pg_assert_contains('.ws-mail-pane .ws-mail-item {', $phone, 'the mail keeps the width the paddings took');
	pg_assert_contains("if (phone()) {\n                        root.scrollIntoView({ block: 'start' });", $script, 'an opened mail starts on the first screen');
	pg_assert_contains("window.matchMedia('(max-width: 767.98px)').matches", $script, 'the same width as the stylesheet');
}

function test_workspace_mail_list_channel_ids()
{
	$boxes = array(
		array('channel_id' => '4', 'settings' => '{"routes":[{"match":"+sales","channel_id":9},{"match":"+help","channel_id":4}]}'),
		array('channel_id' => '0', 'settings' => null),
	);

	pg_assert_same(array(7, 4, 9), ws_mail_list_channel_ids($boxes, array('7', '4', '0')), 'the conversations\', the boxes\' and the routes\' channels, each once');
	pg_assert_same(array(), ws_mail_list_channel_ids(array(), array()));
}

// Held channels and memberships are answered without a query, with the same
// right as rows read one by one.
function test_workspace_mail_list_held_channels_send_no_query()
{
	$rows = &ws_channel_rows_held();
	$members = &ws_channel_membership_rows();
	$kept = array($rows, $members);
	$generation = (int) ($GLOBALS['ws_membership_generation'] ?? 0);

	$rows = array();

	foreach (array(910001 => 'public', 910002 => 'private', 910003 => 'mailbox', 910004 => 'mailbox') as $id => $kind) {
		$rows[$id] = array('id' => $id, 'name' => 'c' . $id, 'kind' => $kind);
		$members[$generation . ':' . $id . ':' . ws_person_key(77)] = ($id === 910003) ? array('channel_id' => $id, 'user_id' => 77) : null;
	}

	$before = pg_db_stats()['count'];
	$viewer = array('id' => 77, 'role' => 3, 'member' => true);
	$readable = array();

	foreach (array_keys($rows) as $id) {
		if (ws_can_read_channel($viewer, ws_channel($id))) {
			$readable[] = $id;
		}
	}

	$channels = ws_channels_by_ids(array('910002', 910001, 910002, 0));
	$sent = pg_db_stats()['count'] - $before;

	list($rows, $members) = $kept;

	pg_assert_same(array(910001, 910003), $readable, 'a public channel and the room the person is in, no other');
	pg_assert_same(array(910002, 910001), array_keys($channels), 'each asked channel once');
	pg_assert_same(0, $sent, 'no query a channel');
}

function test_workspace_mail_list_reads_no_row_alone()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/mail_list.php');
	$list = substr($source, strpos($source, 'function ws_mail_list($viewer'), strpos($source, 'function ws_mail_list_mails(') - strpos($source, 'function ws_mail_list($viewer'));

	pg_assert_same(false, strpos($list, 'ws_channel('), 'no channel read a row');
	pg_assert_true(strpos($list, "ws_people(array_column(\$rows, 'assignee_id'))") < strpos($list, 'ws_person_name('), 'the holders are read together before a row names one');

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/messages_mail.php');
	pg_assert_true(strpos($screen, 'ws_mail_list_hold_channels($viewer);') < strpos($screen, 'ws_mail_list_visible($viewer)'), 'the screen reads its channels before the first question about one');
	pg_assert_contains("if (!in_array(\$filters['view'], array('blocked', 'drafts'), true)) {\n    \$list = ws_mail_list(", $screen, 'no conversations are read for the views that draw none');
}

// Removing a mailbox leaves its conversations where they are: the tab stays
// while one of them can be read, else a room's mail would open nowhere.
function test_workspace_mail_list_visible_without_a_box()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');
	$body = substr($source, strpos($source, 'function ws_mail_list_visible('), strpos($source, 'function ws_mail_list_where(') - strpos($source, 'function ws_mail_list_visible('));
	$boxes = strpos($body, 'FROM ws_mail_boxes');
	$kept = strpos($body, 'SELECT DISTINCT channel_id FROM ws_mail_conversations');

	pg_assert_true(($boxes !== false) && ($kept !== false) && ($boxes < $kept), 'the boxes first, then the channels that hold conversations');
	pg_assert_contains('!isset($asked[(int) $channel_id])', $body, 'a channel a box named is not asked again');
}

// A WhatsApp or SMS conversation in the pane: headed by its customer, as its
// row is, and answered the way it came, never by e-mail.
function test_workspace_mail_pane_phone_conversation()
{
	$pane = array(
		'conversation' => array('id' => 4, 'channel_id' => 3, 'message_id' => 90, 'subject' => '', 'customer_name' => 'Ayşe', 'customer_email' => '', 'customer_phone' => '905551112233'),
		'channel' => array('id' => 3, 'name' => 'support'), 'box_name' => 'WhatsApp', 'can_post' => true, 'items' => array(), 'last_id' => 0,
	);

	pg_assert_contains('tabindex="-1">Ayşe</h2>', ws_mail_pane_html($pane, '/pg/'), 'the customer in the subject\'s place');
	$pane['conversation']['customer_name'] = '';
	pg_assert_contains('tabindex="-1">+905551112233</h2>', ws_mail_pane_html($pane, '/pg/'), 'or their number');
	$pane['conversation'] = array_merge($pane['conversation'], array('customer_email' => 'a@example.com', 'customer_phone' => ''));
	pg_assert_contains('tabindex="-1">' . h(lang('(no subject)')) . '</h2>', ws_mail_pane_html($pane, '/pg/'), 'an e-mail without one says so');

	$now = 1000000;
	$conversation = array('last_in_at' => $now - 3600);
	pg_assert_same(array('phone' => '', 'window' => 0), ws_mail_pane_phone_reply(array('transport' => 'imap'), $conversation, $now), 'e-mail');
	pg_assert_same(array('phone' => '', 'window' => 0), ws_mail_pane_phone_reply(null, $conversation, $now), 'a removed box');
	pg_assert_same(array('phone' => 'whatsapp', 'window' => 23 * 3600), ws_mail_pane_phone_reply(array('transport' => 'whatsapp'), $conversation, $now), 'the 24 hours');
	pg_assert_same(array('phone' => 'whatsapp', 'window' => 0), ws_mail_pane_phone_reply(array('transport' => 'whatsapp'), array('last_in_at' => $now - 90000), $now), 'passed: a template');
	pg_assert_same('none', ws_mail_pane_phone_reply(array('transport' => 'sms'), $conversation, $now)['phone'], 'no SMS provider here');

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_mail.js');
	pg_assert_contains("message[data.phone === 'whatsapp' ? 'whatsapp_reply' : (data.phone === 'sms' ? 'sms_reply' : 'mail_reply')] = data.reply;", $script, 'the pane answers by its transport');
	pg_assert_contains('phoneAnswer(place, after, data, message, view);', $script);
}

// Reading a mail or Mark all as read changes the number on the main menu at
// once, drawn as the server draws it, not on the next page.
function test_workspace_mail_menu_count_follows()
{
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_mail.js');
	$badge = substr($script, strpos($script, 'function badge(count)'), 1400);

	pg_assert_contains("each('#menu_item_9, #menu_item_27, #menu_panel_9 .pg-menu-panel-body > a[href$=\"messages_mail.php\"]'", $badge, 'the row, the pinned row and the entry the count is about');
	pg_assert_contains("'pg-menu-badge badge rounded-pill theme-danger'", $badge, 'the pill of the menu');
	pg_assert_contains('class="pg-menu-badge badge rounded-pill theme-danger"', pg_menu_count_badge(3), 'as the server draws it');
	pg_assert_contains("(count > 99) ? '99+'", $badge);
	pg_assert_true(isset(ws_mail_screen_js_strings()['menu_unread']), 'its title');
	pg_assert_false(strpos($script, '[data-ws-nav="mail"]') !== false, 'no tile that no page draws');
}

// Load more asked twice, or answered after the list was drawn anew, never
// writes the same page twice nor a page the list has not reached.
function test_workspace_mail_list_load_more_once()
{
	$script = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_mail.js'));
	$more = substr($script, strpos($script, 'function more(link)'), strpos($script, 'function refresh()') - strpos($script, 'function more(link)'));
	$asked = strpos($more, "link.getAttribute('aria-disabled') === 'true'");
	$gone = strpos($more, 'if (!root.contains(link))');

	pg_assert_true(($asked !== false) && ($asked < strpos($more, "h.api('ws_mail_rows'")), 'a second press waits for the first');
	pg_assert_true(($gone !== false) && ($gone < strpos($more, 'insertAdjacentHTML')), 'an answer for a list drawn anew is dropped');
	pg_assert_contains("mark(root.querySelector('[data-ws-mail-row=\"' + current + '\"]'));", $more, 'the open conversation is marked in a later page too');
}

// A row's words are the mail its time is of, and the pane reads in the order
// the mails were written, a Sent folder's older answer in its place.
function test_workspace_mail_list_newest_mail()
{
	pg_assert_same(5, ws_mail_list_newest_id(array('last_in_at' => 200, 'last_out_at' => 100), 7, 5), 'an older answer read later, or an automatic answer');
	pg_assert_same(7, ws_mail_list_newest_id(array('last_in_at' => 200, 'last_out_at' => 300), 7, 5), 'an answer after it');
	pg_assert_same(7, ws_mail_list_newest_id(array('last_in_at' => 0, 'last_out_at' => 300), 7, 0), 'a mail written from here');

	$row = function ($id, $direction, $sent_at, $state = '') {
		return array('id' => $id, 'direction' => $direction, 'sent_at' => $sent_at, 'send_state' => $state);
	};
	$ids = function ($items) {
		return array_column(ws_mail_pane_order($items), 'id');
	};

	pg_assert_same(array(1, 4, 2, 3), $ids(array($row(1, 'in', 100), $row(2, 'in', 300), $row(3, 'in', 400), $row(4, 'out', 200, 'external'))), 'before the mails written after it');
	pg_assert_same(array(1, 2, 3), $ids(array($row(1, 'in', 100), $row(2, 'out', 900), $row(3, 'out', 200, 'external'))), 'never past an answer of the panel');
	pg_assert_same(array(1, 2), $ids(array($row(1, 'in', 900), $row(2, 'out', 200, 'sent'))), 'a customer\'s wrong clock moves nothing else');
	pg_assert_same(array(1, 2), $ids(array($row(1, 'in', 900), $row(2, 'out', 0, 'external'))), 'no Date: as it came');
}
