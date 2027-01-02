<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Charity", the account and staff part: signing in, up
 * and out, My Account and its pages (My Pledges among them), the staff
 * directory, the staff area (the way to the volunteers and the pledges,
 * the campaign, event, report and News forms, the News' post form with its
 * first stories, the directory's form, the staff's list of every pledge),
 * the account e-mails, and the widgets that draw them (the account bar's
 * login region and My Account included). Included after parts.php,
 * mail.php and forms.php in the same scope; returns
 * array('pages' => ..., 'widgets' => ...).
 *
 * A pledge is a record of the Pledges form on the donate page (donate.php);
 * its lists here are drawn with the form-record builders of forms.php, as
 * the volunteers' lists are.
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
// shop is on (the address book and the gifts are shop pages).
$panel_url = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : '') . '/welcome.php';
$shop      = pg_design_template_shop_on();

// A sample portrait: the person's initials in neutral greys, until
// the member's own picture or the colleague's photo takes its place. The
// initials follow the name in the site's language.
$member_portrait = function ($name, $size = 128) {
    $initials = '';
    foreach (array_slice(preg_split('/\s+/u', trim($name)), 0, 2) as $w) $initials .= mb_strtoupper(mb_substr($w, 0, 1, 'UTF-8'), 'UTF-8');
    return 'https://placehold.co/' . (int)$size . 'x' . (int)$size . '/f1f5f9/334155?text=' . rawurlencode($initials !== '' ? $initials : 'M');
};

$account_pages = array();

// ── Signing in and out ──────────────────────────────────────────────────

// A page that only places its widget, in the public folder unless it says
// otherwise. The account pages leave the newsletter band off.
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

// The supporter's own pages, behind the registration folder: the overview
// with the invoices and the security settings under it, then the profile,
// the password, the e-mail preferences and, with the shop, the address book.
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

// My Pledges: the donor's pledges (for the staff, everybody's).
$account_pages[] = array(
    'key'     => 'my_pledges',
    'name'    => lang('my-pledges'),
    'folder'  => 'registration',
    'title'   => lang('My Pledges'),
    'search'  => false,
    'sitemap' => false,
    'tree'    => $request_my_page(lang('My Pledges'), lang('Your pledges, their status and our messages, newest first.'),
        'my_pledges_list', lang('Another gift?'), lang('Make a pledge by bank transfer, from your company or in your will.'),
        lang('Make a pledge'), 'donate', 'bi-heart'),
);

// The charity's team as signed-in supporters see it: the staff's own list,
// kept from the staff area.
$account_pages[] = array(
    'key'     => 'staff_directory',
    'name'    => lang('staff-directory'),
    'folder'  => 'registration',
    'title'   => lang('Staff Directory'),
    'search'  => false,
    'sitemap' => false,
    'tree'    => $page(array(
        $page_header(lang('Staff Directory'), lang('The people behind the campaigns, the volunteers and your gifts, and how to reach them.')),
        $el('section', 'py-5', lang('Directory'), array(
            $container(array($widget('staff_directory'))),
        )),
    ), false),
);

// ── The staff area ──────────────────────────────────────────────────────

