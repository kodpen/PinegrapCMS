<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The permission picker of Application Access, drawn in New application's
 * sheet and in an application's window: a bar with the search, the count,
 * three bulk buttons and the heads None / Read / Write, then a row an area
 * (store, content, design, Workspace, accounting, site) with a rail
 * (pg_reach_scale()) that sets every permission of it. An area's chevron
 * opens its permissions, each with its line and its own rail. Beside them,
 * or under them where there is no room, "What this application can do".
 * assets/js/api_app_access.js runs it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_PANEL')) {
	exit;
}

// The areas the rows are grouped under, in the order the picker shows them:
// key => array(title, Bootstrap icon, .pg-tone-* of the icon tile, the line
// saying what it covers).
function api_app_permission_areas() {

	return array(
		'store'      => array(lang('Store'),      'bi-bag',             'shop',       lang('Products, stock, orders, customers, offers, gift cards and bookings')),
		'storefront' => array(lang('Storefront'), 'bi-shop',            'teal',       lang('A shop front of your own: catalogue, cart, checkout and customer accounts')),
		'content'    => array(lang('Content'),    'bi-file-earmark-text', 'content',  lang('Pages, comments, files, forms, calendars, campaigns and translations')),
		'design'     => array(lang('Design'),     'bi-palette',         'violet',     lang('The design of the pages, ads and experiments')),
		'workspace'  => array(lang('Workspace'),  'bi-chat-square-text', 'team',      lang('Channels, messages, tasks, plans and mailboxes')),
		'accounting' => array(lang('Accounting'), 'bi-calculator',      'accounting', lang('Accounts, invoices, expenses, payments and the tills')),
		'site'       => array(lang('Site'),       'bi-globe2',          'system',     lang('SEO, visitors, users, webhooks, logs and privacy'))
	);

}

// The area of a scope group: the group's own 'area' when a module names one,
// else the table below, else the area of the group its scope is named after
// ("campaigns:sms" goes beside campaigns); a group none of them knows sits
// under Site.
function api_app_permission_area($key, $group = array()) {

	$keys = api_app_permission_area_keys();

	if (isset($group['area']) && array_key_exists((string)$group['area'], api_app_permission_areas())) {

		return (string)$group['area'];

	}

	if (isset($keys[$key])) {

		return $keys[$key];

	}

	foreach (array('read', 'write') as $level) {

		$named = !empty($group[$level]) ? strtok((string)$group[$level], ':') : '';

		if (isset($keys[$named])) {

			return $keys[$named];

		}

	}

	return 'site';

}

// Group key => area, for the core groups and the modules' groups. A test
// keeps every group of api_scope_groups() and of the modules in it.
function api_app_permission_area_keys() {

	return array(
		'products'           => 'store',
		'inventory'          => 'store',
		'orders'             => 'store',
		'store'              => 'store',
		'customers'          => 'store',
		'customers_addresses' => 'store',
		'offers'             => 'store',
		'key_codes'          => 'store',
		'gift_cards'         => 'store',
		'commissions'        => 'store',
		'bookings'           => 'store',
		'queue'              => 'store',
		'storefront_read'     => 'storefront',
		'storefront_cart'     => 'storefront',
		'storefront_checkout' => 'storefront',
		'storefront_customer' => 'storefront',
		'pages'              => 'content',
		'comments'           => 'content',
		'files'              => 'content',
		'forms'              => 'content',
		'forms_reply'        => 'content',
		'calendars'          => 'content',
		'content_review'     => 'content',
		'campaigns'          => 'content',
		'campaigns_sms'      => 'content',
		'contact_groups'     => 'content',
		'fediverse'          => 'content',
		'translations'       => 'content',
		'design'             => 'design',
		'experiments'        => 'design',
		'workspace'          => 'workspace',
		'workspace_commands' => 'workspace',
		'workspace_mail'     => 'workspace',
		'tasks'              => 'workspace',
		'personal_plans'     => 'workspace',
		'screen'             => 'workspace',
		'memory_read'        => 'workspace',
		'memory_write'       => 'workspace',
		'erp'                => 'accounting',
		'erp_cash'           => 'accounting',
		'seo'                => 'site',
		'webhooks'           => 'site',
		'meta'               => 'site',
		'system'             => 'site',
		'launch'             => 'site',
		'security_scan'      => 'site',
		'visitors'           => 'site',
		'users'              => 'site',
		'site_log'           => 'site',
		'privacy'            => 'site',
		'account'            => 'site',
		'delete_permanently' => 'site'
	);

}

