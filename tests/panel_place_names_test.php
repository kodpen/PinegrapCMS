<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel's own words that send a reader somewhere: an error, a
 * help text or a mail names a menu, a settings card, a switch or a button as
 * it stands on the screen today, in English and in Turkish, and a page a
 * customer reads tells nothing meant for the shop.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/helpers/language_map.php';

/**
 * The files of the product whose code (comment lines left out) holds one of
 * $phrases, as "file: phrase".
 *
 * @param array $phrases
 * @return array
 */
function panel_place_names_test_holders($phrases)
{
	$found = array();

	foreach (panel_place_names_test_sources() as $path => $source) {
		foreach ($phrases as $phrase) {
			if (strpos($source, $phrase) !== false) {
				$found[] = $path . ': ' . $phrase;
			}
		}
	}

	return $found;
}

/**
 * The product's PHP and .src.js files, path => code without its comment
 * lines. Read once.
 *
 * @return array
 */
function panel_place_names_test_sources()
{
	static $sources = null;

	if ($sources === null) {
		$sources = array();
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

		foreach ($iterator as $file) {
			$path = str_replace('\\', '/', $file->getPathname());

			if (!preg_match('~\.php$|\.src\.js$~', $path) || preg_match('~/(data|local|migrations|vendor|lib|phpmailer)/~', $path)) {
				continue;
			}

			$sources[substr($path, strlen(PG_FUNCTIONS_DIR) + 1)] = (string) preg_replace('~^\s*(?:\*|//|/\*).*$~m', '', (string) file_get_contents($path));
		}
	}

	return $sources;
}

/**
 * Checks each text: a file of the product draws it, and its Turkish holds
 * the words the Turkish screen shows.
 *
 * @param array $cases array(file, English text, Turkish words)
 * @return void
 */
