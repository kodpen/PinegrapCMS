<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Application Access: the field "Return addresses after a payment" under the
 * permission picker (the application's window and New application's step 2),
 * shown while "Storefront checkout" is chosen. The rules of the list are in
 * return_hosts.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(__FILE__) . '/return_hosts.php');

// The save of the window or of New application: the hosts to keep, null when
// the field was not posted, or a refusal's words (plain text). Without
// "Storefront checkout" (storefront:checkout) there is nothing to return
// from, so the list goes. A list with one wrong entry is refused whole.
function api_app_return_from_post($post, $scopes) {

	if (!in_array('storefront:checkout', (array)$scopes, true)) {
		return array();
	}

	if (!isset($post['return_hosts']) || !is_string($post['return_hosts'])) {
		return null;
	}

	$parsed = api_return_hosts_parse($post['return_hosts']);

	if ($parsed['invalid']) {
		return lang(array('string' => 'Not a host to return to: {var:1}. Write a host name such as shop.example.com, without a path, a star or an IP address.',
			'vars' => implode(', ', $parsed['invalid'])));
	}

	if (count($parsed['hosts']) > PG_API_RETURN_HOSTS_MAX) {
		return lang(array('string' => 'At most {var:1} return addresses can be listed.', 'vars' => PG_API_RETURN_HOSTS_MAX));
	}

	return $parsed['hosts'];

}

// The field; $id_prefix tells the window's copy (d) from the sheet's (n).
// The script shows it; it is posted either way, and the save drops the list
// of an application without "Storefront checkout".
function api_app_return_field_html($id_prefix) {

	$id = $id_prefix . '_return_hosts';

	return '
				<div class="form-field mt-5" data-return-hosts hidden>
					<label class="form-label pg-field-label" for="' . $id . '">' . lang('Return addresses after a payment') . '</label>
					<textarea class="form-control" name="return_hosts" id="' . $id . '" rows="3" maxlength="3000"
						spellcheck="false" autocomplete="off" autocapitalize="off" placeholder="shop.example.com" aria-describedby="' . $id . '_help"></textarea>
					<div class="form-text" id="' . $id . '_help">' . lang('The hosts this application may send a shopper back to, one a line. Leave empty to bring them back to this site\'s order page.') . '</div>
				</div>';

}

// The script of both copies: the field follows the choice of "Storefront
// checkout" in its form and takes the opened application's list.
function api_app_return_script() {

	return '
<script>
(function () {
	document.querySelectorAll("[data-return-hosts]").forEach(function (box) {
		var form = box.closest("form");
		var field = box.querySelector("textarea");
		function paint() {
			var chosen = form.querySelector("[name=\'scope[storefront_checkout]\']:checked");
			box.hidden = !chosen || chosen.value !== "write";
		}
		function later() { setTimeout(paint, 0); }
		form.addEventListener("change", paint);
		// The bulk buttons and the rails set the rows without a change event.
		form.addEventListener("click", later);
		form.addEventListener("keyup", later);
		if (field.id === "d_return_hosts") {
			document.addEventListener("pg:api-app-open", function (e) {
				field.value = ((e.detail || {}).return_hosts || []).join("\n");
				// The permission rows are set after this event.
				later();
			});
			pgUI.dialog.on(document.getElementById("api_window"), "show", paint);
		}
		paint();
	});
})();
</script>';

}
