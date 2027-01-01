<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the line an application's save of a form record leaves
 * (includes/fn/form_app_saves.php), and from when on a record without one was
 * saved by no application.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

/** The functions with the trail and the settings row answered by variables. */
function form_app_saves_test_run($ask, $row = '', $audit = 'true', $years = 0)
{
	return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
$row = ' . var_export($row, true) . '; $lines = array(); $audit = ' . $audit . '; $saves = true;
function pg_audit_ready() { return $GLOBALS["audit"] !== null; }
function e($text) { return $text; } function db_q($sql, $params) { $GLOBALS["renewed"][] = $params[1]; return true; }
function pg_audit($action, $type, $id, $before, $after, $label) { $GLOBALS["lines"][] = array($action, $type, $id, $after, $label); return $GLOBALS["audit"]; }
function pg_config_text_save($name, $value) { if ($GLOBALS["saves"]) { $GLOBALS["row"] = $value; } return $GLOBALS["saves"]; }
function db_value($sql) { return (strpos($sql, "MIN(") !== false) ? ($GLOBALS["oldest"] ?? 1) : ((strpos($sql, "audit_log") !== false) ? ($GLOBALS["there"] ?? 0) : $GLOBALS["row"]); }
function pg_schema_has($table, $column = "") { return false; }
require PG_FUNCTIONS_DIR . "/includes/fn/privacy_retention.php";
require PG_FUNCTIONS_DIR . "/includes/fn/form_app_saves.php";
' . $ask);
}

function test_form_app_saves_leave_a_line()
{
	$run = form_app_saves_test_run('echo json_encode(array(pg_form_app_saved("7", "ABC", "Claude"), $lines, $row));', '5000');
	pg_assert_same(array(true, array(array('saved_by_app', 'submitted_form', 7, array('application' => 'Claude'), 'ABC')), '5000'), $run);

	$run = form_app_saves_test_run('echo json_encode(array(pg_form_app_saved(7, "ABC", "Claude"), $row));', '5000', 'false');
	pg_assert_same(array(false, ''), $run, 'a line that could not be written: the time begins anew');
}

function test_form_app_saves_since_when()
{
	$run = form_app_saves_test_run('echo json_encode(array(pg_form_app_saves_since(6000), $row, pg_form_app_saves_since(9000)));');
	pg_assert_same(array(9600, '9600', 9600), $run, 'the first question sets the day, the next one keeps it');

	pg_assert_same(true, form_app_saves_test_run('echo json_encode(pg_form_app_saves_since(6000) === PHP_INT_MAX);', '5000', 'null'), 'no audit trail');
	pg_assert_same(true, form_app_saves_test_run('$saves = false; echo json_encode(pg_form_app_saves_since(6000) === PHP_INT_MAX);'), 'the day could not be kept');

	pg_assert_same(5500, form_app_saves_test_run('$oldest = 5500; echo json_encode(pg_form_app_saves_since(6000));', '5000'), 'the trail was cut by a shorter keep');
	pg_assert_same(6000, form_app_saves_test_run('$oldest = 0; echo json_encode(pg_form_app_saves_since(6000));', '5000'), 'an empty trail tells nothing');

	$run = form_app_saves_test_run('$now = 1800000000; echo json_encode(array(pg_form_app_saves_since($now), pg_privacy_retention_cutoff(pg_audit_retention_years(), $now)));', '5000');
	pg_assert_same($run[1] > 0 ? $run[1] : 5000, $run[0], 'lines the trail no longer keeps tell nothing');
}

// A record saved again and again, and a run that goes on, have one line each.
function test_form_app_saves_renew_their_line()
{
	$run = form_app_saves_test_run('$renewed = array(); $there = 44; echo json_encode(array(pg_form_app_saved(7, "ABC", "Claude"), pg_form_import_kept(3, "run", 5), $lines, $renewed));', '5000');
	pg_assert_same(array(true, true, array(), array('44', '44')), $run);

	$run = form_app_saves_test_run('echo json_encode(array(pg_form_import_kept(3, "run", 5), $lines[0][1], $lines[0][2], $lines[0][3]));', '5000');
	pg_assert_same(array(true, 'form_records', 3, array('from' => 5)), $run);
}

