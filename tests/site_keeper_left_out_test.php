<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the step "Permission" of the Site keeper's set-up does not list as left
 * out (includes/workspace/site_keeper_left_out.php): that no right to send
 * e-mail is claimed missing while the person is told by e-mail, and that every
 * true limit stays.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allow.php');

function site_keeper_left_out_test_duty($cannot, $more = array())
{
	return ws_keeper_duty($more + array('key' => 'a1', 'text' => 'When an article is ready, publish it yourself without asking me, and tell me by e-mail at once.', 'name' => 'News',
		'can' => true, 'cannot' => (array) $cannot, 'areas' => array('records' => 'read'), 'report' => 'at_once',
		'wakes' => array(array('type' => 'at', 'repeat' => 'daily', 'every' => 1, 'time' => '09:00'))));
}

function site_keeper_left_out_test_left($cannot, $more = array(), $to = array('a@example.test'))
{
	return ws_keeper_left_out_shown(site_keeper_left_out_test_duty($cannot, $more), $to)['cannot'];
}

function test_site_keeper_left_out_no_right_to_mail_goes_while_told_by_mail()
{
	foreach (array(
		'It has no right to send e-mail.', 'I cannot send emails.', 'There is no permission for sending e‑mail in these lists.', 'I can’t tell you by e-mail at once.',
		'E-posta gönderme yetkisi yok.', 'E-posta gönderemiyorum.', 'Listelerde e-posta gönderme yetkisi bulunmadığı için hemen e-postayla haber veremez.', 'E-POSTA GÖNDERME İZNİ YOK',
		'Es gibt kein Recht, E-Mails zu senden.', 'Er kann keine E-Mail senden.',
		'No tiene permiso para enviar correos electrónicos.', 'No puede enviar correo.',
		'Il n’a pas le droit d’envoyer des e-mails.', 'Aucun droit d’envoyer un e-mail.',
	) as $item) {
		pg_assert_same(array(), site_keeper_left_out_test_left($item), $item);
	}

	pg_assert_same(array('It cannot read the weather.'), site_keeper_left_out_test_left(array('It has no right to send e-mail.', 'It cannot read the weather.')));
}

function test_site_keeper_left_out_a_true_limit_stays()
{
	foreach (array(
		'It cannot send a newsletter by e-mail.', 'It has no right to send e-mail to customers.', 'It cannot publish or send e-mail.', 'It cannot send e-mail with attachments.',
		'It cannot read your e-mail.', 'It can send e-mail.', 'It has no right to delete.', 'It has no right to send e-mail to lists.',
		'Müşterilere e-posta gönderme yetkisi yok.', 'E-bülten gönderemez.', 'Listelere e-posta gönderemez.', 'Es gibt kein Recht, Kunden E-Mails zu senden.',
		'No puede enviar correos a los clientes.', 'Il ne peut pas envoyer d’e-mails aux clients.',
	) as $item) {
		pg_assert_same(array($item), site_keeper_left_out_test_left($item), $item);
	}

	// A summary is no mail at once, so that limit is true.
	pg_assert_same(array('It cannot send e-mail at once.'), site_keeper_left_out_test_left('It cannot send e-mail at once.', array('report' => 'summary')));
	pg_assert_same(array(), site_keeper_left_out_test_left('It cannot send e-mail.', array('report' => 'summary')));
}

