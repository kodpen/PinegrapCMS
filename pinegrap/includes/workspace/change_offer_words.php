<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a proposed offer in the words of the Offers screen: its
 * conditions and results as the sentences that screen writes, and what a new
 * offer gets for the fields nobody named (_pg_offer_new_state()).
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
 * An offer's conditions or results as a person reads them. What POST /offers
 * does not take is written as it was sent.
 *
 * @param string     $name   conditions | actions
 * @param mixed      $value  a list of objects as POST /offers takes them
 * @param array|null $viewer who reads it: a contact group is named only to
 *                           whoever reaches it, to nobody when it is null
 * @return string
 */
function ws_change_offer_text($name, $value, $viewer = null)
{
    ws_ai_store_offer_library();

    $rows = array();

    foreach (array_filter((array) $value, 'is_array') as $sent) {
        $read = ($name === 'conditions') ? api_offer_condition_in($sent)[0] : api_offer_action_in($sent)[0];
        $rows[] = array($sent, $read);
    }

    if ($name === 'conditions') {
        $parts = array();

        foreach ($rows as $row) {
            $parts[] = ($row[1] === null) ? ws_change_object_text($row[0]) : ws_change_offer_condition($row[1], $viewer);
        }

        return $parts ? implode(' ' . lang('and') . ' ', $parts) : _pg_offer_conditions_text(array(), array());
    }

    $results = array();
    $none = array('product_id' => 0, 'group_id' => 0, 'quantity' => 1, 'shipping_method_ids' => array());

    foreach ($rows as $row) {
        $result = ($row[1] === null) ? null : $row[1] + $none;
        $results[] = ($result === null)
            ? ws_change_object_text($row[0])
            : _pg_offer_action_text($result, _pg_offer_products(array($result['product_id'])), ($result['type'] === 'discount shipping') ? _pg_offer_shipping_methods() : array());
    }

    return implode(' · ', $results);
}

/**
 * One condition of an offer as the Offers screen says it.
 *
 * @param array      $condition api_offer_condition_in()
 * @param array|null $viewer    ws_change_offer_text()
 * @return string
 */
function ws_change_offer_condition($condition, $viewer = null)
{
    if ($condition['type'] === 'contact group') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
        $group = ($viewer === null) ? ws_ai_cn_groups_hidden() : ws_ai_cn_groups_show($viewer, array($condition['group_id']));

        return lang(array('string' => 'the customer is in {var:1}', 'vars' => $group));
    }

    $condition += array('amount' => 0, 'quantity' => 0, 'product_ids' => array(), 'group_ids' => array(), 'total_limit' => 0, 'customer_limit' => 0, 'days' => 0, 'mode' => 'no_orders');

    return _pg_offer_conditions_text(array($condition), _pg_offer_products($condition['product_ids']));
}

/**
 * A plan's steps, each as its key and value pairs name it. Pure but for
 * the plan's own words.
 *
 * @param mixed $value the steps
 * @return string
 */
function ws_change_steps_text($value)
{
    return implode(' · ', array_map('ws_ai_pk_step_text', array_filter((array) $value, 'is_array')));
}

/**
 * What a new offer gets for the fields the proposal leaves out, as rows of
 * its card: no condition, on sale, from the day it is applied and with no end.
 *
 * @param array $values field => value, those the proposal names
 * @return array[] name, label, from, to, html
 */
function ws_change_offer_default_rows($values)
{
    ws_ai_store_offer_library();

    $offer = _pg_offer_new_state()['offer'];
    $kind = ws_change_types()['offer'];
    $gets = array(
        'conditions' => ws_change_offer_text('conditions', array()),
        'status'     => ws_change_show('offer', 'status', $offer['enabled'] ? 'enabled' : 'disabled'),
        'start_date' => lang('The day it is applied'),
        'end_date'   => ($offer['end_date'] === PG_OFFER_OPEN_END_DATE) ? lang('No end date') : ws_change_show('offer', 'end_date', $offer['end_date']),
    );
    $rows = array();

    foreach ($gets as $name => $text) {
        if (!isset($values[$name]) || ($values[$name] === '')) {
            $rows[] = array('name' => $name, 'label' => (string) ws_change_field($kind, $name)[2], 'from' => '', 'to' => $text, 'html' => '');
        }
    }

    return $rows;
}
