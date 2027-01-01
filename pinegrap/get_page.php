<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include ('init.php');

// A short link that sends its visitors on came here to ask whether this one may
// open the page (router.php). When every visitor may, the visit, the host name
// and the language are left to the address they are sent to.
$pg_link_passes = pg_short_link_answer_passes();

// A page asked for on another host name of the site (www or the bare name)
// goes to the same address on the site's own host, when the site says so
// (pg_main_host_redirect_url()). Only page renders reach this file; the panel,
// the API, cron and file downloads keep answering on any host.
if (MAIN_HOST_REDIRECT && !$pg_link_passes && !headers_sent()) {
	$pg_main_host_url = pg_main_host_redirect_url(true, $_SERVER['REQUEST_METHOD'] ?? '', $_SERVER['HTTP_HOST'] ?? '', HOSTNAME_SETTING, REQUEST_URL, URL_SCHEME);

	if ($pg_main_host_url !== '') {
		header('Location: ' . $pg_main_host_url, true, 301);
		exit();
	}
}

// Maintenance mode (includes/fn/maintenance_mode.php): while it holds, a
// visitor gets the maintenance screen with a 503 and Retry-After, before any
// tracking or page lookup. Staff and the listed addresses see the site.
pg_maintenance_gate();

// The page name and the visitor's tracking, affiliate, offer and campaign
// codes are single values. One sent as an array (?utm_source[]=x, ?a[]=x)
// counts as not given: trim() and mb_strpos() refused it with an error page
// on every page of the site.
foreach (array('page', 'a', 'o', 't', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content') as $single_value_parameter)
{
	if (isset($_GET[$single_value_parameter]) && !is_string($_GET[$single_value_parameter]))
	{
		unset($_GET[$single_value_parameter]);
	}
}

// ── Bot detection ────────────────────────────────────────────────────────────
// Moved into waf.php, which init.php has already run by this point. It defines
// IS_BOT, so init_tracking() below still skips crawlers exactly as before.
//
// The filter that used to live here matched the bare substring "bot", which
// had it blocking Twitterbot, LinkedInBot, Applebot and AdsBot-Google — and
// real customers on CUBOT phones, whose Android user agent contains those
// three letters. It also checked the allow list before anything else, so
// appending "googlebot" to a scanner's user agent bypassed the block
// completely, while sqlmap and Nikto (which contain none of the keywords)
// were classified as ordinary human visitors.

// The panel's own preview of the page (File Manager preview pane, Quick
// look) is no visit: no visitor record, no page view.
$pg_panel_preview = pg_request_is_panel_preview($_GET, isset($_SESSION['sessionusername']));

// A page a pop-up frames is no visit either: the pop-up's own counts say how
// often it was seen (pg_request_is_popup_frame()).
$pg_popup_frame = pg_request_is_popup_frame($_GET, $_SERVER);

// An ad's click id on the landing address (fbclid, gclid, ttclid) waits in
// the session only, used at the payment step if the visitor consents. An
// address with a query is never served from the page cache, so this runs.
if (!$pg_panel_preview)
{
	pg_ad_click_ids_capture($_GET);
}

// if visitor tracking is on, initialize tracking
if (defined('VISITOR_TRACKING') && VISITOR_TRACKING && !$pg_panel_preview && !$pg_popup_frame)
{
	// A visitor a short link sends on is seen at the page itself.
	if (!$pg_link_passes && !(pg_short_link_answer_waits() && pg_session_signed_in()))
	{
		init_tracking();
	}
}

// If user is logged into software, then initialize user and view page mode.
if (isset($_SESSION['sessionusername']) == true)
{
	$user = validate_user();
	// If view page mode is not set, then set it.
	if (isset($_SESSION['software']['view_page_mode']) == false)
	{
		// If there is a cookie value, then use that.
		if (!empty($_COOKIE['software']['view_page_mode']))
		{
			$_SESSION['software']['view_page_mode'] = $_COOKIE['software']['view_page_mode'];
			// Otherwise, set default value to preview.
			
		}
		else
		{
			$_SESSION['software']['view_page_mode'] = 'preview';
			setcookie('software[view_page_mode]', 'preview', time() + 315360000, '/');
		}
	}
}
// If a page name was passed, then prepare page name.
if (isset($_GET['page']) && $_GET['page'])
{
	$page_name = $_GET['page'];
	// If there is a forward slash in the page name then check to see if this is special type of
	// page that supports pretty URLs with slashes.
	if (mb_strpos($page_name, '/') !== false)
	{
		// extract everything from the page name before the first forward slash
		$page_name_before_slash = mb_substr($page_name, 0, mb_strpos($page_name, '/'));
		// check to see if there is a page with the page name
		$query = "SELECT page_id, page_type, layout_type FROM page WHERE page_name = ?";
		$result = db_q($query, array((string) $page_name_before_slash)) or output_error(lang('Query failed.'));
		$row = mysqli_fetch_assoc($result);
		// $row is null when no page matches the segment before the slash.
		$page_id     = isset($row['page_id']) ? $row['page_id'] : '';
		$page_type   = isset($row['page_type']) ? $row['page_type'] : '';
		$layout_type = isset($row['layout_type']) ? $row['layout_type'] : '';
		// System-layout pages (Visual Pinegrap Editor) are page-type-agnostic:
		// they may host any combination of widgets (catalog_item_view,
		// catalog_listing, form_list_view, etc.) on the same page. The trailing
		// path segment is parsed here unconditionally so embedded system widgets
		// can read their own context (product slug, drill-down group, etc.)
		// without the page being forced into a legacy page_type.
		//
		// 'system' is also the default layout of a classic page, so a
		// classic form list view is left to its own case below: it reads
		// the record's address name from the segment (/blog/<name>), and
		// cutting the segment off here made every such address miss.
		if ($layout_type == 'system' && $page_type !== 'form list view') {
			// A record of a form with pretty URLs on, named after the page
			// that shows it (/blog-post/<name>) or, the classic shape, after
			// a list of it (/blog/<name>, sent on to the record's address).
			if (function_exists('pg_sw_route_record_address')) {
				$pg_record_address = pg_sw_route_record_address($page_id, pg_sw_request_segment($page_name));
				if ($pg_record_address !== '') {
					pg_record_address_redirect($pg_record_address);
				}
			}
			$page_name = $page_name_before_slash;
		}
		switch ($page_type)
		{
			// If this is catalog or catalog detail page, then just set page name.

		case 'catalog':
		case 'catalog detail':
			$page_name = $page_name_before_slash;
		break;
			// If the name in the URL is a form list view page, then this is actually
			// a request for a form item view (e.g. /blog/happy-holidays), so update page
			// name and get reference code for the address name that was passed.
			
		case 'form list view':
			// Get the requested address name.
			$address_name = trim(mb_substr($page_name, mb_strpos($page_name, '/') + 1));
			// If the address name is not blank, then direct visitor to form item view.
			// We do this check so if someone requests /blog/ with just a slash on the end,
			// the form list view will load.
			if ($address_name != '')
			{
				// Get info about form list view.
				$form_list_view = db_item("SELECT
                            form_list_view_pages.custom_form_page_id,
                            form_item_view_page.page_name AS form_item_view_page_name,
                            form_item_view_page.page_folder AS form_item_view_page_folder,
                            form_list_view_pages.form_item_view_page_id
                        FROM form_list_view_pages
                        LEFT JOIN page AS form_item_view_page ON form_list_view_pages.form_item_view_page_id = form_item_view_page.page_id
                        WHERE
                            (form_list_view_pages.page_id = '$page_id')
                            AND (form_list_view_pages.collection = 'a')");
				// If pretty URLs are enabled for the custom form,
				// then prepare to show requested submitted form on form item view.
				if (check_if_pretty_urls_are_enabled($form_list_view['custom_form_page_id']) == true)
				{
					// Store the requested page name and address name in a constant,
					// so that we can later use this URL to share with social networking services.
					define('PRETTY_URL_PATH', $page_name);
					$page_name = $form_list_view['form_item_view_page_name'];
					// Try to find a submitted form for the address name and
					// set the reference code value in the query string because
					// that is the parameter that we later look for to display the form item view.
					$_GET['r'] = db_value("SELECT reference_code
                            FROM forms
                            WHERE
                                (page_id = '" . $form_list_view['custom_form_page_id'] . "')
                                AND (address_name = '" . e($address_name) . "')");
					// A name the record had before (form_old_address) is sent
					// on to the address of today, when the visitor may open
					// the page that shows it: never drawn at the old name.
					if (((string) $_GET['r'] === '') && function_exists('pg_record_old_address_record')) {
						$pg_old_record = pg_record_old_address_record($form_list_view['custom_form_page_id'], $address_name);
						if ($pg_old_record && ((string) $page_name !== '') && pg_page_view_access($form_list_view['form_item_view_page_id'], $form_list_view['form_item_view_page_folder'], true)) {
							// A record without a name today is opened by its
							// code, on the page that shows it.
							$pg_old_record_page = ((string) $pg_old_record['address_name'] !== '') ? $page_name_before_slash : $page_name;
							pg_record_address_redirect(pg_sw_record_url($pg_old_record_page, $pg_old_record['reference_code'], $pg_old_record['address_name'], true, defined('LANGUAGE_PATH') ? LANGUAGE_PATH : null));
						}
					}
				}
				// Otherwise the address name is blank, so remove the trailing slash on the end
				// of the form list view page name so that the form list view will load.
				
			}
			else
			{
				$page_name = mb_substr($page_name, 0, mb_strpos($page_name, '/'));
			}
		break;
		}
	}
}
// The offer and affiliate codes hold one value: o[]=… sent as a list would
// stop the page on trim() (a TypeError on PHP 8), so a list counts as not given.
pg_request_single_values(array('o', 'a'));

// if ecommerce is on and a special offer code was supplied in the query string, add special offer code to session
if ((ECOMMERCE == true) && (isset($_GET['o']) && $_GET['o']))
{
	$_SESSION['ecommerce']['special_offer_code'] = trim($_GET['o']);
}
// if ecommerce is enabled
// and affiliate program is enabled
// and there is an affiliate code in the query string
// and there is not already an offer code in the query string
// and there is not already an offer code in the session
// and if affiliate code is also a special offer code (e.g. affiliate group offer) whose offer runs today
// (a disabled or out-of-date group offer would only make the cart refuse a code the visitor never typed)
// then add affiliate code as a special offer code
if ((ECOMMERCE == true) && (AFFILIATE_PROGRAM == true) && ((isset($_GET['a']) == true) && ($_GET['a'] != '')) && ((isset($_GET['o']) == false) || ($_GET['o'] == '')) && ((isset($_SESSION['ecommerce']['special_offer_code']) == false) || ($_SESSION['ecommerce']['special_offer_code'] == '')) && (pg_special_offer_code_running($_GET['a']) == true))
{
	$_SESSION['ecommerce']['special_offer_code'] = trim($_GET['a']);
}

// An affiliate's or a customer's referral link: the code kept for the visit
// when visitor tracking is off, and a referral's friend offer in the cart
// (includes/fn/widget_helpers.php, includes/fn/referral.php).
if ((ECOMMERCE == true) && isset($_GET['a']) && ($_GET['a'] != ''))
{
	pg_aff_link_arrival($_GET['a']);
	pg_referral_arrival($_GET['a']);
}

// if there is a page name, then get page that was requested
if (isset($page_name) && $page_name)
{
	$query = "SELECT
            page.page_id,
            page.page_name AS page_stored_name,
            page.page_folder,
            page.page_type,
            page.page_title,
            page.page_meta_description,
            folder.folder_archived
        FROM page
        LEFT JOIN folder ON page.page_folder = folder.folder_id
        WHERE page.page_name = ?";
	$result = db_q($query, array((string) $page_name)) or output_error(lang('Query failed.'));
	// if page does not exist then output error
	if (mysqli_num_rows($result) == 0)
	{
		output_error('<a href="javascript:history.go(-1)">' . lang('Page cannot be found.') . '</a>', 404);
	}
	$row = mysqli_fetch_assoc($result);
	$page_id = $row['page_id'];
	// The name as stored, which a case variant of the address was matched to
	// by the collation: the page cache keeps the page under it.
	$pg_page_stored_name = (string) $row['page_stored_name'];
	$folder_id = $row['page_folder'];
	$page_type = $row['page_type'];
	$page_title = $row['page_title'];
	$page_meta_description = $row['page_meta_description'];
	$folder_archived = $row['folder_archived'];
	// else there is not a page name, so get random home page
}
else
{
	// A page in the recycle bin never answers the site root. Sending a page to
	// the bin clears its home flag (pg_recycle_drop_home()); this keeps a row
	// that reached the bin some other way from being served, possibly drawn
	// with a design that no longer exists.
	$sql_not_binned = function_exists('pg_designer_not_binned_sql') ? pg_designer_not_binned_sql('page.page_folder') : '';
	$query = "SELECT
            page.page_id,
            page.page_name,
            page.page_folder,
            page.page_type,
            page.page_title,
            page.page_meta_description,
            folder.folder_archived
        FROM page
        LEFT JOIN folder ON page.page_folder = folder.folder_id
        WHERE page.page_home = 'yes'" . $sql_not_binned . "
        ORDER BY RAND()
        LIMIT 1";
	$result = mysqli_query(db::$con, $query) or output_error('Query failed');
	// if home page does not exist then output error
	if (mysqli_num_rows($result) == 0)
	{
		output_error('<a href="javascript:history.go(-1)">' . lang('The home page cannot be found.') . '</a>', 404);
	}
	$row = mysqli_fetch_assoc($result);
	$page_id = $row['page_id'];
	$page_name = $row['page_name'];
	$pg_page_stored_name = (string) $page_name;
	$folder_id = $row['page_folder'];
	$page_type = $row['page_type'];
	$page_title = $row['page_title'];
	$page_meta_description = $row['page_meta_description'];
	$folder_archived = $row['folder_archived'];
}
// Register which page this request resolved to, now that both branches above
// have answered it. The performance monitor reads this at shutdown behind its
// own pg_measurable_render() flag, so registering here changes nothing for it
// - but a system widget rendering further down needs the answer DURING the
// render. A custom form that owns its own fields is the case: it collects
// submissions for the page it sits on, and only this function can tell it
// which page that is. First registration wins, so the later call is a no-op.
pg_rendered_page($page_id);
// The page an AI fetcher's request drew, for its counter (waf.php).
if (function_exists('waf_ai_fetch_page')) {
	waf_ai_fetch_page($page_id);
}
// Determine if user has edit access to page.
// We will use this in several places below.
if (pg_page_edit_access($page_id, $folder_id) == true)
{
	$edit_access = true;
}
else
{
	$edit_access = false;
}
// A page in the Recycle Bin, or in a folder carried into it, is gone for
// anybody who cannot edit it, like an archived page. A binned folder keeps
// its own archived flag and access type for its restore, so the bin is asked.
// pg_page_put_away() is also what a script that is given the page's number asks.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_answer.php');
if (pg_page_put_away($folder_id, $folder_archived))
{
	// A visitor without a session has no username; log_activity() then takes
	// the signed-in user's name itself or leaves it empty.
	log_activity(pg_log_lang(array('string'=>'access denied to archived page ({var:1})','vars'=>$page_name)), isset($_SESSION['sessionusername']) ? (string) $_SESSION['sessionusername'] : '');
	output_error(lang('The page that you requested is no longer available because it has been archived.'), 410);
}
// Automatic language redirect (includes/fn/language_redirect.php): the first
// page of a visit, in the source language, is sent on to the visitor's
// language; a move between languages is remembered. Before the page types
// below, which may answer with a redirect of their own.
if (function_exists('pg_lang_redirect_page') && !$pg_link_passes)
{
	pg_lang_redirect_page($page_id, !(isset($_GET['page']) && $_GET['page']));
}
// A record this page no longer shows, but another live page does, is sent on
// to there (includes/fn/record_moved_address.php).
if (isset($_GET['r']) && !$pg_panel_preview)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_moved_address.php');
	pg_record_moved_redirect($page_id);
}
// A page that sends its visitor to sign in notes its address, so that the
// sign-in or sign-up comes back to it.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_button.php');
// do different things depending on page type
switch ($page_type)
{
case 'login':
	// If the user is already logged in and the user does not have edit access to this page,
	// then send user to the login home.  We don't want to send users with edit access to the login home,
	// because we want to allow them to view this page in order to be able to edit it.
	if ((pg_session_signed_in() == true) && ($edit_access == false))
	{
		send_user_to_login_home();
	}
break;
case 'logout':
	// if user did not come from the control panel, and if they are currently logged in, then send the user to the logout script
	if (((isset($_GET['from']) == false) || (($_GET['from'] ?? '') != 'control_panel')) && (($_GET['logged_out'] ?? '') != true))
	{
		// The token lets logout.php sign the user out at once instead of asking for confirmation first.
		header('Location: ' . URL_SCHEME . HOSTNAME . pg_tr_script_url(PATH . SOFTWARE_DIRECTORY . '/logout.php?send_to=' . urlencode(pg_url_without_send_to(REQUEST_URL)) . '&token=' . urlencode($_SESSION['software']['token'] ?? '')));
		exit();
	}
break;
case 'registration entrance':
	// If the user is already logged in and the user does not have edit access to this page,
	// then send user to the login home.  We don't want to send users with edit access to the login home,
	// because we want to allow them to view this page in order to be able to edit it.
	if ((pg_session_signed_in() == true) && ($edit_access == false))
	{
		send_user_to_login_home();
	}
break;
case 'membership entrance':
	// If the user is already logged in and the user does not have edit access to this page,
	// then send user to the login home.  We don't want to send users with edit access to the login home,
	// because we want to allow them to view this page in order to be able to edit it.
	// An account without a membership stays: it types its member number here.
	if ((pg_session_signed_in() == true) && ($edit_access == false))
	{
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/membership_link.php');

		if (pg_membership_entrance_forwards(pg_membership_link_visitor(), USER_MEMBER == true))
		{
			send_user_to_login_home();
		}
	}
break;
case 'my account':
	// if user is not logged in, send user to registration entrance screen to login or register
	if (pg_session_signed_in() == false)
	{
		pg_sign_in_refused_page($folder_id);
		header('Location: ' . URL_SCHEME . HOSTNAME . pg_tr_script_url(pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/registration_entrance.php', pg_visitor_return_url())));
		exit();
	}
break;
case 'my account profile':
	// if user is not logged in, send user to registration entrance screen to login or register
	if (pg_session_signed_in() == false)
	{
		pg_sign_in_refused_page($folder_id);
		header('Location: ' . URL_SCHEME . HOSTNAME . pg_tr_script_url(pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/registration_entrance.php', pg_visitor_return_url())));
		exit();
	}
break;
case 'view order':
	// if user is not logged in, send user to registration entrance screen to login or register
	if (pg_session_signed_in() == false)
	{
		pg_sign_in_refused_page($folder_id);
		header('Location: ' . URL_SCHEME . HOSTNAME . pg_tr_script_url(pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/registration_entrance.php', pg_visitor_return_url())));
		exit();
	}
break;
case 'affiliate sign up form':
	// if user is not logged in, send user to registration entrance screen to login or register
	if (pg_session_signed_in() == false)
	{
		pg_sign_in_refused_page($folder_id);
		header('Location: ' . URL_SCHEME . HOSTNAME . pg_tr_script_url(pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/registration_entrance.php', pg_visitor_return_url())));
		exit();
	}
break;
case 'custom form':
	// get page type properties
	$properties = get_page_type_properties($page_id, $page_type);
	// If the user is not logged in,
	// and auto-registration is disabled for the custom form,
	// and the custom form grants trial membership access or private access,
	// then send user to registration entrance screen.
	if ((!USER_LOGGED_IN) && ($properties['auto_registration'] == 0) && ((($properties['membership'] == 1) && ($properties['membership_days'] > 0)) || ($properties['private'] && $properties['private_folder_id'])))
	{
		pg_sign_in_refused_page($folder_id);
		header('Location: ' . URL_SCHEME . HOSTNAME . pg_tr_script_url(pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/registration_entrance.php', pg_visitor_return_url())));
		exit();
	}
break;
case 'form item view':
	// if the user has chosen to edit the submitted form,
	// and the user is not logged in
	// then determine if submitted form can be edited by a registered user, in order to see if we need to send user to registration entrance screen
	if (((isset($_GET['edit_submitted_form'])) && ($_GET['edit_submitted_form'] == 'true')) && ((isset($_SESSION['sessionusername']) == false) || (pg_session_signed_in() == false)))
	{
		$properties = get_page_type_properties($page_id, $page_type);
		// if submitted form can be edited by a registered user, then send user to registration entrance screen
		if ($properties['submitted_form_editable_by_registered_user'] == 1)
		{
			pg_sign_in_refused_page($folder_id);
			header('Location: ' . URL_SCHEME . HOSTNAME . pg_tr_script_url(pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/registration_entrance.php', pg_visitor_return_url())));
			exit();
		}
	}
break;
}
// A draft asks for a sign-in whatever the type of the folder it sits in.
$pg_page_is_draft = pg_page_is_draft($folder_id);
$access_control_type = $pg_page_is_draft ? 'private' : get_access_control_type($folder_id);
// do different things depending on access control type of page. On a page
// in another language (/en/...) every script it sends the visitor to carries
// that language (pg_tr_script_url()), and a designed sign-in page is that
// language's (pg_sw_sign_in_url()), so the visitor does not land on the
// source language's screens (#9052).
switch ($access_control_type)
{
case 'private':
	// if user is not logged in then send user to login screen (the site's
	// designed sign-in page when it has one, see pg_sw_sign_in_url())
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_sale.php');
	if (USER_LOGGED_IN == false)
	{
		pg_sign_in_refused_page($folder_id);
		// The sign-in page says why, and names the products on sale that open the page.
		pg_order_access_sign_in_notice($folder_id);
		header('Location: ' . URL_SCHEME . HOSTNAME . pg_sw_sign_in_url(pg_visitor_return_url(), pg_tr_script_url(pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/index.php', pg_visitor_return_url())), 'login', pg_sw_page_is_visual($page_id), $page_id));
		exit();
		// else user is logged in
	}
	else
	{
		$access_check = check_private_access($folder_id);
		// Who views a draft follows the folder it is published to.
		if ($pg_page_is_draft)
		{
			$access_check['access'] = pg_page_view_access($page_id, $folder_id);
			$access_check['expired'] = $access_check['expired'] && !$access_check['access'];
		}
		// If the user's private access to this folder has expired, then log activity and output error.
		if ($access_check['expired'] == true)
		{
			log_activity(pg_log_lang(array('string'=>'access denied to private page ({var:1}) because user\'s access had expired','vars'=>$page_name)), $_SESSION['sessionusername']);
			pg_sign_in_refused_page($folder_id);
			output_error(pg_order_access_ended_way(pg_order_access_ended_message($folder_id, USER_ID), $folder_id), 403);
			// Otherwise if the user just doesn't have private access to this folder, then log activity and output error.
			
		}
		else if ($access_check['access'] == false)
		{
			log_activity(pg_log_lang(array('string'=>'access denied to private page ({var:1})','vars'=>$page_name)), $_SESSION['sessionusername']);
			pg_sign_in_refused_page($folder_id);
			output_error(pg_order_access_refused_html(pg_order_access_sales($folder_id)), 403);
		}
	}
	break;
case 'guest':
	// if user is not logged in or has an invalid login, then forward user to Registration Entrance screen
	// and, if the user is not browsing the site as a Guest
	if ((pg_session_signed_in() == false) && (empty($_SESSION['software']['guest']) || ($_SESSION['software']['guest'] !== true)))
	{
		pg_sign_in_refused_page($folder_id);
		header('Location: ' . URL_SCHEME . HOSTNAME . pg_tr_script_url(pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/registration_entrance.php?allow_guest=true', pg_visitor_return_url())));
		exit();
	}
	break;
case 'registration':
	// if user is not logged in or has an invalid login, then forward user to Registration Entrance page
	// (the site's designed sign-in page, which links to sign-up, when it has one);
	// a form's confirmation page opens for the visitor who just submitted it
	if ((pg_session_signed_in() == false) && !pg_cf_registration_gate_lets_submitter($page_id))
	{
		pg_sign_in_refused_page($folder_id);
		header('Location: ' . URL_SCHEME . HOSTNAME . pg_sw_sign_in_url(pg_visitor_return_url(), pg_tr_script_url(pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/registration_entrance.php', pg_visitor_return_url())), 'registration entrance', pg_sw_page_is_visual($page_id), $page_id));
		exit();
	}
	break;
case 'membership':
	// if user is not logged in or has an invalid login, then forward user to Membership Entrance page
	// (the site's designed sign-in page when it has one, see pg_sw_sign_in_url())
	if (pg_session_signed_in() == false)
	{
		pg_sign_in_refused_page($folder_id);
		header('Location: ' . URL_SCHEME . HOSTNAME . pg_sw_sign_in_url(pg_visitor_return_url(), pg_tr_script_url(pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/membership_entrance.php', pg_visitor_return_url())), 'membership entrance', pg_sw_page_is_visual($page_id), $page_id));
		exit();
	}
	// if user does not have edit rights to this folder, then we need to validate membership
	if ($edit_access == false)
	{
		// The signed-in account's own membership, as it was loaded by its
		// user id (initialize_user()), the way get_file.php reads it. An
		// account without a contact has no member id.
		$membership_refusal = pg_membership_refusal(
			defined('USER_MEMBER_ID') ? USER_MEMBER_ID : '',
			defined('USER_EXPIRATION_DATE') ? USER_EXPIRATION_DATE : '',
			date('Y-m-d'));
		if ($membership_refusal === 'member_id')
		{
			output_error(pg_membership_page_no_member_message(pg_url_with_send_to(pg_membership_entrance_url(), pg_visitor_return_url())), 403);
		}
		if (($membership_refusal === 'expired') && pg_membership_page_view($_GET))
		{
			require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');
			output_error(pg_membership_page_ended_message(USER_EXPIRATION_DATE, pg_membership_account_page_url(), ...pg_order_access_last_order(USER_ID, 'products.membership_renewal > 0')), 403);
		}
		if ($membership_refusal === 'expired')
		{
			output_error(lang('Access denied. The page that you requested requires membership. Your membership could not be verified.  You can view your membership status in your account area. Please contact us for more information.'), 403);
		}
	}
	break;
}
// A lesson of a course that is not open yet for this member sends them to the
// course's classroom page with a notice (includes/fn/courses.php).
if (function_exists('pg_course_gate')) {
	pg_course_gate($page_id, $folder_id, $access_control_type);
}
// The visitor may open the page: a short link that led here counts the visit,
// and one that sends visitors on does so now (router.php). Whether a product
// or a record is there is known only once the page is drawn, never from its
// feed or its PDF.
if (pg_short_link_answer_item() && pg_short_link_answer_waits())
{
	unset($_GET['pdf'], $_GET['rss'], $_GET['icalendar']);
}
// Shown at the address of a link that closes, the page is kept by no shared
// cache, which would go on answering that address.
if (defined('PG_SHORT_LINK_CLOSES') && function_exists('pg_page_cache_personal'))
{
	pg_page_cache_personal('short_link');
}
if (!pg_short_link_answer_item() || isset($_GET['pdf']) || isset($_GET['rss']) || isset($_GET['icalendar']))
{
	pg_short_link_answer_open();
}
// Only the normal render branch below decides whether to draw the toolbar; the
// PDF, RSS and iCalendar branches never touch it and all four fall through to
// the same tail. Declared here so that tail can read it on every path.
$toolbar = false;
// True only on the branch that produces the HTML page a visitor sees. The
// other three produce a PDF, a feed and a calendar file from the same URL, and
// timing those is not timing the page: a reader polling ?rss=true every five
// minutes would otherwise supply most of the measurements the speed score is
// computed from.
$rendered_html_page = false;
// if a PDF is being requested, then output PDF instead of the page
if (isset($_GET['pdf']) && $_GET['pdf'] == 'true')
{
	// if server is running Windows, then check if wkhtmltopdf exists in a certain way and get path
	if (mb_strtoupper(mb_substr(PHP_OS, 0, 3)) == 'WIN')
	{
		$path = '"C:\program files\wkhtmltopdf\wkhtmltopdf.exe"';
		// if wkhtmltopdf does not exist, then output error
		if (!function_exists('proc_open') || !file_exists(str_replace('"', '', $path)))
		{
			output_error(lang('The page cannot be viewed as a PDF, because the PDF feature is not enabled for this website.'));
		}
		// else the server is running Unix, so check if wkhtmltopdf exists in a different way and get path
	}
	else
	{
		// try to find wkhtmltopdf at /usr/bin/
		$path = '/usr/bin/wkhtmltopdf';
		// check to see if wkhtmltopdf exists there
		$data = (function_exists('shell_exec') && function_exists('proc_open')) ? shell_exec($path . ' --version') : '';
		// if wkhtmltopdf was not found there, then check /usr/local/bin/
		if ($data == '')
		{
			$path = '/usr/local/bin/wkhtmltopdf';
			$data = (function_exists('shell_exec') && function_exists('proc_open')) ? shell_exec($path . ' --version') : '';
			// if it was not found there either, then output error
			if ($data == '')
			{
				output_error(lang('The page cannot be viewed as a PDF, because the PDF feature is not enabled for this website.'));
			}
		}
	}
	require_once (dirname(__FILE__) . '/get_page_content.php');
	// get content for page
	$content = get_page_content($page_id, $system_content = '', $extra_system_content = '', $mode = 'preview', $email = false);
	// The PDF maker reads the page from its standard input, so links get whole addresses and the head a base tag.
	// http:// and not URL_SCHEME: with https:// the PDF maker did not load the page's stylesheets.
	$content = pg_page_links_whole($content, 'http://' . HOSTNAME, PATH);
	// A picture of Files its reader may open is read from the disk; the PDF maker has no session to ask for it with.
	require_once (PG_FUNCTIONS_DIR . '/includes/fn/page_pdf_pictures.php');
	$content = pg_page_pdf_pictures($content, PATH, FILE_DIRECTORY_PATH);
	$descriptor = array(
		0 => array(
			'pipe',
			'r'
		) ,
		1 => array(
			'pipe',
			'w'
		) ,
		2 => array(
			'pipe',
			'w'
		)
	);
	$process = proc_open($path . ' - -', $descriptor, $pipes, NULL, NULL);
	fwrite($pipes[0], $content);
	fclose($pipes[0]);
	$content = stream_get_contents($pipes[1]);
	fclose($pipes[1]);
	stream_set_blocking($pipes[2], 0);
	$error = stream_get_contents($pipes[2]);
	fclose($pipes[2]);
	function_exists('proc_terminate') && proc_terminate($process);
	// remove white space from the beginning and the end in order to do checks on the error
	$error = trim($error);
	// if there is an error, then output error
	// the error can contain the contents of the confirmation output for some reason,
	// so we have to check to make sure that the error is actually an error
	if (mb_substr($error, -4) != 'Done')
	{
		output_error(h(lang('The PDF could not be generated because of the following error: ') . $error));
	}
	header('Content-Type: application/pdf');
	header('Content-disposition: filename="' . preg_replace('/["\\\\\r\n]/', '', $page_name) . '.pdf"');
	// else if rss is being requested, first verify that RSS needs to be outputted, and then output RSS if all conditions are met
	
}
// While the page cache is on, a public feed kept a moment ago is sent as it
// is (includes/fn/page_cache.php).
else if (isset($_GET['rss']) && ($_GET['rss'] == 'true') && ($pg_feed_kept = pg_page_cache_feed_read($access_control_type)))
{
	header('Content-type: application/rss+xml; charset=UTF-8');
	$content = $pg_feed_kept['body'];
	$pg_feed_newest = $pg_feed_kept['newest'];
}
else if (isset($_GET['rss']) && $_GET['rss'] == 'true')
{
	$pg_feed_built = true;
	// init variables for XML
	$output_google_declaration = '';
	$output_channel_title = '';
	$output_channel_link = '';
	$output_channel_description = '';
	$output_rss_items = '';
	// The feed's own address when its channel link is another page's.
	$output_channel_self = '';
	// if this page is a catalog or catalog detail page,
	// and there is an address name in the path,
	// then prepare the channel link with the page name and address name
	if ((($page_type == 'catalog') || ($page_type == 'catalog detail')) && (mb_strpos($_GET['page'], '/') !== false))
	{
		// get address name from the current path
		$address_name = mb_substr(mb_substr($_GET['page'], mb_strpos($_GET['page'], '/')) , 1);
		// prepare the channel link
		$output_channel_link = URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . h(encode_url_path($page_name)) . '/' . h(encode_url_path($address_name));
		// else prepare the channel link with just the page name
		
	}
	else
	{
		$output_channel_link = URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . h(encode_url_path($page_name));
	}
	// if this is a form list view, calendar view, catalog, catalog detail, or order form, and if it is public then continue
	// (an order form has no feed while the shop is switched off)
	if ((($page_type == 'form list view') || ($page_type == 'calendar view') || ($page_type == 'catalog') || ($page_type == 'catalog detail') || ($page_type == 'order form')) && ($access_control_type == 'public') && !pg_shop_off_page_feed($page_type))
	{
		// if this is a catalog, catalog detail, or order form, then do things that are required by those page types
		if (($page_type == 'catalog') || ($page_type == 'catalog detail') || ($page_type == 'order form'))
		{
			// output namespace for google in order to support custom RSS fields for products
			$output_google_declaration = ' xmlns:g="http://base.google.com/ns/1.0"';
			// define function that is used to get all products in a product group through multiple levels
			// the multi-level value is used to determine if we should just look in the current product group or go through the whole tree of product groups to look for products
			// the path will be used for the product type field in a Google data feed
			function get_products_in_product_group($parent_product_group_id, $multilevel, $product_groups = array() , $products_product_groups_xrefs = array() , $path = '')
			{
				// if the product groups array is empty, then this is the first time this function has run, so get data for arrays
				if (count($product_groups) == 0)
				{
					// if multilevel is enabled, then get all product groups so we can determine which product groups are in the parent product group
					if ($multilevel == true)
					{
						$query = "SELECT

                                id,

                                parent_id

                            FROM product_groups

                            WHERE enabled = '1'";
						$result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
						$product_groups = array();
						// add each product group to an array
						while ($row = mysqli_fetch_assoc($result))
						{
							$product_groups[] = $row;
						}
					}
					// get all relationships between products and product groups so we can determine which products are in which product groups
					// order by the name.
					// we are not ordering by sort order because we are getting all products, not just products in a certain product group,
					// so sort order would not really work very well
					$query = "SELECT
                            products_groups_xref.product as product_id,
                            products_groups_xref.product_group as product_group_id
                        FROM products_groups_xref
                        LEFT JOIN products ON products_groups_xref.product = products.id
                        LEFT JOIN product_groups ON products_groups_xref.product_group = product_groups.id
                        WHERE
                            (products.enabled = '1')
                            AND (product_groups.enabled = '1')
                        ORDER BY products.name";
					$result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
					$products_product_groups_xrefs = array();
					// add each relationship to an array
					while ($row = mysqli_fetch_assoc($result))
					{
						$products_product_groups_xrefs[] = $row;
					}
				}
				// if the path is not blank, then add separator
				if ($path != '')
				{
					$path .= ' > ';
				}
				// get product group name and short description in order to prepare path
				$query = "SELECT
                        name,
                        short_description
                    FROM product_groups
                    WHERE id = ?";
				$result = db_q($query, array((string) $parent_product_group_id)) or output_error(lang('Query failed.'));
				$row = mysqli_fetch_assoc($result);
				$name = $row['name'];
				$short_description = $row['short_description'];
				// if there is a short description then add it to the path
				if ($short_description != '')
				{
					$path .= trim($short_description);
					// else there is not a short description so add name to path
				}
				else
				{
					$path .= trim($name);
				}
				$products = array();
				// if multilevel is enabled, then loop through product groups array in order to get all product groups that are in parent product group
				if ($multilevel == true)
				{
					foreach ($product_groups as $product_group)
					{
						// if the parent product group id for this product group is equal to the parent product group id, then this is a child product group,
						// so use recursion to get products for child product group
						if ($product_group['parent_id'] == $parent_product_group_id)
						{
							$products = array_merge($products, get_products_in_product_group($product_group['id'], $multilevel, $product_groups, $products_product_groups_xrefs, $path));
						}
					}
				}
				// loop through products_product_groups_xrefs array in order to get all products that are in the parent product group
				foreach ($products_product_groups_xrefs as $products_product_groups_xref)
				{
					// if this product is in the parent product group, then add it to the array
					if ($products_product_groups_xref['product_group_id'] == $parent_product_group_id)
					{
						$products[] = array(
							'id' => $products_product_groups_xref['product_id'],
							'product_group_id' => $parent_product_group_id,
							'path' => $path
						);
					}
				}
				// initialize array that will be used for detecting if a product has already been added, so we can remove duplicates
				$added_products = array();
				// loop through all products in order to remove duplicates
				foreach ($products as $key => $product)
				{
					// if this product already exists, then remove this item from the array
					if (in_array($product['id'], $added_products) == true)
					{
						unset($products[$key]);
						// else this product does not already exist, so remember that it exists now
						
					}
					else
					{
						$added_products[] = $product['id'];
					}
				}
				return $products;
			}
		}
		// prepare the XML based on the page type
		switch ($page_type)
		{
		case 'form list view':
			// the channel's title and description: the browser title, else the
			// page name; the browser description, else the title
			$_pg_feed_names = pg_feed_channel_names($page_title, $page_meta_description, $page_name);
			$output_channel_title = $_pg_feed_names['title'];
			$output_channel_description = $_pg_feed_names['description'];
			// get info for this form list view
			// do left join for form item view page in order to make sure it still exists
			$query = "SELECT
                        form_list_view_pages.custom_form_page_id,
                        form_list_view_pages.layout,
                        form_list_view_pages.viewer_filter,
                        form_list_view_pages.viewer_filter_submitter,
                        form_list_view_pages.viewer_filter_watcher,
                        form_list_view_pages.viewer_filter_editor,
                        form_item_view_page.page_id AS form_item_view_page_id,
                        form_item_view_page.page_name AS form_item_view_page_name,
                        form_item_view_page.comments AS form_item_view_page_comments
                    FROM form_list_view_pages
                    LEFT JOIN page AS form_item_view_page ON form_list_view_pages.form_item_view_page_id = form_item_view_page.page_id
                    WHERE
                        (form_list_view_pages.page_id = ?)
                        AND (form_list_view_pages.collection = 'a')";
			$result = db_q($query, array((string) $page_id)) or output_error('Query failed');
			$row = mysqli_fetch_assoc($result);
			$custom_form_page_id = $row['custom_form_page_id'];
			$layout = $row['layout'];
			$viewer_filter = $row['viewer_filter'];
			$viewer_filter_submitter = $row['viewer_filter_submitter'];
			$viewer_filter_watcher = $row['viewer_filter_watcher'];
			$viewer_filter_editor = $row['viewer_filter_editor'];
			$form_item_view_page_id = $row['form_item_view_page_id'];
			$form_item_view_page_name = $row['form_item_view_page_name'];
			$form_item_view_page_comments = $row['form_item_view_page_comments'];
			// A list of the viewer's own records is kept for nobody.
			if ($viewer_filter == 1)
			{
				pg_page_cache_personal('viewer');
			}
			// determine if there are any RSS fields for the custom form
			$query = "SELECT COUNT(*) FROM form_fields WHERE (page_id = ?) AND (rss_field != '')";
			$result = db_q($query, array((string) $custom_form_page_id)) or output_error(lang('Query failed.'));
			$row = mysqli_fetch_row($result);
			// if there is at least one RSS field, then build XML
			if ($row[0] > 0)
			{
				// if the form list view does not have a form item view page set in the page properties,
				// then try to figure out the form item view page by looking for a link in the layout code
				if ($form_item_view_page_id == '')
				{
					$form_item_view_page_name = pg_sw_feed_layout_item_page_name($layout);
					$row = null;
					// get id and whether comments are enabled for form item view page
					if ($form_item_view_page_name !== '') {
						$query = "SELECT
                                page_id,
                                comments
                            FROM page
                            WHERE page_name = ?";
						$result = db_q($query, array((string) $form_item_view_page_name)) or output_error(lang('Query failed.'));
						$row = mysqli_fetch_assoc($result);
					}
					// No link in the layout or no page of that name: the feed has no
					// form item view page.
					$form_item_view_page_id = isset($row['page_id']) ? $row['page_id'] : '';
					$form_item_view_page_comments = isset($row['comments']) ? $row['comments'] : 0;
				}
				// Items that open a detail page a signed-out visitor may not read are
				// teasers, whoever asks: no description and no media.
				$rss_teaser = ($form_item_view_page_id != '') && pg_sw_feed_teaser_access(pg_sw_feed_page_access($form_item_view_page_id));
				if ($rss_teaser)
				{
					pg_page_cache_personal('teaser');
				}
				// prepare form item view page id that will be used for joining tables for comments later
				$form_item_view_page_id_for_comments = 0;
				// if comments are enabled for form item view page, then store id
				if ($form_item_view_page_comments == 1)
				{
					$form_item_view_page_id_for_comments = $form_item_view_page_id;
				}
				// get standard fields
				$standard_fields = get_standard_fields_for_view();
				// get all custom fields for custom form
				$query = "SELECT
                            id,
                            name,
                            type,
                            multiple,
                            rss_field,
                            office_use_only
                        FROM form_fields
                        WHERE page_id = ?";
				$result = db_q($query, array((string) $custom_form_page_id)) or output_error(lang('Query failed.'));
				$custom_fields = mysqli_fetch_items($result);
				// get MySQL version so we can decide how we want to prepare the query
				// in order to optimize performance
				$query = "SELECT VERSION()";
				$result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
				$row = mysqli_fetch_row($result);
				$mysql_version = $row[0];
				$mysql_version_parts = explode('.', $mysql_version);
				$mysql_major_version = $mysql_version_parts[0];
				$mysql_minor_version = $mysql_version_parts[1];
				// if the MySQL version is at least 4.1 then get submitted forms
				// by using subqueries which are not available in previous version
				if ((($mysql_major_version == 4) && ($mysql_minor_version >= 1)) || ($mysql_major_version >= 5))
				{
					$sql_select_category = "";
					// Get info about category field, if one exists, so we know how to select it.
					$category_field = pg_form_list_view_rss_fields($custom_fields, 'category')[0] ?? null;
					// if there is a category field, then select it
					if ($category_field)
					{
						// If the category field is a pick list and allow multiple selection is enabled,
						// or it is a check box, then select field in a certain way, so that multiple values may be retrieved.
						if ((($category_field['type'] == 'pick list') && ($category_field['multiple'] == 1)) || ($category_field['type'] == 'check box'))
						{
							$sql_select_category = "(SELECT GROUP_CONCAT(form_data.data ORDER BY form_data.id ASC SEPARATOR '||') FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . $category_field['id'] . "')) AS category,";
							// else the category field has any other type, so select field in a different way
							
						}
						else
						{
							$sql_select_category = "(SELECT form_data.data FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . $category_field['id'] . "') LIMIT 1) AS category,";
						}
					}
					$sql_select_title = "";
					// Get info about title field, if one exists, so we know how to select it.
					$title_field = pg_form_list_view_rss_fields($custom_fields, 'title')[0] ?? null;
					// if there is a title field, then select it
					if ($title_field)
					{
						$sql_select_title = "(SELECT form_data.data FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . $title_field['id'] . "') LIMIT 1) AS title,";
					}

					// The fields with the media role, in field order; each record's
					// pictures are read from them per item below.
					$rss_media_field_ids = pg_sw_feed_media_field_ids($custom_form_page_id);
					$rss_media_rss = pg_feed_structured_data_on();
					// The field with the RSS role "content" (under the switch).
					$rss_content_field_id = pg_feed_content_field_id($custom_form_page_id);

					$sql_select_description = "";
					// Get info about description field, if one exists, so we know how to select it.
					$description_field = pg_form_list_view_rss_fields($custom_fields, 'description')[0] ?? null;
					// if there is a description field, then select it
					if ($description_field)
					{
						$sql_select_description = "(SELECT form_data.data FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . $description_field['id'] . "') LIMIT 1) AS description,";
					}
					// assume that we don't need to join various tables until we find out otherwise
					$submitter_join_required = false;
					$last_modifier_join_required = false;
					$submitted_form_info_join_required = false;
					$newest_comment_join_required = false;
					$sql_where = "";
					// Get filters in order to prepare SQL for where clause.
					// We order by form_field_id ASC in order to get filters for standard
					// fields first, in order to improve performance.
					$query = "SELECT
                                form_field_id,
                                standard_field,
                                operator,
                                value,
                                dynamic_value,
                                dynamic_value_attribute
                            FROM form_list_view_filters
                            WHERE page_id = ?
                            ORDER BY form_field_id ASC";
					$result = db_q($query, array((string) $page_id)) or output_error(lang('Query failed.'));
					$filters = mysqli_fetch_items($result);
					// So is one whose filter compares a field with the viewer.
					if (array_intersect(array('viewer', 'viewers email address'), array_column($filters, 'dynamic_value')))
					{
						pg_page_cache_personal('viewer');
					}
					// A filter that cannot be applied closes the list: its feed has no item.
					$filters_closed = pg_form_list_view_filters_closed($filters, $custom_fields, $standard_fields);
					if ($filters_closed)
					{
						$sql_where = " AND (0 = 1)";
					}
					// loop through all filters in order to prepare SQL
					foreach ($filters_closed ? array() : $filters as $filter)
					{
						// get operand 1
						$operand_1 = '';
						// if a standard field was selected for filter
						if ($filter['standard_field'] != '')
						{
							// determine if a join is required based on the field
							switch ($filter['standard_field'])
							{
							case 'submitter':
								$submitter_join_required = true;
							break;
							case 'last_modifier':
								$last_modifier_join_required = true;
							break;
							case 'number_of_views':
							case 'number_of_comments':
							case 'comment_attachments':
								$submitted_form_info_join_required = true;
							break;
							case 'newest_comment_name':
							case 'newest_comment':
							case 'newest_comment_date_and_time':
							case 'newest_comment_id':
							case 'newest_activity_date_and_time':
								$submitted_form_info_join_required = true;
								$newest_comment_join_required = true;
							break;
							}
							// get operand 1 which is sql name by looping through standard fields
							foreach ($standard_fields as $standard_field)
							{
								// if this is the standard field that was selected for this filter, then set operand 1 and break out of loop
								if ($standard_field['value'] == $filter['standard_field'])
								{
									$operand_1 = $standard_field['sql_name'];
									break;
								}
							}
							// else a custom field was selected for the filter
						}
						else
						{
							// Assume that the custom field for this filter is not valid, until we find out otherwise.
							// A custom field for a filter is valid if the custom field exists on the custom form for this form list view.
							$custom_field_is_valid = false;
							// get field type and determine if field is valid by looping through custom fields
							foreach ($custom_fields as $custom_field)
							{
								// if this is the custom field that was selected for this filter,
								// then we know the custom field is valid, so break out of loop
								if ($custom_field['id'] == $filter['form_field_id'])
								{
									$field_type = $custom_field['type'];
									$field_multiple = $custom_field['multiple'];
									$custom_field_is_valid = true;
									break;
								}
							}
							// If the custom field for this filter is not valid, then do not prepare SQL filter and skip to the next filter.
							// We have to do this in order to prevent a database error.
							if ($custom_field_is_valid == false)
							{
								continue;
							}
							// If this custom field is a pick list and allow multiple selection is enabled,
							// or if this custom field is a check box, then prepare operand in a certain way,
							// because there might be multiple values.
							if ((($field_type == 'pick list') && ($field_multiple == 1)) || ($field_type == 'check box'))
							{
								// If the operator is "is equal to" or "is not equal to" then prepare special filter in a way
								// so that it looks at individual values instead of a string of grouped values.
								if (($filter['operator'] == 'is equal to') || ($filter['operator'] == 'is not equal to'))
								{
									$operand_1 = "(SELECT COUNT(*) FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . $filter['form_field_id'] . "') AND (form_data.data = '" . escape($filter['value']) . "'))";
									// If the operator is "is equal to", then change operator to "is greater than",
									// because of the special comparison we are using.
									if ($filter['operator'] == 'is equal to')
									{
										$filter['operator'] = 'is greater than';
										// Otherwise the operator is "is not equal to", so change operator to "is equal to",
										// because of the special comparison we are using.
									}
									else
									{
										$filter['operator'] = 'is equal to';
									}
									// Change the filter value to 0 in order for our special comparison to work.
									$filter['value'] = '0';
									// Otherwise the operator is a different operator, so prepare operand 1,
									// so that multiple values are grouped into one concatenated string, separated by commas.
									
								}
								else
								{
									$operand_1 = "(SELECT GROUP_CONCAT(form_data.data ORDER BY form_data.id ASC SEPARATOR ', ') FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . $filter['form_field_id'] . "'))";
								}
								// else if this custom field is a file upload or a signature field, then prepare operand so it contains file name
								
							}
							else if (in_array($field_type, array('file upload', 'signature'), true))
							{
								$operand_1 = "(SELECT files.name FROM form_data LEFT JOIN files ON form_data.file_id = files.id WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . $filter['form_field_id'] . "') LIMIT 1)";
								// else this custom field has any other type, so prepare operand in the default way
							}
							else
							{
								$operand_1 = "(SELECT form_data.data FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . $filter['form_field_id'] . "') LIMIT 1)";
							}
						}
						// if a basic value was entered, use that value
						if ($filter['value'] != '')
						{
							$operand_2 = $filter['value'];
							// else a dynamic value was entered, so use dynamic value
						}
						else
						{
							$operand_2 = get_dynamic_value($filter['dynamic_value'], $filter['dynamic_value_attribute']);
						}
						$sql_where .= " AND (" . prepare_sql_operation($filter['operator'], $operand_1, $operand_2) . ")";
					}
					$sql_join = "";
					// if a submitter join is required, then add join
					if ($submitter_join_required == true)
					{
						$sql_join .= "LEFT JOIN user AS submitter ON forms.user_id = submitter.user_id\n";
					}
					// if a last modifier join is required, then add join
					if ($last_modifier_join_required == true)
					{
						$sql_join .= "LEFT JOIN user AS last_modifier ON forms.last_modified_user_id = last_modifier.user_id\n";
					}
					// if a submitted form comment info join is required, then add join
					if ($submitted_form_info_join_required == true)
					{
						$sql_join .= "LEFT JOIN submitted_form_info ON ((forms.id = submitted_form_info.submitted_form_id) AND (submitted_form_info.page_id = '" . $form_item_view_page_id_for_comments . "'))\n";
					}
					// if a newest comment join is required, then add join
					if ($newest_comment_join_required == true)
					{
						$sql_join .= "LEFT JOIN comments AS newest_comment ON submitted_form_info.newest_comment_id = newest_comment.id\n";
					}
					$sql_viewer_filter = "";
					// If viewer filter is enabled, then prepare SQL to filter results.
					if ($viewer_filter == 1)
					{
						// If none of the 3 filters are enabled or viewer is not logged in,
						// then add an SQL filter that will guarantee that no results are returned.
						if ((($viewer_filter_submitter == 0) && ($viewer_filter_watcher == 0) && ($viewer_filter_editor == 0)) || (USER_LOGGED_IN == false))
						{
							// Ideally, we should probably just not bother to run the query at all,
							// rather than setting a where condition that can never be true,
							// however updating all of the logic below to deal with that is too complicated for now.
							$sql_viewer_filter = "AND (TRUE = FALSE)";
							// Otherwise at least one of the 3 filters is enabled or viewer is logged in,
							// so prepare SQL filter.
						}
						else
						{
							// Assume that user does not have edit access until we find out otherwise.
							// It is important to find out of the viewer has edit access to the custom form
							// because we don't need to add filters if the editor filter is enable and the viewer
							// has edit rights to the custom form, because then the viewer has access to all submitted forms
							// so we want to show them all.
							$edit_custom_form_access = false;
							// If editor filter is enabled, then determine if viewer has edit access to custom form.
							if ($viewer_filter_editor == 1)
							{
								// If this user is a manager or above, then user has edit access to custom form.
								if (USER_ROLE < 3)
								{
									$edit_custom_form_access = true;
									// Otherwise this user has a user role, so check if user has edit access to custom form.
								}
								else
								{
									// Get folder id that custom form is in, in order to check if user
									// has edit access to custom form.
									$custom_form_folder_id = db_value("SELECT page_folder FROM page WHERE page_id = '" . escape($custom_form_page_id) . "'");
									// If user has edit access to custom form, then remember that.
									if (pg_page_edit_access($custom_form_page_id, $custom_form_folder_id) == true)
									{
										$edit_custom_form_access = true;
									}
								}
							}
							// If the editor filter is disabled, or if the viewer does not have edit access
							// to custom form, then it is necessary to filter the submitted forms based on who the viewer is.
							if (($viewer_filter_editor == 0) || ($edit_custom_form_access == false))
							{
								$sql_viewer_filters = "";
								// If the submitter filter is enabled, then prepare SQL for forms.user_id column.
								if ($viewer_filter_submitter == 1)
								{
									// We only do the forms.user_id column and not the forms.form_editor_user_id column yet,
									// because the order of these filters are important for performance reasons.
									$sql_viewer_filters .= "(forms.user_id = '" . USER_ID . "')";
								}
								// If the editor filter is enabled, then prepare SQL for that filter.
								if ($viewer_filter_editor == 1)
								{
									// If this is not the first filter, then add an "OR" for separation.
									if ($sql_viewer_filters != '')
									{
										$sql_viewer_filters .= " OR ";
									}
									$sql_viewer_filters .= "(forms.form_editor_user_id = '" . USER_ID . "')";
								}
								// If the submitter filter is enabled, then determine if we need to add an SQL filter for
								// email address connect-to-contact field. This is important because we also consider that field's
								// value to be the submitter.
								if ($viewer_filter_submitter == 1)
								{
									// Check if there is a connect-to-contact email address field for the custom form.
									$submitter_field_id = db_value("SELECT id
                                            FROM form_fields
                                            WHERE
                                                (page_id = '" . escape($custom_form_page_id) . "')
                                                AND (contact_field = 'email_address')");
									// If a submitter field was found for the custom form, then include SQL filter for it.
									if ($submitter_field_id)
									{
										// If this is not the first filter, then add an "OR" for separation.
										if ($sql_viewer_filters != '')
										{
											$sql_viewer_filters .= " OR ";
										}
										$sql_viewer_filters .= pg_viewer_email_match_sql("(SELECT form_data.data FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . $submitter_field_id . "') LIMIT 1)", pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS));
									}
								}
								// If the watcher filter is enabled, then determine if we should prepare SQL for that filter.
								if ($viewer_filter_watcher == 1)
								{
									// Determine if form item view page has comments and watchers enabled,
									// so that we can determine if it is necessary to check if viewer is a watcher.
									$watcher_page_id = db_value("SELECT page_id
                                            FROM page
                                            WHERE
                                                (page_id = '" . escape($form_item_view_page_id) . "')
                                                AND (page_type = 'form item view')
                                                AND (comments = '1')
                                                AND (comments_watcher_email_page_id != '0')");
									// If this is not the first filter, then add an "OR" for separation.
									if ($sql_viewer_filters != '')
									{
										$sql_viewer_filters .= " OR ";
									}
									// If a watcher page was found, then include a check to see if viewer is a watcher.
									// We are using EXISTS because supposedly it offers the best performance for this type of query.
									if ($watcher_page_id)
									{
										$sql_viewer_filters .= "(
                                                    EXISTS (SELECT 1
                                                    FROM watchers
                                                    WHERE
                                                        (watchers.page_id = '$watcher_page_id')
                                                        AND (watchers.item_id = forms.id)
                                                        AND (watchers.item_type = 'submitted_form')
                                                        AND
                                                        (
                                                            (watchers.user_id = '" . USER_ID . "')
                                                            OR " . pg_viewer_email_match_sql('watchers.email_address', pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS)) . "
                                                        )
                                                    LIMIT 1)
                                                )";
										// Otherwise, a watcher page was not found, so we need to add a filter that computes to false
										// in case this is the only filter.  We have to add this filter so that all submitted forms are not
										// returned if this is the only filter.
										
									}
									else
									{
										$sql_viewer_filters .= "(TRUE = FALSE)";
									}
								}
								$sql_viewer_filter = "AND ($sql_viewer_filters)";
							}
						}
					}
					// The 50 items by the day each record went live, where the filters
					// hold one date field to now, else by the day it was sent.
					list($rss_live_field_id, $rss_live_rules) = pg_form_list_view_live_filter($filters_closed ? array() : $filters, $custom_fields);
					// get submitted forms
					$submitted_forms = pg_sw_form_feed_rows(array(), $rss_live_field_id, $rss_live_rules, function ($rss_extra) use ($sql_select_category, $sql_select_title, $sql_select_description, $sql_join, $custom_form_page_id, $sql_where, $sql_viewer_filter)
					{
						$query = "SELECT 
                                " . $sql_select_category . "
                                " . $sql_select_title . "
                                " . $sql_select_description . "
                                forms.id,
                                forms.reference_code,
                                forms.address_name,
                                forms.submitted_timestamp" . ($rss_extra['select'] ?? '') . "
                            FROM forms
                            $sql_join
                            WHERE
                                (forms.page_id = '" . escape($custom_form_page_id) . "')
                                " . pg_form_list_view_complete_sql(false) . pg_form_list_view_attendees_sql($custom_form_page_id) . "
                                $sql_where
                                $sql_viewer_filter
                                " . ($rss_extra['where'] ?? '') . "
                            ORDER BY " . ($rss_extra['order'] ?? 'forms.submitted_timestamp DESC') . "
                            LIMIT 50";
						$result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
						return mysqli_fetch_items($result);
					});
					$pretty_urls = check_if_pretty_urls_are_enabled($custom_form_page_id);
					// The name each record was first on the site under, for its guid.
					$rss_first_names = ($pretty_urls == true) ? pg_record_first_address_names(array_column($submitted_forms, 'id')) : array();
					// loop through submitted forms, in order to prepare output
					foreach ($submitted_forms as $submitted_form)
					{
						// The category field's values, a reference's printed by its label.
						$output_rss_categories = isset($category_field['id'])
							? pg_sw_feed_category_xml($custom_form_page_id, $category_field['id'], array($submitted_form['category'] ?? ''))
							: '';
						$output_rss_title = '';
						// If there is a title, then output it.
						if (($submitted_form['title'] ?? '') != '')
						{
							$output_rss_title = (string) $submitted_form['title'];
						}
						$output_rss_description = '';
						// If there is a description, then output it.
						if (($submitted_form['description'] ?? '') != '')
						{
							$output_rss_description = h($submitted_form['description']);
						}
						
						// Every media field's picture; a teaser carries none.
						$output_rss_media = ($rss_media_field_ids && !$rss_teaser)
							? pg_sw_feed_pictures_xml(pg_sw_feed_record_pictures($submitted_form['id'], $rss_media_field_ids, URL_SCHEME . HOSTNAME_SETTING), $rss_media_rss)
							: '';
						$output_form_item_view_page_link = '';
						$output_rss_guid = '';
						// if there is a form item view page, then add link to it
						if ($form_item_view_page_id != '')
						{
							// If pretty URLs are enabled for the custom form, and this submitted form has
							// an address name, then prepare pretty URL.
							if (($pretty_urls == true) && ($submitted_form['address_name'] != ''))
							{
								$output_form_item_view_page_link = URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . h(encode_url_path($page_name)) . '/' . h($submitted_form['address_name']);
								// Otherwise, prepare ugly URL.
								
							}
							else
							{
								$output_form_item_view_page_link = URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . h(encode_url_path($form_item_view_page_name)) . '?r=' . $submitted_form['reference_code'];
							}
							$output_rss_guid = isset($rss_first_names[(int) $submitted_form['id']])
								? pg_sw_feed_guid_xml(URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . encode_url_path($page_name) . '/' . $rss_first_names[(int) $submitted_form['id']], '', '')
								: '<guid>' . $output_form_item_view_page_link . '</guid>';
						}
						else
						{
							// No form item view page: the item links to the list page,
							// and its guid is that page with the record's code.
							$output_form_item_view_page_link = URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . h(encode_url_path($page_name));
							$output_rss_guid = pg_sw_feed_guid_xml('', URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . encode_url_path($page_name), $submitted_form['reference_code']);
						}
						// build RSS item
						$output_rss_items .= '<item>
            ' . $output_rss_categories . '
            ' . pg_sw_feed_title_xml($output_rss_title, !$rss_teaser && ($output_rss_description !== ''), (trim((string) $page_title) !== '') ? $page_title : $page_name) . '
            ' . (($rss_teaser || ($output_rss_description === '')) ? '' : '<description>' . $output_rss_description . '</description>') . '
            <link>' . $output_form_item_view_page_link . '</link>
            ' . $output_rss_guid . '
            ' . $output_rss_media . pg_feed_item_creator($submitted_form['id'], $rss_teaser) . pg_feed_item_content_xml($submitted_form['id'], $rss_content_field_id, $rss_teaser, URL_SCHEME . HOSTNAME_SETTING) . '
            <pubDate>' . date('D, d M Y H:i:s O', $submitted_form['feed_timestamp']) . '</pubDate>
        </item>';
					}
					// else the MySQL version is below 4.1, so get form list view
					// by using joins instead because subqueries are not supported
					
				}
				else
				{
					$sql_field_joins = '';
					// loop through form fields, in order to prepare SQL field joins
					foreach ($custom_fields as $custom_field)
					{
						$sql_field_joins .= "LEFT JOIN form_data AS field_" . $custom_field['id'] . " ON ((forms.id = field_" . $custom_field['id'] . ".form_id) AND (field_" . $custom_field['id'] . ".form_field_id = '" . $custom_field['id'] . "'))\n";
					}
					// Get filters.
					// We order by form_field_id ASC in order to get filters for standard
					// fields first, in order to improve performance.
					$query = "SELECT
                                form_field_id,
                                standard_field,
                                operator,
                                value,
                                dynamic_value,
                                dynamic_value_attribute
                            FROM form_list_view_filters
                            WHERE page_id = ?
                            ORDER BY form_field_id ASC";
					$result = db_q($query, array((string) $page_id)) or output_error(lang('Query failed.'));
					$filters = array();
					while ($row = mysqli_fetch_assoc($result))
					{
						$filters[] = $row;
					}
					// prepare SQL for filters
					$sql_filters = '';
					// A filter that cannot be applied closes the list: its feed has no item.
					$filters_closed = pg_form_list_view_filters_closed($filters, $custom_fields, $standard_fields);
					if ($filters_closed)
					{
						$sql_filters = "AND (0 = 1) ";
					}
					// loop through all filters in order to prepare SQL
					foreach ($filters_closed ? array() : $filters as $filter)
					{
						// get operand 1
						$operand_1 = '';
						// if a standard field was selected for filter
						if ($filter['standard_field'] != '')
						{
							// get operand 1 which is sql name by looping through standard fields
							foreach ($standard_fields as $standard_field)
							{
								// if this is the standard field that was selected for this filter, then set operand 1 and break out of loop
								if ($standard_field['value'] == $filter['standard_field'])
								{
									$operand_1 = $standard_field['sql_name'];
									break;
								}
							}
							// else a custom field was selected for the filter
							
						}
						else
						{
							// assume that the custom field for this filter is not valid, until we find out otherwise.  A custom field for a filter is valid if the custom field exists on the custom form for this form list view.
							$custom_field_is_valid = false;
							// get field type by looping through custom fields
							foreach ($custom_fields as $custom_field)
							{
								// if this is the custom field that was selected for this filter, then set field type and break out of loop
								if ($custom_field['id'] == $filter['form_field_id'])
								{
									$field_type = $custom_field['type'];
									$custom_field_is_valid = true;
									break;
								}
							}
							// if the custom field for this filter is not valid, then do not prepare SQL filter and skip to the next filter.  We have to do this in order to prevent a database error.
							if ($custom_field_is_valid == false)
							{
								continue;
							}
							$operand_1 = 'field_' . $filter['form_field_id'] . '.data';
						}
						// if a basic value was entered, use that value
						if ($filter['value'] != '')
						{
							$operand_2 = $filter['value'];
							// else a dynamic value was entered, so use dynamic value
							
						}
						else
						{
							$operand_2 = get_dynamic_value($filter['dynamic_value'], $filter['dynamic_value_attribute']);
						}
						$sql_filters .= "AND (" . prepare_sql_operation($filter['operator'], $operand_1, $operand_2) . ") ";
					}
					// run query in order to fix the following error on certain hosting providers (e.g. BlueHost)
					// The SELECT would examine more than MAX_JOIN_SIZE rows; check your WHERE and use SET SQL_BIG_SELECTS=1 or SET SQL_MAX_JOIN_SIZE=# if the SELECT is okay
					$query = "SET SQL_BIG_SELECTS=1";
					$result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
					// The same pick as above.
					list($rss_live_field_id, $rss_live_rules) = pg_form_list_view_live_filter($filters_closed ? array() : $filters, $custom_fields);
					// get submitted forms
					$submitted_forms = pg_sw_form_feed_rows(array(), $rss_live_field_id, $rss_live_rules, function ($rss_extra) use ($rss_live_field_id, $form_item_view_page_id_for_comments, $sql_field_joins, $custom_form_page_id, $sql_filters)
					{
						$query = "SELECT 

                                forms.id,

                                forms.reference_code,

                                forms.address_name,

                                forms.submitted_timestamp" . (($rss_live_field_id > 0) ? ", field_" . $rss_live_field_id . ".data AS pg_feed_live_value" : '') . "

                            FROM forms

                            LEFT JOIN user as submitter ON forms.user_id = submitter.user_id

                            LEFT JOIN user as last_modifier ON forms.last_modified_user_id = last_modifier.user_id

                            LEFT JOIN submitted_form_info ON ((forms.id = submitted_form_info.submitted_form_id) AND (submitted_form_info.page_id = '$form_item_view_page_id_for_comments'))

                            LEFT JOIN comments AS newest_comment ON submitted_form_info.newest_comment_id = newest_comment.id

                            $sql_field_joins

                            WHERE

                                forms.page_id = '" . escape($custom_form_page_id) . "'
                                " . pg_form_list_view_complete_sql(false) . pg_form_list_view_attendees_sql($custom_form_page_id) . "

                                $sql_filters
                                " . ($rss_extra['where'] ?? '') . "

                            GROUP BY forms.id 

                            ORDER BY " . ($rss_extra['order'] ?? 'submitted_timestamp DESC') . "

                            LIMIT 50";
						$result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
						return mysqli_fetch_items($result);
					});
					$pretty_urls = check_if_pretty_urls_are_enabled($custom_form_page_id);
					// loop through submitted forms, in order to prepare output
					foreach ($submitted_forms as $submitted_form)
					{
						$submitted_form_data_and_rss_fields_in_array = array();
						// get submitted form data
						$query = "SELECT

                                        form_data.data as submitted_form_data,

                                        form_fields.rss_field,

                                        form_fields.office_use_only

                                     FROM form_data

                                     LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id

                                     WHERE 

                                        (form_data.form_id = ?)

                                        AND (form_fields.rss_field != '')

                                     ORDER BY form_data.id";
						$result = db_q($query, array((string) $submitted_form['id'])) or output_error(lang('Query failed.'));
						// put submitted form data into an array
						foreach (pg_form_list_view_search_fields(mysqli_fetch_items($result), false) as $row)
						{
							$submitted_form_data_and_rss_fields_in_array[] = array(
								'submitted_form_data' => $row['submitted_form_data'],
								'rss_field' => $row['rss_field']
							);
						}
						$output_rss_categories = '';
						$output_rss_title = '';
						$output_rss_description = '';
						// loop through submitted form data and put it into the appropriate rss field
						foreach ($submitted_form_data_and_rss_fields_in_array as $item)
						{
							switch ($item['rss_field'])
							{
							case 'category':
								// if the category is not blank, then output category
								if ($item['submitted_form_data'] != '')
								{
									$output_rss_categories .= '<category>' . h($item['submitted_form_data']) . '</category>';
								}
							break;
							case 'title':
								$output_rss_title = (string) $item['submitted_form_data'];
							break;
							case 'description':
								$output_rss_description = h($item['submitted_form_data']);
							break;
							}
						}
						$output_form_item_view_page_link = '';
						$output_rss_guid = '';
						// if there is a form item view page, then add link to it
						if ($form_item_view_page_id != '')
						{
							// If pretty URLs are enabled for the custom form, and this submitted form has
							// an address name, then prepare pretty URL.
							if (($pretty_urls == true) && ($submitted_form['address_name'] != ''))
							{
								$output_form_item_view_page_link = URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . h(encode_url_path($page_name)) . '/' . h($submitted_form['address_name']);
								// Otherwise, prepare ugly URL.
								
							}
							else
							{
								$output_form_item_view_page_link = URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . h(encode_url_path($form_item_view_page_name)) . '?r=' . $submitted_form['reference_code'];
							}
							$output_rss_guid = '<guid>' . $output_form_item_view_page_link . '</guid>';
						}
						else
						{
							// No form item view page: the item links to the list page,
							// and its guid is that page with the record's code.
							$output_form_item_view_page_link = URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . h(encode_url_path($page_name));
							$output_rss_guid = pg_sw_feed_guid_xml('', URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . encode_url_path($page_name), $submitted_form['reference_code']);
						}
						// build RSS item
						$output_rss_items .= '<item>
            ' . $output_rss_categories . '
            ' . pg_sw_feed_title_xml($output_rss_title, !$rss_teaser && ($output_rss_description !== ''), (trim((string) $page_title) !== '') ? $page_title : $page_name) . '
            ' . (($rss_teaser || ($output_rss_description === '')) ? '' : '<description>' . $output_rss_description . '</description>') . '
            <link>' . $output_form_item_view_page_link . '</link>
            ' . pg_feed_item_creator($submitted_form['id'], $rss_teaser) . '
            <pubDate>' . date('D, d M Y H:i:s O', $submitted_form['feed_timestamp']) . '</pubDate>
        </item>';
					}
				}
				// else there are not any RSS fields defined for this custom form, so output an error in the channel
				
			}
			else
			{
				$output_channel_title = lang(array('string'=>'No feed is available for {var:1}','vars'=>h($page_name)));

				$output_channel_description = lang('RSS Elements must be defined in the Custom Form before a feed can be created.');
				set_response_code(404);
			}
			break;
		case 'calendar view':
			// the channel's title and description: the browser title, else the
			// page name; the browser description, else the title
			$_pg_feed_names = pg_feed_channel_names($page_title, $page_meta_description, $page_name);
			$output_channel_title = $_pg_feed_names['title'];
			$output_channel_description = $_pg_feed_names['description'];
			// While Calendars is switched off (Site Settings > Features) the
			// page draws no calendar, so its feed lists no event either.
			if (pg_sw_feature_off('calendar_view') !== '')
			{
				$output_channel_title = lang('Sorry, no feed is available because the item is not currently available.');
				$output_channel_description = '';
				set_response_code(404);
				break;
			}
			// get the id for all calendars attached to this page
			$query = "SELECT calendar_id FROM calendar_views_calendars_xref WHERE page_id = ?";
			$result = db_q($query, array((string) $page_id)) or output_error(lang('Query failed.'));
			$calendar_ids = array();
			// put calendars for this page into an array
			while ($row = mysqli_fetch_assoc($result))
			{
				$calendar_ids[] = $row;
			}
			// The published events of the page's calendars; a page with no
			// calendar chosen lists none.
			$calendar_events = array();
			$_pg_feed_query = pg_calendar_view_feed_events_query(array_column($calendar_ids, 'calendar_id'));
			if ($_pg_feed_query !== null)
			{
				$result = db_q($_pg_feed_query[0], $_pg_feed_query[1]) or output_error(lang('Query failed.'));
				while ($row = mysqli_fetch_assoc($result))
				{
					$calendar_events[] = $row;
				}
			}
			// get calendar event exceptions
			$query = "SELECT

                        calendar_event_id,

                        recurrence_number

                    FROM calendar_event_exceptions";
			$result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
			$calendar_event_exceptions = array();
			// Place all of the exceptions into an array
			while ($row = mysqli_fetch_assoc($result))
			{
				$calendar_event_exceptions[] = $row;
			}
			$events = array();
			$processed_events = array();
			$now = time();
			// loop through all calendar events
			foreach ($calendar_events as $calendar_event)
			{
				$id = $calendar_event['id'];
				$name = $calendar_event['name'];
				$short_description = $calendar_event['short_description'];
				$all_day = $calendar_event['all_day'];
				$event_start_date_and_time = $calendar_event['start_time'];
				// A repeat type the feed cannot expand lists the event once.
				$recurrence_number = pg_calendar_repeat_count($calendar_event['recurrence_number'], $calendar_event['recurrence_type']);
				$recurrence_type = $calendar_event['recurrence_type'];
				$recurrence_day_sun = $calendar_event['recurrence_day_sun'];
				$recurrence_day_mon = $calendar_event['recurrence_day_mon'];
				$recurrence_day_tue = $calendar_event['recurrence_day_tue'];
				$recurrence_day_wed = $calendar_event['recurrence_day_wed'];
				$recurrence_day_thu = $calendar_event['recurrence_day_thu'];
				$recurrence_day_fri = $calendar_event['recurrence_day_fri'];
				$recurrence_day_sat = $calendar_event['recurrence_day_sat'];
				$recurrence_month_type = $calendar_event['recurrence_month_type'];
				// If the event id has not already been processed, process it and log that it has been processed.
				if (!in_array($id, $processed_events))
				{
					// Keep track that we have already processed this event.
					$processed_events[] = $id;
					// split event start date and time into parts
					$event_start_date_and_time_parts = explode(' ', $event_start_date_and_time);
					$event_start_date = $event_start_date_and_time_parts[0];
					$event_start_time = $event_start_date_and_time_parts[1];
					$calendar_exceptions = array();
					// if recurrence number is greater than zero, then split event start date into parts, that we will use later
					if ($recurrence_number > 0)
					{
						$event_start_date_parts = explode('-', $event_start_date);
						$event_start_year = $event_start_date_parts[0];
						$event_start_month = $event_start_date_parts[1];
						$event_start_day = $event_start_date_parts[2];
						// Loop through all calendar exceptions and separate the ones we need for the event we are working with into $calendar_exceptions
						foreach ($calendar_event_exceptions as $calendar_event_exception)
						{
							if ($calendar_event_exception['calendar_event_id'] == $id)
							{
								$calendar_exceptions[] = $calendar_event_exception['recurrence_number'];
							}
						}
						// If this is a monthly event and the month type is "day of the week",
						// then determine which week in the month the event is on.
						// If the week is 1-4 then we will use that, however if the week is 5,
						// then we interpret that as the last week.
						if (($recurrence_type == 'month') && ($recurrence_month_type == 'day_of_the_week'))
						{
							$day_of_the_week = date('l', strtotime($event_start_date));
							$first_day_of_the_month_timestamp = strtotime($event_start_year . '-' . $event_start_month . '-01');
							$week = '';
							// Create a loop in order to determine which week event falls on.
							// We only loop through 4 weeks, because we are going to set "last" below for 5th week.
							for ($week_index = 0;$week_index <= 3;$week_index++)
							{
								// If the event is in this week, then remember the week number and break out of this loop.
								if ($event_start_date == date('Y-m-d', strtotime('+' . $week_index . ' week ' . $day_of_the_week, $first_day_of_the_month_timestamp)))
								{
									$week = $week_index + 1;
									break;
								}
							}
							// If a week was not found, then that means it falls on the 5th week,
							// so set it to be the last week.
							if ($week == '')
							{
								$week = 'last';
							}
						}
					}
					// loop in order to create a new event for each recurrence
					for ($i = 0;$i <= $recurrence_number;$i++)
					{
						// We will use this variable to stop the calculations if the recurrence number is hidden by an exception
						$halt_on_exception = '0';
						$hidden_exception = '0';
						// If calendar_exceptions is not empty.
						if (count($calendar_exceptions) > 0)
						{
							// Check if this recurrence is an exception.
							if (in_array($i, $calendar_exceptions))
							{
								$halt_on_exception = '1';
								// The recurrence was not an exception, so do not hide it.
								
							}
							else
							{
								$hidden_exception = '0';
							}
						}
						// if recurrence number is greater than 0, then adjust event start date
						if ($i > 0)
						{
							// adjust event start date depending on recurrence type
							switch ($recurrence_type)
							{
								// Daily
								
							case 'day':
								$count = 0;
								// Loop through days in the future until we find a date that is valid
								// based on the valid days of the week that were selected.
								while (true)
								{
									$new_time = strtotime('+1 day', strtotime($event_start_date));
									$event_start_date = date('Y-m-d', $new_time);
									$day_of_the_week = strtolower(date('D', $new_time));
									// If this day of the week is valid for this calendar event,
									// then we have found a valid date, so break out of the loop.
									if ($
									{
										'recurrence_day_' . $day_of_the_week
									} == 1)
									{
										break;
									}
									$count++;
									// If we have already looped 7 times, then something is wrong,
									// so break out of this loop and the recurrence loop above.
									// This should never happen but is added just in case in order to
									// prevent an endless loop.
									if ($count == 7)
									{
										break 3;
									}
								}
							break;
								// Weekly
								
							case 'week':
								$new_time = mktime(0, 0, 0, $event_start_month, $event_start_day + (7 * $i) , $event_start_year);
								$event_start_date = date('Y', $new_time) . '-' . date('m', $new_time) . '-' . date('d', $new_time);
							break;
								// Monthly
								
							case 'month':
								switch ($recurrence_month_type)
								{
								case 'day_of_the_month':
									$new_time = mktime(0, 0, 0, $event_start_month + $i, 1, $event_start_year);
									$new_event_start_year = date('Y', $new_time);
									$new_event_start_month = date('m', $new_time);
									$new_event_start_day = $event_start_day;
									// if date is not valid, then get last date for month
									if (checkdate($new_event_start_month, $new_event_start_day, $new_event_start_year) == false)
									{
										$new_event_start_day = date('t', mktime(0, 0, 0, $new_event_start_month, 1, $new_event_start_year));
									}
									$event_start_date = $new_event_start_year . '-' . $new_event_start_month . '-' . $new_event_start_day;
								break;
								case 'day_of_the_week':
									$first_day_of_the_month_timestamp = mktime(0, 0, 0, $event_start_month + $i, 1, $event_start_year);
									// If the week is 1-4 then find the date in a certain way.
									if ($week != 'last')
									{
										$week_index = $week - 1;
										$new_time = strtotime('+' . $week_index . ' week ' . $day_of_the_week, $first_day_of_the_month_timestamp);
										// Otherwise the week is last, so find the date in a different way.
										
									}
									else
									{
										$last_day_of_the_month_timestamp = strtotime(date('Y-m-t', $first_day_of_the_month_timestamp));
										// If the last day of the month happens to be the right day of the week,
										// then thats that day that we want.
										if (date('l', $last_day_of_the_month_timestamp) == $day_of_the_week)
										{
											$new_time = $last_day_of_the_month_timestamp;
											// Otherwise find the day of the week that we want in the last week of the month.
											
										}
										else
										{
											$new_time = strtotime('last ' . $day_of_the_week, $last_day_of_the_month_timestamp);
										}
									}
									$event_start_date = date('Y-m-d', $new_time);
								break;
								}
							break;
								// Yearly
								
							case 'year':
								$new_event_start_year = $event_start_year + $i;
								$new_event_start_month = $event_start_month;
								$new_event_start_day = $event_start_day;
								// if date is not valid, then get last date for month
								if (checkdate($new_event_start_month, $new_event_start_day, $new_event_start_year) == false)
								{
									$new_event_start_day = date('t', mktime(0, 0, 0, $new_event_start_month, 1, $new_event_start_year));
								}
								$event_start_date = $new_event_start_year . '-' . $new_event_start_month . '-' . $new_event_start_day;
							break;
							}
						}
						if ($halt_on_exception == '0')
						{
							// An occurrence is fed until it ends, as the upcoming list keeps it.
							if (!pg_calendar_occurrence_ended($event_start_date, $event_start_date_and_time, (string) $calendar_event['end_time'], $now))
							{
								$events[] = array(
									'id' => $id,
									'name' => $name,
									'short_description' => $short_description,
									'event_start_date' => $event_start_date,
									'event_start_time' => $event_start_time,
									'event_start_date_and_time' => $event_start_date . ' ' . $event_start_time,
									'recurring_event' => $recurrence_number,
									'recurrence_number' => $i,
									'all_day' => $all_day,
									'hidden_exception' => $hidden_exception
								);
							}
						}
					}
				}
			}
			// create array for storing event start dates and times, so that we can sort events later
			$event_start_dates_and_times = array();
			foreach ($events as $key => $event)
			{
				$event_start_dates_and_times[$key] = $event['event_start_date_and_time'];
			}
			// sort events by date and time
			array_multisort($event_start_dates_and_times, SORT_ASC, $events);
			// get the next 50 events
			$events = array_slice($events, 0, 50);
			// get the calendar event view page name that is tied to this calendar view page, so that we can supply link in XML
			$query = "SELECT page.page_name

                    FROM calendar_view_pages

                    LEFT JOIN page ON calendar_view_pages.calendar_event_view_page_id = page.page_id

                    WHERE calendar_view_pages.page_id = ?";
			$result = db_q($query, array((string) $page_id)) or output_error(lang('Query failed.'));
			$row = mysqli_fetch_assoc($result);
			$calendar_event_view_page_name = $row['page_name'];
			// output each event in XML
			foreach ($events as $event)
			{
				$output_rss_categories = '';
				$output_rss_description = '';
				// get the calendars that this item shows up on
				$query = "SELECT

                            calendars.name

                        FROM calendar_events_calendars_xref

                        LEFT JOIN calendars ON calendars.id = calendar_events_calendars_xref.calendar_id

                        WHERE calendar_events_calendars_xref.calendar_event_id = ?";
				$result = db_q($query, array((string) $event['id'])) or output_error(lang('Query failed.'));
				// Output rss categories to XML if there are any results
				while ($row = mysqli_fetch_assoc($result))
				{
					$output_rss_categories .= '<category>' . h($row['name']) . '</category>';
				}
				// if there is a short description from the database, then output it in XML
				if ($event['short_description'] != '')
				{
					$output_rss_description = h($event['short_description']);
				}
				$output_calendar_event_view_page_link = '';
				// if there is a calendar event view page for this calendar then create a link to it, this is to be outputted as the item link
				if ($calendar_event_view_page_name != '')
				{
					$output_recurring_query_string = '';
					// If the event is recurring then set URL parameter
					if ($event['recurrence_number'] > 0)
					{
						$output_recurring_query_string = '&amp;recurrence_number=' . $event['recurrence_number'];
					}
					$output_calendar_event_view_page_link = URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . h(encode_url_path($calendar_event_view_page_name)) . '?id=' . $event['id'] . $output_recurring_query_string;
				}
				else
				{
					// No event page: the item links to the calendar itself.
					$output_calendar_event_view_page_link = URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . h(encode_url_path($page_name));
				}
				// build RSS item
				$output_rss_items .= '<item>
            ' . $output_rss_categories . '
            <title>' . h($event['name']) . '</title>
            ' . (($output_rss_description === '') ? '' : '<description>' . $output_rss_description . '</description>') . '
            <link>' . $output_calendar_event_view_page_link . '</link>
            <pubDate>' . date('D, d M Y H:i:s O', strtotime($event['event_start_date_and_time'])) . '</pubDate>
        </item>';
			}
			break;
		case 'catalog':
		case 'catalog detail':
		case 'order form':
			$product_group = array();
			$product_group['id'] = '';
			// get product group differently based on the page type
			switch ($page_type)
			{
			case 'catalog':
			case 'catalog detail':
				// if there is a forward slash in the page name then get the product group information
				if (mb_strpos($_GET['page'], '/') !== false)
				{
					$item = get_catalog_item_from_url();
					// if the item is a product group, then set product group
					if ($item['type'] == 'product group')
					{
						$product_group = $item;
					}
					// else there is not a forward slash in the page name, so a product group was not passed, so determine product group
					
				}
				else
				{
					$query = "SELECT product_group_id FROM catalog_pages WHERE page_id = ?";
					$result = db_q($query, array((string) $page_id)) or output_error(lang('Query failed.'));
					$row = mysqli_fetch_assoc($result);
					$product_group['id'] = $row['product_group_id'];
					// catalog_pages.product_group_id is 0 when no group was chosen: use the top-level product group
					if ((int) $product_group['id'] === 0)
					{
						$query = "SELECT id FROM product_groups WHERE parent_id = '0'";
						$result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
						$row = mysqli_fetch_assoc($result);
						$product_group['id'] = $row['id'];
					}
				}
			break;
			case 'order form':
				// get product group for page
				$query = "SELECT product_group_id FROM order_form_pages WHERE page_id = ?";
				$result = db_q($query, array((string) $page_id)) or output_error(lang('Query failed.'));
				$row = mysqli_fetch_assoc($result);
				$product_group['id'] = $row['product_group_id'];
			break;
			}
			// if a product group was found, then get product group information and verify that product group still exists
			if ($product_group['id'] != '')
			{
				$query = "SELECT

                            id,

                            enabled,

                            short_description,

                            full_description,

                            title,

                            meta_description

                        FROM product_groups

                        WHERE id = ?";
				$result = db_q($query, array((string) $product_group['id'])) or output_error(lang('Query failed.'));
				$product_group = mysqli_fetch_assoc($result);
			}
			// If a product group was not found, then output error.
			if (!$product_group['id'])
			{
				$output_channel_title = lang('Sorry, no feed is available because the item could not be found.');
				$output_channel_description = '';
				set_response_code(404);
				// Otherwise if the product group is disabled, then output error for that.
				
			}
			else if (!$product_group['enabled'])
			{
				$output_channel_title = lang('Sorry, no feed is available because the item is not currently available.');
				$output_channel_description = '';
				set_response_code(410);
				// Otherwise if a product group was found, then get RSS for product group
				
			}
			else if ($product_group['id'] != '')
			{
				// get channel title and description differently based on the page type
				switch ($page_type)
				{
				case 'catalog':
				case 'catalog detail':
					// if the product group has a title, then use that for the channel title
					if ($product_group['title'] != '')
					{
						$output_channel_title = h(trim($product_group['title']));
						// else the product group does not have a title, so look for it elsewhere
						
					}
					else
					{
						// if the product group has a short description, then use that for the channel title
						if ($product_group['short_description'] != '')
						{
							$output_channel_title = h(trim($product_group['short_description']));
							// else the product group does not have a short description, so look elsewhere
							
						}
						else
						{
							// if the page has a title, then use that for the channel title
							if ($page_title != '')
							{
								$output_channel_title = h(trim($page_title));
								// else the page name
								
							}
							else
							{
								$output_channel_title = h(trim($page_name));
							}
						}
					}
					// if the product group has a meta description, then use that for the channel description
					if ($product_group['meta_description'] != '')
					{
						$output_channel_description = h(trim($product_group['meta_description']));
						// else the product group does not have a meta description, so look for it elsewhere
						
					}
					else
					{
						// if the product group has a full description, then use that for the channel description
						if ($product_group['full_description'] != '')
						{
							$output_channel_description = h(trim(convert_html_to_text($product_group['full_description'])));
							// else the product group does not have a full description, so look elsewhere
							
						}
						else
						{
							// if the page has a meta description, then use that for the channel description
							if ($page_meta_description != '')
							{
								$output_channel_description = h(trim($page_meta_description));
								// else the channel's title
								
							}
							else
							{
								$output_channel_description = $output_channel_title;
							}
						}
					}
				break;
				case 'order form':
					// the channel's title and description: the browser title, else the
					// page name; the browser description, else the title
					$_pg_feed_names = pg_feed_channel_names($page_title, $page_meta_description, $page_name);
					$output_channel_title = $_pg_feed_names['title'];
					$output_channel_description = $_pg_feed_names['description'];
				break;
				}
				// get multi-level value differently based on the page type
				switch ($page_type)
				{
				case 'catalog':
					$multilevel = true;
				break;
				case 'catalog detail':
				case 'order form':
					$multilevel = false;
				break;
				}
				// get all products in the current product group
				$products = get_products_in_product_group($product_group['id'], $multilevel);
				// Without what only pages closed to the visitor list.
				require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');
				$products = pg_catalog_open_items((array) $products);
				// Get prices for products that have been discounted by offers, so we can include sale price in RSS.
				$discounted_product_prices = get_discounted_product_prices(false);
				// The products' gallery pictures, read once (empty under the
				// Structured data switch turned off).
				pg_widget_load('catalog');
				$rss_product_galleries = _pg_product_rss_galleries(array_column((array) $products, 'id'));
				$rss_product_contents = pg_unit_price_feed_products(array_column((array) $products, 'id'));
				// The products' own pictures and their groups', read once: none whose file was deleted and no placeholder.
				$rss_product_pictures = pg_shop_product_pictures(array_column((array) $products, 'id'));
				$rss_group_pictures = array_column(pg_shop_rows_pictures_given(db_items("SELECT id, image_name FROM product_groups WHERE id IN (" . implode(',', array_merge(array(0), array_map('intval', array_column((array) $products, 'product_group_id')))) . ")"), ''), 'image_name', 'id');
				// loop through all products in order to prepare RSS
				foreach ($products as $product)
				{
					$rss_product_gallery = $rss_product_galleries[(int) $product['id']] ?? array();
					// get product information
					$query = "SELECT

                                selection_type,

                                title,

                                short_description,

                                address_name,

                                meta_description,

                                full_description,

                                image_name,

                                price,

                                name,

                                google_product_category,

                                gtin,

                                brand,

                                mpn,

                                inventory,

                                " . pg_stock_web_sql('products', 'public') . " AS inventory_quantity,

                                backorder

                            FROM products

                            WHERE id = ?";
					$result = db_q($query, array((string) $product['id'])) or output_error(lang('Query failed.'));
					$row = mysqli_fetch_assoc($result);
					$product['selection_type'] = $row['selection_type'];
					$product['title'] = $row['title'];
					$product['short_description'] = $row['short_description'];
					$product['address_name'] = $row['address_name'];
					$product['meta_description'] = $row['meta_description'];
					$product['full_description'] = $row['full_description'];
					$product['image_name'] = $rss_product_pictures[(int) $product['id']] ?? '';
					$product['price'] = $row['price'];
					$product['name'] = $row['name'];
					$product['google_product_category'] = $row['google_product_category'];
					$product['gtin'] = $row['gtin'];
					$product['brand'] = $row['brand'];
					$product['mpn'] = $row['mpn'];
					$product['inventory'] = $row['inventory'];
					$product['inventory_quantity'] = $row['inventory_quantity'];
					$product['backorder'] = $row['backorder'];
					// if the product is not a donation, then continue to prepare RSS for product
					// Google does not allow products that have variable prices
					if ($product['selection_type'] != 'donation')
					{
						// get parent product group information (we might use this in a couple of places below)
						$query = "SELECT

                                    display_type,

                                    address_name,

                                    full_description,

                                    meta_description,

                                    image_name

                                FROM product_groups

                                WHERE id = ?";
						$result = db_q($query, array((string) $product['product_group_id'])) or output_error(lang('Query failed.'));
						$parent_product_group = mysqli_fetch_assoc($result);
						$output_title = '';
						// if the product has a title, then use that for the title
						if ($product['title'] != '')
						{
							$output_title = h(trim($product['title']));
							// else the product does not have a title, so use short description for the title
							
						}
						else
						{
							$output_title = h(trim($product['short_description']));
						}
						// prepare link differently differently based on the page type
						switch ($page_type)
						{
						case 'catalog':
							// get the catalog detail page name in order to prepare link to product
							$query = "SELECT page.page_name

                                        FROM catalog_pages

                                        LEFT JOIN page ON catalog_pages.catalog_detail_page_id = page.page_id

                                        WHERE catalog_pages.page_id = ?";
							$result = db_q($query, array((string) $page_id)) or output_error(lang('Query failed.'));
							$row = mysqli_fetch_assoc($result);
							$catalog_detail_page_name = $row['page_name'];
							// if the parent product group's display type is browse, then use the product's address name, because we want to link directly to the product
							if ($parent_product_group['display_type'] == 'browse')
							{
								$item_address_name = $product['address_name'];
								// else the parent product group's display type is selected, so use the parent product group's address name, because we want to link to the parent product group
								
							}
							else
							{
								$item_address_name = $parent_product_group['address_name'];
							}
							$output_link = URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . h(encode_url_path($catalog_detail_page_name)) . '/' . h(encode_url_path($item_address_name));
						break;
						case 'catalog detail':
							$output_link = URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . h(encode_url_path($page_name)) . '/' . h(encode_url_path($address_name));
						break;
						case 'order form':
							$output_link = URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . h(encode_url_path($page_name));
						break;
						}
						$output_description = '';
						// if the product has a meta description, then use that for the description
						if ($product['meta_description'] != '')
						{
							$output_description = h(html_entity_decode(trim($product['meta_description']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
							// else if the product has a full description and the full description is not the same as the short description,
							// then use a plain text version of the full description

						}
						else if (($product['full_description'] != '') && (trim(strip_tags($product['full_description'])) != trim($product['short_description'])))
						{
							$output_description = h(html_entity_decode(trim(convert_html_to_text($product['full_description'])), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
							// else if the parent product group has a meta description, then use that for the description

						}
						else if ($parent_product_group['meta_description'] != '')
						{
							$output_description = h(html_entity_decode(trim($parent_product_group['meta_description']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
							// else use plain text version of full description

						}
						else
						{
							$output_description = h(html_entity_decode(trim(convert_html_to_text($parent_product_group['full_description'])), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
						}
						$image_name = '';
						// if the product has an image name, then use that
						if ($product['image_name'] != '')
						{
							$image_name = $product['image_name'];
							// else the product does not have an image name, so use the parent product group's image name
							
						}
						else
						{
							$image_name = (string) ($rss_group_pictures[(int) $product['product_group_id']] ?? '');
						}
						$output_image_link = '';
						// if the image name is not blank, then output image link
						if ($image_name != '')
						{
							$output_image_link = '<g:image_link>' . h(pg_product_picture_url($image_name, URL_SCHEME . HOSTNAME_SETTING . PATH)) . '</g:image_link>';
						}
						// The gallery after the picture, ten at most.
						$output_image_link .= _pg_product_rss_additional_images_xml($image_name, $rss_product_gallery, URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH);
						$output_sale_price = '';
						// get all of the currency information. For RSS Feed Prices
						$query = "SELECT currencies.base,currencies.code FROM currencies WHERE currencies.base = '1'";
						$result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
						$currencies = mysqli_fetch_assoc($result);
						$software_base_code = $currencies['code'];
						// If this product is currently discounted by an offer, then include sale price.
						if (isset($discounted_product_prices[$product['id']]) == true)
						{
							$output_sale_price = '<g:sale_price>' . sprintf("%01.2lf", $discounted_product_prices[$product['id']] / 100) . ' ' . $software_base_code . '</g:sale_price>';
						}
						$output_google_product_category = '';
						// If there is a Google product category, then output it.
						if ($product['google_product_category'] != '')
						{
							$output_google_product_category = '<g:google_product_category>' . h(trim($product['google_product_category'])) . '</g:google_product_category>';
						}
						$output_gtin = '';
						// The GTIN as the shopping feed gives it: digits with a right
						// check digit, or none; an ISBN is stored with its dashes.
						$product_gtin = pg_product_feed_gtin($product['gtin']);
						if ($product_gtin !== '')
						{
							$output_gtin = '<g:gtin>' . h($product_gtin) . '</g:gtin>';
						}
						$output_brand = '';
						// if there is a brand, then output it
						if ($product['brand'] != '')
						{
							$output_brand = '<g:brand>' . h(trim($product['brand'])) . '</g:brand>';
						}
						$output_mpn = '';
						// if there is a mpn, then output it
						if ($product['mpn'] != '')
						{
							$output_mpn = '<g:mpn>' . h(trim($product['mpn'])) . '</g:mpn>';
						}
						$output_availability = '';
						// If inventory is tracked for this product, then determine what the availability should be set to.
						if ($product['inventory'] == 1)
						{
							// If the inventory quantity is greater than zero then the product is in stock.
							if ($product['inventory_quantity'] > 0)
							{
								$output_availability = 'in stock';
								// Otherwise the inventory quantity is zero, so determine if product can be backordered or not.
								
							}
							else
							{
								// If the product can be backordered, then prepare availability for that.
								if ($product['backorder'] == 1)
								{
									$output_availability = 'in stock';
									// Otherwise the product cannot be backordered, so prepare availability for that.
									
								}
								else
								{
									$output_availability = 'out of stock';
								}
							}
							// Otherwise the inventory is not tracked for this product, so just assume it is available.
							
						}
						else
						{
							$output_availability = 'in stock';
						}
						// prepare rss content for product
						$output_rss_items .= '<item>
            <title>' . $output_title . '</title>
            <link>' . $output_link . '</link>
            <description>' . $output_description . '</description>
            ' . $output_image_link . '
            <g:price>' . sprintf("%01.2lf", $product['price'] / 100) . ' ' . $software_base_code . '</g:price>
            ' . $output_sale_price . pg_unit_price_google_xml($rss_product_contents[(int) $product['id']] ?? null, $discounted_product_prices[$product['id']] ?? $product['price'], $software_base_code) . '
            <g:condition>new</g:condition>
            <g:id>' . $product['id'] . '</g:id>
            ' . $output_google_product_category . '
            ' . $output_gtin . '
            ' . $output_brand . '
            ' . $output_mpn . '
            <g:product_type>' . h($product['path']) . '</g:product_type>
            <g:availability>' . $output_availability . '</g:availability>
        </item>';
					}
				}
			}
			break;
		}
		// else either this page does not have a valid page type or it is not public, so output an error in the channel

	}
	// else if this page is not a legacy catalog/catalog-detail page, it may still host a
	// visual-designer "Katalog Ürünleri" (catalog_listing) or "Ürün Detay" (catalog_item_view)
	// system widget — those pages are normally page_type='standard' so they never match the
	// legacy check above. Look for such a widget and, if found, build the feed from it using
	// the same product data the widget itself renders (see functions.php,
	// _pg_build_catalog_listing_rss_parts / _pg_build_catalog_item_rss_parts).
	// A form widget comes first: a page that shows one record (form_item_view)
	// or lists them (form_list_view) feeds that form, whatever else sits on it.
	// A further list of a page with several (?list=<widget id>, announced
	// by get_page_content.php) answers from that widget, through the same
	// builders; without list, or with an id the page does not carry, the
	// page's feed below answers as before.
	elseif ($access_control_type == 'public' && isset($_GET['list']) && function_exists('pg_sw_page_list_feeds') && ($_pg_rss_list = pg_sw_list_feed_pick(pg_sw_page_list_feeds($page_id), $_GET['list'])))
	{
		if ($_pg_rss_list['kind'] === 'form') {
			$_pg_rss_parts = pg_sw_form_feed_parts($page_id, $page_name, $page_title, $page_meta_description, $_pg_rss_list['feed'] + array('channel_title' => $_pg_rss_list['name']));
		} else {
			$output_google_declaration = ' xmlns:g="http://base.google.com/ns/1.0"';
			pg_widget_load('catalog');
			$_pg_rss_parts = _pg_build_catalog_listing_rss_parts($page_id, $page_name, $_pg_rss_list['feed']);
		}
		$output_channel_title = $_pg_rss_parts['title'];
		$output_channel_link = $_pg_rss_parts['link'];
		$output_channel_description = $_pg_rss_parts['description'];
		$output_rss_items = $_pg_rss_parts['items'];
		// The feed's own address names its list.
		$_pg_rss_link = html_entity_decode($output_channel_link, ENT_QUOTES, 'UTF-8');
		$output_channel_self = pg_feed_self_url($_pg_rss_link . ((strpos($_pg_rss_link, '?') === false) ? '?' : '&') . 'list=' . (int)$_pg_rss_list['id']);
	}
	elseif ($access_control_type == 'public' && function_exists('pg_sw_page_form_feed_widget') && ($_pg_rss_form_feed = pg_sw_page_form_feed_widget($page_id)))
	{
		$_pg_rss_parts = pg_sw_form_feed_parts($page_id, $page_name, $page_title, $page_meta_description, $_pg_rss_form_feed);
		$output_channel_self = $_pg_rss_parts['self'];
		$output_channel_title = $_pg_rss_parts['title'];
		$output_channel_link = $_pg_rss_parts['link'];
		$output_channel_description = $_pg_rss_parts['description'];
		$output_rss_items = $_pg_rss_parts['items'];
	}
	// A catalog list draws nothing while E-commerce is off, so it feeds nothing.
	elseif ($access_control_type == 'public' && pg_sw_feature_off('catalog_listing') === '' && ($_pg_rss_widget = _pg_find_system_widget_on_page($page_id, 'catalog_listing')))
	{
		$output_google_declaration = ' xmlns:g="http://base.google.com/ns/1.0"';
		pg_widget_load('catalog');
		$_pg_rss_parts = _pg_build_catalog_listing_rss_parts($page_id, $page_name, $_pg_rss_widget);
		$output_channel_title = $_pg_rss_parts['title'];
		$output_channel_link = $_pg_rss_parts['link'];
		$output_channel_description = $_pg_rss_parts['description'];
		$output_rss_items = $_pg_rss_parts['items'];
	}
	elseif ($access_control_type == 'public' && ($_pg_rss_widget = _pg_find_system_widget_on_page($page_id, 'catalog_item_view')))
	{
		$output_google_declaration = ' xmlns:g="http://base.google.com/ns/1.0"';
		pg_widget_load('catalog');
		$_pg_rss_parts = _pg_build_catalog_item_rss_parts($page_id, $page_name, $_pg_rss_widget);
		$output_channel_title = $_pg_rss_parts['title'];
		$output_channel_link = $_pg_rss_parts['link'];
		$output_channel_description = $_pg_rss_parts['description'];
		$output_rss_items = $_pg_rss_parts['items'];
	}
	else
	{
		$output_channel_title = lang(array('string'=>'No feed is available for {var:1}','vars'=>h($page_name)));
		$output_channel_description = lang(array('string'=>'The page ({var:1}) must be in a Public Folder, and it must be either a Form List View, Calendar View, Catalog, Catalog Detail, or Order Form before a feed can be created.','vars'=>h($page_name)));
		set_response_code(404);
	}
	// While the site hides the mail links of its pages, a feed of records or
	// events leaves the e-mail addresses out of its texts as well. A product
	// feed is what the shop hands to a shopping service and stays as it is.
	if ($output_google_declaration === '')
	{
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_in_text.php');
		$output_rss_items = pg_feed_items_without_email($output_rss_items, pg_email_protection_on(false, 'preview'));
	}
	// set content type header for XML
	header('Content-type: application/rss+xml; charset=UTF-8');
	// Under the Structured data switch every feed names its own address
	// (atom:link rel="self") and the date of its newest item
	// (lastBuildDate), which is also its Last-Modified below.
	$output_channel_extra = '';
	if (pg_feed_structured_data_on())
	{
		$pg_feed_newest = pg_feed_newest_date($output_rss_items, time());
		$output_google_declaration = pg_feed_namespaces_xml($output_google_declaration, $output_rss_items);
		$output_channel_extra = '
        ' . pg_feed_channel_extra_xml(($output_channel_self !== '') ? $output_channel_self : pg_feed_self_url($output_channel_link), $pg_feed_newest);
	}
	// output RSS XML, as XML 1.0 can carry it (pg_feed_xml_clean())
	$content = pg_feed_xml_clean('<?xml version="1.0" encoding="utf-8" ?>
<rss version="2.0"' . $output_google_declaration . '>
    <channel>
        <title>' . $output_channel_title . '</title>
        <link>' . $output_channel_link . '</link>
        <description>' . $output_channel_description . '</description>' . $output_channel_extra . '
        ' . $output_rss_items . '
    </channel>
</rss>');
	// else if iCalendar is being requested then output ICS format
	
}
elseif (isset($_GET['icalendar']) && $_GET['icalendar'] == 'true')
{
	// While Calendars is switched off (Site Settings > Features) the page
	// gives no event, so neither does its .ics file.
	if (pg_sw_feature_off('calendar_event_view') !== '')
	{
		output_error(lang('The requested calendar event could not be found.'), 404);
	}
	// get calendar event data (an id sent as an array is no event)
	$calendar_event = is_scalar($_GET['id'] ?? null) ? get_calendar_event($_GET['id'], 0) : false;
	// if calendar event could not be found, then output error
	if ($calendar_event == false)
	{
		output_error(lang('The requested calendar event could not be found.'), 404);
	}
	// if calendar event is not published, output error
	if ($calendar_event['published'] == 0)
	{
		output_error(lang('The requested calendar event is not currently published.'), 403);
	}
	// get all calendars that belong to this event
	$query = "SELECT

            calendar_id

        FROM calendar_events_calendars_xref

        WHERE calendar_event_id = ?";
	$result = db_q($query, array((string) $_GET['id'])) or output_error(lang('Query failed.'));
	$event_calendars = array();
	while ($row = mysqli_fetch_assoc($result))
	{
		$event_calendars[] = $row['calendar_id'];
	}
	// Is the event in a calendar this calendar event view page shows? An
	// event in no calendar is allowed on no such page: there is no query
	// then (an empty list would build "WHERE  AND", which fails).
	$calendar_condition = pg_calendar_event_view_calendar_condition($event_calendars);
	$allowed_in_view = false;
	if ($calendar_condition !== null)
	{
		$query = "SELECT calendar_id
            FROM calendar_event_views_calendars_xref
            WHERE
                " . $calendar_condition[0] . "
                AND (page_id = ?)";
		$result = db_q($query, array_merge($calendar_condition[1], array((string) $page_id))) or output_error(lang('Query failed.'));
		$allowed_in_view = (mysqli_num_rows($result) > 0);
	}
	// if calendar event is not allowed in this view, then output error. A
	// designed page carrying a calendar event widget answers with the
	// widget's own calendars.
	if (!$allowed_in_view
		&& !(function_exists('pg_sw_calendar_event_page_allows') && pg_sw_calendar_event_page_allows($page_id, (int) $_GET['id'])))
	{
		output_error(lang('The requested calendar event is not allowed in this calendar event view.'), 403);
	}
	// The repeat rule, and the dates removed from the calendar as EXDATE so a
	// subscribed calendar does not keep showing a cancelled occurrence.
	$output_recurrence_rule = pg_calendar_event_rrule($calendar_event);
	$removed_dates = pg_calendar_event_rrule_extra_dates($calendar_event);
	if ($output_recurrence_rule !== '')
	{
		$exception_result = db_q("SELECT DISTINCT recurrence_number FROM calendar_event_exceptions WHERE calendar_event_id = ?", array((string) $calendar_event['id'])) or output_error(lang('Query failed.'));
		while ($exception_row = mysqli_fetch_assoc($exception_result))
		{
			if (pg_calendar_event_exception_number_ok((string) $exception_row['recurrence_number'], $calendar_event['recurrence'], $calendar_event['total_recurrence_number']))
			{
				$removed_dates[] = pg_calendar_occurrence_date($calendar_event['start_date'], $calendar_event['recurrence_type'], $calendar_event['recurrence_month_type'], $calendar_event['recurrence_days'], (int) $exception_row['recurrence_number']);
			}
		}
	}
	// set content type and disposition headers for ICS
	header('Content-type: text/calendar; charset=UTF-8');
	header('Content-Disposition: attachment; filename="' . $calendar_event['id'] . $calendar_event['created_timestamp'] . '.ics"');
	// output calendar event data in ICS format
	$content = pg_calendar_event_ics($calendar_event, HOSTNAME, $page_name, $output_recurrence_rule, $removed_dates);
	// else output the page normally
	
}
else
{
	// if this page is appearing for an e-mail preview, then prepare values to pass to get_page_content()
	if (isset($_GET['email']) && $_GET['email'] == 'true')
	{
		$email_mode = true;
		// set the device type to desktop, because we don't send mobile versions in e-mail campaigns
		$device_type = 'desktop';
		// else this page is not appearing for an e-mail preview, so prepare values in a different way
		
	}
	else
	{
		$email_mode = false;
		// set the device type to the visitor's device type
		$device_type = $_SESSION['software']['device_type'];
	}
	// assume that the toolbar should not be outputted until we find out otherwise
	$toolbar = false;

	$get_access_cp = '';
	if(isset($_GET['edit'])){
		$get_access_cp = $_GET['edit'];
	}
	// if the user is logged in and $get_access_cp is not set to 'no' and the user has control panel access, then remember that the toolbar should be outputted
	if ((isset($user) == true) && ($get_access_cp != 'no') && (($user['role'] < 3) || (no_acl_check($user['id']) == true) || ($user['manage_calendars'] == true) || ($user['manage_forms'] == true) || ($user['manage_visitors'] == true) || ($user['manage_contacts'] == true) || ($user['manage_emails'] == true) || ($user['manage_ecommerce'] == true) || $user['manage_ecommerce_reports'] || !empty($user['manage_erp']) || !empty($user['manage_workspace']) || !empty($user['manage_packing']) || pg_waiting_user_is_staff($user) || (count(get_items_user_can_edit('ad_regions', $user['id'])) > 0)))
	{
		$toolbar = true;
	}
	// If the view page mode is edit,
	// and edit is not set to no in the query string
	// (e.g. body preview in create e-mail campaign, preview style, preview theme)
	// and the user has edit access to this page,
	// then leave view page mode set to edit.
	// A page built in the visual editor has no edit mode: its layout is
	// edited in the editor and its records by the pencils its widgets draw.
	// A session left in edit mode by a legacy page must not draw the legacy
	// dashed boxes on it.
	$pg_mode_visual = false;
	if (isset($_SESSION['software']['view_page_mode']) && ($_SESSION['software']['view_page_mode'] == 'edit') && function_exists('pg_page_is_visual_design'))
	{
		$_pg_mv_cols = function_exists('pg_multi_page_design_ready') && pg_multi_page_design_ready();
		$_pg_mv_row  = db_item("SELECT page_style" . ($_pg_mv_cols ? ", (page_tree_json <> '') AS has_tree" : ", 0 AS has_tree") . "
		                       FROM page WHERE page_id = '" . e((int)$page_id) . "' LIMIT 1");
		$pg_mode_visual = is_array($_pg_mv_row) && pg_page_is_visual_design(array(
			'page_style' => (int)$_pg_mv_row['page_style'],
			'has_tree'   => (int)$_pg_mv_row['has_tree'],
		));
	}
	if (isset($_SESSION['software']['view_page_mode']) && ($_SESSION['software']['view_page_mode'] == 'edit') && ($get_access_cp != 'no') && ($edit_access == true) && !$pg_mode_visual)
	{
		$view_page_mode = 'edit';
		// Otherwise use preview mode.
		
	}
	else
	{
		$view_page_mode = 'preview';
	}
	require_once (dirname(__FILE__) . '/get_page_content.php');
	// A running page experiment serves a visitor who joins the body of their
	// variant (includes/fn/experiments.php) and counts the view; the page
	// cache keeps that copy under the variant.
	$pg_experiment = function_exists('pg_experiment_serve') ? pg_experiment_serve($page_id, $view_page_mode, $email_mode) : null;
	$pg_link_session = pg_short_link_answer_waits() ? $_SESSION : null;
	$content = pg_page_drawing(function () use ($page_id, $view_page_mode, $email_mode, $toolbar, $device_type) {
		return get_page_content($page_id, '', '', $view_page_mode, $email_mode, array() , $toolbar, $device_type);
	});
	$rendered_html_page = true;
	// The product or record a short link leads to is there. What drawing the
	// page took from the session (a notice shown once) is given back: this
	// visitor sees the page at its own address.
	if (pg_short_link_answer_item() && ((int) http_response_code() < 400))
	{
		if ($pg_link_session !== null)
		{
			$_SESSION = $pg_link_session;
		}
		pg_short_link_answer_open();
	}
	// Answered here after all, so this is the visit.
	if ($pg_link_passes && (VISITOR_TRACKING == true) && !$pg_panel_preview && !$pg_popup_frame)
	{
		init_tracking();
	}
	// A page another page's experiment names as its goal counts for the
	// visitor's variant of that experiment; staff, the designer and Preview
	// never count.
	$pg_experiment_goal_here = function_exists('pg_experiment_goal') && (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') && !$email_mode
		&& ($view_page_mode !== 'edit') && empty($pg_panel_preview);
	// A prefetch may never be followed: the view and the goal are left to a
	// signed beacon the page posts once it is shown (added below, after the
	// page cache's copy is written), while the bucket is still drawn and sent.
	$pg_experiment_deferred = function_exists('pg_experiment_counts_deferred') && pg_experiment_counts_deferred(
		pg_request_is_prefetch($_SERVER),
		is_array($pg_experiment),
		$pg_experiment_goal_here && isset($_COOKIE[PG_EXPERIMENT_COOKIE]),
		defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '');
	if (!$pg_experiment_deferred && is_array($pg_experiment) && (($_SERVER['REQUEST_METHOD'] ?? '') !== 'HEAD')) {
		pg_experiment_count_view($pg_experiment['experiment_id'], $pg_experiment['variant_id']);
	}
	if (!$pg_experiment_deferred && $pg_experiment_goal_here) {
		pg_experiment_goal('page', array('page_id' => (int) $page_id));
	}
	// if the toolbar should be outputted, then output it
	if ($toolbar == true)
	{
		// A page without a style is an empty answer: whoever may edit it reads
		// why, and where the style is chosen. Before the toolbar, which goes
		// into the document this one brings.
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_no_design.php');
		$content = pg_page_no_design_inject($content, array(
			'page_id' => (int) $page_id,
			'page_folder' => (int) $folder_id,
			'title' => (trim((string) $page_title) !== '') ? $page_title : $page_name,
		), array(
			'toolbar' => $toolbar,
			'edit_access' => $edit_access,
			'email' => $email_mode,
			'style_id' => STYLE_ID,
			'role' => $user['role'],
		));

		$output_mobile_border_constraint = '';
		// if the device type is mobile then output mobile border constraint
		if ($device_type == 'mobile')
		{
			$output_mobile_border_constraint = '#mobile_border

                {

                    width: 340px !important;

                    margin-left: auto !important;

                    margin-right: auto !important;

                    float: none !important;

                }';
		}
		// SEO ring for this page, drawn to the left of the grid button. Built
		// before the CSS below so its rules can join the same <style>: the
		// toolbar is injected into the visitor's own theme and cannot rely on
		// a stylesheet of its own being there.
		require_once(dirname(__FILE__) . '/seo.php');

		$output_seo_toolbar = pg_seo_page_toolbar($page_id, STYLE_ID, $user);

		// The link to the AI agent guide, drawn before the collapse arrow.
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_button_box.php');

		// Set styling for grid mode and full screen buttons.
		$output_css = '
        <style>
		
			/* A row in the top-right corner, where editors look for it; the SEO
			   panel and the save/cancel pair open under it. Where a theme keeps
			   its account menu, cart or language switch in that corner, the
			   collapse arrow folds the box away so they stay reachable. No
			   transform here: it would become the containing block of the fixed
			   arrow and save/cancel pair inside it. */
			#software_pinegrap_button_container{
    			position: fixed;
				display:flex;
				flex-direction:row;
				overflow:hidden;
    			right: 0px;
    			top: 0px;
				height:50px;
    			z-index: 9999999;
    			width: auto;
			}
			/* The --pg-sp-* palette and its dark set come from the SEO block
			   (seo.php); the fallbacks keep the light box where it is absent. */
			#software_pinegrap_button_container:not(.collapsed){
				background: var(--pg-sp-bg, #fff);
    			border: 1px solid var(--pg-sp-border, #00000033);
				border-top: 0px;
    			border-right: 0px;
				border-radius: 0 0 0 3px;
			}
			.up_button,
        	.down_button{
				margin-bottom:0;
				margin-top: 6px;
				margin-left:auto;
				margin-right:7px;
        	    width: 32px;
				height: 40px;
				background: var(--pg-sp-bg, #fff) url("data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxNiIgaGVpZ2h0PSIxNiIgZmlsbD0iY3VycmVudENvbG9yIiBjbGFzcz0iYmkgYmktYXJyb3ctYmFyLWRvd24iIHZpZXdCb3g9IjAgMCAxNiAxNiI+DQogIDxwYXRoIGZpbGwtcnVsZT0iZXZlbm9kZCIgZmlsbD0iIzE5NzZkMiIgZD0iTTEgMy41YS41LjUgMCAwIDEgLjUtLjVoMTNhLjUuNSAwIDAgMSAwIDFoLTEzYS41LjUgMCAwIDEtLjUtLjV6TTggNmEuNS41IDAgMCAxIC41LjV2NS43OTNsMi4xNDYtMi4xNDdhLjUuNSAwIDAgMSAuNzA4LjcwOGwtMyAzYS41LjUgMCAwIDEtLjcwOCAwbC0zLTNhLjUuNSAwIDAgMSAuNzA4LS43MDhMNy41IDEyLjI5M1Y2LjVBLjUuNSAwIDAgMSA4IDZ6Ii8+DQo8L3N2Zz4NCg==") no-repeat center;
				border-radius: 0;
    			border:0;
				padding:0;
				padding-bottom:3px;
        	}

			.toggle_button_off,
			.toggle_button_on {
				margin-bottom:0;
				margin-top: 6px;
				margin-left:7px;
				margin-right:0px;
        	    width: 32px;
				height: 40px;
				background: var(--pg-sp-bg, #fff) url("data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxNiIgaGVpZ2h0PSIxNiIgZmlsbD0iY3VycmVudENvbG9yIiBjbGFzcz0iYmkgYmktcGVuY2lsLXNxdWFyZSIgdmlld0JveD0iMCAwIDE2IDE2Ij4NCiAgPHBhdGggZmlsbD0iI2MyMTg1YiIgZD0iTTE1LjUwMiAxLjk0YS41LjUgMCAwIDEgMCAuNzA2TDE0LjQ1OSAzLjY5bC0yLTJMMTMuNTAyLjY0NmEuNS41IDAgMCAxIC43MDcgMGwxLjI5MyAxLjI5M3ptLTEuNzUgMi40NTYtMi0yTDQuOTM5IDkuMjFhLjUuNSAwIDAgMC0uMTIxLjE5NmwtLjgwNSAyLjQxNGEuMjUuMjUgMCAwIDAgLjMxNi4zMTZsMi40MTQtLjgwNWEuNS41IDAgMCAwIC4xOTYtLjEybDYuODEzLTYuODE0eiIvPg0KICA8cGF0aCBmaWxsPSIjYzIxODViIiBmaWxsLXJ1bGU9ImV2ZW5vZGQiIGQ9Ik0xIDEzLjVBMS41IDEuNSAwIDAgMCAyLjUgMTVoMTFhMS41IDEuNSAwIDAgMCAxLjUtMS41di02YS41LjUgMCAwIDAtMSAwdjZhLjUuNSAwIDAgMS0uNS41aC0xMWEuNS41IDAgMCAxLS41LS41di0xMWEuNS41IDAgMCAxIC41LS41SDlhLjUuNSAwIDAgMCAwLTFIMi41QTEuNSAxLjUgMCAwIDAgMSAyLjV2MTF6Ii8+DQo8L3N2Zz4=") no-repeat center;
				border-radius: 0;
    			border:0;
				padding:0;
			}

			.toggle_button_on {
				background: var(--pg-sp-bg, #fff) url("data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxNiIgaGVpZ2h0PSIxNiIgZmlsbD0iY3VycmVudENvbG9yIiBjbGFzcz0iYmkgYmkteC1zcXVhcmUiIHZpZXdCb3g9IjAgMCAxNiAxNiI+DQogIDxwYXRoIGZpbGw9IiNjMjE4NWIiIGQ9Ik0xNCAxYTEgMSAwIDAgMSAxIDF2MTJhMSAxIDAgMCAxLTEgMUgyYTEgMSAwIDAgMS0xLTFWMmExIDEgMCAwIDEgMS0xaDEyek0yIDBhMiAyIDAgMCAwLTIgMnYxMmEyIDIgMCAwIDAgMiAyaDEyYTIgMiAwIDAgMCAyLTJWMmEyIDIgMCAwIDAtMi0ySDJ6Ii8+DQogIDxwYXRoIGZpbGw9IiNjMjE4NWIiIGQ9Ik00LjY0NiA0LjY0NmEuNS41IDAgMCAxIC43MDggMEw4IDcuMjkzbDIuNjQ2LTIuNjQ3YS41LjUgMCAwIDEgLjcwOC43MDhMOC43MDcgOGwyLjY0NyAyLjY0NmEuNS41IDAgMCAxLS43MDguNzA4TDggOC43MDdsLTIuNjQ2IDIuNjQ3YS41LjUgMCAwIDEtLjcwOC0uNzA4TDcuMjkzIDggNC42NDYgNS4zNTRhLjUuNSAwIDAgMSAwLS43MDh6Ii8+DQo8L3N2Zz4=") no-repeat center;
			}


			/* The pink icons are 2.8:1 on the dark box; a lighter pink there. */
			#software_pinegrap_button_container.pg_seo_tb_dark .toggle_button_off{
				background-image: url("data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxNiIgaGVpZ2h0PSIxNiIgZmlsbD0iY3VycmVudENvbG9yIiBjbGFzcz0iYmkgYmktcGVuY2lsLXNxdWFyZSIgdmlld0JveD0iMCAwIDE2IDE2Ij4NCiAgPHBhdGggZmlsbD0iI2YwNjI5MiIgZD0iTTE1LjUwMiAxLjk0YS41LjUgMCAwIDEgMCAuNzA2TDE0LjQ1OSAzLjY5bC0yLTJMMTMuNTAyLjY0NmEuNS41IDAgMCAxIC43MDcgMGwxLjI5MyAxLjI5M3ptLTEuNzUgMi40NTYtMi0yTDQuOTM5IDkuMjFhLjUuNSAwIDAgMC0uMTIxLjE5NmwtLjgwNSAyLjQxNGEuMjUuMjUgMCAwIDAgLjMxNi4zMTZsMi40MTQtLjgwNWEuNS41IDAgMCAwIC4xOTYtLjEybDYuODEzLTYuODE0eiIvPg0KICA8cGF0aCBmaWxsPSIjZjA2MjkyIiBmaWxsLXJ1bGU9ImV2ZW5vZGQiIGQ9Ik0xIDEzLjVBMS41IDEuNSAwIDAgMCAyLjUgMTVoMTFhMS41IDEuNSAwIDAgMCAxLjUtMS41di02YS41LjUgMCAwIDAtMSAwdjZhLjUuNSAwIDAgMS0uNS41aC0xMWEuNS41IDAgMCAxLS41LS41di0xMWEuNS41IDAgMCAxIC41LS41SDlhLjUuNSAwIDAgMCAwLTFIMi41QTEuNSAxLjUgMCAwIDAgMSAyLjV2MTF6Ii8+DQo8L3N2Zz4=");
			}
			#software_pinegrap_button_container.pg_seo_tb_dark .toggle_button_on{
				background-image: url("data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxNiIgaGVpZ2h0PSIxNiIgZmlsbD0iY3VycmVudENvbG9yIiBjbGFzcz0iYmkgYmkteC1zcXVhcmUiIHZpZXdCb3g9IjAgMCAxNiAxNiI+DQogIDxwYXRoIGZpbGw9IiNmMDYyOTIiIGQ9Ik0xNCAxYTEgMSAwIDAgMSAxIDF2MTJhMSAxIDAgMCAxLTEgMUgyYTEgMSAwIDAgMS0xLTFWMmExIDEgMCAwIDEgMS0xaDEyek0yIDBhMiAyIDAgMCAwLTIgMnYxMmEyIDIgMCAwIDAgMiAyaDEyYTIgMiAwIDAgMCAyLTJWMmEyIDIgMCAwIDAtMi0ySDJ6Ii8+DQogIDxwYXRoIGZpbGw9IiNmMDYyOTIiIGQ9Ik00LjY0NiA0LjY0NmEuNS41IDAgMCAxIC43MDggMEw4IDcuMjkzbDIuNjQ2LTIuNjQ3YS41LjUgMCAwIDEgLjcwOC43MDhMOC43MDcgOGwyLjY0NyAyLjY0NmEuNS41IDAgMCAxLS43MDguNzA4TDggOC43MDdsLTIuNjQ2IDIuNjQ3YS41LjUgMCAwIDEtLjcwOC0uNzA4TDcuMjkzIDggNC42NDYgNS4zNTRhLjUuNSAwIDAgMSAwLS43MDh6Ii8+DQo8L3N2Zz4=");
			}

			.grid_toggle_button_vh{
				height: 28px;
				padding-left: .25rem;
				padding-right: .25rem;
				margin-top: auto;
				margin-bottom: auto;
				border-right: 1px solid var(--pg-sp-border, #00000033);
			}



			#software_pinegrap_button_container.collapsed .up_button,
			#software_pinegrap_button_container.collapsed .down_button,
			#software_pinegrap_button_container.collapsed .toggle_button_off,
			#software_pinegrap_button_container.collapsed .toggle_button_on,
			#software_pinegrap_button_container.collapsed .grid_toggle_button_vh{
				display:none;
			}

			/* Under the box, beside the arrow. */
			#software_inline_editing_buttons{			
				display: inline-flex;
				position: fixed;

				border: 1px solid #00000033;
    			border-radius: 3px;
    			overflow: hidden;
    			right: 35px;
				top: 46px;
				transition: right .3s ease;
			}

			#software_pinegrap_button_container.collapsed #software_inline_editing_buttons{
				right: 1px;
				transition: right .3s ease;
				top: 68px;
			}

			#software_inline_editing_save_button,
			#software_inline_editing_cancel_button{
				width:25px;
				height:30px;
				display:block;
				cursor: pointer;
				border-radius: 0;
    			border:0;
				margin:0;
				padding:0;
			}
			#software_inline_editing_save_button{
				background: url("data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxNiIgaGVpZ2h0PSIxNiIgZmlsbD0iY3VycmVudENvbG9yIiBjbGFzcz0iYmkgYmktY2hlY2siIHZpZXdCb3g9IjAgMCAxNiAxNiI+DQogIDxwYXRoIGZpbGw9IiMxZjlkMDAiIGQ9Ik0xMC45NyA0Ljk3YS43NS43NSAwIDAgMSAxLjA3IDEuMDVsLTMuOTkgNC45OWEuNzUuNzUgMCAwIDEtMS4wOC4wMkw0LjMyNCA4LjM4NGEuNzUuNzUgMCAxIDEgMS4wNi0xLjA2bDIuMDk0IDIuMDkzIDMuNDczLTQuNDI1YS4yNjcuMjY3IDAgMCAxIC4wMi0uMDIyeiIvPg0KPC9zdmc+") no-repeat center, linear-gradient(45deg, #ecffe0, #f1fff4);
    			background-size: 110%;			
			}
			#software_inline_editing_cancel_button {
				background: url("data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxNiIgaGVpZ2h0PSIxNiIgZmlsbD0iY3VycmVudENvbG9yIiBjbGFzcz0iYmkgYmktcmVwbHkiIHZpZXdCb3g9IjAgMCAxNiAxNiI+DQogIDxwYXRoIGZpbGw9IiNmZjAwMDAiIGQ9Ik02LjU5OCA1LjAxM2EuMTQ0LjE0NCAwIDAgMSAuMjAyLjEzNFY2LjNhLjUuNSAwIDAgMCAuNS41Yy42NjcgMCAyLjAxMy4wMDUgMy4zLjgyMi45ODQuNjI0IDEuOTkgMS43NiAyLjU5NSAzLjg3Ni0xLjAyLS45ODMtMi4xODUtMS41MTYtMy4yMDUtMS43OTlhOC43NCA4Ljc0IDAgMCAwLTEuOTIxLS4zMDYgNy40MDQgNy40MDQgMCAwIDAtLjc5OC4wMDhoLS4wMTNsLS4wMDUuMDAxaC0uMDAxTDcuMyA5LjlsLS4wNS0uNDk4YS41LjUgMCAwIDAtLjQ1LjQ5OHYxLjE1M2MwIC4xMDgtLjExLjE3Ni0uMjAyLjEzNEwyLjYxNCA4LjI1NGEuNTAzLjUwMyAwIDAgMC0uMDQyLS4wMjguMTQ3LjE0NyAwIDAgMSAwLS4yNTIuNDk5LjQ5OSAwIDAgMCAuMDQyLS4wMjhsMy45ODQtMi45MzN6TTcuOCAxMC4zODZjLjA2OCAwIC4xNDMuMDAzLjIyMy4wMDYuNDM0LjAyIDEuMDM0LjA4NiAxLjcuMjcxIDEuMzI2LjM2OCAyLjg5NiAxLjIwMiAzLjk0IDMuMDhhLjUuNSAwIDAgMCAuOTMzLS4zMDVjLS40NjQtMy43MS0xLjg4Ni01LjY2Mi0zLjQ2LTYuNjYtMS4yNDUtLjc5LTIuNTI3LS45NDItMy4zMzYtLjk3MXYtLjY2YTEuMTQ0IDEuMTQ0IDAgMCAwLTEuNzY3LS45NmwtMy45OTQgMi45NGExLjE0NyAxLjE0NyAwIDAgMCAwIDEuOTQ2bDMuOTk0IDIuOTRhMS4xNDQgMS4xNDQgMCAwIDAgMS43NjctLjk2di0uNjY3eiIvPg0KPC9zdmc+") no-repeat center, linear-gradient(45deg, #ffeaea, #ffdddd);
				background-size: 70%;
			}


			/* Fixed at the corner under the box, and all that is left of it once
			   collapsed: pointing up (open) or down (collapsed). */
			#softwareminimizebuttons{
				padding: 0;
				right: 0px;
				top: 49px;
				position: fixed;
				height: 18px;
				width: 18px;
				z-index: 99999999;
				background: var(--pg-sp-bg, #fff);
				color: #898989;
				border-radius: 3px;
				line-height: 16px;
				transform: rotate(90deg);
				transition: all .3s ease;
				border: 1px solid var(--pg-sp-border, #00000033);
			}
			#softwareminimizebuttons.active{
				transform: rotate(-90deg);
				border-right: 0;
    			border-bottom: 0;
				border-radius: 0;
				border-top-left-radius: 3px;
			}
			/* A finger needs 24 px: the arrow grows on touch screens and the
			   folded save/cancel pair moves down below it. */
			@media (pointer: coarse) {
				#softwareminimizebuttons {
					width: 24px;
					height: 24px;
					line-height: 22px;
				}
				#software_pinegrap_button_container.collapsed #software_inline_editing_buttons {
					top: 76px;
				}
			}
			.software_pinegrap_inline_edit_button {
				cursor: pointer !important;
				background: #000;
				color: #fff;
				position: absolute !important;
				display: block !important;
				text-decoration: none !important;
				z-index: 99999998 !important;
				height: 20px !important;
				width: 20px !important;
				line-height: normal !important;
				padding: 4px !important;
				border-radius: 3px !important;
				margin: 2px 3px 27px 2px !important;
			}
			/* While a dialog of the text editor is open (its backdrop is at
			   10000) the editing buttons of the page go under it. */
			body.cke_dialog_open .software_pinegrap_inline_edit_button,
			body.cke_dialog_open #software_pinegrap_button_container,
			body.cke_dialog_open #software_seo_panel {
				z-index: 9998 !important;
			}
			/* The drop-downs of the editor stand above the buttons and its dialog. */
			.cke_panel{
				z-index: 100000000 !important;
			}
			.software_pinegrap_inline_edit_button .bi {
				position: absolute;
    			left: 50%;
    			top: 50%;
    			transform: translate(-50%,-50%);
			}
			
			.software_pinegrap_inline_edit_button:hover,
			.software_pinegrap_inline_edit_button:active,
			.software_pinegrap_inline_edit_button:focus{
				color:#fff !important;
			}
			/*System*/
			.software_pinegrap_inline_edit_button.system{
				background: #000;
			}
			/*Forms*/
			.software_pinegrap_inline_edit_button.forms{
				background: #805FA7;
			}
			/*Design*/
			.software_pinegrap_inline_edit_button.design{
				background: #c2185b;
			}
			/*Ecommerce*/
			.software_pinegrap_inline_edit_button.ecommerce{
				background: #689f38;
			}
			/*ADs*/
			.software_pinegrap_inline_edit_button.ads{
				background: #d32f2f;
			}
			/*Calendar*/
			.software_pinegrap_inline_edit_button.calendar{
				background: #5d4037;
			}
			/*Page*/
			.software_pinegrap_inline_edit_button.page,
			.software_pinegrap_inline_edit_button.page_region{
				background: #1976d2;
			}
			/*Menu item edit button offset to avoid overlap with menu-level edit button*/
			.software_menu .software_pinegrap_inline_edit_button {
				right: 0;
			}
            ' . $output_mobile_border_constraint . '
            ' . $output_seo_toolbar['css'] . '
            ' . pg_site_box_guide_css() . '
        </style>
                ';
		// We are using stristr instead of mb_stristr because mb_stristr requires PHP 5.2,
		// and we still have some sites on PHP 5.1 (probably won't cause any utf-8 issue).
		// if </head> is in the HTML, place CSS before </head>
		if (stristr($content, '</head>'))
		{
			$content = preg_replace('/<\/head>/i', pg_regex_replacement($output_css) . '</head>', $content);
			// else if </body> is in the HTML, place CSS before </body>
			
		}
		elseif (stristr($content, '</body>'))
		{
			$content = preg_replace('/<\/body>/i', pg_regex_replacement($output_css) . '</body>', $content);
			// else if </html> is in the HTML, place CSS before </html>
			
		}
		elseif (stristr($content, '</html>'))
		{
			$content = preg_replace('/<\/html>/i', pg_regex_replacement($output_css) . '</html>', $content);
			// else HTML does not contain </head>, </body>, or </html>, so just place CSS at the end of the content
			
		}
		else
		{
			$content .= $output_css;
		}
		// If the toolbar was expanded on the last page visit, then prepare it to
		// be expanded by default.
		//
		// frontend.src.js posts this flag to api.php the moment the bar is
		// opened or closed, on every front-end page. It used to be read only
		// while a theme preview was running, and later sent only on
		// beforeunload, which Chromium refuses for a synchronous request, so
		// the bar opened closed again on the next page.
		//
		// The iframe below carries color-scheme: light like the bar's root
		// (toolbar.php): a frame whose element and document differ in scheme
		// is painted on an opaque canvas, which hid a dark site's page under
		// a grey-white layer whenever the bar was open.
		if (isset($_SESSION['software']['toolbar_enabled']) && ($_SESSION['software']['toolbar_enabled'] == true))
		{
			$fullscreen_toggle = "up_button";
			$fullscreen_toggle_title = lang('Activate Fullscreen Mode') . " (Ctrl+D | &#8984;+D)";
			// Otherwise the toolbar was collapsed on the last page visit, so
			// prepare it to be collapsed by default.

		}
		else
		{
			$fullscreen_toggle = "down_button";
			$fullscreen_toggle_title = lang('Deactivate Fullscreen Mode') . " (Ctrl+D | &#8984;+D)";
		}
		// Is this page built with the Visual Page Editor?
		//
		// The old edit-mode toggle exists to reveal pregion / cregion boxes on
		// a page assembled from a custom layout. A visual design has no such
		// regions — its whole body IS the tree — so the toggle switches on a
		// mode with nothing in it, which reads as broken. Those pages get a
		// button that opens the editor instead.
		//
		// The toggle is not deleted, only skipped here: every custom-layout
		// page still needs it, and that is most of the sites running this.
		$pg_is_visual_page = false;
		if (function_exists('pg_page_is_visual_design')) {
			$_pg_vp_cols = function_exists('pg_multi_page_design_ready') && pg_multi_page_design_ready();
			$_pg_vp_row  = db_item("SELECT page_style" . ($_pg_vp_cols ? ", (page_tree_json <> '') AS has_tree" : ", 0 AS has_tree") . "
			                       FROM page WHERE page_id = '" . e((int)$page_id) . "' LIMIT 1");
			if (is_array($_pg_vp_row)) {
				$pg_is_visual_page = pg_page_is_visual_design(array(
					'page_style' => (int)$_pg_vp_row['page_style'],
					'has_tree'   => (int)$_pg_vp_row['has_tree'],
				));
			}
		}

		// If user has edit access to this page, then output grid button. A
		// user who gets the toolbar without edit access to this page gets no
		// button, and the toolbar markup below still reads the variable.
		$output_grid_button = '';
		if (($edit_access == true) && $pg_is_visual_page)
		{
			// One button, one destination: the page opens in the editor on its
			// own tab. Which roles may open it, and what they may change once
			// there, is decided by the editor (includes/designer_access.php).
			$_pg_vp_url = function_exists('pg_page_edit_url')
				? pg_page_edit_url(array('page_id' => (int)$page_id, 'page_style' => (int)$_pg_vp_row['page_style'], 'has_tree' => 1))
				: ('edit_system_style.php?page=' . (int)$page_id);
			$_pg_vp_url .= (strpos($_pg_vp_url, '?') === false ? '?' : '&')
			            . 'send_to=' . urlencode(get_request_uri());
			$output_grid_button = '
			<button type="button" class="toggle_button_off" id="pg_visual_edit" title="' . lang('Edit in the Page Design Studio') . ' (Ctrl+E | &#8984;+E)" onclick="javascript:window.location.href=\'' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . $_pg_vp_url) . '\'"><span class="bi bi-pencil-square"></span></button>
			<span class="grid_toggle_button_vh"></span>
			';
		}
		else if ($edit_access == true)
		{
			// if view page mode is set to preview, then set change mode value to edit
			if ($view_page_mode == 'preview')
			{
				$output_update_view_page_mode = 'edit';
				$output_button_class = 'toggle_button_off';
				$output_toogle_title = lang('Activate Edit Mode') . ' (Ctrl+E | &#8984;+E)';
				// else view page mode is set to edit, so set change mode value to preview
				
			}
			else
			{
				$output_update_view_page_mode = 'preview';
				$output_button_class = 'toggle_button_on';
				$output_toogle_title = lang('Deactivate Edit Mode') . ' (Ctrl+E | &#8984;+E)';
			}
			// output the grid button
			$output_grid_button = '
			<button type="button" class="' . $output_button_class . '" type="button" id="grid_toggle" title="' . $output_toogle_title . '" onclick="javascript:window.location.href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/update_view_page_mode.php?mode=' . $output_update_view_page_mode . '&amp;send_to=' . h(escape_javascript(urlencode(REQUEST_URL))) . '\'"></button>
			<span class="grid_toggle_button_vh"></span>
			';
		}

		
		// prepare to add toolbar and buttons below toolbar
		//
		// The open bar covers the whole window, its menus and panels included,
		// so it stands above the site's cookie notice (pg_consent.css,
		// 2147483000), which otherwise lay over the main menu, the account
		// menu and the page panel. The notice is back once the bar is shut.
		$output_toolbar = '
			<iframe id="software_toolbar" scrolling="no" src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/toolbar.php?page_id=' . $page_id . '&amp;style_id=' . STYLE_ID . '&amp;send_to=' . h(urlencode(REQUEST_URL)) . '" style="position: fixed; top: 0; right: 0; left: 0; z-index: 2147483100; padding: 0; margin: 0; width: 100%; display: none; color-scheme: light;" frameborder="0"></iframe>
            <div id="software_pinegrap_button_container" role="toolbar" aria-label="' . h(lang('Page editing controls')) . '">
				' . $output_seo_toolbar['button'] . '
				' . $output_grid_button . '
				<button type="button" class="' . $fullscreen_toggle . '" id="software_fullscreen_toggle" title="' . $fullscreen_toggle_title . '" ></button>
				' . pg_site_box_guide_html(pg_agent_guide_url()) . '
                
				<button type="button" id="softwareminimizebuttons" title="' . lang('show or hide buttons') . '" >
					<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-caret-right" viewBox="0 0 16 16">
						<path d="M6 12.796V3.204L11.481 8 6 12.796zm.659.753 5.48-4.796a1 1 0 0 0 0-1.506L6.66 2.451C6.011 1.885 5 2.345 5 3.204v9.592a1 1 0 0 0 1.659.753z"/>
			  		</svg>
				</button>
                
		   		<script>
            		var button_container = document.querySelector("#software_pinegrap_button_container"); 
					var toggle_softwareminimizebuttons = document.querySelector("#softwareminimizebuttons"); 

					// Reads a kept value, or keeps one when it is given. Reading
					// sessionStorage itself throws where the browser refuses storage,
					// writing throws where it is full; a value given on this page is
					// then still known until the page is left.
					var control_buttons_kept = {};

					function control_buttons_storage(key, value) {
						if (value !== undefined) {
							control_buttons_kept[key] = String(value);
							try {
								sessionStorage.setItem(key, control_buttons_kept[key]);
							} catch (e) {}
						} else if (!(key in control_buttons_kept)) {
							try {
								return sessionStorage.getItem(key);
							} catch (e) {
								return null;
							}
						}

						return control_buttons_kept[key];
					}

					// Shown unless the operator has said otherwise, and then it
					// stays said. There used to be a rule here that forced the
					// buttons back on once sixty seconds had passed since the
					// last change - it ran on every page load, so hiding them
					// could not outlive a minute of browsing.
					function toggle_control_buttons(update = false){
						var state = control_buttons_storage("toggle_control_buttons");

						// No choice yet: open at every width. A phone used to
						// start with the box folded to its arrow, which left
						// the way into the toolbar hidden on every new tab.
						// The default is not stored.
						if (state !== "show" && state !== "hide") {
							state = "show";
						}

						if (update === true) {
							state = (state === "show") ? "hide" : "show";
							control_buttons_storage("toggle_control_buttons", state);
							control_buttons_storage("toggle_control_buttons_time", Math.floor(Date.now() / 1000));
						}

						toggle_softwareminimizebuttons.classList.toggle("active", state === "show");
						toggle_softwareminimizebuttons.setAttribute("aria-expanded", (state === "show") ? "true" : "false");
						button_container.classList.toggle("collapsed", state !== "show");
					}
					toggle_control_buttons();	

					// Dressed like the site page it sits on, so a dark box does
					// not stand out on a light page or the other way round:
					// data-bs-theme on <html>, then on <body>; otherwise the
					// root color-scheme, where "light dark" follows the machine.
					var page_dark_query = window.matchMedia("(prefers-color-scheme: dark)");

					function page_is_dark() {
						var nodes = [document.documentElement, document.body];

						for (var i = 0; i < nodes.length; i++) {
							var theme = nodes[i] ? nodes[i].getAttribute("data-bs-theme") : null;

							if (theme === "dark" || theme === "light") {
								return theme === "dark";
							}
						}

						var scheme = (getComputedStyle(document.documentElement).colorScheme || "").split(/\s+/);

						if (scheme.indexOf("dark") === -1) {
							return false;
						}

						return (scheme.indexOf("light") === -1) || page_dark_query.matches;
					}

					function dress_control_buttons() {
						button_container.classList.toggle("pg_seo_tb_dark", page_is_dark());
					}

					dress_control_buttons();

					// Themes switch their scheme at runtime (pg_theme_switcher.js
					// sets data-bs-theme on <html>), and "light dark" follows the
					// machine, so both are watched.
					if (window.MutationObserver) {
						var page_theme_observer = new MutationObserver(dress_control_buttons);
						var page_theme_options = {attributes: true, attributeFilter: ["data-bs-theme", "class", "style"]};

						page_theme_observer.observe(document.documentElement, page_theme_options);
						if (document.body) {
							page_theme_observer.observe(document.body, page_theme_options);
						}
					}

					if (page_dark_query.addEventListener) {
						page_dark_query.addEventListener("change", dress_control_buttons);
					} else if (page_dark_query.addListener) {
						page_dark_query.addListener(dress_control_buttons);
					}
					
					toggle_softwareminimizebuttons.onclick = function() {
						toggle_control_buttons(update = true);
					};

					// SEO panel. The panel markup follows this script - it is a
					// sibling of the button container, not a child - so it does
					// not exist yet while this runs. Every handler therefore
					// looks the panel up when it fires rather than closing over
					// a reference resolved now.
					//
					// The button itself is only emitted once the score columns
					// exist, so on an installation that has not run the upgrade
					// there is nothing here to bind at all.
					var seo_toggle = document.querySelector("#software_seo_toggle");

					function seo_panel_set(hidden) {
						var seo_panel = document.querySelector("#software_seo_panel");

						if (seo_panel) {
							seo_panel.hidden = (hidden === null) ? !seo_panel.hidden : hidden;
						}
					}

					if (seo_toggle) {

						seo_toggle.onclick = function () {
							seo_panel_set(null);
						};

						document.addEventListener("click", function (event) {
							if (event.target.closest && event.target.closest("#software_seo_close")) {
								seo_panel_set(true);
							}
						});

						// Collapsing the button bar takes the panel with it,
						// otherwise it is left floating with nothing to close it.
						toggle_softwareminimizebuttons.addEventListener("click", function () {
							seo_panel_set(true);
						});
					}
				</script>
			</div>' . $output_seo_toolbar['panel'];
		
		// Once, after the page's own body tag (else its html tag, else at the
		// start); a "<body" inside a script or a comment is not the tag. The
		// SEO panel carries real page content, so the helper escapes "$1" and
		// backslashes in it (pg_regex_replacement()).
		$content = pg_insert_after_open_tag($content, $output_toolbar);
		// else, if the user is at least a designer, and if they are editing a theme, then prepare the document
		
	}
	elseif ((isset($user) == true) && ($user['role'] < 2) && (isset($_GET['edit_theme']) && $_GET['edit_theme'] == 'true'))
	{
		// disable all links in the content
		$content = disable_links_in_content($content);
		// theme_id is a key of the theme designer session; anything that is
		// not a plain value (an array from theme_id[]=) cannot be one.
		$theme_id = (isset($_GET['theme_id']) && is_scalar($_GET['theme_id'])) ? (string) $_GET['theme_id'] : '';
		$code = (string) ($_SESSION['software']['theme_designer'][$theme_id]['code'] ?? '');
		// if the device type is mobile then output mobile border constraint
		if ($device_type == 'mobile')
		{
			$code .= '#mobile_border

                {

                    width: 340px !important;

                    margin-left: auto !important;

                    margin-right: auto !important;

                    float: none !important;

                }';
		}
		// Replace path placeholders in CSS.
		$code = preg_replace('/{path}/i', pg_regex_replacement(PATH), $code);
		// Replace software directory placeholders.
		$code = preg_replace('/{software_directory}/i', pg_regex_replacement(SOFTWARE_DIRECTORY), $code);
		// put the code that is in the session into the document's head tag
		$content = preg_replace('/(<\/head>)/i', pg_regex_replacement('<style type="text/css">' . pg_style_tag_css($code) . '</style>') . '$1', $content);
	}
}
// Stamp local assets with their last-modified time on the way out.
//
// Done here, at the single point where the assembled page leaves, rather than
// in the markup: the stored content keeps saying src="{path}avatar-1.png" and
// the version is a property of the response, not of the page. Nothing to
// maintain, and no stale version left behind in the database when a file is
// replaced.
// Languages: the alternates of the page, and on a page drawn in another
// language the language attributes and the directory prefix on every link
// to a page (includes/fn/translate.php). Before the asset stamp, so a link
// it rewrites is stamped like any other.
// A kept feed went through both before it was kept.
if (function_exists('pg_tr_finalize') && empty($pg_feed_kept)) {
	$content = pg_tr_finalize($content);
}

if (function_exists('pg_version_assets') && empty($pg_feed_kept)) {
	$content = pg_version_assets($content);
}

// A lesson page without a "Mark as done" block and a classroom page without
// any course block get the standard one, for the member the gate let in
// (includes/fn/course_blocks.php). Here the whole page is drawn, so a block in
// a shared region is seen. Not in an e-mail, nor where the page is edited.
if ($rendered_html_page && empty($email_mode) && ($view_page_mode !== 'edit') && function_exists('pg_course_page_part')) {
	$pg_course_part = pg_course_page_part($page_id);

	if ($pg_course_part !== null) {
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/course_blocks.php');
		$content = pg_course_standard_blocks($content, $page_id, $pg_course_part);
	}
}

// The notice a closed lesson left for its classroom page, shown once
// (includes/fn/courses.php); it marks the page as drawn for this member alone.
if (function_exists('pg_course_notice_inject') && $rendered_html_page) {
	$content = pg_course_notice_inject($content, $page_id);
}

// A record that is not live, drawn for staff who may edit it
// (pg_sw_record_staff_preview()): the strip that says so, noindex and no
// cache. Before the page cache, which then neither keeps nor serves it.
if (function_exists('pg_sw_record_staff_preview_inject') && $rendered_html_page) {
	$content = pg_sw_record_staff_preview_inject($content);
}

// The real-user speed beacon (includes/fn/page_vitals.php): only on the page a
// visitor sees, never to staff (also while they act as a customer: the beacon
// itself opens no session), the panel's preview or a background render.
// Before the page cache, so the stored copy measures its visits too.
if (function_exists('pg_vitals_beacon_inject')) {
	$content = pg_vitals_beacon_inject($content, $page_id, array(
		'rendered_html_page' => $rendered_html_page,
		'toolbar' => $toolbar,
		'panel_preview' => $pg_panel_preview,
		'background' => pg_seo_rendering(),
		'staff' => (isset($user) && is_array($user) && ((int) $user['role'] < 3))
			|| pg_consent_staff_session($_SESSION['software'] ?? null),
	));
}

// The clicks and scroll depth script (includes/fn/page_clicks.php): with the
// switch on, only on a public page a visitor who is not signed in sees.
// Beside the speed beacon, whose request carries its figures too.
if (function_exists('pg_clicks_beacon_inject')) {
	$content = pg_clicks_beacon_inject($content, $page_id, array(
		'rendered_html_page' => $rendered_html_page,
		'toolbar' => $toolbar,
		'panel_preview' => $pg_panel_preview,
		'background' => pg_seo_rendering(),
		'staff' => isset($user) && is_array($user) && ((int) $user['role'] < 3),
		'signed_in' => (bool) USER_LOGGED_IN,
		'public' => ($access_control_type == 'public'),
		'page_type' => (string) $page_type,
	));
}

// A page experiment whose goal is a click on a marked element carries the
// script that posts the click; before the page cache, so the copy has it too.
if (function_exists('pg_experiment_click_script_for_served') && $rendered_html_page && !$toolbar) {
	$content = pg_experiment_click_script_for_served($content);
}

// While the page cache is on: a page drawn the same for every anonymous
// visitor goes out with shared-cache headers, no cookie and no session token;
// any other answer says why it was not (includes/fn/page_cache.php).
if (function_exists('pg_page_cache_apply')) {
	$content = pg_page_cache_apply($content, array(
		'rendered_html_page' => $rendered_html_page,
		'toolbar' => $toolbar,
		'access_control_type' => $access_control_type,
		'page_id' => $page_id,
		'page_name' => $pg_page_stored_name,
		'page_type' => (string) $page_type,
	));
}

// The name this view and visit are counted on: a public record's own
// address, the one its canonical link prints, else the page that drew it
// (includes/fn/visitor_record_landing.php). The page cache's beacon carries
// the same name, so a view answered from the copy counts alike.
$pg_visitor_page_name = $page_name;
if (VISITOR_TRACKING && !$pg_panel_preview) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_record_landing.php');
	$pg_visitor_page_name = pg_visitor_record_landing_name($page_name,
		pg_visitor_record_landing($page_id, $page_name, (string) $page_type, ($access_control_type == 'public')),
		PATH);
}

// The page cache's own copy, for the router to answer the next anonymous
// visit with: only a page the gate above found cacheable, asked for by its
// own address (includes/fn/page_cache.php). The part after the name is part
// of that address only when the page's item lookup used it, the answer
// get_page_content() gave on whether the segment is missing: a widget read
// it, or a classic catalog page takes its item from it. A classic form list
// address draws its item view page, whose stored name is not the address's,
// so that address is kept as asked.
if (function_exists('pg_page_cache_store_page')) {
	$pg_page_cache_segment = function_exists('pg_sw_request_segment') ? pg_sw_request_segment() : '';
	pg_page_cache_store_page($content, $page_id, $pg_visitor_page_name,
		defined('PRETTY_URL_PATH') ? '' : $pg_page_stored_name,
		($pg_page_cache_segment !== '') && function_exists('pg_sw_unread_segment_missing')
			&& !pg_sw_unread_segment_missing($pg_page_cache_segment, pg_sw_segment_read(), (string) $page_type));
}

// A prefetched page whose experiment counts were left out while drawing
// carries their beacon; the page cache's copy above has only its own.
if (!empty($pg_experiment_deferred)) {
	$pg_experiment_beacon = pg_page_cache_beacon_payload(pg_experiment_prefetch_beacon_view($page_id,
		is_array($pg_experiment) ? $pg_experiment : null));
	$content = pg_page_cache_beacon_inject($content, $pg_experiment_beacon,
		pg_page_cache_beacon_sign($pg_experiment_beacon, (string) ENCRYPTION_KEY),
		PATH . SOFTWARE_DIRECTORY . '/page_view.php');
}

// A feed built now is kept for the next readers, when each of them gets the
// same one (includes/fn/page_cache.php).
if (!empty($pg_feed_built)) {
	pg_page_cache_feed_store($content, isset($pg_feed_newest) ? $pg_feed_newest : null, $page_id, $pg_page_stored_name,
		$access_control_type, !empty($_pg_rss_list));
}
elseif (!empty($pg_feed_kept)) {
	header('X-Pinegrap-Cache: hit');
}

// A feed answered to a reader who is not signed in carries its validators,
// and a reader that sends them back unchanged gets 304 with no body.
if (isset($pg_feed_newest)) {
	$content = pg_feed_conditional_answer($content, $pg_feed_newest);
}

// A save that did not take every answer says so on the page it leads to,
// put in after the page cache took its copy.
if (isset($_SESSION['software']['form_refused_sentence'])) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_refused_answers.php');
	$content = pg_form_refused_said($content);
}

echo $content;
// A record a designed record page showed (form_item_view) counts one view on
// that page, as the legacy form item view counts - but not for crawlers,
// scripts or other Pinegrap installations, and only for a GET. Outside the
// visitor tracking switch, like the legacy counter. Background renders (the
// search index, the SEO pass, the canvas preview, e-mails) never reach this
// point, so they never count.
$pg_record_view = pg_sw_record_view_seen();
if ($pg_record_view && pg_sw_should_count_record_view($pg_record_view, isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : '', pg_request_is_automated())) {
	pg_sfv_count_view($pg_record_view['form_id'], $pg_record_view['page_id']);
}
// Remember which page this was, for the performance monitor. It runs at
// shutdown, after this file has finished, and binds its measurement to the
// record the SEO score keeps. Outside the visitor tracking switch on purpose:
// the two features are unrelated and turning statistics off should not take
// the speed half of the score with it.
//
// Not while the toolbar is being drawn. That render carries the editing
// wrappers and the toolbar itself, so it is measurably heavier than what a
// visitor gets, and an operator working on one page would otherwise push
// thirty of those measurements into it and score the page slow on traffic no
// visitor produced.
//
// The flag is set as well as the page id, because the catalogue item was
// registered from inside the render by pg_track_content(), which has no idea
// who is looking. Without it an operator reloading a product page through the
// toolbar would keep landing in that product's measurements.
if (($rendered_html_page == true) && ($toolbar == false)) {
	pg_measurable_render(true);
	pg_rendered_page($page_id);
}
// if visitor tracking is on, and this is not the panel's own preview
if ((VISITOR_TRACKING == true) && !$pg_panel_preview && !$pg_popup_frame)
{
	update_visitor_page_data($pg_visitor_page_name, $page_id);
}
// If this is a private page, then log access so admins can keep track of users accessing private
// content.  We wait until now to log, for performance reasons, so that the page content will
// be shown as soon as possible and then the logging can be completed after that.
if ($access_control_type == 'private')
{
	log_activity(pg_log_lang(array('string' => 'User viewed private page.')) . "\n" . "\n" . URL_SCHEME . HOSTNAME . REQUEST_URL);
}
