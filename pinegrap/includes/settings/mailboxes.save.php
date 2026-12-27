<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - what Mailboxes writes: a mailbox from its drawer
 * (ws_mail_box_save, value its id, 0 for a new one, the fields
 * ws_mail[<id>][...]), then the job of the card button that asked for the
 * save: a mailbox's Test connection (ws_mail_test), .eml file
 * (ws_mail_eml, posted with ws_mail_eml_file by a form of its own), a
 * blocked sender's Allow again (ws_mail_allow, value the block's id), or an
 * incoming mail rule's Add rule (ws_mail_rule_add, the fields ws_mail_rule_*)
 * and Delete (ws_mail_rule_delete, value "<box id>:<rule id>"), or a
 * mailbox's Remove (ws_mail_remove, value its id) and Turn off or on
 * (ws_mail_switch, "<id>:off" or "<id>:on"), from its row's menu, or the
 * Discard of a box Add a mailbox left before Finish (ws_mail_add_discard).
 *
 * Runs in the scope of includes/settings/screen.php or of
 * pg_settings_apply(), after the token check and after post_value() is
 * defined. The box is checked before anything is written
 * (ws_mail_box_save_check()), and a refusal is marked on its field; a
 * button's refusal after the save is a warning.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_settings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_rules.php');

$ws_viewer = ws_viewer($user);
$ws_warn = function ($sentence) use ($liveform) {
    $liveform->add_warning($sentence);
};

// Test connection on Add a mailbox's Sign in step: the typed server is tried
// before anything is stored; passed, Details opens (ws_mail_add_pending()).
// Nothing is stored, so the answer says only what was tested.
if ((post_value('ws_mail_add_test') !== null) && ws_mail_ready()) {
    pg_settings_stored_nothing(true);
    $ws_tested = ws_mail_add_test_run(ws_mail_settings_dialog_input($_POST, 0));

    if (!$ws_tested['ok']) {
        $liveform->mark_error('ws_mail[0][' . $ws_tested['field'] . ']', h($ws_tested['error']));
        return;
    }

    $liveform->add_notice(lang('Connection tested: the inbox is read.') . ' ' . lang('The mailbox is not saved yet: finish the last step.'));
    return;
}

// Discard on the list's row of a box Add a mailbox left before Finish:
// what its test or sign-in kept in the session goes; no table is written.
if (post_value('ws_mail_add_discard') !== null) {
    pg_settings_stored_nothing(true);
    ws_mail_add_pending(false);
    $liveform->add_notice(lang('The mailbox that waited for its last step was discarded.'));
    return;
}

// A mailbox's drawer asked for this save: its own fields, by its id,
// checked before anything is written; a refusal is marked on its field.
$ws_box_id = post_value('ws_mail_box_save');
$ws_box = null;
$ws_box_checked = null;

if (($ws_box_id !== null) && is_scalar($ws_box_id) && ws_mail_ready()) {
    $ws_box_id = max(0, (int) $ws_box_id);
    $ws_box = ($ws_box_id > 0) ? ws_mail_box($ws_box_id) : null;
    // A WhatsApp or SMS account's box is kept by its own card.
    $ws_box = ws_mail_box_is_phone($ws_box) ? null : $ws_box;

    if (($ws_box_id > 0) && !$ws_box) {
        $liveform->mark_error('ws_mail[' . $ws_box_id . '][name]', lang('That mailbox could not be found.'));
        return;
    }

    // Finish of Add a mailbox takes the password its Test connection kept.
    $ws_input = ws_mail_settings_dialog_input($_POST, $ws_box_id);
    $ws_box_checked = ws_mail_box_save_check($ws_viewer, $ws_box, $ws_box ? $ws_input : ws_mail_add_finish_input($ws_input));

    if (!$ws_box_checked['ok']) {
        // A field posted as a list (the routes, the readers of a box kept in
        // no channel) is marked by its list name.
        $liveform->mark_error('ws_mail[' . $ws_box_id . '][' . $ws_box_checked['field'] . (in_array($ws_box_checked['field'], array('route_match', 'room_people'), true) ? '][' : '') . ']', h($ws_box_checked['error']));
        return;
    }
}

if ($ws_box_checked !== null) {
    ws_mail_box_save_write($ws_viewer, $ws_box, $ws_box_checked, (string) ($_SESSION['sessionusername'] ?? ''));
    $liveform->add_notice(lang('The mailbox was saved.'));

    // A new box read from a server is tested once stored, so the list shows
    // its state; what the sheet kept goes.
    if (!$ws_box) {
        ws_mail_add_pending(false);
        $ws_new = (int) db_value("SELECT MAX(id) FROM ws_mail_boxes WHERE address = '" . e($ws_box_checked['values']['address']) . "'");

        if (($ws_new > 0) && ($ws_box_checked['values']['host'] !== '')) {
            ws_mail_settings_post($ws_viewer, 'mail_test', $liveform, array('box_id' => $ws_new), null, $ws_warn);
        }
    }
}

