<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The my_account widget's "volunteering" section: the signed-in member's
 * volunteer programmes (includes/fn/volunteer_page_view.php) in the site's
 * look, Bootstrap 5.3.8; the lists and the elements it opens into
 * (pg_acct_part('volunteering')). Loaded by _pg_my_account_extras() when
 * the member has a volunteer profile.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_page_view.php');

/**
 * The classes of the site's look (the my account section). Pure.
 *
 * @return array
 */
function pg_volunteer_page_site_classes()
{
    return array(
        'box'    => 'card mb-4 pg-sw-volunteering',
        'body'   => 'card-body',
        'list'   => 'list-group mb-3',
        'item'   => 'list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2',
        'meta'   => 'small text-body-secondary',
        'pill'   => 'badge text-bg-',
        'tones'  => array('ok' => 'success', 'wait' => 'warning', 'info' => 'info', 'off' => 'secondary'),
        'quiet'  => 'btn btn-sm btn-outline-secondary',
        'fill'   => 'btn btn-sm btn-primary',
        'danger' => 'btn btn-sm btn-outline-danger',
        'check'  => 'form-check form-switch mb-0',
        'switch' => 'form-check-input',
        'label'  => 'form-check-label',
        'select' => 'form-select form-select-sm w-auto',
        'input'  => 'form-control form-control-sm',
        'field_label' => 'form-label small',
        'link'   => 'small ms-2',
        'expired' => 'small text-danger',
    );
}

/**
 * The member's volunteer profiles as the volunteer's page sees them.
 *
 * @param array $ids pg_volunteer_account_ids()
 * @return array pg_volunteer_self_view() each
 */
function pg_volunteer_account_views(array $ids)
{
    $now = date('Y-m-d H:i:s');
    $views = array();

    foreach ($ids as $id) {
        $view = pg_volunteer_self_view($id, $now);

        if ($view !== null) {
            $views[] = $view;
        }
    }

    return $views;
}

/**
 * What the member's programmes say, in the site's look, each button posting
 * to volunteer.php, which sends the member back to $back: read once, for
 * the section and for the lists of an opened one.
 *
 * @param array  $views pg_volunteer_account_views()
 * @param string $back  the page's own path
 * @return array pg_volunteer_programme_values() each
 */
function pg_volunteer_account_programmes(array $views, $back)
{
    $form = array(
        'action' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/volunteer.php',
        'hidden' => get_token_field() . '<input type="hidden" name="send_to" value="' . h($back) . '">',
    );
    $programmes = array();

    foreach ($views as $view) {
        $programmes[] = pg_volunteer_programme_values($view, $form, pg_volunteer_page_site_classes());
    }

    return $programmes;
}

/**
 * The my account "volunteering" section: a card a programme. Pure.
 *
 * @param array $programmes pg_volunteer_account_programmes()
 * @return string HTML, '' without a programme
 */
function pg_volunteer_account_html(array $programmes)
{
    $html = '';

    foreach ($programmes as $programme) {
        $html .= pg_volunteer_programme_html($programme, pg_volunteer_page_site_classes());
    }

    return $html;
}

/**
 * A sign-up's state as one word: signed, offered, asked (offered and
 * another volunteer asked to take it), waiting (the waitlist) or swap
 * (waiting for the coordinator to approve taking an offered place). Pure.
 *
 * @param array $signup state, offered_at, swap_from; asked
 * @return string
 */
function pg_volunteer_signup_state(array $signup)
{
    if ((string) $signup['state'] === 'waiting') {
        return ((int) $signup['swap_from'] > 0) ? 'swap' : 'waiting';
    }

    if ((int) $signup['offered_at'] > 0) {
        return !empty($signup['asked']) ? 'asked' : 'offered';
    }

    return 'signed';
}

/**
 * The rows of the account.volunteering list, as pg_sw_list_publish('account')
 * files them: array('account.volunteering' => array($account_id => rows)),
 * one row per coming shift the member signed up or waits for, in every
 * programme, soonest first. Plain words, escaped once by the pass. The
 * buttons stay the section's own.
 *
 * @param int   $account_id
 * @param array $views pg_volunteer_account_views()
 * @return array
 */
