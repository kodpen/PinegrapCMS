<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Planetarium", the account and staff part: signing in,
 * up and out, My Account and its pages, the staff directory, the staff
 * area (the way to the visit requests, the dome shows and telescope
 * nights, the news' article form with its first articles, the directory's
 * form), the account e-mails, and the widgets that draw them (the account
 * bar's login region and My Account included). Included after parts.php,
 * cards.php and mail.php in the same scope; returns
 * array('pages' => ..., 'widgets' => ...).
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
$sign_page = function ($key, $name, $title, $widget_key, $folder = 'public') use ($page, $widget, $el, $container) {
    return array(
        'key'     => $key,
        'name'    => $name,
        'folder'  => $folder,
        'title'   => $title,
        'search'  => false,
        'sitemap' => false,
        'tree'    => $page(array(
            $el('section', 'py-5', lang('Content'), array($container(array($widget($widget_key))))),
        )),
    );
};
$account_pages[] = $sign_page('login', lang('login'), lang('Log In'), 'login');
$account_pages[] = $sign_page('register', lang('register'), lang('Sign Up'), 'register');
$account_pages[] = $sign_page('forgot_password', lang('forgot-password'), lang('Forgot Password'), 'forgot_password');
$account_pages[] = $sign_page('set_password', lang('set-password'), lang('Set Password'), 'set_password');
$account_pages[] = $sign_page('logout', lang('logout'), lang('Logout'), 'logout');

// ── My account ──────────────────────────────────────────────────────────

// The member's own pages, behind the registration folder: the overview
// with the invoices and the security settings under it, then the profile,
// the password, the e-mail preferences and, with the shop, the address book.
$account_pages[] = array(
    'key'     => 'my_account',
    'name'    => lang('my-account'),
    'folder'  => 'registration',
    'title'   => lang('My Account'),
    'search'  => false,
    'sitemap' => false,
    'tree'    => $page(array(
        $widget('my_account'),
        $el('section', 'pb-5', lang('Account Settings'), array(
            $container(array($widget('account_invoices'), $widget('account_security'))),
        )),
    )),
);
$account_pages[] = $sign_page('profile', lang('my-profile'), lang('My Profile'), 'profile', 'registration');
$account_pages[] = $sign_page('change_password', lang('change-password'), lang('Change Password'), 'change_password', 'registration');
$account_pages[] = $sign_page('email_preferences', lang('email-preferences'), lang('Email Preferences'), 'email_preferences', 'registration');
$account_pages[] = array_merge($sign_page('address_book', lang('address-book'), lang('Address Book'), 'address_book', 'registration'),
    array('requires' => 'ecommerce'));

// The planetarium's team as signed-in visitors see it: the staff's own
// list, kept from the staff area.
$account_pages[] = array(
    'key'     => 'staff_directory',
    'name'    => lang('staff-directory'),
    'folder'  => 'registration',
    'title'   => lang('Staff Directory'),
    'search'  => false,
    'sitemap' => false,
    'tree'    => $page(array(
        $page_header(lang('Staff Directory'), lang('The astronomers, the education team and the box office, what each of them looks after and how to reach them.'), array(), false),
        $el('section', 'py-5', lang('Directory'), array(
            $container(array($widget('staff_directory'))),
        )),
    )),
);

// ── The staff area ──────────────────────────────────────────────────────

// Behind the private folder: the welcome on the night ground with the way
// to the visit requests and tonight's telescope night, then the staff's
// shortcuts.
$staff_shortcut = function ($icon_name, $title, $text, $href) use ($el, $heading, $para, $col, $icon_tile) {
    return $col(array(
        $el('a', 'ppm-card d-flex align-items-start gap-3 h-100 p-4 rounded-3 border text-decoration-none link-body-emphasis', $title, array(
            $icon_tile($icon_name),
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
        $night(array(
            $container(array(
                $row(array(
                    $col(array(
                        $span(lang('Staff only'), 'badge text-bg-primary mb-3', lang('Badge')),
                        $heading('h1', lang('Welcome to the staff area'), 'ppm-display display-5 fw-semibold mb-3'),
                        $para(lang('The visit requests, the dome shows, the telescope nights, the conversations and the news are kept here. Open a request and press Change Status when you confirm it; what you write under it reaches the teacher by e-mail. Call a telescope night off on its own page, before the visitors set out.'), 'lead text-body-secondary mb-4'),
                        $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                            $link(lang('Visit Requests'), '{{page:staff_visits}}', 'btn btn-primary px-4'),
                            $link(lang('Telescope Nights'), '{{page:nights}}', 'btn btn-secondary px-4'),
                            $link(lang('Open the control panel'), $panel_url, 'btn btn-outline-secondary px-4'),
                        )),
                    ), '', '8'),
                )),
            )),
        ), 'py-5', lang('Staff Welcome')),
        $el('section', 'py-5', lang('Shortcuts'), array(
            $container(array(
                $section_header(lang('Shortcuts'), lang('Everything the box office, the education team and the astronomers keep.')),
                $row(array(
                    $staff_shortcut('bi-backpack', lang('Visit Requests'), lang('Every school and group request, newest first. Open one to confirm it, put it on the waiting list or cancel it.'), '{{page:staff_visits}}'),
                    $staff_shortcut('bi-camera-reels', lang('New Dome Show'), lang('Add a show on its day with its showtimes; it stays in the programme until its day has passed.'), '{{page:show_new}}'),
                    $staff_shortcut('bi-binoculars', lang('New Telescope Night'), lang('Add a night with its target and place; change its status on its own page when the sky decides.'), '{{page:night_new}}'),
                    $staff_shortcut('bi-journal-text', lang('New Article'), lang('Write for the news; the article appears there as soon as you send it.'), '{{page:blog_new}}'),
                    $staff_shortcut('bi-chat-dots', lang('All Conversations'), lang('Every message from the contact page. Answer below each one.'), '{{page:inbox}}'),
                    $staff_shortcut('bi-geo-alt', lang('Add a Place'), lang('Add a place to the map on the visit page: the dome, the dark-sky site, a bus stop.'), '{{page:place_entry}}'),
                    $staff_shortcut('bi-person-lines-fill', lang('Add to the Staff Directory'), lang('Add a member of the team to the directory signed-in visitors see.'), '{{page:staff_entry}}'),
                ), '4'),
                $el('div', 'alert alert-secondary d-flex gap-2 mt-4 mb-0', lang('Access Note'), array(
                    $icon('bi-info-circle', 'mt-1'),
                    $span(lang('Only the site staff and the users given access to the private folder see these pages. To let someone in, open their account under Users and tick the folder in Private Content Access.'), '', lang('Text')),
                )),
            )),
        )),
    )),
);

// The news' first articles, written into its form when the form is made:
// the template carries them, so they are there on every site. Each is
// edited or deleted like any other post. None names a date: the article's
// date is the record's own, and the sky they speak of comes back.
$post_body = function ($paragraphs) {
    return implode("\n\n", $paragraphs);
};
$sample_posts = array(
    array(
        'title'       => lang('What to look for in the sky this month'),
        'summary'     => lang('Saturn low in the south after dark, a bright star cluster overhead and the Moon passing both: what to see with your own eyes.'),
        'content'     => $post_body(array(
            lang('Step away from the street lights and give your eyes twenty minutes; the sky fills up while you wait.'),
            lang('Saturn is the steady yellow light low in the south after dark. Binoculars will not show its rings, but our telescopes will.'),
            lang('Come to a telescope night to see it closer; the astronomers point the telescopes and tell you what you are looking at.'),
        )),
        'cover_image' => $photo('news-1', 1200, 675),
    ),
    array(
        'title'       => lang('A new dome show for small children'),
        'summary'     => lang('Thirty minutes under the dome with a friendly guide to the Moon and the stars, made for children from three.'),
        'content'     => $post_body(array(
            lang('Our youngest visitors asked where the Sun goes at night. The new show answers, slowly and with the lights never fully down.'),
            lang('It lasts thirty minutes, so small children stay with it to the end, and a grown-up may sit with them on the floor cushions.'),
            lang('It runs every weekend morning; the times are on the Dome Shows page.'),
        )),
        'cover_image' => $photo('news-2', 1200, 675),
    ),
    array(
        'title'       => lang('The great refractor is back'),
        'summary'     => lang('After a winter of careful cleaning, the observatory\'s oldest telescope opens its dome again for telescope nights.'),
        'content'     => $post_body(array(
            lang('The great refractor has shown the Moon to visitors for longer than any of us has worked here.'),
            lang('Its lens was cleaned by hand and its clockwork drive set again, so it follows a planet for a whole evening.'),
            lang('Book a telescope night at the Main Dome to look through it; the Moon and the planets are its best targets.'),
        )),
        'cover_image' => $photo('news-3', 1200, 675),
    ),
    array(
        'title'       => lang('How a school visit runs'),
        'summary'     => lang('From the request to the bus home: the dome show, the workshop and the questions your pupils will ask on the way back.'),
        'content'     => $post_body(array(
            lang('Send a visit request with the grade and the number of pupils; the education team answers within two working days.'),
            lang('On the day, the class sees a dome show chosen for its grade, then builds a star map in the workshop room.'),
            lang('Teachers receive the lesson plan before the visit, so the class arrives with its questions ready.'),
        )),
        'cover_image' => $photo('news-4', 1200, 675),
    ),
);

// The staff's forms: the news, the places of the map and the staff
// directory.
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
            $page_header($title, $lead, array(), false),
            $el('section', 'py-5', lang('Content'), array(
                $container(array(
                    $row(array(
                        $col(array(
                            $el('div', 'card border-0 shadow-sm p-4', lang('Form Card'), array($widget($widget_key))),
                        ), '', '8'),
                    ), '', 'center'),
                )),
            )),
        )),
    );
};
$account_pages[] = $staff_form_page('blog_new', lang('new-article'), lang('New Article'),
    lang('Write the article; it appears in the news as soon as you send it.'), 'blog_form',
    array(
        'form_name'            => lang('News'),
        'collection'           => 1,
        'confirmation_message' => lang('The article is published.'),
        'confirmation_page_id' => '{{tab:blog}}',
        // The template's sample articles are written in when the form is
        // made, so the news and the home page do not open empty
        // (pg_cf_seed_sample_records()).
        'sample_records'       => $sample_posts,
        // The cover is the articles' share image (pg_cf_share_image_field_id()).
        'share_image_field'    => 'cover_image',
    ));
