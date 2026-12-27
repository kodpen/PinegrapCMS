<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Application Access: the "Advanced" section under the permission picker
 * (the application's window and New application's step 2) with the row
 * "Send e-mail without approval", and the confirm dialog that turns it on:
 * the mailboxes, the daily limit and the tick. The rule the send gate asks
 * is in includes/fn/app_mail_send.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_PANEL')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/app_mail_send.php');

// The e-mail mailboxes, id => array(name, address), in name order; empty
// while mail is not set up or has none. Mail is read and answered with the
// Workspace on or off (ws_mail_on()), and so is a key's send, so the row
// follows the mail gate, not the Workspace switch. WhatsApp and SMS boxes
// stay closed to every key, so they are not offered.
function api_app_mail_send_box_list() {

	static $list = null;

	if ($list !== null) {
		return $list;
	}

	$list = array();

	if (!function_exists('ws_mail_on') || !ws_mail_on()) {
		return $list;
	}

	$rows = db_items("SELECT id, name, address, transport FROM ws_mail_boxes ORDER BY name ASC, id ASC");

	foreach (is_array($rows) ? $rows : array() as $row) {

		if (in_array((string)$row['transport'], array('whatsapp', 'sms'), true)) {
			continue;
		}

		$list[(int)$row['id']] = array(
			'name'    => ((string)$row['name'] !== '') ? (string)$row['name'] : (string)$row['address'],
			'address' => (string)$row['address']
		);

	}

	return $list;

}