// A mailbox's Test connection, and Bring in an .eml file (a form of its own
// in the box's drawer, posted to this category's page with its file).
$ws_value = post_value('ws_mail_test');

if (($ws_value !== null) && is_scalar($ws_value)) {
    // A stored box's Test connection keeps only its result on the box; the
    // drawer's typed fields are not saved, so no "saved" line is said.
    if ($ws_box_checked === null) {
        pg_settings_stored_nothing(true);
    }

    ws_mail_settings_post($ws_viewer, 'mail_test', $liveform, array('box_id' => (int) $ws_value), null, $ws_warn);
}

// Turn off or Turn on in a box row's menu ("<id>:off" or "<id>:on").
$ws_switch = ws_mail_box_switch_value(post_value('ws_mail_switch'));

if (($ws_switch !== null) && ws_mail_ready()) {
    $ws_box = ws_mail_box($ws_switch['id']);
    $ws_switching = ws_mail_box_remove_check($ws_viewer, $ws_box);

    if ($ws_switching['ok']) {
        ws_mail_box_switch_write($ws_box, $ws_switch['enabled'], (string) ($_SESSION['sessionusername'] ?? ''));
        $liveform->add_notice($ws_switch['enabled'] ? lang('The mailbox is read again.') : lang('The mailbox is no longer read.'));
    } else {
        $ws_warn($ws_switching['error']);
    }
}

// A mailbox's Remove: its settings, stored password and rules go; its
// conversations stay where they are (ws_mail_box_remove_queries()).
$ws_value = post_value('ws_mail_remove');

if (($ws_value !== null) && is_scalar($ws_value) && ws_mail_ready()) {
    $ws_box = ws_mail_box((int) $ws_value);
    $ws_removing = ws_mail_box_remove_check($ws_viewer, $ws_box);

    if ($ws_removing['ok']) {
        ws_mail_box_remove_write($ws_box, (string) ($_SESSION['sessionusername'] ?? ''), (int) $ws_viewer['id']);
        $liveform->add_notice(lang('The mailbox was removed. Its conversations stay where they are.'));
    } else {
        $ws_warn($ws_removing['error']);
    }
}

$ws_value = post_value('ws_mail_eml');

if (($ws_value !== null) && is_scalar($ws_value)) {
    ws_mail_settings_post($ws_viewer, 'mail_eml', $liveform, array('box_id' => (int) $ws_value), $_FILES['ws_mail_eml_file'] ?? array(), $ws_warn);
}

// Allow again on the card's list of blocked senders (mail_blocks.php).
$ws_value = post_value('ws_mail_allow');

if (($ws_value !== null) && is_scalar($ws_value) && function_exists('ws_mail_block_allow')) {
    $ws_allowed = ws_mail_block_allow($ws_viewer, (int) $ws_value, (string) ($_SESSION['sessionusername'] ?? ''));

    if ($ws_allowed['ok']) {
        $liveform->add_notice(lang('The sender is allowed again.'));
    } else {
        $ws_warn($ws_allowed['error']);
    }
}

// Add rule and Delete on the card's incoming mail rules (mail_rules.php).
if (post_value('ws_mail_rule_add') !== null) {
    // Flat fields: the settings screen refuses a value posted as a list.
    $ws_rule = array();

    foreach (array('box_id' => 'ws_mail_rule_box', 'field' => 'ws_mail_rule_field', 'value' => 'ws_mail_rule_value', 'action' => 'ws_mail_rule_action') as $ws_key => $ws_name) {
        $ws_posted = post_value($ws_name);
        $ws_rule[$ws_key] = is_scalar($ws_posted) ? (string) $ws_posted : '';
    }

    $ws_added = ws_mail_rule_add($ws_viewer, $ws_rule, (string) ($_SESSION['sessionusername'] ?? ''));

    if ($ws_added['ok']) {
        $liveform->add_notice(lang('The rule was added.'));
    } else {
        $ws_warn($ws_added['error']);
    }
}

$ws_value = post_value('ws_mail_rule_delete');

if (($ws_value !== null) && is_scalar($ws_value)) {
    $ws_deleted = ws_mail_rule_delete($ws_viewer, (string) $ws_value, (string) ($_SESSION['sessionusername'] ?? ''));

    if ($ws_deleted['ok']) {
        $liveform->add_notice(lang('The rule was deleted.'));
    } else {
        $ws_warn($ws_deleted['error']);
    }
}