// Behind the private folder: the welcome with the way to the volunteers and
// the pledges, then the staff's shortcuts.
$staff_shortcut = function ($icon_name, $title, $text, $href) use ($el, $heading, $para, $icon, $col) {
    return $col(array(
        $el('a', 'd-flex align-items-start gap-3 h-100 p-4 rounded-4 bg-body-tertiary text-decoration-none link-body-emphasis pch-lift', $title, array(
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
                        $para(lang('The volunteers\' offers, the pledges, the conversations and the News are kept here. Open an offer or a pledge and press Change Status when it moves on; what you write under it reaches the sender by e-mail.'), 'lead text-body-secondary mb-4'),
                        $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                            $link(lang('All Volunteers'), '{{page:staff_volunteers}}', 'btn btn-primary px-4'),
                            $link(lang('All Pledges'), '{{page:staff_pledges}}', 'btn btn-outline-primary px-4'),
                            $link(lang('Open the control panel'), $panel_url, 'btn btn-outline-secondary px-4'),
                        )),
                    ), '', '8'),
                )),
            )),
        )),
        $el('section', 'py-5', lang('Shortcuts'), array(
            $container(array(
                $section_header(lang('Staff'), lang('Shortcuts')),
                $row(array(
                    $staff_shortcut('bi-people', lang('All Volunteers'), lang('Every offer to volunteer, newest first. Open one to call the volunteer, answer and change its status.'), '{{page:staff_volunteers}}'),
                    $staff_shortcut('bi-heart', lang('All Pledges'), lang('Every pledge from the donate page, newest first. Thank the donor, arrange the gift and keep its status up to date.'), '{{page:staff_pledges}}'),
                    $staff_shortcut('bi-flag', lang('New Campaign'), lang('Start a campaign with its goal and story; raise its percent on the record as gifts arrive.'), '{{page:campaign_new}}'),
                    $staff_shortcut('bi-calendar-event', lang('New Event'), lang('Add a walk, a dinner or an open day; it appears in the events as soon as you send it.'), '{{page:event_new}}'),
                    $staff_shortcut('bi-newspaper', lang('New Post'), lang('Write a story from the field; it appears in the News as soon as you send it.'), '{{page:blog_new}}'),
                    $staff_shortcut('bi-file-earmark-text', lang('New Report'), lang('Publish an annual report or an audit on the transparency page.'), '{{page:report_new}}'),
                    $staff_shortcut('bi-chat-dots', lang('All Conversations'), lang('Every message from the contact page. Answer below each one.'), '{{page:inbox}}'),
                    $staff_shortcut('bi-person-lines-fill', lang('Add to the Staff Directory'), lang('Add a colleague to the directory supporters see.'), '{{page:staff_entry}}'),
                    $staff_shortcut('bi-geo-alt', lang('Add a Place'), lang('Add a place to the map on the contact page: an office, a warehouse, a drop-off point.'), '{{page:place_entry}}'),
                ), '4'),
                $el('div', 'alert alert-secondary d-flex gap-2 mt-4 mb-0', lang('Access Note'), array(
                    $icon('bi-info-circle', 'mt-1'),
                    $span(lang('Only the site staff and the users given access to the private folder see these pages. To let someone in, open their account under Users and tick the folder in Private Content Access.'), '', lang('Text')),
                )),
            )),
        )),
    )),
);

// The staff's list of every pledge, newest first, with a search.
$account_pages[] = array(
    'key'     => 'staff_pledges',
    'name'    => lang('all-pledges'),
    'folder'  => 'private',
    'title'   => lang('All Pledges'),
    'search'  => false,
    'sitemap' => false,
    'noindex' => true,
    'tree'    => $request_staff_page(lang('All Pledges'), lang('Every pledge, newest first: thank the donor, set the status and answer under each.'), 'staff_pledges_list'),
);

// The News' first stories, written into its form when the form is made:
// the template carries them, so they are there on every site. Each is
// edited or deleted like any other post. None names a date: the post's
// date is the record's own. They tell of the template's own campaigns.
$post_body = function ($paragraphs) {
    return implode("\n\n", $paragraphs);
};
$sample_posts = array(
    array(
        'title'       => lang('The first water flows in the Dry Valley'),
        'summary'     => lang('The first of the ten wells is open. A village that walked two hours for water now walks five minutes.'),
        'content'     => $post_body(array(
            lang('The drill reached water at sixty metres on the third day. By the end of the week the pump was in, and the village committee had its keys.'),
            lang('The committee keeps the pump, collects a small fee for repairs and decides when the well is open. Our engineers come back every three months.'),
            lang('Nine wells are still to come. Each gift to Ten Wells for the Dry Valley brings the next one closer.'),
        )),
        'cover_image' => $photo('news-well', 1200, 675),
    ),
    array(
        'title'       => lang('A day in the school kitchen'),
        'summary'     => lang('Six parents, two pots and twelve hundred lunches: how a hot meal reaches every child in the River District.'),
        'content'     => $post_body(array(
            lang('The cooks start at seven with what the parents\' gardens brought in: beans, greens and maize flour, weighed and written down.'),
            lang('At noon the bell rings and every child gets a bowl. Teachers tell us the afternoon lessons are different since the meals began.'),
            lang('A Hot Meal at School is close to its goal. Your gift keeps the kitchens cooking for the rest of the year.'),
        )),
        'cover_image' => $photo('news-kitchen', 1200, 675),
    ),
    array(
        'title'       => lang('Why we publish every account'),
        'summary'     => lang('Where each gift goes, who checks it and how you can see it for yourself.'),
        'content'     => $post_body(array(
            lang('Most of what we spend goes to the programmes in the field; the rest raises funds and keeps the charity running.'),
            lang('An independent auditor checks our accounts every year, and the report goes on the transparency page as soon as it is signed.'),
            lang('A question about a figure? Write to us from the contact page; we answer every one.'),
        )),
        'cover_image' => $photo('news-accounts', 1200, 675),
    ),
    array(
        'title'       => lang('What a volunteer\'s weekend looks like'),
        'summary'     => lang('Sorting relief kits, a stall at the market and a walk for the clinic: three volunteers tell their weekend.'),
        'content'     => $post_body(array(
            lang('On Saturday morning the warehouse fills with volunteers packing Flood Relief Kits: a tarpaulin, a filter, pots and food for two weeks.'),
            lang('In the afternoon a team runs a stall at the market and tells passers-by about A Clinic Open Day and Night.'),
            lang('Would you like to join them? Tell us how you can help on the volunteer page; we call every volunteer within a week.'),
        )),
        'cover_image' => $photo('news-volunteers', 1200, 675),
    ),
);

