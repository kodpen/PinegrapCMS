<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What ticked_consents.php and its entry on Submitted Forms draw: the rows of
 * the people who ticked a consent box and were never subscribed, the bulk
 * bar's buttons, the line of those left out and the words after a press.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * A sentence with a number, in its singular or plural form.
 *
 * @param int    $number
 * @param string $one  lang() text for one
 * @param string $many the plural's key, with {var:1}
 * @return string
 */
function pg_lone_box_count_text($number, $one, $many)
{
    return ((int) $number === 1) ? $one : lang(array('string' => $many, 'vars' => array(pg_format_number((int) $number, 0))));
}

/**
 * Why a person who ticked the box is not on the list, with its number.
 *
 * @param array $left reason => number (pg_lone_box_read())
 * @return string[]
 */
function pg_lone_box_reasons(array $left)
{
    $texts = array(
        'refused'  => array(lang('1 refused or unsubscribed'), '{var:1} refused or unsubscribed'),
        'answered' => array(lang('1 answered later in another way'), '{var:1} answered later in another way'),
        'blocked'  => array(lang('1 has an address no e-mail goes to'), '{var:1} have an address no e-mail goes to'),
        'moved'    => array(lang('1 whose contact is gone or has another address now'), '{var:1} whose contact is gone or has another address now'),
        'other'    => array(lang('1 whose form somebody else filled in'), '{var:1} whose form somebody else filled in'),
    );
    $lines = array();

    foreach ($texts as $why => $text) {
        if (!empty($left[$why])) {
            $lines[] = pg_lone_box_count_text($left[$why], $text[0], $text[1]);
        }
    }

    return $lines;
}

/**
 * The line of those left out, '' when there are none.
 *
 * @param array $left
 * @return string HTML
 */
function pg_lone_box_left_html(array $left)
{
    $lines = pg_lone_box_reasons($left);

    return $lines ? '<p class="pg-text-meta mt-4 mb-0">' . h(lang('Not on the list:') . ' ' . implode(' · ', $lines)) . '</p>' : '';
}

/**
 * The entry on Submitted Forms, '' while nobody is on the list.
 *
 * @param array $user
 * @return string HTML
 */
function pg_lone_box_entry_html(array $user)
{
    if (!pg_lone_box_waiting($user)) {
        return '';
    }

    return '<div class="alert theme-primary py-3 px-5 small mb-4"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>'
        . h(lang('Some people ticked an e-mail consent box on a form and were never subscribed.'))
        . ' <a class="alert-link" href="ticked_consents.php">' . h(lang('See who they are')) . '</a></div>';
}

/**
 * The two views of the screen, '' while nobody was set aside.
 *
 * @param bool $aside  the view on screen
 * @param int  $number how many are set aside
 * @return string HTML
 */
function pg_lone_box_views_html($aside, $number)
{
    if (!$aside && ($number === 0)) {
        return '';
    }

    $views = array(
        array('ticked_consents.php', lang('Never subscribed'), !$aside),
        array('ticked_consents.php?view=aside', lang('Set aside by staff'), $aside),
    );

    return pg_screen_toolbar(array('search' => array('<nav class="pg-seg" aria-label="' . h(lang('Filter')) . '">' . implode('', array_map(function ($view) {
        return '<a class="pg-seg-item' . ($view[2] ? ' is-active' : '') . '" href="' . h($view[0]) . '"' . ($view[2] ? ' aria-current="true"' : '') . '>' . h($view[1]) . '</a>';
    }, $views)) . '</nav>')));
}

/**
 * The columns of the list.
 *
 * @param bool $asks a form on it asks for a confirmation by e-mail
 * @return array
 */
function pg_lone_box_columns($asks)
{
    return array(
        'email' => array('heading' => lang('E-mail Address'), 'kind' => 'link', 'width' => '16rem'),
        'day'   => array('heading' => lang('Submitted'), 'width' => '9rem'),
    ) + ($asks ? array('then' => array('heading' => lang('What the button does'), 'width' => '14rem')) : array()) + array(
        'ticked'     => array('heading' => lang('What was ticked'), 'width' => '16rem'),
        'form'       => array('heading' => lang('Custom Form'), 'width' => '11rem'),
        'submission' => array('heading' => lang('Submission'), 'width' => '7rem'),
        'name'       => array('heading' => lang('Name'), 'width' => '12rem'),
    );
}