// Each handler that writes a record leaves the line, after its write.
function test_form_app_saves_each_import_has_its_own_line()
{
	$labels = form_app_saves_test_run('pg_form_import_kept(3, "", 5); pg_form_import_kept(3, "", 9); pg_form_import_kept(3, "run", 9); echo json_encode(array_column($lines, 4));', '5000');
	pg_assert_same(3, count(array_unique($labels)), 'an import without a mark never renews the line of another');
	pg_assert_false(in_array(substr(sha1(''), 0, 16), $labels, true));
	pg_assert_same(array(16, 16, 16), array_map('strlen', $labels));
	pg_assert_same(substr(sha1('run'), 0, 16), $labels[2], 'the parts of one run share theirs');

	// A direct import keeps its mark in the run's head, so one that was cut
	// off goes on under it.
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/import_submitted_forms.php');
	$file = substr($source, strpos($source, "pg_list_run_file('submitted_forms'"), 500);
	pg_assert_contains("'run'     => bin2hex(random_bytes(8))", $file);
	pg_assert_contains("\$run['head']['run'] ?? ''", $source, 'and one begun before it had a mark');
}

function test_form_app_saves_every_handler()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');

	foreach (array('api_form_submission_create' => 'pg_submitted_form_create(', 'api_form_submission_update' => 'pg_record_revision_after(', 'api_form_submission_revision_restore' => 'pg_record_revision_restore_values(') as $function => $write) {
		$start = strpos($source, "function " . $function . "(");
		$body = substr($source, $start, strpos($source, "\n}", $start) - $start);
		pg_assert_true((strpos($body, $write) !== false) && (strpos($body, 'pg_form_app_saved(') > strpos($body, $write)), $function);
	}
}

/**
 * Every place that writes the answers of a record or an order, by file and
 * function, and who stands behind it:
 * person    staff on a screen; the forms row names them
 * visitor   sent from the site; the row holds what a visit leaves
 * order     the answers of an order's lines, or a record an order made
 * journal   a change of the Workspace, in ws_ai_changes with who proposed it
 * line      leaves its own line (form_app_saves.php)
 * importer  the site importer, whose import_items name each record
 * empties   only takes answers away
 * part      a part others call; its callers stand in the list
 */
function form_app_saves_test_writers()
{
	return array(
		'add_submitted_form.php '                                                  => 'person',
		'cart_action.php '                                                         => 'order',
		'custom_form.php '                                                         => 'visitor',
		'delete_fields.php '                                                       => 'empties',
		'delete_order.php delete_order_locked'                                     => 'order',
		'edit_field.php '                                                          => 'empties',
		'edit_submitted_form.php '                                                 => 'person',
		'express_order.php '                                                       => 'order',
		'import_submitted_forms.php showColumns'                                   => 'line',
		'includes/api/resources/forms.php api_form_submission_create'              => 'line',
		'includes/api/resources/forms.php api_form_submission_revision_restore'    => 'line',
		'includes/api/resources/forms.php api_form_submission_update'              => 'line',
		'includes/fn/application_jurors.php pg_application_fix_save'               => 'person',
		'includes/fn/bundle_part_forms.php pg_bundle_part_answers_gone_drop'       => 'order',
		'includes/fn/cart_form_reads.php pg_cart_form_answers_store'               => 'order',
		'includes/fn/cart_held.php pg_cart_held_remove'                            => 'order',
		'includes/fn/cart_link_owner.php pg_cart_link_reset_billing'               => 'order',
		'includes/fn/cart_product_changes.php pg_cart_take_unshipped_lines'        => 'order',
		'includes/fn/cart_sign_in.php pg_guest_order_forget_person'                => 'order',
		'includes/fn/collection_rows.php pg_coll_rows_db_ops'                      => 'person',
		'includes/fn/custom_form.php _pg_cf_seed_given_records'                    => 'line',
		'includes/fn/custom_form.php pg_cf_seed_sample_records'                    => 'line',
		'includes/fn/custom_form.php submit_custom_form'                           => 'visitor',
		'includes/fn/ecommerce.php add_order_item'                                 => 'order',
		'includes/fn/ecommerce.php pg_order_drop_saved_lines'                      => 'order',
		'includes/fn/ecommerce.php pg_ship_to_after_line_left'                     => 'order',
		'includes/fn/ecommerce.php remove_order_item'                              => 'order',
		'includes/fn/form_answer_replace.php pg_form_answer_replace'               => 'part',
		'includes/fn/form_answers.php pg_form_answers_delete_field'                => 'empties',
		'includes/fn/form_finish.php pg_form_finish_sign'                          => 'person',
		'includes/fn/order_completion.php pg_order_complete_line_form_create'      => 'order',
		'includes/fn/order_completion.php pg_order_complete_line_form_update'      => 'order',
		'includes/fn/order_follow.php pg_order_follow_pieces_write'                => 'order',
		'includes/fn/order_follow.php pg_order_follow_remove'                      => 'order',
		'includes/fn/order_line_answers.php pg_order_line_answers_write'           => 'order',
		'includes/fn/order_reorder_forms.php pg_order_reorder_forms_copy'          => 'order',
		'includes/fn/order_reorder_forms.php pg_order_reorder_part_mark'           => 'order',
		'includes/fn/place_map.php pg_place_map_write_value'                       => 'person',
		'includes/fn/privacy_kept_threads.php pg_privacy_kept_replace'             => 'empties',
		'includes/fn/product_form_pieces.php pg_product_form_clear_unposted'       => 'order',
		'includes/fn/product_form_uploads.php pg_pfu_cart_reset'                   => 'order',
		'includes/fn/product_form_uploads.php pg_pfu_copy_to_submission'           => 'order',
		'includes/fn/product_form_uploads.php pg_pfu_drop_units_above'             => 'order',
		'includes/fn/product_form_uploads.php pg_pfu_keep'                         => 'order',
		'includes/fn/product_form_uploads.php pg_pfu_remove_unit_answer'           => 'order',
		'includes/fn/product_form_uploads.php pg_pfu_sweep_run'                    => 'order',
		'includes/fn/record_edit.php pg_rec_edit_write'                            => 'person',
		'includes/fn/record_import.php pg_record_import_write_locked'              => 'line',
		'includes/fn/record_import.php pg_record_import_write_new'                 => 'line',
		'includes/fn/record_new.php pg_rec_new_write'                              => 'person',
		'includes/fn/record_revisions.php pg_record_revision_restore_files'        => 'part',
		'includes/fn/record_revisions.php pg_record_revision_restore_values'       => 'part',
		'includes/fn/rich_text_record.php pg_record_rich_text_given'               => 'empties',
		'includes/fn/signature.php pg_signature_store_pending'                     => 'part',
		'includes/fn/submitted_form_writes.php pg_submitted_form_create'           => 'part',
		'includes/fn/submitted_form_writes.php pg_submitted_form_delete'           => 'empties',
		'includes/fn/submitted_form_writes.php pg_submitted_form_remove_upload'    => 'empties',
		'includes/fn/submitted_form_writes.php pg_submitted_form_set_upload'       => 'part',
		'includes/fn/subscription_line.php pg_subscription_line_answers_write'    => 'order',
		'includes/fn/subscription_renewal.php pg_subscription_renewal_answers_sql' => 'order',
		'includes/forms/submitted_form_form.php pg_submitted_form_answer_rows_delete' => 'part',
		'includes/forms/submitted_form_form.php pg_submitted_form_save_value'      => 'part',
		'includes/import/write_record.php pg_import_record_attach_picture'         => 'importer',
		'includes/import/write_record.php pg_import_unwrite_record'                => 'importer',
		'includes/import/write_record.php pg_import_write_record'                  => 'importer',
		'includes/workspace/ai_agenda_kinds.php ws_ai_agenda_form_write'           => 'journal',
		'includes/workspace/changes.php ws_change_write_form'                      => 'journal',
		'remove_item_from_cart.php '                                               => 'order',
	);
}