// The staff's forms: the News, the staff directory and the places of the
// map.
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
                            $el('div', 'p-4 rounded-4 border', lang('Form Card'), array($widget($widget_key))),
                        ), '', '8'),
                    ), '', 'center'),
                )),
            )),
        )),
    );
};
$account_pages[] = $staff_form_page('blog_new', lang('new-post'), lang('New Post'),
    lang('Write the post; it appears in the News as soon as you send it.'), 'blog_form',
    array(
        'form_name'            => lang('News'),
        'collection'           => 1,
        'confirmation_message' => lang('The post is published.'),
        'confirmation_page_id' => '{{tab:blog}}',
        // The template's sample stories are written in when the form is
        // made, so the News and the home page do not open empty
        // (pg_cf_seed_sample_records()).
        'sample_records'       => $sample_posts,
        // The cover is the posts' share image (pg_cf_share_image_field_id()).
        'share_image_field'    => 'cover_image',
    ));
$account_pages[] = $staff_form_page('staff_entry', lang('add-to-staff-directory'), lang('Add to the Staff Directory'),
    lang('Signed-in supporters see the directory from their account.'), 'staff_form',
    array(
        'form_name'            => lang('Staff Directory'),
        'collection'           => 1,
        'schema_type'          => 'ItemPage',
        'confirmation_message' => lang('The person is in the staff directory.'),
        'confirmation_page_id' => '{{tab:staff_directory}}',
    ));

$account_pages[] = $staff_form_page('place_entry', lang('add-a-place'), lang('Add a Place'),
    lang('Each place is a card on the contact page, and a marker once the map is on.'), 'place_form',
    array(
        'form_name'            => lang('Charity Places'),
        'collection'           => 1,
        'schema_type'          => 'ItemPage',
        'confirmation_message' => lang('The place is on the contact page.'),
        'confirmation_page_id' => '{{tab:contact}}',
        'sample_records'       => $places,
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

// The member's account menu: the volunteering and the pledges first.
$account_links = array(
    $account_link('bi-people', lang('My Volunteering'), '{{page:my_volunteering}}'),
    $account_link('bi-heart', lang('My Pledges'), '{{page:my_pledges}}'),
    $account_link('bi-inbox', lang('Inbox'), '{{page:inbox}}'),
    $account_link('bi-person-vcard', lang('My Profile'), '#', '__profile_url'),
);
if ($shop) $account_links[] = $account_link('bi-journal-bookmark', lang('Address Book'), '#', '__address_book_url');
$account_links[] = $account_link('bi-shield-lock', lang('Change Password'), '#', '__change_password_url');
$account_links[] = $account_link('bi-envelope-paper', lang('Email Preferences'), '#', '__email_preferences_url');
$account_links[] = $account_link('bi-person-lines-fill', lang('Staff Directory'), '{{page:staff_directory}}');
// Drawn only for the members the staff area's private folder lets in.
$account_links[] = $account_link('bi-person-badge', lang('Staff Area'), '#', '__staff_url', 'is_staff');

// A card of My Account: an icon, a title and a sentence, and its buttons.
$request_card = function ($name, $icon_name, $title, $text, $buttons, $class) use ($el, $heading, $para, $icon) {
    return $el('div', $class, $name, array(
        $el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-3', lang('Title'), array(
            $el('div', 'd-flex align-items-center gap-3', lang('Words'), array(
                $icon($icon_name, 'fs-2 text-primary'),
                $el('div', '', lang('Text'), array(
                    $heading('h2', $title, 'h5 fw-semibold mb-1'),
                    $para($text, 'small text-body-secondary mb-0'),
                )),
            )),
            $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), $buttons),
        )),
    ));
};

