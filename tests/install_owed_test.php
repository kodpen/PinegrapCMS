<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The last steps of a new installation are owed from the moment its site is
 * in place: kept beside its state without the password, run once by whichever
 * door finishes the versions, and a request the server cuts is posted again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_owed.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

function install_owed_test_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

function install_owed_test_design()
{
	return array('template' => 'bakery', 'name' => 'Bakery', 'starters' => array('home' => array()), 'look' => 'soft', 'palette' => 'warm');
}

function test_install_owed_new_keeps_what_the_steps_need_and_no_password()
{
	$owed = pg_install_owed_new('tr', array('title' => 'Fırın', 'organization_name' => 'Fırın Ltd'), '7', 1, install_owed_test_design());

	pg_assert_same('tr', $owed['language'], 'the starter language');
	pg_assert_same(array('title' => 'Fırın', 'organization_name' => 'Fırın Ltd'), $owed['site_name'], 'the site name values');
	pg_assert_same(7, $owed['user_id'], 'the administrator id as a number');
	pg_assert_same(true, $owed['admin_created'], 'whether the installer created the administrator');
	pg_assert_same('bakery', $owed['design']['template'], 'the design template');
	pg_assert_same('Bakery', $owed['design']['name'], 'its name for the line');
	pg_assert_same(array(), $owed['done'], 'nothing done yet');

	$keys = array_keys($owed);
	sort($keys);
	pg_assert_same(array('admin_created', 'design', 'done', 'language', 'search_closed', 'site_name', 'user_id'), $keys, 'no other key, the password above all');

	$plain = pg_install_owed_new('en', array(), 3, false, null);
	pg_assert_same(null, $plain['design'], 'no design template');
	pg_assert_same(array(), $plain['site_name'], 'no site name typed');
	pg_assert_same(null, pg_install_owed_new('en', 'x', 3, false, array('template' => ''))['design'], 'an empty template is none');
	pg_assert_same(false, $owed['design']['baseline'], 'a design without the flag came from a starter site');
	pg_assert_same(true, pg_install_owed_new('de', array(), 3, true, array('template' => 'bakery', 'baseline' => true))['design']['baseline'], 'a site from the baseline tells the template request so');
}

function test_install_owed_pending_for_a_starter_site()
{
	$owed = pg_install_owed_new('tr', array('title' => 'A', 'organization_name' => 'A'), 1, true, null);

	pg_assert_same(
		array('legal_documents', 'secure_settings', 'image_preview', 'structured_data', 'site_name', 'image_cap', 'webp', 'scheduled_checks', 'admin_dashboard', 'new_site_mark', 'shipping_mail', 'metric_units', 'search_closed'),
		pg_install_owed_pending($owed),
		'every step but the design template, in order');

	$owed['design'] = install_owed_test_design();
	$pending = pg_install_owed_pending($owed);
	pg_assert_true(in_array('design_template', $pending, true), 'a chosen template is owed');
	pg_assert_false(in_array('shipping_mail', $pending, true), 'the template request switches on the shipping e-mail');

	$owed['site_name'] = array();
	pg_assert_false(in_array('site_name', pg_install_owed_pending($owed), true), 'no name typed, no name step');
}

function test_install_owed_pending_for_a_backup()
{
	pg_assert_same(array('admin_dashboard'), pg_install_owed_pending(pg_install_owed_new('', array(), 4, true, null)), 'a backup gets only the new dashboard of the administrator the installer created');
	pg_assert_same(array(), pg_install_owed_pending(pg_install_owed_new('', array(), 4, false, null)), 'and nothing when the backup had the administrator');
	pg_assert_same(array(), pg_install_owed_pending(null), 'no state owes nothing');
	pg_assert_same(array(), pg_install_owed_pending('owed'), 'nor does a broken one');
}

