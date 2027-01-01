<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Every scope the external API knows, and the one place the write-implies-read
// rule is written down.
//
// The previous permission model stored the implication as data: choosing "edit"
// wrote both an edit row and a read row, and the check then implied read from
// edit a second time at request time. The same rule in two places drifts, and
// the stored copy meant the record no longer said what the operator actually
// chose. Here the operator's choice is stored verbatim and the implication is
// applied once, on the way in, by api_scopes_expand().

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
	exit;
}

// Resource groups, in the order the permission screen shows them. 'read' or
// 'write' set to '' means the resource does not offer that half at all:
// inventory is write-only (stock, its locations and levels per location are
// read under products:read), meta is read-only.
// offers:write covers the offer's own row - switched on or off, its message,
// its dates - and its removal; building one cannot be done from outside: an
// offer is a rule with a condition tree and a result set behind it, and the
// editor that builds those is where the rules live. The endpoint descriptions
// say so in as many words.
//
// 'kind' on a group means the permission is asked only of applications of that
// kind (api_apps.kind). Here alone is it said: with $kind given the groups of
// other kinds are left out, which is what a screen that draws or saves the
// permissions of one kind of application asks for, and api_scopes_for_kind()
// keeps such a permission off every other row. 'by_hand' means no choice made
// for many permissions at once (All write, an area's rail) gives it.
// 'no_preset' keeps a write out of the consent screen's preset that ticks the
// writes; its value is the reason, one sentence the screen shows beside the
// permission's name (English, lang() at the screen). A write without it is
// ticked by that preset, but for one that brings a read the preset "All"
// leaves out: the group's own, or the one 'brings' names when the read is a
// row of its own. 'read_note' is the sentence shown then.
function api_scope_groups($kind = null) {

	$groups = array(

		'products'  => array('label' => 'Products',   'read' => 'products:read',  'write' => 'products:write'),

		'inventory' => array('label' => 'Inventory',  'read' => '',               'write' => 'inventory:write'),

		'orders'    => array('label' => 'Orders',     'read' => 'orders:read',    'write' => 'orders:write'),

		// The store's shipping methods, shipping zones and tax zones: what
		// checkout charges for an address. Read under orders (GET /store/...); writing them changes
		// every later checkout's shipping and tax, so it is its own right.
		'store'     => array('label' => 'Store settings', 'read' => '',           'write' => 'store:write'),

		'customers' => array('label' => 'Customers',  'read' => 'customers:read', 'write' => 'customers:write'),

		// The addresses a customer saved in their address book: every route
		// that lists them asks for this. It reads, but stands as a write so
		// that no list of reads (an assistant's key, the plugin, a bulk
		// choice) brings it along: no key holds it until its owner ticks it.
		'customers_addresses' => array('label' => 'Customer address books', 'read' => '', 'write' => 'customers:addresses', 'no_preset' => 'Reads the addresses customers saved in their address books.'),

		'pages'     => array('label' => 'Pages',      'read' => 'pages:read',     'write' => 'pages:write'),

		// The layout of the Visual Page Editor's pages. Writing a layout means
		// proposing: a change waits until a designer applies it, so an
		// application never rewrites a layout by itself. It may add a page as a
		// draft, set when a page goes on the site and comes off it, put back a
		// layout a person published before (a revision), and share a design's
		// drafts as a prototype by a link (never as an MCP tool). Ads and ad
		// regions are the exception: they are written directly and go live at
		// once (/design/ads, /design/ad-regions), as are auto dialogs and common
		// regions (/design/auto-dialogs, /design/common-regions).
		'design'    => array('label' => 'Page design', 'read' => 'design:read',   'write' => 'design:write'),

		// A/B experiments of the designed pages and their results. Writing
		// starts, pauses or ends one; setting one up and publishing the
		// winner's design stay in the panel.
		'experiments' => array('label' => 'Experiments', 'read' => 'experiments:read', 'write' => 'experiments:write'),

		// The appointment bookings of the staff agenda. Writing books a free
		// time for a customer, moves a booking's status and cancels one; the
		// services and the staff members' hours stay in the panel.
		'bookings'  => array('label' => 'Bookings',   'read' => 'bookings:read',  'write' => 'bookings:write'),

		// The walk-in queue of Calendars > Queue. Writing takes a number for
		// a visitor (a kiosk application), calls the next number to an open
		// desk and finishes it; places, desks and opening a desk stay in the
		// panel.
		'queue'     => array('label' => 'Queue',      'read' => 'queue:read',     'write' => 'queue:write'),

		// What visitors wrote under pages, records, products and events.
		// Writing is moderation: publishing, holding, featuring, removing.
		'comments'  => array('label' => 'Comments',   'read' => 'comments:read',  'write' => 'comments:write'),

		'offers'    => array('label' => 'Offers',     'read' => 'offers:read',    'write' => 'offers:write'),

		// A key code gets its offer at checkout like the offer's own code, so
		// minting one is handing out a discount, and reading them is holding
		// codes a shopper could redeem: neither rides on offers. Writing makes
		// codes for an existing offer, changes or removes one.
		'key_codes' => array('label' => 'Key Codes',  'read' => 'key_codes:read', 'write' => 'key_codes:write', 'read_note' => 'Also reads the discount codes a shopper can redeem.'),

		// A gift card's code is spendable money, so it is not read under
		// orders: an integration reporting sales has no business holding the
		// codes. Writing issues a card, changes its balance or expiry, or
		// removes it.
		'gift_cards' => array('label' => 'Gift Cards', 'read' => 'gift_cards:read', 'write' => 'gift_cards:write', 'read_note' => 'Also reads the gift card codes, which are spent like money.'),

		// What the affiliate program owes its affiliates. Writing moves a
		// commission's status as the commissions screen does (pending,
		// payable, ineligible, paid); the paying happens outside the site.
		// Approving an affiliate is the contact screen's right and sits
		// under customers:write.
		'commissions' => array('label' => 'Commissions', 'read' => 'commissions:read', 'write' => 'commissions:write'),

		'files'     => array('label' => 'Files',      'read' => 'files:read',     'write' => 'files:write'),

		// Writing is an event's words, times, calendars and publishing. Its
		// repeats, reservation spots, rooms and the product they are sold
		// through stay on its own screen.
		'calendars' => array('label' => 'Calendars',  'read' => 'calendars:read', 'write' => 'calendars:write'),

		// A form is drawn in the page designer, with its validation, upload
		// folders and contact mapping, and that stays there. What an
		// integration needs is what came in on it; writing means what the
		// submitted-form screen writes - complete or not, and the text answers.
		'forms'     => array('label' => 'Forms',      'read' => 'forms:read',     'write' => 'forms:write'),

		// E-mailing a reply to whoever sent a submission, in the person's
		// name: a row of its own, never part of forms:write, so no
		// connection sends until the person ticks it on the consent screen.
		// Only a person's connection sends (api_form_submission_reply()).
		'forms_reply' => array('label' => 'Reply to forms', 'read' => '', 'write' => 'forms:reply', 'no_preset' => 'Sends e-mail in your name to people who filled in a form.'),

		// Read only: a finding is produced by the analyser, and the way to clear
		// one is to fix what it is about through the record's own endpoint. The
		// 404 log is read the same way; a redirect for an address in it is a
		// short link (POST /short-links, pages:write).
		'seo'       => array('label' => 'SEO',        'read' => 'seo:read',       'write' => ''),

		// Who reads a page or collection record again, and by when (the
		// Content review screen). The screen opens to every panel user; a user
		// (role 3) reaches only the items they are the person of, which the
		// endpoints filter for.
		'content_review' => array('label' => 'Content review', 'read' => 'content_review:read', 'write' => 'content_review:write'),

		// The Privacy centre: the personal data inventory with its transfers,
		// and the requests people sent about their data. The write opens an
		// erasure request; answering, erasing and refusing stay in the panel,
		// where a person confirms them.
		'privacy'   => array('label' => 'Privacy',    'read' => 'privacy:read',   'write' => 'privacy:write', 'no_preset' => 'Opens requests to erase a person\'s data.'),

		'webhooks'  => array('label' => 'Webhooks',   'read' => '',               'write' => 'webhooks:manage'),

		'meta'      => array('label' => 'Site info',  'read' => 'meta:read',      'write' => ''),

		// The health report: the score and the checks behind it, for the
		// operator's own monitoring. Read only, and nothing here is sent
		// anywhere by the site itself.
		'system'    => array('label' => 'System',     'read' => 'system:read',    'write' => ''),

		// Traffic, added up: visits, page views, what was viewed most and where
		// visits came from. Never a single visit, which carries an address and
		// a place.
		'visitors'  => array('label' => 'Visitors',   'read' => 'visitors:read',  'write' => ''),

		// E-mail campaigns and who they go to. Writing holds, releases,
		// cancels, corrects or removes one; putting one together, recipients
		// and all, stays on its own screen.
		'campaigns' => array('label' => 'Campaigns',  'read' => 'campaigns:read', 'write' => 'campaigns:write'),

		// Releasing an SMS campaign: the provider bills every message, so it
		// is a row of its own, never part of campaigns:write, and no key
		// sends until its owner ticks it. Drafts, changes and cancelling stay
		// under campaigns:write.
		'campaigns_sms' => array('label' => 'Send SMS campaigns', 'read' => '', 'write' => 'campaigns:sms', 'no_preset' => 'Sends text messages, and each one costs money.'),

		// The lists campaigns go to and who is on them. Writing makes, changes
		// and removes a group (an empty one only), puts contacts in or takes
		// them out and records their choice for the group's e-mail.
		'contact_groups' => array('label' => 'Contact Groups', 'read' => 'contact_groups:read', 'write' => 'contact_groups:write'),

		// The panel's accounts: role, rights, last online and second factor,
		// never a password or a key. Opening, changing and closing accounts
		// is a right of its own, held by an administrator only.
		'users'     => array('label' => 'Users',      'read' => 'users:read',     'write' => 'users:write', 'no_preset' => 'Opens and changes panel accounts and their rights.'),

		// Who did what on the site, from which address. Read only.
		'site_log'  => array('label' => 'Site Log',   'read' => 'site_log:read',  'write' => ''),

		// The Fediverse account's followers and what was delivered to them.
		// Read only: blocks and retries stay on the settings screen.
		'fediverse' => array('label' => 'Fediverse',  'read' => 'fediverse:read', 'write' => ''),

		// The caller's own account: its notifications, the devices it is signed
		// in on and its push registration. A device signed in by a person always
		// holds it; an application only when the operator gives it, because an
		// integration syncing stock has no business reading its owner's bell.
		'account'   => array('label' => 'Own account', 'read' => 'account:read', 'write' => 'account:write', 'read_note' => 'Also reads your notifications and the devices you are signed in on.'),

		// The storefront API: a headless shop or an agent platform that sells
		// on the site's behalf, for a shopper it signs in itself
		// (includes/api/storefront.php). Four rows of one level each, because
		// a row's write brings its read (api_scopes_expand()) and none of
		// these brings another. None brings orders:* or customers:* either: a
		// shopper sees their own basket, orders and addresses.
		'storefront_read'     => array('label' => 'Storefront catalogue', 'read' => 'storefront:read', 'write' => ''),
		'storefront_cart'     => array('label' => 'Storefront cart',      'read' => '',                'write' => 'storefront:cart'),
		'storefront_checkout' => array('label' => 'Storefront checkout',  'read' => '',                'write' => 'storefront:checkout'),
		'storefront_customer' => array('label' => 'Storefront customers', 'read' => '',                'write' => 'storefront:customer'),

		// Deleting past the Recycle Bin, for an application a person connects
		// by sign-in (permanent_delete.php). It opens no endpoint: it goes with
		// the write permission of the record. A key and a team devices session
		// delete for good without it, so they are never shown it.
		'delete_permanently' => array('label' => 'Delete for good', 'read' => '', 'write' => 'records:delete_permanently', 'kind' => 'oauth', 'by_hand' => true, 'no_preset' => 'Deletes records beyond recovery.')

	);

	// A module that brings endpoints brings the permission they sit behind. It
	// is offered only while the module is switched on: a key must not be able to
	// hold a permission for a module the site is not running.
	require_once(dirname(__FILE__) . '/modules.php');

	$groups += api_module_contributions('scope_groups');

	return ($kind === null) ? $groups : array_filter($groups, function ($group) use ($kind) {

		return !isset($group['kind']) || ($group['kind'] === $kind);

	});

}

