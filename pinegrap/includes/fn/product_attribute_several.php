<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The attributes that are no shopper's choice: a quality of the product, such
 * as the models a part fits or what it is made of, and a way to look at it
 * (product_attributes.role, product_attribute_kinds.php). No selector draws
 * one, no variant is told from another by it and no product group lists it
 * among its attributes; which they are is asked here and nowhere else. The
 * mark "A product can have several of these" (product_attributes.several) is
 * a quality's, and another question: how many of its options a product may
 * hold (pg_product_attribute_hold_ids()). Why the mark cannot be given or
 * taken off is here too. A site without the columns has only choices.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_kinds.php');

/**
 * Whether this site's database has the mark.
 *
 * @return bool
 */
function pg_product_attribute_several_ready()
{
    return pg_schema_has('product_attributes', 'several');
}

/**
 * The attributes that are no shopper's choice, read once a request: every
 * quality, marked or not, and every way to look at a product.
 *
 * @param bool $again read them again: another request may have changed one
 * @return int[] none on a site without the columns
 */
function pg_product_attribute_several_ids($again = false)
{
    return array_keys(array_filter(pg_product_attribute_settings($again), function ($setting) {
        return $setting['role'] !== PG_ATTRIBUTE_ROLE_CHOICE;
    }));
}

/**
 * The attributes with the mark: Edit Product draws them as ticks.
 *
 * @return int[]
 */
function pg_product_attribute_marked_ids()
{
    return array_keys(array_filter(pg_product_attribute_settings(), function ($setting) {
        return $setting['several'];
    }));
}

/**
 * The attributes a product may hold several options of: the marked ones, and
 * the views, which have an option for each picture. Every other attribute
 * has one option a product, whether shoppers choose by it or not.
 *
 * @param bool $again
 * @return int[]
 */
function pg_product_attribute_hold_ids($again = false)
{
    return array_keys(array_filter(pg_product_attribute_settings($again), 'pg_product_attribute_holds_several'));
}

/**
 * A list keyed by attribute id without those that are no shopper's choice:
 * what is left is what a shopper chooses by and what tells variants apart.
 *
 * @param array $by_attribute attribute id => anything
 * @return array
 */
function pg_product_attribute_without_several($by_attribute)
{
    $ids = pg_product_attribute_several_ids();

    return $ids ? array_diff_key((array) $by_attribute, array_flip($ids)) : (array) $by_attribute;
}

/**
 * The condition that keeps the attributes no shopper chooses by out of a
 * query, to follow another one: " AND <column> NOT IN (…)", '' without any.
 *
 * @param string $column the attribute id's column, written by the caller
 * @return string
 */
function pg_product_attribute_several_sql($column)
{
    $ids = pg_product_attribute_several_ids();

    return $ids ? ' AND ' . $column . ' NOT IN (' . implode(',', $ids) . ')' : '';
}

/**
 * Names for the end of a refusal: at most five, then how many more. Pure.
 *
 * @param string[] $names
 * @return string
 */
function pg_product_attribute_several_names($names)
{
    $text = implode(', ', array_slice($names, 0, 5));

    return $text . ((count($names) > 5) ? ' ' . lang(array('string' => 'and {var:1} more.', 'vars' => array(count($names) - 5))) : '.');
}

/**
 * Why these attributes cannot be what a shopper chooses by, '' when each is a
 * shopper's choice. Asked by every way an attribute becomes one of a product
 * group's: the group screen and the writer of a variant set.
 *
 * @param array    $attribute_ids
 * @param callable $read db_items, or api_rows inside the API
 * @return string plain text
 */
function pg_product_attribute_several_axis_refusal($attribute_ids, $read = 'db_items')
{
    $ids = array_values(array_unique(array_intersect(array_map('intval', (array) $attribute_ids), pg_product_attribute_several_ids())));

    if (!$ids) {
        return '';
    }

    $names = array();

    foreach (call_user_func($read, "SELECT name, label FROM product_attributes WHERE id IN (" . implode(',', $ids) . ") ORDER BY name") as $row) {
        $names[] = rtrim(pg_product_attribute_title($row['label'], $row['name']), ': ');
    }

    return (array_diff($ids, pg_product_attribute_marked_ids())
        ? lang('Shoppers do not choose by an attribute that is a quality of the product or a way to look at it, so a product group or a variant set cannot use it. Leave it out here and give it to the products themselves:')
        : lang('Shoppers do not choose by an attribute marked "A product can have several of these", so a product group or a variant set cannot use it. Leave it out here and give it to the products themselves:'))
        . ' ' . pg_product_attribute_several_names($names);
}