function test_install_owed_pending_skips_what_is_done()
{
	$owed = pg_install_owed_new('en', array(), 1, false, null);
	$owed['done'] = array('legal_documents', 'secure_settings', 'image_preview', 'structured_data', 'image_cap', 'search_closed');

	pg_assert_same(array('webp', 'scheduled_checks', 'new_site_mark', 'shipping_mail', 'metric_units'), pg_install_owed_pending($owed), 'a step written down as done never runs again');

	$owed['done'] = pg_install_owed_keys();
	pg_assert_same(array(), pg_install_owed_pending($owed), 'all done');
}

// A new site starts on kilograms and centimetres; the upgrade gave every
// site pounds and inches.
function test_install_owed_new_site_takes_metric_units()
{
	$source = pg_test_function_source('pg_install_owed_step');

	pg_assert_contains("case 'metric_units':", $source);
	pg_assert_contains("install_column_exists('config', 'ecommerce_metric_units')", $source, 'only once the column is there');
	pg_assert_contains('db("UPDATE config SET ecommerce_metric_units = 1");', $source);
}

// A new site describes its pages with structured data (JSON-LD) from its
// first day; the column's default stays 0, so an upgrade and a restored
// backup keep their value.
function test_install_owed_new_site_takes_structured_data()
{
	$owed = pg_install_owed_new('en', array(), 1, false, null);
	pg_assert_true(in_array('structured_data', pg_install_owed_pending($owed), true), 'a starter site owes it');
	pg_assert_false(in_array('structured_data', pg_install_owed_pending(pg_install_owed_new('', array(), 4, true, null)), true), 'a restored backup does not');

	$keys = pg_install_owed_keys();
	pg_assert_same(array_search('image_preview', $keys, true) + 1, array_search('structured_data', $keys, true), 'beside the large image previews');

	$source = pg_test_function_source('pg_install_owed_step');

	pg_assert_contains("case 'structured_data':", $source);
	pg_assert_contains("install_column_exists('config', 'strutured_data')", $source, 'only once the column is there');
	pg_assert_contains('db("UPDATE config SET strutured_data = 1");', $source);
}

function test_install_owed_restore_takes_the_fixed_id()
{
	$source = install_owed_test_source('includes/fn/backup_restore.php');

	pg_assert_contains("function pg_restore_begin(\$folder, \$database, \$host, \$id = '', \$fresh = false)", $source, 'the restore can begin with the id the installation fixed');
	pg_assert_contains("(preg_match('/^[a-f0-9]{16}$/', \$id) === 1)) ? \$id : bin2hex(random_bytes(8))", $source, 'only a well-formed id is taken');
}

function test_install_owed_installer_wiring()
{
	$source = install_owed_test_source('install/index.php');

	// The session holds the id before anything is sent, so a killed request still lets the
	// next post through the lock.
	$session_at = strpos($source, "\$_SESSION['software']['install']['continue_id'] = \$install_restore_new_id;");
	$flush_at = strpos($source, 'session_write_close();', (int) $session_at);
	$stream_at = strpos($source, 'start_install_stream();', (int) $session_at);
	pg_assert_true(($session_at !== false) && ($flush_at > $session_at) && ($stream_at > $flush_at), 'the session is written with the id before the stream starts');
	pg_assert_contains("'restore' => (string) \$install_progress_restore_id", $source, 'the progress file names the installation for the screen');

	// The owed steps are written with the state, and every door runs them.
	$owed_at = strpos($source, "\$install_restore['owed'] = pg_install_owed_new(");
	$save_at = strpos($source, '$install_restore_save();', (int) $owed_at);
	$versions_at = strpos($source, "'deadline' => \$install_versions_deadline");
	pg_assert_true(($owed_at !== false) && ($save_at > $owed_at) && ($versions_at > $save_at), 'what the last steps need is saved before the versions run');
	pg_assert_contains('pg_install_owed_run($install_restore, $install_restore_save, true)', $source, 'the installing screen runs them through the state');
	pg_assert_true(substr_count($source, 'pg_install_owed_finish(') >= 3, 'the upgrade screen, its fallback and the installer opened again run them too');
	pg_assert_contains("'owed' => (\$owed === null) ? array() : \$owed['lines']", $source, 'the upgrade step answer lists what was applied');
	pg_assert_contains('$output_install_owed = pg_install_owed_notice_html(', $source, 'the installer opened again says what was applied');
	pg_assert_contains("&& (\$output_install_owed == '')) {", $source, 'and does not send the administrator away before it has');

	// The inline steps are gone: one place runs them.
	pg_assert_false(strpos($source, "db(\"UPDATE config SET max_image_preview_large = 1\");") !== false, 'no second copy of the last steps');

	// A frame that ends without its end is posted again; "stopped" only at the same point twice.
	pg_assert_contains('pg_install_poll_after_cut(5);', $source, 'the frame posts again after a cut');
	pg_assert_contains('if ((id) && (point !== pg_install_cut_point)) {', $source, 'unless it was cut at the same point before');
	pg_assert_contains('onclick=\\"pg_install_continue_after_cut();\\"', $source, 'the stopped message continues with a button');
}