/**
 * A person's row. Its id is the submission that holds the newest tick.
 *
 * @param array $person a pg_lone_box_people() person
 * @param bool  $asks
 * @return array
 */
function pg_lone_box_row(array $person, $asks)
{
    $label = trim(html_entity_decode(strip_tags((string) $person['field']['label']), ENT_QUOTES, 'UTF-8'));
    $form_name = (string) $person['field']['form_name'];
    $cells = array(
        'email'      => pg_list_cell('<a class="pg-link-body-emphasis text-decoration-none" data-pg-open href="edit_contact.php?id=' . (int) $person['contact_id'] . '">' . h($person['email']) . '</a>'),
        'name'       => pg_list_cell(h($person['name'])),
        'ticked'     => pg_list_cell(h($label)),
        'form'       => pg_list_cell(h(($form_name !== '') ? $form_name : '[' . lang('No Name') . ']')),
        'submission' => pg_list_cell('<a class="pg-link-secondary" href="edit_submitted_form.php?id=' . (int) $person['form_id'] . '">#' . (int) $person['form_id'] . '</a>', 'align-middle', array('data-pg-sort-value' => (int) $person['form_id'])),
        'day'        => pg_list_cell(get_absolute_time(array('timestamp' => $person['at'], 'type' => 'date')), 'align-middle', array('data-pg-sort-value' => (int) $person['at'])),
    );

    if ($asks) {
        $cells['then'] = pg_list_cell(h(($person['group_id'] > 0) ? lang('Sends the confirmation e-mail') : lang('Subscribes')));
    }

    return array('id' => (int) $person['form_id'], 'cells' => $cells);
}

/**
 * The bulk bar's buttons. The first one's words follow what is chosen (the
 * script of ticked_consents.php). Those set aside can be put back.
 *
 * @param bool $aside
 * @return string HTML
 */
function pg_lone_box_buttons($aside)
{
    if ($aside) {
        return '<button type="submit" name="press" value="back" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Put back on the list')) . '</button>';
    }

    return '<button type="submit" name="press" value="subscribe" class="pg-button pg-button-fill pg-button-sm" data-lone-box-press>' . h(lang('Subscribe the chosen people')) . '</button>'
        . '<button type="submit" name="press" value="aside" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Not these')) . '</button>';
}

/**
 * The words the script writes on the first button, by what is chosen.
 *
 * @return array
 */
function pg_lone_box_button_texts()
{
    $many = function ($text, $second = '') {
        return lang(array('string' => $text, 'vars' => ($second === '') ? array('%a') : array('%a', $second)));
    };

    return array(
        'subscribe_one' => lang('Subscribe 1 person'),
        'subscribe'     => $many('Subscribe {var:1} people'),
        'ask_one'       => lang('Send 1 person the confirmation e-mail'),
        'ask'           => $many('Send {var:1} people the confirmation e-mail'),
        'both'          => $many('Subscribe: {var:1}, send the confirmation e-mail: {var:2}', '%b'),
    );
}

/**
 * What happened, in sentences.
 *
 * @param array $result pg_lone_box_press()
 * @return array notices, errors
 */
function pg_lone_box_result_texts(array $result)
{
    $texts = array('notices' => array(), 'errors' => array());
    $say = array(
        'subscribed' => array('notices', lang('1 person was subscribed.'), '{var:1} people were subscribed.'),
        'asked'      => array('notices', lang('The confirmation e-mail was sent to 1 person. They are subscribed when they press its link.'), 'The confirmation e-mail was sent to {var:1} people. They are subscribed when they press its link.'),
        'today'      => array('notices', lang('1 person already had the confirmation e-mail within the last day, so no second one was sent.'), '{var:1} people already had the confirmation e-mail within the last day, so no second one was sent.'),
        'aside'      => array('notices', lang('1 person was taken off the list without being subscribed.'), '{var:1} people were taken off the list without being subscribed.'),
        'back'       => array('notices', lang('1 person was put back on the list.'), '{var:1} people were put back on the list.'),
        'passed'     => array('notices', lang('1 person was left as they are: something changed since the list was opened.'), '{var:1} people were left as they are: something changed since the list was opened.'),
        'failed'     => array('errors', lang('1 person could not be saved and is still on the list.'), '{var:1} people could not be saved and are still on the list.'),
    );

    foreach ($say as $key => $text) {
        if (!empty($result[$key])) {
            $texts[$text[0]][] = pg_lone_box_count_text($result[$key], $text[1], $text[2]);
        }
    }

    return $texts;
}