// $scopes without the permissions asked only of applications of another kind
// than $kind (a group's 'kind'): what every place that stores an
// application's permissions stores.
function api_scopes_for_kind($scopes, $kind) {

	$other = array();

	foreach (array_diff_key(api_scope_groups(), api_scope_groups($kind)) as $group) {

		$other[] = $group['read'];
		$other[] = $group['write'];

	}

	return array_values(array_diff((array)$scopes, $other));

}

// Flat list of valid scope strings. Anything not in here is not a scope, no
// matter what arrives in a form post.
function api_scopes_all() {

	$all = array();

	foreach (api_scope_groups() as $group) {

		if ($group['read'] !== '') {

			$all[] = $group['read'];

		}

		if ($group['write'] !== '') {

			$all[] = $group['write'];

		}

	}

	return $all;

}

function api_scope_is_valid($scope) {

	return in_array($scope, api_scopes_all(), true);

}

// What gets stored: exactly what was chosen, minus anything unknown. The
// permission screen posts arbitrary strings like any other form, so this is the
// gate that keeps invented scopes out of the record.
function api_scopes_normalise($scopes) {

	if (!is_array($scopes)) {

		return array();

	}

	$clean = array();

	foreach ($scopes as $scope) {

		$scope = strtolower(trim((string)$scope));

		if (api_scope_is_valid($scope) && !in_array($scope, $clean, true)) {

			$clean[] = $scope;

		}

	}

	sort($clean);

	return $clean;

}

