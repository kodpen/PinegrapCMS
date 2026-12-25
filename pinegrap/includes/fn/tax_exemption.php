<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether a contact buys without tax: one question, asked for the place the
 * tax is taken in and the day of the sale.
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
 * Whether the shop offers sales without tax to exempt buyers: the Commerce
 * settings Tax and Allow tax-exempt, the pair that draws the checkout's box.
 *
 * @return bool
 */
function pg_tax_exempt_offered()
{
    return pg_tax_exempt_box(
        1,
        defined('ECOMMERCE_TAX') && ECOMMERCE_TAX,
        defined('ECOMMERCE_TAX_EXEMPT') && ECOMMERCE_TAX_EXEMPT
    ) === 1;
}

/**
 * Whether a certificate holds in this country and state on this day. One
 * without a country holds everywhere, one with a country and no state in the
 * whole country. The last day itself still counts; no last day (NULL) is no
 * end. Pure.
 *
 * @param array  $row     country, state and valid_until of contact_tax_exemptions
 * @param string $country ISO code of the place the tax is taken in
 * @param string $state   its state code, '' where it has none or none is known
 * @param string $day     Y-m-d in the site's time zone; anything else holds nothing
 * @return bool
 */
function pg_tax_exemption_holds(array $row, $country, $state, $day)
{
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) $day) !== 1) {
        return false;
    }

    // Both are Y-m-d, so the text compares as the day does.
    if (($row['valid_until'] !== null) && ((string) $row['valid_until'] < (string) $day)) {
        return false;
    }

    $its_country = trim((string) $row['country']);
    $its_state = trim((string) $row['state']);

    if ($its_country === '') {
        return true;
    }

    if (strcasecmp($its_country, trim((string) $country)) !== 0) {
        return false;
    }

    return ($its_state === '') || (strcasecmp($its_state, trim((string) $state)) === 0);
}

/**
 * Whether this contact is exempt from the tax of this country and state on
 * this day. What the box or the switch says goes first; where nobody was
 * asked, a certificate on the contact that holds there and then answers
 * (contact_tax_exemptions). The table is read here alone; without it, or
 * without a row, nobody is exempt by themselves. Never while the shop does
 * not offer it.
 *
 * @param int       $contact_id the buyer's contact, 0 for none
 * @param string    $country    ISO code of the place the tax is taken in
 * @param string    $state      its state code, '' for none
 * @param string    $day        Y-m-d in the site's time zone
 * @param bool|null $switched   the box or the switch, null where nobody was asked
 * @param bool|null $offered    null asks pg_tax_exempt_offered()
 * @return bool
 */
function pg_contact_tax_exempt($contact_id, $country, $state, $day, $switched = null, $offered = null)
{
    if (!(($offered === null) ? pg_tax_exempt_offered() : $offered)) {
        return false;
    }

    if ($switched !== null) {
        return (bool) $switched;
    }

    if (((int) $contact_id <= 0) || !pg_schema_has('contact_tax_exemptions', 'valid_until')) {
        return false;
    }

    $rows = db_items("SELECT country, state, valid_until FROM contact_tax_exemptions WHERE contact_id = '" . (int) $contact_id . "'");

    foreach (is_array($rows) ? $rows : array() as $row) {
        if (pg_tax_exemption_holds($row, $country, $state, $day)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether the site has the certificates' table: its update may not have run.
 *
 * @return bool
 */
function pg_tax_exemptions_ready()
{
    return (bool) pg_schema_has('contact_tax_exemptions', 'valid_until');
}

/**
 * Whether a certificate's last day has not passed yet, wherever it holds: the
 * Valid and Ended of the contact card, and valid of the API. Pure.
 *
 * @param array  $row valid_until
 * @param string $day Y-m-d in the site's time zone
 * @return bool
 */
function pg_tax_exemption_valid(array $row, $day)
{
    return pg_tax_exemption_holds(array('country' => '', 'state' => '', 'valid_until' => $row['valid_until']), '', '', $day);
}

/**
 * The certificates of these contacts, in the order they were added. The rows
 * as they are kept, for the screens and the API that list them; whether a
 * contact is exempt is pg_contact_tax_exempt()'s to answer.
 *
 * @param array $contact_ids
 * @return array contact id => rows; a contact without one is left out
 */
function pg_tax_exemptions_of_contacts(array $contact_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $contact_ids), function ($id) {
        return $id > 0;
    })));
    $found = array();

    if (!$ids || !pg_tax_exemptions_ready()) {
        return $found;
    }

    $rows = db_items("SELECT id, contact_id, country, state, certificate_number, valid_until, note
        FROM contact_tax_exemptions WHERE contact_id IN (" . implode(', ', $ids) . ") ORDER BY contact_id, id");

    foreach (is_array($rows) ? $rows : array() as $row) {
        $found[(int) $row['contact_id']][] = $row;
    }

    return $found;
}

/**
 * The countries a certificate can name and the states of each, by the codes
 * an order carries, under their names in the reader's language.
 *
 * @param array|null $codes only these countries; null for every one
 * @return array country code => array('label' => string, 'states' => array(state code => name))
 */