// A pledge in a list: its kind, the campaign and the amount. The samples are
// the Pledges form's own values (donate.php's lists).
$pledge_row = function ($staff = false) use ($request_row) {
    return $request_row(lang('Pledge'), 'pledge_kind', lang('A bank transfer'), array(
        array('bi-flag', lang('Where the gift goes'), lang('Where It Is Needed Most'), 'campaign'),
        array('bi-cash-coin', lang('Amount'), lang('5,000'), 'amount'),
    ), $staff);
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
                    $image($member_portrait(lang('Jane Cooper'), 64), lang('Jane Cooper'), 'rounded-circle object-fit-cover',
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
                    $login_page_item(lang('My Volunteering'), '{{page:my_volunteering}}'),
                    $login_page_item(lang('My Pledges'), '{{page:my_pledges}}'),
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

    // My Account: the member's card and menu beside the volunteering card,
    // the member's volunteer shifts, the pledge card and the gifts given
    // online (the shifts and the gifts drawn only for a member who has any).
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
                        $el('div', 'p-4 rounded-4 bg-primary-subtle mb-3', lang('Account Card'), array(
                            $para(lang('Welcome back'), 'small text-body-secondary mb-1'),
                            $heading('h1', lang('Jane Cooper'), 'h4 fw-semibold mb-1', $bind('__display_name')),
                            $para(lang('jane.cooper@example.com'), 'small text-body-secondary mb-3', $bind('email_address')),
                            $link(lang('Log out'), '#', 'btn btn-sm btn-outline-secondary', array(), array('_bindings' => array('href' => '__logout_url'))),
                        )),
                        $el('nav', 'list-group', lang('Account Menu'), $account_links, array('_attrs' => array($attr('aria-label', lang('My Account'))))),
                    ), '', '4'),
                    $col(array(
                        $request_card(lang('Volunteering Card'), 'bi-people', lang('Giving your time'),
                            lang('Follow your offers to volunteer, read our messages and tell us when you are free.'), array(
                                $link(lang('My Volunteering'), '{{page:my_volunteering}}', 'btn btn-primary px-4'),
                                $link(lang('Volunteer'), '{{page:volunteer}}', 'btn btn-outline-primary px-4'),
                            ), 'p-4 rounded-4 border mb-4'),
                        $el('div', 'mb-4', lang('My Shifts'), array(
                            $heading('h2', lang('My Shifts'), 'h5 fw-semibold mb-3'),
                            $el('div', '', lang('Volunteering'), array(), array('_bindings' => array('section' => 'volunteering'))),
                        ), $show_when('has_volunteering')),
                        $request_card(lang('Pledges Card'), 'bi-heart', lang('Your pledges'),
                            lang('A bank transfer, a company gift or a gift in your will: follow each pledge and write to us about it.'), array(
                                $link(lang('My Pledges'), '{{page:my_pledges}}', 'btn btn-primary px-4'),
                                $link(lang('Donate'), '{{page:donate}}', 'btn btn-outline-primary px-4'),
                            ), 'p-4 rounded-4 border mb-4'),
                        $heading('h2', lang('My Gifts'), 'h5 fw-semibold mb-3', $show_when('has_orders')),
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

    // The pledges: the donor's own (the staff see them all), and the
    // staff's with a search.
    'my_pledges_list' => $request_list('my_pledges', 'donate', 'pledge_view', $pledge_row(),
        lang('You have not made a pledge yet.')),
    'staff_pledges_list' => $request_list('staff_pledges', 'donate', 'pledge_view', $pledge_row(true),
        lang('No pledges yet.'),
        array('first_name', 'last_name', 'pledge_kind', 'campaign', 'amount', 'status'),
        lang('Search by name, kind of gift, campaign or status...')),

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
            $mail_para(lang('Your account is ready. Your gifts, your pledges and your offers to volunteer, and our messages about them, are all in one place.')),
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

    // The staff's News form: a post with its cover.
    'blog_form' => array(
        'page'   => 'blog_new',
        'slug'   => 'form',
        'config' => array('regionType' => 'custom_form', 'form_source' => 'page'),
        'tree'   => $widget_root(array(
            $field('ch-post-title', lang('Title'), pg_cf_with_role($input('ch-post-title', 'text', 'title', 'off'), 'title')),
            $field('ch-post-summary', lang('Summary'), pg_cf_with_role($textarea('ch-post-summary', 'summary', 3), 'description')),
            $field('ch-post-cover', lang('Cover Image'), pg_cf_with_role($file('ch-post-cover', 'cover_image', 'public', 'image/*'), 'media')),
            $field('ch-post-content', lang('Content'), $textarea('ch-post-content', 'content', 14, true, array('wysiwyg' => true))),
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
                $col(array($field('ch-staff-name', lang('Full Name'), $input('ch-staff-name', 'text', 'full_name', 'off'))), '6'),
                $col(array($field('ch-staff-title', lang('Job Title'), $input('ch-staff-title', 'text', 'job_title', 'off'))), '6'),
                $col(array($field('ch-staff-department', lang('Department'), $input('ch-staff-department', 'text', 'department', 'off', false))), '6'),
                $col(array($field('ch-staff-photo', lang('Photo'), $file('ch-staff-photo', 'photo', 'public', 'image/*'))), '6'),
                $col(array($field('ch-staff-email', lang('Email'), $input('ch-staff-email', 'email', 'email', 'off', false))), '6'),
                $col(array($field('ch-staff-phone', lang('Phone'), $input('ch-staff-phone', 'tel', 'phone', 'off', false))), '6'),
            ), '3'),
            $field('ch-staff-bio', lang('A few words'), $textarea('ch-staff-bio', 'bio', 3, false)),
            $submit(lang('Add')),
            $loop(array()),
        )),
    ),

    // A place of the contact page's map; the coordinates put its marker on
    // it.
    'place_form' => array(
        'page'   => 'place_entry',
        'slug'   => 'form',
        'config' => array('regionType' => 'custom_form', 'form_source' => 'page'),
        'tree'   => $widget_root(array(
            $row(array(
                $col(array($field('ch-place-name', lang('Name'), $input('ch-place-name', 'text', 'name', 'off'), '')), '6'),
                $col(array($field('ch-place-phone', lang('Phone'), $input('ch-place-phone', 'tel', 'phone', 'off', false), '')), '6'),
                $col(array($field('ch-place-address', lang('Address'), $input('ch-place-address', 'text', 'address', 'off'), ''))),
                $col(array($field('ch-place-hours', lang('Hours'), $input('ch-place-hours', 'text', 'hours', 'off', false), ''))),
                $col(array($field('ch-place-lat', lang('Latitude'), $input('ch-place-lat', 'number', 'latitude', 'off', false, array('kind' => 'number'),
                    array($attr('step', 'any'), $attr('min', '-90'), $attr('max', '90'))), '')), '6'),
                $col(array($field('ch-place-lng', lang('Longitude'), $input('ch-place-lng', 'number', 'longitude', 'off', false, array('kind' => 'number'),
                    array($attr('step', 'any'), $attr('min', '-180'), $attr('max', '180'))), '')), '6'),
            ), '3', '', 'mb-3'),
            $field('ch-place-way', lang('How to get there'), $textarea('ch-place-way', 'getting_here', 2, false)),
            $submit(lang('Add')),
            $loop(array()),
        )),
    ),

    // The directory signed-in supporters see.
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
                    $el('div', 'd-flex align-items-start gap-3 h-100 p-4 rounded-4 bg-body-tertiary', lang('Person Card'), array(
                        $optional_image('photo', 'full_name', 'rounded-circle object-fit-cover', 'flex-shrink-0',
                            $member_portrait(lang('Deniz Kaya'), 128), lang('Photo'), array('width' => '64', 'height' => '64')),
                        $el('div', 'min-w-0', lang('Details'), array(
                            $heading('h2', lang('Deniz Kaya'), 'h6 fw-semibold mb-0', $bind('full_name')),
                            $para(lang('Volunteer Coordinator'), 'small text-primary fw-semibold mb-2', $bind('job_title')),
                            $el('p', 'pg-hide-if-empty small mb-1', lang('Department'), array(
                                $icon('bi-diagram-3', 'text-primary me-1'),
                                $span(lang('Volunteers'), 'pg-field-value', lang('Value'), $bind('department')),
                            )),
                            $el('p', 'pg-hide-if-empty small mb-1 text-break', lang('Email'), array(
                                $icon('bi-envelope', 'text-primary me-1'),
                                $span('deniz@example.com', 'pg-field-value', lang('Value'), $bind('email')),
                            )),
                            $el('p', 'pg-hide-if-empty small mb-1', lang('Phone'), array(
                                $icon('bi-telephone', 'text-primary me-1'),
                                $span('+90 555 000 00 00', 'pg-field-value', lang('Value'), $bind('phone')),
                            )),
                            $el('p', 'pg-hide-if-empty small text-body-secondary mt-2 mb-0', lang('A few words'), array(
                                $span(lang('Ask me about volunteering, a pledge or a story for the News.'), 'pg-field-value', lang('Value'), $bind('bio')),
                            )),
                        )),
                    )),
                ), '6', '4'),
            ))), '4'),
        )),
    ),
);

return array('pages' => $account_pages, 'widgets' => $account_widgets);
