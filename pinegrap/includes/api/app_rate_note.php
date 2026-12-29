<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Application Access: the line under an application's "Requests per minute"
 * that says the firewall holds every address at a lower number. The firewall
 * counts before any key is known, so its limit answers first whatever the
 * application's own one allows. Hidden until the number typed is above it
 * (rateNotes() in assets/js/api_app_access.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_PANEL')) {
	exit;
}

// The requests a minute the firewall lets one address make, 0 while it
// refuses none for their number: switched off, in Monitor mode, or with
// Rate limiting off. Pure.
function api_app_rate_site_limit($mode, $limiting, $limit) {

	return (($mode === 'block') && $limiting) ? max(0, (int)$limit) : 0;

}

// $prefix is the window's: d of the edit window, n of New application.
// $url is the address of the firewall's settings, '' for a person who may
// not open them. Empty when no such limit holds.
function api_app_rate_note_html($prefix, $limit, $url) {

	if ((int)$limit <= 0) {
		return '';
	}

	$place = lang('Site Settings') . ' › ' . lang('Firewall and HTTPS') . ' › ' . lang('Limits') . ' › ' . lang('All Requests');

	return '<div role="status"><div class="form-text" id="' . h($prefix) . '_rate_note" data-pg-rate-note="' . h($prefix) . '_rate" data-over="' . (int)$limit . '" hidden>'
		. '<i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>'
		. h(lang(array('string' => 'The firewall lets one address make {var:1} requests a minute, all its applications together, and refuses the rest before this limit is reached.', 'vars' => (int)$limit)))
		. ' ' . h(lang('It is changed here:')) . ' '
		. (($url !== '') ? '<a href="' . h($url) . '" target="_blank" rel="noopener">' . h($place) . '</a>' : h($place))
		. '</div></div>';

}
