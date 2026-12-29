<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What every shipped design template carries, read from every file of
 * includes/design_templates/, so a new template is held to it without
 * being named here: the welcome e-mail's "Confirm my address" link, My
 * Tickets on the account page of a template that sells tickets, gift cards
 * that send their own code, and the photo of a comment in its thread.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/template_threads.php');

function _tpl_all_ids()
{
	$ids = array();
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$ids[] = basename($file, '.php');
	}
	return $ids;
}

// The nodes of a tree with $value at binding $key, with their place in it.
function _tpl_all_bound($tree, $key, $value)
{
	$found = array();
	foreach (_tpl_threads_nodes($tree) as $at => $node) {
		if (_tpl_threads_binding($node, $key) === $value) {
			$found[$at] = $node;
		}
	}
	return $found;
}

function _tpl_all_products($tpl)
{
	$products = array();
	foreach ($tpl['catalog']['groups'] ?? array() as $group) {
		foreach ($group['products'] ?? array() as $product) {
			$products[] = $product;
		}
	}
	return $products;
}

function test_design_template_all_read_every_template()
{
	pg_assert_true(count(_tpl_all_ids()) >= 57, 'the folder is read');
}

function test_design_template_all_welcome_mail_confirms_the_address()
{
	foreach (_tpl_all_ids() as $id) {
		$welcome = 0;
		foreach (_tpl_threads_tpl($id)['widgets'] as $widget) {
			if (($widget['config']['regionType'] ?? '') !== 'account_email'
				|| !_tpl_all_bound($widget['tree'], 'href', '__my_account_url')) {
				continue;
			}
			$welcome++;
			$parts = _tpl_all_bound($widget['tree'], 'eo_visible_if', 'can_confirm_address');
			pg_assert_same(1, count($parts), $id . ': one part for the address to confirm');
			if (count($parts) !== 1) {
				continue;
			}
			$links = _tpl_all_bound(reset($parts), 'href', '__confirm_address_url');
			pg_assert_same(1, count($links), $id . ': its link');
			pg_assert_same(1, count(_tpl_all_bound($widget['tree'], 'href', '__confirm_address_url')), $id . ': no link outside the part');
			$buttons = _tpl_all_bound($widget['tree'], 'href', '__my_account_url');
			pg_assert_true(count($buttons) > 0 && key($buttons) < key($parts), $id . ': under the sign-in button');
			$words = json_encode(reset($parts));
			foreach (array('Confirm my address',
				'Opened in the browser where you signed up, the link confirms your address and nothing else changes.',
				'Opened anywhere else, it asks you for a new password, signs out every device and removes the passkeys, two-step sign-in and connected sign-in providers of the account.') as $text) {
				pg_assert_true(strpos($words, $text) !== false, $id . ': says ' . $text);
			}
		}
		pg_assert_same(1, $welcome, $id . ' has its welcome e-mail');
	}
}

function test_design_template_all_ticket_sellers_list_my_tickets()
{
	// Templates whose tickets are plain products until the shop marks them
	// "Gives tickets", or come from the sample calendar's events.
	$sellers = array('pinegrap-music' => 1, 'pinegrap-skiresort' => 1, 'pinegrap-sportsclub' => 1, 'pinegrap-zoo' => 1);
	foreach (_tpl_all_ids() as $id) {
		$tpl = _tpl_threads_tpl($id);
		foreach (_tpl_all_products($tpl) as $product) {
			if (!empty($product['gives_tickets'])) {
				$sellers[$id] = 1;
			}
		}
	}
	pg_assert_true(count($sellers) >= 11, 'the templates that sell tickets are found');
	foreach (array_keys($sellers) as $id) {
		$tree = _tpl_threads_tpl($id)['widgets']['my_account']['tree'];
		$list = _tpl_all_bound($tree, 'section', 'tickets');
		$orders = _tpl_all_bound($tree, 'section', 'order_history');
		pg_assert_same(1, count($list), $id . ': My Tickets on the account page');
		pg_assert_same(1, count(_tpl_all_bound($tree, 'eo_visible_if', 'has_tickets')), $id . ': its heading only with a ticket');
		pg_assert_true(count($list) === 1 && key($list) < key($orders), $id . ': above the orders');
	}
}

