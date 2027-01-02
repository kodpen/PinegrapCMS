<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Car Dealership", the account and staff part: signing
 * in, up and out, My Account and its pages, the staff directory, the
 * staff area (shortcuts to the stock, the test drive, trade-in and finance
 * requests and the inbox), the Showroom News form with its first articles,
 * the directory's form, the form of the showrooms on the contact page's
 * map with the dealer's showroom, the account e-mails, and the widgets that draw them (the account bar's login region and My
 * Account included). Included after parts.php and mail.php in the same
 * scope; returns array('pages' => ..., 'widgets' => ...).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The control panel's address for the staff area's button, and whether the
// shop is on (the address book is a shop page).
$panel_url = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : '') . '/welcome.php';
$shop      = pg_design_template_shop_on();

$account_pages = array();

// ── Signing in and out ──────────────────────────────────────────────────

// A page that only places its widget, in the public folder unless it says
// otherwise.
$sign_page = function ($key, $name, $title, $widget_key, $folder = 'public') use ($page, $widget) {
    return array(
        'key'     => $key,
        'name'    => $name,
        'folder'  => $folder,
        'title'   => $title,
        'search'  => false,
        'sitemap' => false,
        'tree'    => $page(array($widget($widget_key)), false),
    );
};
$account_pages[] = $sign_page('login', lang('login'), lang('Log In'), 'login');
$account_pages[] = $sign_page('register', lang('register'), lang('Sign Up'), 'register');
$account_pages[] = $sign_page('forgot_password', lang('forgot-password'), lang('Forgot Password'), 'forgot_password');
$account_pages[] = $sign_page('set_password', lang('set-password'), lang('Set Password'), 'set_password');
$account_pages[] = $sign_page('logout', lang('logout'), lang('Logout'), 'logout');

// ── My account ──────────────────────────────────────────────────────────

// The customer's own pages, behind the registration folder: the overview
// with the invoices and the security settings under it, then the profile,
// the password, the e-mail preferences and, with the shop, the address
// book.
$account_pages[] = array(
    'key'     => 'my_account',
    'name'    => lang('my-account'),
    'folder'  => 'registration',
    'title'   => lang('My Account'),
    'search'  => false,
    'sitemap' => false,
    'tree'    => $page(array($widget('my_account'), $widget('account_invoices'), $widget('account_security')), false),
);
$account_pages[] = $sign_page('profile', lang('my-profile'), lang('My Profile'), 'profile', 'registration');
$account_pages[] = $sign_page('change_password', lang('change-password'), lang('Change Password'), 'change_password', 'registration');
$account_pages[] = $sign_page('email_preferences', lang('email-preferences'), lang('Email Preferences'), 'email_preferences', 'registration');
$account_pages[] = array_merge($sign_page('address_book', lang('address-book'), lang('Address Book'), 'address_book', 'registration'),
    array('requires' => 'ecommerce'));

// The dealership's team as signed-in customers see them: the staff's own
// list, kept from the staff area.
$account_pages[] = array(
    'key'     => 'staff_directory',
    'name'    => lang('staff-directory'),
    'folder'  => 'registration',
    'title'   => lang('Staff Directory'),
    'search'  => false,
    'sitemap' => false,
    'tree'    => $page(array(
        $page_header(lang('Staff Directory'), lang('The sales team, the workshop and the finance desk, and how to reach them.')),
        $el('section', 'py-5', lang('Directory'), array(
            $container(array($widget('staff_directory'))),
        )),
    ), false),
);

// ── The staff area ──────────────────────────────────────────────────────