// The name, the line saying what the row lets the application do, and the
// icon of a scope group: array(name, line, Bootstrap icon).
function api_settings_group_text($key, $group = array()) {

	$text = array(
		'products'  => array(lang('Products'),   lang('Reading the catalogue; writing products, product groups and product attributes, and deleting them'), 'bi-box-seam'),
		'inventory' => array(lang('Inventory'),  lang('Setting a quantity and adjusting it - reading is under Products'), 'bi-grid-3x3-gap'),
		'orders'    => array(lang('Orders'),     lang('Reading orders and their lines, and the shipping methods, zones, taxes, countries and currencies they are computed with; writing status and notes'), 'bi-cart3'),
		'store'     => array(lang('Store settings'), lang('Writing the shipping methods, shipping zones and tax zones checkout charges by - reading them is under Orders'), 'bi-geo-alt'),
		'customers' => array(lang('Customers'),  lang('The people who buy (address book records); writing includes deleting one'), 'bi-person-lines-fill'),
		'customers_addresses' => array(lang('Customer address books'), lang('Reading the addresses a customer saved, to send their subscription to one of them. Sending it there is under Customers'), 'bi-journal-text'),
		'pages'     => array(lang('Pages'),      lang('Page details, comment settings, folders, menus and short links'), 'bi-file-earmark'),
		'design'    => array(lang('Page design'), lang('The layout of the Page Design Studio\'s pages and the site\'s ads; writing means proposing a change a designer applies, adding a page as a draft, setting when a page goes on the site and comes off it, putting back a published revision, sharing the drafts as a prototype by a link, or adding, changing and removing ads and ad regions, which go live at once'), 'bi-palette'),
		'experiments' => array(lang('Experiments'), lang('A/B experiments of the designed pages and their results; writing starts, pauses or ends one'), 'bi-signpost-split'),
		'bookings'  => array(lang('Bookings'),   lang('The appointment bookings of the staff agenda; writing books a free time for a customer, moves a booking\'s status or cancels one'), 'bi-calendar-check'),
		'queue'     => array(lang('Queue'),      lang('The walk-in queue\'s places and numbers; writing takes a number for a visitor, calls the next number to an open desk or finishes one'), 'bi-people'),
		'comments'  => array(lang('Comments'),   lang('What visitors wrote under pages, records, products and events; writing means publishing, holding, featuring or removing one'), 'bi-chat-left-text'),
		'offers'    => array(lang('Offers'),     lang('Reading campaign rules; writing means switching one on or off, moving its dates or removing it, not creating it'), 'bi-file-earmark-text'),
		'key_codes' => array(lang('Key Codes'),  lang('The codes shoppers type instead of an offer\'s own code; writing makes codes for an existing offer, changes or removes one'), 'bi-key'),
		'gift_cards' => array(lang('Gift Cards'), lang('The cards, their codes, balances and where they were spent; writing issues a card, changes its balance or expiry, or removes it'), 'bi-gift'),
		'commissions' => array(lang('Commissions'), lang('What the affiliate program owes each affiliate, with its status and the order it came from; writing moves a commission\'s status, not the money'), 'bi-cash-coin'),
		'files'     => array(lang('Files'),      lang('Reading the file list; uploading new files to one folder and describing them'), 'bi-folder'),
		'forms'     => array(lang('Forms'),      lang('Which forms the site has and what visitors filled in; writing adds, changes and deletes a submission with its answers and uploaded files'), 'bi-ui-checks'),
		'forms_reply' => array(lang('Reply to forms'), lang('E-mails a reply to whoever sent a form, in your name, at once'), 'bi-reply'),
		'calendars' => array(lang('Calendars'),  lang('The calendars and the events on them; writing adds, changes, publishes or removes an event, not its repeats or reservations'), 'bi-calendar-event'),
		'seo'       => array(lang('SEO'),        lang('What the analysis found across the site and the addresses visitors did not find, as lists to work through'), 'bi-graph-up-arrow'),
		'content_review' => array(lang('Content review'), lang('Who reads a page or collection record again, and by when; writing sets a page\'s or record\'s review'), 'bi-clipboard-check'),
		'webhooks'  => array(lang('Webhooks'),   lang('Registering, changing and testing an address for event notifications'), 'bi-megaphone'),
		'meta'      => array(lang('Site info'),  lang('Currency, tax and order statuses - read only'), 'bi-info-circle'),
		'system'    => array(lang('System'),     lang('The health score and the checks behind it, for your own monitoring, and the audit trail'), 'bi-activity'),
		'visitors'  => array(lang('Visitors'),   lang('Visits and page views, the most viewed content and where visits came from, as totals - never a single visit'), 'bi-bar-chart'),
		'users'     => array(lang('Users'),      lang('The panel\'s accounts, their roles and rights, never a password; writing opens, changes and closes accounts, held by an administrator only'), 'bi-person-gear'),
		'privacy'   => array(lang('Privacy'),    lang('The personal data inventory with its transfers, and the requests people sent about their data; writing opens an erasure request, which a person decides in the panel'), 'bi-shield-lock'),
		'site_log'  => array(lang('Site Log'),   lang('Who did what on the site and from which address - read only'), 'bi-journal-text'),
		'fediverse' => array(lang('Fediverse'),  lang('The Fediverse account\'s followers and what was delivered to them - read only'), 'bi-mastodon'),
		'campaigns' => array(lang('Campaigns'),  lang('E-mail and SMS campaigns, how far sending has got and who they go to; writing holds, releases, cancels, corrects or removes an e-mail campaign, and drafts, changes or cancels an SMS campaign'), 'bi-envelope'),
		'campaigns_sms' => array(lang('Send SMS campaigns'), lang('Releases an SMS campaign for sending, now or at a time; the SMS provider bills every message. Drafting, changing and cancelling one are under Campaigns'), 'bi-chat-dots'),
		'contact_groups' => array(lang('Contact Groups'), lang('The lists campaigns go to and who is on them; writing makes, renames and removes empty groups, puts contacts in or takes them out and records their e-mail choice'), 'bi-people'),
		'account'   => array(lang('Own account'), lang('Notifications, signed-in devices and push registration of the account the calls act for'), 'bi-person-badge'),
		'storefront_read'     => array(lang('Storefront catalogue'), lang('For a shop front of your own: the public catalogue, shipping and payment methods, as a visitor sees them'), 'bi-shop-window'),
		'storefront_cart'     => array(lang('Storefront cart'), lang('For a shop front of your own: a shopper\'s own cart, its products and its shipping choice'), 'bi-basket'),
		'storefront_checkout' => array(lang('Storefront checkout'), lang('For a shop front of your own: placing a shopper\'s own order and paying for it') . '. ' . lang('The Pre-Save and Post-Save Hook Code of a checkout page does not run for these orders.') . ' ' . lang('After a payment the shopper comes back only to a host listed for the application.'), 'bi-credit-card'),
		'storefront_customer' => array(lang('Storefront customers'), lang('For a shop front of your own: signing customers in and up, and what each may see and change on their own account. The site\'s CAPTCHA is not asked at this sign-up: the application answers for telling people from bots'), 'bi-person-check'),
		'delete_permanently' => array(lang('Delete for good'), lang('Deletes records for good, beyond recovery, where it may write them. Without it what it deletes goes to the Recycle Bin'), 'bi-trash3')
	);

	if (isset($text[$key])) {

		return $text[$key];

	}

	// A group a module contributed (see includes/api/modules.php). It carries
	// its own wording, because this screen cannot know what an ERP permission
	// covers - and "Erp" with an empty line under it is what the operator would
	// otherwise be asked to grant.
	return array(
		isset($group['label']) && ($group['label'] !== '') ? $group['label'] : ucfirst($key),
		isset($group['description']) ? $group['description'] : '',
		isset($group['icon']) && ($group['icon'] !== '') ? $group['icon'] : 'bi-key'
	);

}