function test_install_owed_runner_writes_each_step_down_as_it_runs()
{
	$source = install_owed_test_source('includes/fn/install_owed.php');

	$step_at = strpos($source, '$step = pg_install_owed_step($key, $state[\'owed\']);');
	$done_at = strpos($source, "\$state['owed']['done'][] = \$key;");
	$save_at = strpos($source, 'call_user_func($save);');
	pg_assert_true(($step_at !== false) && ($done_at > $step_at) && ($save_at > $done_at), 'run, write down, save: one step at a time');
	pg_assert_contains('GET_LOCK(', $source, 'two doors at once do not both run them');
	pg_assert_false(stripos($source, 'admin_password') !== false, 'the password never reaches the owed steps');
}

function test_install_owed_result_screen_only_when_something_was_applied()
{
	$applied = array('busy' => false, 'lines' => array(array('Site name', 'Fırın', 'ok')), 'pending' => array(), 'design_key' => '');
	pg_assert_true(pg_install_owed_is_result($applied), 'applied steps make the result screen');

	$design = array('busy' => false, 'lines' => array(), 'pending' => array('design'), 'design_key' => 'abc');
	pg_assert_true(pg_install_owed_is_result($design), 'a design template still to send makes the result screen');

	$busy = array('busy' => true, 'lines' => array(), 'pending' => array('site_name'), 'design_key' => '');
	pg_assert_false(pg_install_owed_is_result($busy), 'a lock held by another door leaves the existing-site screen');

	$nothing = array('busy' => false, 'lines' => array(), 'pending' => array(), 'design_key' => '');
	pg_assert_false(pg_install_owed_is_result($nothing), 'nothing applied leaves the existing-site screen');
}

function test_install_owed_notice_leads_to_the_panel_on_the_result_screen()
{
	$answer = array('busy' => false, 'lines' => array(array('Site name', 'Fırın', 'ok')), 'pending' => array(), 'design_key' => 'k1');

	$result = pg_install_owed_notice_html($answer, true);
	pg_assert_contains('href="../welcome.php"', $result, 'the main button goes where "Back to the control panel" goes');
	pg_assert_contains('class="pg-button pg-button-fill"', $result, 'as the primary button');
	pg_assert_contains(lang('Go to the control panel'), $result, 'labelled "Go to the control panel"');
	pg_assert_contains('id="pg_design_apply" data-key="k1"', $result, 'a design template still owed keeps its request');
	pg_assert_contains('<li>Site name <span class="fg-secondary">Fırın</span></li>', $result, 'the list of what was applied');

	pg_assert_false(strpos(pg_install_owed_notice_html($answer), 'welcome.php') !== false, 'the notice beside the wizard has no button of its own');
}

// A restored backup is owed only the new dashboard of the administrator the
// installer created, a step with no line of its own: the installer opened
// again said "nothing left to apply" beside the existing-site warning.
function test_install_owed_result_screen_when_only_a_silent_step_ran()
{
	$silent = array('busy' => false, 'lines' => array(), 'ran' => array('admin_dashboard'), 'pending' => array(), 'design_key' => '');
	pg_assert_true(pg_install_owed_is_result($silent), 'a step that ran without a line still makes the result screen');

	$html = pg_install_owed_notice_html($silent, true);
	pg_assert_contains(h(lang('The installation was not finished: its last steps were applied now.')), $html, 'the notice says the last steps were applied');
	pg_assert_false(strpos($html, h(lang('The installation had nothing left to apply.'))) !== false, 'not that nothing was left');

	$source = install_owed_test_source('includes/fn/install_owed.php');
	pg_assert_contains("\$answer['ran'][] = \$key;", $source, 'the run lists every step it ran');
}