// The same short sentence is a true limit where the duty asks for a mail to
// somebody else, so what the duty's words ask is looked at too.
function test_site_keeper_left_out_the_dutys_own_words_decide()
{
	$item = 'It has no right to send e-mail.';

	foreach (array(
		'Send a thank-you e-mail for each order.', 'Reply to each form, and tell me by e-mail.', 'E-mail the customers and tell me by e-mail.', 'Tell me when you e-mail somebody.',
		'Write one article a day.', 'Let the team know, and tell me by e-mail.', 'Müşterilere yaz ve hemen e-postayla haber ver.', 'Envíe el informe por correo.',
		'Tell me by e-mail and to b@example.test too.',
		'Write to the supplier when stock is low and tell me by e-mail.', 'Tedarikçiye yaz ve bana e-posta ile bildir.',
		'Write a word of thanks to whoever orders, and let me know by e-mail.', 'Let someone at the courier know and tell me by e-mail.',
		'Muhasebeciye yaz ve bana hemen e-postayla bildir.', 'Sipariş veren kişilere teşekkür et ve bana e-posta ile bildir.',
		'Schreiben Sie dem Lieferanten und sagen Sie mir sofort per E-Mail Bescheid.', 'Danken Sie jedem, der bestellt, und sagen Sie mir per E-Mail Bescheid.',
		'Escriba al proveedor y avíseme por correo.', 'Dé las gracias a quien compre y avíseme por correo.',
		'Écrivez au fournisseur et prévenez-moi par e-mail.', 'Remerciez les personnes qui commandent et prévenez-moi par e-mail.',
	) as $text) {
		pg_assert_same(array($item), site_keeper_left_out_test_left($item, array('text' => $text)), $text);
	}

	// The ready words as the step "Duties" writes them.
	$ready = ws_keeper_ready_duties()['news']['text'];
	$ends = ws_keeper_ready_endings();

	foreach (array(
		str_replace($ends['ask']['text'], $ends['alone']['text'], $ready),
		'Write one article a day and e-mail me.', 'Her gün bir yazı yaz ve bana hemen e-postayla bildir.',
		'Yazı hazır olunca bana sormadan kendin yayımla ve hemen e-postayla haber ver.',
		'Wenn ein Artikel fertig ist, veröffentlichen Sie ihn selbst, ohne mich zu fragen, und sagen Sie mir sofort per E-Mail Bescheid.',
		'Cuando un artículo esté listo, publíquelo sin preguntarme y avíseme de inmediato por correo.',
		'Quand un article est prêt, publiez-le vous-même sans me demander, et prévenez-moi aussitôt par e-mail.',
	) as $text) {
		pg_assert_same(array(), site_keeper_left_out_test_left($item, array('text' => $text)), $text);
	}
}

function test_site_keeper_left_out_stays_where_nobody_is_told_by_mail()
{
	$item = 'It has no right to send e-mail.';

	pg_assert_same(array($item), site_keeper_left_out_test_left($item, array(), array()));
	// A duty that cannot be done keeps its only reason.
	pg_assert_same(array($item), site_keeper_left_out_test_left($item, array('can' => false)));
	pg_assert_same(array('It cannot read the weather.'), site_keeper_left_out_test_left(array($item, 'It cannot read the weather.'), array('can' => false)));
}

function test_site_keeper_left_out_an_empty_list_draws_no_heading()
{
	$viewer = array('id' => 1);
	$draw = function ($cannot, $to) use ($viewer) {
		return ws_keeper_allow_duty_html($viewer, ws_keeper_left_out_shown(site_keeper_left_out_test_duty($cannot), $to), 'Claude');
	};
	$head = h(lang('What was left out, and why'));
	$html = $draw('It has no right to send e-mail.', array('a@example.test'));

	pg_assert_contains(h(lang('By e-mail at once')), $html);
	pg_assert_same(false, strpos($html, $head));
	pg_assert_contains($head, $draw('It has no right to send e-mail.', array()));
	pg_assert_contains($head, $draw('It cannot send a newsletter by e-mail.', array('a@example.test')));
}

// The step hands every duty through it before a card or the list is drawn.
function test_site_keeper_left_out_the_step_asks_it()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allow.php');

	pg_assert_same(1, preg_match('/foreach \(\$plan\[\'duties\'\] as \$duty\) \{\s+\$duty = ws_keeper_left_out_shown\(\$duty, \$plan\[\'report_to\'\]\);/', $code));
}
