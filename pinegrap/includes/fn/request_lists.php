<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A posted form taken into its liveform with the fields that carry a list the
 * form does not draw left out and told. Loaded by the screens that keep what
 * was typed when they refuse such a request.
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
 * liveform::add_fields_to_session() for a form that may be sent a list where
 * it draws one value (name[]=x).
 *
 * Such a field is taken out of the request, so nothing reads or stores it as
 * "Array", and the form gets the error "Sorry, the value you entered for
 * {names} is not valid.". The other fields reach the session as they were
 * sent: the screen's own check_form_errors() refuses the save and the form
 * comes back with them. pg_request_refuse_lists() is for a screen that may
 * lose what was typed.
 *
 * @param  object $liveform
 * @param  array  $lists the lists the form draws, as for
 *                       pg_request_unexpected_lists()
 * @return array the names taken out
 */
function pg_request_take_fields($liveform, $lists = array())
{
    $names = pg_request_unexpected_lists($_POST, $lists);

    foreach ($names as $name) {
        unset($_POST[$name], $_REQUEST[$name]);
    }

    $liveform->add_fields_to_session();

    if ($names) {
        $liveform->add_error(lang(array('string' => 'Sorry, the value you entered for {var:1} is not valid.', 'vars' => h(implode(', ', $names)))));
    }

    return $names;
}