function panel_place_names_test_texts($cases)
{
	$map = pg_test_language_map('tr');

	foreach ($cases as $case) {
		list($path, $english, $turkish) = $case;

		pg_assert_contains("'" . str_replace("'", "\\'", $english) . "'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path), $path);
		pg_assert_contains($turkish, isset($map[$english]) ? (string) $map[$english] : '', 'the Turkish of: ' . $english);
	}
}

// The order terms window of a page without one of its own is read by the
// buyer: it holds the terms and no note to the shop about where to change
// them.
function test_panel_place_names_terms_window_speaks_to_the_buyer()
{
	$html = _eo_render_terms_modal_html();

	pg_assert_contains(h(lang('5. Contact')), $html, 'the terms are drawn');
	pg_assert_contains('data-pg-eo-terms-accept="1"', $html, 'with the button that accepts them');
	pg_assert_false(strpos($html, 'alert-info') !== false, 'no note stands under them');
	pg_assert_false(strpos($html, 'customized by the operator') !== false, 'nor one that speaks to the shop');
}

// The e-document provider and its address are set on the E-Invoice card of
// the accounting settings.
function test_panel_place_names_e_document_card()
{
	panel_place_names_test_texts(array(
		array('erp_taxpayer_lookup.php', 'No e-document provider is selected on the E-Invoice card of the accounting settings.', 'Muhasebe ayarlarının E-Fatura kartında'),
		array('includes/erp/edoc/service.php', 'No e-document provider is selected on the E-Invoice card of the accounting settings.', 'Muhasebe ayarlarının E-Fatura kartında'),
		array('includes/erp/order_flow.php', 'No e-document provider is selected on the E-Invoice card of the accounting settings; the invoice stays a PDF.', 'Muhasebe ayarlarının E-Fatura kartında'),
		array('includes/erp/edoc/isbasi.php', 'There is no İşbaşı API at this address (HTTP {var:1}). Check the API address on the E-Invoice card of the accounting settings — the panel address you sign in to is a different one.', 'Muhasebe ayarlarının E-Fatura kartındaki'),
	));

	pg_assert_same(array(), panel_place_names_test_holders(array('card of the commerce settings', 'e-Document card')));
}

// Currencies and zones are lists of the Shipping menu; the return period is
// on the Store card. No menu is called Commerce.
function test_panel_place_names_shop_lists()
{
	panel_place_names_test_texts(array(
		array('includes/fn/base_move_door.php', 'This shop has orders or balances, so a change of the base currency is asked about first. In Shipping › All Currencies open the currency, switch Base on and save it there.', 'Nakliye › Tüm Para Birimleri'),
		array('includes/settings/prep.php', 'Add the currencies you invoice in under Shipping › All Currencies first.', 'Nakliye › Tüm Para Birimleri'),
		array('includes/fn/store_zones.php', 'A zone that names the buyer\'s state still comes first. To keep a zone to some states, choose them in the zone (Shipping › All Tax Zones, All Shipping Zones).', 'Nakliye › Tüm Vergi Bölgeleri, Tüm Nakliye Bölgeleri'),
		array('includes/fn/system_status.php', 'The return period search engines are told, and who pays for sending goods back, have not been saved in their new place. So buyers still have 14 days and are told nothing of the cost. Check both in Site Settings › Ecommerce › Store and save: they count from then on.', 'Site Ayarları › E-Ticaret › Mağaza'),
	));

	$menu = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/output.php');

	foreach (array('view_currencies.php', 'view_tax_zones.php', 'view_zones.php') as $screen) {
		pg_assert_same(1, preg_match("~\\\$menu_items\\[15\\]\\['data-bs-content'\\] \\.= '<a href=[^\\n]*/" . preg_quote($screen, '~') . "~", $menu), $screen . ' is in the Shipping menu');
	}

	pg_assert_same(array(), panel_place_names_test_holders(array('Commerce › ', 'E-Commerce >')));
}

// After an update that owes steps the reader is sent to Repair Software,
// which is one of the system tools.
function test_panel_place_names_repair_software()
{
	panel_place_names_test_texts(array(
		array('includes/install/run.php', 'Run the update again: in the control panel open Site Settings › System tools › Repair Software and choose "Run the database upgrade steps again". The next update runs them too.', 'Site Ayarları › Sistem Araçları › Yazılımı Onar'),
	));

	pg_assert_same(array(), panel_place_names_test_holders(array('Settings, Jobs')));
}

// Connections is a system tool, the mailboxes are a card of the E-mail
// settings, and their mail is read on the Incoming e-mail screen.
function test_panel_place_names_connections_and_mailboxes()
{
	panel_place_names_test_texts(array(
		array('includes/workspace/notes_onenote.php', 'OneNote is not set up on this site. An administrator sets up the Microsoft application under System tools › Connections.', 'Sistem Araçları › Bağlantılar'),
		array('includes/fn/github_links.php', 'GitHub no longer accepts the connected account. Connect it again under System tools › Connections.', 'Sistem Araçları › Bağlantılar'),
		array('includes/fn/system_status.php', 'A mailbox could not be read, so the mail sent to it does not reach its channel. The reason is under Site Settings › E-mail › Mailboxes.', 'Site Ayarları › E-posta › E-posta kutuları'),
		array('connections.php', 'Mailboxes read their e-mail through an account connected for them; which account a mailbox uses is chosen in its form in Site Settings › E-mail › Mailboxes.', 'Site Ayarları › E-posta › E-posta kutuları'),
		array('includes/workspace/actions.php', 'This mailbox is read and answered on the Incoming e-mail screen.', 'Gelen e-posta ekranında'),
		array('includes/workspace/mail_room.php', 'Kept in the mailbox itself, the people chosen here read it on the Incoming e-mail screen.', 'Gelen e-posta ekranında'),
	));

	pg_assert_same(array(), panel_place_names_test_holders(array(' Settings › Connections', 'Site Settings › Mailboxes', 'to the E-mails screen')));
}

// The Turkish of a text names a menu and a button by the Turkish the menu
// and the button carry.
function test_panel_place_names_turkish_names_of_the_screen()
{
	$map = pg_test_language_map('tr');
	$menu = $map['Contacts'] . ' › ' . $map['Privacy centre'];

	pg_assert_same('Rehber › Gizlilik merkezi', $menu);

	panel_place_names_test_texts(array(
		array('includes/notifications.php', 'Answer it from Contacts › Privacy centre › Data requests.', $menu),
		array('includes/notifications.php', 'eBay asks for their data to be erased. The request names their orders: answer it from Contacts › Privacy centre › Data requests.', $menu),
		array('includes/workspace/flow_templates.php', 'Every submitted form is written in the channel with its fields; “Make a task of it” on the message makes it a task.', '“' . $map['Make a task of it'] . '”'),
		array('includes/fn/place_list.php', 'Map of places: the list has more than {var:1} records, so only the first {var:1} are shown and "Near me" is not offered. Narrow the list with its filters.', '“' . $map['Near me'] . '”'),
	));
}

// Places of Site Settings and a switch of the designer, named as they stand.
function test_panel_place_names_settings_cards_and_switches()
{
	panel_place_names_test_texts(array(
		array('assets/js/style_designer.src.js', 'The page writes these words when the booking is made (Site Settings › Bookings).', 'Site Ayarları › Randevular'),
		array('assets/js/style_designer.src.js', 'This widget is of type <strong>My Account</strong> and <em>List form submissions</em> is off — the list is not rendered. The loop area is hidden on the canvas; turn on "List form submissions" in the System Widget settings to enable it.', '"Form gönderilerini listele"'),
		array('assets/js/style_designer.src.js', 'List form submissions (loop_area)', 'Form gönderilerini listele'),
		array('view_folders.php', '{var:1} picture(s) were made smaller, to {var:2} px on the longest edge. The limit is in Site Settings › Features › Images.', 'Site Ayarları › Özellikler › Görseller'),
		array('includes/fn/sms.php', 'A marketing SMS needs the sender identity: fill in the trade name in Site Settings › Communication › SMS messages.', 'Site Ayarları › İletişim › SMS mesajları'),
		array('includes/fn/sms.php', 'A marketing SMS needs the sender identity: fill in the trade name or the MERSİS number in Site Settings › Communication › SMS messages.', 'Site Ayarları › İletişim › SMS mesajları'),
		array('test_secure_mode.php', 'Or list the proxy\'s address under Site Settings › Firewall and HTTPS › Trusted proxies, then turn Secure Mode on.', 'Site Ayarları › Güvenlik Duvarı ve HTTPS › Güvenilen vekil sunucular'),
	));

	pg_assert_same(array(), panel_place_names_test_holders(array('(Settings › Bookings)', '"Show submissions"', 'in Settings › Communication › SMS', 'Settings > Firewall >', 'Features, Image Optimization')));
}

// The provider's account of SMS and WhatsApp is on Connections, the SMS switch
// on its card of Communication; mail and scheduled jobs have their own cards,
// and an agent's switches stand on its application.
function test_panel_place_names_messages_mail_and_agents()
{
	$sms = 'Site Ayarları › İletişim › SMS';
	$connections = 'Bağlantılar\'daki sayfasında';

	panel_place_names_test_texts(array(
		array('edit_sms_campaign.php', 'The sender identity and the type label from Site Settings › Communication › SMS messages are added below the text of every message.', $sms . ' mesajları'),
		array('includes/fn/messages_campaigns.php', 'SMS is not set up: a campaign is kept, but every number is refused until a provider is connected on its page of Connections and SMS is switched on in Site Settings › Communication › SMS.', $connections . ' bağlanana ve SMS, ' . $sms),
		array('includes/fn/sms.php', 'The general job has not run in the last 15 minutes, so text messages wait in the queue until it runs. Schedule it in Site Settings › Updates and maintenance › Scheduled jobs.', 'Site Ayarları › Güncellemeler ve Bakım › Zamanlanmış görevler'),
		array('includes/workspace/flows.php', 'WhatsApp is not set up: no message is sent until the WhatsApp account is saved and switched on on its page of Connections.', $connections),
		array('includes/fn/whatsapp_forms.php', 'WhatsApp is not set up: no message is sent until the WhatsApp account is saved and switched on on its page of Connections.', $connections),
		array('includes/fn/feedback_whatsapp.php', 'WhatsApp is not set up: the surveys wait until the WhatsApp account is saved and switched on on its page of Connections.', $connections),
		array('includes/fn/mail_queue.php', 'The server cannot send e-mail with PHP mail(). Set up an SMTP server in Site Settings › E-mail › How e-mail leaves.', 'Site Ayarları › E-posta › E-posta nasıl gönderilir'),
		array('includes/fn/campaign_test_send.php', 'The test could not be sent ({var:1}): check the campaign mail server in Site Settings › E-mail › Campaign mail.', 'Site Ayarları › E-posta › Kampanya e-postası'),
		array('includes/workspace/site_keeper.php', 'Turn on "Works only on what it is asked" for this agent first (System tools › Application Access, the application\'s AI agent tab).', 'Sistem Araçları › Uygulama Erişimi'),
		array('includes/fn/designer_ai_photo.php', 'It is set up in Site Settings › Assistants and agents › Pinegrap AI.', 'Site Ayarları › Asistanlar ve ajanlar › Pinegrap AI'),
	));

	pg_assert_same(array(), panel_place_names_test_holders(array('Settings, Communication', 'in the Communication settings', 'under Cron Jobs', 'server in SMTP Settings.\'))', "lang('SMTP Settings')", 'Settings > Application', 'Workspace Settings, Pinegrap AI', 'Site Settings > Mailboxes', '(Settings, Commerce)')));
}

// What the panel shows of a Data table is called that; the API and the
// webhooks keep their own word, "workflow table".
function test_panel_place_names_data_tables()
{
	$map = pg_test_language_map('tr');

	pg_assert_same('Veri tabloları', $map['Data tables'], 'the screen\'s name');

	panel_place_names_test_texts(array(
		array('includes/workspace/commands.php', 'Data table row', 'Veri tablosu satırı'),
		array('includes/fn/privacy_inventory.php', 'Rows of Data tables', 'Veri tablolarının satırları'),
		array('includes/fn/privacy_inventory.php', 'Rows in a Data table\'s bin', 'veri tablosunun'),
	));

	foreach (array('includes/workspace/command_registry.php' => 'a row of a Data table', 'includes/settings/privacy.php' => 'Data tables and their rows') as $path => $words) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);

		pg_assert_contains($words, $source, $path);
		pg_assert_same(0, preg_match("/lang\\((?:array\\('string' => )?'[^'\\n]*workflow table/i", $source), $path . ' says workflow table nowhere');
	}
}

