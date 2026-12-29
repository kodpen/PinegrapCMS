<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * API: the file of resources/ each route's handler is in.
 *
 * A call loads the file of the route it names and what that file requires,
 * not the other resources'. Whoever is about to call a route's handler asks
 * api_route_load() first. The routes of a module (modules.php) are not listed
 * but where their handler is here: the module loads its own files.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

// By route id: a key that ends in a dot stands for every id that begins with
// it, any other key for that id alone, and the longest one counts.
function api_route_files() {

	return array(
		'affiliates.'                        => 'commissions',
		'audit_log.'                         => 'audit_log',
		'auth.'                              => 'account',
		'batch'                              => 'batch',
		'bookings.'                          => 'bookings',
		'bookings.resources.'                => 'booking_rooms',
		'bookings.services.'                 => 'booking_rooms',
		'calendars.'                         => 'calendars',
		'calendars.event_tickets'            => 'event_tickets',
		'calendars.visitors'                 => 'event_tickets',
		'campaigns.'                         => 'campaigns',
		'campaigns.profiles.'                => 'campaign_profiles',
		'cart_quotes.'                       => 'cart_quotes',
		'changes.'                           => 'changes',
		'comments.'                          => 'comments',
		'commissions.'                       => 'commissions',
		'contact_groups.'                    => 'contact_groups',
		'content_review.'                    => 'content_review',
		'customers.'                         => 'customers',
		'customers.credit'                   => 'customer_credit',
		'customers.credit.'                  => 'customer_credit',
		'customers.hot'                      => 'leads',
		'customers.journey'                  => 'leads',
		'customers.score'                    => 'leads',
		'design.'                            => 'design',
		'design.ad_regions.'                 => 'design_ads',
		'design.ads.'                        => 'design_ads',
		'design.auto_dialogs.'               => 'design_dialogs_regions',
		'design.bundles.'                    => 'design_bundles',
		'design.common_regions.'             => 'design_dialogs_regions',
		'experiments.'                       => 'experiments',
		'fediverse.'                         => 'fediverse',
		'feedback.'                          => 'feedback',
		'files.'                             => 'files',
		'files.drawings.'                    => 'file_drawings',
		'files.drawings.3d_drafts.'          => 'file_drawings_3d',
		'files.drawings.3d_guide'            => 'file_drawings_3d',
		'folders.'                           => 'folders',
		'forms.'                             => 'forms',
		'forms.application_entries'          => 'application_programs',
		'forms.application_programs'         => 'application_programs',
		'forms.record_view'                  => 'form_record_view',
		'forms.submission_replies'           => 'form_reply',
		'forms.submission_reply'             => 'form_reply',
		'gift_cards.'                        => 'gift_cards',
		'guide.'                             => 'guide',
		'inventory.'                         => 'inventory',
		'key_codes.'                         => 'key_codes',
		'launch.'                            => 'launch',
		'marketplaces.'                      => 'marketplace_repricing',
		'menus.'                             => 'menus',
		'meta.'                              => 'meta',
		'notifications.'                     => 'account',
		'offers.'                            => 'offers',
		'offers.create'                      => 'offers_create',
		'offers.duplicate'                   => 'offers_create',
		'orders.'                            => 'orders',
		'orders.answers.'                    => 'order_answers',
		'orders.create'                      => 'orders_create',
		'orders.labels.cancel'               => 'order_label_cancel',
		'orders.packs'                       => 'pick_waves',
		'orders.payment.'                    => 'order_payment_refund',
		'orders.reservations.'               => 'order_reservations',
		'orders.proofs'                      => 'order_proofs',
		'orders.proofs.'                     => 'order_proofs',
		'orders.refund.'                     => 'order_payment_refund',
		'orders.send_again'                  => 'order_follow_moves',
		'pages.'                             => 'pages',
		'pages.content'                      => 'site_content',
		'pick_waves.'                        => 'pick_waves',
		'privacy.'                           => 'privacy',
		'product_attributes.'                => 'product_attributes',
		'product_groups.'                    => 'product_groups',
		'product_groups.variant_sets_update' => 'variant_set_changes',
		'products.'                          => 'products',
		'products.sale_settings'             => 'product_sale_settings',
		'products.sale_settings_update'      => 'product_sale_settings',
		'products.shelf'                     => 'pick_waves',
		'products.image_details'             => 'product_image_details',
		'push.'                              => 'account',
		'queue.'                             => 'queue',
		'reports.'                           => 'reports',
		'reports.ai_visibility'              => 'visitors',
		'reports.api_refusals'               => 'system',
		'reports.lead_sources'               => 'leads',
		'reports.page_clicks'                => 'page_clicks',
		'reports.pages'                      => 'visitors',
		'reports.search'                     => 'visitors',
		'reports.top_content'                => 'visitors',
		'reports.traffic'                    => 'visitors',
		'reports.visitors'                   => 'visitors',
		'returns.'                           => 'returns',
		'returns.exchange_order'             => 'order_follow_moves',
		'withdrawals.'                       => 'withdrawals',
		'security_scan.'                     => 'security_scan',
		'seo.'                               => 'seo',
		'shipments.'                         => 'shipments',
		'short_links.'                       => 'short_links',
		'site_log.'                          => 'site_log',
		'store.'                             => 'store',
		'store.arrival_dates.'               => 'store_lookups',
		'store.countries.'                   => 'store_regions',
		'store.currencies.'                  => 'store_currencies',
		'store.markets'                      => 'store_markets',
		'store.referral_sources.'            => 'store_lookups',
		'store.ship_date_adjustments.'       => 'store_lookups',
		'store.states.'                      => 'store_regions',
		'store.verified_addresses.'          => 'store_lookups',
		'storefront.'                        => 'storefront_account',
		'storefront.cart.'                   => 'storefront_cart',
		'storefront.cart.shipping'           => 'storefront_cart_shipping',
		'storefront.cart.shipping_methods'   => 'storefront_cart_shipping',
		'storefront.checkout.'               => 'storefront_checkout',
		'storefront.checkout.confirm'        => 'storefront_confirm',
		'storefront.checkout.documents'      => 'storefront_checkout_pay',
		'storefront.checkout.payment_intent' => 'storefront_pay_fields',
		'storefront.payment_methods'         => 'storefront_checkout_pay',
		'storefront.customer.'               => 'storefront_customer',
		'storefront.customer.addresses'      => 'storefront_addresses_returns',
		'storefront.customer.addresses.'     => 'storefront_addresses_returns',
		'storefront.customer.me'             => 'storefront_account',
		'storefront.customer.order'          => 'storefront_account',
		'storefront.customer.orders'         => 'storefront_account',
		'storefront.customer.proofs.'        => 'storefront_proofs',
		'storefront.customer.returns.'       => 'storefront_addresses_returns',
		'storefront.customer.update'         => 'storefront_account',
		'subscriptions.'                     => 'subscriptions',
		'supplier_feeds.'                    => 'supplier_feeds',
		'system.'                            => 'system',
		'users.'                             => 'users',
		'volunteer.'                         => 'volunteers',
		'webhooks.'                          => 'webhooks',
		'workspace.agent_requests.page'      => 'agent_request_records',
		'workspace.agent_requests.records.'  => 'agent_request_records'
	);

}

// The file of a route's handler, without .php; '' when none is listed (pure).
function api_route_file($id) {

	$files = api_route_files();

	$key = (string)$id;

	while ($key !== '') {

		if (isset($files[$key])) {

			return $files[$key];

		}

		$dot = strrpos(rtrim($key, '.'), '.');

		$key = ($dot === false) ? '' : substr($key, 0, $dot + 1);

	}

	return '';

}

// Loads what a route's handler needs. A handler that is still missing is
// looked for in every resource file, so a route whose file is not listed
// answers all the same, only with more memory.
function api_route_load($route) {

	// A module's route whose handler is not among the files its module loads
	// for every call names its own file, under includes/.
	if (isset($route['file'])) {

		require_once(PG_FUNCTIONS_DIR . '/includes/' . $route['file']);

	}

	$file = api_route_file(isset($route['id']) ? $route['id'] : '');

	if ($file !== '') {

		require_once(dirname(__FILE__) . '/resources/' . $file . '.php');

	}

	if (!is_callable($route['handler'])) {

		foreach (glob(dirname(__FILE__) . '/resources/*.php') as $path) {

			require_once($path);

		}

	}

}