function pg_tax_exemption_places($codes = null)
{
    $countries = array();
    $places = array();
    $only = '';

    if ($codes !== null) {
        $codes = array_filter(array_unique(array_map('strval', $codes)), 'strlen');

        if (!$codes) {
            return $places;
        }

        $only = " AND code IN ('" . implode("', '", array_map('e', $codes)) . "')";
    }

    $codes = array();

    foreach ((array) db_items("SELECT id, name, code FROM countries WHERE code <> ''" . $only . " ORDER BY id") as $row) {
        $row['label'] = pg_geo_country_label($row['name'], $row['code']);
        $countries[] = $row;
        $codes[(int) $row['id']] = (string) $row['code'];
    }

    foreach (pg_geo_sort_by_label(pg_geo_label_disambiguate($countries)) as $row) {
        $places[(string) $row['code']] = array('label' => (string) $row['label'], 'states' => array());
    }

    $of = (($only !== '') && $codes) ? ' AND country_id IN (' . implode(', ', array_keys($codes)) . ')' : '';

    foreach ($codes ? (array) db_items("SELECT country_id, name, code FROM states WHERE code <> ''" . $of . " ORDER BY name, id") : array() as $row) {
        if (isset($codes[(int) $row['country_id']])) {
            $places[$codes[(int) $row['country_id']]]['states'][(string) $row['code']] = (string) $row['name'];
        }
    }

    return $places;
}

/**
 * A certificate as it was sent, checked: the row to keep, and what is wrong
 * by the field it stands in. Pure but for lang().
 *
 * @param array $sent   country, state, certificate_number, valid_until (Y-m-d,
 *                      '' or null for no end) and note
 * @param array $places pg_tax_exemption_places()
 * @return array array('row' => array, 'errors' => array(field => message))
 */
function pg_tax_exemption_checked(array $sent, array $places)
{
    $text = array();
    $errors = array();

    foreach (array('country', 'state', 'certificate_number', 'valid_until', 'note') as $field) {
        $value = $sent[$field] ?? '';
        $text[$field] = is_scalar($value) ? trim((string) $value) : '';

        if (!is_scalar($value)) {
            $errors[$field] = lang('This value cannot be read.');
        }
    }

    // The code is kept as the shop's own list spells it.
    $listed = function ($code, array $codes) {
        foreach ($codes as $one) {
            if (strcasecmp((string) $one, $code) === 0) {
                return (string) $one;
            }
        }

        return null;
    };

    $country = ($text['country'] === '') ? '' : $listed($text['country'], array_keys($places));

    if ($country === null) {
        $errors += array('country' => lang('The country is not one of the store\'s countries.'));
    } elseif (($country === '') && ($text['state'] !== '')) {
        $errors += array('state' => lang('Choose the country of the state first.'));
    } elseif ($text['state'] !== '') {
        $state = $listed($text['state'], array_keys($places[$country]['states']));

        if ($state === null) {
            $errors += array('state' => lang('The state is not one of the country\'s states.'));
        } else {
            $text['state'] = $state;
        }
    }

    if ($text['certificate_number'] === '') {
        $errors += array('certificate_number' => lang('Enter the number on the certificate.'));
    }

    foreach (array('certificate_number' => 100, 'note' => 255) as $field => $most) {
        if (mb_strlen($text[$field], 'UTF-8') > $most) {
            $errors += array($field => lang(array('string' => 'At most {var:1} characters.', 'vars' => array($most))));
        }
    }

    if (($text['valid_until'] !== '')
        && ((preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $text['valid_until'], $day) !== 1)
            || ((int) $day[1] < 1) || !checkdate((int) $day[2], (int) $day[3], (int) $day[1]))) {
        $errors += array('valid_until' => lang('This is not a date.'));
    }

    return array(
        'row' => array(
            'country' => (string) $country,
            'state' => $text['state'],
            'certificate_number' => $text['certificate_number'],
            'valid_until' => ($text['valid_until'] === '') ? null : $text['valid_until'],
            'note' => $text['note'],
        ),
        'errors' => $errors,
    );
}

/**
 * Certificates as one text for the audit trail, a line each. Pure.
 *
 * @param array $rows
 * @return string
 */
function pg_tax_exemptions_text(array $rows)
{
    $lines = array();

    foreach ($rows as $row) {
        $place = trim($row['country'] . (($row['state'] !== '') ? '-' . $row['state'] : ''));
        $lines[] = implode(' | ', array_filter(array(($place === '') ? '*' : $place, $row['certificate_number'], (string) $row['valid_until'], $row['note']), 'strlen'));
    }

    return implode("\n", $lines);
}

/**
 * Runs a write of one contact's certificates and puts what it changed on the
 * contact's line of the audit trail (field tax_exemptions).
 *
 * @param int      $contact_id
 * @param callable $write
 * @return mixed the write's own answer
 */