// Another window holding the lock has applied nothing yet: the notice asks to
// wait, so it is no green success with a check mark.
function test_install_owed_busy_notice_is_not_a_success()
{
	$busy = array('busy' => true, 'lines' => array(), 'ran' => array(), 'pending' => array('site_name'), 'design_key' => '');

	$html = pg_install_owed_notice_html($busy);
	pg_assert_contains(h(lang('The last steps of the installation are being applied in another window. Refresh this screen in a minute.')), $html, 'it says another window applies them');
	pg_assert_contains('alert theme-info', $html, 'as information');
	pg_assert_contains('bi-hourglass-split', $html, 'with a waiting mark');
	pg_assert_false(strpos($html, 'theme-success') !== false, 'not as a success');
	pg_assert_false(strpos($html, 'bi-check-circle-fill') !== false, 'without the check mark');
}

// A design template still owed is installed by the template's request, which
// removes every page and page style the site has as the starter's. A door
// without a screen (a cron or command-line upgrade) leaves it owed; days
// later, the installer opened again must not install it over a site that has
// been worked on. The same day as the note's own limit.
function test_install_owed_design_template_is_owed_for_a_day_only()
{
	$now = 1764590000;

	$owed = pg_install_owed_new('tr', array(), 7, true, install_owed_test_design(), $now);
	pg_assert_same($now, $owed['design']['created'], 'the design remembers when the site was put in place');

	pg_assert_false(pg_install_owed_design_expired($owed, $now + 3600), 'an hour later it is still owed');
	pg_assert_false(pg_install_owed_design_expired($owed, $now + 86400), 'up to a day');
	pg_assert_true(pg_install_owed_design_expired($owed, $now + 86401), 'not after a day');

	$older = $owed;
	unset($older['design']['created']);
	pg_assert_false(pg_install_owed_design_expired($older, $now + 86401 * 30), 'a state written before the date was kept is not judged');
	pg_assert_false(pg_install_owed_design_expired(pg_install_owed_new('tr', array(), 7, true, null, $now), $now + 86401), 'no design template, nothing to expire');

	$source = install_owed_test_source('includes/fn/install_owed.php');
	pg_assert_contains("if ((\$key === 'design_template') && pg_install_owed_design_expired(\$state['owed'], time())) {", $source, 'the run gives the design template up once it is too old');
	pg_assert_false(pg_install_owed_note_waits(pg_install_owed_test_done_design($now), true, $now + 86401), 'and does not write its note again');
}

// A step that could not do its work ("the note for the design template could
// not be written", a design template given up) is a warning: in the list of
// what was applied it is marked, and not read as one more success.
function test_install_owed_notice_marks_a_warning_line()
{
	$answer = array('busy' => false, 'lines' => array(array('Named the site', 'Fırın', 'ok'), array('Not installed', 'Bakery', 'warning')), 'ran' => array('site_name', 'design_template'), 'pending' => array(), 'design_key' => '');

	$html = pg_install_owed_notice_html($answer, true);
	pg_assert_contains('<li>Named the site <span class="fg-secondary">Fırın</span></li>', $html, 'an applied step as before');
	pg_assert_contains('<li class="fg-warning"><i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i><span class="visually-hidden">' . h(lang('Warning')) . ': </span>Not installed <span class="fg-secondary">Bakery</span></li>', $html, 'a warning marked as one');
}

// A state whose design template step ran (its note written) at $now.
function pg_install_owed_test_done_design($now)
{
	$owed = pg_install_owed_new('tr', array(), 7, true, install_owed_test_design(), $now);
	$owed['done'] = pg_install_owed_pending($owed);

	return $owed;
}