// Behind the private folder: the welcome with the control panel's button,
// then a shortcut to each list the showroom works from.
$staff_shortcut = function ($icon_name, $title, $text, $href) use ($el, $heading, $para, $icon, $col) {
    return $col(array(
        $el('a', 'd-flex align-items-start gap-3 h-100 p-4 rounded-3 bg-body-tertiary text-decoration-none link-body-emphasis', $title, array(
            $icon($icon_name, 'fs-3 text-primary'),
            $el('div', '', lang('Text'), array(
                $heading('h3', $title, 'h6 fw-semibold mb-1'),
                $para($text, 'small text-body-secondary mb-0'),
            )),
        ), array('href' => $href)),
    ), '6', '4');
};
$account_pages[] = array(
    'key'     => 'staff',
    'name'    => lang('staff'),
    'folder'  => 'private',
    'title'   => lang('Staff Area'),
    'search'  => false,
    'sitemap' => false,
    'noindex' => true,
    'tree'    => $staff_page(array(
        $el('section', 'py-5 bg-body-tertiary border-bottom', lang('Staff Welcome'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $span(lang('Staff only'), 'badge text-bg-primary mb-3', lang('Badge')),
                        $heading('h1', lang('Welcome to the staff area'), 'display-6 fw-semibold mb-3'),
                        $para(lang('The stock, the test drive, trade-in and finance requests and the conversations are kept here. Open a request and press Change Status once it moves on; what you write under it reaches the customer by e-mail.'), 'lead text-body-secondary mb-4'),
                        $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                            $link(lang('Open the control panel'), $panel_url, 'btn btn-primary px-4'),
                            $link(lang('New Vehicle'), '{{page:vehicle_new}}', 'btn btn-outline-primary px-4'),
                        )),
                    ), '', '8'),
                )),
            )),
        )),
        $el('section', 'py-5', lang('Shortcuts'), array(
            $container(array(
                $section_header(lang('Staff'), lang('Shortcuts')),
                $row(array(
                    $staff_shortcut('bi-car-front', lang('New Vehicle'), lang('Add a car with its photos; it appears in the stock lists as soon as you send it.'), '{{page:vehicle_new}}'),
                    $staff_shortcut('bi-calendar-check', lang('Test Drives'), lang('Every test drive request, newest first. Confirm the day and the time under each one.'), '{{page:staff_test_drives}}'),
                    $staff_shortcut('bi-arrow-left-right', lang('Trade-ins'), lang('The cars customers want to trade in, with their photos. Book the inspection and send the offer.'), '{{page:staff_tradeins}}'),
                    $staff_shortcut('bi-cash-coin', lang('Finance Requests'), lang('The finance requests with their bands. Ask for the documents and give the answer.'), '{{page:staff_finance}}'),
                    $staff_shortcut('bi-chat-dots', lang('All Conversations'), lang('Every message from the contact page. Answer below each one.'), '{{page:inbox}}'),
                    $staff_shortcut('bi-journal-plus', lang('New Article'), lang('Write an article; it appears under Showroom News as soon as you send it.'), '{{page:blog_new}}'),
                    $staff_shortcut('bi-person-plus', lang('Add to the Staff Directory'), lang('Add a colleague to the directory customers see.'), '{{page:staff_entry}}'),
                    $staff_shortcut('bi-geo-alt', lang('Add a Showroom to the Map'), lang('Add a showroom with its address and coordinates; it appears on the contact page\'s map.'), '{{page:place_entry}}'),
                ), '4'),
                $el('div', 'alert alert-secondary d-flex gap-2 mt-4 mb-0', lang('Access Note'), array(
                    $icon('bi-info-circle', 'mt-1'),
                    $span(lang('Only the site staff and the users given access to the private folder see these pages. To let someone in, open their account under Users and tick the folder in Private Content Access.'), '', lang('Text')),
                )),
            )),
        )),
    )),
);

// The blog's first posts, written into its form when the form is made: the
// template carries them, so they are there on every site. Each is edited or
// deleted like any other post.
$post_body = function ($paragraphs) {
    return implode("\n\n", $paragraphs);
};
$sample_posts = array(
    array(
        'title'       => lang('Five things to check before you buy a used car'),
        'summary'     => lang('The service book, the tyres, the paint, the papers and a drive on an open road, before you agree a price.'),
        'content'     => $post_body(array(
            lang('Read the service book: regular stamps from a workshop tell you more than a fresh coat of polish.'),
            lang('Look at the tyres and the paint in daylight; uneven wear or a panel of another shade asks a question.'),
            lang('Take the car on an open road, and check that the papers carry the same chassis number as the car.'),
        )),
        'cover_image' => $photo('post-1', 1200, 675),
    ),
    array(
        'title'       => lang('Hybrid or electric: which one fits your week?'),
        'summary'     => lang('How far you drive, where you park at night and how often you leave town decide it.'),
        'content'     => $post_body(array(
            lang('An electric car suits a driver who parks where it can charge at night and drives mostly in town.'),
            lang('A hybrid suits long weekends away and a street with no charger; it charges itself as you brake.'),
            lang('Book a test drive of both on the same day; the difference is easiest to feel back to back.'),
        )),
        'cover_image' => $photo('post-2', 1200, 675),
    ),
    array(
        'title'       => lang('Getting the best price for your trade-in'),
        'summary'     => lang('A clean car, its service book and both keys: what lifts an offer before the inspection.'),
        'content'     => $post_body(array(
            lang('Have the car cleaned inside and out; a buyer and an inspector both judge the first minute.'),
            lang('Bring the service book, both keys and the papers; a car with its history is worth more.'),
            lang('Send clear photos with the trade-in request, and the offer comes sooner and closer to the final price.'),
        )),
        'cover_image' => $photo('post-3', 1200, 675),
    ),
    array(
        'title'       => lang('Your first service: what the workshop checks'),
        'summary'     => lang('Oil, filters, brakes and the software: what happens at the first visit and how long it takes.'),
        'content'     => $post_body(array(
            lang('The oil and its filter are changed, and the air and cabin filters are looked at.'),
            lang('The brakes, the tyres and the lights are checked, and the car\'s software is brought up to date.'),
            lang('Book the visit online; most first services are done while you wait in the showroom.'),
        )),
        'cover_image' => $photo('post-4', 1200, 675),
    ),
);