// What gets checked: the stored set plus the reads that each granted write
// implies. Called once per request, never stored.
function api_scopes_expand($scopes) {

	$expanded = api_scopes_normalise($scopes);

	foreach (api_scope_groups() as $group) {

		if ($group['write'] === '' || $group['read'] === '') {

			continue;

		}

		if (in_array($group['write'], $expanded, true) && !in_array($group['read'], $expanded, true)) {

			$expanded[] = $group['read'];

		}

	}

	sort($expanded);

	return $expanded;

}

function api_has_scope($granted, $needed) {

	if ($needed === '') {

		return true;

	}

	return is_array($granted) && in_array($needed, $granted, true);

}

// The permission of a route that a caller holding $granted is asked for: the
// route's own ('scope'), or the first held of those that open it as well
// ('also_scopes'). A route of two kinds of record names each kind's permission
// and its handler asks which records the caller may reach. Pure.
function api_route_scope($route, $granted) {

	$scope = isset($route['scope']) ? (string)$route['scope'] : '';

	if (api_has_scope($granted, $scope)) {

		return $scope;

	}

	foreach (isset($route['also_scopes']) ? (array)$route['also_scopes'] : array() as $other) {

		if (api_has_scope($granted, (string)$other)) {

			return (string)$other;

		}

	}

	return $scope;

}

