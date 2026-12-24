<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The comment e-mails of the design templates: the customer of a request or
 * a conversation reads that their message was answered, the followers of a
 * page open to everybody read that something was written on it. Walks every
 * template's pages with comments and the e-mail page each names.
 *
 * Run:  php tools/test.php design_template_answer_mail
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

// Templates that still send both e-mails from one page, each with the pull
// request that holds its file. A template leaves the list when it gets its
// second page. The playground has two (#19287), with words and card names of
// its own.
function _answer_mail_shared_page()
{
	return array(
		'pinegrap-playground' => 19287,
		'pinegrap-bookshop' => 18983, 'pinegrap-boutique' => 19266, 'pinegrap-store' => 19266,
		'pinegrap-magazine' => 19041, 'pinegrap-news' => 19041,
		'pinegrap-brewery' => 19288, 'pinegrap-charity' => 19288, 'pinegrap-events' => 19288, 'pinegrap-planetarium' => 19288,
		'pinegrap-skiresort' => 19288, 'pinegrap-restaurant' => 19085,
		'pinegrap-bikeshop' => 19041, 'pinegrap-courses' => 19041, 'pinegrap-coworking' => 19041, 'pinegrap-gym' => 19041,
		'pinegrap-homeservices' => 19041, 'pinegrap-hotel' => 19041, 'pinegrap-library' => 19041, 'pinegrap-museum' => 19041,
		'pinegrap-music' => 19041, 'pinegrap-photo' => 19041, 'pinegrap-salon' => 19041, 'pinegrap-social' => 19041,
		'pinegrap-sportsclub' => 19041, 'pinegrap-theatre' => 19041, 'pinegrap-travel' => 19041, 'pinegrap-veterinary' => 19041,
		'pinegrap-wedding' => 19041, 'pinegrap-zoo' => 19041,
	);
}

// Each page of a template that e-mails its comments: page key => array(the
// e-mail page's key, whether only the record's sender may open the page).
function _answer_mail_pages($tpl)
{
	$out = array();
	foreach ($tpl['pages'] as $p) {
		if (empty($p['comments']['email_page']) || !preg_match('/^\{\{tab:(.+)\}\}$/', $p['comments']['email_page'], $m)) {
			continue;
		}
		$private = false;
		foreach (_tpl_threads_order($p['tree']) as $key) {
			$config = isset($tpl['widgets'][$key]['config']) ? $tpl['widgets'][$key]['config'] : array();
			$private = $private || strpos((string) json_encode($config), '"submitter_only"') !== false;
		}
		$out[$p['key']] = array($m[1], $private);
	}
	return $out;
}

function test_design_template_answer_mail_says_what_it_is()
{
	$answer = lang('We have answered your message. You can read our answer below and write back on the page.');
	// App Studio is one developer, who writes "I" on every page.
	$answers = array('pinegrap-appstudio' => lang('I have answered your message. You can read my answer below and write back on the page.'));
	$followed = lang('Something new was written on a page you follow. You can read it below and answer it on the page.');
	$walked = 0;
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$id = basename($file, '.php');
		if (isset(_answer_mail_shared_page()[$id])) {
			continue;
		}
		$tpl = _tpl_threads_tpl($id);
		if (!is_array($tpl) || empty($tpl['pages'])) {
			continue;
		}
		$walked++;
		$kinds = array('private' => 0, 'open' => 0);
		foreach (_answer_mail_pages($tpl) as $key => $named) {
			list($mail, $private) = $named;
			$at = $id . ' ' . $key . ': ';
			$kinds[$private ? 'private' : 'open']++;
			$text = json_encode(_tpl_threads_page($tpl, $mail)['tree'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
			if ($private) {
				pg_assert_true(stripos($text, 'page you follow') === false, $at . 'the customer is not told of a page they follow (' . $mail . ')');
				if ($mail === 'email_reply') {
					pg_assert_true(strpos($text, isset($answers[$id]) ? $answers[$id] : $answer) !== false, $at . 'the e-mail says it is the answer');
				}
				continue;
			}
			pg_assert_same('email_comment', $mail, $at . 'its followers get the e-mail about a new comment');
			pg_assert_true(strpos($text, $followed) !== false, $at . 'the e-mail names the page they follow');
		}
		pg_assert_true($kinds['private'] > 0 && $kinds['open'] > 0, $id . ': has both kinds of page');
	}
	pg_assert_true($walked >= 26, 'every template beside the listed ones was walked, ' . $walked);
}

// Each page has a comment widget of its own, drawn alike.
function test_design_template_answer_mail_cards()
{
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$id = basename($file, '.php');
		if (isset(_answer_mail_shared_page()[$id])) {
			continue;
		}
		$tpl = _tpl_threads_tpl($id);
		if (!is_array($tpl) || empty($tpl['pages'])) {
			continue;
		}
		$open = array();
		foreach (_answer_mail_pages($tpl) as $key => $named) {
			if (!$named[1]) {
				$open[] = $key;
			}
		}
		if (!isset($tpl['widgets']['email_post_comment'])) {
			pg_assert_true(false, $id . ': the comment e-mail has a card of its own');
			continue;
		}
		pg_assert_same($tpl['widgets']['email_comment']['tree'], $tpl['widgets']['email_post_comment']['tree'], $id . ': the same card');
		_tpl_threads_check_email_card($id, 'email_post_comment', 'email_comment', $open);
	}
}
