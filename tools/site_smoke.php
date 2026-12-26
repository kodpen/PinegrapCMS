<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The site smoke (tools/check_install.sh, site_smoke()): opens the pages of a
 * freshly installed site as its visitors do and fails when one gets an
 * answer that no visitor may get.
 *
 * Usage:  php tools/site_smoke.php walk|system|designer <base url> <server log> <error log>
 *
 * walk      the starter site: every page as a signed out visitor, one record
 *           address of each page the site links to, a search with and without a
 *           result, a buyer's path from an empty cart to the order preview, an
 *           address that is not there; then the pages that asked for a sign-in,
 *           as a customer and, those kept from the customer, as the
 *           administrator.
 * system    after walk, on the same site: the pages of the shop, the search,
 *           the lists, the forms and the calendars drawn by the software
 *           instead of their own layout files, and the buyer's path again.
 * designer  a site of the page designer: every page as a visitor, and the cart
 *           and the checkout, empty and with a product.
 *
 * The database is the one of DB_HOST, DB_USERNAME, DB_PASSWORD and
 * DB_DATABASE. The walk writes to it (tools/site_smoke_seed.sql, the carts),
 * so never point it at a site. No order is placed: the buyer stops at the page
 * with the payment.
 *
 * A failure is what tools/panel_smoke.php calls one (no answer, 500 and above,
 * a fatal error in the body or the logs), an answer that is not a whole page,
 * another refusal than the ones a page may give, and the site's error page
 * where the page was asked for, whatever its status: a page names itself in its
 * script (software_page_id), so the answer of another page is seen without
 * reading its words.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(__DIR__ . '/panel_smoke.php');

// Pages that show one record, or answer one link of a mail: without it in the
// address they say that there is none.
const SITE_SMOKE_RECORD_TYPES = array('form item view', 'catalog detail', 'calendar event view', 'order receipt', 'view order', 'custom form confirmation', 'set password');

// The types drawn by the software in the second walk.
const SITE_SMOKE_SYSTEM_TYPES = array('shopping cart', 'express order', 'order form', 'shipping address and arrival', 'shipping method', 'billing information', 'order preview', 'catalog', 'catalog detail', 'search results', 'form list view', 'form item view', 'custom form', 'calendar view', 'calendar event view', 'my account', 'my account profile', 'update address book');

const SITE_SMOKE_PASSWORD = 'Site-Smoke-2026';

/**
 * The id of the page that drew an answer, 0 when the answer names none.
 *
 * @param string $html
 * @return int
 */
function site_smoke_page_id($html)
{
	return preg_match('/\bsoftware_page_id\s*=\s*(\d+)/', $html, $found) ? (int) $found[1] : 0;
}

/**
 * What an answer of the site fails on beyond panel_smoke_failure(), '' when
 * nothing.
 *
 * @param int    $status
 * @param string $type     the answer's content type
 * @param string $body
 * @param int[]  $pages    the ids of the pages that may answer, none for any
 * @param int[]  $statuses the statuses that may come beside 200
 * @return string
 */
function site_smoke_failure($status, $type, $body, $pages = array(), $statuses = array())
{
	if (((int) $status !== 200) && !in_array((int) $status, $statuses, true)) {
		return 'status ' . (int) $status;
	}

	if (stripos($type, 'text/html') !== 0) {
		return '';
	}

	if (!preg_match('/<html\b/i', $body) || !preg_match('/<\/html>\s*$/i', $body)) {
		return 'not a whole page: ' . site_smoke_words($body);
	}

	if (((int) $status === 200) && $pages) {
		$page = site_smoke_page_id($body);

		if (!in_array($page, $pages, true)) {
			return 'page ' . $page . ' answered instead of page ' . implode(' or ', $pages);
		}
	}

	return '';
}

/**
 * The first words of an answer, for a failure's line.
 *
 * @param string $html
 * @return string
 */
function site_smoke_words($html)
{
	return trim(substr(preg_replace('/\s+/', ' ', strip_tags(preg_replace('/<(script|style)\b.*?<\/\1>/is', ' ', $html))), 0, 200));
}

/**
 * The forms of a page: method, action, the values a browser would send
 * without a press, and the names of the buttons.
 *
 * @param string $html
 * @return array
 */