// The staff's forms: the blog, the staff directory and the showrooms on
// the contact page's map.
$staff_form_page = function ($key, $name, $title, $lead, $widget_key, $form) use ($staff_page, $page_header, $el, $container, $row, $col, $widget) {
    return array(
        'key'     => $key,
        'name'    => $name,
        'folder'  => 'private',
        'title'   => $title,
        'search'  => false,
        'sitemap' => false,
        'noindex' => true,
        'form'    => $form,
        'tree'    => $staff_page(array(
            $page_header($title, $lead),
            $el('section', 'py-5', lang('Content'), array(
                $container(array(
                    $row(array(
                        $col(array(
                            $el('div', 'p-4 rounded-3 border', lang('Form Card'), array($widget($widget_key))),
                        ), '', '8'),
                    ), '', 'center'),
                )),
            )),
        )),
    );
};
$account_pages[] = $staff_form_page('blog_new', lang('new-article'), lang('New Article'),
    lang('Write the article; it appears under Showroom News as soon as you send it.'), 'blog_form',
    array(
        'form_name'            => lang('Showroom News'),
        'collection'           => 1,
        'confirmation_message' => lang('The article is published.'),
        'confirmation_page_id' => '{{tab:blog}}',
        // The template's sample posts are written in when the form is made,
        // so the blog and the home page do not open empty
        // (pg_cf_seed_sample_records()).
        'sample_records'       => $sample_posts,
        // The cover is the posts' share image (pg_cf_share_image_field_id()).
        'share_image_field'    => 'cover_image',
    ));
$account_pages[] = $staff_form_page('staff_entry', lang('add-to-staff-directory'), lang('Add to the Staff Directory'),
    lang('Signed-in customers see the directory from their account.'), 'staff_form',
    array(
        'form_name'            => lang('Staff Directory'),
        'collection'           => 1,
        'schema_type'          => 'ItemPage',
        'confirmation_message' => lang('The person is in the staff directory.'),
        'confirmation_page_id' => '{{tab:staff_directory}}',
    ));

// The dealer's showrooms, the contact page's map (its Showroom Places
// list): the coordinates come from the two number fields, the rest from the
// fields' names (name, address, hours, phone). The showroom is written in
// when the form is made, so the map does not open empty.
$account_pages[] = $staff_form_page('place_entry', lang('add-a-showroom-to-the-map'), lang('Add a Showroom to the Map'),
    lang('Each showroom is a card on the contact page, and a marker once the map is on.'), 'place_form',
    array(
        'form_name'            => lang('Showroom Places'),
        'collection'           => 1,
        'schema_type'          => 'ItemPage',
        'confirmation_message' => lang('The showroom is on the contact page.'),
        'confirmation_page_id' => '{{tab:contact}}',
        'sample_records'       => array(array(
            'name'         => lang('Our Showroom'),
            'address'      => $dealer['address'],
            'hours'        => lang('Mon–Fri 09:00–19:00, Sat 10:00–16:00, Sun showroom only 11:00–15:00'),
            'phone'        => $dealer['phone'],
            'latitude'     => '38.4192',
            'longitude'    => '27.1287',
            'getting_here' => lang('On the coast road, with customer parking in front of the showroom and the workshop entrance at the back.'),
        )),
    ));

// ── Account e-mails ─────────────────────────────────────────────────────

