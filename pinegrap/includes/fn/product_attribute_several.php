<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The mark "A product can have several of these" on a product attribute
 * (product_attributes.several): a quality of the product, such as the models
 * a part fits or what it is made of. A shopper never chooses by a marked
 * attribute, so no selector draws it, no variant is told from another by it
 * and no product group lists it among its attributes. Which attributes are
 * marked is asked here and nowhere else, as is why the mark cannot be given
 * or taken off. A site without the column has no marked attribute.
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
 * Whether this site's database has the mark.
 *
 * @return bool
 */
function pg_product_attribute_several_ready()
{
    return pg_schema_has('product_attributes', 'several');
}

/**
 * The marked attributes' ids as this request read them, null before it did.
 *
 * @return array|null by reference
 */
function &pg_product_attribute_several_state()
{
    static $ids = null;

    return $ids;
}

/**
 * The attributes a product can have several options of, read once a request.
 *
 * @param bool $again read them again: another request may have changed a mark
 * @return int[] none on a site without the column
 */
function pg_product_attribute_several_ids($again = false)
{
    $ids = &pg_product_attribute_several_state();

    if ($again) {
        $ids = null;
    }

    if ($ids === null) {
        if (!pg_product_attribute_several_ready()) {
            return array();
        }

        $ids = array_map('intval', (array) db_values("SELECT id FROM product_attributes WHERE several = '1' ORDER BY id"));
    }

    return $ids;
}

/**
 * A list keyed by attribute id without the marked attributes: what is left
 * is what a shopper chooses by and what tells variants apart.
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
 * The condition that keeps marked attributes out of a query, to follow
 * another one: " AND <column> NOT IN (…)", '' when none is marked.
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
 * Why these attributes cannot be what a shopper chooses by, '' when none of
 * them is marked. Asked by every way an attribute becomes one of a product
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

    return lang('Shoppers do not choose by an attribute marked "A product can have several of these", so a product group or a variant set cannot use it. Leave it out here and give it to the products themselves:')
        . ' ' . pg_product_attribute_several_names($names);
}

/**
 * Whether an attribute tells two members of a set apart: two that are the
 * same in everything else they have, and not in this. A member without the
 * attribute differs from one that has it, as the "No Thanks" choice picks
 * it. Pure but for the marked attributes, which are left out.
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
 * variant set, '' when they can: two of them differ in a marked attribute,
 * which the set's page would not show. Products that differ in nothing at
 * all are let through, as before; so are products that have other options,
 * which the set's own check holds against each other.
 *
 * @param array    $members product id => the options a shopper chooses by
 * @param callable $read    db_items, or api_rows inside the API
 * @return string plain text
 */
function pg_product_attribute_several_switch_refusal($members, $read = 'db_items')
{
    $marked = pg_product_attribute_several_ids();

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
 * those it does not: they only lose its selector once it is marked. Every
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

    return $names
        ? lang('The mark "A product can have several of these" cannot be taken off: these products have more than one option of this attribute. Leave each of them one option first:')
            . ' ' . pg_product_attribute_several_names($names)
        : '';
}

/**
 * One change of a mark, or of the attributes a product group lists, at a
 * time on a site: each is checked against the other, and two people saving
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
 * Gives an attribute the mark or takes it off, checked again under the lock.
 * A marked attribute leaves the product groups that listed it: the group
 * screen writes every attribute of a group's products there, a plain
 * category's too, and none of them is a choice any more.
 *
 * @param int  $attribute_id
 * @param bool $on
 * @return string why it was not written (plain text), or ''
 */
function pg_product_attribute_several_save($attribute_id, $on)
{
    $attribute_id = (int) $attribute_id;

    if (!pg_product_attribute_several_ready()) {
        return $on ? lang('The database has not been upgraded yet. Run the software update first.') : '';
    }

    if (in_array($attribute_id, pg_product_attribute_several_ids(true), true) === (bool) $on) {
        return '';
    }

    if (!pg_product_attribute_several_lock()) {
        return lang('Another change to the attributes of the shop is being saved. Please try again in a moment.');
    }

    $refusal = pg_product_attribute_several_refusal($attribute_id, $on);

    if ($refusal === '') {
        if (!db_q("UPDATE product_attributes SET several = ? WHERE id = ?", array($on ? 1 : 0, $attribute_id))) {
            $refusal = lang('The record could not be saved.');
        } elseif ($on) {
            db("DELETE FROM product_groups_attributes_xref WHERE attribute_id = '" . $attribute_id . "'");
        }
    }

    pg_product_attribute_several_ids(true);
    pg_product_attribute_several_unlock();

    return $refusal;
}