function site_smoke_forms($html)
{
	$document = new DOMDocument();
	$errors = libxml_use_internal_errors(true);
	$document->loadHTML('<?xml encoding="UTF-8">' . $html);
	libxml_clear_errors();
	libxml_use_internal_errors($errors);

	$xpath = new DOMXPath($document);
	$forms = array();

	foreach ($xpath->query('//form') as $element) {
		$form = array('method' => strtolower($element->getAttribute('method')), 'action' => $element->getAttribute('action'), 'values' => array(), 'choices' => array(), 'buttons' => array());

		foreach ($xpath->query('.//input|.//select|.//textarea|.//button', $element) as $field) {
			$name = $field->getAttribute('name');
			$type = strtolower($field->getAttribute('type'));

			if (($name === '') || $field->hasAttribute('disabled')) {
				continue;
			}

			if (($field->nodeName === 'button') || in_array($type, array('submit', 'image', 'button', 'reset'), true)) {
				$form['buttons'][] = $name;
			} elseif ($field->nodeName === 'select') {
				$options = array();
				$value = null;

				foreach ($xpath->query('.//option', $field) as $option) {
					$options[] = $option->hasAttribute('value') ? $option->getAttribute('value') : trim($option->textContent);

					if ($option->hasAttribute('selected')) {
						$value = end($options);
					}
				}

				$form['choices'][$name] = $options;
				$form['values'][$name] = ($value === null) ? (string) reset($options) : $value;
			} elseif (in_array($type, array('radio', 'checkbox'), true)) {
				$form['choices'][$name][] = $field->getAttribute('value');

				if ($field->hasAttribute('checked')) {
					$form['values'][$name] = $field->getAttribute('value');
				}
			} else {
				$form['values'][$name] = ($field->nodeName === 'textarea') ? $field->textContent : $field->getAttribute('value');
			}
		}

		$forms[] = $form;
	}

	return $forms;
}

/**
 * The values of a form with an address typed into its empty fields, whatever
 * the prefix of their names, and the first choice of a radio nobody chose.
 *
 * @param array $form one of site_smoke_forms()
 * @return array
 */
function site_smoke_filled($form)
{
	$typed = array('first_name' => 'Site', 'last_name' => 'Smoke', 'address_1' => '1 Main Street', 'city' => 'Austin', 'zip_code' => '78701', 'country' => 'US', 'state' => 'TX', 'phone_number' => '5125550100', 'email_address' => 'customer@example.test');
	$values = $form['values'];

	foreach ($values as $name => $value) {
		foreach ($typed as $ending => $text) {
			if (($value === '') && (substr($name, -strlen($ending)) === $ending)) {
				$values[$name] = $text;
			}
		}
	}

	foreach ($form['choices'] as $name => $choices) {
		if (!isset($values[$name]) && (count($choices) > 1)) {
			$values[$name] = $choices[0];
		}
	}

	return $values;
}

/**
 * The addresses of a page's links that lead to a record or a view of one of
 * the site's pages (/blog/a-post, /calendar?rss=true), as "page name" =>
 * address: the first of each page, a path before a query.
 *
 * @param string $html
 * @param array  $names page names as keys
 * @return array
 */
function site_smoke_record_links($html, $names)
{
	$links = array();

	preg_match_all('/<a\b[^>]*\bhref\s*=\s*["\']\/([^"\'#]+)/i', $html, $found);

	foreach ($found[1] as $address) {
		$address = html_entity_decode($address, ENT_QUOTES, 'UTF-8');

		if (!preg_match('/^([^\/?]+)([\/?]).+/', $address, $parts) || !isset($names[rawurldecode($parts[1])]) || preg_match('/[?&][^=&]*token[^=&]*=/i', $address)) {
			continue;
		}

		$key = rawurldecode($parts[1]) . $parts[2];

		if (!isset($links[$key])) {
			$links[$key] = '/' . $address;
		}
	}

	return $links;
}

/**
 * One browser: its cookies, and what every answer it got failed on.
 */
class SiteSmokeBrowser
{
	/** @var string[] failures of every browser, "who: address: reason" */
	public static $failures = array();