/**
 * Whether an attribute tells two members of a set apart: two that are the
 * same in everything else they have, and not in this. A member without the
 * attribute differs from one that has it, as the "No Thanks" choice picks
 * it. Pure but for the attributes no shopper chooses by, which are left out.
 *
 * @param int   $attribute_id
 * @param array $members product id => (attribute id => its option ids)
 * @return bool
 */
function pg_product_attribute_several_tells_apart($attribute_id, $members)
{
    $seen = array();

    foreach ($members as $options) {
        $options = pg_product_attribute_without_several($options);

        foreach ($options as $id => $option_ids) {
            $option_ids = array_values(array_unique(array_map('intval', (array) $option_ids)));
            sort($option_ids);
            $options[$id] = $option_ids;
        }

        ksort($options);
        $own = json_encode(isset($options[$attribute_id]) ? $options[$attribute_id] : array());
        unset($options[$attribute_id]);
        $rest = json_encode($options);

        if (isset($seen[$rest]) && ($seen[$rest] !== $own)) {
            return true;
        }

        $seen[$rest] = $own;
    }

    return false;
}

/**
 * Why products that have nothing a shopper chooses by cannot become a
 * variant set, '' when they can: two of them differ in a quality, by which
 * the set's page lets nobody choose. Products that differ in nothing at
 * all are let through, as before; so are products that have other options,
 * which the set's own check holds against each other.
 *
 * @param array    $members product id => the options a shopper chooses by
 * @param callable $read    db_items, or api_rows inside the API
 * @return string plain text
 */
function pg_product_attribute_several_switch_refusal($members, $read = 'db_items')
{
    $marked = pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_QUALITY);

    if (!$marked || (count($members) < 2) || array_filter($members)) {
        return '';
    }

    $qualities = array_fill_keys(array_map('intval', array_keys($members)), array());

    foreach (call_user_func($read, "SELECT product_id, attribute_id, option_id FROM products_attributes_xref
        WHERE product_id IN (" . implode(',', array_keys($qualities)) . ") AND attribute_id IN (" . implode(',', $marked) . ")
        ORDER BY attribute_id, option_id") as $row) {
        $qualities[(int) $row['product_id']][(int) $row['attribute_id']][] = (int) $row['option_id'];
    }

    if (count(array_unique(array_map('json_encode', $qualities))) < 2) {
        return '';
    }

    return pg_product_attribute_several_axis_refusal(array_keys(array_replace(...array_values($qualities))), $read);
}

/**
 * The variant sets with this attribute whose members it tells apart, or
 * those it does not: they only lose its selector once it is no choice. Every
 * member counts, switched off or binned too, as the set's own checks count
 * them.
 *
 * @param int      $attribute_id
 * @param callable $read  db_items, or api_rows inside the API
 * @param bool     $apart false: the sets it does not tell apart
 * @return string[] their names
 */