// A design template is owed until it is installed or given up after a day:
// its note having been written does not pay it. While the note waits, the
// state stays.
function test_install_owed_note_waits_until_the_template_is_in_place()
{
	$now = 1764590000;
	$owed = pg_install_owed_test_done_design($now);

	pg_assert_same(array(), pg_install_owed_pending($owed), 'every step ran');
	pg_assert_true(pg_install_owed_note_waits($owed, true, $now + 60), 'the note written and still there: the template is still owed');
	pg_assert_true(pg_install_owed_outstanding($owed, true, $now + 60), 'so the installation still owes something');
	pg_assert_false(pg_install_owed_note_waits($owed, false, $now + 60), 'the note gone: the template request took it');
	pg_assert_false(pg_install_owed_outstanding($owed, false, $now + 60), 'nothing owed');
	pg_assert_false(pg_install_owed_note_waits($owed, true, $now + 86401), 'given up after a day');

	$plain = pg_install_owed_new('tr', array(), 7, true, null, $now);
	$plain['done'] = pg_install_owed_pending($plain);
	pg_assert_false(pg_install_owed_note_waits($plain, true, $now), 'no design template, no note to wait for');

	$fresh = pg_install_owed_new('tr', array(), 7, true, install_owed_test_design(), $now);
	pg_assert_false(pg_install_owed_note_waits($fresh, true, $now), 'a step not run yet is owed as a step, not as a waiting note');
	pg_assert_true(pg_install_owed_outstanding($fresh, false, $now), 'and owed');
	pg_assert_false(pg_install_owed_outstanding(null, true, $now), 'no state, nothing owed');
}

// A cut between the template's note and the last frame (the confirmation
// e-mail, the result) lost the key: the state and the session's id were
// already gone, and the resent request met the lock.
function test_install_owed_cut_last_request_keeps_the_key()
{
	$source = install_owed_test_source('install/index.php');

	$waits_at = strpos($source, '$install_note_waits = pg_install_owed_note_waits($install_restore[\'owed\'], is_file(pg_install_owed_design_note_path()), time());');
	$clear_at = strpos($source, "if ((\$install_owed_result['busy'] == false) && (\$install_owed_result['gone'] == false) && (count(\$install_owed_result['pending']) == 0) && (\$install_note_waits == false)) {");
	$unset_at = strpos($source, "unset(\$_SESSION['software']['install']['continue_id']);", (int) $clear_at);
	pg_assert_true(($waits_at !== false) && ($clear_at > $waits_at), 'the state stays while the note waits');
	pg_assert_true(($unset_at > $clear_at) && (strpos(substr($source, $clear_at, $unset_at - $clear_at), 'if ($install_note_waits == false) {') !== false), 'and the session keeps the id that opens the lock');

	$owed = install_owed_test_source('includes/fn/install_owed.php');
	pg_assert_contains("if (!pg_install_owed_outstanding(\$state['owed'], pg_install_design_waits(pg_install_owed_design_note_path()), time())) {", $owed, 'the other doors do not drop a state whose note waits');
	pg_assert_contains("if (!\$answer['busy'] && !\$answer['gone'] && !pg_install_owed_outstanding(\$state['owed'], pg_install_design_waits(pg_install_owed_design_note_path()), time())) {", $owed, 'and drop it only when nothing is owed');
}

// The template's own request puts it in place: that pays the debt.
function test_install_owed_template_request_ends_the_state()
{
	$now = 1764590000;
	$state = array('id' => 'a1', 'phase' => 'upgrade', 'owed' => pg_install_owed_test_done_design($now));
	pg_assert_true(pg_install_owed_settled_by_template($state), 'every step ran: the template ends the state');

	$open = $state;
	$open['owed']['done'] = array('legal_documents');
	pg_assert_false(pg_install_owed_settled_by_template($open), 'a step still owed keeps it');

	$restoring = $state;
	$restoring['phase'] = 'dump';
	pg_assert_false(pg_install_owed_settled_by_template($restoring), 'a restore still loading is not touched');
	pg_assert_false(pg_install_owed_settled_by_template(null), 'no state');
	pg_assert_false(pg_install_owed_settled_by_template(array('id' => 'a1', 'phase' => 'upgrade')), 'a state without owed steps');

	$source = install_owed_test_source('includes/install_design_template.php');
	$done_at = strpos($source, "\$idt_state['done'] = true;");
	$clear_at = strpos($source, 'if (pg_install_owed_settled_by_template(pg_restore_state_read())) {');
	pg_assert_true(($done_at !== false) && ($clear_at > $done_at), 'the request ends the state once the template is written');
}