	/** @var int answers of every browser */
	public static $count = 0;

	private $base;
	private $logs;
	private $who;
	private $curl;

	public $status = 0;
	public $type = '';
	public $body = '';
	/** @var string the address that answered, without the host */
	public $address = '';

	public function __construct($base, $logs, $who)
	{
		$this->base = $base;
		$this->logs = $logs;
		$this->who = $who;
		$this->curl = curl_init();
		curl_setopt_array($this->curl, array(
			CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_TIMEOUT => 60, CURLOPT_PROXY => '',
			CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 10,
			CURLOPT_PROTOCOLS => CURLPROTO_HTTP, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP,
		));
	}

	/**
	 * Asks for an address and judges the answer.
	 *
	 * @param string      $address
	 * @param int[]       $pages    see site_smoke_failure(); null judges only what panel_smoke_failure() does
	 * @param int[]       $statuses
	 * @param string|null $post     a form's body, null for a GET
	 * @param string      $post_type
	 * @return bool
	 */
	public function open($address, $pages = array(), $statuses = array(), $post = null, $post_type = 'application/x-www-form-urlencoded')
	{
		$offsets = array_map('site_smoke_size', $this->logs);

		curl_setopt_array($this->curl, array(CURLOPT_URL => $this->base . $address, CURLOPT_HTTPGET => true, CURLOPT_HTTPHEADER => array()));

		if ($post !== null) {
			curl_setopt_array($this->curl, array(CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post, CURLOPT_HTTPHEADER => array('Content-Type: ' . $post_type)));
		}

		$this->body = (string) curl_exec($this->curl);
		$this->status = (int) curl_getinfo($this->curl, CURLINFO_HTTP_CODE);
		$this->type = (string) curl_getinfo($this->curl, CURLINFO_CONTENT_TYPE);
		$this->address = substr((string) curl_getinfo($this->curl, CURLINFO_EFFECTIVE_URL), strlen($this->base));
		self::$count++;

		$reason = panel_smoke_failure($this->status, $this->body, panel_smoke_read_from($this->logs[0], $offsets[0]), panel_smoke_read_from($this->logs[1], $offsets[1]));

		if (($reason === '') && ($pages !== null)) {
			$reason = site_smoke_failure($this->status, $this->type, $this->body, $pages, $statuses);
		}

		return ($reason === '') || $this->fail($address, $reason);
	}

	/**
	 * @param string $address
	 * @param string $reason
	 * @return bool false
	 */
	public function fail($address, $reason)
	{
		self::$failures[] = $this->who . ': ' . $address . (($this->address !== $address) ? ' (at ' . $this->address . ')' : '') . ': ' . $reason;

		return false;
	}

	/**
	 * Sends the page's form that posts to a script of the panel folder.
	 *
	 * @param string $script e.g. shopping_cart.php
	 * @param array  $values put over the form's own
	 * @param int[]  $pages  the pages the visitor may arrive at
	 * @return bool
	 */
	public function submit($script, $values, $pages)
	{
		foreach (site_smoke_forms($this->body) as $form) {
			if (basename((string) parse_url($form['action'], PHP_URL_PATH)) === $script) {
				return $this->open($form['action'], $pages, array(), http_build_query($values + site_smoke_filled($form)));
			}
		}

		return $this->fail($this->address, 'the page has no form that posts to ' . $script);
	}

	/**
	 * Opens the cart, which must hold a number of lines.
	 *
	 * @param string $address
	 * @param int[]  $pages
	 * @param int    $lines
	 * @return bool
	 */
	public function holds($address, $pages, $lines)
	{
		if (!$this->open($address, $pages)) {
			return false;
		}

		$found = preg_match_all('/remove_item_from_cart\.php\?order_item_id=(\d+)/', $this->body, $items) ? count(array_unique($items[1])) : 0;

		return ($found === $lines) || $this->fail($address, 'the cart holds ' . $found . ' lines instead of ' . $lines . ': ' . site_smoke_words($this->body));
	}