function pg_sw_list_account_volunteering_rows($account_id, array $views)
{
    $tones = array('ok' => 'success', 'wait' => 'warning', 'info' => 'info');
    $rows = array();

    foreach ($views as $view) {
        foreach ($view['mine'] as $signup) {
            $shift = $signup['shift'];
            $start = strtotime($shift['start']);
            $label = pg_volunteer_signup_label($signup);
            $rows[] = array(
                'start' => (string) $shift['start'],
                'row'   => array(
                    '__volunteering_programme'   => (string) $view['programme']['name'],
                    '__volunteering_when'        => pg_volunteer_shift_when($shift),
                    '__volunteering_date'        => get_absolute_time(array('timestamp' => $start, 'type' => 'date', 'format' => 'plain_text')),
                    '__volunteering_time'        => pg_volunteer_shift_clock($shift),
                    '__volunteering_place'       => (string) $shift['place'],
                    '__volunteering_role'        => pg_volunteer_role_name($view['programme'], $signup['role']),
                    '__volunteering_state'       => pg_volunteer_signup_state($signup),
                    '__volunteering_state_label' => (string) $label[0],
                    '__volunteering_tone'        => $tones[$label[1]],
                ),
            );
        }
    }

    // Stable: rows of the same start keep their programme's order.
    $order = array_keys($rows);
    array_multisort(array_column($rows, 'start'), SORT_ASC, SORT_STRING, $order, SORT_ASC, $rows);

    return array('account.volunteering' => array((int) $account_id => array_column($rows, 'row')));
}

/**
 * The rows of the opened section's lists, as pg_sw_list_publish('account')
 * files them: account.volunteer_programmes under the account; its shifts,
 * the shifts offered and the documents under the programme's volunteer.
 * Plain words, escaped once by the pass; the forms are markup
 * (pg_sw_raw_token_keys()). Pure.
 *
 * @param int   $account_id
 * @param array $programmes pg_volunteer_account_programmes()
 * @return array
 */
function pg_sw_list_account_volunteer_rows($account_id, array $programmes)
{
    $tones = pg_volunteer_page_site_classes()['tones'];
    $yes = function ($value) {
        return $value ? '1' : '';
    };
    $rows = array();
    $shifts = array();
    $offers = array();
    $documents = array();

    foreach ($programmes as $p) {
        $id = (int) $p['id'];
        $hours = $p['hours'] + array('number' => '', 'poster_url' => '', 'certificate_url' => '', 'form_html' => '');
        $rows[] = array(
            '__volunteer_id'                 => (string) $id,
            '__volunteer_programme'          => (string) $p['name'],
            '__volunteer_note'               => (string) $p['note'],
            '__volunteer_has_shifts'         => $yes($p['shifts']),
            '__volunteer_takes_shifts'       => $yes($p['takes_shifts']),
            '__volunteer_has_offers'         => $yes($p['offers']),
            '__volunteer_is_active'          => $yes($p['is_active']),
            '__volunteer_hours'              => (string) $hours['number'],
            '__volunteer_poster_url'         => (string) $hours['poster_url'],
            '__volunteer_certificate_url'    => (string) $hours['certificate_url'],
            '__volunteer_hours_form_html'    => (string) $hours['form_html'],
            '__volunteer_shows_documents'    => $yes($p['shows_documents']),
            '__volunteer_has_documents'      => $yes($p['documents']),
            '__volunteer_takes_documents'    => $yes($p['document_form_html'] !== ''),
            '__volunteer_document_form_html' => (string) $p['document_form_html'],
            '__volunteer_has_calls'          => $yes($p['calls_form_html'] !== ''),
            '__volunteer_calls_form_html'    => (string) $p['calls_form_html'],
            '__volunteer_has_moves'          => $yes($p['moves_html'] !== ''),
            '__volunteer_moves_html'         => (string) $p['moves_html'],
        );
        $shifts[$id] = array();
        $offers[$id] = array();
        $documents[$id] = array();

        foreach ($p['shifts'] as $shift) {
            $shifts[$id][] = array(
                '__volunteer_shift_when'         => (string) $shift['when'],
                '__volunteer_shift_role'         => (string) $shift['role'],
                '__volunteer_shift_state_label'  => (string) $shift['label'],
                '__volunteer_shift_tone'         => (string) $tones[$shift['tone']],
                '__volunteer_shift_note'         => (string) $shift['note'],
                '__volunteer_shift_has_actions'  => $yes($shift['actions_html'] !== ''),
                '__volunteer_shift_actions_html' => (string) $shift['actions_html'],
            );
        }

        foreach ($p['offers'] as $offer) {
            $offers[$id][] = array(
                '__volunteer_offer_when'         => (string) $offer['when'],
                '__volunteer_offer_note'         => (string) $offer['note'],
                '__volunteer_offer_actions_html' => (string) $offer['actions_html'],
            );
        }

        foreach ($p['documents'] as $document) {
            $documents[$id][] = array(
                '__volunteer_document_kind'       => (string) $document['kind'],
                '__volunteer_document_url'        => (string) $document['url'],
                '__volunteer_document_date'       => (string) $document['date'],
                '__volunteer_document_is_expired' => $yes($document['expired']),
            );
        }
    }

    return array(
        'account.volunteer_programmes' => array((int) $account_id => $rows),
        'account.volunteer_shifts'     => $shifts,
        'account.volunteer_offers'     => $offers,
        'account.volunteer_documents'  => $documents,
    );
}