// The rows a starting point ticks, named as the picker names them, for the
// line under the Automation platform card: "Orders (Read)". $choices is
// group key => 'read' or 'write' (api_app_start_choices()), $groups
// api_scope_groups(); a module's row takes its own label, and a key no
// group has is left out.
function api_app_start_names($choices, $groups) {

	$names = array();

	foreach ((array)$choices as $key => $choice) {

		if (!isset($groups[$key])) {

			continue;

		}

		$text = api_settings_group_text($key, $groups[$key]);

		$names[] = $text[0] . ' (' . (($choice === 'write')
			? (($key === 'webhooks') ? lang('Manage') : lang('Write'))
			: lang('Read')) . ')';

	}

	return $names;

}

// Which level of a row holds a scope that moves money: 'read' when its read
// scope does (then any choice holds it), 'write' when only its write scope
// does, '' when neither. $money_scopes is api_app_money_scopes(). Pure.
function api_app_permission_money($group, $money_scopes) {

	$money_scopes = (array)$money_scopes;

	if (!empty($group['read']) && in_array($group['read'], $money_scopes, true)) {

		return 'read';

	}

	if (!empty($group['write']) && in_array($group['write'], $money_scopes, true)) {

		return 'write';

	}

	return '';

}

// The scopes of every route that moves money, the core's and the switched-on
// modules', worked out once a request.
function api_app_permission_money_scopes() {

	static $scopes = null;

	if ($scopes === null) {

		$routes = api_schema();

		if (function_exists('api_module_contributions')) {

			$routes = array_merge($routes, api_module_contributions('api_routes'));

		}

		$scopes = api_app_money_scopes($routes);

	}

	return $scopes;

}