/**
 * The texts of the product that write a path ("Site Settings › E-mail ›
 * Mailboxes"), each with its labels: array(text => list of label lists).
 * After a › the longest run of words that is a text of its own is the
 * label, so what follows it in the sentence is left out.
 *
 * @return array
 */
function panel_place_names_test_paths()
{
	$texts = pg_test_language_map('tr');
	$paths = array();

	foreach (panel_place_names_test_sources() as $source) {
		preg_match_all("~'((?:[^'\\\\\n]|\\\\.)*(?:Site Settings|System tools|Shipping|File Manager) › (?:[^'\\\\\n]|\\\\.)*)'~", $source, $quoted);

		foreach ($quoted[1] as $text) {
			$text = str_replace("\\'", "'", $text);

			if (!isset($texts[$text]) || isset($paths[$text])) {
				continue;
			}

			$paths[$text] = array();
			preg_match_all('~(Site Settings|System tools|Shipping|File Manager) › (.*?)(?=(?:Site Settings|Shipping|File Manager) › |$)~u', $text, $found, PREG_SET_ORDER);

			foreach ($found as $path) {
				$labels = array($path[1]);

				foreach (explode(' › ', $path[2]) as $part) {
					$words = preg_split('~(?=[ .,;:)"”])~u', $part);

					while ($words && !isset($texts[implode('', $words)])) {
						array_pop($words);
					}

					if (!$words) {
						break;
					}

					$labels[] = implode('', $words);

					if (implode('', $words) !== $part) {
						break;
					}
				}

				$paths[$text][] = $labels;
			}
		}
	}

	return $paths;
}