// The welcome after a sign-up and the password reset link. Their Account
// E-mail widgets fill in the member's name and links.
$account_pages[] = array_merge($mail_settings, array(
    'key'   => 'email_account_welcome',
    'name'  => lang('email-account-welcome'),
    'title' => lang('Account Welcome E-mail'),
    'tree'  => $mail_page(array($widget('account_email_welcome'))),
));
$account_pages[] = array_merge($mail_settings, array(
    'key'   => 'email_password_reset',
    'name'  => lang('email-password-reset'),
    'title' => lang('Password Reset E-mail'),
    'tree'  => $mail_page(array($widget('account_email_reset'))),
));
// The member's first name after "Hello,", in an element of its own: a
// translated page matches whole texts.
$mail_account_greeting = function () use ($el, $span, $bind, $mail_style) {
    return $el('p', 'mb-3', lang('Greeting'), array(
        $span(lang('Hello,'), 'me-1', lang('Label'), $mail_style('margin-right:4px')),
        $span(lang('Jane'), '', lang('First Name'), $bind('__user_first_name')),
    ), $mail_style('margin:0 0 16px'));
};

// ── Widget parts ────────────────────────────────────────────────────────

$login_item = function ($text, $token, $flag = '') use ($el, $link) {
    $extra = ($flag !== '') ? array('_bindings' => array('eo_visible_if' => $flag)) : array();
    return $el('li', '', lang('Menu Item'), array(
        $link($text, '#', 'dropdown-item', array(), array('_bindings' => array('href' => $token))),
    ), $extra);
};
$login_page_item = function ($text, $href) use ($el, $link) {
    return $el('li', '', lang('Menu Item'), array($link($text, $href, 'dropdown-item')));
};
$login_divider = function () use ($el) {
    return $el('li', '', lang('Divider'), array($el('hr', 'dropdown-divider', lang('Divider Line'))));
};
// A link of the account menu; $flag shows it only while that widget flag
// is on.
$account_link = function ($icon_name, $text, $href, $token = '', $flag = '') use ($el, $icon, $span) {
    $extra = array('href' => $href);
    if ($token !== '') $extra['_bindings'] = array('href' => $token);
    if ($flag !== '') $extra['_bindings']['eo_visible_if'] = $flag;
    return $el('a', 'list-group-item list-group-item-action d-flex align-items-center gap-2', lang('Menu Item'), array(
        $icon($icon_name, 'text-primary'),
        $span($text, '', lang('Link Text')),
    ), $extra);
};

// The customer's account menu: the requests first.
$account_links = array(
    $account_link('bi-calendar-check', lang('My Test Drives'), '{{page:my_test_drives}}'),
    $account_link('bi-arrow-left-right', lang('My Trade-ins'), '{{page:my_tradeins}}'),
    $account_link('bi-cash-coin', lang('My Finance Requests'), '{{page:my_finance}}'),
    $account_link('bi-inbox', lang('Inbox'), '{{page:inbox}}'),
    $account_link('bi-person-vcard', lang('My Profile'), '#', '__profile_url'),
);
if ($shop) $account_links[] = $account_link('bi-journal-bookmark', lang('Address Book'), '#', '__address_book_url');
$account_links[] = $account_link('bi-shield-lock', lang('Change Password'), '#', '__change_password_url');
$account_links[] = $account_link('bi-envelope-paper', lang('Email Preferences'), '#', '__email_preferences_url');
$account_links[] = $account_link('bi-person-lines-fill', lang('Staff Directory'), '{{page:staff_directory}}');
// Drawn only for the members the staff area's private folder lets in.
$account_links[] = $account_link('bi-person-badge', lang('Staff Area'), '#', '__staff_url', 'is_staff');

// A card of My Account that leads to one kind of request.
$request_card = function ($icon_name, $title, $text, $key, $button) use ($el, $heading, $para, $link, $icon, $col) {
    return $col(array(
        $el('div', 'd-flex flex-column h-100 p-4 rounded-3 border', $title, array(
            $icon($icon_name, 'fs-2 text-primary mb-2'),
            $heading('h2', $title, 'h6 fw-semibold mb-1'),
            $para($text, 'small text-body-secondary mb-3'),
            $link($button, '{{page:' . $key . '}}', 'btn btn-sm btn-outline-primary mt-auto align-self-start'),
        )),
    ), '', '4');
};

// ── Widgets ─────────────────────────────────────────────────────────────