// A rail under the heads None, Read and Write. $levels says which of 'read'
// and 'write' it offers; a rail that only writes keeps the Read column empty,
// so Write stands under its head. Each radio gets the id
// <$id>_none, _read or _write; $attributes go on every radio.
function api_app_permission_rail_html($name, $id, $levels, $labels, $labelledby, $describedby = '', $attributes = array()) {

	$icons = array('' => 'bi-lock-fill', 'read' => 'bi-eye-fill', 'write' => 'bi-pencil-fill');

	$stop = function ($value) use ($id, $labels, $icons, $attributes) {
		return array(
			'value' => $value,
			'label' => $labels[$value],
			'icon'  => $icons[$value],
			'data'  => array('id' => $id . '_' . (($value === '') ? 'none' : $value)) + $attributes
		);
	};

	$stops = array($stop(''));

	if (!empty($levels['read'])) {

		$stops[] = $stop('read');

	} elseif (!empty($levels['write'])) {

		$stops[] = null;

	}

	if (!empty($levels['write'])) {

		$stops[] = $stop('write');

	}

	return pg_reach_scale($name, $stops, '', $labelledby, $describedby);

}

// One permission row. The posted name is $prefix[group]; the element ids
// start with $id_prefix, so the two copies on the page never share an id.
// $money is api_app_permission_money() of the row. A row for one kind of
// application (the group's 'kind') is hidden until the script hears that the
// picker stands for that kind (pgAppAccess.setKind()).
function api_app_permission_row_html($key, $group, $prefix, $id_prefix, $money) {

	$text = api_settings_group_text($key, $group);

	$id = $id_prefix . '_' . $key;

	$labels = array('' => lang('None'), 'read' => lang('Read'), 'write' => ($key === 'webhooks') ? lang('Manage') : lang('Write'));

	$pill = ($money !== '')
		? ' <small class="pg-pill pg-tone-amber api-pick-money">' . lang('Moves money') . '</small>'
		: '';

	return '
			<div class="api-perm" data-group="' . h($key) . '" data-read="' . (($group['read'] !== '') ? 1 : 0) . '" data-write="' . (($group['write'] !== '') ? 1 : 0) . '" data-money="' . $money . '"' . (isset($group['kind']) ? ' data-only-kind="' . h($group['kind']) . '" hidden' : '') . (!empty($group['by_hand']) ? ' data-by-hand' : '') . '>
				<i class="bi ' . h($text[2]) . '" aria-hidden="true"></i>
				<div class="api-perm-text"><b id="' . $id . '_label"><span data-perm-name>' . h($text[0]) . '</span>' . $pill . '</b><span>' . h($text[1]) . '</span></div>
				' . api_app_permission_rail_html($prefix . '[' . $key . ']', $id, $group, $labels, $id . '_label') . '
			</div>';

}

// The three bulk buttons of the bar.
function api_app_permission_bulk_html() {

	$html = '';

	foreach (array('none' => lang('None'), 'read' => lang('All read'), 'write' => lang('All write')) as $which => $label) {

		$html .= '<button type="button" class="pg-button pg-button-ghost pg-button-sm" data-bulk="' . $which . '">' . h($label) . '</button>';

	}

	return $html;

}

