<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Bike Shop", the account and staff part: sign-in, sign-up,
 * the password pages and sign-out on the shop's steel workbench, My Account
 * with the rider's own requests, fit appointments and orders, the profile,
 * e-mail preferences and address book pages, the login region of the
 * account bar, the staff area with the newest service and fit requests, the
 * staff directory and its entry form, the News article form with the sample
 * posts, and the two account e-mails. Included after the other parts in the
 * same scope; returns array('pages' => ..., 'widgets' => ...).
 *
 * The account pages place the system widgets: the sign-in, password and
 * settings widgets open with the editor's own layout and take the look from
 * the theme; My Account, the login region, the lists, the forms and the
 * e-mails are drawn here in the shop's square, graphite and orange look.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

$account_pages = array();

// ── Sample records ──────────────────────────────────────────────────────

// Where each of the shop's people works: the staff directory's pick list.
$staff_areas = array(lang('Workshop'), lang('Shop Floor'), lang('Fitting Studio'), lang('Group Rides'));
$staff_area_of = array(0, 0, 2, 3);
$staff_mail = array('workshop@example.com', 'service@example.com', 'fitting@example.com', 'rides@example.com');

// The staff directory starts with the shop's people of the about page.
$sample_staff = array();
foreach ($people as $n => $p) {
    $sample_staff[] = array(
        'name'  => $p['name'],
        'role'  => $p['role'],
        'area'  => $staff_areas[$staff_area_of[$n]],
        'phone' => $shop['phone'],
        'email' => $staff_mail[$n],
        'bio'   => $p['bio'],
        'photo' => $portrait($p['name']),
    );
}

// The News starts with four posts from the workshop, the fitting studio
// and the rides; none of them names a date, so none reads as old.
$sample_posts = array(
    array(
        'title'       => lang('Five checks before the first warm weekend'),
        'summary'     => lang('Tyres, brakes, chain, bolts and lights: what to look at before the first long ride after the winter, and when to bring the bike to the workshop instead.'),
        'content'     => implode("\n", array(
            lang('Pump the tyres to the pressure on their sidewall and look for cuts in the tread.'),
            lang('Squeeze both brakes hard: the levers should stop well before the bar.'),
            lang('Run a rag along the chain; if it comes away black, clean and oil it.'),
            lang('Check the stem, the bars and the seat post are tight.'),
            lang('Charge the lights: the evenings are still short.'),
            lang('If anything rubs, squeals or slips, send a service request before the workshop\'s busy weeks.'),
        )),
        'cover_image' => $photo('post-checks', 1200, 675),
    ),
    array(
        'title'       => lang('Tubeless or inner tubes: what we fit and why'),
        'summary'     => lang('Fewer punctures and a softer ride, or a simple tube you can change at the roadside: how the workshop chooses with you.'),
        'content'     => implode("\n", array(
            lang('A tubeless tyre seals small holes by itself and runs at a lower pressure, so it grips better on gravel and rough roads.'),
            lang('An inner tube is cheap, quick to change and needs no sealant topped up every few months.'),
            lang('Most of our gravel and mountain bikes leave the shop tubeless; most city bikes keep their tubes.'),
            lang('Not sure? Ask for a safety check and we will look at your rims and tyres with you.'),
        )),
        'cover_image' => $photo('post-tubeless', 1200, 675),
    ),
    array(
        'title'       => lang('What happens in a full bike fit'),
        'summary'     => lang('A talk about how you ride, a flexibility check, then the saddle, bars and cleats set while you pedal: two and a half hours in the fitting studio.'),
        'content'     => implode("\n", array(
            lang('The fit starts with a talk: how far you ride, what hurts and what you would like to ride next.'),
            lang('A short flexibility check tells the fitter how far you can reach without strain.'),
            lang('Then you ride your own bike on the trainer while the saddle, the bars and the cleats are set, and the changes are filmed.'),
            lang('You leave with a fit sheet of your numbers and a follow-up visit within six weeks.'),
        )),
        'cover_image' => $photo('post-fit', 1200, 675),
    ),
    array(
        'title'       => lang('Your first group ride: what to expect'),
        'summary'     => lang('Hand signals, riding two abreast and what no-drop means: a short guide for riders joining a group ride for the first time.'),
        'content'     => implode("\n", array(
            lang('Choose a social, no-drop ride: the group waits at the top of every climb.'),
            lang('Come ten minutes early to meet the ride leader and check your tyres.'),
            lang('Point out holes and call out cars; the riders behind you cannot see the road.'),
            lang('Bring water, a spare tube and something to eat; the café stop is part of the ride.'),
        )),
        'cover_image' => $photo('post-group', 1200, 675),
    ),
);