// Each application's out items of the site's calendar day, sent by itself:
// app id => count. Only the applications allowed to send are counted.
function api_app_mail_send_sent_today($app_ids) {

	$app_ids = array_values(array_filter(array_map('intval', (array)$app_ids)));

	$counts = array();

	// The column may follow the application's in a later pass of the
	// 2026.11.0 step; a failed query would end the request.
	if (!$app_ids || !pg_schema_has('ws_mail_items', 'sent_app_id')) {
		return $counts;
	}

	$rows = db_items("SELECT sent_app_id, COUNT(*) AS sent
		FROM ws_mail_items
		WHERE sent_app_id IN ('" . implode("','", $app_ids) . "') AND direction = 'out' AND created_at >= '" . (int)strtotime('today') . "'
		GROUP BY sent_app_id");

	foreach (is_array($rows) ? $rows : array() as $row) {
		$counts[(int)$row['sent_app_id']] = (int)$row['sent'];
	}

	return $counts;

}

// The mailbox names of a stored list, joined for the Site Log.
function api_app_mail_send_box_names($stored, $boxes) {

	$names = array();

	foreach (pg_app_mail_send_boxes($stored) as $id) {

		if (isset($boxes[$id])) {
			$names[] = $boxes[$id]['name'];
		}

	}

	return implode(', ', $names);

}

// The save of the window or of New application: what the posted section
// asks to write, array('boxes' => …, 'daily' => …), null when the section
// was not posted (no mailbox, or not a key), or a refusal's words. A key
// without "Send e-mail" (workspace:mail_send) is not allowed either.
function api_app_mail_send_from_post($post, $kind, $scopes) {

	$boxes = api_app_mail_send_box_list();

	if (!$boxes || !isset($post['mail_send']) || !is_string($post['mail_send'])) {
		return null;
	}

	if (($kind !== 'server') || !in_array('workspace:mail_send', (array)$scopes, true)) {
		return array('boxes' => '', 'daily' => 0);
	}

	$posted = pg_app_mail_send_posted($post['mail_send'], isset($post['mail_send_boxes']) ? $post['mail_send_boxes'] : '',
		isset($post['mail_send_daily']) ? $post['mail_send_daily'] : '', array_keys($boxes));

	if (isset($posted['error']) && ($posted['error'] === 'boxes')) {
		return lang('Tick at least one mailbox the application may send e-mail from by itself.');
	}

	if (isset($posted['error'])) {
		return lang(array('string' => 'The daily limit of e-mails is a whole number from {var:1} to {var:2}.',
			'vars' => array(PG_APP_MAIL_SEND_DAILY_MIN, PG_APP_MAIL_SEND_DAILY_MAX)));
	}

	return $posted;

}

// Writes the two columns and the Site Log line of what changed. $before is
// the stored row (mail_send_boxes, mail_send_daily), empty for a new one.
function api_app_mail_send_write($app_id, $name, $before, $after, $username) {

	db("UPDATE api_apps SET
			mail_send_boxes = '" . escape($after['boxes']) . "',
			mail_send_daily = '" . (int)$after['daily'] . "'
		WHERE id = '" . (int)$app_id . "'");

	$change = pg_app_mail_send_change(is_array($before) ? $before : array(), $after);

	if ($change === 'on') {

		log_activity(lang(array(
			'string' => '{var:1} was allowed to send e-mail by itself from {var:2}, at most {var:3} a day',
			'vars'   => array($name, api_app_mail_send_box_names($after['boxes'], api_app_mail_send_box_list()), (int)$after['daily'])
		)), $username);

	} elseif ($change === 'off') {

		log_activity(lang(array(
			'string' => '{var:1} is no longer allowed to send e-mail by itself',
			'vars'   => $name
		)), $username);

	}

}

// The section under the permission picker; '' while the Workspace has no
// e-mail mailbox. $id_prefix tells the window's copy (d) from the sheet's
// (n). The switch is not posted: the three hidden fields are, and only
// while the section is shown (the script disables them otherwise).
function api_app_mail_send_section_html($id_prefix) {

	if (!api_app_mail_send_box_list()) {
		return '';
	}

	$p = $id_prefix . '_mail';

	return '
				<details class="pg-start-advanced mt-5" id="' . $p . '" data-mail-send>
					<summary class="small"><i class="bi bi-unlock me-1" aria-hidden="true"></i><b>' . lang('Advanced') . '</b> <span class="small fg-2">' . lang('What an application may do by itself, without a person approving it.') . '</span></summary>
					<div class="pg-card-inner mt-3">
						<div class="pg-card-inner-row">
							<span class="pg-icon-tile pg-tone-rose" aria-hidden="true"><i class="bi bi-envelope-arrow-up"></i></span>
							<div class="flex-grow-1 min-w-0" id="' . $p . '_text">
								<div class="pg-list-row-head pg-list-row-head-wrap">
									<label class="pg-list-row-title" for="' . $p . '_on">' . lang('Send e-mail without approval') . '</label>
									<span class="pg-pill pg-tone-rose">' . lang('Sends in your name') . '</span>
								</div>
								<div class="pg-text-meta" id="' . $p . '_line" data-mail-line>' . lang('Off: it keeps drafts, and a person sends them.') . '</div>
								<div class="pg-text-meta" id="' . $p . '_reason" data-mail-reason hidden>' . lang('Choose Write for "Send e-mail" in the permissions above first.') . '</div>
								<button type="button" class="pg-button pg-button-quiet pg-button-sm mt-2" data-mail-change hidden>' . lang('Change') . '</button>
							</div>
							<input type="checkbox" class="pg-switch" role="switch" id="' . $p . '_on" data-mail-switch data-pg-feedback-in="' . $p . '_text" aria-describedby="' . $p . '_line ' . $p . '_reason">
						</div>
					</div>
					<input type="hidden" name="mail_send" value="" data-mail-field="on">
					<input type="hidden" name="mail_send_boxes" value="" data-mail-field="boxes">
					<input type="hidden" name="mail_send_daily" value="" data-mail-field="daily">
				</details>';

}

// The confirm dialog the switch and Change open, one for both copies; ''
// while there is no e-mail mailbox. Its title and text take the
// application's and the person's names in the script ({1}, {2}).
function api_app_mail_send_dialog_html() {

	$boxes = api_app_mail_send_box_list();

	if (!$boxes) {
		return '';
	}

	$checks = '';

	foreach ($boxes as $id => $box) {

		$checks .= '
						<div class="d-flex align-items-start gap-2 mb-2">
							<input class="pg-checkbox mt-1" type="checkbox" value="' . (int)$id . '" id="api_mail_box_' . (int)$id . '" data-mail-box>
							<label class="small" for="api_mail_box_' . (int)$id . '">' . h($box['name'])
								. (($box['address'] !== '') && ($box['address'] !== $box['name']) ? ' <span class="pg-text-meta">' . h($box['address']) . '</span>' : '') . '</label>
						</div>';

	}

	return '
<!-- Send e-mail without approval: the confirm -->
<dialog class="dialog pg-dialog-centered pg-confirm" id="api_mail_send_dialog" aria-labelledby="api_mail_send_title" data-pg-question aria-describedby="api_mail_send_text" aria-modal="true" role="dialog">
	<div class="dialog-header align-items-start gap-3">
		<span class="pg-icon-tile pg-tone-rose" aria-hidden="true"><i class="bi bi-envelope-exclamation"></i></span>
		<h5 class="dialog-title" id="api_mail_send_title" data-text="' . h(lang(array('string' => 'Let {var:1} send e-mail by itself?', 'vars' => array('{1}')))) . '"></h5>
	</div>
	<div class="dialog-body">
		<p class="pg-confirm-body small mb-5" id="api_mail_send_text" data-text="' . h(lang(array(
			'string' => 'It will send e-mail from the mailboxes you tick, to any address, in the name of {var:1}, with nobody reading it first. A mail it reads can try to talk it into sending what it should not. Every mail it sends is in the Site Log and in the mailbox\'s Sends.',
			'vars'   => array('{1}')))) . '"></p>
		<fieldset class="mb-5">
			<legend class="form-label pg-field-label">' . lang('Mailboxes') . '</legend>' . $checks . '
		</fieldset>
		<div class="form-field mb-5">
			<label class="form-label pg-field-label" for="api_mail_send_daily">' . lang('At most a day') . '</label>
			<input type="number" class="form-control form-control-sm" id="api_mail_send_daily" style="max-width:8rem"
				min="' . PG_APP_MAIL_SEND_DAILY_MIN . '" max="' . PG_APP_MAIL_SEND_DAILY_MAX . '" step="1" value="' . PG_APP_MAIL_SEND_DAILY_DEFAULT . '" aria-describedby="api_mail_send_daily_help">
			<div class="form-text" id="api_mail_send_daily_help">' . lang(array('string' => 'E-mails a day, from {var:1} to {var:2}. Past it the application keeps drafts until the next day.',
				'vars' => array(PG_APP_MAIL_SEND_DAILY_MIN, PG_APP_MAIL_SEND_DAILY_MAX))) . '</div>
		</div>
		<div class="d-flex align-items-start gap-2">
			<input class="pg-checkbox mt-1" type="checkbox" id="api_mail_send_ack">
			<label class="small" for="api_mail_send_ack">' . lang('I understand that nobody approves these e-mails') . '</label>
		</div>
	</div>
	<div class="dialog-footer">
		<button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="dialog">' . lang('Cancel') . '</button>
		<button type="button" class="pg-button pg-button-danger" id="api_mail_send_allow" disabled>' . lang('Allow') . '</button>
	</div>