	/**
	 * Signs in on the panel's own sign-in screen.
	 *
	 * @param string $name
	 * @param string $password
	 * @return bool
	 */
	public function sign_in($name, $password)
	{
		$this->open('/pinegrap/', null);
		$token = '';

		foreach (site_smoke_forms($this->body) as $form) {
			$token = isset($form['values']['token']) ? $form['values']['token'] : $token;
		}

		if (!$this->open('/pinegrap/index.php', null, array(), http_build_query(array('token' => $token, 'email' => $name, 'password' => $password, 'send_to' => '', 'require_cookies' => 'true')))) {
			return false;
		}

		foreach (site_smoke_forms($this->body) as $form) {
			if (isset($form['values']['password']) && (basename($form['action']) === 'index.php')) {
				return $this->fail('/pinegrap/index.php', 'the sign-in was refused: ' . site_smoke_words($this->body));
			}
		}

		return true;
	}
}

/**
 * @param string $path
 * @return int
 */
function site_smoke_size($path)
{
	clearstatcache(true, $path);

	return is_file($path) ? (int) filesize($path) : 0;
}

/**
 * The rows of a query on the site's database; ends the walk when it fails.
 *
 * @param string $sql
 * @return array
 */
function site_smoke_rows($sql)
{
	static $connection = null;

	if ($connection === null) {
		mysqli_report(MYSQLI_REPORT_OFF);
		$connection = @mysqli_connect(getenv('DB_HOST'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'), getenv('DB_DATABASE'));

		// The mode the software itself writes in.
		if ($connection) {
			mysqli_query($connection, "SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");
		}
	}

	$result = $connection ? mysqli_query($connection, $sql) : false;

	if ($result === false) {
		fwrite(STDERR, 'The database refused: ' . ($connection ? mysqli_error($connection) . ' in ' . $sql : mysqli_connect_error()) . PHP_EOL);
		exit(2);
	}

	return ($result === true) ? array() : mysqli_fetch_all($result, MYSQLI_ASSOC);
}

/**
 * The live pages of the site: id => name and type.
 *
 * @return array
 */
function site_smoke_pages()
{
	$pages = array();

	foreach (site_smoke_rows("SELECT page_id, page_name, page_type FROM page INNER JOIN folder ON folder.folder_id = page.page_folder WHERE page_name <> '' ORDER BY page_id") as $row) {
		$pages[(int) $row['page_id']] = array('name' => $row['page_name'], 'type' => $row['page_type']);
	}

	return $pages;
}

/**
 * The ids of the pages of some types.
 *
 * @param array    $pages
 * @param string[] $types
 * @return int[]
 */
function site_smoke_of_type($pages, $types)
{
	return array_keys(array_filter($pages, function ($page) use ($types) {
		return in_array($page['type'], $types, true);
	}));
}

/**
 * Opens pages by their names. A page that sends the visitor to a sign-in is
 * judged by the sign-in page's answer.
 *
 * @param SiteSmokeBrowser $browser
 * @param array            $pages
 * @param array            $links   record addresses met on the way, added to
 * @return int[] the pages that were not shown for want of a right
 */
function site_smoke_open_pages($browser, $pages, &$links)
{
	$closed = array();
	$names = array_flip(array_column($pages, 'name'));

	foreach ($pages as $id => $page) {
		$address = '/' . rawurlencode($page['name']);
		$record = in_array($page['type'], SITE_SMOKE_RECORD_TYPES, true);
		// The page that says an address is not there answers so itself.
		$statuses = ($record || in_array($page['type'], array('error', 'standard'), true)) ? array(403, 404) : array(403);

		if ($browser->open($address, array(), $statuses)) {
			if (($browser->status === 403) || (strpos($browser->address, $address) !== 0)) {
				$closed[] = $id;
			} elseif (!$record && ($browser->status === 200) && (site_smoke_page_id($browser->body) !== $id)) {
				$browser->fail($address, 'page ' . site_smoke_page_id($browser->body) . ' answered instead of page ' . $id . ': ' . site_smoke_words($browser->body));
			}
		}

		$links += site_smoke_record_links($browser->body, $names);
	}

	return $closed;
}

/**
 * A buyer's path: an empty cart, a reservation, a product, the cart, Express
 * Order and the checkout's pages up to the one with the payment.
 *
 * @param string   $base
 * @param string[] $logs
 * @param array    $pages
 * @param string   $who
 */
function site_smoke_buy($base, $logs, $pages, $who)
{
	$types = array('shopping cart', 'express order', 'shipping address and arrival', 'shipping method', 'billing information', 'order preview', 'catalog detail', 'calendar event view');
	list($carts, $express, $arrival, $method, $billing, $preview, $detail, $events) = array_map(function ($type) use ($pages) {
		return site_smoke_of_type($pages, array($type));
	}, $types);
	$cart = '/' . $pages[$carts[0]]['name'];
	$event = site_smoke_rows("SELECT id FROM calendar_events WHERE name = 'Site smoke event'")[0]['id'];
	$product = site_smoke_rows("SELECT id, address_name FROM products WHERE enabled = 1 AND selection_type = 'quantity' AND form = 0 AND shippable = 1 AND price > 0 AND (inventory = 0 OR inventory_quantity > 0) AND id IN (SELECT product FROM products_groups_xref) ORDER BY id LIMIT 1")[0];

	$buyer = new SiteSmokeBrowser($base, $logs, $who);
	$buyer->open($cart, $carts);
	$buyer->open('/' . $pages[$express[0]]['name'], $express);

	// Only a reservation in the cart.
	$buyer->open('/' . $pages[$events[0]]['name'] . '?id=' . $event, $events);
	$buyer->submit('reserve_calendar_event.php', array(), $carts);
	$buyer->holds($cart, $carts, 1);
	$buyer->open('/' . $pages[$express[0]]['name'], $express);

	// A product beside it, shipped to the buyer.
	$buyer->open('/' . $pages[$detail[0]]['name'] . '/' . rawurlencode($product['address_name']), $detail);
	$buyer->submit('catalog_detail.php', array('ship_to' => 'myself', 'quantity' => '1'), array());
	$buyer->holds($cart, $carts, 2);
	$buyer->open('/' . $pages[$express[0]]['name'], $express);

	// The checkout's pages in their order. The preview is the page that takes
	// the payment: it is read, and nothing of it is sent.
	$buyer->open($cart, $carts);
	$buyer->submit('shopping_cart.php', array('submit_checkout' => '1'), $arrival)
		&& $buyer->submit('shipping_address_and_arrival.php', array(), $method)
		&& $buyer->submit('shipping_method.php', array(), $billing)
		&& $buyer->submit('billing_information.php', array(), $preview);
}

/**
 * The pages that asked the visitor for a sign-in, as the customer and, those
 * closed to the customer too, as the administrator.
 *
 * @param string   $base
 * @param string[] $logs
 * @param array    $pages
 * @param int[]    $closed
 * @param array    $links
 */
function site_smoke_signed_in($base, $logs, $pages, $closed, &$links)
{
	// The page that signs out would end the walk's own session.
	$closed = array_diff($closed, site_smoke_of_type($pages, array('logout')));

	foreach (array(array('customer', 'site-smoke', SITE_SMOKE_PASSWORD), array('administrator', 'admin', 'Check-Install-2026')) as $account) {
		$browser = new SiteSmokeBrowser($base, $logs, $account[0]);

		if (!$browser->sign_in($account[1], $account[2])) {
			return;
		}

		$known = $links;
		$closed = site_smoke_open_pages($browser, array_intersect_key($pages, array_flip($closed)), $links);

		foreach (array_diff_key($links, $known) as $address) {
			$browser->open($address);
		}
	}

	foreach ($closed as $id) {
		$browser->fail('/' . $pages[$id]['name'], 'the page is closed to the administrator too');
	}
}

/**
 * The cart and the checkout of a site of the page designer: empty, then with a
 * product the storefront's button puts in.
 *
 * @param string   $base
 * @param string[] $logs
 * @param array    $pages
 */
function site_smoke_designer_buy($base, $logs, $pages)
{
	$ids = array_flip(array_map(function ($page) {
		return $page['name'];
	}, $pages));
	$product = site_smoke_rows("SELECT id FROM products WHERE enabled = 1 AND shippable = 1 AND price > 0 ORDER BY id LIMIT 1")[0]['id'];
	$buyer = new SiteSmokeBrowser($base, $logs, 'designer buyer');

	foreach (array(0, 1) as $filled) {
		if ($filled) {
			$buyer->open('/pinegrap/api.php', null, array(), json_encode(array('action' => 'add_to_cart', 'product' => array('id' => $product), 'quantity' => 1)), 'application/json');
			$answer = json_decode($buyer->body, true);

			if (!is_array($answer) || !isset($answer['status']) || ($answer['status'] !== 'success')) {
				$buyer->fail('/pinegrap/api.php', 'the product was not put into the cart: ' . site_smoke_words($buyer->body));
			}
		}

		foreach (array('cart', 'checkout') as $name) {
			$buyer->open('/' . $name, isset($ids[$name]) ? array($ids[$name]) : array());
		}
	}
}

/**
 * Runs the walk and prints what failed.
 *
 * @param string   $mode walk, system or designer
 * @param string   $base
 * @param string[] $logs
 * @return int the exit code
 */
function site_smoke_run($mode, $base, $logs)
{
	$start = microtime(true);
	$pages = site_smoke_pages();
	$links = array();

	if (!$pages) {
		echo 'FAIL (site smoke): the site has no page.', PHP_EOL;

		return 1;
	}

	if ($mode === 'walk') {
		$seed = str_replace('{password}', password_hash(SITE_SMOKE_PASSWORD, PASSWORD_DEFAULT), (string) file_get_contents(__DIR__ . '/site_smoke_seed.sql'));

		foreach (array_filter(array_map('trim', explode(";\n", preg_replace('/^--.*$/m', '', $seed)))) as $statement) {
			site_smoke_rows($statement);
		}
	}

	if ($mode === 'system') {
		site_smoke_rows("UPDATE page SET layout_type = 'system' WHERE page_type IN ('" . implode("', '", SITE_SMOKE_SYSTEM_TYPES) . "')");
		$pages_walked = array_intersect_key($pages, array_flip(site_smoke_of_type($pages, SITE_SMOKE_SYSTEM_TYPES)));
	} else {
		$pages_walked = $pages;
	}

	// The software draws these with calendars and the shop on.
	site_smoke_rows('UPDATE config SET calendars = 1, ecommerce = 1');

	$visitor = new SiteSmokeBrowser($base, $logs, $mode . ' visitor');
	$closed = site_smoke_open_pages($visitor, $pages_walked, $links);

	if ($mode === 'designer') {
		site_smoke_designer_buy($base, $logs, $pages);
	} else {
		foreach ($links as $address) {
			$visitor->open($address);
		}

		$search = '/' . $pages[site_smoke_of_type($pages, array('search results'))[0]]['name'];
		$visitor->open($search . '?query=gifts', site_smoke_of_type($pages, array('search results')));
		$visitor->open($search . '?query=qqxxzz', site_smoke_of_type($pages, array('search results')));

		site_smoke_buy($base, $logs, $pages, $mode . ' buyer');
		site_smoke_signed_in($base, $logs, $pages, $closed, $links);
	}

	$visitor->open('/no-such-page-of-the-site', array(), array(404));

	if ($visitor->status !== 404) {
		$visitor->fail('/no-such-page-of-the-site', 'status ' . $visitor->status . ' instead of 404');
	}

	foreach (SiteSmokeBrowser::$failures as $failure) {
		echo 'FAIL (site smoke): ', $failure, PHP_EOL;
	}

	printf("%s (site smoke, %s): %d answers of %d pages, %d failures, %.1f s.\n", SiteSmokeBrowser::$failures ? 'FAIL' : 'OK', $mode, SiteSmokeBrowser::$count, count($pages_walked), count(SiteSmokeBrowser::$failures), microtime(true) - $start);

	return SiteSmokeBrowser::$failures ? 1 : 0;
}

if (!defined('PG_TEST_RUNNER')) {
	if (!isset($argv[4]) || !in_array($argv[1], array('walk', 'system', 'designer'), true)) {
		fwrite(STDERR, "Usage: php tools/site_smoke.php walk|system|designer <base url> <server log> <error log>\n");
		exit(2);
	}

	exit(site_smoke_run($argv[1], $argv[2], array($argv[3], $argv[4])));
}