// ── Page pieces ─────────────────────────────────────────────────────────

// What a rider's account keeps, beside the sign-in and sign-up forms.
$account_aside = function () use ($el, $heading, $para, $check_list) {
    return $el('aside', 'p-4 bg-body border-start border-4 border-dark', lang('What Your Account Keeps'), array(
        $heading('h2', lang('What your account keeps'), 'pbs-display h5 text-uppercase mb-3'),
        $check_list(array(
            lang('Your service requests, their status and the workshop\'s messages'),
            lang('Your bike fit requests and fitting appointments'),
            lang('Your messages to the shop, in one inbox'),
            lang('Your orders, when you buy parts or accessories online'),
        ), 'list-unstyled small mb-3'),
        $para(lang('An account opens by itself when you send your first request; choose its password with Forgot Password.'), 'small text-body-secondary mb-0'),
    ));
};

// A sign-in page: the widget on the steel surface, with the account's
// contents under it where $aside. The widget's starter layout brings its own
// container, centred column and card (its title is the page's h1), so the
// widget is placed straight in the section: inside a column of the page it
// drew a second column inside the first and the form was squeezed to about
// 100 px. 'pbs-sign-in' squares the widget's card and gives it the orange
// top edge; the aside takes the width of the sign-in column under it.
$sign_in_page = function ($key, $name, $title, $widget_key, $meta, $aside = false) use ($page, $el, $container, $row, $col, $widget, $account_aside) {
    $children = array($widget($widget_key));
    if ($aside) {
        $wide = ($widget_key === 'registration');
        $children[] = $container(array($row(array($col(array($account_aside()), $wide ? '8' : '6', $wide ? '6' : '5')), '', 'center')), 'pb-4');
    }
    return array(
        'key'              => $key,
        'name'             => $name,
        'folder'           => 'public',
        'title'            => $title,
        'meta_description' => $meta,
        'search'           => false,
        'sitemap'          => false,
        'noindex'          => true,
        'tree'             => $page(array(
            $el('section', 'pbs-workbench pbs-sign-in py-4 bg-body-tertiary border-bottom border-4 border-primary', lang('Content'), $children),
        )),
    );
};

// A page of the signed-in account: the page header and the widget in the
// reading column, the way back to My Account beside it.
$account_page = function ($key, $name, $title, $lead, $widget_key) use ($page, $page_header, $el, $container, $row, $col, $widget, $icon, $span) {
    return array(
        'key'     => $key,
        'name'    => $name,
        'folder'  => 'registration',
        'title'   => $title,
        'search'  => false,
        'sitemap' => false,
        'noindex' => true,
        'tree'    => $page(array(
            $page_header($title, $lead, array(
                $el('a', 'd-inline-flex align-items-center gap-1 small fw-semibold link-primary text-decoration-none mt-3', lang('Link'), array(
                    $icon('bi-arrow-left'),
                    $span(lang('Back to My Account'), '', lang('Link Text')),
                ), array('href' => '{{page:my_account}}')),
            )),
            $el('section', 'py-5', lang('Content'), array(
                $container(array(
                    $row(array($col(array($widget($widget_key)), '', '8')), '', 'center'),
                )),
            )),
        )),
    );
};

// A staff form page: the page header and the form on a square card with a
// graphite top edge.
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
                            $el('div', 'card rounded-0 border-0 border-top border-4 border-dark shadow-sm', lang('Form Card'), array(
                                $el('div', 'card-body p-4 p-lg-5', lang('Card Body'), array($widget($widget_key))),
                            )),
                        ), '', '8'),
                    ), '', 'center'),
                )),
            )),
        )),
    );
};

// A card of My Account's grid: the cell itself is the link, so a link the
// site has no page for leaves with its cell. $href is a page placeholder or
// a bound address (a token starting with __).
$account_card = function ($icon_name, $title, $text, $href, $flag = '') use ($el, $heading, $para, $icon) {
    $props = (strpos($href, '__') === 0)
        ? array('href' => '#', '_bindings' => array('href' => $href))
        : array('href' => $href);
    if ($flag !== '') $props['_bindings']['eo_visible_if'] = $flag;
    return $el('a', 'col-sm-6 col-lg-4 link-body-emphasis text-decoration-none', lang('Account Link'), array(
        $el('div', 'h-100 p-3 border border-2 d-flex align-items-start gap-3', lang('Card'), array(
            $el('span', 'pg-bike-key text-bg-secondary flex-shrink-0', lang('Icon Box'), array($icon($icon_name))),
            $el('div', '', lang('Text'), array(
                $heading('h3', $title, 'pbs-display h6 text-uppercase mb-1'),
                $para($text, 'small text-body-secondary mb-0'),
            )),
        )),
    ), $props);
};

