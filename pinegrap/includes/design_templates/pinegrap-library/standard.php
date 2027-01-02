<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Public Library", the pages every template carries:
 * contact with the branches on a map (the Branches on the Map list under
 * the Map of places block) and the inbox (a message becomes a
 * conversation), the accessibility statement, the volunteering page and
 * its offer form, the newsletter, the blog as "News" and its post page, the help center that
 * searches the whole site, the error page, the message and newsletter
 * e-mails, the home page's news and Google Reviews, and the widgets that
 * draw them. The privacy page and the reply e-mail of the threads
 * (email_reply, its widget email_comment) are the events part's. Included
 * after parts.php, mail.php and the other page files in the same scope;
 * returns array('pages' => ..., 'widgets' => ...).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

$standard_pages = array();

// The map of the branches on the contact page: the "Map of places" block
// of the palette (Locations: Map of Places) drawn with its own structure,
// classes and data attributes. assets/js/pg_map.js fills it on the site
// from the page's form list (the Branches on the Map collection,
// branch_places below): a card per branch with its address, hours, phone
// and directions, and a map once Site Settings › Features › Maps is on;
// until then the still picture leaves and the cards take the row. The
// sample card is the canvas's only; the page drops it.
$map_picture = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260" fill="none" aria-hidden="true">'
    . '<rect width="400" height="260" rx="16" fill="currentColor" fill-opacity=".05"/>'
    . '<path d="M0 170C70 150 130 200 210 185S330 130 400 150V260H0Z" fill="currentColor" fill-opacity=".1"/>'
    . '<path d="M0 80H400M0 160H400M110 0V260M250 0V260M40 260L360 0" stroke="currentColor" stroke-opacity=".18" stroke-width="6"/>'
    . '<g fill="currentColor"><path d="M250 64c-11 0-20 9-20 20 0 15 20 36 20 36s20-21 20-36c0-11-9-20-20-20Z"/>'
    . '<path d="M110 140c-9 0-16 7-16 16 0 12 16 29 16 29s16-17 16-29c0-9-7-16-16-16Z"/></g>'
    . '<g fill="var(--bs-body-bg, #fff)"><circle cx="250" cy="84" r="7"/><circle cx="110" cy="156" r="6"/></g></svg>';
$map_block = function () use ($el, $heading, $para, $link, $span, $row, $col, $attr, $map_picture, $branches, $fade_in) {
    $b = $branches['central'];
    $sample = $el('li', 'pg-map-card', lang('Place'), array(
        $heading('h3', $b['title'], 'h6 mb-1'),
        $para($b['address'], 'mb-1'),
        $para($b['short'], 'mb-1 text-body-secondary small'),
        $link($b['phone'], '#', 'd-inline-block mb-2', array(), array('_label' => lang('Phone'))),
        $el('div', 'd-flex flex-wrap gap-2', lang('Links'), array(
            $link(lang('Directions'), '#', 'btn btn-sm btn-outline-primary', array(), array('_label' => lang('Directions'))),
        )),
    ), array('_attrs' => array($attr('data-pg-map-sample', ''))));
    return $el('div', '', lang('Map of Places'), array(
        $el('div', 'mb-4', lang('Search'), array(
            $el('label', 'form-label', lang('Search Label'), array($span(lang('Search by neighbourhood, street or branch'), '', lang('Text'))),
                array('_attrs' => array($attr('for', 'lib-map-q')))),
            $el('input', 'form-control', lang('Search Box'), array(), array('id' => 'lib-map-q', '_attrs' => array(
                $attr('type', 'search'), $attr('data-pg-map-search', ''), $attr('autocomplete', 'off'),
            ))),
        )),
        $row(array(
            $col(array(
                $el('div', 'pg-map-picture text-primary', lang('Map Picture'), array(
                    array('type' => 'content', 'props' => array('contentType' => 'svg', 'html' => $map_picture, 'cssClass' => ''), 'children' => array()),
                ), array('_attrs' => array($attr('data-pg-map-picture', '')))),
            ), '', '7'),
            $col(array(
                $el('p', 'small text-body-secondary mb-2', lang('Status'), array(), array('_attrs' => array(
                    $attr('data-pg-map-status', ''), $attr('role', 'status'), $attr('aria-live', 'polite'),
                ))),
                $el('ul', 'pg-map-list', lang('Places'), array($sample), array('_attrs' => array($attr('data-pg-map-list', '')))),
            ), '', '5'),
        ), '4'),
    ), array('_attrs' => array($attr('data-pg-map', '')), '_fx' => $fade_in));
};