// The panel sends an administrator to the owed run: a GET of a screen, once a
// session, never a background call.
function test_install_owed_panel_sends_an_administrator_once()
{
	$screen = array('REQUEST_METHOD' => 'GET', 'SCRIPT_NAME' => '/pinegrap/welcome.php', 'HTTP_SEC_FETCH_DEST' => 'document', 'HTTP_ACCEPT' => 'text/html');

	pg_assert_true(pg_install_owed_panel_request($screen, 0, false, '/pinegrap'), 'an administrator opening a panel screen');
	pg_assert_false(pg_install_owed_panel_request($screen, 0, true, '/pinegrap'), 'once a session');
	pg_assert_false(pg_install_owed_panel_request($screen, 2, false, '/pinegrap'), 'not a manager');
	pg_assert_false(pg_install_owed_panel_request($screen, 1, false, '/pinegrap'), 'not a designer');
	pg_assert_false(pg_install_owed_panel_request(array('REQUEST_METHOD' => 'POST') + $screen, 0, false, '/pinegrap'), 'not a post');
	pg_assert_false(pg_install_owed_panel_request(array('HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest') + $screen, 0, false, '/pinegrap'), 'not an XHR');
	pg_assert_false(pg_install_owed_panel_request(array('HTTP_SEC_FETCH_DEST' => 'empty') + $screen, 0, false, '/pinegrap'), 'not a fetch');
	pg_assert_false(pg_install_owed_panel_request(array('SCRIPT_NAME' => '/pinegrap/api.php') + $screen, 0, false, '/pinegrap'), 'not the API');
	pg_assert_false(pg_install_owed_panel_request(array('SCRIPT_NAME' => '/index.php') + $screen, 0, false, '/pinegrap'), 'not a site page');
	pg_assert_false(pg_install_owed_panel_request(array('SCRIPT_NAME' => '/pinegrap/includes/x.php') + $screen, 0, false, '/pinegrap'), 'not a script below the panel');

	$old = $screen;
	unset($old['HTTP_SEC_FETCH_DEST']);
	pg_assert_true(pg_install_owed_panel_request($old, 0, false, '/pinegrap'), 'a browser without fetch metadata asking for a page');
	$old['HTTP_ACCEPT'] = 'application/json';
	pg_assert_false(pg_install_owed_panel_request($old, 0, false, '/pinegrap'), 'but not one asking for data');

	$auth = install_owed_test_source('includes/fn/auth.php');
	$gate_at = strpos($auth, "\n    pg_require_current_schema();\n");
	$send_at = strpos($auth, 'pg_require_owed_install_run($row);');
	pg_assert_true(($gate_at !== false) && ($send_at > $gate_at), 'validate_user() sends after the schema gate, once the user is known');

	$function_at = strpos($auth, 'function pg_require_owed_install_run(');
	$body = substr($auth, (int) $function_at, 2500);
	$file_at = strpos($body, 'is_file(pg_restore_state_path())');
	$load_at = strpos($body, "require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_owed.php');");
	$mark_at = strpos($body, "\$_SESSION['software']['install_owed_checked'] = true;");
	$go_at = strpos($body, "/install/index.php');");
	pg_assert_true(($function_at !== false) && ($file_at !== false) && ($load_at > $file_at), 'nothing is loaded while the state file is missing');
	pg_assert_true(($mark_at !== false) && ($go_at > $mark_at), 'the session is marked before it is sent, so a lock held elsewhere makes no loop');
}