$account_pages[] = $staff_form_page('place_entry', lang('add-a-place'), lang('Add a Place'),
    lang('Each place is a card on the visit page, and a marker once the map is on.'), 'place_form',
    array(
        'form_name'            => lang('Planetarium Places'),
        'collection'           => 1,
        'schema_type'          => 'ItemPage',
        'confirmation_message' => lang('The place is on the visit page.'),
        'confirmation_page_id' => '{{tab:visit}}',
        'sample_records'       => $planetarium['places'],
    ));
$account_pages[] = $staff_form_page('staff_entry', lang('add-to-staff-directory'), lang('Add to the Staff Directory'),
    lang('Signed-in visitors see the directory from their account.'), 'staff_form',
    array(
        'form_name'            => lang('Staff Directory'),
        'collection'           => 1,
        'schema_type'          => 'ItemPage',
        'confirmation_message' => lang('The person is in the staff directory.'),
        'confirmation_page_id' => '{{tab:staff_directory}}',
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
// The visitor's first name after "Hello,", in an element of its own: a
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

// The account menu: the visit requests first, then the inbox and the
// account's own pages.
$account_links = array(
    $account_link('bi-backpack', lang('My Visits'), '{{page:my_visits}}'),
    $account_link('bi-inbox', lang('Inbox'), '{{page:inbox}}'),
    $account_link('bi-person-vcard', lang('My Profile'), '#', '__profile_url'),
);
if ($shop) $account_links[] = $account_link('bi-journal-bookmark', lang('Address Book'), '#', '__address_book_url');
$account_links[] = $account_link('bi-shield-lock', lang('Change Password'), '#', '__change_password_url');
$account_links[] = $account_link('bi-envelope-paper', lang('Email Preferences'), '#', '__email_preferences_url');
$account_links[] = $account_link('bi-person-lines-fill', lang('Staff Directory'), '{{page:staff_directory}}');
// Drawn only for the visitors the staff area's private folder lets in.
$account_links[] = $account_link('bi-person-badge', lang('Staff Area'), '#', '__staff_url', 'is_staff');

// A card of My Account: an icon tile, a title and a sentence, and its
// buttons.
$request_card = function ($name, $icon_name, $title, $text, $buttons) use ($el, $heading, $para, $icon_tile) {
    return $el('div', 'ppm-card p-4 rounded-3 border mb-4', $name, array(
        $el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-3', lang('Title'), array(
            $el('div', 'd-flex align-items-center gap-3', lang('Words'), array(
                $icon_tile($icon_name),
                $el('div', '', lang('Text'), array(
                    $heading('h2', $title, 'h5 fw-semibold mb-1'),
                    $para($text, 'small text-body-secondary mb-0'),
                )),
            )),
            $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), $buttons),
        )),
    ));
};