// The newest requests of one kind on the staff area: the staff's rows of
// the requests part, five at most, and the way to the whole list.
$staff_newest = function ($form_key, $view_key, $row_builder, $empty) use ($widget_root, $el, $loop) {
    return array(
        'page'   => 'staff',
        'slug'   => lang('form-list'),
        'config' => array(
            'regionType'          => 'form_list_view',
            'custom_form_page_id' => '{{tab:' . $form_key . '}}',
            'detail_page_id'      => '{{tab:' . $view_key . '}}',
            'items_per_page'      => 5,
            'max_results'         => 5,
            'order_by_field'      => 'submitted_date_and_time',
            'order_by_direction'  => 'DESC',
            'empty_message'       => $empty,
        ),
        'tree'   => $widget_root(array(
            $el('div', 'list-group list-group-flush border-top border-bottom', lang('Request List'), array($loop(array($row_builder(true))))),
        )),
    );
};

// A box of the staff area that leads to another staff page.
$staff_box = function ($icon_name, $title, $text, $button, $href) use ($el, $heading, $para, $link, $icon, $col) {
    return $col(array(
        $el('div', 'h-100 p-4 bg-body-tertiary border-start border-4 border-primary', $title, array(
            $icon($icon_name, 'fs-3 text-primary d-block mb-2'),
            $heading('h3', $title, 'pbs-display h5 text-uppercase mb-2'),
            $para($text, 'small text-body-secondary mb-3'),
            $link($button, $href, 'btn btn-sm btn-outline-secondary px-3'),
        )),
    ), '6', '4');
};

// ── Sign-in and the password pages ──────────────────────────────────────

$account_pages[] = $sign_in_page('login', lang('login'), lang('Log In'), 'login',
    lang('Sign in to follow your service requests, bike fit appointments, messages and orders at the bike shop.'), true);
$account_pages[] = $sign_in_page('register', lang('register'), lang('Sign Up'), 'registration',
    lang('Open an account at the bike shop to follow your service requests, bike fit appointments and orders.'), true);
$account_pages[] = $sign_in_page('forgot_password', lang('forgot-password'), lang('Forgot Password'), 'forgot_password',
    lang('Forgot your password? Ask for a link to choose a new one.'));
$account_pages[] = $sign_in_page('set_password', lang('set-password'), lang('Set Password'), 'set_password',
    lang('Choose the password of your account.'));
$account_pages[] = $sign_in_page('logout', lang('logout'), lang('Log Out'), 'logout',
    lang('Sign out of your account on this device.'));

// ── My Account and its pages ────────────────────────────────────────────