/**
 * The elements the my account "volunteering" section opens into, in the
 * markup and words of pg_volunteer_programme_html() in the site's look:
 * pg_acct_part('volunteering'). The buttons and forms post with the form
 * token, so each group of them is one element of the server's own markup.
 * The editor's twin is _sdAccountVolunteeringPart().
 *
 * @return array tree nodes
 */
function pg_volunteer_account_part()
{
    $meta = 'small text-body-secondary';
    $item = 'list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2';
    $list = function ($source, $kids) {
        return array('type' => 'loop_area', 'props' => array('source' => $source), 'children' => $kids);
    };
    $yes = function ($token) {
        return pg_sw_part_when($token, 'not_empty');
    };
    $no = function ($token) {
        return pg_sw_part_when($token, 'empty');
    };
    $bound = function ($tag, $class, $name, $token, $when = array()) {
        return pg_sw_part_el($tag, $class, $name, array_merge_recursive(array('_bindings' => array('text' => $token)), $when));
    };
    $words = function ($tag, $class, $text, $when = array()) {
        return pg_sw_part_el($tag, $class, $text, array('text' => $text) + $when);
    };
    $link = function ($class, $text, $token, $blank, $when = array()) {
        return pg_sw_part_el('a', $class, $text, array_merge_recursive(array('text' => $text, 'href' => '#'),
            $blank ? array('target' => '_blank', '_attrs' => array(array('name' => 'rel', 'value' => 'noopener'))) : array(),
            array('_bindings' => array('href' => $token)), $when));
    };
    $badges = array();

    foreach (array('success', 'warning', 'info') as $tone) {
        // The badge's colour is a condition on the tone: a class takes no value.
        $badges[] = $bound('span', 'badge text-bg-' . $tone, lang('Status'), '__volunteer_shift_state_label', pg_sw_part_when('__volunteer_shift_tone', 'eq', $tone));
    }

    $shift = pg_sw_part_el('div', $item, lang('Shift'), array(), array(
        pg_sw_part_el('span', '', lang('Heading'), array(), array(
            $bound('span', 'fw-semibold', lang('Date, time and place'), '__volunteer_shift_when'),
            pg_sw_part_el('span', 'd-block ' . $meta, lang('Details'), array(),
                array_merge(array($bound('span', '', (lang(array('string' => 'Role (of a volunteer)', 'if_known' => true)) ?? lang('Role')), '__volunteer_shift_role'), pg_sw_part_el('span', '', lang('Separator'), array('text' => ' '))), $badges)),
            $bound('span', 'd-block ' . $meta, lang('Note'), '__volunteer_shift_note', $yes('__volunteer_shift_note')),
        )),
        $bound('div', 'd-flex flex-wrap gap-2', lang('Buttons'), '__volunteer_shift_actions_html', $yes('__volunteer_shift_has_actions')),
    ));
    $offer = pg_sw_part_el('div', $item, lang('Shift'), array(), array(
        pg_sw_part_el('span', '', lang('Heading'), array(), array(
            $bound('span', 'fw-semibold', lang('Date, time and place'), '__volunteer_offer_when'),
            $bound('span', 'd-block ' . $meta, lang('Note'), '__volunteer_offer_note', $yes('__volunteer_offer_note')),
        )),
        $bound('div', 'd-flex flex-wrap gap-2', lang('Buttons'), '__volunteer_offer_actions_html'),
    ));
    $document = pg_sw_part_el('div', $item, lang('Document'), array(), array(
        pg_sw_part_el('span', '', lang('Heading'), array(), array(
            $bound('span', '', lang('Document'), '__volunteer_document_kind'),
            $link('small ms-2', lang('Open it'), '__volunteer_document_url', true, $yes('__volunteer_document_url')),
        )),
        $bound('span', $meta, lang('Valid until'), '__volunteer_document_date', $no('__volunteer_document_is_expired')),
        $bound('span', 'small text-danger', lang('Expired'), '__volunteer_document_date', $yes('__volunteer_document_is_expired')),
    ));
    $card = pg_sw_part_el('section', 'card mb-4 pg-sw-volunteering', lang('Programme'), array(), array(pg_sw_part_el('div', 'card-body', lang('Card body'), array(), array(
        $bound('h2', 'h5 mb-3', lang('Programme'), '__volunteer_programme'),
        $bound('p', $meta, lang('Note'), '__volunteer_note', $yes('__volunteer_note')),
        $words('h3', 'h6 mb-2', lang('My next shifts')),
        pg_sw_part_el('div', 'list-group mb-3', lang('My next shifts'), $yes('__volunteer_has_shifts'), array($list('account.volunteer_shifts', array($shift)))),
        $words('p', $meta, lang('No shifts yet.'), $no('__volunteer_has_shifts')),
        pg_sw_part_el('div', '', lang('Shifts for you'), $yes('__volunteer_takes_shifts'), array(
            $words('h3', 'h6 mb-2', lang('Shifts for you')),
            pg_sw_part_el('div', 'list-group mb-3', lang('Shifts for you'), $yes('__volunteer_has_offers'), array($list('account.volunteer_offers', array($offer)))),
            $words('p', $meta, lang('No shifts for you right now.'), $no('__volunteer_has_offers')),
        )),
        pg_sw_part_el('div', '', (lang(array('string' => 'Hours (worked)', 'if_known' => true)) ?? lang('Hours')), $yes('__volunteer_is_active'), array(
            $words('h3', 'h6 mb-2', (lang(array('string' => 'Hours (worked)', 'if_known' => true)) ?? lang('Hours'))),
            pg_sw_part_el('p', $meta, lang('Scan the poster'), array(), array(
                $words('span', '', lang('At your shift, scan the QR poster of your place to check in and out.')),
                $link('', lang('Scan the poster'), '__volunteer_poster_url', false),
            )),
            pg_sw_part_el('p', $meta, lang('Approved hours'), array(), array(
                pg_sw_part_sentence('span', '', lang('Approved hours'), lang('Approved hours this year: {var:1}.'), '__volunteer_hours'),
                $link('', lang('Get my certificate'), '__volunteer_certificate_url', true),
            )),
            $bound('div', '', lang('Add hours outside a shift'), '__volunteer_hours_form_html'),
        )),
        pg_sw_part_el('div', '', lang('My documents'), $yes('__volunteer_shows_documents'), array(
            $words('h3', 'h6 mb-2', lang('My documents')),
            pg_sw_part_el('div', 'list-group mb-3', lang('My documents'), $yes('__volunteer_has_documents'), array($list('account.volunteer_documents', array($document)))),
            $words('p', $meta . ' mb-0', lang('No documents yet.'), $no('__volunteer_has_documents')),
            $bound('div', '', lang('Upload a new one'), '__volunteer_document_form_html', $yes('__volunteer_takes_documents')),
        )),
        pg_sw_part_el('div', '', lang('Shift calls'), $yes('__volunteer_has_calls'), array(
            $words('h3', 'h6 mt-5 mb-2', lang('Shift calls')),
            $bound('div', '', lang('Shift calls'), '__volunteer_calls_form_html'),
            $words('p', $meta . ' mt-2 mb-0', lang('The reminder the day before your shift comes either way.')),
        )),
        $bound('div', 'd-flex flex-wrap gap-2 mt-5', lang('Buttons'), '__volunteer_moves_html', $yes('__volunteer_has_moves')),
    ))));

    return array(pg_sw_part_el('div', '', lang('My volunteering'), array('_bindings' => array('eo_visible_if' => 'has_volunteering')),
        array($list('account.volunteer_programmes', array($card)))));
}