// What the application's owner is allowed to delegate.
//
// An application never carries more than the person who owns it. The rules are
// the panel's own - validate_ecommerce_access() and validate_area_access() -
// deliberately reused rather than restated, so an operator never finds the API
// stricter or looser than the screens they already know. Loose comparison on
// the manage_* flags is that reuse: those columns hold 'yes' in some releases
// and '1' in others, and the panel has always compared them this way.
//
// The intersection is computed on every request, not stored, so demoting a user
// narrows their applications immediately.
function api_owner_scopes($owner) {

	$role = (int)$owner['role'];

	$scopes = array();

	$store_is_on = defined('ECOMMERCE') && ECOMMERCE === true;

	$manages_commerce = ($role < 3) || ($owner['manage_ecommerce'] == true);

	$manages_contacts = ($role < 3) || ($owner['manage_contacts'] == true);

	if ($store_is_on && $manages_commerce) {

		$scopes[] = 'products:read';
		$scopes[] = 'products:write';
		$scopes[] = 'inventory:write';
		$scopes[] = 'orders:read';
		$scopes[] = 'orders:write';
		$scopes[] = 'store:write';
		$scopes[] = 'offers:read';
		$scopes[] = 'offers:write';

		// The gift cards screen opens to the same people.
		$scopes[] = 'gift_cards:read';
		$scopes[] = 'gift_cards:write';

		// And the key code screens.
		$scopes[] = 'key_codes:read';
		$scopes[] = 'key_codes:write';

		// The commissions screen opens to the same people, and its edit too.
		$scopes[] = 'commissions:read';
		$scopes[] = 'commissions:write';

		// Selling through another front end is the store's own decision.
		$scopes[] = 'storefront:read';
		$scopes[] = 'storefront:cart';
		$scopes[] = 'storefront:checkout';
		$scopes[] = 'storefront:customer';

		// The panel shows a customer's address book where the shop chooses a
		// subscription's delivery address, a screen of the store; the
		// customer is a contact, so both rights are asked.
		if ($manages_contacts === true) {

			$scopes[] = 'customers:addresses';

		}

	}

	// A shop that is switched off keeps the permissions of what it still owes.
	if (!$store_is_on && $manages_commerce) {

		foreach (array('orders:read', 'orders:write', 'customers:addresses') as $owed_scope) {

			if (($manages_contacts || ($owed_scope !== 'customers:addresses')) && api_scope_shop_open($owed_scope)) {

				$scopes[] = $owed_scope;

			}

		}

	}

	if ($manages_contacts) {

		$scopes[] = 'customers:read';

		// The address book is the same right in both directions: whoever may
		// open a contact in the panel may let a machine add one.
		$scopes[] = 'customers:write';

		// The contact group screens open to the same people; below the
		// manager role a user reaches only the groups given to it, which the
		// endpoints filter for.
		$scopes[] = 'contact_groups:read';
		$scopes[] = 'contact_groups:write';

	}

	// Form submissions are the site's own incoming post: names, e-mail
	// addresses, messages and whatever was uploaded with them. The panel opens
	// them to role < 3 or to the manage-forms right, and what may be handed to a
	// machine is never wider than what the person could open themselves.
	if (($role < 3) || ($owner['manage_forms'] == true)) {

		$scopes[] = 'forms:read';

		// The submitted-form screen opens its edit to the same right.
		$scopes[] = 'forms:write';

		// And its Reply card.
		$scopes[] = 'forms:reply';

	}

	// The calendars, to whoever the calendar screens open them to: roles 0 to
	// 2, or a user given the calendars right - who then reads and writes only
	// the calendars assigned to them, which the endpoints filter for, and
	// publishes only with the publishing right. Not offered where the site
	// does not run its calendars.
	$manages_calendars = ($role < 3)
		|| (isset($owner['manage_calendars']) && in_array(strtolower(trim((string)$owner['manage_calendars'])), array('yes', '1', 'true'), true));

	if ((!defined('CALENDARS') || CALENDARS === true) && $manages_calendars) {

		$scopes[] = 'calendars:read';

		// The event screens open to the same people.
		$scopes[] = 'calendars:write';

	}

	// The Content review screen opens to every panel user; a user (role 3)
	// reads and marks only the items they are the person of, which the
	// endpoints filter for.
	if (($role >= 0) && ($role <= 3)) {

		$scopes[] = 'content_review:read';
		$scopes[] = 'content_review:write';

	}

	// The visitor screens open to roles 0 to 2 or the visitors right
	// (validate_visitors_access()).
	if (($role < 3)
		|| (isset($owner['manage_visitors']) && in_array(strtolower(trim((string)$owner['manage_visitors'])), array('yes', '1', 'true'), true))) {

		$scopes[] = 'visitors:read';

	}

	// The campaign screens open to roles 0 to 2 or the e-mail right
	// (validate_email_access()); below the manager role a user reaches only
	// the campaigns it created, which the endpoints filter for.
	if (($role < 3)
		|| (isset($owner['manage_emails']) && in_array(strtolower(trim((string)$owner['manage_emails'])), array('yes', '1', 'true'), true))) {

		$scopes[] = 'campaigns:read';
		$scopes[] = 'campaigns:write';

		// The SMS campaign screen, where one is released, asks the same right.
		$scopes[] = 'campaigns:sms';

	}

	// Pages are the site itself: a contributor may hold edit rights on
	// individual pages, but delegating page writes to a machine is a
	// manager-and-above decision: roles 0 to 2, the panel's 'manager' gate.
	if ($role <= 2) {

		$scopes[] = 'pages:read';
		$scopes[] = 'pages:write';

		// Files are the same decision. An upload is the one thing an outside
		// system can leave on the server, and what may be uploaded is decided
		// by the same person who decides what the pages say.
		$scopes[] = 'files:read';
		$scopes[] = 'files:write';

		// The SEO findings are about those same pages and the catalogue beside
		// them, so they are the same decision.
		$scopes[] = 'seo:read';

		// The Privacy centre opens to manager and up, as the export and
		// erasure screens beside it.
		$scopes[] = 'privacy:read';
		$scopes[] = 'privacy:write';

		// Moderating what visitors wrote under those pages is the comments
		// screen's work, which the same people do.
		$scopes[] = 'comments:read';
		$scopes[] = 'comments:write';

		// The Site Log screen opens to the same roles.
		$scopes[] = 'site_log:read';

		// So does Settings › Fediverse, which lists the followers and deliveries.
		$scopes[] = 'fediverse:read';

	}

	// Webhooks hand site events to a third-party address. Only an administrator
	// or a designer (roles 0 to 1, the panel's 'designer' gate) may delegate that;
	// a manager can pause, retry and remove existing subscriptions on the Events
	// tab of api_settings.php but cannot hand the right to an app.
	if ($role <= 1) {

		$scopes[] = 'webhooks:manage';

		// A page's layout is the designers' own work (the editor opens its
		// structure to roles 0 and 1 only), so only they may let a machine
		// read it and put changes in front of them.
		$scopes[] = 'design:read';
		$scopes[] = 'design:write';

		// The Experiments screens open to the same people.
		$scopes[] = 'experiments:read';
		$scopes[] = 'experiments:write';

		// The health report names the firewall's state, which jobs stopped
		// moving, how much disk is gone and which files fail their integrity
		// check; the audit trail beside it holds every change with its values
		// before and after. That is the operator's own detail, so the right to
		// hand it to a machine sits with the same roles that may hand out
		// events.
		$scopes[] = 'system:read';

		// The users screen opens to managers too, but a list of every account
		// with its rights and second factor is the map of who can reach what,
		// so handing it to a machine sits with the same roles. A designer
		// reaches the accounts below it, as on the screen.
		$scopes[] = 'users:read';

	}

	// Opening and closing accounts for an HR or single sign-on system. A
	// designer may make managers and users on the screen, but a leaked key
	// that makes accounts is a door nothing on the site closes in time, so
	// only an administrator hands it out; the handlers still write only the
	// roles below the owner's.
	if ($role === 0) {

		$scopes[] = 'users:write';

	}

	// The agenda opens to roles 0 to 2 and to a role-3 user who is an enabled
	// staff member, who sees only their own bookings
	// (pg_booking_agenda_user_scope()); the endpoints filter for that.
	if (($role <= 2) || (($role === 3) && function_exists('pg_booking_ready') && pg_booking_ready())) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

		if (pg_booking_agenda_user_scope(array('id' => isset($owner['id']) ? (int)$owner['id'] : 0, 'role' => $role)) !== false) {

			$scopes[] = 'bookings:read';
			$scopes[] = 'bookings:write';

		}

	}

	// The queue's desks open to roles 0 to 2 and to a role-3 user a place's
	// staff list names, who reaches only those places
	// (pg_waiting_user_desk_scope()); the endpoints filter for that.
	if (($role <= 2) || (($role === 3) && function_exists('pg_waiting_ready') && pg_waiting_ready()
		&& (pg_waiting_user_desk_scope(array('id' => isset($owner['id']) ? (int)$owner['id'] : 0, 'role' => $role)) !== false))) {

		$scopes[] = 'queue:read';
		$scopes[] = 'queue:write';

	}

	// Site name, currency, tax rate, order status vocabulary. Read-only and
	// needed by every integration, so every owner may delegate it.
	$scopes[] = 'meta:read';

	// Everybody's own bell and devices are their own to hand over.
	$scopes[] = 'account:read';
	$scopes[] = 'account:write';

	// What the modules allow this owner, asked of them rather than decided
	// here: the right behind an ERP scope is an ERP right, and this file has
	// never heard of it. See includes/api/modules.php.
	require_once(dirname(__FILE__) . '/modules.php');

	foreach (api_module_contributions('owner_scopes', $owner) as $scope) {

		if (!in_array($scope, $scopes, true)) {

			$scopes[] = $scope;

		}

	}

	// Whoever may write a record that has a Recycle Bin may let a connected
	// application delete it for good, as their own screens do. The write
	// permission is still asked for the record itself.
	if (array_intersect(array('products:write', 'pages:write'), $scopes)) {

		$scopes[] = 'records:delete_permanently';

	}

	sort($scopes);

	return $scopes;

}