// Contact: a message to the library's enquiry desk; the staff are told,
// the sender gets a reply. A wish for a title goes to the reservation
// request instead, which asks what the staff need to set it aside.
$standard_pages[] = array(
    'key'              => 'contact',
    'name'             => lang('contact-us'),
    'folder'           => 'public',
    'title'            => lang('Contact Us'),
    'meta_description' => lang('A question about a title, your library card, a room, opening hours or anything else? Write to the library.'),
    'form'             => array(
        'form_name'            => lang('Contact Form'),
        'confirmation_message' => lang('Thank you, your message has reached us. We will get back to you soon.'),
        // What is sent opens the conversation page: its first message is
        // this one, and the answers follow as comments. A visitor without an
        // account gets one (auto-registration), which that page tells them.
        'confirmation_page_id' => '{{tab:conversation}}',
        'auto_registration'    => 1,
        'notify_email'         => '{{site_email}}',
        'notify_subject'       => lang('New message: ^^topic^^'),
        'notify_page_id'       => '{{tab:email_new_message}}',
        'confirm_email'        => 1,
        'confirm_subject'      => lang('We received your message'),
        'confirm_page_id'      => '{{tab:email_message_received}}',
    ),
    'tree'             => $page(array(
        $page_header(lang('Contact Us'), lang('A question about a title, your card or a visit to the library: write to us, and the answer comes to your inbox.')),
        $el('section', 'py-5', lang('Content'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $el('div', 'alert alert-warning d-flex gap-2 mb-4', lang('Note'), array(
                            $icon('bi-info-circle', 'mt-1'),
                            $el('span', '', lang('Text'), array(
                                $span(lang('Looking for a title? Send a reservation request, and we set it aside at the branch you choose.') . ' ', '', lang('Text')),
                                $link(lang('Reserve a Title'), '{{page:reserve}}', 'alert-link'),
                            )),
                        )),
                        $widget('contact_form'),
                    ), '', '7'),
                    $col(array(
                        $el('div', 'p-4 rounded-3 bg-body-tertiary', lang('Contact Details'), array(
                            $heading('h2', lang('Enquiry Desk'), 'h5 fw-semibold mb-3'),
                            $el('p', 'd-flex align-items-start gap-2 mb-2', lang('Address'), array(
                                $icon('bi-geo-alt', 'text-primary'),
                                $span($library['address'], '', lang('Text')),
                            )),
                            $el('p', 'd-flex align-items-center gap-2 mb-2', lang('Phone'), array(
                                $icon('bi-telephone', 'text-primary'),
                                $link($library['phone'], 'tel:' . str_replace(' ', '', $library['phone']), 'link-body-emphasis text-decoration-none'),
                            )),
                            $el('p', 'd-flex align-items-center gap-2 mb-2', lang('Email'), array(
                                $icon('bi-envelope', 'text-primary'),
                                $link($library['email'], 'mailto:' . $library['email'], 'link-body-emphasis text-decoration-none'),
                            )),
                            $el('p', 'd-flex align-items-center gap-2 mb-2', lang('Opening hours'), array(
                                $icon('bi-clock', 'text-primary'),
                                $span($library['hours'], '', lang('Text')),
                            )),
                            $el('p', 'd-flex align-items-center gap-2 mb-0', lang('Directions'), array(
                                $icon('bi-signpost', 'text-primary'),
                                $link(lang('Every branch on the map'), '#getting-here', 'link-body-emphasis'),
                            )),
                        )),
                        $el('div', 'p-4 rounded-3 border mt-4', lang('Inbox Note'), array(
                            $el('p', 'd-flex align-items-center gap-2 fw-semibold mb-2', lang('Title'), array(
                                $icon('bi-inbox', 'text-primary'),
                                $span(lang('Follow the answer in your inbox'), '', lang('Text')),
                            )),
                            $para(lang('Your message becomes a conversation: the page that opens after you send it, and your inbox, show our answers, and you can write back there. If you have no account yet, one is opened for you.'), 'small text-body-secondary mb-3'),
                            $link(lang('Open my inbox'), '{{page:inbox}}', 'btn btn-sm btn-outline-primary'),
                        )),
                    ), '', '5'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
        // The branches on the map with the way to each (the search marks
        // this section 'Getting Here').
        $el('section', 'py-5 border-top', lang('Getting Here'), array(
            $container(array(
                $section_header(lang('Find us'), lang('Every branch on the map'), lang('Opening Hours'), '{{page:visit}}'),
                $map_block(),
                $widget('branch_places'),
            )),
        )),
    )),
);

// The accessibility statement the footer links: how far the site and the
// branches can be used by everyone, what is not yet, and how to report a
// barrier. Sample text with a note to adapt it.
$a11y_part = function ($title, $text, $icon_name) use ($el, $heading, $para, $icon, $col) {
    return $col(array(
        $el('div', 'h-100 p-4 rounded-3 border bg-body', $title, array(
            $icon($icon_name, 'fs-3 text-primary d-block mb-2'),
            $heading('h3', $title, 'plb-display h5 mb-2'),
            $para($text, 'small text-body-secondary mb-0'),
        )),
    ), '6');
};
$standard_pages[] = array(
    'key'              => 'accessibility',
    'name'             => lang('accessibility'),
    'folder'           => 'public',
    'title'            => lang('Accessibility Statement'),
    'meta_description' => lang('How the library makes its website, its branches and its collection usable by everyone, what is not accessible yet, and how to tell us about a barrier.'),
    'tree'             => $page(array(
        $page_header(lang('Accessibility Statement'), lang('A library is for everyone: online, on the shelves and at the desk. Here is how far we are, and how to tell us where we fall short.')),
        $el('section', 'py-5', lang('Our Commitment'), array(
            $container(array($row(array($col(array(
                $el('div', 'alert alert-secondary d-flex gap-2 small', lang('Sample Text Note'), array(
                    $icon('bi-info-circle', 'mt-1'),
                    $span(lang('Sample text: check the site against the accessibility rules that apply to you, then write down what you found before you publish.'), '', lang('Text')),
                ), array('_attrs' => array($attr('role', 'note')))),
                $heading('h2', lang('Our commitment'), 'plb-display h4 mb-3'),
                $para(lang('The library aims to meet the Web Content Accessibility Guidelines (WCAG) 2.2 at level AA. The site and the catalogue can be used with a keyboard alone, with a screen reader and with text enlarged to twice its size; their colours keep the contrast the guidelines ask for in the light and the dark theme, and movement stops when your device asks for reduced motion.'), 'mb-3'),
                $para(lang('We review the site every year, and each time a service moves online.'), 'mb-0'),
            ), '', '8'))))),
        ), $searchable('lib-accessibility', lang('accessibility, WCAG, screen reader, disability, barrier, keyboard, large print, audiobooks'))),
        $el('section', 'py-5 border-top bg-body-tertiary', lang('In Our Branches'), array(
            $container(array(
                $section_header(lang('At the library'), lang('Help on the shelves and at the desk')),
                $rise($row(array(
                    $a11y_part(lang('Step-free access'), lang('The Central Library and Riverside have a step-free entrance and an accessible toilet; the Central Library has a lift to every floor.'), 'bi-person-wheelchair'),
                    $a11y_part(lang('Hearing loop'), lang('The enquiry desk and the community hall have a hearing loop; ask the librarian to switch it on.'), 'bi-ear'),
                    $a11y_part(lang('Large print and audiobooks'), lang('Large print books, audiobooks and e-books with adjustable text are free to borrow with any library card.'), 'bi-headphones'),
                    $a11y_part(lang('Books brought home'), lang('Readers who cannot come in can have books delivered by our volunteers every month.'), 'bi-house-heart'),
                ), '4')),
                $link(lang('Plan Your Visit'), '{{page:visit}}', 'btn btn-primary px-4 mt-4'),
            )),
        )),
        $el('section', 'py-5', lang('Not Yet Accessible'), array(
            $container(array($row(array($col(array(
                $heading('h2', lang('What is not accessible yet'), 'plb-display h4 mb-3'),
                $check_list(array(
                    lang('The Hillside Branch has two steps at its door; ring the bell and the staff bring a ramp.'),
                    lang('Some scanned pages of the local history archive have no text yet; ask us and we read them out or send a transcript.'),
                    lang('The map on the contact page needs a pointer; the list beside it gives every branch\'s address and the way there.'),
                ), 'list-unstyled mb-0'),
            ), '', '8'))))),
        )),
        $el('section', 'py-5 border-top', lang('Report a Barrier'), array(
            $container(array($row(array($col(array(
                $heading('h2', lang('Tell us about a barrier'), 'plb-display h4 mb-3'),
                $para(lang('A page you cannot use, a book you cannot read or a door you cannot pass: tell us, and we answer within five working days with a fix or another way to the same service.'), 'mb-4'),
                $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                    $link(lang('Contact Us'), '{{page:contact}}', 'btn btn-primary px-4'),
                    $link(lang('Opening Hours'), '{{page:visit}}', 'btn btn-outline-secondary px-4'),
                )),
            ), '', '8'))))),
        )),
    )),
);