function pg_tax_exemptions_written($contact_id, callable $write)
{
    $contact_id = (int) $contact_id;
    $read = function () use ($contact_id) {
        return array('tax_exemptions' => pg_tax_exemptions_text(pg_tax_exemptions_of_contacts(array($contact_id))[$contact_id] ?? array()));
    };
    $before = $read();
    $answer = $write();
    $after = $read();

    if ($before !== $after) {
        pg_audit('update', 'contact', $contact_id, $before, $after, pg_audit_label_of('contacts', pg_audit_fetch('contacts', $contact_id)));
    }

    return $answer;
}

/**
 * Adds a checked certificate to a contact.
 *
 * @param int   $contact_id
 * @param array $row     pg_tax_exemption_checked()'s row
 * @param int   $user_id who adds it
 * @return bool
 */
function pg_tax_exemption_add($contact_id, array $row, $user_id)
{
    return pg_tax_exemptions_written($contact_id, function () use ($contact_id, $row, $user_id) {
        return _pg_tax_exemption_insert($contact_id, $row, $user_id);
    });
}

function _pg_tax_exemption_insert($contact_id, array $row, $user_id)
{
    return (bool) db_q("INSERT INTO contact_tax_exemptions (contact_id, country, state, certificate_number, valid_until, note, created_at, created_user_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)", array(
        (string) (int) $contact_id, $row['country'], $row['state'], $row['certificate_number'], $row['valid_until'], $row['note'], (string) time(), (string) (int) $user_id,
    ));
}

/**
 * Makes this day a certificate's last one. One that has ended already, or
 * ends that day, keeps its own.
 *
 * @param int    $contact_id
 * @param int    $id
 * @param string $day Y-m-d in the site's time zone
 * @return bool
 */
function pg_tax_exemption_end($contact_id, $id, $day)
{
    return pg_tax_exemptions_written($contact_id, function () use ($contact_id, $id, $day) {
        return (bool) db_q("UPDATE contact_tax_exemptions SET valid_until = ?
            WHERE (id = ?) AND (contact_id = ?) AND ((valid_until IS NULL) OR (valid_until > ?))",
            array((string) $day, (string) (int) $id, (string) (int) $contact_id, (string) $day));
    });
}

/**
 * Takes one certificate off a contact.
 *
 * @param int $contact_id
 * @param int $id
 * @return bool
 */
function pg_tax_exemption_remove($contact_id, $id)
{
    return pg_tax_exemptions_written($contact_id, function () use ($contact_id, $id) {
        return (bool) db_q("DELETE FROM contact_tax_exemptions WHERE (id = ?) AND (contact_id = ?)", array((string) (int) $id, (string) (int) $contact_id));
    });
}

/**
 * What a whole list changes: the kept rows it does not name go, the ones it
 * names that are not kept are added, and a row in both stays as it is, with
 * who added it and when. Pure.
 *
 * @param array $kept rows with their id
 * @param array $list checked rows
 * @return array array('remove' => ids, 'add' => rows)
 */
function pg_tax_exemptions_replace_plan(array $kept, array $list)
{
    $key = function ($row) {
        return json_encode(array($row['country'], $row['state'], $row['certificate_number'], $row['valid_until'], $row['note']), JSON_PARTIAL_OUTPUT_ON_ERROR);
    };
    $left = array();

    foreach ($kept as $row) {
        $left[$key($row)][] = (int) $row['id'];
    }

    $add = array();

    foreach ($list as $row) {
        if (!empty($left[$key($row)])) {
            array_shift($left[$key($row)]);
        } else {
            $add[] = $row;
        }
    }

    return array('remove' => $left ? array_merge(...array_values($left)) : array(), 'add' => $add);
}

/**
 * Gives a contact this list of certificates in place of the ones it has.
 *
 * @param int   $contact_id
 * @param array $list    checked rows
 * @param int   $user_id who sends it
 * @return bool
 */
function pg_tax_exemptions_replace($contact_id, array $list, $user_id)
{
    return pg_tax_exemptions_written($contact_id, function () use ($contact_id, $list, $user_id) {
        $plan = pg_tax_exemptions_replace_plan(pg_tax_exemptions_of_contacts(array($contact_id))[(int) $contact_id] ?? array(), $list);
        $done = true;

        foreach ($plan['add'] as $row) {
            $done = _pg_tax_exemption_insert($contact_id, $row, $user_id) && $done;
        }

        if ($plan['remove']) {
            $done = db_q("DELETE FROM contact_tax_exemptions WHERE (contact_id = ?) AND id IN (" . implode(', ', $plan['remove']) . ")", array((string) (int) $contact_id)) && $done;
        }

        return $done;
    });
}

/**
 * The certificates of deleted contacts go with them. An order keeps what it
 * stored of the exemption on itself. Every place that deletes contacts
 * without merging them calls it.
 *
 * @param array $contact_ids
 * @return void
 */
function pg_tax_exemptions_contact_deleted(array $contact_ids)
{
    $ids = array_filter(array_map('intval', $contact_ids), function ($id) {
        return $id > 0;
    });

    if ($ids && pg_tax_exemptions_ready()) {
        db_q("DELETE FROM contact_tax_exemptions WHERE contact_id IN (" . implode(', ', $ids) . ")") or output_error(lang('Query failed.'));
    }
}