$account_widgets = array(

    // The account bar's view of the session: the sign-in buttons, or the
    // member's menu.
    'login_region' => array(
        'page'   => '',
        'slug'   => lang('login-region'),
        'config' => array(
            'regionType'         => 'login_region',
            'login_page_id'      => '{{tab:login}}',
            'register_page_id'   => '{{tab:register}}',
            'show_register_link' => true,
            'account_page_id'    => '{{tab:my_account}}',
            'staff_page_id'      => '{{tab:staff}}',
        ),
        'tree'   => $widget_root(array(
            $el('div', 'd-flex align-items-center gap-1 gap-sm-2', lang('Signed Out'), array(
                $link(lang('Log In'), '#', 'btn btn-sm btn-link link-body-emphasis text-decoration-none text-nowrap', array(), array('_bindings' => array('href' => '__login_url'))),
                $link(lang('Sign Up'), '#', 'btn btn-sm btn-outline-primary text-nowrap', array(), array('_bindings' => array('href' => '__register_url'))),
            ), $show_when('is_signed_out')),
            $el('div', 'dropdown', lang('Signed In'), array(
                $el('button', 'btn btn-link d-flex align-items-center gap-2 p-0 border-0 link-body-emphasis text-decoration-none text-nowrap dropdown-toggle', lang('Account Button'), array(
                    $image($portrait(lang('Jane Cooper'), 64), lang('Jane Cooper'), 'rounded-circle object-fit-cover',
                        array('width' => '24', 'height' => '24', '_bindings' => array('src' => '__user_avatar_url', 'alt' => '__user_name'))),
                    $span(lang('Jane'), 'fw-semibold', lang('First Name'), $bind('__user_first_name')),
                ), array('_attrs' => array(
                    $attr('type', 'button'),
                    $attr('data-bs-toggle', 'dropdown'),
                    $attr('aria-expanded', 'false'),
                ))),
                $el('ul', 'dropdown-menu dropdown-menu-end shadow-sm', lang('Account Menu'), array(
                    $el('li', 'px-3 py-2', lang('Account Summary'), array(
                        $span(lang('Jane Cooper'), 'd-block fw-semibold', lang('Full Name'), $bind('__user_name')),
                        $span(lang('jane.cooper@example.com'), 'd-block small text-body-secondary', lang('Email'), $bind('__user_email')),
                    )),
                    $login_divider(),
                    $login_item(lang('My Account'), '__my_account_url'),
                    $login_page_item(lang('My Test Drives'), '{{page:my_test_drives}}'),
                    $login_page_item(lang('My Trade-ins'), '{{page:my_tradeins}}'),
                    $login_page_item(lang('My Finance Requests'), '{{page:my_finance}}'),
                    $login_page_item(lang('Inbox'), '{{page:inbox}}'),
                    $login_item(lang('Edit my profile'), '__profile_url'),
                    $login_item(lang('Staff area'), '__staff_url', 'is_staff'),
                    $login_item(lang('Control panel'), '__panel_url', 'has_panel_access'),
                    $login_divider(),
                    $login_item(lang('Log out'), '__logout_url'),
                )),
            ), $show_when('is_signed_in')),
            $loop(array()),
        )),
    ),

    // My Account: the member's card and menu beside a card for each kind
    // of request. No orders: a car is sold in the showroom.
    'my_account' => array(
        'page'   => 'my_account',
        'slug'   => lang('my-account'),
        'config' => array(
            'regionType'       => 'my_account',
            'login_page_id'    => '{{tab:login}}',
            'show_submissions' => false,
            'staff_page_id'    => '{{tab:staff}}',
        ),
        'tree'   => $widget_root(array(
            $container(array(
                $row(array(
                    $col(array(
                        $el('div', 'p-4 rounded-3 bg-primary-subtle mb-3', lang('Account Card'), array(
                            $para(lang('Welcome back'), 'small text-body-secondary mb-1'),
                            $heading('h1', lang('Jane Cooper'), 'h4 fw-semibold mb-1', $bind('__display_name')),
                            $para(lang('jane.cooper@example.com'), 'small text-body-secondary mb-3', $bind('email_address')),
                            $link(lang('Log out'), '#', 'btn btn-sm btn-outline-secondary', array(), array('_bindings' => array('href' => '__logout_url'))),
                        )),
                        $el('nav', 'list-group', lang('Account Menu'), $account_links, array('_attrs' => array($attr('aria-label', lang('My Account'))))),
                    ), '', '4'),
                    $col(array(
                        $row(array(
                            $request_card('bi-calendar-check', lang('My Test Drives'), lang('The day we confirmed and the car you asked for.'), 'my_test_drives', lang('View')),
                            $request_card('bi-arrow-left-right', lang('My Trade-ins'), lang('Your car\'s inspection and the offer we send.'), 'my_tradeins', lang('View')),
                            $request_card('bi-cash-coin', lang('My Finance Requests'), lang('Where your request stands and what we still need.'), 'my_finance', lang('View')),
                        ), '3', '', 'mb-4'),
                        // The free times booked online: they are bookings, not
                        // requests, so the lists of the requests leave them out.
                        $heading('h2', lang('My Booked Times'), 'h5 fw-semibold mb-3', $show_when('has_bookings')),
                        $el('div', 'mb-4', lang('My Booked Times'), array(
                            $el('div', '', lang('Appointments'), array(), array('_bindings' => array('section' => 'bookings'))),
                        ), $show_when('has_bookings')),
                        $el('div', 'p-4 rounded-3 bg-body-tertiary', lang('Inbox Card'), array(
                            $el('p', 'd-flex align-items-center gap-2 fw-semibold mb-2', lang('Title'), array(
                                $icon('bi-inbox', 'text-primary'),
                                $span(lang('A question that is not about a request?'), '', lang('Text')),
                            )),
                            $para(lang('A part, a service visit or anything else: write from the contact page, and the answer comes to your inbox.'), 'small text-body-secondary mb-3'),
                            $link(lang('Open my inbox'), '{{page:inbox}}', 'btn btn-sm btn-outline-primary'),
                        )),
                    ), '', '8'),
                ), '4', '', 'g-lg-5'),
                $loop(array()),
            ), 'py-5'),
        )),
    ),

    // Signing in, up and out, and the password: the layouts their widgets
    // get from the palette.
    'login' => array(
        'page'   => 'login',
        'slug'   => lang('login'),
        'config' => array(
            'regionType'              => 'login_form',
            'show_remember_me'        => true,
            'register_page_id'        => '{{tab:register}}',
            'show_register_link'      => true,
            'forgot_password_page_id' => '{{tab:forgot_password}}',
        ),
        'tree'   => 'starter',
    ),
    'register' => array(
        'page'   => 'register',
        'slug'   => lang('registration'),
        'config' => array(
            'regionType'            => 'registration',
            'show_remember_me'      => true,
            'login_page_id'         => '{{tab:login}}',
            'redirect_page_id'      => '{{tab:my_account}}',
            'welcome_email_page_id' => '{{tab:email_account_welcome}}',
            'welcome_email_subject' => lang('Welcome! Your account is ready'),
        ),
        'tree'   => 'starter',
    ),
    'forgot_password' => array(
        'page'   => 'forgot_password',
        'slug'   => lang('forgot-password'),
        'config' => array(
            'regionType'          => 'forgot_password',
            'login_page_id'       => '{{tab:login}}',
            'reset_email_page_id' => '{{tab:email_password_reset}}',
            'reset_email_subject' => lang('Reset your password'),
        ),
        'tree'   => 'starter',
    ),
    'set_password' => array(
        'page'   => 'set_password',
        'slug'   => lang('set-password'),
        'config' => array('regionType' => 'set_password', 'redirect_page_id' => '{{tab:my_account}}', 'forgot_password_page_id' => '{{tab:forgot_password}}'),
        'tree'   => 'starter',
    ),
    'logout' => array(
        'page'   => 'logout',
        'slug'   => lang('logout'),
        'config' => array('regionType' => 'logout', 'login_page_id' => '{{tab:login}}'),
        'tree'   => 'starter',
    ),
    'profile' => array(
        'page'   => 'profile',
        'slug'   => lang('profile'),
        'config' => array('regionType' => 'account_profile', 'my_account_page_id' => '{{tab:my_account}}'),
        'tree'   => 'starter',
    ),
    'change_password' => array(
        'page'   => 'change_password',
        'slug'   => lang('change-password'),
        'config' => array('regionType' => 'change_password', 'my_account_page_id' => '{{tab:my_account}}'),
        'tree'   => 'starter',
    ),
    'email_preferences' => array(
        'page'   => 'email_preferences',
        'slug'   => lang('email-preferences'),
        'config' => array('regionType' => 'email_preferences', 'my_account_page_id' => '{{tab:my_account}}'),
        'tree'   => 'starter',
    ),
    // The customer's invoices and returns from the ERP, under the account
    // overview on the same page; it draws nothing for a member without an
    // ERP account, so a site that does not use the ERP never sees it.
    'account_invoices' => array(
        'page'   => 'my_account',
        'slug'   => lang('invoices'),
        'config' => array('regionType' => 'account_invoices', 'max_results' => 50),
        'tree'   => 'starter',
    ),
    // Google connection, remembered devices and two-step verification,
    // under the account overview on the same page.
    'account_security' => array(
        'page'   => 'my_account',
        'slug'   => lang('security'),
        'config' => array('regionType' => 'account_security', 'login_page_id' => '{{tab:login}}'),
        'tree'   => 'starter',
    ),
    'address_book' => array(
        'page'     => 'address_book',
        'requires' => 'ecommerce',
        'slug'     => lang('address-book'),
        'config'   => array('regionType' => 'address_book', 'my_account_page_id' => '{{tab:my_account}}'),
        'tree'     => 'starter',
    ),

    // The account e-mails' widgets, drawn for the member the e-mail is
    // sent to. The reset e-mail's button carries the set password link: a
    // page without it is not sent (the built-in e-mail goes instead).
    'account_email_welcome' => array(
        'page'   => 'email_account_welcome',
        'slug'   => lang('account-email'),
        'config' => array('regionType' => 'account_email'),
        'tree'   => $widget_root(array(
            $mail_heading(lang('Welcome!')),
            $mail_account_greeting(),
            $mail_para(lang('Your account is ready. Your test drives, your trade-ins, your finance requests and our messages are all in one place.')),
            $mail_button(lang('Go to my account'), '#', array('_bindings' => array('href' => '__my_account_url'))),
            $el('div', '', lang('Confirm my address'), array(
                $mail_button(lang('Confirm my address'), '#', array('_bindings' => array('href' => '__confirm_address_url'))),
                $mail_para(lang('Opened in the browser where you signed up, the link confirms your address and nothing else changes.'), 'small text-body-secondary mb-3', 'font-size:13px;color:#4b5563;margin:0 0 16px'),
                $mail_para(lang('Opened anywhere else, it asks you for a new password, signs out every device and removes the passkeys, two-step sign-in and connected sign-in providers of the account.'), 'small text-body-secondary mb-3', 'font-size:13px;color:#4b5563;margin:0 0 16px'),
            ), $show_when('can_confirm_address')),
            $mail_para(lang('If you have any questions, we are here to help.'), 'small text-body-secondary mb-0', 'font-size:13px;color:#4b5563;margin:24px 0 0'),
        )),
    ),
    'account_email_reset' => array(
        'page'   => 'email_password_reset',
        'slug'   => lang('account-email'),
        'config' => array('regionType' => 'account_email'),
        'tree'   => $widget_root(array(
            $mail_heading(lang('Reset your password')),
            $mail_account_greeting(),
            $mail_para(lang('We received a request to reset your password.')),
            $mail_button(lang('Set a new password'), '#', array('_bindings' => array('href' => '__set_password_url'))),
            $mail_para(lang('The link works for 24 hours. If you did not ask for it, ignore this e-mail; your password stays the same.'), 'small text-body-secondary mb-0', 'font-size:13px;color:#4b5563;margin:24px 0 0'),
        )),
    ),

    // The staff's Showroom News form: an article with its cover.
    'blog_form' => array(
        'page'   => 'blog_new',
        'slug'   => 'form',
        'config' => array('regionType' => 'custom_form', 'form_source' => 'page'),
        'tree'   => $widget_root(array(
            $field('dl-post-title', lang('Title'), pg_cf_with_role($input('dl-post-title', 'text', 'title', 'off'), 'title')),
            $field('dl-post-summary', lang('Summary'), pg_cf_with_role($textarea('dl-post-summary', 'summary', 3), 'description')),
            $field('dl-post-cover', lang('Cover Image'), pg_cf_with_role($file('dl-post-cover', 'cover_image', 'public', 'image/*'), 'media')),
            $field('dl-post-content', lang('Content'), $textarea('dl-post-content', 'content', 14, true, array('wysiwyg' => true))),
            $submit(lang('Publish')),
            $loop(array()),
        )),
    ),

    // The staff page's directory form: one person.
    'staff_form' => array(
        'page'   => 'staff_entry',
        'slug'   => 'form',
        'config' => array('regionType' => 'custom_form', 'form_source' => 'page'),
        'tree'   => $widget_root(array(
            $row(array(
                $col(array($field('dl-staff-name', lang('Full Name'), $input('dl-staff-name', 'text', 'full_name', 'off'))), '6'),
                $col(array($field('dl-staff-title', lang('Job Title'), $input('dl-staff-title', 'text', 'job_title', 'off'))), '6'),
                $col(array($field('dl-staff-department', lang('Department'), $input('dl-staff-department', 'text', 'department', 'off', false))), '6'),
                $col(array($field('dl-staff-photo', lang('Photo'), $file('dl-staff-photo', 'photo', 'public', 'image/*'))), '6'),
                $col(array($field('dl-staff-email', lang('Email'), $input('dl-staff-email', 'email', 'email', 'off', false))), '6'),
                $col(array($field('dl-staff-phone', lang('Phone'), $input('dl-staff-phone', 'tel', 'phone', 'off', false))), '6'),
            ), '3'),
            $field('dl-staff-bio', lang('A few words'), $textarea('dl-staff-bio', 'bio', 3, false)),
            $submit(lang('Add')),
            $loop(array()),
        )),
    ),

    // A showroom of the dealer: its name, address, hours and phone as the
    // map's cards show them, its latitude and longitude for the marker, and
    // the way there.
    'place_form' => array(
        'page'   => 'place_entry',
        'slug'   => 'form',
        'config' => array('regionType' => 'custom_form', 'form_source' => 'page'),
        'tree'   => $widget_root(array(
            $row(array(
                $col(array($field('dl-place-name', lang('Name'), $input('dl-place-name', 'text', 'name', 'off'))), '6'),
                $col(array($field('dl-place-phone', lang('Phone'), $input('dl-place-phone', 'tel', 'phone', 'off', false))), '6'),
                $col(array($field('dl-place-address', lang('Address'), $input('dl-place-address', 'text', 'address', 'off'))), '12'),
                $col(array($field('dl-place-hours', lang('Opening hours'), $input('dl-place-hours', 'text', 'hours', 'off', false))), '12'),
                $col(array($field('dl-place-lat', lang('Latitude'), $input('dl-place-lat', 'number', 'latitude', 'off', false, array('kind' => 'number'),
                    array($attr('step', 'any'), $attr('min', '-90'), $attr('max', '90'))))), '6'),
                $col(array($field('dl-place-lng', lang('Longitude'), $input('dl-place-lng', 'number', 'longitude', 'off', false, array('kind' => 'number'),
                    array($attr('step', 'any'), $attr('min', '-180'), $attr('max', '180'))))), '6'),
            ), '3'),
            $field('dl-place-way', lang('How to get here'), $textarea('dl-place-way', 'getting_here', 2, false)),
            $submit(lang('Add')),
            $loop(array()),
        )),
    ),

    // The directory signed-in customers see.
    'staff_directory' => array(
        'page'   => 'staff_directory',
        'slug'   => lang('form-list'),
        'config' => array(
            'regionType'          => 'form_list_view',
            'custom_form_page_id' => '{{tab:staff_entry}}',
            'items_per_page'      => 24,
            'order_by_field'      => 'full_name',
            'order_by_direction'  => 'ASC',
            'search_enabled'      => true,
            'search_fields'       => array('full_name', 'job_title', 'department'),
            'search_width'        => 'half',
            'search_label'        => lang('Search by name or department...'),
            'empty_message'       => lang('The directory is empty for now.'),
        ),
        'tree'   => $widget_root(array(
            $row(array($loop(array(
                $col(array(
                    $el('div', 'd-flex align-items-start gap-3 h-100 p-4 rounded-3 bg-body-tertiary', lang('Person Card'), array(
                        $optional_image('photo', 'full_name', 'rounded-circle object-fit-cover', 'flex-shrink-0',
                            $portrait(lang('Ece Yalın'), 128), lang('Photo'), array('width' => '64', 'height' => '64')),
                        $el('div', 'min-w-0', lang('Details'), array(
                            $heading('h2', lang('Ece Yalın'), 'h6 fw-semibold mb-0', $bind('full_name')),
                            $para(lang('Sales Adviser'), 'small text-primary fw-semibold mb-2', $bind('job_title')),
                            $el('p', 'pg-hide-if-empty small mb-1', lang('Department'), array(
                                $icon('bi-diagram-3', 'text-primary me-1'),
                                $span(lang('Sales'), 'pg-field-value', lang('Value'), $bind('department')),
                            )),
                            $el('p', 'pg-hide-if-empty small mb-1 text-break', lang('Email'), array(
                                $icon('bi-envelope', 'text-primary me-1'),
                                $span('ece@example.com', 'pg-field-value', lang('Value'), $bind('email')),
                            )),
                            $el('p', 'pg-hide-if-empty small mb-1', lang('Phone'), array(
                                $icon('bi-telephone', 'text-primary me-1'),
                                $span('+90 555 000 00 00', 'pg-field-value', lang('Value'), $bind('phone')),
                            )),
                            $el('p', 'pg-hide-if-empty small text-body-secondary mt-2 mb-0', lang('A few words'), array(
                                $span(lang('Ask me about test drives, trade-ins and the paperwork of a sale.'), 'pg-field-value', lang('Value'), $bind('bio')),
                            )),
                        )),
                    )),
                ), '6', '4'),
            ))), '4'),
        )),
    ),
);

return array('pages' => $account_pages, 'widgets' => $account_widgets);