// Whether the shop's switch leaves a permission in force: always while the shop
// is on. While it is off, the orders stay readable and workable as long as it
// holds some, and the address book behind a subscription as long as it holds
// subscriptions (pg_shop_part_open()). Which writes orders:write still opens
// then is api_route_shop_shut()'s answer.
function api_scope_shop_open($scope) {

	if (defined('ECOMMERCE') && (ECOMMERCE === true)) {

		return true;

	}

	$parts = array('orders:read' => 'orders', 'orders:write' => 'orders', 'customers:addresses' => 'subscriptions');

	return isset($parts[(string)$scope]) && pg_shop_part_open($parts[(string)$scope], false);

}

// Whether an owner opens the Subscriptions screen (view_subscriptions.php), as
// the scopes they may delegate tell it, so the right is not written again.
// orders:write is the store's right. While the shop is off it stays as long as
// the shop holds orders, the screen as long as it holds subscriptions, which is
// what customers:addresses follows.
function api_owner_opens_subscriptions($owner) {

	return (bool)array_intersect(array('orders:write', 'customers:addresses'), api_owner_scopes($owner));

}

// Whether a route is closed because the shop is off although its permission is
// held: the ones under orders:write that sell (POST /orders, the cart quotes).
// $shop_on null reads the site's switch.
function api_route_shop_shut($route, $shop_on = null) {

	if (((string)($route['scope'] ?? '') !== 'orders:write') || !pg_shop_off($shop_on)) {

		return false;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/shop_owed.php');

	return !pg_shop_owed_writes($route['id'] ?? '');

}

// Why nobody holds a permission right now although a key was granted it: the
// module it belongs to is switched off in Site Settings, so api_owner_scopes()
// leaves it out for every owner. '' when the module is on or the permission
// belongs to none. Pure.
function api_scope_module_off($scope, $shop_on, $calendars_on) {

	$group = explode(':', (string)$scope, 2)[0];

	if (!$shop_on && ((string)$scope === 'customers:addresses')) {

		return 'ecommerce';

	}

	if (!$shop_on && in_array($group, array('products', 'inventory', 'orders', 'store', 'offers', 'gift_cards', 'key_codes', 'commissions', 'storefront'), true)) {

		return 'ecommerce';

	}

	return (!$calendars_on && ($group === 'calendars')) ? 'calendars' : '';

}

// The set actually in force for a request: what the application was granted,
// widened by the write-implies-read rule, then narrowed to what its owner may
// still delegate today.
function api_effective_scopes($granted, $owner) {

	$expanded = api_scopes_expand($granted);

	$allowed  = api_owner_scopes($owner);

	return array_values(array_intersect($expanded, $allowed));

}

// What the key an assistant's card makes is granted, one choice per group the
// way the permission screen stores it: the write for the Workspace and the
// Tasks, whose reads the write includes, and the read of every other group
// unless it is left out. No other write, and never webhooks:manage: the
// assistant changes records only through drafts a person applies.
//
// $groups is api_scope_groups(); the caller still narrows the result to what
// the person making the key may delegate (api_owner_scopes()), and every call
// is capped again by api_effective_scopes().
function api_assistant_scopes(array $groups, array $leave_out = array()) {

	$scopes = array();

	foreach ($groups as $group) {

		$read  = isset($group['read']) ? (string)$group['read'] : '';
		$write = isset($group['write']) ? (string)$group['write'] : '';

		if (in_array($write, array('workspace:write', 'tasks:write'), true)) {

			$scopes[] = $write;

		} elseif (($read !== '') && !in_array($read, $leave_out, true)) {

			$scopes[] = $read;

		}

	}

	$scopes = array_values(array_unique($scopes));

	sort($scopes);

	return $scopes;

}

// The reads an assistant's key is made without. Neither assistant needs them:
// the owner's own bell and devices, codes a shopper could redeem, spendable
// gift card codes, who did what from which address, the firewall and file
// integrity state with the audit trail, the panel's accounts with their
// rights, the Privacy centre's inventory and requests, the storefront, which
// is for a shop front and its shoppers, and the memory, which holds a
// person's own and is given by hand. An administrator can still add
// any of them to the key in Application Access.
function api_assistant_scopes_left_out() {

	return array('account:read', 'key_codes:read', 'gift_cards:read', 'site_log:read', 'system:read', 'users:read', 'privacy:read', 'storefront:read', 'memory:read');

}

// The scopes an assistant plugin installed in a chat application (Claude's
// plugin bundle) is meant to hold: the read of every group but those an
// assistant's key is made without, and the writes below. No write whose
// routes move money or make a cost is among them (orders, gift cards and
// store credit, cash, commissions, customers with their subscriptions, the
// release of an SMS campaign): tests/api_plugin_scopes_test.php fails when a
// route marked 'moves_money' sits under one of these scopes. The consent
// screen ticks a record write under one preset alone; under the others the
// person ticks the ones they want. $groups is api_scope_groups(); a group the
// site lacks adds nothing.
function api_plugin_scopes(array $groups) {

	$writes = api_plugin_writes();

	$leave_out = api_assistant_scopes_left_out();

	$scopes = array();

	foreach ($groups as $group) {

		$read  = isset($group['read']) ? (string)$group['read'] : '';
		$write = isset($group['write']) ? (string)$group['write'] : '';

		if (($read !== '') && !in_array($read, $leave_out, true)) {

			$scopes[] = $read;

		}

		if (($write !== '') && in_array($write, $writes, true)) {

			$scopes[] = $write;

		}

	}

	$scopes = array_values(array_unique($scopes));

	sort($scopes);

	return $scopes;

}

// The writes of api_plugin_scopes(): records a person edits through an
// assistant, none of which moves money.
function api_plugin_writes() {

	return array(
		'bookings:write', 'calendars:write', 'campaigns:write', 'comments:write',
		'contact_groups:write', 'erp:write', 'files:write', 'forms:write',
		'inventory:write', 'offers:write', 'pages:write', 'products:write',
		'store:write', 'tasks:write', 'translations:write', 'workspace:write',
		'workspace:mail_send'
	);

}

// What of an assistant key's scopes ($scopes, api_assistant_scopes()) the
// person making it may hand on ($owner_scopes, api_owner_scopes() of that
// person): the scopes both lists hold, in the key's order. An empty list when
// that leaves out writing in the Workspace or the Tasks, which an assistant
// cannot work without, so the card makes no key at all.
function api_assistant_scopes_handed_on(array $scopes, array $owner_scopes) {

	$handed = array_values(array_intersect($scopes, $owner_scopes));

	if (!in_array('workspace:write', $handed, true) || !in_array('tasks:write', $handed, true)) {

		return array();

	}

	return $handed;

}