$account_pages[] = array(
    'key'     => 'my_account',
    'name'    => lang('my-account'),
    'folder'  => 'registration',
    'title'   => lang('My Account'),
    'search'  => false,
    'sitemap' => false,
    'noindex' => true,
    'tree'    => $page(array(
        $page_header(lang('My Account'), lang('Your bike\'s requests, your fit appointments, your orders and your settings, in one place.')),
        $el('section', 'py-5', lang('Content'), array(
            $container(array($widget('my_account'))),
        )),
        $el('section', 'py-5 border-top', lang('Security and Invoices'), array(
            $container(array(
                $row(array(
                    $col(array($widget('account_security')), '', '6'),
                    $col(array($widget('account_invoices')), '', '6'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
    )),
);
$account_pages[] = $account_page('profile', lang('my-profile'), lang('My Profile'),
    lang('Your name, address and phone number, as the workshop uses them for your requests.'), 'profile');
$account_pages[] = $account_page('change_password', lang('change-password'), lang('Change Password'),
    lang('Choose a new password for your account.'), 'change_password');
$account_pages[] = $account_page('email_preferences', lang('email-preferences'), lang('Email Preferences'),
    lang('Choose the e-mails you would like from the shop: the newsletter, workshop offers and ride plans.'), 'email_preferences');
$account_pages[] = array_merge($account_page('address_book', lang('address-book'), lang('Address Book'),
    lang('The addresses parts and accessories can be posted to.'), 'address_book'), array('requires' => 'ecommerce'));

// ── The staff pages ─────────────────────────────────────────────────────

// The staff area: the newest service and fit requests side by side, then
// the ways to the directory, the News and the rides.
$account_pages[] = array(
    'key'     => 'staff',
    'name'    => lang('staff'),
    'folder'  => 'private',
    'title'   => lang('Staff Area'),
    'search'  => false,
    'sitemap' => false,
    'noindex' => true,
    'tree'    => $staff_page(array(
        $page_header(lang('Staff Area'), lang('The newest service and fit requests at a glance, and the ways to the rest of the staff pages.')),
        $el('section', 'py-5', lang('Newest Requests'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $section_header(lang('Newest service requests'), '', lang('All service requests'), '{{page:staff_services}}'),
                        $widget('staff_newest_services'),
                    ), '', '6'),
                    $col(array(
                        $section_header(lang('Newest fit requests'), '', lang('All fit requests'), '{{page:staff_fits}}'),
                        $widget('staff_newest_fits'),
                    ), '', '6'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
        $el('section', 'py-5 border-top', lang('Staff Pages'), array(
            $container(array(
                $section_header(lang('More for the staff')),
                $row(array(
                    $staff_box('bi-person-vcard', lang('Staff Directory'), lang('Who works in the workshop, the shop and the fitting studio, and how to reach them.'),
                        lang('Open the directory'), '{{page:staff_directory}}'),
                    $staff_box('bi-pencil-square', lang('New Article'), lang('Write a post for the News page: a workshop tip, a new bike or a story from a ride.'),
                        lang('Write an article'), '{{page:blog_new}}'),
                    $staff_box('bi-signpost-split', lang('New Group Ride'), lang('Add a ride to the calendar with its day, pace and meeting point.'),
                        lang('Add a ride'), '{{page:ride_new}}'),
                ), '4'),
            )),
        )),
    )),
);

// The staff directory: the shop's people, with a search.
$account_pages[] = array(
    'key'     => 'staff_directory',
    'name'    => lang('staff-directory'),
    'folder'  => 'private',
    'title'   => lang('Staff Directory'),
    'search'  => false,
    'sitemap' => false,
    'noindex' => true,
    'tree'    => $staff_page(array(
        $page_header(lang('Staff Directory'), lang('Who works in the workshop, the shop and the fitting studio, and how to reach them.'), array(
            $link(lang('Add a Team Member'), '{{page:staff_entry}}', 'btn btn-sm btn-primary px-3 mt-3'),
        )),
        $el('section', 'py-5', lang('Content'), array(
            $container(array($widget('staff_directory_list'))),
        )),
    )),
);

// A person of the directory: the staff entry form is the collection the
// directory lists; the shop's people are written in when it is made.
$account_pages[] = $staff_form_page('staff_entry', lang('add-team-member'), lang('Add a Team Member'),
    lang('A person of the shop for the staff directory: their role, where they work and how to reach them.'), 'staff_entry_form', array(
        'form_name'            => lang('Staff Directory'),
        'collection'           => 1,
        'schema_type'          => 'ItemPage',
        'confirmation_message' => lang('The team member is in the staff directory.'),
        'confirmation_page_id' => '{{tab:staff_directory}}',
        'sample_records'       => $sample_staff,
    ));

// A News article: the blog's form, which the News lists and the post page
// read; the sample posts are written in when it is made.
$account_pages[] = $staff_form_page('blog_new', lang('new-article'), lang('New Article'),
    lang('Write a post for the News page: a workshop tip, a new bike or a story from a ride.'), 'blog_form', array(
        'form_name'            => lang('News'),
        'collection'           => 1,
        'confirmation_message' => lang('The article is published.'),
        'confirmation_page_id' => '{{tab:blog}}',
        'sample_records'       => $sample_posts,
        'share_image_field'    => 'cover_image',
    ));

// ── The account e-mails ─────────────────────────────────────────────────

$account_pages[] = array_merge($mail_settings, array(
    'key'   => 'email_account_welcome',
    'name'  => lang('email-account-welcome'),
    'title' => lang('Account Welcome E-mail'),
    'tree'  => $mail_page(array($widget('account_welcome_email'))),
));
$account_pages[] = array_merge($mail_settings, array(
    'key'   => 'email_password_reset',
    'name'  => lang('email-password-reset'),
    'title' => lang('Password Reset E-mail'),
    'tree'  => $mail_page(array($widget('password_reset_email'))),
));

// The greeting of an account e-mail: the member's first name.
$account_greeting = function () use ($el, $span, $bind, $mail_style) {
    return $el('p', 'mb-3', lang('Greeting'), array(
        $span(lang('Hello') . ' ', '', lang('Text')),
        $span(lang('Jane'), '', lang('First Name'), $bind('__user_first_name')),
    ), $mail_style('margin:0 0 16px'));
};

// ── Widgets ─────────────────────────────────────────────────────────────

$account_widgets = array(

    // The sign-in, sign-up and password widgets open with the editor's own
    // layouts; their settings name the pages they lead to.
    'login' => array(
        'page'   => 'login',
        'slug'   => lang('login'),
        'config' => array(
            'regionType'              => 'login_form',
            'redirect_page_id'        => '{{tab:my_account}}',
            'forgot_password_page_id' => '{{tab:forgot_password}}',
            'register_page_id'        => '{{tab:register}}',
        ),
        'tree'   => 'starter',
    ),
    'registration' => array(
        'page'   => 'register',
        'slug'   => lang('register'),
        'config' => array(
            'regionType'            => 'registration',
            'redirect_page_id'      => '{{tab:my_account}}',
            'login_page_id'         => '{{tab:login}}',
            'welcome_email_page_id' => '{{tab:email_account_welcome}}',
            'welcome_email_subject' => lang('Welcome to the bike shop'),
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
            'reset_email_subject' => lang('Choose a new password'),
        ),
        'tree'   => 'starter',
    ),
    'set_password' => array(
        'page'   => 'set_password',
        'slug'   => lang('set-password'),
        'config' => array(
            'regionType'              => 'set_password',
            'redirect_page_id'        => '{{tab:my_account}}',
            'forgot_password_page_id' => '{{tab:forgot_password}}',
        ),
        'tree'   => 'starter',
    ),
    'logout' => array(
        'page'   => 'logout',
        'slug'   => lang('logout'),
        'config' => array('regionType' => 'logout', 'login_page_id' => '{{tab:login}}'),
        'tree'   => 'starter',
    ),

    // My Account: the greeting, the rider's bike (requests, fit, inbox),
    // the account's own pages as a grid of square cards, the staff area for
    // the staff, then the fit appointments and the orders while there are
    // any. A link the site has no page for leaves with its card.
    'my_account' => array(
        'page'   => 'my_account',
        'slug'   => lang('my-account'),
        'config' => array(
            'regionType'            => 'my_account',
            'login_page_id'         => '{{tab:login}}',
            'redirect_to_login'     => true,
            'staff_page_id'         => '{{tab:staff}}',
            'not_logged_in_message' => lang('Sign in to see your account.'),
        ),
        'tree'   => $widget_root(array(
            $el('div', 'alert alert-warning rounded-0 d-flex flex-wrap gap-2 pg-hide-if-empty', lang('Signed Out'), array(
                $el('span', 'pg-field-value', lang('Message'), array(), array_merge(array('text' => lang('Sign in to see your account.')), $bind('not_logged_in'))),
                $link(lang('Log In'), '{{page:login}}', 'alert-link'),
            )),
            $el('div', 'd-flex flex-wrap align-items-center gap-3 pb-4 mb-4 border-bottom', lang('Greeting'), array(
                $el('span', 'pg-bike-key text-bg-primary fs-4', lang('Icon Box'), array($icon('bi-person'))),
                $el('div', '', lang('Text'), array(
                    $el('p', 'h4 pbs-display text-uppercase mb-1', lang('Name'), array(
                        $span(lang('Hello') . ' ', '', lang('Text')),
                        $span(lang('Jane'), '', lang('First Name'), $bind('first_name')),
                    )),
                    $el('p', 'small text-body-secondary mb-0', lang('Email'), array(
                        $span('jane.cooper@example.com', '', lang('Email'), $bind('email_address')),
                    )),
                )),
            )),
            $el('div', 'mb-5', lang('Your Bike'), array(
                $heading('h2', lang('Your bike'), 'pbs-display h4 text-uppercase mb-3'),
                $el('div', 'row g-3', lang('Cards'), array(
                    $account_card('bi-wrench-adjustable', lang('My Service Requests'), lang('Each repair, its status and the workshop\'s messages.'), '{{page:my_services}}'),
                    $account_card('bi-person-arms-up', lang('My Fit Requests'), lang('Your bike fit requests and what the fitter wrote.'), '{{page:my_fits}}'),
                    $account_card('bi-inbox', lang('Inbox'), lang('Your messages to the shop and our answers.'), '{{page:inbox}}'),
                )),
                $link(lang('Request a Service'), '{{page:service_request}}', 'btn btn-primary px-4 mt-4'),
            )),
            $el('div', 'mb-5', lang('Your Account'), array(
                $heading('h2', lang('Your account'), 'pbs-display h4 text-uppercase mb-3'),
                $el('div', 'row g-3', lang('Cards'), array(
                    $account_card('bi-person', lang('My Profile'), lang('Your name, address and phone number.'), '__profile_url'),
                    $account_card('bi-key', lang('Change Password'), lang('Choose a new password.'), '__change_password_url'),
                    $account_card('bi-envelope', lang('Email Preferences'), lang('The newsletter, workshop offers and ride plans.'), '__email_preferences_url'),
                    $account_card('bi-geo-alt', lang('Address Book'), lang('Where parts and accessories are posted.'), '__address_book_url'),
                    $account_card('bi-tools', lang('Staff Area'), lang('The newest requests and the staff pages.'), '__staff_url', 'is_staff'),
                    $account_card('bi-box-arrow-right', lang('Log Out'), lang('Sign out on this device.'), '__logout_url'),
                )),
            )),
            $el('div', 'mb-5', lang('Fit Appointments'), array(
                $heading('h2', lang('Your bike fit appointments'), 'pbs-display h4 text-uppercase mb-3'),
                $el('div', '', lang('Appointments'), array(), array('_bindings' => array('section' => 'bookings'))),
            ), $show_when('has_bookings')),
            $el('div', 'mb-0', lang('Orders'), array(
                $heading('h2', lang('Your orders'), 'pbs-display h4 text-uppercase mb-3'),
                $el('div', '', lang('Order History'), array(), array('_bindings' => array('section' => 'order_history'))),
            ), $show_when('has_orders')),
        )),
    ),
    'account_security' => array(
        'page'   => 'my_account',
        'slug'   => lang('account-security'),
        'config' => array('regionType' => 'account_security', 'login_page_id' => '{{tab:login}}'),
        'tree'   => 'starter',
    ),
    'account_invoices' => array(
        'page'   => 'my_account',
        'slug'   => lang('account-invoices'),
        'config' => array('regionType' => 'account_invoices'),
        'tree'   => 'starter',
    ),
    'profile' => array(
        'page'   => 'profile',
        'slug'   => lang('my-profile'),
        'config' => array('regionType' => 'account_profile', 'my_account_page_id' => '{{tab:my_account}}', 'login_page_id' => '{{tab:login}}'),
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
        'config' => array('regionType' => 'email_preferences', 'my_account_page_id' => '{{tab:my_account}}', 'login_page_id' => '{{tab:login}}'),
        'tree'   => 'starter',
    ),
    'address_book' => array(
        'page'     => 'address_book',
        'requires' => 'ecommerce',
        'slug'     => lang('address-book'),
        'config'   => array('regionType' => 'address_book', 'my_account_page_id' => '{{tab:my_account}}', 'login_page_id' => '{{tab:login}}'),
        'tree'     => 'starter',
    ),

    // The account bar's login region, on every page: Sign In and Register
    // for a visitor; for a rider, their initials and first name opening a
    // menu of their account, their requests, the inbox, the staff area for
    // the staff and Log Out.
    'login_region' => array(
        'page'   => '',
        'slug'   => lang('login-region'),
        'config' => array(
            'regionType'       => 'login_region',
            'login_page_id'    => '{{tab:login}}',
            'register_page_id' => '{{tab:register}}',
            'account_page_id'  => '{{tab:my_account}}',
            'staff_page_id'    => '{{tab:staff}}',
        ),
        'tree'   => $widget_root(array(
            $el('div', 'd-flex align-items-center gap-3', lang('Signed Out'), array(
                $el('a', 'd-inline-flex align-items-center gap-1 link-body-emphasis text-decoration-none fw-semibold', lang('Sign In Link'), array(
                    $icon('bi-person'),
                    $span(lang('Log In'), '', lang('Link Text')),
                ), array('href' => '#', '_bindings' => array('href' => '__login_url'))),
                $link(lang('Sign Up'), '#', 'btn btn-sm btn-primary px-3', array(), array('_bindings' => array('href' => '__register_url'))),
            ), $show_when('is_signed_out')),
            $el('div', 'dropdown', lang('Signed In'), array(
                $el('button', 'btn btn-link link-body-emphasis text-decoration-none p-0 border-0 d-inline-flex align-items-center gap-2 dropdown-toggle', lang('Account Toggle'), array(
                    $el('span', 'badge rounded-0 text-bg-secondary pbs-display', lang('Initials'), array(), array_merge(
                        array('text' => 'JC', '_attrs' => array($attr('aria-hidden', 'true'))), $bind('__user_initials'))),
                    $span(lang('Jane'), 'fw-semibold', lang('First Name'), $bind('__user_first_name')),
                ), array('_attrs' => array($attr('type', 'button'), $attr('data-bs-toggle', 'dropdown'), $attr('aria-expanded', 'false')))),
                $el('ul', 'dropdown-menu dropdown-menu-end rounded-0 shadow-sm small', lang('Account Menu'), array(
                    $el('li', '', lang('Menu Item'), array(
                        $link(lang('My Account'), '#', 'dropdown-item', array(), array('_bindings' => array('href' => '__my_account_url'))),
                    )),
                    $el('li', '', lang('Menu Item'), array($link(lang('My Service Requests'), '{{page:my_services}}', 'dropdown-item'))),
                    $el('li', '', lang('Menu Item'), array($link(lang('My Fit Requests'), '{{page:my_fits}}', 'dropdown-item'))),
                    $el('li', '', lang('Menu Item'), array($link(lang('Inbox'), '{{page:inbox}}', 'dropdown-item'))),
                    $el('li', '', lang('Menu Item'), array(
                        $link(lang('Staff Area'), '#', 'dropdown-item', array(), array('_bindings' => array('href' => '__staff_url'))),
                    ), $show_when('is_staff')),
                    $el('li', '', lang('Divider'), array($el('hr', 'dropdown-divider', lang('Divider')))),
                    $el('li', '', lang('Menu Item'), array(
                        $link(lang('Log Out'), '#', 'dropdown-item', array(), array('_bindings' => array('href' => '__logout_url'))),
                    )),
                )),
            ), $show_when('is_signed_in')),
        )),
    ),

    // The staff area's newest requests: the rows of the staff's lists.
    'staff_newest_services' => $staff_newest('service_request', 'service_view', $service_row, lang('No service requests yet.')),
    'staff_newest_fits'     => $staff_newest('fit_request', 'fit_view', $fit_row, lang('No fit requests yet.')),

    // The staff directory: a square card per person, with their photo when
    // there is one, where they work, how to reach them and their words.
    'staff_directory_list' => array(
        'page'   => 'staff_directory',
        'slug'   => lang('form-list'),
        'config' => array(
            'regionType'          => 'form_list_view',
            'custom_form_page_id' => '{{tab:staff_entry}}',
            'items_per_page'      => 24,
            'order_by_field'      => 'name',
            'order_by_direction'  => 'ASC',
            'search_enabled'      => true,
            'search_fields'       => array('name', 'role', 'area', 'email'),
            'search_width'        => 'half',
            'search_label'        => lang('Search by name, role or area...'),
            'empty_message'       => lang('No team members yet. Add the first one.'),
        ),
        'tree'   => $widget_root(array(
            $row(array($loop(array(
                $col(array(
                    $el('article', 'card h-100 rounded-0 border-0 border-top border-4 border-primary shadow-sm', lang('Person Card'), array(
                        $optional_image('photo', 'name', 'card-img-top rounded-0 object-fit-cover', 'ratio ratio-1x1 bg-body-tertiary',
                            $portrait($people[0]['name']), $people[0]['name']),
                        $el('div', 'card-body', lang('Card Body'), array(
                            $heading('h2', $people[0]['name'], 'pbs-display h5 text-uppercase mb-1', $bind('name')),
                            $para($people[0]['role'], 'small fw-semibold mb-2', $bind('role')),
                            $el('p', 'mb-3', lang('Area'), array(
                                $el('span', 'badge rounded-0 text-bg-secondary d-inline-flex align-items-center gap-1', lang('Badge'), array(
                                    $icon('bi-geo'),
                                    $span($staff_areas[0], '', lang('Area'), $bind('area')),
                                )),
                            )),
                            $el('dl', 'small mb-3', lang('Contact'), array(
                                $el('div', 'pg-hide-if-empty d-flex gap-2', lang('Phone'), array(
                                    $el('dt', 'fw-normal text-body-secondary', lang('Term'), array(), array('text' => lang('Phone'))),
                                    $el('dd', 'pg-field-value mb-1', lang('Value'), array(), array_merge(array('text' => $shop['phone']), $bind('phone'))),
                                )),
                                $el('div', 'pg-hide-if-empty d-flex gap-2', lang('Email'), array(
                                    $el('dt', 'fw-normal text-body-secondary', lang('Term'), array(), array('text' => lang('Email'))),
                                    $el('dd', 'pg-field-value text-break mb-0', lang('Value'), array(), array_merge(array('text' => $staff_mail[0]), $bind('email'))),
                                )),
                            )),
                            $para($people[0]['bio'], 'small text-body-secondary mb-3', $bind('bio')),
                            $edit_button(),
                        )),
                    )),
                ), '6', '4'),
            ))), '4'),
        )),
    ),

    // The staff entry form: one person of the directory.
    'staff_entry_form' => array(
        'page'   => 'staff_entry',
        'slug'   => 'form',
        'config' => array('regionType' => 'custom_form', 'form_source' => 'page'),
        'tree'   => $widget_root(array(
            $form_step(1, lang('The person')),
            $field('bikeshop-staff-name', lang('Name'), pg_cf_with_role($input('bikeshop-staff-name', 'text', 'name', 'off'), 'title')),
            $row(array(
                $col(array($field('bikeshop-staff-role', lang('Role'), $input('bikeshop-staff-role', 'text', 'role', 'off'))), '6'),
                $col(array($field('bikeshop-staff-area', lang('Works in'), pg_cf_with_role($select('bikeshop-staff-area', 'area', lang('Choose where they work…'), $staff_areas), 'category'))), '6'),
                $col(array($field('bikeshop-staff-phone', lang('Phone'), $input('bikeshop-staff-phone', 'tel', 'phone', 'off', false))), '6'),
                $col(array($field('bikeshop-staff-email', lang('Email'), $input('bikeshop-staff-email', 'email', 'email', 'off', false))), '6'),
            ), '3'),
            $field('bikeshop-staff-bio', lang('About them'), pg_cf_with_role($textarea('bikeshop-staff-bio', 'bio', 3, false), 'description'), 'mb-3',
                lang('One or two sentences: what they look after in the shop.')),
            $form_step(2, lang('Photo')),
            $field('bikeshop-staff-photo', lang('Photo'), pg_cf_with_role($file('bikeshop-staff-photo', 'photo', 'public', 'image/*'), 'media'), 'mb-4',
                lang('A square portrait works best.')),
            $submit(lang('Save')),
            $loop(array()),
        )),
    ),

    // The News article form: the title, the summary the lists show, the
    // words and the cover picture.
    'blog_form' => array(
        'page'   => 'blog_new',
        'slug'   => 'form',
        'config' => array('regionType' => 'custom_form', 'form_source' => 'page'),
        'tree'   => $widget_root(array(
            $field('bikeshop-blog-title', lang('Title'), pg_cf_with_role($input('bikeshop-blog-title', 'text', 'title', 'off'), 'title')),
            $field('bikeshop-blog-summary', lang('Summary'), pg_cf_with_role($textarea('bikeshop-blog-summary', 'summary', 3), 'description'), 'mb-3',
                lang('Two sentences for the News list and the home page.')),
            $field('bikeshop-blog-content', lang('Article'), pg_cf_with_role($textarea('bikeshop-blog-content', 'content', 12), 'content'), 'mb-3',
                lang('Line breaks are kept.')),
            $field('bikeshop-blog-cover', lang('Cover Image'), pg_cf_with_role($file('bikeshop-blog-cover', 'cover_image', 'public', 'image/*'), 'media'), 'mb-4',
                lang('The picture of the post and its share image.')),
            $submit(lang('Publish')),
            $loop(array()),
        )),
    ),

    // The welcome e-mail of a new account: the greeting, what the account
    // keeps and the way to it.
    'account_welcome_email' => array(
        'page'   => 'email_account_welcome',
        'slug'   => lang('account-email'),
        'config' => array('regionType' => 'account_email'),
        'tree'   => $widget_root(array(
            $mail_heading(lang('Welcome to the bike shop')),
            $account_greeting(),
            $mail_para(lang('Your account is open. Sign in with this e-mail address to follow your service requests and the workshop\'s messages, your bike fit appointments and your orders.')),
            $mail_box(array(
                $mail_para(lang('Bike needs a repair or a service? Send a service request, so the workshop knows the job and the day you can drop it off.'), 'mb-0', 'margin:0'),
            ), lang('Next Step')),
            $mail_button(lang('Open My Account'), '#', array('_bindings' => array('href' => '__my_account_url'))),
            $el('div', '', lang('Confirm my address'), array(
                $mail_button(lang('Confirm my address'), '#', array('_bindings' => array('href' => '__confirm_address_url'))),
                $mail_para(lang('Opened in the browser where you signed up, the link confirms your address and nothing else changes.'), 'small text-body-secondary mb-3', 'font-size:13px;color:#4b5563;margin:0 0 16px'),
                $mail_para(lang('Opened anywhere else, it asks you for a new password, signs out every device and removes the passkeys, two-step sign-in and connected sign-in providers of the account.'), 'small text-body-secondary mb-3', 'font-size:13px;color:#4b5563;margin:0 0 16px'),
            ), $show_when('can_confirm_address')),
        )),
    ),

    // The password reset e-mail: the link to choose a new password.
    'password_reset_email' => array(
        'page'   => 'email_password_reset',
        'slug'   => lang('account-email'),
        'config' => array('regionType' => 'account_email'),
        'tree'   => $widget_root(array(
            $mail_heading(lang('Choose a new password')),
            $account_greeting(),
            $mail_para(lang('We received a request to reset the password of your account at the bike shop. Choose a new one with the button below.')),
            $mail_button(lang('Choose a New Password'), '#', array('_bindings' => array('href' => '__set_password_url'))),
            $mail_para(lang('The link works for a day. If you did not ask for it, ignore this e-mail: your password stays as it is.'), 'small text-body-secondary mb-0', 'margin:0;font-size:13px;color:#4b5563'),
        )),
    ),
);

return array('pages' => $account_pages, 'widgets' => $account_widgets);
