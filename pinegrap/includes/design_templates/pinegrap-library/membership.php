<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Public Library", its library card and reservation
 * requests: the join page (the Membership form), the request's own page
 * with its messages, My Library Card and the staff's list; the item
 * reservation (the Reservations form), its own page with its messages, My
 * Reserved Titles and the staff's list; the e-mails of both requests; the
 * Friends of the Library, a supporter's membership sold in the shop, with
 * its product, cart, checkout and order pages and the receipt e-mail.
 * Included after parts.php, mail.php, catalogue.php and events.php in the
 * same scope (it uses the request pieces of events.php); returns
 * array('pages' => ..., 'widgets' => ..., 'catalog' => ...).
 *
 * The library card stays free and is never sold. A Friend's membership is
 * a gift to the library that lasts a year (membership_days), is not
 * shipped and needs the shop: every Friends page and widget carries
 * 'requires' => 'ecommerce', and the only way to it outside them is the
 * about page's Friends band, a widget that needs the shop too, so a site
 * without the shop shows no dead link.
 *
 * A library card is a request: a record of the Membership form with the
 * reader's birth date, address, home branch, the kind of card and a proof
 * of address kept in the private folder. The staff check it, set its
 * office-use-only Status and answer under it; the card itself is issued
 * at the desk. A reader without an account gets one (auto-registration),
 * so the request's page and My Library Card show it at once.
 *
 * A reservation is a request, never a hold in a library system: a record
 * of the Reservations form. The title starts with what the title page
 * sends (?title=, the title's own words): a text field, so a title the
 * staff add later, or one not in the catalogue, is taken as well. The
 * staff set it aside at the pick-up branch, set its Status and tell the
 * reader under it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

$membership_pages = array();

// The sample requests the canvas shows. The birth date is never a date in
// the sample: the field shows what it holds.
$sample_card_kind = $card_kinds[0];
$sample_home_branch = $branch_titles[0];
$sample_birth = lang('Date of birth');
$sample_address = lang('Mill Lane 8, Riverside');
$sample_membership_notes = lang('I moved here last month; my rental contract is attached as proof of address.');
$sample_title_key = 'harbour';
$sample_title = $catalogue_items[$sample_title_key]['title'];
$sample_card_number = 'LIB 004521';
$sample_pickup = $branch_titles[1];
$sample_reservation_notes = lang('The large print edition would be even better, if you have it.');

// ── Pages ───────────────────────────────────────────────────────────────

// The library card request. What is sent opens the request's own page.
$membership_pages[] = array(
    'key'              => 'join',
    'name'             => lang('join-the-library'),
    'folder'           => 'public',
    'title'            => lang('Join the Library'),
    'meta_description' => lang('Ask for a free library card online: send your details and proof of address, and collect your card at the branch you choose.'),
    'form'             => array(
        'form_name'            => lang('Membership'),
        'confirmation_message' => lang('Thank you, your library card request has reached us. We check it within two working days.'),
        'confirmation_page_id' => '{{tab:membership_view}}',
        'auto_registration'    => 1,
        'notify_email'         => '{{site_email}}',
        'notify_subject'       => lang('New library card request: ^^last_name^^'),
        'notify_page_id'       => '{{tab:email_membership_new}}',
        'confirm_email'        => 1,
        'confirm_subject'      => lang('We received your library card request'),
        'confirm_page_id'      => '{{tab:email_membership_received}}',
    ),
    'tree'             => $request_page(lang('Join the Library'),
        lang('A library card is free for everyone who lives, works or studies in town. Send your details and a proof of address; we tell you when your card is ready to collect.'),
        'membership_form',
        $request_aside(array(
            lang('Your request opens its own page, and an account for you if you have none.'),
            lang('We check your details within two working days and write to you there.'),
            lang('Collect your card at your home branch: bring the same proof of address.'),
            lang('Your card works in every branch and opens the eBooks and online services.'),
        ), lang('Find a Branch'), '{{page:visit}}')),
);

// One library card request: the request, its status and the messages.
$membership_pages[] = $request_view('membership_view', lang('library-card-request'), lang('Library Card Request'),
    'membership_detail', 'membership_messages', pg_comment_mail_subject(lang('There is a new message about your library card'), 'card_kind'));

// My Library Card: the reader's own requests (for the staff, everybody's).
$membership_pages[] = array(
    'key'     => 'my_memberships',
    'name'    => lang('my-library-card'),
    'folder'  => 'registration',
    'title'   => lang('My Library Card'),
    'search'  => false,
    'sitemap' => false,
    'tree'    => $page(array(
        $page_header(lang('My Library Card'), lang('Your library card requests, their status and the library\'s answers, newest first.')),
        $el('section', 'py-5', lang('Content'), array(
            $container(array(
                $row(array(
                    $col(array($widget('my_memberships_list')), '', '8'),
                    $col(array(
                        $el('div', 'p-4 rounded-3 bg-body-tertiary', lang('With Your Card'), array(
                            $el('p', 'd-flex align-items-center gap-2 fw-semibold mb-2', lang('Title'), array(
                                $icon('bi-person-vcard', 'text-primary'),
                                $span(lang('Your card is ready?'), '', lang('Text')),
                            )),
                            $para(lang('Reserve a title from the catalogue and collect it at the branch you choose.'), 'small text-body-secondary mb-3'),
                            $link(lang('Search the Catalogue'), '{{page:catalogue}}', 'btn btn-sm btn-primary px-3'),
                        )),
                    ), '', '4'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
    ), false),
);

$membership_pages[] = $staff_list_page('staff_memberships', lang('all-library-card-requests'), lang('Library Card Requests'),
    lang('Every library card request, newest first: check the proof of address, set the status and write to the reader under each.'),
    'staff_memberships_list');

// The reservation. What is sent opens the request's own page.
$membership_pages[] = array(
    'key'              => 'reserve',
    'name'             => lang('reserve-a-title'),
    'folder'           => 'public',
    'title'            => lang('Reserve a Title'),
    'meta_description' => lang('Reserve a book, film or audiobook with your library card and collect it at the branch you choose: we tell you when it is ready.'),
    'form'             => array(
        'form_name'            => lang('Title Reservations'),
        'confirmation_message' => lang('Thank you, your reservation has reached us. We tell you when the title is ready to collect.'),
        'confirmation_page_id' => '{{tab:reservation_view}}',
        'auto_registration'    => 1,
        'notify_email'         => '{{site_email}}',
        'notify_subject'       => lang('New reservation: ^^title^^'),
        'notify_page_id'       => '{{tab:email_reservation_new}}',
        'confirm_email'        => 1,
        'confirm_subject'      => lang('We received your reservation'),
        'confirm_page_id'      => '{{tab:email_reservation_received}}',
    ),
    'tree'             => $request_page(lang('Reserve a Title'),
        lang('Tell us the title and where you would like to collect it. Reserving is free; we keep the title for you for a week once it is ready.'),
        'reservation_form',
        $request_aside(array(
            lang('Your reservation opens its own page, and an account for you if you have none.'),
            lang('We set the title aside at your pick-up branch and tell you there and by e-mail when it is ready.'),
            lang('Collect it within a week with your library card.'),
            lang('Changed your mind? Write to us on the reservation\'s page.'),
        ), lang('Search the Catalogue'), '{{page:catalogue}}')),
);

// One reservation: the request, its status and the messages.
$membership_pages[] = $request_view('reservation_view', lang('title-reservation'), lang('Title Reservation'),
    'reservation_detail', 'reservation_messages', pg_comment_mail_subject(lang('There is a new message about your reservation'), 'title'));

// My Reserved Titles: the reader's own reservations (for the staff,
// everybody's).
$membership_pages[] = array(
    'key'     => 'my_reservations',
    'name'    => lang('my-reserved-titles'),
    'folder'  => 'registration',
    'title'   => lang('My Reserved Titles'),
    'search'  => false,
    'sitemap' => false,
    'tree'    => $page(array(
        $page_header(lang('My Reserved Titles'), lang('The titles you reserved, whether they are ready to collect and the library\'s answers, newest first.')),
        $el('section', 'py-5', lang('Content'), array(
            $container(array(
                $row(array(
                    $col(array($widget('my_reservations_list')), '', '8'),
                    $col(array(
                        $el('div', 'p-4 rounded-3 bg-body-tertiary', lang('New Request'), array(
                            $el('p', 'd-flex align-items-center gap-2 fw-semibold mb-2', lang('Title'), array(
                                $icon('bi-bookmark-plus', 'text-primary'),
                                $span(lang('Another title?'), '', lang('Text')),
                            )),
                            $para(lang('Find it in the catalogue and reserve it from its page; your details are filled in for you.'), 'small text-body-secondary mb-3'),
                            $link(lang('Search the Catalogue'), '{{page:catalogue}}', 'btn btn-sm btn-primary px-3'),
                        )),
                    ), '', '4'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
    ), false),
);

$membership_pages[] = $staff_list_page('staff_reservations', lang('all-title-reservations'), lang('Title Reservations'),
    lang('Every reservation, newest first: set the title aside, set the status and tell the reader under each.'),
    'staff_reservations_list');

// The e-mails: what the library receives and the reply to the reader, for
// each request.
$membership_pages[] = array_merge($mail_settings, array(
    'key'   => 'email_membership_new',
    'name'  => lang('email-new-library-card-request'),
    'title' => lang('New Library Card Request E-mail'),
    'tree'  => $mail_page(array($widget('email_membership_admin'))),
));
$membership_pages[] = array_merge($mail_settings, array(
    'key'   => 'email_membership_received',
    'name'  => lang('email-library-card-request-received'),
    'title' => lang('Library Card Request Received E-mail'),
    'tree'  => $mail_page(array($widget('email_membership_client'))),
));
$membership_pages[] = array_merge($mail_settings, array(
    'key'   => 'email_reservation_new',
    'name'  => lang('email-new-title-reservation'),
    'title' => lang('New Title Reservation E-mail'),
    'tree'  => $mail_page(array($widget('email_reservation_admin'))),
));
$membership_pages[] = array_merge($mail_settings, array(
    'key'   => 'email_reservation_received',
    'name'  => lang('email-title-reservation-received'),
    'title' => lang('Title Reservation Received E-mail'),
    'tree'  => $mail_page(array($widget('email_reservation_client'))),
));

// ── Widgets ─────────────────────────────────────────────────────────────

// A line of an e-mail for an answer a mailbox must not hold: $word says that
// the question was answered. The line leaves with an empty field.
$mail_answered = function ($label, $field, $word) use ($mail_line, $span) {
    return $mail_line($label, array($span($word, '', lang('Value'), array(
        '_bindings'   => array('show_if' => $field),
        '_bindParams' => array('show_if' => array('op' => 'not_empty')),
    ))));
};
// The card request's details, for its e-mails. The proof of address is not
// named there either: it is opened from the request's page.
$mail_membership = function ($word) use ($mail_box, $mail_line, $span, $bind, $sample_card_kind, $sample_home_branch, $sample_address, $mail_answered) {
    return $mail_box(array(
        $mail_line(lang('Card'), array($span($sample_card_kind, '', lang('Card'), $bind('card_kind')))),
        $mail_line(lang('Home Branch'), array($span($sample_home_branch, '', lang('Home Branch'), $bind('home_branch')))),
        $mail_answered(lang('Date of Birth'), 'birth_date', $word),
        $mail_line(lang('Address'), array($span($sample_address, '', lang('Address'), $bind('address')))),
        $mail_answered(lang('Proof of Address'), 'proof_of_address', $word),
    ), lang('Library Card Request'));
};
// The reservation's title and pick-up branch, for its e-mails.
$mail_reservation = function () use ($mail_box, $mail_line, $span, $bind, $sample_title, $sample_card_number, $sample_pickup) {
    return $mail_box(array(
        $mail_line(lang('Title'), array($span($sample_title, '', lang('Title'), $bind('title')))),
        $mail_line(lang('Library Card Number'), array($span($sample_card_number, '', lang('Library Card Number'), $bind('card_number')))),
        $mail_line(lang('Pick-up Branch'), array($span($sample_pickup, '', lang('Pick-up Branch'), $bind('pickup_branch')))),
    ), lang('Title Reservation'));
};
$membership_row = function ($staff = false) use ($el, $icon, $span, $bind, $request_row, $sample_card_kind, $sample_home_branch, $membership_statuses) {
    return $request_row($staff, $sample_card_kind, 'card_kind', lang('Card'), $membership_statuses[0], array(
        $el('span', 'd-inline-flex align-items-center gap-1', lang('Home Branch'), array(
            $icon('bi-geo-alt'), $span($sample_home_branch, '', lang('Home Branch'), $bind('home_branch')),
        )),
    ));
};
$reservation_row = function ($staff = false) use ($el, $icon, $span, $bind, $request_row, $sample_title, $sample_pickup, $reservation_statuses) {
    return $request_row($staff, $sample_title, 'title', lang('Title'), $reservation_statuses[0], array(
        $el('span', 'd-inline-flex align-items-center gap-1', lang('Pick-up Branch'), array(
            $icon('bi-geo-alt'), $span($sample_pickup, '', lang('Pick-up Branch'), $bind('pickup_branch')),
        )),
    ));
};
$membership_missing = lang('This library card request could not be found, or it is not yours to see.');
$reservation_missing = lang('This reservation could not be found, or it is not yours to see.');

$membership_widgets = array(

    // The library card request: the fields are the page's form. The proof
    // of address goes to the private folder, opened only by the staff and
    // the reader. The Status is the library's (office use only): every
    // request starts as Request received.
    'membership_form' => array(
        'page'   => 'join',
        'slug'   => 'form',
        'config' => array('regionType' => 'custom_form', 'form_source' => 'page'),
        'tree'   => $widget_root(array(
            $form_step(1, lang('Your card')),
            $row(array(
                $col(array($field('lib-mb-card', lang('Card'), $select('lib-mb-card', 'card_kind', '', $card_kinds, true, $card_kinds[0]))), '6'),
                $col(array($field('lib-mb-branch', lang('Home Branch'), $select('lib-mb-branch', 'home_branch', '', $branch_titles, true, $branch_titles[0]), 'mb-3',
                    lang('Where you will collect your card.'))), '6'),
            ), '3'),
            $form_step(2, lang('About you')),
            $contact_fields('lib-mb'),
            $row(array(
                $col(array($field('lib-mb-birth', lang('Date of Birth'), $input('lib-mb-birth', 'date', 'birth_date', 'bday'))), '6'),
            ), '3'),
            $field('lib-mb-address', lang('Address'), $textarea('lib-mb-address', 'address', 2)),
            $field('lib-mb-proof', lang('Proof of Address'), $file('lib-mb-proof', 'proof_of_address', 'private'), 'mb-3',
                lang('A recent bill, a rental contract or an official letter with your name and address (PDF or a picture).')),
            $field('lib-mb-notes', lang('Notes'), $textarea('lib-mb-notes', 'notes', 3, false), 'mb-3',
                lang('Anything we should know, such as a card for a child you look after.')),
            $radios('lib-mb-reply', 'reply_by', lang('Reply by'), $contact_choices, $contact_choices[0][0]),
            $field('lib-mb-status', lang('Status'), $select('lib-mb-status', 'status', '', $membership_statuses, false, $membership_statuses[0], array('office_use_only' => true))),
            $agree('lib-mb-consent', 'consent', lang('I agree that the library keeps these details and my proof of address to issue my card.'), true),
            $captcha(),
            $el('div', 'd-flex flex-wrap align-items-center gap-3', lang('Send Area'), array(
                $submit(lang('Send the Request'), 'btn btn-primary btn-lg px-4'),
                $para(lang('A library card is free. We check your request within two working days.'), 'small text-body-secondary mb-0'),
            )),
            $loop(array()),
        )),
    ),

    // One library card request; the library's answers follow as comments.
    'membership_detail' => $detail_widget('membership_view', 'join', $membership_missing, 'submitter_only') + array(
        'tree' => $request_detail(lang('My Library Card'), 'my_memberships', $membership_missing, lang('Library card request not found'),
            lang('Library Card Request'), $sample_card_kind, 'card_kind', $membership_statuses[0],
            lang('Thank you, your request has reached us. We check it here within two working days; this page shows the status, and you can write to us below.'),
            array_merge(
                $detail(lang('Home Branch'), '', lang('Home Branch'), $bound($sample_home_branch, 'home_branch')),
                $detail(lang('Name'), '', lang('Name'), $visitor_name(), true),
                $detail(lang('Date of Birth'), '', lang('Date of Birth'), $bound($sample_birth, 'birth_date')),
                $detail(lang('Address'), '', lang('Address'), $bound($sample_address, 'address')),
                $detail(lang('Proof of Address'), 'text-break', lang('Proof of Address'), array(
                    // A link counts as content even without an address, so the
                    // file itself is the value the row is judged by.
                    $span('proof-of-address.pdf', 'pg-field-value d-none', lang('Value'), $bind('proof_of_address')),
                    $link('proof-of-address.pdf', '#', '', array(), array('target' => '_blank', 'rel' => 'noopener',
                        '_bindings' => array('href' => 'proof_of_address', 'text' => 'proof_of_address__file_name'))),
                ), true),
                $detail(lang('Reply by'), '', lang('Reply by'), $bound($contact_choices[0][1], 'reply_by')),
                $detail(lang('Email'), 'text-break', lang('Email'), $bound('jane.cooper@example.com', 'email')),
                $detail(lang('Phone'), '', lang('Phone'), $bound('+90 555 000 00 00', 'phone')),
                $detail(lang('Reference Code'), 'mb-0 font-monospace', lang('Reference Code'), $bound('ABC123', 'reference_code'))
            ),
            $sample_membership_notes,
            lang('A question, or asked for more information? Write to us below; we answer here and by e-mail.')),
    ),

    'membership_messages' => $request_messages('membership_view',
        lang('No messages yet. The library\'s answer comes here; you can write to us about your card too.')),

    'my_memberships_list' => $request_list('my_memberships', 'join', 'membership_view', $membership_row, array(), '',
        lang('No library card requests yet. Join the library: the card is free.')),

    'staff_memberships_list' => $request_list('staff_memberships', 'join', 'membership_view', $membership_row,
        array('first_name', 'last_name', 'email', 'card_kind', 'home_branch', 'status'),
        lang('Search by name, e-mail, card, branch or status...'), lang('No library card requests yet.')),

    // The reservation: the fields are the page's form. The title starts
    // with what the title page sends (?title=). The Status is the
    // library's (office use only): every request starts as Request
    // received.
    'reservation_form' => array(
        'page'   => 'reserve',
        'slug'   => 'form',
        'config' => array('regionType' => 'custom_form', 'form_source' => 'page'),
        'tree'   => $widget_root(array(
            $form_step(1, lang('The title')),
            $field('lib-rs-title', lang('Title'), $input('lib-rs-title', 'text', 'title', 'off', true, array('url_param' => 'title')), 'mb-3',
                lang('Filled in from the title\'s page; write the title and its author if it is empty.')),
            $row(array(
                $col(array($field('lib-rs-card', lang('Library Card Number'), $input('lib-rs-card', 'text', 'card_number', 'off'), 'mb-3',
                    lang('Printed under the barcode on your card.'))), '6'),
                $col(array($field('lib-rs-pickup', lang('Pick-up Branch'), $select('lib-rs-pickup', 'pickup_branch', '', $branch_titles, true, $branch_titles[0]))), '6'),
            ), '3'),
            $field('lib-rs-notes', lang('Notes'), $textarea('lib-rs-notes', 'notes', 3, false), 'mb-3',
                lang('Another edition or format that would do, or a date after which you no longer need it.')),
            $form_step(2, lang('How to reach you')),
            $contact_fields('lib-rs'),
            $radios('lib-rs-reply', 'reply_by', lang('Reply by'), $contact_choices, $contact_choices[0][0]),
            $field('lib-rs-status', lang('Status'), $select('lib-rs-status', 'status', '', $reservation_statuses, false, $reservation_statuses[0], array('office_use_only' => true))),
            $agree('lib-rs-consent', 'consent', lang('I agree that the library keeps these details to set the title aside for me.'), true),
            $captcha(),
            $el('div', 'd-flex flex-wrap align-items-center gap-3', lang('Send Area'), array(
                $submit(lang('Reserve'), 'btn btn-primary btn-lg px-4'),
                $para(lang('Reserving is free. We tell you when the title is ready to collect.'), 'small text-body-secondary mb-0'),
            )),
            $loop(array()),
        )),
    ),

    // One reservation; the library's answers follow as comments.
    'reservation_detail' => $detail_widget('reservation_view', 'reserve', $reservation_missing, 'submitter_only') + array(
        'tree' => $request_detail(lang('My Reserved Titles'), 'my_reservations', $reservation_missing, lang('Reservation not found'),
            lang('Title Reservation'), $sample_title, 'title', $reservation_statuses[0],
            lang('Thank you, your reservation has reached us. This page shows when the title is ready to collect, and you can write to us below.'),
            array_merge(
                $detail(lang('Library Card Number'), '', lang('Library Card Number'), $bound($sample_card_number, 'card_number')),
                $detail(lang('Pick-up Branch'), '', lang('Pick-up Branch'), $bound($sample_pickup, 'pickup_branch')),
                $detail(lang('Reply by'), '', lang('Reply by'), $bound($contact_choices[0][1], 'reply_by')),
                $detail(lang('Name'), '', lang('Name'), $visitor_name(), true),
                $detail(lang('Email'), 'text-break', lang('Email'), $bound('jane.cooper@example.com', 'email')),
                $detail(lang('Phone'), '', lang('Phone'), $bound('+90 555 000 00 00', 'phone')),
                $detail(lang('Reference Code'), 'mb-0 font-monospace', lang('Reference Code'), $bound('ABC123', 'reference_code'))
            ),
            $sample_reservation_notes,
            lang('Another branch, or no longer need it? Write to us below; we answer here and by e-mail.')),
    ),

    'reservation_messages' => $request_messages('reservation_view',
        lang('No messages yet. The library\'s answer comes here; you can write to us about the title too.')),

    'my_reservations_list' => $request_list('my_reservations', 'reserve', 'reservation_view', $reservation_row, array(), '',
        lang('No reservations yet. Find a title in the catalogue and reserve it from its page.')),

    'staff_reservations_list' => $request_list('staff_reservations', 'reserve', 'reservation_view', $reservation_row,
        array('first_name', 'last_name', 'email', 'title', 'card_number', 'pickup_branch', 'status'),
        lang('Search by name, e-mail, title, card number or status...'), lang('No reservations yet.')),

    // The e-mail pages' widgets: drawn for the submission just sent.
    'email_membership_admin' => $detail_widget('email_membership_new', 'join', lang('The library card request could not be found.'), 'public') + array(
        'tree' => $widget_root(array(
            $mail_heading(lang('A new library card request')),
            $mail_para(lang('It came from the join form. Check the proof of address on the request\'s page, set the status and write to the reader there; what you write reaches them by e-mail.')),
            $mail_membership(lang('Answered, see the record')),
            $mail_sender($sample_membership_notes),
            $mail_button(lang('Open the request'), '{{page:membership_view}}?r=^^reference_code^^'),
            $mail_reference(),
        )),
    ),
    'email_membership_client' => $detail_widget('email_membership_received', 'join', lang('The library card request could not be found.'), 'public') + array(
        'tree' => $widget_root(array(
            $mail_heading(lang('We received your library card request')),
            $mail_greeting(),
            $mail_para(lang('Thank you. We check your details within two working days and tell you on the request\'s page and by e-mail when your card is ready to collect.')),
            $mail_membership(lang('Your answer has reached us')),
            $mail_para(lang('Bring the same proof of address when you collect your card.')),
            $mail_button(lang('Open my request'), '{{page:membership_view}}?r=^^reference_code^^'),
            $mail_new_account(),
        )),
    ),
    'email_reservation_admin' => $detail_widget('email_reservation_new', 'reserve', lang('The reservation could not be found.'), 'public') + array(
        'tree' => $widget_root(array(
            $mail_heading(lang('A new reservation')),
            $mail_para(lang('It came from the reservation form. Set the title aside at the pick-up branch, set the status and tell the reader on the reservation\'s page; what you write reaches them by e-mail.')),
            $mail_reservation(),
            $mail_sender($sample_reservation_notes),
            $mail_button(lang('Open the reservation'), '{{page:reservation_view}}?r=^^reference_code^^'),
            $mail_reference(),
        )),
    ),
    'email_reservation_client' => $detail_widget('email_reservation_received', 'reserve', lang('The reservation could not be found.'), 'public') + array(
        'tree' => $widget_root(array(
            $mail_heading(lang('We received your reservation')),
            $mail_greeting(),
            $mail_para(lang('Thank you. We tell you on the reservation\'s page and by e-mail when the title is ready to collect; we keep it for you for a week.')),
            $mail_reservation(),
            $mail_para(lang('Changed your mind? Write to us on the reservation\'s page so the title goes to the next reader.')),
            $mail_button(lang('Open my reservation'), '{{page:reservation_view}}?r=^^reference_code^^'),
            $mail_new_account(),
        )),
    ),
);

// ── Friends of the Library ──────────────────────────────────────────────

// The two Friend memberships: a year each, the price the base currency's
// figure (USD's for a currency not listed), the same on the page and in
// the cart.
$friend_plans = array(
    'friend' => array('sku' => 'LIB-FRIEND', 'icon' => 'bi-heart', 'title' => lang('Friend of the Library'),
        'text'  => lang('A year as a Friend: your gift buys new books for the children\'s library and keeps the reading clubs free.'),
        'price' => array('USD' => 25, 'EUR' => 23, 'GBP' => 20, 'TRY' => 900)),
    'family' => array('sku' => 'LIB-FRIEND-FAMILY', 'icon' => 'bi-people', 'title' => lang('Family Friends of the Library'),
        'text'  => lang('A year for two adults and the children at home, with a place for each at the Friends\' evenings.'),
        'price' => array('USD' => 40, 'EUR' => 37, 'GBP' => 32, 'TRY' => 1450)),
);
$friend_perks = array(
    lang('First pick at the twice-yearly book sale'),
    lang('An invitation to the Friends\' evening with an author'),
    lang('Your name on the Friends\' board at the Central Library'),
    lang('A say in which new titles the library buys'),
);
$friend_base = defined('BASE_CURRENCY_CODE') ? strtoupper((string)BASE_CURRENCY_CODE) : 'USD';
$friend_price = function ($key) use ($friend_plans, $friend_base) {
    $prices = $friend_plans[$key]['price'];
    $amount = isset($prices[$friend_base]) ? $prices[$friend_base] : $prices['USD'];
    return sprintf(lang('%s a year'), pg_money_text($amount, defined('BASE_CURRENCY_SYMBOL') ? (string)BASE_CURRENCY_SYMBOL : '$'));
};

// The catalog, made once when the template is first opened
// (_pg_tpl_catalog()): the Friends group under the site's top group, each
// product found again by its SKU.
$friend_products = array();
$n = 0;
foreach ($friend_plans as $key => $f) {
    $friend_products[] = array(
        'sku'             => $f['sku'],
        'title'           => $f['title'],
        'description'     => $f['text'] . ' ' . implode(' · ', $friend_perks),
        'price'           => $f['price'],
        'shippable'       => false,
        'membership_days' => 365,
        'featured'        => $key === 'friend',
        'sort_order'      => ++$n,
        'keywords'        => lang('friends of the library, support, membership, donation'),
    );
}
$catalog = array(
    'folder'  => 'pinegrap_library_catalog',
    // The Details tab of every product's page.
    'details' => array(
        lang('Your year as a Friend starts as soon as the order is paid; the receipt comes by e-mail.'),
        lang('Borrowing stays free: a Friend\'s membership is a gift to the library, not a library card.'),
    ),
    'groups'  => array(
        'friends' => array(
            'parent'      => 'root',
            'title'       => lang('Friends of the Library'),
            'description' => lang('Support the library for a year and be the first to hear about its book sales and author evenings.'),
            'products'    => $friend_products,
        ),
    ),
);

$membership_pages[] = array(
    'key'              => 'friends',
    'requires'         => 'ecommerce',
    'name'             => lang('friends-of-the-library'),
    'folder'           => 'public',
    'title'            => lang('Friends of the Library'),
    'meta_description' => lang('Support your library for a year: new books for children, free reading clubs, and first pick at the book sale.'),
    'tree'             => $page(array(
        $page_header(lang('Friends of the Library'), lang('Borrowing is free and always will be. Friends give a little each year so the library can do more: new books, free clubs and author evenings.')),
        $el('section', 'py-5', lang('Memberships'), array(
            $container(array($widget('friends_catalog'))),
        ), array_merge($searchable('lib-friends', lang('friends, support, donate, membership, book sale, give')), array('_fx' => $fade_in))),
        $el('section', 'py-5 bg-body-tertiary', lang('What Friends Get'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $section_header(lang('Friends'), lang('A thank-you for every Friend')),
                        $rise($check_list($friend_perks)),
                    ), '', '6'),
                    $col(array(
                        $el('div', 'p-4 rounded-3 bg-body border', lang('Box'), array(
                            $heading('h3', lang('Looking for a library card?'), 'plb-display h5 mb-2'),
                            $para(lang('The card is free for everyone who lives, works or studies in town. Ask for one online and collect it at any branch.'), 'text-body-secondary mb-3'),
                            $link(lang('Join the Library'), '{{page:join}}', 'btn btn-outline-primary px-4'),
                        )),
                    ), '', '6'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
    )),
);

// The shop's own pages: a product's page, the cart, the checkout and the
// order.
$shop_page = function ($key, $name, $title, $widget_key) use ($page, $widget) {
    return array(
        'key'      => $key,
        'requires' => 'ecommerce',
        'name'     => $name,
        'folder'   => 'public',
        'title'    => $title,
        'search'   => false,
        'sitemap'  => false,
        'noindex'  => true,
        'tree'     => $page(array($widget($widget_key)), false),
    );
};
$membership_pages[] = array_merge($shop_page('product', lang('product-detail'), lang('Product'), 'product_detail'),
    array('search' => true, 'sitemap' => true, 'noindex' => false, 'meta_description' => lang('Product details, options and price.')));
$membership_pages[] = $shop_page('cart', lang('cart'), lang('Shopping Cart'), 'cart');
$membership_pages[] = $shop_page('checkout', lang('checkout'), lang('Checkout'), 'checkout');
$membership_pages[] = $shop_page('order', lang('order-summary'), lang('Order Summary'), 'order_view');

// The order receipt, sent to the billing address when an order is placed.
$membership_pages[] = array_merge($mail_settings, array(
    'key'      => 'email_order',
    'requires' => 'ecommerce',
    'name'     => lang('email-order-receipt'),
    'title'    => lang('Order Receipt E-mail'),
    'tree'     => $mail_page(array($widget('email_order'))),
));

// Under a reduced price, the lowest price of the last 30 days as the shop
// works it out; the line hides itself while there is none.
$friend_reference = function ($key) use ($el, $span, $bind, $friend_price) {
    return $el('div', 'pg-hide-if-empty small fw-normal text-body-secondary', lang('Reference Price'), array(
        $span(lang('Lowest price of the last 30 days'), 'me-1', lang('Label'), $bind('__reference_label')),
        $span($friend_price($key), '', lang('Price'), $bind('__reference_price')),
    ));
};

// A Friend's card of the listing: its icon, its name (the link to its
// page), its price with the reference price under it and Add to cart, a
// Bootstrap button the listing wraps in the form that adds the product.
$friend_card = function ($key) use ($el, $link, $span, $col, $bind, $icon_tile, $friend_plans, $friend_price, $friend_reference) {
    $f = $friend_plans[$key];
    return $col(array(
        $el('article', 'card h-100 border-0 shadow-sm plb-lift', lang('Product Card'), array(
            $el('div', 'card-body d-flex flex-column p-4', lang('Card Body'), array(
                $icon_tile($f['icon'], 'align-self-start mb-3'),
                $el('h3', 'plb-display h5 mb-2 position-static', lang('Product Name'), array(
                    $link($f['title'], '#', 'stretched-link link-body-emphasis text-decoration-none', array(),
                        array('_bindings' => array('text' => '__short_description', 'href' => '__detail_url'))),
                )),
                $el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-3 mt-auto pt-3', lang('Buy Line'), array(
                    $el('div', 'col', lang('Price'), array(
                        $span($friend_price($key), 'plb-stat fw-semibold fs-5', lang('Price'), $bind('__price_formatted')),
                        $friend_reference($key),
                        pg_sw_stock_note(),
                    )),
                    array('type' => 'component', 'props' => array('componentType' => 'btn', 'btnElement' => 'button', 'btnType' => 'submit',
                        'variant' => 'primary', 'text' => lang('Add to cart'), 'cssClass' => 'position-relative z-2 text-nowrap', 'size' => 'sm',
                        '_bindings' => array('action' => 'catalog_add_to_cart')), 'children' => array()),
                )),
            )),
        )),
    ), '6');
};

$membership_widgets['friends_catalog'] = array(
    'page'     => 'friends',
    'requires' => 'ecommerce',
    'slug'     => lang('catalog'),
    'config'   => array(
        'regionType'               => 'catalog_listing',
        'product_group_id'         => '{{product_group:friends}}',
        'group_navigation'         => 'variant_sets',
        'items_per_page'           => 12,
        'order_by_field'           => 'sort_order',
        'order_by_direction'       => 'ASC',
        'detail_page_id'           => '{{tab:product}}',
        'add_to_cart_stay_on_page' => false,
        'add_to_cart_next_page_id' => '{{tab:cart}}',
        'empty_message'            => lang('No Friend memberships on sale right now. Ask at any branch how to support the library.'),
    ),
    'tree'     => $widget_root(array(
        $row(array($loop(array($friend_card('friend')))), '4', 'center'),
    )),
);

// The way to the Friends from the about page: a band drawn by a listing of
// the Friends group's first product (its price), so it needs the shop and
// leaves with the Friends pages.
$membership_widgets['friends_band'] = array(
    'page'     => 'about',
    'requires' => 'ecommerce',
    'slug'     => lang('friends-band'),
    'config'   => array(
        'regionType'         => 'catalog_listing',
        'product_group_id'   => '{{product_group:friends}}',
        'group_navigation'   => 'none',
        'items_per_page'     => 1,
        'max_results'        => 1,
        'order_by_field'     => 'sort_order',
        'order_by_direction' => 'ASC',
        'detail_page_id'     => '{{tab:product}}',
        'empty_message'      => '',
    ),
    'tree'     => $widget_root(array(
        $el('section', 'py-5 border-top', lang('Friends of the Library'), array(
            $container(array(
                $el('div', 'p-4 p-lg-5 rounded-3 bg-primary-subtle d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3', lang('Text'), array(
                    $el('div', '', lang('Text'), array(
                        $heading('h2', lang('Become a Friend of the Library'), 'plb-display h4 mb-1'),
                        $para(lang('A small gift each year buys new books for children and keeps the reading clubs free.'), 'mb-0'),
                        $loop(array(
                            $el('div', 'small fw-semibold mt-2', lang('Price'), array(
                                $span(lang('Starting at') . ' ', '', lang('Text')),
                                $span($friend_price('friend'), 'plb-stat', lang('Price'), $bind('__price_formatted')),
                                $friend_reference('friend'),
                                pg_sw_stock_note(),
                            )),
                        )),
                    )),
                    $link(lang('Support the Library'), '{{page:friends}}', 'btn btn-primary px-4 text-nowrap'),
                )),
            )),
        ), array('_fx' => $fade_in)),
    )),
);

// The shop's pages draw the editor's own layouts for their kinds.
$membership_widgets['product_detail'] = array(
    'page'     => 'product',
    'requires' => 'ecommerce',
    'slug'     => lang('product-detail'),
    'config'   => array(
        'regionType'              => 'catalog_item_view',
        'product_group_id'        => 0,
        'next_page_id'            => '{{tab:cart}}',
        'catalog_listing_page_id' => '{{tab:friends}}',
        'not_found_message'       => lang('Product not found.'),
    ),
    'tree'     => 'starter',
);
$membership_widgets['cart'] = array(
    'page'     => 'cart',
    'requires' => 'ecommerce',
    'slug'     => lang('cart'),
    'config'   => array(
        'regionType'                    => 'shopping_cart',
        'next_page_id_with_shipping'    => '{{tab:checkout}}',
        'next_page_id_without_shipping' => '{{tab:checkout}}',
        'detail_page_id'                => '{{tab:product}}',
    ),
    'tree'     => 'starter',
);
$membership_widgets['checkout'] = array(
    'page'     => 'checkout',
    'requires' => 'ecommerce',
    'slug'     => lang('checkout'),
    'config'   => array(
        'regionType'                  => 'express_order',
        'next_page_id'                => '{{tab:order}}',
        'order_receipt_email_page_id' => '{{tab:email_order}}',
        'order_receipt_email_subject' => lang('Order Receipt #'),
        'cart_section_label'          => lang('Your cart'),
        'purchase_button_label'       => lang('Complete Order'),
        'update_button_label'         => lang('Update'),
    ),
    'tree'     => 'starter',
);
$membership_widgets['order_view'] = array(
    'page'     => 'order',
    'requires' => 'ecommerce',
    'slug'     => lang('order'),
    'config'   => array('regionType' => 'order_view', 'date_format' => ''),
    'tree'     => 'starter',
    'starter_add' => array(array('after' => '__item_short_description', 'nodes' => array(pg_sw_order_event_lines()))),
);

// The receipt: the order's number and date, the Friend memberships, the
// total and a thank-you.
$membership_widgets['email_order'] = array(
    'page'     => 'email_order',
    'requires' => 'ecommerce',
    'slug'     => lang('order'),
    'config'   => array('regionType' => 'order_view', 'date_format' => ''),
    'tree'     => $widget_root(array(
        $mail_heading(lang('Thank you for becoming a Friend')),
        $el('p', 'mb-3', lang('Order Details'), array(
            $span(lang('Order Number') . ': ', 'text-body-secondary', lang('Label')),
            $span('PG-12345', 'fw-semibold', lang('Order Number'), $bind('__order_no')),
            $span(' · ', 'text-body-secondary', lang('Text')),
            $span(lang('Date'), '', lang('Date'), $bind('__order_date')),
        ), $mail_style('margin:0 0 16px')),
        $el('table', 'table align-middle mb-3', lang('Order Items'), array(
            $el('tbody', '', lang('Rows'), array(
                $loop(array(
                    $el('tr', '', lang('Row'), array(
                        $el('td', 'ps-0', lang('Product'), array(
                            $span($friend_plans['friend']['title'], 'fw-semibold', lang('Product Name'), $bind('__item_short_description')),
                            $span(' × ', 'text-body-secondary', lang('Text')),
                            $span('1', '', lang('Quantity'), $bind('__item_qty')),
                            pg_sw_order_event_lines(true),
                        ), $mail_style('padding:8px 0;border-bottom:1px solid #e5e7eb')),
                        $el('td', 'pe-0 text-end', lang('Total'), array(
                            $span('$25.00', '', lang('Amount'), $bind('__item_total')),
                        ), $mail_style('padding:8px 0;border-bottom:1px solid #e5e7eb;text-align:right')),
                    )),
                )),
            )),
        ), $mail_style('width:100%;border-collapse:collapse;margin:0 0 16px')),
        $mail_line(lang('Total'), array($span('$25.00', '', lang('Amount'), $bind('__order_total')))),
        $mail_box(array(
            $mail_para(lang('Your year as a Friend starts once the payment is confirmed. We write before each book sale and Friends\' evening.'), 'mb-0', 'margin:0'),
        ), lang('Next Step')),
        $mail_button(lang('View your order'), '{{page:order}}?order_id=^^__order_id^^'),
    )),
);

return array('pages' => $membership_pages, 'widgets' => $membership_widgets, 'catalog' => $catalog);