// One area: its row, whose rail sets every permission of it, and its
// permissions, shut at first. The rail's own radios have no form
// (form=""), so they are never posted; the permissions' radios are.
function api_app_permission_area_html($area, $head, $groups, $prefix, $id_prefix, $money_scopes) {

	$id = $id_prefix . '_area_' . $area;

	$levels = array('read' => false, 'write' => false);

	$rows = '';

	foreach ($groups as $key => $group) {

		$levels['read'] = $levels['read'] || ($group['read'] !== '');

		$levels['write'] = $levels['write'] || ($group['write'] !== '');

		$rows .= api_app_permission_row_html($key, $group, $prefix, $id_prefix, api_app_permission_money($group, $money_scopes));

	}

	// The area's line of the summary in each state, as the list's tiles say it.
	$words = array();

	foreach (array('read', 'write') as $level) {

		$words[$level] = api_app_reach_words($head[0], array('level' => $level, 'money' => false));

		$words[$level . '_money'] = api_app_reach_words($head[0], array('level' => $level, 'money' => true));

	}

	return '
		<section class="api-pick-area" data-area="' . $area . '" data-words="' . h(json_encode($words)) . '" aria-labelledby="' . $id . '">
			<div class="api-pick-head">
				<button type="button" class="api-pick-toggle" data-pick-toggle aria-expanded="false" aria-controls="' . $id . '_rows" aria-labelledby="' . $id . '" aria-describedby="' . $id . '_line">
					<i class="bi bi-chevron-right api-pick-chevron" aria-hidden="true"></i>
					<span class="pg-icon-tile pg-tone-' . $head[2] . '" aria-hidden="true"><i class="bi ' . $head[1] . '"></i></span>
					<span class="api-pick-what"><b id="' . $id . '">' . h($head[0]) . '</b><span id="' . $id . '_line">' . h($head[3]) . '</span></span>
				</button>
				<span class="api-pick-state" id="' . $id . '_state" data-area-state></span>
				' . api_app_permission_rail_html($id, $id . '_all', $levels, array('' => lang('None'), 'read' => lang('Read'), 'write' => lang('Write')), $id, $id . '_state', array('form' => '', 'data-area-level' => '')) . '
			</div>
			<div class="api-pick-rows" id="' . $id . '_rows" hidden>' . $rows . '
			</div>
		</section>';

}

// The whole picker for $groups (api_scope_groups()). $prefix names the posted
// fields (scope[group]), $id_prefix the elements; $money_scopes is
// api_app_money_scopes().
function api_app_permission_picker_html($groups, $prefix, $id_prefix, $money_scopes) {

	$areas = api_app_permission_areas();

	$rows = array();

	foreach ($groups as $key => $group) {

		$rows[api_app_permission_area($key, $group)][$key] = $group;

	}

	$sections = '';

	foreach ($areas as $area => $head) {

		if (isset($rows[$area])) {

			$sections .= api_app_permission_area_html($area, $head, $rows[$area], $prefix, $id_prefix, $money_scopes);

		}

	}

	return '
<div class="api-pick" data-pg-app-access
	data-count-text="' . h(lang('{var:1} of {var:2} chosen')) . '"
	data-custom-text="' . h(lang('Custom · {var:1} of {var:2}')) . '"
	data-money-title="' . h(lang('Give permissions that move money?')) . '"
	data-money-text="' . h(lang('Every permission shown is set to Write. Those among them that move money: {var:1} ({var:2}).')) . '"
	data-money-yes="' . h(lang('All write')) . '">
	<div class="api-pick-bar">
		<div class="api-pick-tools">
			<div class="api-pick-search">
				<i class="bi bi-search" aria-hidden="true"></i>
				<input type="search" class="form-control form-control-sm" id="' . $id_prefix . '_search" data-pick-search
					placeholder="' . h(lang('Search permissions')) . '" aria-label="' . h(lang('Search permissions')) . '" autocomplete="off">
			</div>
			<span class="small fg-2 text-nowrap" data-pick-count></span>
			<div class="api-pick-bulk" role="group" aria-label="' . h(lang('Choose for every permission')) . '">' . api_app_permission_bulk_html() . '</div>
		</div>
		<div class="api-pick-cols" aria-hidden="true">
			<div class="api-pick-stops"><span>' . h(lang('None')) . '</span><span>' . h(lang('Read')) . '</span><span>' . h(lang('Write')) . '</span></div>
		</div>
	</div>
	<p class="visually-hidden" data-pick-said role="status"></p>
	<div class="api-pick-cols">
		<div class="api-pick-areas">' . $sections . '
			<p class="small fg-2 py-5 text-center mb-0" data-pick-empty hidden>' . lang('No permission matches the search.') . '</p>
		</div>
		<section class="pg-card-inner api-pick-sum" aria-labelledby="' . $id_prefix . '_sum">
			<b id="' . $id_prefix . '_sum">' . h(lang('What this application can do')) . '</b>
			<ul data-pick-sum></ul>
			<p data-pick-sum-none>' . h(lang('No permission yet')) . '</p>
			<template><li><span data-sum-words></span><small hidden><span class="pg-pill pg-tone-amber api-pick-money">' . h(lang('Moves money')) . '</span> <span data-sum-money></span></small></li></template>
		</section>
	</div>
</div>';

}