</dialog>';

}

// The script of both copies and the dialog. APPS rows carry mail_boxes,
// mail_daily and mail_sent; the sheet's copy acts for $person.
function api_app_mail_send_script($person) {

	$boxes = api_app_mail_send_box_list();

	if (!$boxes) {
		return '';
	}

	$names = array();

	foreach ($boxes as $id => $box) {
		$names[$id] = $box['name'];
	}

	$json = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS;

	return '
<script>
(function () {
	var BOXES = ' . json_encode((object)$names, $json) . ';
	var PERSON = ' . json_encode((string)$person, $json) . ';
	var TEXT = ' . json_encode(array(
		'off'   => lang('Off: it keeps drafts, and a person sends them.'),
		'on'    => lang(array('string' => 'From {var:1} · {var:2} of {var:3} sent today', 'vars' => array('{1}', '{2}', '{3}'))),
		'app'   => lang('this application')
	), $json) . ';
	var dialog = document.getElementById("api_mail_send_dialog");
	var allow = document.getElementById("api_mail_send_allow");
	var ack = document.getElementById("api_mail_send_ack");
	var daily = document.getElementById("api_mail_send_daily");
	// The section the dialog was opened from, and what Allow hands it.
	var asking = null;
	var granted = null;

	function fill(text, values) {
		return text.replace(/\{(\d)\}/g, function (all, n) { return values[Number(n) - 1]; });
	}

	function field(section, name) {
		return section.querySelector("[data-mail-field=\'" + name + "\']");
	}

	function boxIds(text) {
		return String(text || "").split(",").filter(function (id) { return BOXES.hasOwnProperty(id); });
	}

	// The row\'s line and buttons from its hidden fields; the switch is
	// disabled while the form gives no Write to "Send e-mail". Without it the
	// save writes the columns off, so the row reads Off; the fields keep the
	// choice for Write chosen again.
	function paint(section) {
		var on = field(section, "on").value === "1";
		var form = section.closest("form");
		var scope = form ? form.querySelector("[name=\'scope[workspace_mail]\']:checked") : null;
		var may = !!scope && scope.value === "write";
		var shown = on && may;
		var toggle = section.querySelector("[data-mail-switch]");
		toggle.checked = shown;
		toggle.disabled = !may || section.dataset.locked === "1";
		section.querySelector("[data-mail-reason]").hidden = may;
		section.querySelector("[data-mail-change]").hidden = !shown || toggle.disabled;
		var line = section.querySelector("[data-mail-line]");
		line.textContent = shown
			? fill(TEXT.on, [boxIds(field(section, "boxes").value).map(function (id) { return BOXES[id]; }).join(", "),
				section.dataset.sent || "0", field(section, "daily").value])
			: TEXT.off;
	}

	// A mailbox that is no longer there is dropped; with none left the
	// section reads Off.
	function set(section, boxes, limit) {
		boxes = boxIds(boxes).join(",");
		field(section, "on").value = boxes ? "1" : "";
		field(section, "boxes").value = boxes || "";
		field(section, "daily").value = boxes ? String(limit) : "";
		paint(section);
	}

	// Shown for a key only; a hidden copy posts nothing, so the save leaves
	// the columns alone.
	function show(section, visible) {
		section.hidden = !visible;
		section.querySelectorAll("[data-mail-field]").forEach(function (input) { input.disabled = !visible; });
	}

	function syncAllow() {
		var ticked = dialog.querySelectorAll("[data-mail-box]:checked").length > 0;
		var limit = Number(daily.value);
		var inRange = /^\d+$/.test(String(daily.value).trim()) && limit >= ' . PG_APP_MAIL_SEND_DAILY_MIN . ' && limit <= ' . PG_APP_MAIL_SEND_DAILY_MAX . ';
		allow.disabled = !(ack.checked && ticked && inRange);
	}

	function ask(section) {
		asking = section;
		granted = null;
		var chosen = boxIds(field(section, "boxes").value);
		dialog.querySelectorAll("[data-mail-box]").forEach(function (box) { box.checked = chosen.indexOf(box.value) !== -1; });
		daily.value = field(section, "daily").value || "' . PG_APP_MAIL_SEND_DAILY_DEFAULT . '";
		ack.checked = false;
		var title = document.getElementById("api_mail_send_title");
		var text = document.getElementById("api_mail_send_text");
		title.textContent = fill(title.dataset.text, [section.dataset.app || TEXT.app]);
		text.textContent = fill(text.dataset.text, [section.dataset.person || PERSON]);
		syncAllow();
		pgUI.dialog.show(dialog);
	}

	dialog.addEventListener("change", syncAllow);
	daily.addEventListener("input", syncAllow);

	allow.addEventListener("click", function () {
		var ids = [];
		dialog.querySelectorAll("[data-mail-box]:checked").forEach(function (box) { ids.push(box.value); });
		granted = {boxes: ids.join(","), daily: Number(daily.value)};
		pgUI.dialog.hide(dialog);
	});

	// The result reaches the form only once the dialog has closed; Cancel
	// leaves the row as it was.
	pgUI.dialog.on(dialog, "hidden", function () {
		var section = asking;
		asking = null;
		if (!section) { return; }
		if (granted) { set(section, granted.boxes, granted.daily); } else { paint(section); }
		var toggle = section.querySelector("[data-mail-switch]");
		if (!toggle.disabled) { toggle.focus(); }
	});

	document.querySelectorAll("[data-mail-send]").forEach(function (section) {
		var toggle = section.querySelector("[data-mail-switch]");
		toggle.addEventListener("change", function () {
			if (toggle.checked) {
				toggle.checked = false;
				ask(section);
			} else {
				set(section, "", 0);
			}
		});
		section.querySelector("[data-mail-change]").addEventListener("click", function () { ask(section); });
		var form = section.closest("form");
		if (form) {
			form.addEventListener("change", function () { paint(section); });
			// The bulk buttons set the rows without a change event.
			form.addEventListener("click", function () { setTimeout(function () { paint(section); }, 0); });
		}
		paint(section);
	});

	// The window: the opened application\'s state.
	var windowCopy = document.getElementById("d_mail");
	if (windowCopy) {
		document.addEventListener("pg:api-app-open", function (e) {
			var app = e.detail || {};
			windowCopy.dataset.app = app.name || "";
			windowCopy.dataset.person = app.owner || PERSON;
			windowCopy.dataset.sent = String(app.mail_sent || 0);
			windowCopy.dataset.locked = app.locked ? "1" : "0";
			show(windowCopy, app.kind === "server");
			windowCopy.open = !!(app.mail_boxes && app.mail_boxes.length);
			set(windowCopy, (app.mail_boxes || []).join(","), app.mail_daily || 0);
		});
		// The permission rows are set after that event, before the window shows.
		pgUI.dialog.on(document.getElementById("api_window"), "show", function () { paint(windowCopy); });
	}

	// New application: a key only, named as typed.
	var sheetCopy = document.getElementById("n_mail");
	if (sheetCopy) {
		var sheet = document.getElementById("api_new");
		var syncSheet = function () {
			var picked = sheet.querySelector("input[name=\'start\']:checked");
			show(sheetCopy, !picked || picked.dataset.kind === "server");
			sheetCopy.dataset.app = document.getElementById("n_name").value.trim();
		};
		sheet.addEventListener("change", syncSheet);
		document.getElementById("n_name").addEventListener("input", syncSheet);
		syncSheet();
	}
})();
</script>';

}