// The volunteering page: the ways to help, then the offer form. A
// volunteer programme in Contacts › Volunteers can name this page as its
// Application form and the fields skills and free_days as its own, so an
// offer becomes an application there. What is sent tells the library and
// thanks the sender on the page.
$volunteer_ways = array(
    array('bi-book-half', lang('Shelf helper'), lang('Put returned books back in order and keep the new arrivals tidy, a morning a week.')),
    array('bi-house-heart', lang('Home delivery'), lang('Bring books once a month to readers who cannot come to the library themselves.')),
    array('bi-emoji-smile', lang('Reading buddy'), lang('Listen to a child read for half an hour after school at Riverside or Hillside.')),
    array('bi-laptop', lang('Digital helper'), lang('Help visitors with e-mail, forms and e-books at the weekly digital help sessions.')),
);
$volunteer_cards = array();
foreach ($volunteer_ways as $w) {
    $volunteer_cards[] = $col(array(
        $el('article', 'h-100 p-4 rounded-3 border bg-body plb-lift', $w[1], array(
            $icon_tile($w[0], 'mb-3'),
            $heading('h3', $w[1], 'plb-display h5 mb-2'),
            $para($w[2], 'small text-body-secondary mb-0'),
        )),
    ), '6', '3');
}
$standard_pages[] = array(
    'key'              => 'volunteer',
    'name'             => lang('volunteer'),
    'folder'           => 'public',
    'title'            => lang('Volunteer with Us'),
    'meta_description' => lang('Help on the shelves, bring books to readers at home, listen to children read or help with computers: volunteer at the library.'),
    'form'             => array(
        'form_name'            => lang('Volunteer Offers'),
        'confirmation_message' => lang('Thank you for your offer! A librarian will call you within a week to talk it through.'),
        'notify_email'         => '{{site_email}}',
        'notify_subject'       => lang('New volunteer: ^^help_with^^'),
    ),
    'tree'             => $page(array(
        $page_header(lang('Volunteer with Us'), lang('A few hours a month make the library reach further. Choose what suits you, tell us when you are free, and we find the right place for you.')),
        $el('section', 'py-5', lang('Ways to Help'), array(
            $container(array(
                $section_header(lang('Volunteering'), lang('Ways to help')),
                $rise($row($volunteer_cards, '4'), 120),
            )),
        ), $searchable('lib-volunteer', lang('volunteer, volunteering, help, give time, reading buddy, home delivery, shelving'))),
        $el('section', 'py-5 border-top bg-body-tertiary', lang('Offer to Help'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $el('div', 'p-4 p-lg-5 rounded-3 bg-body border', lang('Form Card'), array($widget('volunteer_form'))),
                    ), '', '7'),
                    $col(array(
                        $heading('h2', lang('What happens next'), 'plb-display h4 mb-3'),
                        $el('ol', 'list-unstyled mb-4', lang('Steps'), array(
                            $step(1, lang('We call you'), lang('A librarian talks your offer through and answers your questions.')),
                            $step(2, lang('A short welcome'), lang('An hour at your branch to meet the team and learn the ropes.')),
                            $step(3, lang('Your first shift'), lang('Pick the days that suit you; you can change them at any time.')),
                        )),
                        $para(lang('Volunteers are 16 or older; reading buddies and home deliveries need a background check, which the library arranges for you.'), 'small text-body-secondary mb-0'),
                    ), '', '5'),
                ), '4', '', 'g-lg-5'),
            )),
        ), array('_fx' => $fade_in)),
    )),
);