// The installer opened again lists the template's rows when it is installed,
// and its "Try again" looks like the button beside it.
function test_install_owed_reopened_screen_shows_the_template_rows()
{
	$source = install_owed_test_source('install/index.php');

	pg_assert_contains('function pg_install_design_row(index, label, detail, state) {', $source, 'the template rows have one writer');
	pg_assert_contains('var list = $("#pg_install_owed ul");', $source, 'which lists them in the notice when there is no console');
	pg_assert_false(strpos($source, 'class=\"btn btn-solid theme-primary\" onclick=\"pg_install_apply_design();\"') !== false, 'the old look of "Try again" is gone');
	pg_assert_contains('class=\"pg-button pg-button-fill\" onclick=\"pg_install_apply_design();\"', $source, '"Try again" is the filled button, as "Go to the control panel"');
}

// The table the old address is kept in arrives with the versions when the
// backup is older, and they may finish in another request or at another door.
function test_install_owed_the_old_address_of_a_moved_backup()
{
	$owed = pg_install_owed_new('', array(), 1, false, null, 1000);
	pg_assert_same(array(), pg_install_owed_pending($owed), 'a backup restored at its own address owes nothing');

	$owed['moved'] = array('hostname' => 'shop.example', 'path' => '/');
	pg_assert_same(array('old_address'), pg_install_owed_pending($owed), 'at another address the old one is written down');

	$owed['done'] = array('old_address');
	pg_assert_same(array(), pg_install_owed_pending($owed), 'once');

	$starter = pg_install_owed_new('en', array(), 1, false, null, 1000);
	$starter['moved'] = null;
	pg_assert_false(in_array('old_address', pg_install_owed_pending($starter), true), 'a new site was nowhere before');
}

// What a restore on another server has to say later is written after the versions, too.
function test_install_owed_a_restore_on_another_server()
{
	$owed = pg_install_owed_new('', array(), 1, false, null, 1000);
	$owed['old_server'] = true;
	$owed['secure_mode_off'] = true;
	pg_assert_same(array('old_server', 'secure_mode_off'), pg_install_owed_pending($owed));

	$starter = array('old_server' => true, 'secure_mode_off' => true) + pg_install_owed_new('en', array(), 1, false, null, 1000);
	pg_assert_same(array(), array_intersect(array('old_server', 'secure_mode_off'), pg_install_owed_pending($starter)), 'a new site has no old server');
}

// A door that loads this file alone reaches every step: what the installer's other
// files write is loaded by the step itself. One child run a step, so none loads for the
// next. What functions.php defines is stubbed or missing there, so only a function of
// includes/fn/install_*.php counts.
function test_install_owed_steps_run_with_only_their_own_file_loaded()
{
	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function install_column_exists($table, $column) { return false; }
function pg_booking_settings_start() {}
function db($sql) { return ''; }
require $pg_dir . '/includes/fn/install_owed.php';
$own = '';
foreach (glob($pg_dir . '/includes/fn/install_*.php') as $file) {
    $own .= file_get_contents($file);
}
$owed = pg_install_owed_new('en', array('title' => 'A', 'organization_name' => 'A'), 1, true, null);
$owed['answers'] = array('purpose' => 'shop', 'design_later' => true, 'problem_report' => 1);
$missing = '';
try {
    pg_install_owed_step($step, $owed);
} catch (Error $error) {
    if (preg_match('/undefined function (\w+)\(/', $error->getMessage(), $name) && (strpos($own, 'function ' . $name[1] . '(') !== false)) {
        $missing = $name[1];
    }
}
echo json_encode(array('missing' => $missing));
PHP;

	foreach (array('search_closed', 'secure_settings', 'new_site_mark', 'shipping_mail', 'site_purpose', 'design_later', 'problem_report') as $step) {
		$result = pg_test_php_run('$step = ' . var_export($step, true) . ";\n" . $script);

		if ($result === null) {
			return;
		}

		pg_assert_same(array('missing' => ''), $result, $step . ' finds the functions it calls');
	}
}
