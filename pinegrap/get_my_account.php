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

function get_my_account($properties) {

    pg_widget_load('account');

    $page_id = $properties['page_id'];

    // Everything below reads the USER_* constants that initialize_user() defines
    // only for a signed-in session (USER_START_PAGE_ID, USER_TIMEZONE, and
    // USER_MEMBER_ID / USER_EXPIRATION_DATE in the templates). get_page.php sends
    // a visitor to the registration entrance before a "my account" page renders,
    // but get_page_content() is also called without that gate (e-mail body and
    // preview rendering, SEO analysis), so there is nothing to show without a user.
    if (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN) {
        return '';
    }

    $form = new liveform('my_account');

    // If the user has a start page then prepare info for that. A start page
    // that was deleted, lies in the Recycle Bin or is in a private or
    // membership folder the user cannot open now has no name: the row is
    // left out.
    $start_page_name = '';
    $start_page_url = '';

    if (USER_START_PAGE_ID) {
        $start_page_name = pg_user_start_page_name(USER_ID, USER_ROLE, USER_START_PAGE_ID);

        if ($start_page_name != '') {
            $start_page_url = PATH . encode_url_path($start_page_name);
        }
    }

    // If the reward program is enabled then get reward points for the user.
    if (ECOMMERCE_REWARD_PROGRAM) {
        $reward_points = db_value("SELECT user_reward_points FROM user WHERE user_id = '" . USER_ID . "'");
    } else {
        $reward_points = 0;
    }

    // Store credit: the balance, the cards and the orders that spent them,
    // and the points conversion form (its target only when the shop gives
    // points a value). reward_points_credit stays for layouts written before.
    $store_credit = pg_credit_account_view(USER_ID, (string) get_page_type_url('view order'), time());
    $reward_points_credit = $store_credit['convert'];

    // The access the account bought, with its last day.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');
    $bought_access = pg_order_access_bought(USER_ID, date('Y-m-d'));

    // The subscriptions with their actions, as the designed page draws them.
    // A page drawn as an e-mail has no use for the forms.
    $render_context = pg_sw_render_context();
    $subscriptions_html = '';

    if (pg_shop_part_open('subscriptions') && empty($render_context['email'])) {
        $subscriptions_view = pg_acct_subscriptions_view(USER_ID, _pg_acct_page_url(0, 'update address book'));
        $subscriptions_html = pg_subscription_customer_view_html($subscriptions_view);

        if ($subscriptions_html !== '') {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/my_account_newest.php');
            list($subscriptions_listed, $subscriptions_total) = pg_subscription_customer_over_count(USER_ID, $subscriptions_view);
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/my_account_orders.php');
            $subscriptions_html = pg_my_account_subscriptions_style() . pg_acct_subscriptions_html($subscriptions_html, pg_acct_newest_note('subscriptions', $subscriptions_listed, $subscriptions_total));
        }
    }

    // The link to a request about the person's personal data (privacy_request.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_request_form.php');
    $privacy_request = pg_privacy_request_account_view();

    // The button that confirms the account's address, beside the address.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/confirm_address.php');
    $confirm_address = pg_confirm_address_block(USER_ID, 'address', '', 'classic');

    $contact = db_item(
        "SELECT
            first_name,
            last_name,
            company,
            title,
            business_address_1,
            business_address_2,
            business_city,
            business_state,
            business_zip_code,
            business_country,
            business_phone,
            mobile_phone,
            home_phone,
            business_fax,
            affiliate_approved,
            affiliate_name,
            affiliate_code,
            affiliate_commission_rate
         FROM contacts
         WHERE id = '" . USER_CONTACT_ID . "'");

    // A user does not have to be linked to a contact, in which case there is no row here.
    // Fall back to an empty value for every column that is read below.
    if (is_array($contact) == false) {
        $contact = array();
    }

    foreach (array(
        'first_name',
        'last_name',
        'company',
        'title',
        'business_address_1',
        'business_address_2',
        'business_city',
        'business_state',
        'business_zip_code',
        'business_country',
        'business_phone',
        'mobile_phone',
        'home_phone',
        'business_fax',
        'affiliate_approved',
        'affiliate_name',
        'affiliate_code',
        'affiliate_commission_rate') as $contact_field) {
        if (isset($contact[$contact_field]) == false) {
            $contact[$contact_field] = '';
        }
    }

    $first_name = $contact['first_name'];
    $last_name = $contact['last_name'];
    $company = $contact['company'];
    $title = $contact['title'];
    $business_address_1 = $contact['business_address_1'];
    $business_address_2 = $contact['business_address_2'];
    $business_city = $contact['business_city'];
    $business_state = $contact['business_state'];
    $business_zip_code = $contact['business_zip_code'];
    $business_country = $contact['business_country'];
    $business_phone = $contact['business_phone'];
    $mobile_phone = $contact['mobile_phone'];
    $home_phone = $contact['home_phone'];
    $business_fax = $contact['business_fax'];
    $affiliate_approved = $contact['affiliate_approved'];
    $affiliate_name = $contact['affiliate_name'];
    $affiliate_code = $contact['affiliate_code'];
    $affiliate_commission_rate = $contact['affiliate_commission_rate'];

    // The stored code (or an older row's name) named in the site language,
    // as the address book widget names it.
    $business_country_code = $business_country;
    $business_country = pg_geo_country_label_site($business_country);

    $timezone = '';

    // If this PHP version supports user timezones then output timezone.
    if (version_compare(PHP_VERSION, '5.2.0', '>=')) {
        if (USER_TIMEZONE != '') {
            $timezone = USER_TIMEZONE;

        } else if (TIMEZONE != '') {
            $timezone = TIMEZONE;

        } else {
            $timezone = SERVER_TIMEZONE;
        }

        // Check to see if the user's timezone is one of the timezones in our pick list
        // and use our label for the timezone instead of the standard timezone name if so.
        $timezone_label = array_search(pg_timezone_list_value($timezone), get_timezones());

        if ($timezone_label) {
            $timezone = $timezone_label;
        }
    }

    $affiliate = false;
    $affiliate_url = '';
    $affiliate_note = '';
    $affiliate_pending_total = 0;
    $affiliate_payable_total = 0;
    $affiliate_paid_total = 0;
    $commissions = array();
    $complete_orders = array();
    $incomplete_orders = array();
    $canceled_orders = array();
    $address_book = false;
    $recipients = array();

    // If ecommerce is enabled, then prepare info for that.
    if (ECOMMERCE) {
        // The affiliate's part: for an approved affiliate, and for one who is
        // switched off while commissions of their code are still to be paid.
        if (AFFILIATE_PROGRAM and ($affiliate_approved or pg_affiliate_commissions_are_own(USER_CONTACT_ID, $affiliate_code))) {
            // Create commission instances from recurring profiles, if necessary.
            // While the shop moves to another base currency their amounts are
            // converted first.
            if (pg_base_move_settle('recurring_commission_profiles')) {
                update_recurring_commissions();
            }

            // Read after the recurring ones are written: one due today counts.
            $affiliate_part = pg_affiliate_account_part(
                (bool) $affiliate_approved,
                !$affiliate_approved && pg_affiliate_commission_owed($affiliate_code),
                pg_affiliate_link(URL_SCHEME, HOSTNAME_SETTING, PATH, $affiliate_code));

            $affiliate = $affiliate_part['shown'];
            $affiliate_url = $affiliate_part['url'];
            $affiliate_note = $affiliate_part['note'];
        }

        if ($affiliate) {
            // If the affiliate commission rate is blank, then the affiliate commission rate
            // is the default commission rate from the site settings.
            if ($affiliate_commission_rate == 0) {
                $affiliate_commission_rate = AFFILIATE_DEFAULT_COMMISSION_RATE;
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/fn/commission_list.php');

            $affiliate_pending_total = db_value(
                "SELECT SUM(amount) as pending_total
                FROM commissions
                WHERE
                    (status = 'pending')
                    AND (affiliate_code = '" . e($affiliate_code) . "')") / 100;

            $affiliate_payable_total = db_value(
                "SELECT SUM(amount) as payable_total
                FROM commissions
                WHERE
                    (status = 'payable')
                    AND (affiliate_code = '" . e($affiliate_code) . "')") / 100;

            $affiliate_paid_total = db_value(
                "SELECT SUM(" . pg_base_move_past_commission_sql(pg_base_move_past()) . ") as paid_total
                FROM commissions
                WHERE
                    (status = 'paid')
                    AND (affiliate_code = '" . e($affiliate_code) . "')") / 100;

            // Get all commissions for this affiliate.
            $commissions = db_items(
                "SELECT
                    reference_code,
                    amount,
                    status,
                    affiliate_code,
                    created_timestamp,
                    last_modified_timestamp
                FROM commissions
                WHERE affiliate_code = '" . e($affiliate_code) . "'
                ORDER BY created_timestamp DESC");

            // The status label in the visitor's language, as the panel list
            // prints it.
            foreach ($commissions as $key => $commission) {
                $commission['status_label'] = pg_commission_status_label($commission['status']);

                // One paid out before a move to another base currency prints in
                // the currency it was paid in; amount is in the base, for a
                // custom layout that prints it under the base's symbol.
                $commission['amount_info'] = h(pg_base_move_past_commission_text($commission));
                $commission['amount'] = pg_base_move_past_commission_base($commission, pg_base_move_past()) / 100;

                $commissions[$key] = $commission;
            }
        }
    }

    // The member's own orders, also while the shop is off and holds some.
    if (pg_shop_part_open('orders')) {
        // A market's order keeps its total in the currency it was charged
        // in: the rows read that currency and print the total in it, as the
        // designer's order history does (pg_sw_list_account_order_total()).
        // With id, status and order_date an order that a move of the base
        // currency has not reached yet reads in the old one.
        $charged_sql = pg_order_charged_ready() ? ",
                charged_currency" : "";
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_names.php');

        // The site orders and the counter sales made to the member: the
        // user_id of a counter sale is the cashier.
        $own_orders_sql = pg_order_rights_orders_sql(USER_ID);

        // A counter sale still open on the till is never a saved cart. The
        // condition above cannot say so: until the sale is completed its
        // contact is the cashier's own.
        $no_till_sql = pg_schema_has('orders', 'type') ? " AND NOT (type <=> 'local')" : '';

        $complete_orders = db_items(
            "SELECT
                id,
                order_number,
                order_date,
                status,
                (total / 100) AS total" . $charged_sql . "
                " . pg_order_exchange_to_pay_sql() . "
            FROM orders
            WHERE
                " . $own_orders_sql . "
                AND (status IN ('complete', 'exported'))
            ORDER BY order_date DESC");

        $canceled_orders = db_items(
            "SELECT
                id,
                order_number,
                order_date,
                status,
                (total / 100) AS total" . $charged_sql . "
            FROM orders
            WHERE
                " . $own_orders_sql . "
                AND (status = 'cancelled')
            ORDER BY order_date DESC");

        // A cart is opened again only while the shop is on.
        $incomplete_orders = pg_shop_off() ? array() : db_items(
            "SELECT
                id,
                reference_code,
                order_date
            FROM orders
            WHERE
                (user_id = '" . USER_ID . "')" . $no_till_sql . "
                AND (status = 'incomplete')
                AND " . pg_cart_started_sql() . "
            ORDER BY order_date DESC");

        // If there is at least one complete, canceled, or incomplete order, then continue to prepare them.
        if ($complete_orders or $canceled_orders or $incomplete_orders) {

            $view_url = get_page_type_url('view order');

            // Loop through the complete orders in order to prepare info.
            foreach ($complete_orders as $key => $order) {

                $order['total_info'] = pg_order_total_html($order);
                $to_pay = pg_order_exchange_to_pay_text($order);

                // Under the total, inside the text every layout prints.
                if ($to_pay !== '') {
                    $order['total_info'] .= '<br><small>' . h($to_pay) . '</small>';
                }

                if ($view_url) {
                    $order['view_url'] = $view_url . '?id=' . $order['id'];
                } else {
                    $order['view_url'] = '';
                }

                $order['reorder_url'] = PATH . SOFTWARE_DIRECTORY . '/order_history_reorder.php?id=' . $order['id'] . '&token=' . $_SESSION['software']['token'];

                $complete_orders[$key] = $order;

            }

            // Loop through the canceled orders in order to prepare info.
            foreach ($canceled_orders as $key => $order) {

                $order['total_info'] = pg_order_total_html($order);

                if ($view_url) {
                    $order['view_url'] = $view_url . '?id=' . $order['id'];
                } else {
                    $order['view_url'] = '';
                }

                $canceled_orders[$key] = $order;
            }

            // Loop through the incomplete orders in order to prepare info.
            foreach ($incomplete_orders as $key => $order) {

                if ($view_url) {
                    $order['view_url'] = $view_url . '?id=' . $order['id'];
                } else {
                    $order['view_url'] = '';
                }

                // If this is the current active order, then prepare info for it.
                if ($order['id'] == ($_SESSION['ecommerce']['order_id'] ?? '')) {

                    $order['active'] = true;

                    $order['order_url'] = '';

                    $cart_page_id = 0;
                
                    // if the visitor has visited a shopping cart page last, then use that page
                    if ($_SESSION['ecommerce']['shopping_cart_page_id'] ?? 0) {
                        $cart_page_id = $_SESSION['ecommerce']['shopping_cart_page_id'];
                    
                    // else if the visitor has visited an express order page last, then use that page
                    } else if ($_SESSION['ecommerce']['express_order_page_id'] ?? 0) {
                        $cart_page_id = $_SESSION['ecommerce']['express_order_page_id'];
                    }

                    if ($cart_page_id) {
                        $cart_page_name = get_page_name($cart_page_id);

                        if ($cart_page_name != '') {
                            $order['order_url'] = PATH . encode_url_path($cart_page_name);
                        }
                    }

                // Otherwise this is not the active order.
                } else {
                    $order['active'] = false;

                    $order['retrieve_url'] = PATH . SOFTWARE_DIRECTORY . '/order_history_retrieve_order.php?id=' . $order['id'] . '&token=' . $_SESSION['software']['token'];
                }

                $order['delete_url'] = PATH . SOFTWARE_DIRECTORY . '/order_history_delete_order.php?id=' . $order['id'] . '&token=' . $_SESSION['software']['token'];

                $incomplete_orders[$key] = $order;
            }

        }
    }

    if (ECOMMERCE) {
        // If shipping is enabled, then prepare address book.
        if (ECOMMERCE_SHIPPING) {
            $address_book = true;

            $recipients = db_items(
                "SELECT
                    address_book.id,
                    address_book.ship_to_name,
                    address_book.salutation,
                    address_book.first_name,
                    address_book.last_name,
                    address_book.company,
                    address_book.address_1,
                    address_book.address_2,
                    address_book.city,
                    address_book.state,
                    address_book.zip_code,
                    address_book.country
                FROM address_book
                WHERE address_book.user = '" . USER_ID. "'
                ORDER BY address_book.last_name");

            // If there is at least one recipient, then continue to prepare them.
            if ($recipients) {

                $update_url = get_page_type_url('update address book');

                // Loop through the recipients in order to prepare info.
                foreach ($recipients as $key => $recipient) {

                    // The stored code named in the site language.
                    $recipient['country_code'] = $recipient['country'];
                    $recipient['country'] = pg_geo_country_label_site($recipient['country']);

                    if ($update_url) {
                        $recipient['update_url'] = $update_url . '?id=' . $recipient['id'];
                    } else {
                        $recipient['update_url'] = '';
                    }

                    $recipient['remove_url'] = pg_address_book_remove_url(PATH . SOFTWARE_DIRECTORY, $recipient['id']);

                    $recipients[$key] = $recipient;

                }
            }
        }
    }

    $output = render_layout(array(
        'page_id' => $page_id,
        'messages' => $form->get_messages(),
        'form' => $form,
        'logout_url' => get_page_type_url('logout'),
        'change_password_url' => get_page_type_url('change password'),
        'google_account_notice' => pg_google_account_notice(),
        'email_preferences_url' => get_page_type_url('email preferences'),
        'start_page_name' => $start_page_name,
        'start_page_url' => $start_page_url,
        'reward_points' => $reward_points,
        'reward_points_credit' => $reward_points_credit,
        'store_credit' => $store_credit,
        'privacy_request' => $privacy_request,
        'bought_access' => $bought_access,
        'subscriptions_html' => $subscriptions_html,
        'confirm_address' => $confirm_address,
        'my_account_profile_url' => get_page_type_url('my account profile'),
        'first_name' => $first_name,
        'last_name' => $last_name,
        'company' => $company,
        'title' => $title,
        'business_address_1' => $business_address_1,
        'business_address_2' => $business_address_2,
        'business_city' => $business_city,
        'business_state' => $business_state,
        'business_zip_code' => $business_zip_code,
        'business_country' => $business_country,
        'business_country_code' => $business_country_code,
        'business_phone' => $business_phone,
        'mobile_phone' => $mobile_phone,
        'home_phone' => $home_phone,
        'business_fax' => $business_fax,
        'timezone' => $timezone,
        'affiliate' => $affiliate,
        'affiliate_approved' => $affiliate_approved,
        'affiliate_name' => $affiliate_name,
        'affiliate_code' => $affiliate_code,
        'affiliate_url' => $affiliate_url,
        'affiliate_note' => $affiliate_note,
        'affiliate_commission_rate' => $affiliate_commission_rate,
        'affiliate_pending_total' => $affiliate_pending_total,
        'affiliate_payable_total' => $affiliate_payable_total,
        'affiliate_paid_total' => $affiliate_paid_total,
        'commissions' => $commissions,
        'complete_orders' => $complete_orders,
        'canceled_orders' => $canceled_orders,
        'incomplete_orders' => $incomplete_orders,
        'address_book' => $address_book,
        'update_address_book_url' => get_page_type_url('update address book'),
        'recipients' => $recipients));

    // A layout file of the site's own from before the cancelled orders were
    // given to it does not list them: they stand under it.
    if ($canceled_orders) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/my_account_orders.php');
        $output .= pg_my_account_cancelled_under($canceled_orders, pg_my_account_own_layout_source($page_id), !empty($render_context['email']));
    }

    // So do the subscriptions: the way to cancel one does not wait for the
    // site to edit its layout.
    if ($subscriptions_html !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/my_account_orders.php');
        $output .= pg_my_account_subscriptions_under($subscriptions_html, pg_my_account_own_layout_source($page_id));
    }

    // The page asks before an address is removed, a site's own layout too.
    // It names the subscriptions delivered there.
    $recipients = pg_subscription_address_book_uses($recipients, USER_ID);
    $output .= pg_address_book_remove_dialog($recipients, 'pg-address-book-remove');

    $form->remove();

    // A layout written before the button does not print it.
    if (($confirm_address !== '') && (strpos($output, 'pg-confirm-address') === false)) {
        $output = $confirm_address . $output;
    }

    // Outside the layout, so that a page with a saved layout of its own says
    // it too.
    return
        '<div class="software_my_account">
            ' . pg_membership_account_note(USER_ID) . $output . '
        </div>';

}