// The newsletter: its page owns the form. What is sent adds the address to
// the newsletter's contact group, and the subscriber gets the welcome
// e-mail.
$standard_pages[] = array(
    'key'              => 'newsletter',
    'name'             => lang('newsletter'),
    'folder'           => 'public',
    'title'            => lang('Newsletter'),
    'meta_description' => lang('New arrivals, events and reading clubs, and reading tips from the librarians, in one e-mail a month.'),
    'form'             => array(
        'form_name'            => lang('Newsletter'),
        'confirmation_message' => lang('Thank you! You are now subscribed to our newsletter.'),
        'contact_group_id'     => '{{contact_group:newsletter}}',
        'confirm_email'        => 1,
        'confirm_subject'      => lang('Welcome to the library\'s newsletter'),
        'confirm_page_id'      => '{{tab:email_welcome}}',
    ),
    'tree'             => $page(array(
        $page_header(lang('Newsletter'), lang('New arrivals, events and reading clubs, and reading tips from the librarians, in one e-mail a month.')),
        $el('section', 'py-5', lang('Content'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $el('div', 'p-4 p-lg-5 rounded-3 border border-2', lang('Form Card'), array($widget('newsletter_form'))),
                    ), '', '7'),
                    $col(array(
                        $el('div', 'p-4 rounded-3 bg-body-tertiary', lang('What You Get'), array(
                            $heading('h2', lang('In every letter'), 'h5 fw-semibold mb-3'),
                            $check_list(array(
                                lang('The new arrivals on the shelves, from novels to films'),
                                lang('Reading clubs, author talks and story times coming up'),
                                lang('Reading tips from the librarians and news from the branches'),
                                lang('One e-mail a month, never your address to anyone else'),
                            )),
                        )),
                    ), '', '5'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
    ), false),
);

// The blog, called News: every post, newest first, with a search.
$standard_pages[] = array(
    'key'              => 'blog',
    'name'             => lang('news'),
    'folder'           => 'public',
    'title'            => lang('News'),
    'meta_description' => lang('News from the library: new arrivals, events at the branches and reading tips from the librarians.'),
    'tree'             => $page(array(
        $page_header(lang('News'), lang('News from the library: new arrivals, events at the branches and reading tips from the librarians.')),
        $el('section', 'py-5', lang('Posts'), array(
            $container(array($widget('blog_list'))),
        )),
    )),
);

// A post: the post the list linked to (?r=), and its comments.
$standard_pages[] = array(
    'key'              => 'blog_post',
    'name'             => lang('blog-post'),
    'folder'           => 'public',
    'title'            => lang('Blog Post'),
    'meta_description' => lang('A post from our blog.'),
    'sitemap'          => false,
    'comments'         => array('label' => lang('Comment'), 'allow_new' => true, 'auto_publish' => true, 'show_date' => true, 'login' => true,
                                'email_page' => '{{tab:email_reply}}', 'email_subject' => pg_comment_mail_subject(lang('New comment on the blog'), 'title'),
                                'notify_email' => '{{site_email}}'),
    'tree'             => $page(array(
        $widget('blog_post'),
        $comments_section(lang('Comments'), 'post_comments'),
    )),
);

// The inbox: the visitor's conversations (for the staff, everybody's), and
// the conversation page, where both sides answer as comments.
$standard_pages[] = array(
    'key'     => 'inbox',
    'name'    => lang('inbox'),
    'folder'  => 'registration',
    'title'   => lang('Inbox'),
    'search'  => false,
    'sitemap' => false,
    'tree'    => $page(array(
        $page_header(lang('Inbox'), lang('The messages you sent us from the contact page, and our answers.')),
        $el('section', 'py-5', lang('Content'), array(
            $container(array(
                $row(array(
                    $col(array($widget('inbox_list')), '', '8'),
                    $col(array(
                        $el('div', 'p-4 rounded-3 bg-body-tertiary mb-4', lang('Inbox Note'), array(
                            $el('p', 'd-flex align-items-center gap-2 fw-semibold mb-2', lang('Title'), array(
                                $icon('bi-chat-left-text', 'text-primary'),
                                $span(lang('A question for our team?'), '', lang('Text')),
                            )),
                            $para(lang('Write to us from the contact page; your message and our answers stay here, in one conversation.'), 'small text-body-secondary mb-3'),
                            $link(lang('New message'), '{{page:contact}}', 'btn btn-sm btn-primary'),
                        )),
                        $el('div', 'p-4 rounded-3 border', lang('Requests Note'), array(
                            $para(lang('Messages about an event place, a reserved title, a library card or a room are written under the request itself.'), 'small text-body-secondary mb-3'),
                            $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                                $link(lang('My Bookings'), '{{page:my_bookings}}', 'btn btn-sm btn-outline-primary'),
                                $link(lang('My Reserved Titles'), '{{page:my_reservations}}', 'btn btn-sm btn-outline-primary'),
                                $link(lang('My Library Card'), '{{page:my_memberships}}', 'btn btn-sm btn-outline-primary'),
                                $link(lang('My Room Bookings'), '{{page:my_room_bookings}}', 'btn btn-sm btn-outline-primary'),
                            )),
                        )),
                    ), '', '4'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
    ), false),
);
$standard_pages[] = array(
    'key'      => 'conversation',
    'name'     => lang('conversation'),
    'folder'   => 'registration',
    'title'    => lang('Conversation'),
    'search'   => false,
    'sitemap'  => false,
    // The label is the lower-case noun key: the shared 'Reply' is a verb button.
    'comments' => array('label' => lang('reply'), 'allow_new' => true, 'auto_publish' => true, 'show_date' => true, 'login' => true,
                        'email_page' => '{{tab:email_reply}}', 'email_subject' => pg_comment_mail_subject(lang('There is a new reply to your conversation'), 'topic'),
                        'notify_email' => '{{site_email}}'),
    'tree'     => $page(array(
        $widget('conversation'),
        $comments_section(lang('Replies'), 'conversation_replies'),
    ), false),
);

// The help center: a search over the whole site - pages and the parts of
// pages marked as search sections (the visit, the branches, the services,
// the rooms and the questions) - with the common questions under
// it, each a search section of its own.
$help_topic = function ($icon_name, $text, $href) use ($el, $icon, $span) {
    return $el('a', 'list-group-item list-group-item-action d-flex align-items-center gap-2', lang('Topic'), array(
        $icon($icon_name, 'text-primary'),
        $span($text, '', lang('Link Text')),
    ), array('href' => $href));
};
$standard_pages[] = array(
    'key'              => 'search',
    'name'             => lang('help-center'),
    'folder'           => 'public',
    'title'            => lang('Help Center'),
    'meta_description' => lang('Search the site: the catalogue, events, opening hours, branches, library cards, rooms and common questions.'),
    'tree'             => $page(array(
        $page_header(lang('Help Center'), lang('Search the whole site: the catalogue, the events, the branches and their hours, and the answers to the questions members ask most.')),
        $el('section', 'py-5', lang('Content'), array(
            $container(array(
                $row(array(
                    $col(array($widget('site_search')), '', '8'),
                    $col(array(
                        $el('div', 'p-4 rounded-3 bg-body-tertiary mb-4', lang('Popular Topics'), array(
                            $heading('h2', lang('Popular topics'), 'h5 fw-semibold mb-3'),
                            $el('nav', 'list-group', lang('Topics'), array(
                                $help_topic('bi-clock', lang('Opening Hours'), '{{page:visit}}'),
                                $help_topic('bi-book', lang('Catalogue'), '{{page:catalogue}}'),
                                $help_topic('bi-calendar-event', lang('Events'), '{{page:events}}'),
                                $help_topic('bi-person-vcard', lang('Join the Library'), '{{page:join}}'),
                                $help_topic('bi-bookmark-check', lang('Reserve a Title'), '{{page:reserve}}'),
                                $help_topic('bi-door-open', lang('Rooms and Spaces'), '{{page:spaces}}'),
                                $help_topic('bi-envelope', lang('Contact Us'), '{{page:contact}}'),
                            ), array('_attrs' => array($attr('aria-label', lang('Popular topics'))))),
                        )),
                        $el('div', 'p-4 rounded-3 border', lang('Still Need Help'), array(
                            $heading('h2', lang('Still need help?'), 'h5 fw-semibold mb-2'),
                            $para(lang('Write to us from the contact page; the answer comes to your inbox on this site.'), 'small text-body-secondary mb-3'),
                            $link(lang('Write to Us'), '{{page:contact}}', 'btn btn-sm btn-primary'),
                        )),
                    ), '', '4'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
        $el('section', 'py-5 border-top', lang('Frequently Asked Questions'), array(
            $container(array(
                $section_header(lang('Questions'), lang('Frequently asked questions')),
                $row(array(
                    $col(array(
                        $el('div', 'accordion', lang('FAQ'), array(
                            $faq(21, lang('Where do I see my place at an event?'), lang('In My Bookings, once you are signed in with the address you sent the request from. Its page shows whether your place is confirmed and the library\'s messages.'), lang('event, booking, place, reading club, story time, workshop, my bookings'), 'lib-help-faq'),
                            $faq(22, lang('Where do I see whether my reserved title is ready?'), lang('In My Reserved Titles, signed in with the address you sent the request from. Its page shows when the title is ready to collect and at which branch, with the staff\'s messages.'), lang('reservation, reserve, title, book, ready, collect, my reserved titles'), 'lib-help-faq'),
                            $faq(23, lang('How do I change the day of a room booking?'), lang('Write a message under the room booking with the day and time that suit you better; the library answers there.') . ' ' . lang('A time you booked online is under My Account; change or cancel it there.'), lang('change, day, room, booking, cancel, move'), 'lib-help-faq'),
                            $faq(24, lang('Where do I find what is on at the library?'), lang('On the Events page: reading clubs, author talks, story times and workshops at every branch, by kind. The newsletter tells you about them once a month.'), lang('events, what is on, reading club, author talk, story time'), 'lib-help-faq'),
                            $faq(25, lang('Where do I find your answer to my message?'), lang('In your inbox: sign in and open Inbox from the menu under your name. Every reply is on the conversation page, and you can write back there.'), lang('inbox, reply, answer, conversation'), 'lib-help-faq'),
                        ), array('id' => 'lib-help-faq')),
                    ), '', '9'),
                ), '', 'center'),
            )),
        )),
    )),
);

// The site's error page.
$standard_pages[] = array(
    'key'     => 'error',
    'name'    => lang('page-not-found'),
    'folder'  => 'public',
    'title'   => lang('Page Not Found'),
    'search'  => false,
    'sitemap' => false,
    'noindex' => true,
    'tree'    => $page(array($widget('error_page')), false),
);

// The contact form's notification: what the staff receive for a message.
$standard_pages[] = array_merge($mail_settings, array(
    'key'   => 'email_new_message',
    'name'  => lang('email-new-message'),
    'title' => lang('New Message E-mail'),
    'tree'  => $mail_page(array($widget('email_message_admin'))),
));
// The contact form's reply to the sender.
$standard_pages[] = array_merge($mail_settings, array(
    'key'   => 'email_message_received',
    'name'  => lang('email-message-received'),
    'title' => lang('Message Received E-mail'),
    'tree'  => $mail_page(array($widget('email_message_sender'))),
));

// The newsletter's welcome, sent to a new subscriber.
$standard_pages[] = array_merge($mail_settings, array(
    'key'   => 'email_welcome',
    'name'  => lang('email-newsletter-welcome'),
    'title' => lang('Newsletter Welcome E-mail'),
    'tree'  => $mail_page(array(
        $mail_heading(lang('Welcome to the library\'s newsletter')),
        $mail_para(lang('Thank you for subscribing. Once a month you hear about the new arrivals, the events coming up and the librarians\' reading tips.')),
        $mail_para(lang('Changed your mind? Every e-mail we send has a link to unsubscribe.'), 'small text-body-secondary mb-3'),
        $mail_button(lang('Read our news'), '{{page:blog}}'),
    )),
));

// ── Widgets ─────────────────────────────────────────────────────────────

// A group of boxes that may all be ticked, side by side under its legend:
// the legend names the field and each answer is its own words.
$checkboxes = function ($id, $name, $legend, $options) use ($el, $attr) {
    $children = array($el('legend', 'form-label fs-6 mb-2', lang('Label'), array(), array('text' => $legend)));
    foreach (array_values($options) as $n => $o) {
        $rid = $id . '-' . ($n + 1);
        $children[] = $el('div', 'form-check form-check-inline', lang('Option'), array(
            $el('input', 'form-check-input', lang('Field'), array(), array('id' => $rid, '_attrs' => array(
                $attr('type', 'checkbox'), $attr('name', $name), $attr('value', $o),
            ))),
            $el('label', 'form-check-label', lang('Label'), array(), array('text' => $o, '_attrs' => array($attr('for', $rid)))),
        ));
    }
    return $el('fieldset', 'mb-3', $legend, $children);
};
$volunteer_titles = array();
foreach ($volunteer_ways as $w) $volunteer_titles[] = $w[1];

$standard_widgets = array(

    // The branches under the map, with the way to each: the form list the
    // map block reads its places from (places.php takes the page's first
    // form list), public, every branch on one page.
    'branch_places' => array(
        'page'   => 'contact',
        'slug'   => lang('form-list'),
        'config' => array(
            'regionType'          => 'form_list_view',
            'custom_form_page_id' => '{{tab:place_entry}}',
            'items_per_page'      => 50,
            'order_by_field'      => 'name',
            'order_by_direction'  => 'ASC',
            'empty_message'       => lang('No places yet.'),
        ),
        'tree'   => $widget_root(array(
            $row(array($loop(array(
                $col(array(
                    $el('div', 'd-flex align-items-start gap-3 h-100 p-4 rounded-3 bg-body-tertiary', lang('Place Card'), array(
                        $icon('bi-signpost-split', 'fs-4 text-primary'),
                        $el('div', 'min-w-0', lang('Details'), array(
                            $heading('h3', $branches['central']['title'], 'h6 fw-semibold mb-1', $bind('name')),
                            $el('p', 'pg-hide-if-empty small text-body-secondary mb-0', lang('Getting Here'), array(
                                $span($branches['central']['way'], 'pg-field-value', lang('Value'), $bind('getting_here')),
                            )),
                        )),
                    )),
                ), '6', '4'),
            ))), '4', '', 'mt-4'),
        )),
    ),

    // The volunteer offer: the fields are the page's form. skills and
    // free_days are the names a volunteer programme's Set-up reads; the
    // days are the site's own words for them (pg_volunteer_weekday()).
    'volunteer_form' => array(
        'page'   => 'volunteer',
        'slug'   => 'form',
        'config' => array('regionType' => 'custom_form', 'form_source' => 'page'),
        'tree'   => $widget_root(array(
            $heading('h2', lang('Offer to help'), 'plb-display h4 mb-3'),
            $row(array(
                $col(array($field('lib-vo-first-name', lang('First Name'), $input('lib-vo-first-name', 'text', 'first_name', 'given-name', true, array('contact_field' => 'first_name')))), '6'),
                $col(array($field('lib-vo-last-name', lang('Last Name'), $input('lib-vo-last-name', 'text', 'last_name', 'family-name', false, array('contact_field' => 'last_name')))), '6'),
                $col(array($field('lib-vo-email', lang('Email'), $input('lib-vo-email', 'email', 'email', 'email', true, array('contact_field' => 'email_address')))), '6'),
                $col(array($field('lib-vo-phone', lang('Phone'), $input('lib-vo-phone', 'tel', 'phone', 'tel', false, array('contact_field' => 'mobile_phone')))), '6'),
                $col(array($field('lib-vo-help', lang('I would like to help as'), $select('lib-vo-help', 'help_with', lang('Choose a way to help…'), $volunteer_titles))), '6'),
                $col(array($field('lib-vo-branch', lang('Branch'), $select('lib-vo-branch', 'branch', lang('Any branch'), $branch_titles, false))), '6'),
            ), '3'),
            $checkboxes('lib-vo-days', 'free_days', lang('Days I am usually free'), $week_days),
            $field('lib-vo-skills', lang('Your skills and experience'), $textarea('lib-vo-skills', 'skills', 3, false), 'mb-3',
                lang('The languages you speak, work with children or older people, what you have done before.')),
            $agree('lib-vo-consent', 'consent', lang('I agree that the library keeps these details to arrange my volunteering and answer me.'), true),
            $captcha(),
            $submit(lang('Offer My Time')),
            $loop(array()),
        )),
    ),

    // The newsletter's own form, on its page: the address and the consent.
    'newsletter_form' => array(
        'page'   => 'newsletter',
        'slug'   => 'form',
        'config' => array('regionType' => 'custom_form', 'form_source' => 'page'),
        'tree'   => $widget_root(array(
            $icon('bi-envelope-paper', 'fs-1 text-primary d-block mb-2'),
            $heading('h2', lang('News from the library'), 'h4 fw-semibold mb-2'),
            $para(lang('Leave your e-mail address; once a month we write about the new arrivals, the events and the books the librarians loved.'), 'text-body-secondary mb-4'),
            $newsletter_line('lib-newsletter-email'),
            $newsletter_consent('lib-newsletter-consent'),
            $captcha(),
            $loop(array()),
        )),
    ),

    // Contact: the fields are the page's form.
    'contact_form' => array(
        'page'   => 'contact',
        'slug'   => 'form',
        'config' => array('regionType' => 'custom_form', 'form_source' => 'page'),
        'tree'   => $widget_root(array(
            $row(array(
                $col(array($field('lib-contact-first-name', lang('First Name'), $input('lib-contact-first-name', 'text', 'first_name', 'given-name', true, array('contact_field' => 'first_name')))), '6'),
                $col(array($field('lib-contact-last-name', lang('Last Name'), $input('lib-contact-last-name', 'text', 'last_name', 'family-name', false, array('contact_field' => 'last_name')))), '6'),
                $col(array($field('lib-contact-email', lang('Email'), $input('lib-contact-email', 'email', 'email', 'email', true, array('contact_field' => 'email_address')))), '6'),
                $col(array($field('lib-contact-phone', lang('Phone'), $input('lib-contact-phone', 'tel', 'phone', 'tel', false, array('contact_field' => 'mobile_phone')))), '6'),
            ), '3'),
            $field('lib-contact-topic', lang('What is it about?'), $select('lib-contact-topic', 'topic', lang('Choose a topic…'), array(
                lang('A question about a title'),
                lang('My library card'),
                lang('Access and facilities'),
                lang('Press'),
                lang('Something else'),
            ))),
            $field('lib-contact-message', lang('Your Message'), $textarea('lib-contact-message', 'message', 6)),
            $captcha(),
            $submit(lang('Send Message')),
            $loop(array()),
        )),
    ),

    // The library's rating and newest reviews on Google, under the sample
    // words of the home page. The widget draws nothing until a Places key
    // and the library's Place ID are saved, and this layout shows only while
    // Google returns reviews. Google asks for each review's author and its
    // link, and for "Google Maps" beside what is shown without a map.
    'google_reviews' => array(
        'page'   => 'home',
        'slug'   => lang('google-reviews'),
        'config' => array('regionType' => 'google_reviews'),
        'tree'   => $widget_root(array(
            $el('div', 'mt-5 pt-4 border-top', lang('Google Reviews'), array(
                $el('div', 'd-flex flex-wrap align-items-center gap-2 mb-4', lang('Rating'), array(
                    $heading('h3', lang('Reviews on Google'), 'h5 fw-semibold mb-0 me-2'),
                    $icon('bi-star-fill', 'text-warning'),
                    $span(lang('4.9'), 'fw-bold', lang('Average Rating'), $bind('__place_rating')),
                    $el('span', 'small text-body-secondary', lang('Number of ratings'), array(
                        $span('120', '', lang('Number'), $bind('__place_review_count')),
                        $span(' ' . lang('ratings'), '', lang('Label')),
                    )),
                )),
                $row(array($loop(array($col(array(
                    $el('article', 'd-flex flex-column h-100 p-4 rounded-3 border bg-body', lang('Review'), array(
                        $el('div', 'd-flex align-items-center gap-2 mb-3', lang('Author'), array(
                            $image('', '', 'rounded-circle flex-shrink-0 object-fit-cover', array('width' => '40', 'height' => '40',
                                '_attrs' => array($attr('referrerpolicy', 'no-referrer')),
                                '_bindings' => array('src' => '__review_author_photo', 'eo_visible_if' => 'review_has_photo'))),
                            $el('div', 'small', lang('Name and time'), array(
                                $link(lang('Author name'), '#', 'd-block fw-semibold text-body text-decoration-none', array(),
                                    array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__review_author_url', 'text' => '__review_author_name'))),
                                $span(lang('2 weeks ago'), 'text-body-secondary', lang('When'), $bind('__review_relative_time')),
                            )),
                        )),
                        $el('p', 'small mb-2', lang('Review rating'), array(
                            $icon('bi-star-fill', 'text-warning'),
                            $span('5', 'ms-1', lang('Rating'), $bind('__review_rating')),
                            $span('/5', '', lang('Out of')),
                        )),
                        $el('p', 'mb-3', lang('Review text'), array(), array('text' => lang('Review text'),
                            '_bindings' => array('text' => '__review_text', 'eo_visible_if' => 'review_has_text'))),
                        $link(lang('Read on Google Maps'), '#', 'small mt-auto', array(),
                            array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__review_url'))),
                    )),
                ), '6', '4')))), '4'),
                $el('div', 'd-flex flex-wrap justify-content-between align-items-center gap-2 mt-4 small', lang('Attribution'), array(
                    $link(lang('See all reviews on Google Maps'), '#', '', array(),
                        array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__place_maps_url'))),
                    $span('Google Maps', 'text-body-secondary notranslate', lang('Google attribution'),
                        array('_attrs' => array($attr('translate', 'no')), '_bindings' => array('text' => '__google_attribution'))),
                )),
            ), $show_when('has_reviews')),
        )),
    ),

    // The three newest posts on the home page.
    'home_posts' => array(
        'page'   => 'home',
        'slug'   => lang('form-list'),
        'config' => array(
            'regionType'          => 'form_list_view',
            'custom_form_page_id' => '{{tab:blog_new}}',
            'detail_page_id'      => '{{tab:blog_post}}',
            'items_per_page'      => 3,
            'max_results'         => 3,
            'order_by_field'      => 'submitted_date_and_time',
            'order_by_direction'  => 'DESC',
            'empty_message'       => lang('No posts yet.'),
        ),
        'tree'   => $widget_root(array(
            $row(array($loop(array($post_card()))), '4'),
        )),
    ),

    // News: every post, newest first, with a search over the posts.
    'blog_list' => array(
        'page'   => 'blog',
        'slug'   => lang('form-list'),
        'config' => array(
            'regionType'          => 'form_list_view',
            'custom_form_page_id' => '{{tab:blog_new}}',
            'detail_page_id'      => '{{tab:blog_post}}',
            'items_per_page'      => 9,
            'order_by_field'      => 'submitted_date_and_time',
            'order_by_direction'  => 'DESC',
            'search_enabled'      => true,
            'search_fields'       => array('title', 'summary', 'content'),
            'search_width'        => 'full',
            'search_label'        => lang('Search the news...'),
            'empty_message'       => lang('No posts yet.'),
        ),
        'tree'   => $widget_root(array(
            $row(array($loop(array($post_card()))), '4', '', 'g-lg-5'),
        )),
    ),

    // One post, with the way to join the library under it.
    'blog_post' => array(
        'page'   => 'blog_post',
        'slug'   => lang('form-detail'),
        'config' => array(
            'regionType'          => 'form_item_view',
            'custom_form_page_id' => '{{tab:blog_new}}',
            'access_control'      => 'public',
            'not_found_message'   => lang('This post could not be found. It may have been removed.'),
        ),
        'tree'   => $widget_root(array(
            $container(array(
                $row(array(
                    $col(array(
                        $el('div', 'text-center py-5', lang('Not Found'), array(
                            $icon('bi-journal-x', 'display-5 text-body-tertiary'),
                            $heading('h2', lang('Post not found'), 'h3 fw-semibold mt-3'),
                            $para(lang('This post could not be found. It may have been removed.'), 'text-body-secondary mb-4', $bind('not_found')),
                            $link(lang('Back to the news'), '{{page:blog}}', 'btn btn-primary px-4'),
                        ), $show_when('record_not_found')),
                        $el('article', '', lang('Post'), array(
                            $el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-2 mb-3', lang('Toolbar'), array(
                                $el('a', 'd-inline-flex align-items-center gap-1 small fw-semibold link-primary text-decoration-none', lang('Link'), array(
                                    $icon('bi-arrow-left'),
                                    $span(lang('All news'), '', lang('Link Text')),
                                ), array('href' => '{{page:blog}}')),
                                $edit_button(),
                            )),
                            $heading('h1', lang('Five novels the reading club loved this season'), 'display-6 fw-semibold mb-3', $bind('title')),
                            $el('p', 'd-flex flex-wrap align-items-center gap-2 small text-body-secondary pb-3 mb-4 border-bottom', lang('Post Details'), array(
                                $icon('bi-calendar3'),
                                $span(lang('Date'), '', lang('Date'), $bind('submitted_date_and_time')),
                                // The author line leaves when the record has no contact name.
                                $el('span', 'pg-hide-if-empty d-inline-flex align-items-center gap-2 ms-2', lang('Author'), array(
                                    $icon('bi-person'),
                                    $span(lang('Deniz Yalçın'), 'pg-field-value', lang('Value'), $bind('submitter_name')),
                                )),
                            )),
                            $ai_summary(),
                            $optional_image('cover_image', 'title', 'rounded-3 object-fit-cover', 'ratio ratio-16x9 mb-4',
                                $photo('post', 1200, 675), lang('Cover Image')),
                            $para(lang('A short summary of the post. It is what makes a visitor open it, so two sentences are enough.'), 'lead mb-4', $bind('summary')),
                            $el('div', 'fs-6 lh-lg', lang('Post Content'), array(), array_merge(
                                array('text' => lang('The body of the post. Write it on the staff page; headings, links, tables and pictures are kept.')), $bind('content'))),
                            $el('div', 'alert alert-secondary d-flex flex-wrap align-items-center gap-2 small mt-5 mb-0', lang('Note'), array(
                                $icon('bi-info-circle'),
                                $span(lang('Not a member yet? Joining is free, and your card opens every branch.'), '', lang('Text')),
                                $link(lang('Join the Library'), '{{page:join}}', 'alert-link'),
                            ), array('_attrs' => array($attr('role', 'note')))),
                        ), $show_when('record_found')),
                    ), '', '8'),
                ), '', 'center'),
            ), 'py-5'),
        )),
    ),

    // A post's comments: the post page's own Comments widget, under the
    // post view (whose record the comments belong to). Oldest first, an
    // answer under the comment it answers and one more level under that; a
    // featured comment comes first. Twenty comments with their answers to a
    // page, each a permalink.
    'post_comments' => array(
        'page'   => 'blog_post',
        'slug'   => lang('comments'),
        'config' => array(
            'regionType' => 'comments',
            'order'      => 'oldest',
            'featured'   => 'first',
            'layout'     => 'threaded',
            'max_depth'  => 2,
            'per_page'   => 20,
        ),
        'tree'   => $comment_thread(array(
            'title'     => lang('Comments'),
            'empty'     => lang('No comments yet. Be the first to share your thoughts.'),
            'heading'   => lang('Leave a comment'),
            'label'     => lang('Your comment'),
            'sign_in'   => lang('Sign in to add your comment.'),
            'submit'    => lang('Post comment'),
            'watch_box' => lang('Notify me when a new comment is added.'),
            'follow'    => lang('Notify me of new comments'),
            'unfollow'  => lang('Stop notifying me'),
            'close'     => lang('Stop new comments'),
            'reopen'    => lang('Allow new comments'),
            'reply'     => true,
            'watch'     => true,
        )),
    ),

    // The inbox: conversations the visitor started (a signed-in submission
    // of the contact form), or is watching; the staff see them all. The
    // contact form's subject is its topic.
    'inbox_list' => array(
        'page'   => 'inbox',
        'slug'   => lang('form-list'),
        'config' => array(
            'regionType'              => 'form_list_view',
            'custom_form_page_id'     => '{{tab:contact}}',
            'detail_page_id'          => '{{tab:conversation}}',
            'items_per_page'          => 20,
            'order_by_field'          => 'submitted_date_and_time',
            'order_by_direction'      => 'DESC',
            'viewer_filter'           => true,
            'viewer_filter_submitter' => true,
            'viewer_filter_watcher'   => true,
            'viewer_filter_editor'    => true,
            'empty_message'           => lang('No conversations yet. Start one from the contact page.'),
        ),
        'tree'   => $widget_root(array(
            $el('div', 'list-group', lang('Conversation List'), array(
                $loop(array(
                    $el('a', 'list-group-item list-group-item-action py-3', lang('Conversation'), array(
                        $el('div', 'd-flex w-100 justify-content-between gap-3', lang('Top Line'), array(
                            $span(lang('Access and facilities'), 'fw-semibold text-truncate', lang('Subject'), $bind('topic')),
                            $span(lang('Date'), 'small text-body-secondary text-nowrap', lang('Date'), $bind('submitted_date_and_time')),
                        )),
                        $el('div', 'd-flex align-items-center gap-2 small text-body-secondary mt-1', lang('Replies'), array(
                            $icon('bi-chat-left-text'),
                            $span('0', 'fw-semibold', lang('Reply Count'), $bind('number_of_comments')),
                            $span(lang('replies'), '', lang('Label')),
                        )),
                    ), array('href' => '#', '_bindings' => array('href' => 'form_item_view'))),
                )),
            )),
        )),
    ),

    // One conversation: the first message; the answers follow as comments.
    'conversation' => array(
        'page'   => 'conversation',
        'slug'   => lang('form-detail'),
        'config' => array(
            'regionType'          => 'form_item_view',
            'custom_form_page_id' => '{{tab:contact}}',
            'access_control'      => 'submitter_only',
            'not_found_message'   => lang('This conversation could not be found, or it is not yours to read.'),
        ),
        'tree'   => $widget_root(array(
            $container(array(
                $row(array(
                    $col(array(
                        $el('div', 'text-center py-5', lang('Not Found'), array(
                            $icon('bi-chat-left-dots', 'display-5 text-body-tertiary'),
                            $heading('h2', lang('Conversation not found'), 'h3 fw-semibold mt-3'),
                            $para(lang('This conversation could not be found, or it is not yours to read.'), 'text-body-secondary mb-4', $bind('not_found')),
                            $link(lang('Back to the inbox'), '{{page:inbox}}', 'btn btn-primary px-4'),
                        ), $show_when('record_not_found')),
                        $el('div', '', lang('Conversation'), array(
                            $el('div', 'alert alert-success d-flex gap-2', lang('Sent Notice'), array(
                                $icon('bi-check-circle', 'mt-1'),
                                $span(lang('Thank you, your message has reached us. Our answers appear on this page and in your inbox, and you can write back below.'), '', lang('Text')),
                            ), array_merge(array('_attrs' => array($attr('role', 'status'))), $show_when('submitted_this_session'))),
                            $el('div', 'alert alert-info', lang('New Account'), array(
                                $el('p', 'fw-semibold mb-2', lang('Title'), array(), array('text' => lang('We opened an account for you'))),
                                $el('p', 'mb-1', lang('Sign-in Email'), array(
                                    $span(lang('Email') . ': ', '', lang('Label')),
                                    $span('sample@example.com', 'fw-semibold', lang('Value'), $bind('__new_account_email')),
                                )),
                                // The single-use set password link, for the person who sent the form
                                // while it is live; the sentence below covers a used or expired link.
                                $link(lang('Set your password'), '#', 'btn btn-sm btn-primary', array(),
                                    array('_bindings' => array('href' => '__new_account_set_password_url', 'eo_visible_if' => 'has_set_password_link'))),
                                $para(lang('You can set a password with "Forgot password" on the sign-in page.'), 'small mt-2 mb-0'),
                            ), $show_when('has_new_account')),
                            $el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-2 mb-3', lang('Toolbar'), array(
                                $el('a', 'd-inline-flex align-items-center gap-1 small fw-semibold link-primary text-decoration-none', lang('Link'), array(
                                    $icon('bi-arrow-left'),
                                    $span(lang('Inbox'), '', lang('Link Text')),
                                ), array('href' => '{{page:inbox}}')),
                                $edit_button(),
                            )),
                            $heading('h1', lang('Access and facilities'), 'h3 fw-semibold mb-1', $bind('topic')),
                            $el('p', 'd-flex flex-wrap align-items-center gap-2 small text-body-secondary mb-4', lang('Conversation Details'), array(
                                $icon('bi-calendar3'),
                                $span(lang('Date'), '', lang('Date'), $bind('submitted_date_and_time')),
                                $icon('bi-hash', 'ms-2'),
                                $span('ABC123', '', lang('Reference Code'), $bind('reference_code')),
                            )),
                            $el('div', 'p-4 rounded-3 bg-body-tertiary', lang('First Message'), array(
                                $el('p', 'd-flex align-items-center gap-2 fw-semibold mb-2', lang('Sender'), array(
                                    $icon('bi-person-circle', 'fs-5 text-primary'),
                                    $span(lang('Jane'), '', lang('First Name'), $bind('first_name')),
                                    $span(lang('Cooper'), '', lang('Last Name'), $bind('last_name')),
                                )),
                                $el('div', 'small mb-3', lang('Contact Details'), array(
                                    $el('p', 'pg-hide-if-empty mb-1', lang('Email'), array($span(lang('Email') . ': ', 'text-body-secondary', lang('Label')), $span('jane.cooper@example.com', 'pg-field-value text-break', lang('Email'), $bind('email')))),
                                    $el('p', 'pg-hide-if-empty mb-1', lang('Phone'), array($span(lang('Phone') . ': ', 'text-body-secondary', lang('Label')), $span('+90 555 000 00 00', 'pg-field-value', lang('Phone'), $bind('phone')))),
                                )),
                                $el('div', 'lh-lg', lang('Message'), array(), array_merge(
                                    array('text' => lang('Hello, is there a lift to the upper floor of the Central Library, and are there study tables near it?')), $bind('message'))),
                            )),
                        ), $show_when('record_found')),
                    ), '', '8'),
                ), '', 'center'),
            ), 'py-5'),
        )),
    ),

    // The answers in a conversation: the conversation page's own Comments
    // widget, which shows them only to whoever may read the conversation
    // above it. Oldest first, one after another, all on one page, never
    // pinned. No Reply, Share or follow box: the conversation has two sides,
    // its sender is e-mailed every answer and the staff every new message.
    'conversation_replies' => array(
        'page'   => 'conversation',
        'slug'   => lang('comments'),
        'config' => array(
            'regionType' => 'comments',
            'order'      => 'oldest',
            'featured'   => 'none',
            'layout'     => 'flat',
            'max_depth'  => 1,
            'per_page'   => 0,
        ),
        'tree'   => $comment_thread(array(
            'title'     => lang('Replies'),
            'empty'     => lang('No replies yet. Our answer will appear here.'),
            'heading'   => lang('Write a reply'),
            'label'     => lang('Your reply'),
            'sign_in'   => lang('Sign in to reply.'),
            'submit'    => lang('Send reply'),
            'watch_box' => '',
            'follow'    => '',
            'unfollow'  => '',
            'close'     => lang('Stop new replies'),
            'reopen'    => lang('Allow new replies'),
            'reply'     => false,
            'watch'     => false,
        )),
    ),

    // The help center's search: the whole site for ?query=, ten results a
    // page. A result that matches a search section links to that part of
    // its page (^^__result_section^^ names it).
    'site_search' => array(
        'page'   => 'search',
        'slug'   => lang('search'),
        'config' => array(
            'regionType'       => 'search_results',
            'search_scope'     => 'all',
            'result_order'     => 'pages',
            'results_per_page' => 10,
            'empty_message'    => lang('Nothing matched your search. Try fewer or different words.'),
        ),
        'tree'   => $widget_root(array(
            $el('form', 'mb-4', lang('Search Form'), array(
                $el('div', 'input-group input-group-lg', lang('Search Box'), array(
                    $el('input', 'form-control', '', array(), array(
                        '_attrs'    => array($attr('type', 'search'), $attr('placeholder', lang('Search the site…')), $attr('aria-label', lang('Search the site'))),
                        '_bindings' => array('value' => 'search_query'),
                    )),
                    $el('button', 'btn btn-primary px-4', lang('Search Button'), array($icon('bi-search')), array(
                        '_attrs'    => array($attr('type', 'submit'), $attr('aria-label', lang('Search'))),
                        '_bindings' => array('action' => 'submit_search'),
                    )),
                )),
            ), array('_bindings' => array('action' => 'search_form'))),
            $para(lang('Results heading'), 'fw-semibold pb-3 mb-0 border-bottom', $bind('__results_heading')),
            $el('div', '', lang('Results'), array(
                $loop(array(
                    $el('article', 'py-3 border-bottom position-relative', lang('Result Row'), array(
                        $span(lang('Page'), 'badge bg-secondary-subtle text-secondary-emphasis mb-2', lang('Result Type'), $bind('__result_type_label')),
                        $el('h2', 'h5 fw-semibold mb-1 position-static', lang('Result Title'), array(
                            $link(lang('Title'), '#', 'stretched-link link-body-emphasis text-decoration-none', array(),
                                array('_bindings' => array('href' => '__result_url', 'text' => '__result_title'))),
                        )),
                        $para(lang('Opening Hours'), 'small fw-semibold text-primary mb-1', array_merge(array('customName' => lang('Result Section')), $bind('__result_section'))),
                        $para(lang('Excerpt'), 'small text-body-secondary mb-0', $bind('__result_excerpt')),
                    )),
                )),
            )),
            $el('div', 'mt-4', lang('Pagination'), array(), array('_bindings' => array('section' => 'pagination'))),
        )),
    ),

    'error_page' => array(
        'page'   => 'error',
        'slug'   => lang('error'),
        'config' => array('regionType' => 'error_page'),
        'tree'   => 'starter',
    ),

    'email_message_admin' => array(
        'page'   => 'email_new_message',
        'slug'   => lang('form-detail'),
        'config' => array(
            'regionType'          => 'form_item_view',
            'custom_form_page_id' => '{{tab:contact}}',
            'access_control'      => 'public',
            'not_found_message'   => lang('The message could not be found.'),
        ),
        'tree'   => $widget_root(array(
            $mail_heading(lang('A new message has arrived')),
            $mail_para(lang('It came from the contact form. Answer it on the conversation page: the answer reaches the sender by e-mail and in their inbox.')),
            $mail_box(array(
                $mail_line(lang('Sender'), array(
                    $span(lang('Jane'), '', lang('First Name'), $bind('first_name')),
                    $span(' ', '', lang('Text')),
                    $span(lang('Cooper'), '', lang('Last Name'), $bind('last_name')),
                )),
                $mail_line(lang('Email'), array($span('jane.cooper@example.com', '', lang('Email'), $bind('email')))),
                $mail_line(lang('Phone'), array($span('+90 555 000 00 00', '', lang('Phone'), $bind('phone')))),
                $mail_line(lang('Subject'), array($span(lang('Access and facilities'), '', lang('Subject'), $bind('topic')))),
            ), lang('Sender')),
            $el('div', 'lh-lg', lang('Message'), array(), array_merge(
                array('text' => lang('Hello, is there a lift to the upper floor of the Central Library, and are there study tables near it?')), $bind('message'))),
            $mail_button(lang('Open the conversation'), '{{page:conversation}}?r=^^reference_code^^'),
            $el('p', 'small text-body-secondary mt-4 mb-0', lang('Reference'), array(
                $span(lang('Reference Code') . ': ', '', lang('Label')),
                $span('ABC123', '', lang('Reference Code'), $bind('reference_code')),
            ), $mail_style('font-size:13px;color:#4b5563;margin:24px 0 0')),
        )),
    ),
    'email_message_sender' => array(
        'page'   => 'email_message_received',
        'slug'   => lang('form-detail'),
        'config' => array(
            'regionType'          => 'form_item_view',
            'custom_form_page_id' => '{{tab:contact}}',
            'access_control'      => 'public',
            'not_found_message'   => lang('The message could not be found.'),
        ),
        'tree'   => $widget_root(array(
            $mail_heading(lang('Your message has reached us')),
            $mail_greeting(),
            $mail_para(lang('Thank you for writing to us. Our answer will be on the conversation page and in your inbox, and we will let you know by e-mail when it is there.')),
            $mail_box(array(
                $el('p', 'fw-semibold mb-2', lang('Subject'), array(), array_merge(
                    array('text' => lang('Access and facilities'), '_attrs' => array($attr('style', 'font-weight:600;margin:0 0 8px'))), $bind('topic'))),
                $el('div', 'lh-lg', lang('Message'), array(), array_merge(
                    array('text' => lang('Hello, is there a lift to the upper floor of the Central Library, and are there study tables near it?')), $bind('message'))),
            ), lang('Your Message')),
            $mail_button(lang('Open the conversation'), '{{page:conversation}}?r=^^reference_code^^'),
            // The account the form opened for a visitor who had none: the
            // address it signs in with, and how to choose a password.
            $el('div', 'border-top pt-3', lang('New Account'), array(
                $el('p', 'mb-2', lang('Sign-in Email'), array(
                    $span(lang('We opened an account for you with this address:') . ' ', '', lang('Label')),
                    $span('sample@example.com', 'fw-semibold', lang('Value'), $bind('__new_account_email')),
                ), $mail_style('margin:0 0 8px')),
                $el('p', 'mb-0', lang('Password'), array(
                    $span(lang('To choose your password, use') . ' ', '', lang('Label')),
                    $link(lang('Forgot Password'), '{{page:forgot_password}}', ''),
                ), $mail_style('margin:0')),
            ), array_merge($mail_style('border-top:1px solid #dbeafe;padding-top:16px'), $show_when('has_new_account'))),
        )),
    ),
);

return array('pages' => $standard_pages, 'widgets' => $standard_widgets);