/** The writers as the source has them now. */
function form_app_saves_test_found()
{
	$writes = '/\b(?:INSERT\s+(?:IGNORE\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+`?form_data\b'
		. '|\b(?:pg_form_answer_replace|pg_submitted_form_create|pg_submitted_form_save_value|pg_record_revision_restore_values)\s*\(/i';
	$root = PG_FUNCTIONS_DIR . '/';
	$found = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
		$name = str_replace('\\', '/', substr($file->getPathname(), strlen($root)));

		if ((substr($name, -4) !== '.php') || preg_match('#^(vendor|data|install)/|/migrations/#', $name)) {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		if (!preg_match($writes, $source)) {
			continue;
		}

		$function = '';

		foreach (explode("\n", $source) as $line) {
			if (preg_match('/^\s*(?:static |public |private )*function\s+&?(\w+)/', $line, $named)) {
				$function = $named[1];
			} elseif (rtrim($line) === '}') {
				$function = '';
			}

			if (preg_match($writes, $line) && !preg_match('#^\s*(?://|\*|/\*)|function\s+pg_#', $line)) {
				$found[$name . ' ' . $function] = true;
			}
		}
	}

	ksort($found);

	return array_keys($found);
}

function test_form_app_saves_every_writer_is_known()
{
	$known = form_app_saves_test_writers();
	ksort($known);
	pg_assert_same(array_keys($known), form_app_saves_test_found(), 'a new writer of answers: say in form_app_saves_test_writers() who stands behind it; one no person types at calls pg_form_app_saved()');
}

function test_form_app_saves_those_with_a_line_leave_it()
{
	foreach (array_unique(array_map(function ($writer) {
		return explode(' ', $writer)[0];
	}, array_keys(form_app_saves_test_writers(), 'line', true))) as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true((strpos($source, 'pg_form_app_saved(') !== false) || (strpos($source, 'pg_form_import_kept(') !== false), $file);
	}

	pg_assert_same(2, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php'), 'pg_form_app_saved('), 'both ways a sample record is made');
}