// The picker's layout. The rails and their heads share one column, so the
// heads in the bar stand over every rail; under 560 px of room a rail takes
// a line of its own, 44 px high, and the heads the same width.
function api_app_permission_style() {

	return pg_reach_style() . '
<style>
@layer custom {
	.api-pick { container-type: inline-size; --api-pick-rail: 13.5rem; }
	.api-pick-bar { position: sticky; top: 0; z-index: 2; padding: 8px 0 6px; background: var(--bs-dialog-bg, var(--pg-surface-1)); }
	/* The body of a drawer or a window has 16px of padding above the bar; stuck
	   at 0 the rows showed through that band, so the bar sticks over it. In the
	   Permissions tab of the window it is the first part and keeps its place. */
	:is(.drawer-body, .dialog-body) .api-pick-bar { top: -16px; padding-top: 24px; }
	#d_perms .api-pick > .api-pick-bar { margin-top: -16px; }
	.api-pick-tools { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
	.api-pick-search { position: relative; flex: 1 1 12rem; min-width: 0; }
	.api-pick-search > i { position: absolute; inset-inline-start: 10px; top: 50%; transform: translateY(-50%); color: var(--pg-fg-2); }
	.api-pick-search > input { padding-inline-start: 30px; }
	.api-pick-bulk { display: flex; flex-wrap: wrap; gap: 4px; }
	.api-pick-cols { display: grid; gap: 16px; align-items: start; }
	.api-pick-stops { display: grid; grid-template-columns: repeat(3, 1fr); width: var(--api-pick-rail); margin-top: 8px;
		margin-inline-start: auto; text-align: center; font-size: var(--pg-text-meta); font-weight: var(--pg-weight-strong); color: var(--pg-fg-3); }
	.api-pick-areas { min-width: 0; border-bottom: 1px solid var(--pg-border-color); }
	.api-pick-area { border-top: 1px solid var(--pg-border-color); }
	.api-pick-head, .api-perm { display: grid; grid-template-columns: minmax(0, 1fr) var(--api-pick-rail); align-items: center; column-gap: 12px; }
	.api-pick-head { padding: 6px 0; }
	.api-pick-head > .pg-reach, .api-perm > .pg-reach { grid-column: 2; width: calc(100% * var(--pg-reach-stops) / 3); }
	.api-pick-head > .pg-reach { grid-row: 1 / span 2; }
	.api-pick-toggle { grid-column: 1; display: flex; align-items: center; gap: 10px; min-width: 0; min-height: 44px; padding: 4px 0;
		border: 0; border-radius: 8px; background: none; color: inherit; text-align: start; }
	.api-pick-toggle:focus-visible { outline: 2px solid var(--pg-accent); outline-offset: 2px; }
	.api-pick-chevron { flex: none; color: var(--pg-fg-3); transition: transform .15s; }
	.api-pick-toggle[aria-expanded="true"] .api-pick-chevron { transform: rotate(90deg); }
	.api-pick-what { min-width: 0; }
	.api-pick-what b, .api-pick-what span { display: block; }
	.api-pick-what span, .api-pick-state { font-size: var(--pg-text-meta); color: var(--pg-fg-2); }
	.api-pick-state { grid-column: 1; padding-inline-start: 64px; padding-bottom: 4px; font-weight: var(--pg-weight-strong); }
	.api-pick-state:empty { display: none; }
	.api-pick-rows { padding-bottom: 8px; }
	.api-perm { grid-template-columns: 18px minmax(0, 1fr) var(--api-pick-rail); padding: 10px 0; padding-inline-start: 34px; border-top: 1px solid var(--pg-border-color-translucent); }
	.api-perm > i { color: var(--pg-fg-2); text-align: center; }
	.api-perm > .pg-reach { grid-column: 3; }
	.api-perm-text { min-width: 0; }
	.api-perm-text > b { display: block; font-size: var(--pg-text-2); }
	.api-perm-text > span { display: block; font-size: var(--pg-text-meta); color: var(--pg-fg-2); }
	.api-pick .api-pick-money { display: inline-flex; vertical-align: middle; }
	.api-perm-text .api-pick-money { margin-inline-start: 6px; }
	.api-pick-area[hidden], .api-pick-rows[hidden], .api-perm[hidden] { display: none; }
	.api-pick-sum { padding: 12px 14px; }
	.api-pick-sum ul { margin: 8px 0 0; padding: 0; list-style: none; }
	.api-pick-sum li + li { margin-top: 8px; }
	.api-pick-sum li small { display: block; margin-top: 2px; color: var(--pg-fg-2); }
	.api-pick-sum li small[hidden] { display: none; }
	.api-pick-sum p { margin: 8px 0 0; color: var(--pg-fg-2); }
	.api-pick-sum ul, .api-pick-sum p, .api-pick-sum li small { font-size: var(--pg-text-2); }
	@media (pointer: coarse) {
		.api-pick .pg-reach { height: 44px; border-radius: 22px; }
		.api-pick-search > input, .api-pick-bulk > .pg-button { min-height: 44px; }
	}
	@container (min-width: 800px) {
		.api-pick-cols { grid-template-columns: minmax(0, 1fr) 17rem; gap: 24px; }
		.api-pick-sum { position: sticky; top: 6rem; }
	}
	@container (max-width: 559.98px) {
		/* On a phone the names of the stops alone stay in sight: the search
		   and the buttons above them would take a third of the window. */
		.api-pick-bar, .api-pick-bar > .api-pick-cols { display: contents; }
		.api-pick-stops { position: sticky; top: 0; z-index: 2; width: 100%; padding: 8px 0 6px; background: var(--bs-dialog-bg, var(--pg-surface-1)); }
		:is(.drawer-body, .dialog-body) .api-pick-stops { top: -16px; padding-top: 16px; margin-top: 0; }
		.api-pick-head, .api-perm { grid-template-columns: minmax(0, 1fr); row-gap: 6px; }
		.api-pick-head { padding: 6px 0 12px; }
		.api-perm { grid-template-columns: 18px minmax(0, 1fr); padding-inline-start: 0; padding-bottom: 12px; }
		.api-pick-head > .pg-reach { grid-column: 1; grid-row: auto; }
		.api-perm > .pg-reach { grid-column: 1 / -1; }
		.api-pick .pg-reach { height: 44px; border-radius: 22px; }
		.api-pick .pg-reach-knob { width: 34px; height: 34px; font-size: 15px; }
		.api-pick-search > input, .api-pick-bulk > .pg-button { min-height: 44px; }
	}
	@media (prefers-reduced-motion: reduce) { .api-pick-chevron { transition: none; } }
}
</style>';

}

// The tag that loads the picker's script, with its file time so a changed
// file is fetched again.
function api_app_permission_script_tag() {

	$file = PG_FUNCTIONS_DIR . '/assets/js/api_app_access.js';

	return '<script defer src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/api_app_access.js?v=' . (int)@filemtime($file) . '"></script>';

}

// The picker as Application Access draws it, for the window ('scope',
// 'd_scope') and the sheet ('scope', 'n_scope'). The first copy on the page
// brings the style and the script.
function api_settings_permission_rows($prefix, $id_prefix = '') {

	static $first = true;

	// The rows are drawn in two places on one page. The posted name has to be
	// the same in both, the element ids must not be: a duplicate id makes a
	// label drive the first copy of the control instead of its own.
	if ($id_prefix === '') { $id_prefix = $prefix; }

	$html = api_app_permission_picker_html(api_scope_groups(), $prefix, $id_prefix, api_app_permission_money_scopes());

	if ($first) {

		$first = false;

		$html = api_app_permission_style() . pg_reach_script_tag() . api_app_permission_script_tag() . $html;

	}

	return $html;

}