// ── Widgets ─────────────────────────────────────────────────────────────

$account_widgets = array(

    // The account bar's view of the session: the sign-in buttons, or the
    // member's menu. The bar sits on the night ground.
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
                $link(lang('Sign Up'), '#', 'btn btn-sm btn-secondary text-nowrap', array(), array('_bindings' => array('href' => '__register_url'))),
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
                    $login_page_item(lang('My Visits'), '{{page:my_visits}}'),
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

    // My Account: the visitor's card on the night ground, the menu beside
    // the visit requests' and the sky's cards, and the orders (drawn only
    // for a visitor who has any: tickets and memberships are orders).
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
                        $el('div', 'p-4 rounded-3 bg-body text-body mb-3', lang('Account Card'), array(
                            $para(lang('Welcome back'), 'small text-body-secondary mb-1'),
                            $heading('h1', lang('Jane Cooper'), 'ppm-display h4 fw-semibold mb-1', $bind('__display_name')),
                            $para(lang('jane.cooper@example.com'), 'small text-body-secondary mb-3', $bind('email_address')),
                            $link(lang('Log out'), '#', 'btn btn-sm btn-secondary', array(), array('_bindings' => array('href' => '__logout_url'))),
                        ), array('_attrs' => array($attr('data-bs-theme', 'dark')))),
                        $el('nav', 'list-group', lang('Account Menu'), $account_links, array('_attrs' => array($attr('aria-label', lang('My Account'))))),
                    ), '', '4'),
                    $col(array(
                        $request_card(lang('Visits Card'), 'bi-backpack', lang('Your school visits'),
                            lang('Bringing a class? Follow each visit request, its status and the education team\'s answers here.'), array(
                                $link(lang('My Visits'), '{{page:my_visits}}', 'btn btn-primary px-4'),
                                $link(lang('Request a School Visit'), '{{page:visit_request}}', 'btn btn-outline-primary px-4'),
                            )),
                        $request_card(lang('Sky Card'), 'bi-stars', lang('Under the dome and the telescopes'),
                            lang('Your tickets and memberships are in your orders below; show the receipt at the door.'), array(
                                $link(lang('Dome Shows'), '{{page:shows}}', 'btn btn-primary px-4'),
                                $link(lang('Telescope Nights'), '{{page:nights}}', 'btn btn-outline-primary px-4'),
                            )),
                        $heading('h2', lang('My Tickets'), 'h5 fw-semibold mb-3', $show_when('has_tickets')),
                        $el('div', 'mb-4', lang('My Tickets'), array(), array('_bindings' => array('section' => 'tickets'))),
                        $heading('h2', lang('My Orders'), 'h5 fw-semibold mb-3', $show_when('has_orders')),
                        $el('div', '', lang('Order History'), array(), array('_bindings' => array('section' => 'order_history'))),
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
    // The member's invoices and returns from the ERP, under the account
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
            $mail_para(lang('Your account is ready. Your visit requests, your messages and your tickets, and our answers to them, are all in one place.')),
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

    // The staff's article form: a news article with its cover.
    'blog_form' => array(
        'page'   => 'blog_new',
        'slug'   => 'form',
        'config' => array('regionType' => 'custom_form', 'form_source' => 'page'),
        'tree'   => $widget_root(array(
            $field('plm-post-title', lang('Title'), pg_cf_with_role($input('plm-post-title', 'text', 'title', 'off'), 'title')),
            $field('plm-post-summary', lang('Summary'), pg_cf_with_role($textarea('plm-post-summary', 'summary', 3), 'description')),
            $field('plm-post-cover', lang('Cover Image'), pg_cf_with_role($file('plm-post-cover', 'cover_image', 'public', 'image/*'), 'media')),
            $field('plm-post-content', lang('Content'), $textarea('plm-post-content', 'content', 14, true, array('wysiwyg' => true))),
            $submit(lang('Publish')),
            $loop(array()),
        )),
    ),

    // A place of the visit page's map; the coordinates put its marker on
    // it.
    'place_form' => array(
        'page'   => 'place_entry',
        'slug'   => 'form',
        'config' => array('regionType' => 'custom_form', 'form_source' => 'page'),
        'tree'   => $widget_root(array(
            $row(array(
                $col(array($field('plm-place-name', lang('Name'), $input('plm-place-name', 'text', 'name', 'off'))), '6'),
                $col(array($field('plm-place-phone', lang('Phone'), $input('plm-place-phone', 'tel', 'phone', 'off', false))), '6'),
                $col(array($field('plm-place-address', lang('Address'), $input('plm-place-address', 'text', 'address', 'off'))), '12'),
                $col(array($field('plm-place-hours', lang('Hours'), $input('plm-place-hours', 'text', 'hours', 'off', false))), '12'),
                $col(array($field('plm-place-lat', lang('Latitude'), $input('plm-place-lat', 'number', 'latitude', 'off', false, array('kind' => 'number'),
                    array($attr('step', 'any'), $attr('min', '-90'), $attr('max', '90'))))), '6'),
                $col(array($field('plm-place-lng', lang('Longitude'), $input('plm-place-lng', 'number', 'longitude', 'off', false, array('kind' => 'number'),
                    array($attr('step', 'any'), $attr('min', '-180'), $attr('max', '180'))))), '6'),
            ), '3'),
            $field('plm-place-way', lang('How to get here'), $textarea('plm-place-way', 'getting_here', 2, false)),
            $submit(lang('Add')),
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
                $col(array($field('plm-staff-name', lang('Full Name'), $input('plm-staff-name', 'text', 'full_name', 'off'))), '6'),
                $col(array($field('plm-staff-title', lang('Job Title'), $input('plm-staff-title', 'text', 'job_title', 'off'))), '6'),
                $col(array($field('plm-staff-department', lang('Department'), $input('plm-staff-department', 'text', 'department', 'off', false))), '6'),
                $col(array($field('plm-staff-photo', lang('Photo'), $file('plm-staff-photo', 'photo', 'public', 'image/*'))), '6'),
                $col(array($field('plm-staff-email', lang('Email'), $input('plm-staff-email', 'email', 'email', 'off', false))), '6'),
                $col(array($field('plm-staff-phone', lang('Phone'), $input('plm-staff-phone', 'tel', 'phone', 'off', false))), '6'),
            ), '3'),
            $field('plm-staff-bio', lang('A few words'), $textarea('plm-staff-bio', 'bio', 3, false)),
            $submit(lang('Add')),
            $loop(array()),
        )),
    ),

    // The directory signed-in visitors see.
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
                    $el('div', 'ppm-card d-flex align-items-start gap-3 h-100 p-4 rounded-3 border', lang('Person Card'), array(
                        $optional_image('photo', 'full_name', 'rounded-circle object-fit-cover', 'flex-shrink-0',
                            $portrait($people[0]['name'], 128), lang('Photo'), '64'),
                        $el('div', 'min-w-0', lang('Details'), array(
                            $heading('h2', $people[0]['name'], 'h6 fw-semibold mb-0', $bind('full_name')),
                            $para($people[0]['role'], 'small text-primary fw-semibold mb-2', $bind('job_title')),
                            $el('p', 'pg-hide-if-empty small mb-1', lang('Department'), array(
                                $icon('bi-diagram-3', 'text-primary me-1'),
                                $span(lang('Observatory'), 'pg-field-value', lang('Value'), $bind('department')),
                            )),
                            $el('p', 'pg-hide-if-empty small mb-1 text-break', lang('Email'), array(
                                $icon('bi-envelope', 'text-primary me-1'),
                                $span('selin@example.com', 'pg-field-value', lang('Value'), $bind('email')),
                            )),
                            $el('p', 'pg-hide-if-empty small mb-1', lang('Phone'), array(
                                $icon('bi-telephone', 'text-primary me-1'),
                                $span('+90 555 000 00 00', 'pg-field-value', lang('Value'), $bind('phone')),
                            )),
                            $el('p', 'pg-hide-if-empty small text-body-secondary mt-2 mb-0', lang('A few words'), array(
                                $span($people[0]['bio'], 'pg-field-value', lang('Value'), $bind('bio')),
                            )),
                        )),
                    )),
                ), '6', '4'),
            ))), '4'),
        )),
    ),
);

return array('pages' => $account_pages, 'widgets' => $account_widgets);