function pg_product_attribute_several_sets($attribute_id, $read = 'db_items', $apart = true)
{
    $attribute_id = (int) $attribute_id;
    $sets = array();

    foreach (call_user_func($read,
        "SELECT DISTINCT product_groups.id, product_groups.name
        FROM product_groups
        INNER JOIN products_groups_xref ON products_groups_xref.product_group = product_groups.id
        INNER JOIN products_attributes_xref ON products_attributes_xref.product_id = products_groups_xref.product
        WHERE (product_groups.display_type = 'select') AND (products_attributes_xref.attribute_id = '" . $attribute_id . "')
        ORDER BY product_groups.name, product_groups.id") as $row) {
        $sets[(int) $row['id']] = array('name' => (string) $row['name'], 'members' => array());
    }

    if (!$sets) {
        return array();
    }

    foreach (call_user_func($read,
        "SELECT products_groups_xref.product_group, products.id AS product_id, products_attributes_xref.attribute_id, products_attributes_xref.option_id
        FROM products_groups_xref
        INNER JOIN products ON products.id = products_groups_xref.product
        LEFT JOIN products_attributes_xref ON products_attributes_xref.product_id = products.id
        WHERE products_groups_xref.product_group IN (" . implode(',', array_keys($sets)) . ")") as $row) {
        $members = &$sets[(int) $row['product_group']]['members'];
        $product_id = (int) $row['product_id'];

        if (!isset($members[$product_id])) {
            $members[$product_id] = array();
        }

        if ((int) $row['attribute_id'] > 0) {
            $members[$product_id][(int) $row['attribute_id']][] = (int) $row['option_id'];
        }

        unset($members);
    }

    $names = array();

    foreach ($sets as $set) {
        if (pg_product_attribute_several_tells_apart($attribute_id, $set['members']) === $apart) {
            $names[] = $set['name'];
        }
    }

    return $names;
}

/**
 * Why an attribute's mark cannot change to $on, '' when it can. Given, it
 * would take away the choice that tells variants apart; taken off, a product
 * would hold two options where one is asked. Reads; writes nothing.
 *
 * @param int      $attribute_id
 * @param bool     $on
 * @param callable $read db_items, or api_rows inside the API
 * @return string plain text
 */
function pg_product_attribute_several_refusal($attribute_id, $on, $read = 'db_items')
{
    if ($on) {
        $names = pg_product_attribute_several_sets($attribute_id, $read);

        return $names
            ? lang('The mark "A product can have several of these" cannot be given: shoppers choose between the products of these variant sets by this attribute. Give those products another attribute to be chosen by first:')
                . ' ' . pg_product_attribute_several_names($names)
            : '';
    }

    $names = pg_product_attribute_several_products($attribute_id, $read);

    return $names
        ? lang('The mark "A product can have several of these" cannot be taken off: these products have more than one option of this attribute. Leave each of them one option first:')
            . ' ' . pg_product_attribute_several_names($names)
        : '';
}

/**
 * The products with more than one option of an attribute.
 *
 * @param int      $attribute_id
 * @param callable $read db_items, or api_rows inside the API
 * @return string[] their names
 */
function pg_product_attribute_several_products($attribute_id, $read = 'db_items')
{
    $names = array();

    foreach (call_user_func($read,
        "SELECT products.id, products.name
        FROM products_attributes_xref
        INNER JOIN products ON products.id = products_attributes_xref.product_id
        WHERE products_attributes_xref.attribute_id = '" . (int) $attribute_id . "'
        GROUP BY products.id, products.name
        HAVING COUNT(DISTINCT products_attributes_xref.option_id) > 1
        ORDER BY products.name, products.id") as $row) {
        $names[] = (string) $row['name'];
    }

    return $names;
}

/**
 * One change of an attribute's settings, or of the attributes a product group
 * lists, at a time on a site: each is checked against the other, and two people saving
 * at once would both pass. GET_LOCK names belong to the whole database
 * server, hence the database.
 *
 * @return bool false when another is still being saved after the wait
 */
function pg_product_attribute_several_lock()
{
    return (int) db_value("SELECT GET_LOCK(CONCAT('pg_attribute_several_', MD5(DATABASE())), 10)") === 1;
}

/**
 * Lets the next change in. A request that ends early lets go of the lock
 * with its database connection.
 */
function pg_product_attribute_several_unlock()
{
    db_value("SELECT RELEASE_LOCK(CONCAT('pg_attribute_several_', MD5(DATABASE())))");
}

/**
 * Gives an attribute the mark, which makes a choice a quality, or takes it
 * off, which makes the quality a choice again; checked again under the lock.
 *
 * @param int  $attribute_id
 * @param bool $on
 * @return string why it was not written (plain text), or ''
 */
function pg_product_attribute_several_save($attribute_id, $on)
{
    if (!$on && !pg_product_attribute_several_ready()) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_kinds_write.php');

    $problem = pg_product_attribute_settings_save($attribute_id, array('several' => (bool) $on));

    return ($problem === null) ? '' : $problem['text'];
}