// "Site Settings › X" names a category of the settings dialog, or its tools.
function test_panel_place_names_first_step_is_a_settings_category()
{
	// The functions that list the categories ask the database, so the labels
	// are read from their lines: a category's stands twelve spaces in, the
	// E-mail category's, a function of its own, eight.
	$registry = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
	preg_match_all("~^(?: {8}| {12})'label' => (?:lang\\()?'([^']+)'~m", $registry, $found);
	$categories = array_merge(array('System tools'), $found[1]);
	pg_assert_true(in_array('E-mail', $categories, true) && in_array('SEO', $categories, true), 'the categories are read');

	$wrong = array();

	foreach (panel_place_names_test_paths() as $text => $paths) {
		foreach ($paths as $labels) {
			if (($labels[0] === 'Site Settings') && !in_array($labels[1] ?? '', $categories, true)) {
				$wrong[] = $text;
			}
		}
	}

	pg_assert_true(count(panel_place_names_test_paths()) > 100, 'the paths are found');
	pg_assert_same(array(), $wrong);
}

// Names a text gave a place before 2026.11.0 moved or renamed it.
function test_panel_place_names_old_names_stay_out()
{
	pg_assert_same(array(), panel_place_names_test_holders(array('in the ERP settings', 'in the commerce settings', 'the Agents card', 'Settings, Design, Theme', 'under Currencies', 'from the Files screen', 'On the Files screen', 'add them in Team settings', 'on the ERP Settings screen')));
}

// A translation writes a path in the words the labels have in its language.
function test_panel_place_names_paths_in_the_language_s_own_labels()
{
	$wrong = array();

	foreach (array('tr', 'de', 'fr', 'es') as $code) {
		$map = pg_test_language_map($code);

		foreach (panel_place_names_test_paths() as $text => $paths) {
			foreach (isset($map[$text]) ? $paths : array() as $labels) {
				$words = array();

				foreach ($labels as $label) {
					$words[] = $map[$label] ?? $label;
				}

				if (mb_stripos($map[$text], implode(' › ', $words), 0, 'UTF-8') === false) {
					$wrong[] = $code . ': ' . $map[$text] . ' (' . implode(' › ', $words) . ')';
				}
			}
		}
	}

	pg_assert_same(array(), $wrong);
}