function test_design_template_all_gift_cards_send_their_code()
{
	$cards = 0;
	foreach (_tpl_all_ids() as $id) {
		foreach (_tpl_all_products(_tpl_threads_tpl($id)) as $product) {
			if (stripos($product['title'], 'gift card') === false) {
				continue;
			}
			$cards++;
			$at = $id . ' ' . $product['sku'] . ': ';
			pg_assert_true(!empty($product['gift_card']), $at . 'a gift card product');
			if (empty($product['gift_card'])) {
				continue;
			}
			pg_assert_contains('^^code^^', $product['gift_card']['body'], $at . 'its e-mail holds the code');
			pg_assert_contains('^^amount^^', $product['gift_card']['subject'], $at . 'its e-mail names the amount');
			$columns = _pg_tpl_gift_card_columns($product);
			pg_assert_same('1', (string) $columns['gift_card'], $at . 'Gift Card is on');
		}
	}
	pg_assert_true($cards >= 20, 'the gift cards are found');
}

// The shop sends the code of a gift card when the order completes, so no
// text promises it for later.
function test_design_template_all_no_text_has_a_person_send_a_gift_card()
{
	foreach (_tpl_all_ids() as $id) {
		$tpl = _tpl_threads_tpl($id);
		$texts = array();
		array_walk_recursive($tpl, function ($value) use (&$texts) {
			if (is_string($value)) {
				$texts[] = $value;
			}
		});
		$late = array();
		foreach (array_unique($texts) as $text) {
			if (stripos($text, 'gift card') === false) {
				continue;
			}
			foreach (preg_split('/(?<=[.;])\s+/', $text) as $sentence) {
				// Vouchers beside the cards of a hotel are written by a person.
				if (preg_match('/gift card\b(?!.*voucher).*within one working day/i', $sentence)) {
					$late[] = $sentence;
				}
			}
		}
		pg_assert_same(array(), $late, $id . ': no gift card is promised for later');
	}
}

function test_design_template_all_threads_draw_the_photo_of_a_comment()
{
	foreach (_tpl_all_ids() as $id) {
		foreach (_tpl_threads_tpl($id)['widgets'] as $key => $widget) {
			// The e-mail about a comment names the file and no more.
			if (pg_sw_widget_kind($widget['config']) !== 'comments' || strpos($key, 'email') === 0) {
				continue;
			}
			$photos = _tpl_all_bound($widget['tree'], 'eo_visible_if', 'comment_has_image');
			pg_assert_same(1, count($photos), $id . ' ' . $key . ': one photo');
			if (count($photos) !== 1) {
				continue;
			}
			$photo = reset($photos);
			$image = $photo['children'][0]['props'];
			pg_assert_same('image', $image['contentType'], $id . ' ' . $key . ': a picture');
			pg_assert_same('__comment_file_url', $image['_bindings']['src'], $id . ' ' . $key . ': the attached file');
			pg_assert_same('160px', $image['maxWidth'], $id . ' ' . $key . ': a thumbnail');
		}
	}
}

// The page writes a picture's width and height from its props only, so a
// size among the attributes is lost: the picture shows at its file's size,
// and beside a text it pushed the page wider than a phone.
function test_design_template_all_pictures_keep_their_size_in_props()
{
	foreach (_tpl_all_ids() as $id) {
		$tpl = _tpl_threads_tpl($id);
		$lost = array();
		foreach (array('pages', 'shared', 'widgets') as $part) {
			foreach (isset($tpl[$part]) ? $tpl[$part] : array() as $key => $item) {
				if (empty($item['tree'])) {
					continue;
				}
				foreach (_tpl_threads_nodes($item['tree']) as $node) {
					$props = isset($node['props']) ? $node['props'] : array();
					if (!isset($props['contentType']) || $props['contentType'] !== 'image') {
						continue;
					}
					foreach (isset($props['_attrs']) ? (array) $props['_attrs'] : array() as $attr) {
						if (in_array($attr['name'], array('width', 'height'), true)) {
							$lost[] = $part . ' ' . $key . ': ' . (isset($props['alt']) ? $props['alt'] : '');
						}
					}
				}
			}
		}
		pg_assert_same(array(), array_values(array_unique($lost)), $id . ': picture sizes are props');
	}
}
