<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How long the audit trail and the consent log keep their lines, and the
 * daily pass of the general job (job.php) that removes older ones; and the
 * retention rules of the Privacy centre for contacts, form submissions,
 * carts and orders, which run at night through the erasure's own entries.
 *
 * The audit trail keeps its lines for the years set on the Security screen
 * (config.audit_log_retention_years, 2026.11.0, 11.0.47; 0 keeps every
 * line). The consent log keeps its history for three years, but never the
 * newest line of a person's channel and purpose: that line is the answer in
 * force and its proof, however old it is. A cookie answer without a person
 * proves nothing about anybody and goes with the rest.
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
 * The bounds: the audit trail's default and allowed years, the consent
 * log's fixed years, and how many lines one statement removes.
 *
 * @return array  audit_default, audit_min, audit_max, consent_years,
 *                record_years (the erasure and rule lines' keep), batch
 */
function pg_privacy_retention_limits()
{
    return array('audit_default' => 2, 'audit_min' => 1, 'audit_max' => 10, 'consent_years' => 3, 'record_years' => 3, 'batch' => 1000);
}

/**
 * The audit trail's years as typed on the Security screen: 0 (keep every
 * line) or a whole number within the bounds; null for anything else.
 *
 * @param mixed $input
 * @return int|null
 */
function pg_audit_retention_years_from_input($input)
{
    $text = is_scalar($input) ? trim((string) $input) : '';
    $limits = pg_privacy_retention_limits();

    if (($text === '') || !ctype_digit($text)) {
        return null;
    }

    $years = (int) $text;

    return (($years === 0) || (($years >= $limits['audit_min']) && ($years <= $limits['audit_max']))) ? $years : null;
}

/**
 * The audit trail's years as stored; the default before the step has run,
 * the nearest bound for a value outside them.
 *
 * @return int  0 keeps every line
 */
function pg_audit_retention_years()
{
    $limits = pg_privacy_retention_limits();

    if (!pg_schema_has('config', 'audit_log_retention_years')) {
        return $limits['audit_default'];
    }

    $years = (int) db_value("SELECT audit_log_retention_years FROM config");

    return ($years <= 0) ? 0 : max($limits['audit_min'], min($limits['audit_max'], $years));
}

/**
 * The moment before which lines go: the same day and time the given number
 * of years ago, in the site's time zone.
 *
 * @param int $years
 * @param int $now
 * @return int  0 when nothing goes
 */
function pg_privacy_retention_cutoff($years, $now)
{
    $years = (int) $years;

    if ($years <= 0) {
        return 0;
    }

    $cutoff = strtotime('-' . $years . ' years', (int) $now);

    return ($cutoff === false) ? 0 : (int) $cutoff;
}

/**
 * The moment before which an erasure's or a rule run's audit line may go:
 * those lines are the destruction records and stay at least three years,
 * whatever the Security screen keeps.
 *
 * @param int $now
 * @return int
 */
function pg_privacy_rule_record_cutoff($now)
{
    return pg_privacy_retention_cutoff(pg_privacy_retention_limits()['record_years'], $now);
}

/**
 * The DELETE of one batch of audit lines past the cutoff, the destruction
 * records (an erasure: action erase on a person; a rule run: privacy_rule)
 * and the marks of a shared address or number (action leave on a person) only
 * once they are past their own keep as well. What staff did about a ticked
 * consent box (ticked_consent) is half of a consent's proof: it stays, however
 * old, while its submission or the consent line read back from it stands. The
 * delete line of a contact whose number a contact has now stays too, emptied
 * (pg_audit_retention_empty_query()): it says since when the number is that
 * contact's (includes/fn/contact_number_since.php); so does the line of an
 * erasure that deleted such a contact (pg_audit_retention_erased()). Pure.
 *
 * @param int   $cutoff  from the Security screen's years
 * @param int   $keep    pg_privacy_rule_record_cutoff()
 * @param int   $batch
 * @param int[] $stay    ids of the erasures' lines that stay
 * @return string
 */
function pg_audit_retention_delete_query($cutoff, $keep, $batch, array $stay = array())
{
    return "DELETE FROM audit_log
        WHERE (created_at < '" . (int) $cutoff . "')
        AND NOT ((entity_type = 'ticked_consent') AND (
            EXISTS (SELECT 1 FROM forms WHERE forms.id = audit_log.entity_id)
            OR EXISTS (SELECT 1 FROM consent_log WHERE consent_log.source = CONCAT('form:', audit_log.entity_id))
        ))
        AND NOT " . pg_audit_retention_number_sql() . ($stay ? "
        AND (id NOT IN (" . implode(', ', array_map('intval', $stay)) . "))" : '') . "
        AND (
            (created_at < '" . (int) $keep . "')
            OR NOT ((entity_type = 'privacy_rule') OR ((entity_type = 'person') AND (action IN ('erase', 'leave'))))
        )
        LIMIT " . max(1, (int) $batch);
}

/**
 * The delete lines of contacts whose number a contact has now. Pure.
 *
 * @return string
 */
function pg_audit_retention_number_sql()
{
    return "((entity_type = 'contact') AND (action = 'delete') AND EXISTS (SELECT 1 FROM contacts WHERE contacts.id = audit_log.entity_id))";
}

/**
 * The UPDATE that empties one batch of those lines once they are past the
 * cutoff: the number, the action and the day stay, who it was and
 * the fields go. A line already emptied is not taken again. Pure.
 *
 * @param int $cutoff
 * @param int $batch
 * @return string
 */
function pg_audit_retention_empty_query($cutoff, $batch)
{
    return "UPDATE audit_log
        SET label = '', before_json = NULL, after_json = NULL
        WHERE (created_at < '" . (int) $cutoff . "')
        AND " . pg_audit_retention_number_sql() . "
        AND ((label <> '') OR (before_json IS NOT NULL) OR (after_json IS NOT NULL))
        LIMIT " . max(1, (int) $batch);
}

/**
 * What stays of the line of an erasure once it is past its keep: the numbers
 * a contact has now, as pg_contact_since_erased_ids() reads them. Pure.
 *
 * @param int[] $ids
 * @return string
 */
function pg_audit_retention_erased_json(array $ids)
{
    return (string) json_encode(array('contact_ids' => implode(',', $ids), 'deleted' => array('contacts' => count($ids))));
}

/**
 * The lines of erasures past their keep that say since when a number is the
 * contact's who has it now. Each is cut down to its day and those numbers:
 * who erased and from which address go as they would have with the line.
 *
 * @param int $before the earlier of the two cutoffs
 * @return int[]|null their ids; null when a write failed
 */
function pg_audit_retention_erased($before)
{
    $stay = array();
    $numbers = array();

    foreach (pg_contact_since_erased() as $line) {
        if ($line['created_at'] < (int) $before) {
            $numbers[$line['entity_id']][] = $line['id'];
        }
    }

    foreach (array_chunk(array_keys($numbers), 1000) as $chunk) {
        foreach ((array) db_values("SELECT id FROM contacts WHERE id IN (" . implode(', ', $chunk) . ") ORDER BY id") as $id) {
            foreach ($numbers[(int) $id] as $line) {
                $stay[$line][] = (int) $id;
            }
        }
    }

    foreach ($stay as $line => $ids) {
        if (db_q("UPDATE audit_log SET after_json = ?, request_id = '', user_id = 0, username = '', ip = '', label = '' WHERE id = ?", array(pg_audit_retention_erased_json($ids), (string) $line)) === false) {
            return null;
        }
    }

    return array_keys($stay);
}

/**
 * Where the daily pass keeps when it last went through.
 *
 * @return string
 */
function pg_privacy_retention_state_file()
{
    return PG_FUNCTIONS_DIR . '/data/temp/privacy_retention.json';
}

/**
 * Whether the daily pass is owed: a table to look at and no pass through in
 * the last day.
 *
 * @return bool
 */
function pg_privacy_retention_due()
{
    if (!pg_audit_ready() && !pg_consent_log_ready()) {
        return false;
    }

    $state = @json_decode((string) @file_get_contents(pg_privacy_retention_state_file()), true);
    $done = (is_array($state) && isset($state['done_at'])) ? (int) $state['done_at'] : 0;

    return $done < (time() - 86400);
}

/**
 * The SELECT of the consent lines that may go: older than the cutoff, and
 * either without a person or followed by a newer line of the same person,
 * channel and purpose. Newer is the order pg_consent_log_current() reads
 * the answer in force by: time, then id, since a line may be written with
 * an earlier time than one already stored (an IYS pull stamps IYS's own
 * time). The newest line of each stays, and a request that waits for its
 * confirmation ends no answer. Pure.
 *
 * @param int $cutoff
 * @param int $batch
 * @return string
 */
function pg_consent_log_trim_query($cutoff, $batch)
{
    return "SELECT c.id FROM consent_log c
        WHERE (c.created_at < '" . (int) $cutoff . "')
        AND (
            ((c.person_token = '') AND (c.user_id = '0') AND (c.contact_id = '0'))
            OR EXISTS (
                SELECT 1 FROM consent_log n
                WHERE (n.person_token = c.person_token)
                AND (n.user_id = c.user_id)
                AND (n.contact_id = c.contact_id)
                AND (n.channel = c.channel)
                AND (n.purpose = c.purpose)
                AND ((n.status <> 'pending') OR (c.status = 'pending'))
                AND ((n.created_at > c.created_at) OR ((n.created_at = c.created_at) AND (n.id > c.id)))
            )
        )
        ORDER BY c.id
        LIMIT " . max(1, (int) $batch);
}

/**
 * The daily pass: audit lines past their years, then consent history past
 * three years, a batch at a time within the time budget. The state file is
 * written only once both are through, so a large backlog goes on the next
 * ticks. A statement that fails ends the pass; nothing it was asked for is
 * lost, it is asked again.
 *
 * @param int $seconds
 * @return array  audit, consent (lines removed), through (bool)
 */
function pg_privacy_retention_run($seconds = 5)
{
    $limits = pg_privacy_retention_limits();
    $deadline = microtime(true) + max(1, (int) $seconds);
    $now = time();
    $result = array('audit' => 0, 'consent' => 0, 'through' => false);

    // The audit trail: by its time index, a batch per statement; erasures
    // and rule runs stay at least three years.
    $audit_cutoff = pg_audit_ready() ? pg_privacy_retention_cutoff(pg_audit_retention_years(), $now) : 0;
    $audit_through = ($audit_cutoff === 0);
    $record_cutoff = pg_privacy_rule_record_cutoff($now);
    $stay = $audit_through ? array() : pg_audit_retention_erased(min($audit_cutoff, $record_cutoff));

    if ($stay === null) {
        return $result;
    }

    while (!$audit_through && (microtime(true) < $deadline)) {
        if (db_q(pg_audit_retention_delete_query($audit_cutoff, $record_cutoff, $limits['batch'], $stay)) === false) {
            return $result;
        }

        $affected = max(0, (int) mysqli_affected_rows(db::$con));
        $result['audit'] += $affected;
        $audit_through = ($affected < $limits['batch']);
    }

    // Then the delete lines that stay are emptied.
    $emptied = ($audit_cutoff === 0);

    while ($audit_through && !$emptied && (microtime(true) < $deadline)) {
        if (db_q(pg_audit_retention_empty_query($audit_cutoff, $limits['batch'])) === false) {
            return $result;
        }

        $emptied = (max(0, (int) mysqli_affected_rows(db::$con)) < $limits['batch']);
    }

    $audit_through = $audit_through && $emptied;

    // The consent log: the ids that may go, then those ids.
    $consent_cutoff = pg_consent_log_ready() ? pg_privacy_retention_cutoff($limits['consent_years'], $now) : 0;
    $consent_through = ($consent_cutoff === 0);

    while ($audit_through && !$consent_through && (microtime(true) < $deadline)) {
        $ids = db_values(pg_consent_log_trim_query($consent_cutoff, $limits['batch']));

        if ($ids && (db_q("DELETE FROM consent_log WHERE id IN (" . implode(', ', array_fill(0, count($ids), '?')) . ")", array_map('strval', array_map('intval', $ids))) === false)) {
            return $result;
        }

        $result['consent'] += $ids ? max(0, (int) mysqli_affected_rows(db::$con)) : 0;
        $consent_through = (count($ids) < $limits['batch']);
    }

    if ($audit_through && $consent_through) {
        $result['through'] = true;
        @file_put_contents(pg_privacy_retention_state_file(), json_encode(array('done_at' => $now)), LOCK_EX);
    }

    return $result;
}

/* ---------------------------------------------------------------------------
   Retention rules for personal records: passive contacts, form submissions,
   incomplete carts, orders, closed requests, site chats and customer conversations. Each is off
   until switched on; its first run is a dry run that waits for a person's
   yes. The pass removes or anonymises through pg_privacy_erase()'s entries
   and actions, never a list of its own, and skips a person something still
   holds (P8).
   --------------------------------------------------------------------------- */

/**
 * The rules: the unit and bounds of each period, its suggested default
 * (null: never until the shop types one) and the erase entries it may reach
 * (null: every entry, as erasing the person does). Pure.
 *
 * @return array  key => unit (years | days), default, min, max, table, entries
 */
function pg_privacy_rules_catalogue()
{
    $rules = array(
        'contacts' => array('unit' => 'years', 'default' => 3, 'min' => 1, 'max' => 20, 'table' => 'contacts', 'entries' => null),
        // A submission goes with its answers, files, revisions and the SEO
        // audit of its record page, as when it is deleted, with its entry in
        // an application programme and the reviews on it, and with the Data
        // table rows a flow added for it. One other people answered on a
        // public page stays with their answers, its texts and sender replaced.
        'forms'    => array('unit' => 'years', 'default' => 2, 'min' => 1, 'max' => 20, 'table' => 'forms', 'entries' => array('ws_wtable_added', 'ws_wtable_bin_added', 'record_revisions', 'record_imports', 'files', 'form_data', 'form_signatures', 'form_old_address', 'form_old_file', 'seo_record', 'application_reviews', 'application_entries', 'kept_forms', 'forms')),
        // The cart row stays: cart recovery counts open carts from orders.
        'carts'    => array('unit' => 'days', 'default' => 90, 'min' => 31, 'max' => 3650, 'table' => 'orders', 'entries' => array('ship_tos', 'orders')),
        'orders'   => array('unit' => 'years', 'default' => null, 'min' => 1, 'max' => 30, 'table' => 'orders', 'entries' => array('ship_tos', 'order_returns', 'order_withdrawals', 'shipment_labels', 'orders')),
        // Site chats quiet for the period, with their messages and attachments.
        'chats'    => array('unit' => 'days', 'default' => 60, 'min' => 7, 'max' => 3650, 'table' => 'chat_conversations', 'entries' => array('files', 'chat_messages', 'chat_conversations')),
        // The mailboxes' e-mail, SMS and WhatsApp conversations, from the last
        // message; the kinds the rule takes are ticked on it.
        'conversations' => array('unit' => 'years', 'default' => 2, 'min' => 1, 'max' => 20, 'table' => 'ws_mail_conversations', 'entries' => array('ws_mail_conversations')),
        // Answered and refused requests of the request box, from their closing.
        'requests' => array('unit' => 'years', 'default' => 3, 'min' => 1, 'max' => 20, 'table' => 'privacy_requests', 'entries' => array('privacy_requests')),
        // Volunteers who left, from their leaving: the profile with its
        // documents (and their files), shifts and hours.
        'volunteers' => array('unit' => 'years', 'default' => 3, 'min' => 1, 'max' => 20, 'table' => 'volunteers', 'entries' => array('files', 'volunteer_signups', 'volunteer_documents', 'volunteers'), 'needs' => array('table' => 'volunteers')),
        // Orders imported from Amazon, from their delivery: Amazon's data
        // protection policy keeps buyer data at most 30 days after it.
        'amazon_orders' => array('unit' => 'days', 'default' => 30, 'min' => 1, 'max' => 30, 'table' => 'orders', 'entries' => array('ship_tos', 'order_returns', 'shipment_labels', 'orders'), 'needs' => array('marketplace' => 'amazon')),
        // Orders imported from TikTok Shop, the same way: TikTok's data
        // protection policy keeps buyer data at most 30 days after delivery.
        'tiktok_shop_orders' => array('unit' => 'days', 'default' => 30, 'min' => 1, 'max' => 30, 'table' => 'orders', 'entries' => array('ship_tos', 'order_returns', 'shipment_labels', 'orders'), 'needs' => array('marketplace' => 'tiktok_shop')),
    );

    // The proofs of an order's lines and what its refunds were asked with go
    // where its shipping labels go.
    foreach ($rules as $key => $rule) {
        if (in_array('shipment_labels', (array) $rule['entries'], true)) {
            array_splice($rules[$key]['entries'], -1, 0, array('order_item_proofs', 'order_refund_attempts'));
        }
    }

    return $rules;
}

/**
 * Whether the Retention rules card draws a rule's row. A catalogue entry
 * with `needs` (a marketplace provider, or a table that must hold a row) is
 * shown only while the rule is on or while the site holds what it works on;
 * a rule not shown stays off. Pure.
 *
 * @param string $key
 * @param array  $rule     the stored rule (pg_privacy_rules())
 * @param array  $present  key => bool (pg_privacy_rules_present()); a bound
 *                         rule missing from it counts as not present
 * @return bool
 */
function pg_privacy_rule_shown($key, array $rule, array $present)
{
    $catalogue = pg_privacy_rules_catalogue();

    if (!isset($catalogue[$key]) || empty($catalogue[$key]['needs'])) {
        return isset($catalogue[$key]);
    }

    return !empty($rule['on']) || !empty($present[$key]);
}

/**
 * Which rules bound by their catalogue `needs` have something to work on
 * here: a marketplace account of the provider in Connections (the rule
 * reaches only orders mapped to such an account), or a row in the table.
 *
 * @return array key => bool, for the bound rules only
 */
function pg_privacy_rules_present()
{
    $present = array();

    foreach (pg_privacy_rules_catalogue() as $key => $spec) {
        if (empty($spec['needs'])) {
            continue;
        }

        $present[$key] = false;

        if (isset($spec['needs']['marketplace'])) {
            if (pg_schema_has('marketplace_accounts', 'provider')) {
                $result = db_q("SELECT 1 FROM marketplace_accounts WHERE provider = ? LIMIT 1", array((string) $spec['needs']['marketplace']));
                $present[$key] = ($result !== false) && (mysqli_num_rows($result) > 0);
            }
        } elseif (isset($spec['needs']['table']) && pg_schema_has((string) $spec['needs']['table'])) {
            $present[$key] = (bool) db_value("SELECT 1 FROM `" . preg_replace('/[^a-z0-9_]/', '', (string) $spec['needs']['table']) . "` LIMIT 1");
        }
    }

    return $present;
}

/**
 * The marketplace order rules and the marketplace_accounts provider each
 * one reads; they share Amazon's SQL, bases and holds. Pure.
 *
 * @return array rule key => provider
 */
function pg_privacy_rule_marketplaces()
{
    return array('amazon_orders' => 'amazon', 'tiktok_shop_orders' => 'tiktok_shop');
}

/**
 * The days between two passes of a rule (at most six months), and how the
 * pass works through its rows. Pure.
 *
 * @return array  default, min, max (days), slice (rows a query), check (rows
 *                a dry run looks at), orders (orders it asks at once) and
 *                seconds (how long it goes on with them), sample, open_order_days, night_until
 */
function pg_privacy_rules_interval_limits()
{
    return array('default' => 1, 'min' => 1, 'max' => 183, 'slice' => 25, 'check' => 200, 'orders' => 500, 'seconds' => 5, 'sample' => 5, 'open_order_days' => 60, 'night_until' => 6);
}

/**
 * The erase entries no rule reaches: invoices, ERP records and the order's
 * legal documents stay whatever a rule says. Pure.
 *
 * @return string[]
 */
function pg_privacy_rules_never_entries()
{
    return array('erp_audit_log', 'erp_accounts', 'erp_invoices', 'erp_quotes', 'erp_invoice_recurrences', 'erp_waybills', 'erp_cash_transactions', 'erp_cheques', 'erp_document_mails', 'order_documents',
        'site_log', 'product_audit', 'import_reports', 'import_items', 'import_files', 'key_code_notes', 'erp_reconciliation_log', 'order_vat_ids', 'subscription_vat_checks', 'invoice_vat_notes', 'order_line_watchers', 'webhook_queue', 'ws_events_in_said', 'ws_scheduled_queue_said', 'ws_flow_runs_said', 'ws_assist_items', 'ws_assist_jobs', 'ws_ai_changes', 'public_addresses', 'erp_bank_ledger', 'erp_bank_cash');
}

/**
 * The kinds the customer conversations rule is ticked for. Pure.
 *
 * @return string[]
 */
function pg_privacy_rule_conversation_kinds()
{
    return array('mail', 'sms', 'whatsapp');
}

/**
 * The erase entries a rule runs, in the erasure's own order.
 *
 * @param string $key
 * @return string[]
 */
function pg_privacy_rule_entries($key)
{
    $catalogue = pg_privacy_rules_catalogue();
    $all = array_keys(pg_privacy_erase_tables());

    if (!isset($catalogue[$key])) {
        return array();
    }

    $list = ($catalogue[$key]['entries'] === null) ? $all : array_intersect($all, $catalogue[$key]['entries']);

    return array_values(array_diff($list, pg_privacy_rules_never_entries()));
}

/**
 * The columns a cart loses: the orders entry's own field set (personal
 * fields, the contact and user links), so there is no second list.
 *
 * @return array  column => value
 */
function pg_privacy_rule_cart_fields()
{
    $tables = pg_privacy_erase_tables();

    return $tables['orders']['fields'];
}

/**
 * The names the Privacy centre and the audit trail show: each rule, each
 * skip, each kind of conversation and each refusal of a save.
 *
 * @return array  rules, skips, kept, bases, kinds, errors (key => text)
 */
function pg_privacy_rules_labels()
{
    $interval = pg_privacy_rules_interval_limits();

    return array(
        'rules' => array(
            'contacts' => lang('Passive contacts: no order, form, sign-in or consent answer for the period'),
            'forms'    => lang('Form submissions'),
            'carts'    => lang('Incomplete carts: personal fields, contact and account links'),
            'orders'   => lang('Orders: personal fields anonymised'),
            'chats'    => lang('Site chats: the conversation, its messages and attachments deleted'),
            'conversations' => lang('Customer conversations: the messages, the customer\'s name and address or number, and the files deleted'),
            'requests' => lang('Closed privacy requests: the person and the texts anonymised'),
            'volunteers' => lang('Volunteers who left: the profile, documents, shifts and hours deleted'),
            'amazon_orders' => lang('Amazon orders: buyer data anonymised after delivery'),
            'tiktok_shop_orders' => lang('TikTok Shop orders: buyer data anonymised after delivery'),
        ),
        'skips' => array(
            'staff'       => lang('Staff account'),
            'open_order'  => lang('Open order'),
            'invoice'     => lang('Order without an invoice'),
            'open_return' => lang('Open return'),
            'refund'      => lang('Refund not settled'),
            'balance'     => lang('Gift card or store credit balance'),
            'booking'     => lang('Booking ahead'),
            'subscription' => lang('Running subscription'),
            'event'       => lang('Event still to come'),
            'to_send'     => lang('Goods or access still to come'),
            'return_period' => lang('Return period still open'),
            'access'      => lang('Membership or access still running'),
            'points'      => lang('Reward points'),
            'commission'  => lang('Commission not paid yet or still earned'),
            'consent'     => lang('Newsletter or marketing consent in force'),
            'waiting'     => lang('Quote, approval, review or waiting list still open'),
            'judged'      => lang('Application still being judged'),
            'shown'       => lang('Shown on the site, or written by the team for it'),
            'request'     => lang('Open privacy request'),
            'link'        => lang('Download link not used yet'),
            'active'      => lang('Active within the period'),
        ),
        // What stays of the customer conversations a run deletes, and whom
        // the passive contacts rule never takes as they are.
        'kept' => array(
            'tasks'   => lang('Tasks made from them, which keep the text they were made with'),
            'answers' => lang('Assistant answers the team asked for, which may quote the customer'),
            'consent' => lang('Kept in all for a newsletter or marketing consent in force'),
            'consent_least' => lang('Kept in all for a newsletter or marketing consent in force, at least'),
            'lifetime' => lang('Kept in all as members for life: a membership number without an end date'),
        ),
        // What the marketplace order rules count each order from.
        'bases' => array(
            'delivery'     => lang('Counted from delivery'),
            'shipping'     => lang('Counted from shipping, no delivery recorded'),
            'cancellation' => lang('Counted from cancellation'),
            'none'         => lang('No day record'),
        ),
        'kinds' => array(
            'mail'     => lang('E-mail'),
            'sms'      => lang('SMS'),
            'whatsapp' => lang('WhatsApp'),
        ),
        'errors' => array(
            'period'   => lang('Enter a period within the bounds shown.'),
            'pages'    => lang('A form\'s period is outside the bounds.'),
            'kinds'    => lang('Tick at least one of e-mail, SMS and WhatsApp.'),
            'interval' => lang(array('string' => 'Run the rules every {var:1} to {var:2} days.', 'vars' => array($interval['min'], $interval['max']))),
        ),
    );
}

/**
 * Stored rules made whole: every rule present, periods within bounds, off
 * and unapproved by default. Pure.
 *
 * @param mixed $stored  the decoded settings text
 * @return array  key => on, period, approved_at, approved_by (forms: pages;
 *                conversations: kinds); interval
 */
function pg_privacy_rules_normalise($stored)
{
    $stored = is_array($stored) ? $stored : array();
    $limits = pg_privacy_rules_interval_limits();
    $rules = array();

    foreach (pg_privacy_rules_catalogue() as $key => $spec) {
        $row = (isset($stored[$key]) && is_array($stored[$key])) ? $stored[$key] : array();
        $period = array_key_exists('period', $row) ? $row['period'] : $spec['default'];
        $period = (($period === null) || ($period === '')) ? null : max($spec['min'], min($spec['max'], (int) $period));

        $rules[$key] = array(
            'on'          => !empty($row['on']),
            'period'      => $period,
            'approved_at' => isset($row['approved_at']) ? max(0, (int) $row['approved_at']) : 0,
            'approved_by' => isset($row['approved_by']) ? max(0, (int) $row['approved_by']) : 0,
        );

        if ($key === 'forms') {
            $rules[$key]['pages'] = array();

            foreach ((isset($row['pages']) && is_array($row['pages'])) ? $row['pages'] : array() as $page => $years) {
                if (((int) $page > 0) && is_numeric($years)) {
                    $rules[$key]['pages'][(int) $page] = max(0, min($spec['max'], (int) $years));
                }
            }
        }

        if ($key === 'conversations') {
            $rules[$key]['kinds'] = _pg_privacy_rule_kinds_of($row['kinds'] ?? null);
        }
    }

    $interval = isset($stored['interval']) ? (int) $stored['interval'] : $limits['default'];
    $rules['interval'] = max($limits['min'], min($limits['max'], $interval));

    return $rules;
}

/**
 * The ticked kinds of a stored or posted value, in their own order. Pure.
 *
 * @param mixed $kinds  a list of kinds, or kind => 1
 * @return string[]
 */
function _pg_privacy_rule_kinds_of($kinds)
{
    $ticked = array();

    foreach (is_array($kinds) ? $kinds : array() as $name => $value) {
        $ticked[] = is_int($name) ? $value : (empty($value) ? '' : $name);
    }

    return array_values(array_filter(pg_privacy_rule_conversation_kinds(), function ($kind) use ($ticked) {
        return in_array($kind, $ticked, true);
    }));
}

/**
 * A whole number typed within the bounds; '' as null when allowed. Pure.
 *
 * @param mixed $input
 * @param int   $min
 * @param int   $max
 * @param bool  $empty  whether '' is taken (as null)
 * @return array  ok (bool), value (int|null)
 */
function _pg_privacy_rules_number($input, $min, $max, $empty)
{
    $text = is_scalar($input) ? trim((string) $input) : '';

    if ($text === '') {
        return array('ok' => $empty, 'value' => null);
    }

    if (!ctype_digit($text) || ((int) $text < $min) || ((int) $text > $max)) {
        return array('ok' => false, 'value' => null);
    }

    return array('ok' => true, 'value' => (int) $text);
}

/**
 * The rules as posted, checked against the stored ones. A rule switched on,
 * switched off or given another period (or, for forms, other per-form
 * periods; for conversations, other ticks) loses its yes: its next run is a
 * dry run again. Pure.
 *
 * @param array $input    key => on, period (forms: pages => page id => years;
 *                        conversations: kinds => kind => 1); interval
 * @param array $current  pg_privacy_rules_normalise()
 * @return array  rules, errors (key => period | pages | kinds | interval)
 */
function pg_privacy_rules_from_input(array $input, array $current)
{
    $limits = pg_privacy_rules_interval_limits();
    $rules = $current;
    $errors = array();

    foreach (pg_privacy_rules_catalogue() as $key => $spec) {
        $in = (isset($input[$key]) && is_array($input[$key])) ? $input[$key] : array();
        $on = !empty($in['on']);
        $period = $current[$key]['period'];

        if (array_key_exists('period', $in)) {
            $number = _pg_privacy_rules_number($in['period'], $spec['min'], $spec['max'], $spec['default'] === null);

            if (!$number['ok']) {
                $errors[$key] = 'period';
                continue;
            }

            $period = $number['value'];
        }

        if ($on && ($period === null)) {
            $errors[$key] = 'period';
            continue;
        }

        $changed = ($on !== $current[$key]['on']) || ($period !== $current[$key]['period']);

        if ($key === 'forms') {
            $pages = array();

            foreach ((isset($in['pages']) && is_array($in['pages'])) ? $in['pages'] : array() as $page => $years) {
                if (!ctype_digit((string) $page) || ((int) $page <= 0)) {
                    continue;
                }

                $number = _pg_privacy_rules_number($years, 0, $spec['max'], true);

                if (!$number['ok']) {
                    $errors[$key] = 'pages';
                    continue 2;
                }

                if ($number['value'] !== null) {
                    $pages[(int) $page] = $number['value'];
                }
            }

            ksort($pages);
            $changed = $changed || ($pages !== $current[$key]['pages']);
            $rules[$key]['pages'] = $pages;
        }

        if ($key === 'conversations') {
            $kinds = _pg_privacy_rule_kinds_of($in['kinds'] ?? null);

            if ($on && !$kinds) {
                $errors[$key] = 'kinds';
                continue;
            }

            $changed = $changed || ($kinds !== $current[$key]['kinds']);
            $rules[$key]['kinds'] = $kinds;
        }

        $rules[$key]['on'] = $on;
        $rules[$key]['period'] = $period;

        if ($changed || !$on) {
            $rules[$key]['approved_at'] = 0;
            $rules[$key]['approved_by'] = 0;
        }
    }

    if (array_key_exists('interval', $input)) {
        $number = _pg_privacy_rules_number($input['interval'], $limits['min'], $limits['max'], false);

        if ($number['ok']) {
            $rules['interval'] = $number['value'];
        } else {
            $errors['interval'] = 'interval';
        }
    }

    return array('rules' => $rules, 'errors' => $errors);
}

/**
 * Whether an operator may switch a rule, change its period or give the first
 * run's yes: the role that may save Site Settings (pg_settings_reader():
 * role <= 2). Anybody who opens the Privacy centre reads the rules.
 *
 * @param array $operator  role, id
 * @return bool
 */
function pg_privacy_rules_may_change(array $operator)
{
    return isset($operator['role']) && is_numeric($operator['role']) && ((int) $operator['role'] <= 2);
}

/**
 * A settings text read now, not from pg_config_text()'s per-request cache, so
 * a save and the next read in one request agree.
 *
 * @param string $name
 * @return array  the decoded value, empty when not set
 */
function _pg_privacy_rules_read($name)
{
    if (!pg_schema_has('config_text')) {
        return array();
    }

    $result = db_q("SELECT value FROM config_text WHERE name = ?", array((string) $name));
    $row = ($result === false) ? null : mysqli_fetch_row($result);
    $value = json_decode(is_array($row) ? (string) $row[0] : '', true);

    return is_array($value) ? $value : array();
}

/**
 * The stored rules (config_text privacy_rules).
 *
 * @return array  see pg_privacy_rules_normalise()
 */
function pg_privacy_rules()
{
    return pg_privacy_rules_normalise(_pg_privacy_rules_read('privacy_rules'));
}

/**
 * What a rule change's audit line shows: switches and periods, not the yes.
 * Pure.
 *
 * @param array $rules
 * @return array
 */
function pg_privacy_rules_audit_view(array $rules)
{
    $view = array('interval' => (int) $rules['interval']);

    foreach (array_keys(pg_privacy_rules_catalogue()) as $key) {
        $view[$key . '_on'] = $rules[$key]['on'] ? 1 : 0;
        $view[$key . '_period'] = ($rules[$key]['period'] === null) ? '' : (int) $rules[$key]['period'];
    }

    $view['forms_pages'] = json_encode($rules['forms']['pages']);
    $view['conversations_kinds'] = json_encode($rules['conversations']['kinds']);

    return $view;
}

/**
 * Save the rules from the Privacy centre.
 *
 * @param array $input     see pg_privacy_rules_from_input()
 * @param array $operator  role, id
 * @return array  status (refused | invalid | failed | ok), errors, rules
 */
function pg_privacy_rules_save(array $input, array $operator)
{
    if (!pg_privacy_rules_may_change($operator)) {
        return array('status' => 'refused', 'errors' => array(), 'rules' => array());
    }

    $current = pg_privacy_rules();
    $out = pg_privacy_rules_from_input($input, $current);

    if ($out['errors']) {
        return array('status' => 'invalid', 'errors' => $out['errors'], 'rules' => $current);
    }

    if (!pg_config_text_save('privacy_rules', json_encode($out['rules']))) {
        return array('status' => 'failed', 'errors' => array(), 'rules' => $current);
    }

    pg_audit('update', 'privacy_rule', 0, pg_privacy_rules_audit_view($current), pg_privacy_rules_audit_view($out['rules']), '');

    return array('status' => 'ok', 'errors' => array(), 'rules' => $out['rules']);
}

/**
 * The yes after a rule's dry run: from the next night on, the rule runs.
 *
 * @param string   $key
 * @param array    $operator  role, id
 * @param int|null $now
 * @return string  refused | off | failed | ok
 */
function pg_privacy_rule_approve($key, array $operator, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;

    if (!pg_privacy_rules_may_change($operator)) {
        return 'refused';
    }

    $rules = pg_privacy_rules();

    if (!isset(pg_privacy_rules_catalogue()[$key]) || !$rules[$key]['on'] || ($rules[$key]['period'] === null)) {
        return 'off';
    }

    $rules[$key]['approved_at'] = $now;
    $rules[$key]['approved_by'] = (int) ($operator['id'] ?? 0);

    if (!pg_config_text_save('privacy_rules', json_encode($rules))) {
        return 'failed';
    }

    pg_audit('approve', 'privacy_rule', 0, array(), array('rule' => $key, 'period' => $rules[$key]['period']), $key);

    return 'ok';
}

/**
 * The moment before which a rule's rows are due. Pure.
 *
 * @param string   $key
 * @param int|null $period
 * @param int      $now
 * @return int  0 when nothing is due
 */
function pg_privacy_rule_cutoff($key, $period, $now)
{
    $catalogue = pg_privacy_rules_catalogue();

    if (!isset($catalogue[$key]) || ($period === null) || ((int) $period <= 0)) {
        return 0;
    }

    if ($catalogue[$key]['unit'] === 'days') {
        return (int) $now - ((int) $period * 86400);
    }

    return pg_privacy_retention_cutoff((int) $period, $now);
}

/**
 * The moment the period of a form's submissions began: the form's own years,
 * else the rule's. Pure.
 *
 * @param array $pages   page id => years (the forms rule's own periods)
 * @param int   $page_id
 * @param int   $cutoff  the rule's
 * @param int   $now
 * @return int
 */
function pg_privacy_rule_form_cutoff(array $pages, $page_id, $cutoff, $now)
{
    $years = (int) ($pages[(int) $page_id] ?? 0);

    return ($years > 0) ? pg_privacy_retention_cutoff($years, $now) : (int) $cutoff;
}

/**
 * The condition that a row still holds personal data: one of the field
 * set's columns differs from what anonymising writes. A name placeholder is
 * no sign (any value may stand there); an address column is personal until
 * it holds a person token. Pure.
 *
 * @param array $fields  column => value (an erase entry's fields)
 * @return string  '' for no field
 */
function pg_privacy_rule_pending_where(array $fields)
{
    $conditions = array();

    foreach ($fields as $column => $value) {
        $quoted = '`' . str_replace('`', '', (string) $column) . '`';

        if ($value === '{name}') {
            continue;
        }

        if ($value === '{token}') {
            $conditions[] = "((" . $quoted . " IS NOT NULL) AND (" . $quoted . " <> '') AND (" . $quoted . " NOT REGEXP '^[0-9a-f]{64}$'))";
        } elseif (is_int($value)) {
            $conditions[] = "(" . $quoted . " <> " . $value . ")";
        } else {
            $conditions[] = "((" . $quoted . " IS NOT NULL) AND (" . $quoted . " <> ''))";
        }
    }

    return $conditions ? "(" . implode(' OR ', $conditions) . ")" : '';
}

/**
 * The rows a rule looks at, before its skips. Pure.
 *
 * contacts: unchanged for the period, or since only by leaving the
 *   newsletter, with no order, form submission or
 *   sign-in since (the pass checks the whole person again, consent answers
 *   included; there is no per-contact record of a campaign click).
 * forms: submitted before the period, or before the period of a form that
 *   says otherwise (0: that form is kept).
 * carts: incomplete orders untouched for the period, still personal.
 * chats: site chats with no message since the period (team chats of the
 *   panel are never reached).
 * conversations: customer conversations of the ticked kinds with no message
 *   since the period (pg_privacy_mail_conversations_where()).
 * orders: placed before the period, still personal.
 * volunteers: profiles left before the period.
 *
 * @param string $key
 * @param array  $rule  one rule of pg_privacy_rules_normalise()
 * @param int    $now
 * @param array  $has   pending (pg_privacy_rule_pending_where() of the field set, for carts and orders);
 *                      pg_privacy_mail_conversations_has() for conversations;
 *                      left (pg_privacy_consent_left_sql()) for contacts
 * @return string  '' when the rule reaches nothing
 */
function pg_privacy_rule_candidate_where($key, array $rule, $now, array $has)
{
    $cutoff = pg_privacy_rule_cutoff($key, $rule['period'], $now);

    if ($cutoff <= 0) {
        return '';
    }

    $at = "'" . (int) $cutoff . "'";

    if ($key === 'contacts') {
        return "((COALESCE(contacts.timestamp, 0) < " . $at . ")" . (isset($has['left']) ? " OR " . $has['left'] : '') . ")"
            . " AND NOT EXISTS (SELECT 1 FROM orders o WHERE (o.contact_id = contacts.id) AND (o.order_date >= " . $at . "))"
            . " AND NOT EXISTS (SELECT 1 FROM forms f WHERE (f.contact_id = contacts.id) AND (f.submitted_timestamp >= " . $at . "))"
            . " AND NOT EXISTS (SELECT 1 FROM user u WHERE (u.user_contact = contacts.id) AND (u.user_online_timestamp >= " . $at . "))";
    }

    // A deleted chat is gone, so nothing is picked twice.
    if ($key === 'chats') {
        return "(channel = 'site') AND (GREATEST(last_message_at, created_at) < " . $at . ")";
    }

    if ($key === 'conversations') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_mail_conversations.php');

        return pg_privacy_mail_conversations_where(isset($rule['kinds']) ? (array) $rule['kinds'] : array(), $cutoff, $has);
    }

    if ($key === 'forms') {
        $pages = isset($rule['pages']) ? $rule['pages'] : array();
        $own = "(submitted_timestamp < " . $at . ")";

        if ($pages) {
            $own = "(" . $own . " AND (page_id NOT IN ('" . implode("', '", array_map('intval', array_keys($pages))) . "')))";
        }

        $parts = array($own);

        foreach ($pages as $page => $years) {
            $page_cutoff = pg_privacy_retention_cutoff((int) $years, $now);

            if ($page_cutoff > 0) {
                $parts[] = "((page_id = '" . (int) $page . "') AND (submitted_timestamp < '" . $page_cutoff . "'))";
            }
        }

        return "(" . implode(' OR ', $parts) . ")";
    }

    // A deleted profile is gone, so nothing is picked twice.
    if ($key === 'volunteers') {
        return "(state = 'left') AND (left_at > 0) AND (left_at < " . $at . ")";
    }

    $pending = isset($has['pending']) ? (string) $has['pending'] : '';

    if ($pending === '') {
        return '';
    }

    if ($key === 'carts') {
        return "(status = 'incomplete') AND (GREATEST(COALESCE(last_modified_timestamp, 0), COALESCE(order_date, 0)) < " . $at . ") AND " . $pending;
    }

    if ($key === 'orders') {
        return "(status IN ('complete', 'exported', 'cancelled')) AND (order_date > 0) AND (order_date < " . $at . ") AND " . $pending;
    }

    if ($key === 'requests') {
        return "(status IN ('answered', 'refused')) AND (closed_at > 0) AND (closed_at < " . $at . ") AND " . $pending;
    }

    $marketplaces = pg_privacy_rule_marketplaces();

    if (isset($marketplaces[$key])) {
        $provider = $marketplaces[$key];
        $sql = pg_privacy_rule_amazon_sql($now, isset($has[$provider]) ? (array) $has[$provider] : array(), $provider);

        return ($sql['scope'] === '') ? '' : $sql['scope'] . " AND " . $pending . " AND (" . $sql['day'] . " < " . $at . ")";
    }

    return '';
}

/**
 * The refund states that still owe money back. Pure.
 *
 * @return string[]
 */
function pg_privacy_rule_refund_open_statuses()
{
    return array('pending', 'failed', 'manual_required');
}

/**
 * The SQL of a marketplace order rule over the orders table (Amazon's by
 * default, pg_privacy_rule_marketplaces()): which orders are the
 * provider's, and the day each is counted from. A cancelled order counts
 * from its cancellation; any other from its recorded delivery (the last
 * parcel's delivered_at, else a ship_tos.delivery_date not after today),
 * and without one from its ship day (the latest parcel's shipped_at, else a
 * ship_tos.ship_date not after today). A parcel sent after the last
 * delivery and not delivered itself counts from its own ship day. The import records no delivery for
 * Amazon, so the ship day is often the only day there is; an order with no
 * day at all is not taken. Pure.
 *
 * @param int    $now
 * @param array  $has  map (marketplace tables exist), parcel_dates
 *                    (shipping_tracking_numbers has delivered_at and
 *                    shipped_at), cancelled_at (orders has the column)
 * @param string $provider  marketplace_accounts provider
 * @return array  scope (the provider's orders a rule may reach, '' when the site has
 *                no marketplace tables), day (unix time or NULL), base
 *                (delivery | shipping | cancellation | none)
 */
function pg_privacy_rule_amazon_sql($now, array $has, $provider = 'amazon')
{
    if (empty($has['map'])) {
        return array('scope' => '', 'day' => 'NULL', 'base' => "'none'");
    }

    $today = "'" . date('Y-m-d', (int) $now) . "'";
    $date = function ($column) use ($today) {
        return "(SELECT UNIX_TIMESTAMP(MAX(s." . $column . ")) FROM ship_tos s WHERE (s.order_id = orders.id) AND (s." . $column . " > '0000-00-00') AND (s." . $column . " <= " . $today . "))";
    };
    $parcel = function ($column, $and = '') {
        return "(SELECT MAX(t." . $column . ") FROM shipping_tracking_numbers t WHERE (t.order_id = orders.id) AND (t." . $column . " > 0)" . $and . ")";
    };
    $later = empty($has['parcel_dates']) ? "NULL" : $parcel('shipped_at', " AND (t.delivered_at = 0) AND (t.shipped_at > (SELECT MAX(d.delivered_at) FROM shipping_tracking_numbers d WHERE (d.order_id = orders.id) AND (d.delivered_at > 0)))");

    $delivery = empty($has['parcel_dates']) ? $date('delivery_date') : "COALESCE(" . $parcel('delivered_at') . ", " . $date('delivery_date') . ")";
    $shipping = empty($has['parcel_dates']) ? $date('ship_date') : "COALESCE(" . $parcel('shipped_at') . ", " . $date('ship_date') . ")";
    $cancellation = empty($has['cancelled_at']) ? "NULL" : "NULLIF(orders.cancelled_at, 0)";
    $cancelled = "(orders.status = 'cancelled')";

    return array(
        'scope' => "(orders.status IN ('complete', 'exported', 'cancelled'))"
            . " AND EXISTS (SELECT 1 FROM marketplace_order_map m INNER JOIN marketplace_accounts a ON (a.id = m.account_id) WHERE (m.order_id = orders.id) AND (a.provider = '" . preg_replace('/[^a-z0-9_]/', '', (string) $provider) . "'))",
        'day'   => "(CASE WHEN " . $cancelled . " THEN " . $cancellation . " ELSE COALESCE(" . $later . ", " . $delivery . ", " . $shipping . ") END)",
        'base'  => "(CASE WHEN " . $cancelled . " THEN (CASE WHEN " . $cancellation . " IS NULL THEN 'none' ELSE 'cancellation' END)"
            . " WHEN " . $later . " IS NOT NULL THEN 'shipping' WHEN " . $delivery . " IS NOT NULL THEN 'delivery' WHEN " . $shipping . " IS NOT NULL THEN 'shipping' ELSE 'none' END)",
    );
}

/**
 * The marketplace order rules' facts on this site (pg_privacy_rule_amazon_sql()).
 *
 * @return array
 */
function _pg_privacy_rule_amazon_has()
{
    return array(
        'map'          => pg_schema_has('marketplace_order_map', 'order_id') && pg_schema_has('marketplace_accounts', 'provider'),
        'parcel_dates' => pg_schema_has('shipping_tracking_numbers', 'delivered_at') && pg_schema_has('shipping_tracking_numbers', 'shipped_at'),
        'cancelled_at' => pg_schema_has('orders', 'cancelled_at'),
    );
}

/**
 * How many of a marketplace's orders (Amazon's by default) still holding
 * buyer data its rule counts from delivery, from shipping and from
 * cancellation among those due, and how many it cannot count at all for
 * want of a day.
 *
 * @param array  $rule
 * @param int    $now
 * @param string $provider  marketplace_accounts provider
 * @return array  delivery, shipping, cancellation, none (counts)
 */
function pg_privacy_rule_amazon_bases(array $rule, $now, $provider = 'amazon')
{
    $bases = array('delivery' => 0, 'shipping' => 0, 'cancellation' => 0, 'none' => 0);
    $key = array_search($provider, pg_privacy_rule_marketplaces(), true);
    $cutoff = ($key === false) ? 0 : pg_privacy_rule_cutoff($key, $rule['period'], $now);
    $sql = pg_privacy_rule_amazon_sql($now, _pg_privacy_rule_amazon_has(), $provider);
    $pending = _pg_privacy_rule_orders_pending();

    if (($cutoff <= 0) || ($sql['scope'] === '') || ($pending === '')) {
        return $bases;
    }

    $rows = db_items("SELECT " . $sql['base'] . " AS base, COUNT(*) AS total FROM orders WHERE " . $sql['scope'] . " AND " . $pending
        . " AND ((" . $sql['day'] . " < '" . (int) $cutoff . "') OR (" . $sql['day'] . " IS NULL)) GROUP BY base");

    foreach ((array) $rows as $row) {
        if (isset($bases[$row['base']])) {
            $bases[$row['base']] = (int) $row['total'];
        }
    }

    return $bases;
}

/**
 * Why a person is left alone, in the order they are asked; invoices, ERP
 * records and legal documents are left out by entry
 * (pg_privacy_rules_never_entries()). Pure.
 *
 * @return string[]
 */
function pg_privacy_rule_skip_reasons()
{
    return array('staff', 'open_order', 'invoice', 'open_return', 'refund', 'balance', 'booking', 'subscription', 'event', 'to_send', 'return_period', 'access', 'points', 'commission', 'consent', 'waiting', 'judged', 'shown', 'request', 'link', 'active');
}

/**
 * The first skip a person's facts call for. Pure.
 *
 * @param array $facts  reason => count or bool
 * @return string  '' when nothing holds the person
 */
function pg_privacy_rule_skip_reason(array $facts)
{
    foreach (pg_privacy_rule_skip_reasons() as $reason) {
        if (!empty($facts[$reason])) {
            return $reason;
        }
    }

    return '';
}

/**
 * Whether a user row is staff: a panel role, or a member given a right to
 * manage something. An unknown role counts as staff, so in doubt the person
 * stays. Pure.
 *
 * @param array $row  a user row
 * @return bool
 */
function pg_privacy_rule_is_staff(array $row)
{
    if (!isset($row['user_role']) || !is_numeric($row['user_role']) || ((int) $row['user_role'] < 3)) {
        return true;
    }

    foreach ($row as $column => $value) {
        if ((strpos((string) $column, 'user_manage_') === 0) && ($value === 'yes')) {
            return true;
        }

        if ((strpos((string) $column, 'manage_') === 0) && is_numeric($value) && ((int) $value > 0)) {
            return true;
        }
    }

    return false;
}

/**
 * The orders still open: placed and paid within the last 60 days (delivery
 * and the withdrawal period may still run), or with a refund not settled.
 * Pure.
 *
 * @param int  $now
 * @param bool $has_refund  whether orders.refund_status exists
 * @return string
 */
function pg_privacy_rule_open_order_where($now, $has_refund)
{
    $days = pg_privacy_rules_interval_limits()['open_order_days'];
    $open = array("(order_date >= '" . ((int) $now - $days * 86400) . "')");

    if ($has_refund) {
        $open[] = "(refund_status IN ('" . implode("', '", pg_privacy_rule_refund_open_statuses()) . "'))";
    }

    return "(status IN ('complete', 'exported')) AND (" . implode(' OR ', $open) . ")";
}

/**
 * The gift cards and store credit that can still be spent: a balance, and no
 * last day that has gone. A gift card keeps its balance after that day, so
 * without it the card held its person for good. Pure.
 *
 * @param int $now
 * @return string
 */
function pg_privacy_rule_balance_where($now)
{
    return "(balance > 0) AND ((expiration_date = '0000-00-00') OR (expiration_date >= '" . date('Y-m-d', (int) $now) . "'))";
}

/**
 * Whether a rule's pass is owed: switched on, with a period and its yes, and
 * either a pass under way or the interval gone since the last one. Pure.
 *
 * @param array $rule
 * @param array $state     last_run_at, started_at
 * @param int   $interval  days
 * @param int   $now
 * @return bool
 */
function pg_privacy_rule_due(array $rule, array $state, $interval, $now)
{
    if (empty($rule['on']) || ($rule['period'] === null) || empty($rule['approved_at'])) {
        return false;
    }

    if (!empty($state['started_at'])) {
        return true;
    }

    return (int) ($state['last_run_at'] ?? 0) <= ((int) $now - max(1, (int) $interval) * 86400);
}

/**
 * The rules that are due, in the order a call goes through them: those that
 * begin a pass first, as most are soon done, then those under way, so what
 * the short ones leave of the time goes to the long ones. Pure.
 *
 * @param array $rules  pg_privacy_rules()
 * @param array $state  pg_privacy_rules_state()
 * @param int   $now
 * @return string[] rule keys
 */
function pg_privacy_rules_turns(array $rules, array $state, $now)
{
    $turns = array(array(), array());

    foreach (array_keys(pg_privacy_rules_catalogue()) as $key) {
        if (pg_privacy_rule_due($rules[$key], $state[$key], $rules['interval'], $now)) {
            $turns[empty($state[$key]['started_at']) ? 0 : 1][] = $key;
        }
    }

    return array_merge($turns[0], $turns[1]);
}

/**
 * When a rule's turn ends: an even part of the time left for it and the
 * rules after it. A rule with more records than one night takes would else
 * keep those behind it from ever running. Pure.
 *
 * @param float $from      when its turn begins
 * @param float $deadline  when the call ends
 * @param int   $left      the rules not run yet, this one among them
 * @return float
 */
function pg_privacy_rule_turn_end($from, $deadline, $left)
{
    return $from + max(0, $deadline - $from) / max(1, (int) $left);
}

/**
 * Whether it is night in the site's time zone: the rules pass runs between
 * midnight and six. Pure.
 *
 * @param int $now
 * @return bool
 */
function pg_privacy_rules_night($now)
{
    return (int) date('G', (int) $now) < pg_privacy_rules_interval_limits()['night_until'];
}

/**
 * Empty counts of a run. Pure.
 *
 * @return array  checked, changed, skipped, deleted, anonymised, failed
 *                (entry => the rows of the rule whose section did not run
 *                to its end)
 */
function pg_privacy_rule_counts()
{
    return array('checked' => 0, 'changed' => 0, 'skipped' => array(), 'deleted' => array(), 'anonymised' => array(), 'failed' => array());
}

/**
 * Counts with one row's outcome added. Pure.
 *
 * @param array $counts
 * @param array $one  skip (reason or ''), tables (pg_privacy_erase_run()),
 *                    failed (entries), left (the records of the person's
 *                    address or number left out, as nobody is asked whose
 *                    they are);
 *                    a customer conversation's kind, counted under kinds
 * @param int   $rows   how many rows the outcome is of
 * @return array
 */
function pg_privacy_rule_counts_add(array $counts, array $one, $rows = 1)
{
    $counts['checked'] += (int) $rows;

    if ((string) $one['skip'] !== '') {
        $counts['skipped'][$one['skip']] = (isset($counts['skipped'][$one['skip']]) ? $counts['skipped'][$one['skip']] : 0) + 1;

        return $counts;
    }

    $counts['changed'] += $one['tables'] ? (int) $rows : 0;

    if ($one['tables'] && !empty($one['kind'])) {
        $counts['kinds'][$one['kind']] = (isset($counts['kinds'][$one['kind']]) ? $counts['kinds'][$one['kind']] : 0) + 1;
    }

    foreach ($one['tables'] as $entry => $done) {
        $side = ($done['action'] === 'delete') ? 'deleted' : 'anonymised';
        $counts[$side][$entry] = (isset($counts[$side][$entry]) ? $counts[$side][$entry] : 0) + (int) $done['rows'];
    }

    if (!empty($one['left'])) {
        $counts['left'] = ($counts['left'] ?? 0) + (int) $one['left'];
    }

    foreach ((array) ($one['failed'] ?? array()) as $entry) {
        $counts['failed'][$entry] = (isset($counts['failed'][$entry]) ? $counts['failed'][$entry] : 0) + 1;
    }

    return $counts;
}

/**
 * The after side of a run's audit line: the rule, its period and the
 * counts; no person. With sections that failed also which. Pure.
 *
 * @param string $key
 * @param array  $rule
 * @param array  $counts
 * @return array
 */
function pg_privacy_rule_audit_entry($key, array $rule, array $counts)
{
    $catalogue = pg_privacy_rules_catalogue();

    return array(
        'rule'       => (string) $key,
        'period'     => $rule['period'],
        'unit'       => isset($catalogue[$key]) ? $catalogue[$key]['unit'] : '',
        'checked'    => (int) $counts['checked'],
        'changed'    => (int) $counts['changed'],
        'skipped'    => $counts['skipped'],
        'deleted'    => $counts['deleted'],
        'anonymised' => $counts['anonymised'],
    ) + (!empty($counts['failed']) ? array('failed' => $counts['failed']) : array())
        + (!empty($counts['kinds']) ? array('kinds' => $counts['kinds']) : array())
        + (!empty($counts['left']) ? array('left' => (int) $counts['left']) : array());
}

/**
 * The field set's pending condition for the orders table, the columns this
 * site has.
 *
 * @return string
 */
function _pg_privacy_rule_orders_pending()
{
    $fields = array_filter(pg_privacy_rule_cart_fields(), function ($column) {
        return pg_schema_has('orders', $column);
    }, ARRAY_FILTER_USE_KEY);

    $where = pg_privacy_rule_pending_where(array_diff_key($fields, array('cancellation_reason' => '')));

    if (!isset($fields['cancellation_reason'])) {
        return $where;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_order_texts.php');

    // A reason that stays is no sign, or its order would be taken every night.
    return _pg_privacy_export_any(array($where, pg_privacy_reason_goes()));
}

/**
 * A rule's candidate condition on this site.
 *
 * @param string $key
 * @param array  $rule
 * @param int    $now
 * @return string
 */
function _pg_privacy_rule_where($key, array $rule, $now)
{
    $catalogue = pg_privacy_rules_catalogue();

    if (!isset($catalogue[$key]) || !pg_schema_has($catalogue[$key]['table'])) {
        return '';
    }

    $marketplaces = pg_privacy_rule_marketplaces();
    $has = in_array($key, array('carts', 'orders', 'amazon_orders', 'tiktok_shop_orders'), true) ? array('pending' => _pg_privacy_rule_orders_pending()) : array();

    if (isset($marketplaces[$key])) {
        $has[$marketplaces[$key]] = _pg_privacy_rule_amazon_has();
    }

    if (($key === 'contacts') && pg_consent_log_ready()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_still_running.php');
        $has = array('left' => pg_privacy_consent_left_sql());
    }

    if ($key === 'requests') {
        $has = array('pending' => pg_privacy_rule_pending_where(pg_privacy_erase_tables()['privacy_requests']['fields']));
    }

    if ($key === 'conversations') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_mail_conversations.php');
        $has = pg_privacy_mail_conversations_has();
    }

    return pg_privacy_rule_candidate_where($key, $rule, $now, $has);
}

/**
 * What holds a person back from a rule (pg_privacy_rule_skip_reasons()).
 *
 * @param array    $found   pg_privacy_export_find()
 * @param array    $scope   the person's erase scope: user_ids, contact_ids,
 *                          emails, tokens, order_ids, form_ids
 * @param int      $now
 * @param int|null $active  the cutoff activity since which keeps a passive
 *                          contact; null for the other rules
 * @return array  reason => count or bool
 */
function pg_privacy_rule_facts(array $found, array $scope, $now, $active = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_former.php');
    $facts = array();
    $users = $found['users'];

    if ($scope['emails']) {
        $users += _pg_privacy_export_users(_pg_privacy_export_in('user_email', $scope['emails']));
    }

    foreach ($users as $row) {
        $facts['staff'] = !empty($facts['staff']) || pg_privacy_rule_is_staff($row);
    }

    $orders = _pg_privacy_export_in('id', $scope['order_ids']);

    if ($orders !== '') {
        $facts['open_order'] = (int) db_value("SELECT COUNT(*) FROM orders WHERE " . $orders . " AND " . pg_privacy_rule_open_order_where($now, pg_schema_has('orders', 'refund_status')));

        if (pg_schema_has('order_returns', 'status') && function_exists('pg_return_open_statuses')) {
            $facts['open_return'] = (int) db_value("SELECT COUNT(*) FROM order_returns WHERE " . _pg_privacy_export_in('order_id', $scope['order_ids']) . " AND " . _pg_privacy_export_in('status', pg_return_open_statuses()));
        }

        // A statement of withdrawal nobody answered yet holds its order too.
        if (pg_schema_has('order_withdrawals', 'status')) {
            $facts['open_return'] = (int) ($facts['open_return'] ?? 0)
                + (int) db_value("SELECT COUNT(*) FROM order_withdrawals WHERE (status = 'received') AND " . _pg_privacy_export_in('order_id', $scope['order_ids']));
        }
    }

    $cards = _pg_privacy_export_any(array(
        pg_schema_has('gift_cards', 'user_id') ? _pg_privacy_export_in('user_id', $scope['user_ids']) : '',
        _pg_privacy_export_in('recipient_email_address', $scope['emails']),
        pg_privacy_former_where('gift_cards', $scope),
        $orders ? _pg_privacy_export_in('order_id', $scope['order_ids']) : '',
    ));

    if (($cards !== '') && pg_schema_has('gift_cards', 'balance')) {
        $facts['balance'] = (int) db_value("SELECT COUNT(*) FROM gift_cards WHERE " . pg_privacy_rule_balance_where($now) . " AND " . $cards);
    }

    $bookings = _pg_privacy_export_any(array(_pg_privacy_export_in('user_id', $scope['user_ids']), _pg_privacy_export_in('email', $scope['emails']), pg_privacy_former_where('bookings', $scope), _pg_privacy_export_in('id', array_merge($scope['booking_ids'] ?? array(), $scope['merged_booking_ids'] ?? array()))));

    if (($bookings !== '') && pg_schema_has('bookings', 'start_at') && function_exists('pg_booking_erase_cancel_where')) {
        $facts['booking'] = (int) db_value("SELECT COUNT(*) FROM bookings WHERE (" . $bookings . ") AND " . pg_booking_erase_cancel_where($now));
    }

    // A person whose privacy request is open is answered first, and one whose
    // download link is live gets to take the copy, never taken by the passive
    // contacts rule (pg_privacy_erase() holds the same). An order that waits
    // for its invoice needs the contact as its buyer.
    if ($active !== null) {
        $facts['request'] = count(pg_privacy_erase_open_requests($scope));
        $facts['link'] = count(pg_privacy_erase_live_links($scope));
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
        $facts['invoice'] = count(pg_contact_orders_to_invoice($scope['contact_ids'], pg_privacy_scope_held_except('orders', $scope, 'orders.')));
        $facts['active'] = _pg_privacy_rule_active($found, $scope, (int) $active);
    }

    return $facts;
}

/**
 * The records whose time says a person did something: table, time column
 * and the condition finding the person's rows ('' when nothing finds them).
 * A queue number taken, a visit tied to the contact and a journey row
 * (newsletter, campaign click, download) write neither the contact nor an
 * order, so without them the passive contacts rule took a person who came
 * yesterday. Neither do a booking and the appointment itself, a chat on
 * the site, a WhatsApp message or a mail received and a survey answered,
 * nor a visit the team pays the customer and an invoice or a quote typed in
 * the accounting without an order, nor a letter the team wrote them, what is
 * said in their room in the Workspace, a plan somebody made about them, a
 * cart quote made for them and a wait for a product or a place. Pure.
 *
 * @param array $scope  order_ids, form_ids, contact_ids, user_ids, emails,
 *                      phones, feedback_hashes, former_<table>_ids, booking_ids,
 *                      merged_booking_ids, account_ids
 * @return array  list of array(table, time column, where), with a fourth
 *                value when the condition reads a column a site that has
 *                not been upgraded yet may lack
 */
function pg_privacy_rule_activity_checks(array $scope)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_former.php');
    $list = function ($key) use ($scope) {
        return isset($scope[$key]) ? (array) $scope[$key] : array();
    };

    $bookings = _pg_privacy_export_any(array(
        _pg_privacy_export_in('user_id', $list('user_ids')),
        _pg_privacy_export_in('email', $list('emails')),
        pg_privacy_former_where('bookings', $scope),
        // Also one a merge brought in another name: it stands on the card.
        _pg_privacy_export_in('id', array_merge($list('booking_ids'), $list('merged_booking_ids'))),
    ));

    $letters = _pg_privacy_export_any(array(
        _pg_privacy_export_in('customer_email', $list('emails')),
        pg_privacy_scope_contact_rows('ws_mail_conversations', $scope),
        pg_privacy_former_where('ws_mail_conversations', $scope),
        _pg_privacy_export_in('user_id', $list('user_ids')),
    ));

    return array(
        array('orders', 'order_date', _pg_privacy_export_in('id', $list('order_ids'))),
        array('forms', 'submitted_timestamp', _pg_privacy_export_in('id', $list('form_ids'))),
        array('waiting_tickets', 'joined_at', _pg_privacy_export_any(array(
            pg_privacy_scope_contact_rows('waiting_tickets', $scope),
            pg_privacy_former_where('waiting_tickets', $scope),
            _pg_privacy_export_in('email', $list('emails')),
            _pg_privacy_export_in('phone', $list('phones')),
        ))),
        array('lead_visits', 'started_at', pg_privacy_scope_contact_rows('lead_visits', $scope)),
        array('contact_journey', 'at', pg_privacy_scope_contact_rows('contact_journey', $scope)),
        array('bookings', 'created_at', $bookings),
        array('bookings', 'start_at', $bookings),
        array('chat_conversations', 'last_message_at', _pg_privacy_export_any(array(
            _pg_privacy_export_in('party_email', $list('emails')),
            pg_privacy_former_where('chat_conversations', $scope),
            _pg_privacy_export_in('initiator_user_id', $list('user_ids')),
        ))),
        array('whatsapp_inbox', 'received_at', _pg_privacy_export_any(array(
            _pg_privacy_export_in('from_number', $list('phones')),
            pg_privacy_scope_contact_rows('whatsapp_inbox', $scope),
            pg_privacy_former_where('whatsapp_inbox', $scope),
        ))),
        array('ws_mail_conversations', 'last_in_at', $letters),
        array('ws_mail_conversations', 'last_out_at', $letters),
        array('ws_channels', 'last_message_at', pg_privacy_scope_contact_rows('ws_channels', $scope), 'contact_id'),
        array('ws_personal_plans', 'starts_at', pg_privacy_scope_contact_rows('ws_personal_plans', $scope), 'contact_id'),
        array('cart_quotes', 'created_at', pg_privacy_scope_contact_rows('cart_quotes', $scope)),
        array('stock_notify', 'created_at', _pg_privacy_export_any(array(
            _pg_privacy_export_in('email_address', $list('emails')),
            _pg_privacy_export_in('user_id', $list('user_ids')),
        ))),
        array('feedback_responses', 'answered_at', _pg_privacy_export_any(array(
            pg_privacy_scope_contact_rows('feedback_responses', $scope),
            pg_privacy_former_where('feedback_responses', $scope),
            _pg_privacy_export_in('person_hash', $list('feedback_hashes')),
        ))),
        array('ws_events', 'ends_at', pg_privacy_scope_contact_rows('ws_events', $scope), 'contact_id'),
        array('erp_invoices', 'created_at', _pg_privacy_export_in('account_id', $list('account_ids'))),
        array('erp_quotes', 'created_at', _pg_privacy_export_in('account_id', $list('account_ids'))),
    );
}

/**
 * Whether a person did anything since the cutoff: an order, a form
 * submission, a queue number, a visit or journey row tied to their contact,
 * a booking, a message, a survey answer, a visit paid them, an invoice or a
 * quote of their current account (pg_privacy_rule_activity_checks()),
 * a sign-in, a change to their contact, a consent answer; or holds a
 * volunteer profile they have not left, or left since.
 *
 * @param array $found
 * @param array $scope
 * @param int   $cutoff
 * @return bool
 */
function _pg_privacy_rule_active(array $found, array $scope, $cutoff)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_still_running.php');

    $at = "'" . (int) $cutoff . "'";

    foreach ($found['contacts'] as $row) {
        if (((int) ($row['timestamp'] ?? 0) >= $cutoff)
            && !(pg_consent_log_ready() && db_value("SELECT 1 FROM contacts WHERE (id = '" . (int) $row['id'] . "') AND " . pg_privacy_consent_left_sql()))) {
            return true;
        }
    }

    foreach ($found['users'] as $row) {
        if ((int) ($row['user_online_timestamp'] ?? 0) >= $cutoff) {
            return true;
        }
    }

    // A table a site has not made yet is skipped.
    $checks = array();

    foreach (pg_privacy_rule_activity_checks($scope) as $check) {
        if (pg_schema_has($check[0], $check[1]) && (!isset($check[3]) || pg_schema_has($check[0], $check[3]))) {
            $checks[] = $check;
        }
    }

    if (pg_consent_log_ready()) {
        $answered = _pg_privacy_export_any(array(
            _pg_privacy_export_in('person_token', $scope['tokens']),
            _pg_privacy_export_in('user_id', $scope['user_ids']),
            pg_privacy_scope_contact_rows('consent_log', $scope),
            pg_privacy_former_where('consent_log', $scope),
        ));

        // The refusal an erasure left for the address is nothing they did
        // since, nor is the line of the upgrade or leaving the newsletter.
        $checks[] = array('consent_log', 'created_at', ($answered === '') ? '' : "(" . $answered . ") AND (source NOT IN ('erasure', 'upgrade')) AND NOT " . pg_privacy_consent_end_sql());
    }

    foreach ($checks as $check) {
        if (($check[2] !== '') && db_value("SELECT 1 FROM " . $check[0] . " WHERE (" . $check[2] . ") AND (" . $check[1] . " >= " . $at . ") LIMIT 1")) {
            return true;
        }
    }

    // A volunteer who has not left, or left within the period, is active:
    // signing up for shifts changes neither the contact nor an order.
    $volunteers = _pg_privacy_export_in('id', isset($scope['volunteer_ids']) ? $scope['volunteer_ids'] : array());

    if (($volunteers !== '') && db_value("SELECT 1 FROM volunteers WHERE (" . $volunteers . ") AND ((state <> 'left') OR (left_at >= " . $at . ")) LIMIT 1")) {
        return true;
    }

    return false;
}

/**
 * An erase scope holding only the given lists.
 *
 * @param array $lists  scope key => ids or values
 * @return array
 */
function _pg_privacy_rule_scope(array $lists)
{
    $scope = array();

    foreach (array('user_ids', 'contact_ids', 'emails', 'actors', 'tokens', 'phones', 'order_ids', 'form_ids', 'gone_form_ids', 'kept_form_ids', 'account_ids', 'conversation_ids', 'file_ids', 'return_ids', 'audit_ids', 'cell_ids', 'revision_form_ids', 'wtable_row_ids', 'wtable_bin_ids', 'wtable_added_ids', 'wtable_bin_added_ids', 'wtable_form_rows', 'request_ids', 'volunteer_ids', 'application_entry_ids', 'mail_conversation_ids') as $key) {
        $scope[$key] = isset($lists[$key]) ? (($key === 'wtable_form_rows') ? $lists[$key] : array_values($lists[$key])) : array();
    }

    return $scope;
}

/**
 * One row of a rule: whose it is, whether something holds them, and what
 * the rule does (or, in a dry run, would do) through the erase entries.
 *
 * @param string $key
 * @param int    $id      the row's id in the rule's table
 * @param int    $cutoff
 * @param int    $now
 * @param bool   $apply
 * @param stdClass|null $work  pg_privacy_erase_work(): what failed, and the
 *                             rows of this row's sections an earlier pass
 *                             has counted
 * @return array  skip (reason or ''), tables (pg_privacy_erase_run()), and
 *                wtables (pg_privacy_wtable_form_tables()) of a rule that
 *                deletes form submissions
 */
function pg_privacy_rule_one($key, $id, $cutoff, $now, $apply, $work = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

    $work = ($work !== null) ? $work : pg_privacy_erase_work();
    $id = (int) $id;
    $input = array();
    $lists = array();

    // An old site chat goes with its messages and their attachments; the
    // person it was with, and their other chats, stay.
    if ($key === 'chats') {
        $files = pg_schema_has('chat_messages', 'attachment_file_id') ? db_values("SELECT attachment_file_id FROM chat_messages WHERE (attachment_file_id > 0) AND (conversation_id = '" . $id . "')") : array();

        return array('skip' => '', 'tables' => pg_privacy_erase_run(_pg_privacy_rule_scope(array('conversation_ids' => array($id), 'file_ids' => _pg_privacy_export_ids($files))) + array('work' => $work), $apply, pg_privacy_rule_entries($key)));
    }

    // An old customer conversation goes by itself; the person, their orders
    // and what the team wrote under the card stay.
    if ($key === 'conversations') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_mail_conversations.php');
        $kind = pg_privacy_mail_conversation_kind($id);

        return array('skip' => '', 'kind' => $kind, 'tables' => pg_privacy_erase_run(_pg_privacy_rule_scope(array('mail_conversation_ids' => array($id))) + array('work' => $work), $apply, pg_privacy_rule_entries($key)));
    }

    // A closed request is the record of an answer, not a person's: nothing
    // holds it back, and only the request itself is anonymised.
    if ($key === 'requests') {
        return array('skip' => '', 'tables' => pg_privacy_erase_run(_pg_privacy_rule_scope(array('request_ids' => array($id))) + array('work' => $work), $apply, pg_privacy_rule_entries($key)));
    }

    // A volunteer who left long ago goes with their own rows only; the
    // contact, and a profile in another programme, stay.
    if ($key === 'volunteers') {
        $files = pg_schema_has('volunteer_documents', 'file_id') ? db_values("SELECT file_id FROM volunteer_documents WHERE (file_id > 0) AND (volunteer_id = '" . $id . "')") : array();

        return array('skip' => '', 'tables' => pg_privacy_erase_run(_pg_privacy_rule_scope(array('volunteer_ids' => array($id), 'file_ids' => _pg_privacy_export_ids($files))) + array('work' => $work), $apply, pg_privacy_rule_entries($key)));
    }

    // A TikTok Shop order is held back and anonymised as an Amazon one: the
    // same entries and the same holds.
    if ($key === 'tiktok_shop_orders') {
        return pg_privacy_rule_one('amazon_orders', $id, $cutoff, $now, $apply, $work);
    }

    // An Amazon order owes the shop nothing once delivered (Amazon took the
    // payment): only its own open return, a refund not settled or goods still
    // to be sent hold it.
    // Only the order's fields are anonymised; the buyer's other orders, the
    // contact and a user account (staff too) stay as they are.
    if ($key === 'amazon_orders') {
        $facts = array();
        $returns = array();

        if (pg_schema_has('order_returns', 'order_id')) {
            $returns = _pg_privacy_export_ids(db_values("SELECT id FROM order_returns WHERE order_id = '" . $id . "'"));

            if (pg_schema_has('order_returns', 'status') && function_exists('pg_return_open_statuses')) {
                $facts['open_return'] = (int) db_value("SELECT COUNT(*) FROM order_returns WHERE (order_id = '" . $id . "') AND " . _pg_privacy_export_in('status', pg_return_open_statuses()));
            }
        }

        if (pg_schema_has('orders', 'refund_status')) {
            $facts['refund'] = (int) db_value("SELECT COUNT(*) FROM orders WHERE (id = '" . $id . "') AND " . _pg_privacy_export_in('refund_status', pg_privacy_rule_refund_open_statuses()));
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_still_running.php');
        $facts['to_send'] = count(pg_privacy_marketplace_rest(pg_privacy_marketplace_orders(array($id)), $now));
        $skip = pg_privacy_rule_skip_reason($facts);

        if ($skip !== '') {
            return array('skip' => $skip, 'tables' => array());
        }

        return array('skip' => '', 'tables' => pg_privacy_erase_run(_pg_privacy_rule_scope(array('order_ids' => array($id), 'return_ids' => $returns)) + array('work' => $work), $apply, pg_privacy_rule_entries($key)));
    }

    // An order is held by its own state alone: an open one does not keep the
    // person's other orders. Only the order's fields are anonymised; the
    // contact and the account stay as they are.
    if ($key === 'orders') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_still_running.php');
        $held = pg_privacy_orders_held(array($id), $now);

        return $held ? array('skip' => $held[$id], 'tables' => array())
            : array('skip' => '', 'tables' => pg_privacy_rule_orders_run(array($id), $apply, $work));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');

    if ($key === 'contacts') {
        $input = array('contact_id' => $id);
    } elseif ($key === 'forms') {
        $row = db_item("SELECT page_id, user_id, contact_id, ip_address, submitted_timestamp FROM forms WHERE id = '" . $id . "'");
        $row = is_array($row) ? $row : array();
        $contact_id = pg_privacy_number_then($row['contact_id'] ?? 0, $row['submitted_timestamp'] ?? 0);

        if ($contact_id > 0) {
            $input = array('contact_id' => $contact_id);
        } elseif ($row) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_forms.php');
            $user_id = pg_privacy_own_form_user_id($row, pg_privacy_member_accounts(pg_privacy_own_forms_asked(array($row)), false));
            $input = ($user_id > 0) ? array('user_id' => $user_id) : $input;
        }

        // The sender's own answers under it are not other people's.
        $sender = _pg_privacy_export_ids(array($row['user_id'] ?? 0));
        $forms = pg_privacy_erase_form_scope(array($id), $sender);
        $stays = isset($forms['threads']['kept'][$id]);

        // A submission that stayed at an earlier pass has nothing left to go.
        if (isset($forms['threads']['kept'][$id]) && !pg_privacy_kept_owes($id, pg_privacy_erase_tables()['kept_forms']['fields'])) {
            return array('skip' => '', 'tables' => array());
        }

        $revision_form_ids = pg_privacy_erase_revision_form_ids($forms['form_ids'], array());
        $of_forms = _pg_privacy_export_in('form_id', $forms['form_ids']);
        $files = pg_privacy_erase_form_file_ids($of_forms, $revision_form_ids);

        if (pg_schema_has('form_signatures', 'file_id')) {
            $files = array_merge($files, db_values("SELECT file_id FROM form_signatures WHERE (file_id > 0) AND " . $of_forms));
        }

        $entries = pg_schema_has('application_entries', 'form_id') ? db_values("SELECT id FROM application_entries WHERE " . $of_forms) : array();
        unset($forms['threads']);
        $lists = $forms + array('application_entry_ids' => _pg_privacy_export_ids($entries), 'file_ids' => _pg_privacy_export_ids($files), 'revision_form_ids' => $revision_form_ids) + pg_privacy_wtable_form_scope($forms['form_ids']);
    } else {
        $row = db_item("SELECT user_id, contact_id, order_date, billing_email_address" . (pg_schema_has('orders', 'type') ? ", type" : "") . " FROM orders WHERE id = '" . $id . "'");
        $row = is_array($row) ? $row : array();
        $input = array('contact_id' => pg_privacy_number_then($row['contact_id'] ?? 0, $row['order_date'] ?? 0), 'email' => (string) ($row['billing_email_address'] ?? ''));

        if (($row['type'] ?? '') !== 'local') {
            $input['user_id'] = (int) ($row['user_id'] ?? 0);
        }

        $lists = array('order_ids' => array($id));

        if (pg_schema_has('order_returns', 'order_id')) {
            $lists['return_ids'] = _pg_privacy_export_ids(db_values("SELECT id FROM order_returns WHERE order_id = '" . $id . "'"));
        }
    }

    $found = pg_privacy_export_find($input);
    $person = pg_privacy_export_is_empty($found['person']) ? _pg_privacy_rule_scope(array()) : pg_privacy_erase_scope($found);
    // The record itself holds the rule back too when it is not told to be
    // this person's.
    $asked = $person;

    foreach (array('order_ids', 'form_ids') as $list) {
        $asked[$list] = array_values(array_unique(array_merge((array) ($person[$list] ?? array()), $lists[$list] ?? array())));
    }

    $facts = pg_privacy_rule_facts($found, $asked, $now, ($key === 'contacts') ? $cutoff : null);

    // Each renewal copies the buyer and the address of its first order,
    // however old that is, and the erasure of a contact ends what runs.
    if ($key === 'contacts') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_first_orders.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_still_running.php');
        $facts['subscription'] = pg_subscription_first_orders_running($asked['order_ids']);
        $facts += pg_privacy_running_orders($asked['order_ids'], $now) + pg_privacy_running_rights($found, $person, $now)
            + pg_privacy_running_consent($person) + pg_privacy_running_waits($person, $now) + pg_privacy_running_records($person['form_ids']);
    }

    if ($key === 'forms') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_still_running.php');
        $facts += pg_privacy_running_form($id, pg_privacy_rule_form_cutoff(pg_privacy_rules()['forms']['pages'], $row['page_id'] ?? 0, $cutoff, $now), $now, $stays);
    }

    $skip = pg_privacy_rule_skip_reason($facts);

    if ($skip !== '') {
        return array('skip' => $skip, 'tables' => array());
    }

    $scope = ($key === 'contacts') ? $person : _pg_privacy_rule_scope($lists);
    $scope['work'] = $work;
    $tables = pg_privacy_erase_run($scope, $apply, pg_privacy_rule_entries($key));
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_numbers.php');
    $of_number = pg_privacy_number_left($found);
    $left = pg_privacy_address_left() + $of_number['left'] + pg_privacy_former_left($found)['left'];

    // Nobody was asked whose the records of a shared address or number are.
    // Both are marked at once: the next contact of the run may have it too, and
    // be the only one left with it.
    if ($apply && ($key === 'contacts')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_left_behind.php');
        pg_privacy_shared_mark(array_merge(
            pg_privacy_address_marks($person['emails'], $person['meant']['own'] ?? array(), pg_privacy_address_left_by()),
            array_map('pg_privacy_number_token', $of_number['numbers']),
            pg_privacy_former_marks($found)));

        if ($work->whole) {
            pg_contact_left_behind($found['contacts']);
        }
    }

    return array('skip' => '', 'tables' => $tables, 'wtables' => $scope['wtable_form_rows']) + (($key === 'contacts') ? array('left' => $left) : array());
}

/**
 * What the orders rule does to orders nothing holds, with their returns.
 *
 * @param int[]         $ids
 * @param bool          $apply
 * @param stdClass|null $work
 * @return array  pg_privacy_erase_run()
 */
function pg_privacy_rule_orders_run(array $ids, $apply, $work)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

    $returns = pg_schema_has('order_returns', 'order_id') ? _pg_privacy_export_ids(db_values("SELECT id FROM order_returns WHERE order_id IN (" . implode(', ', array_map('intval', $ids)) . ")")) : array();

    return pg_privacy_erase_run(_pg_privacy_rule_scope(array('order_ids' => $ids, 'return_ids' => $returns)) + array('work' => $work), $apply, pg_privacy_rule_entries('orders'));
}

/**
 * The count beforehand of the orders rule: many orders at once, for as long
 * as a screen may wait. Each is asked what the nightly run asks of it
 * (pg_privacy_orders_held()), so a shop sees how many go at the first run.
 *
 * @param string   $where   the rule's candidates
 * @param array    $result  pg_privacy_rule_dry_run()'s, its counts and sample filled here
 * @param int      $now
 * @param stdClass $work
 * @return array
 */
function pg_privacy_rule_orders_count($where, array $result, $now, $work)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_still_running.php');

    $limits = pg_privacy_rules_interval_limits();
    $deadline = microtime(true) + $limits['seconds'];
    $after = 0;

    do {
        $ids = array_map('intval', (array) db_values("SELECT id FROM orders WHERE " . $where . " AND (id > " . $after . ") ORDER BY id LIMIT " . (int) $limits['orders']));
        $held = $ids ? pg_privacy_orders_held($ids, $now) : array();
        $go = array_values(array_diff($ids, array_keys($held)));

        foreach ($held as $reason) {
            $result['counts'] = pg_privacy_rule_counts_add($result['counts'], array('skip' => $reason, 'tables' => array()));
        }

        if ($go) {
            $result['counts'] = pg_privacy_rule_counts_add($result['counts'], array('skip' => '', 'tables' => pg_privacy_rule_orders_run($go, false, $work)), count($go));
            $result['sample'] = array_slice(array_merge($result['sample'], $go), 0, $limits['sample']);
        }

        $after = $ids ? end($ids) : $after;
    } while ((count($ids) === $limits['orders']) && (microtime(true) < $deadline));

    return $result;
}

/**
 * The Data table rows deleted so far, by table, with one submission's added.
 * Pure.
 *
 * @param array $deleted  table id => name, rows
 * @param array $tables   pg_privacy_wtable_form_tables()
 * @return array
 */
function pg_privacy_rule_wtables_add(array $deleted, array $tables)
{
    foreach ($tables as $id => $table) {
        if ((int) $table['deleted'] > 0) {
            $deleted[$id] = array('name' => (string) $table['name'], 'rows' => (isset($deleted[$id]) ? $deleted[$id]['rows'] : 0) + (int) $table['deleted']);
        }
    }

    return $deleted;
}

/**
 * The Site Log line of the Data table rows the rules deleted: each table's
 * name and its count, nothing of a row. Pure but for lang().
 *
 * @param array $deleted  pg_privacy_rule_wtables_add()
 * @return string  '' for none
 */
function pg_privacy_rule_wtables_line(array $deleted)
{
    if (!$deleted) {
        return '';
    }

    $parts = array();

    foreach ($deleted as $table) {
        $parts[] = $table['name'] . ': ' . pg_format_number($table['rows'], 0);
    }

    return lang(array('string' => 'general job deleted the Data table rows a flow had added for form submissions past their period: {var:1}', 'vars' => array(implode(', ', $parts))));
}

/**
 * The Site Log line of a rule whose sections did not all run to their end:
 * the sections by name and how many records of the rule wait for the next
 * pass, nobody named. Pure but for lang().
 *
 * @param string $key     the rule
 * @param array  $failed  entry => rows
 * @param int    $rows    the records left
 * @return string
 */
function pg_privacy_rule_failed_line($key, array $failed, $rows)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

    $labels = pg_privacy_erase_labels();

    return lang(array('string' => 'general job left {var:1} records past their period unfinished (retention rule: {var:2}); the next pass goes on with them. Sections that could not be erased: {var:3}', 'vars' => array(
        pg_format_number((int) $rows, 0),
        (string) ($labels[pg_privacy_rules_catalogue()[$key]['table'] ?? ''] ?? $key),
        pg_privacy_erase_section_names(array_keys($failed)),
    )));
}

/**
 * A rule's dry run: how many rows it looks at, and for the first of them
 * (pg_privacy_rule_orders_count() for the orders) what it would do and who it would skip, with a few ids to look at.
 * Nothing is written.
 *
 * @param string   $key
 * @param array    $rule  null for the stored rule
 * @param int|null $now
 * @return array  total, counts (pg_privacy_rule_counts()), sample (ids),
 *                cannot (the entries that cannot run now);
 *                the marketplace order rules also bases
 *                (pg_privacy_rule_amazon_bases()), the conversations rule
 *                its rows by ticked kind there and, under kept, what
 *                stays of them (pg_privacy_mail_conversations_kept()); the
 *                contacts rule, under kept, pg_privacy_consent_kept() and
 *                lifetime
 */
function pg_privacy_rule_dry_run($key, $rule = null, $now = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

    $now = ($now === null) ? time() : (int) $now;
    $limits = pg_privacy_rules_interval_limits();
    $rule = is_array($rule) ? $rule : (pg_privacy_rules()[$key] ?? array('period' => null));
    $result = array('total' => 0, 'counts' => pg_privacy_rule_counts(), 'sample' => array());
    $where = _pg_privacy_rule_where($key, $rule, $now);

    if ($where === '') {
        return $result;
    }

    $table = pg_privacy_rules_catalogue()[$key]['table'];
    $cutoff = pg_privacy_rule_cutoff($key, $rule['period'], $now);
    $result['total'] = (int) db_value("SELECT COUNT(*) FROM `" . $table . "` WHERE " . $where);

    if ($key === 'amazon_orders') {
        $result['bases'] = pg_privacy_rule_amazon_bases($rule, $now);
    }

    if ($key === 'tiktok_shop_orders') {
        $result['bases'] = pg_privacy_rule_amazon_bases($rule, $now, 'tiktok_shop');
    }

    if ($key === 'conversations') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_mail_conversations.php');
        $result['bases'] = pg_privacy_mail_conversation_counts($where, $rule['kinds']);
        $result['kept'] = pg_privacy_mail_conversations_kept($where);
    }

    // Neither a consent nor a membership number without an end date shows on
    // the contact when it holds them, so the card says how many stay for it.
    if ($key === 'contacts') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_still_running.php');
        $result['kept'] = pg_privacy_consent_kept($where, $limits['seconds']) + array('lifetime' => (int) db_value("SELECT COUNT(*) FROM contacts WHERE " . $where . " AND (contacts.member_id <> '') AND ((contacts.expiration_date IS NULL) OR (contacts.expiration_date = '0000-00-00'))"));
    }

    $work = pg_privacy_erase_work();

    if ($key === 'orders') {
        $result = pg_privacy_rule_orders_count($where, $result, $now, $work);
    }

    foreach (($key === 'orders') ? array() : db_values("SELECT id FROM `" . $table . "` WHERE " . $where . " ORDER BY id LIMIT " . (int) $limits['check']) as $id) {
        $one = pg_privacy_rule_one($key, $id, $cutoff, $now, false, $work);
        $result['counts'] = pg_privacy_rule_counts_add($result['counts'], $one);

        if (($one['skip'] === '') && $one['tables'] && (count($result['sample']) < $limits['sample'])) {
            $result['sample'][] = (int) $id;
        }
    }

    // The sections that cannot run now: each would leave the records it
    // stands in to the next pass.
    $result['cannot'] = $work->cannot;

    return $result;
}

/**
 * The rules pass's state (config_text privacy_rules_state): per rule the last
 * pass, and of a pass under way its start, the last id done and its counts;
 * left: the rows whose sections did not all succeed, with what is counted.
 *
 * @return array  key => last_run_at, started_at, cursor, counts, left (id =>
 *                entry => rows)
 */
function pg_privacy_rules_state()
{
    $stored = _pg_privacy_rules_read('privacy_rules_state');
    $state = array();

    foreach (array_keys(pg_privacy_rules_catalogue()) as $key) {
        $row = (isset($stored[$key]) && is_array($stored[$key])) ? $stored[$key] : array();
        $state[$key] = array(
            'last_run_at' => (int) ($row['last_run_at'] ?? 0),
            'started_at'  => (int) ($row['started_at'] ?? 0),
            'cursor'      => (int) ($row['cursor'] ?? 0),
            'counts'      => (isset($row['counts']) && is_array($row['counts'])) ? array_merge(pg_privacy_rule_counts(), $row['counts']) : pg_privacy_rule_counts(),
            'left'        => (isset($row['left']) && is_array($row['left'])) ? $row['left'] : array(),
        );
    }

    return $state;
}

/**
 * Whether the rules pass is owed: at night, a rule due.
 *
 * @param int|null $now
 * @return bool
 */
function pg_privacy_rules_due($now = null)
{
    $now = ($now === null) ? time() : (int) $now;

    if (!pg_privacy_rules_night($now) || !pg_schema_has('config_text')) {
        return false;
    }

    $rules = pg_privacy_rules();
    $state = pg_privacy_rules_state();

    foreach (array_keys(pg_privacy_rules_catalogue()) as $key) {
        if (pg_privacy_rule_due($rules[$key], $state[$key], $rules['interval'], $now)) {
            return true;
        }
    }

    return false;
}

/**
 * The nightly rules pass: each rule due goes through its rows in slices,
 * from the last id done, within its part of the time budget
 * (pg_privacy_rules_turns(), pg_privacy_rule_turn_end()); a pass that reaches its
 * end writes its audit line (pg_privacy_rule_audit_entry()) and the time.
 * The Data table rows this call deleted get one Site Log line, so do a
 * finished run's customer conversations, by kind, and a rule whose sections
 * did not all succeed; its rows stay candidates, as the section that finds
 * them runs last, and the next pass goes on with them.
 * A rule switched off or waiting for a new yes drops a pass under way.
 *
 * @param int      $seconds
 * @param int|null $now
 * @return array  key => counts of the rows done in this call
 */
function pg_privacy_rules_run($seconds = 5, $now = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

    $now = ($now === null) ? time() : (int) $now;
    $deadline = microtime(true) + max(1, (int) $seconds);
    $limits = pg_privacy_rules_interval_limits();
    $rules = pg_privacy_rules();
    $state = pg_privacy_rules_state();
    $done = array();
    $wtables = array();

    pg_contact_left_behind_batch(true);

    $catalogue = pg_privacy_rules_catalogue();
    $turns = pg_privacy_rules_turns($rules, $state, $now);

    foreach (array_keys($catalogue) as $key) {
        if ($state[$key]['started_at'] && (!$rules[$key]['on'] || !$rules[$key]['approved_at'])) {
            $state[$key] = array_merge($state[$key], array('started_at' => 0, 'cursor' => 0, 'counts' => pg_privacy_rule_counts()));
            pg_config_text_save('privacy_rules_state', json_encode($state));
        }
    }

    foreach ($turns as $turn => $key) {
        $spec = $catalogue[$key];
        $rule = $rules[$key];
        $st = $state[$key];

        if (microtime(true) >= $deadline) {
            break;
        }

        $turn_end = pg_privacy_rule_turn_end(microtime(true), $deadline, count($turns) - $turn);

        if (!$st['started_at']) {
            $st = array('last_run_at' => $st['last_run_at'], 'started_at' => $now, 'cursor' => 0, 'counts' => pg_privacy_rule_counts(), 'left' => $st['left']);
        }

        $where = _pg_privacy_rule_where($key, $rule, $now);
        $cutoff = pg_privacy_rule_cutoff($key, $rule['period'], $now);
        $done[$key] = pg_privacy_rule_counts();
        $unfinished = 0;
        $through = ($where === '');
        $moved = false;

        while (!$through && (microtime(true) < $turn_end)) {
            $ids = db_values("SELECT id FROM `" . $spec['table'] . "` WHERE (id > '" . (int) $st['cursor'] . "') AND " . $where . " ORDER BY id LIMIT " . (int) $limits['slice']);
            $through = (count($ids) < $limits['slice']);

            foreach ($ids as $id) {
                // One record a turn at least: finding them may take the turn.
                if ($moved && (microtime(true) >= $turn_end)) {
                    $through = false;
                    break;
                }

                $work = pg_privacy_erase_work(array('done' => (array) ($st['left'][(int) $id] ?? array())));
                $one = pg_privacy_rule_one($key, $id, $cutoff, $now, true, $work) + array('failed' => $work->failed);

                // Held back since: what is counted stays known.
                if ($one['skip'] === '') {
                    unset($st['left'][(int) $id]);
                }

                // The first hundred are kept: beyond them a row counts again.
                if ($work->failed && (count($st['left']) < 100)) {
                    $st['left'][(int) $id] = $work->done;
                }

                $unfinished += $work->failed ? 1 : 0;
                $st['counts'] = pg_privacy_rule_counts_add($st['counts'], $one);
                $done[$key] = pg_privacy_rule_counts_add($done[$key], $one);
                $wtables = pg_privacy_rule_wtables_add($wtables, isset($one['wtables']) ? $one['wtables'] : array());
                $st['cursor'] = (int) $id;
                $moved = true;
            }
        }

        if ($through) {
            pg_audit('run', 'privacy_rule', 0, array(), pg_privacy_rule_audit_entry($key, $rule, $st['counts']), $key);

            if (!empty($st['counts']['kinds'])) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_mail_conversations.php');
                log_activity(pg_privacy_mail_conversations_log_line($st['counts']['kinds'], pg_privacy_rules_labels()['kinds']), 'UNKNOWN');
            }

            $st = array('last_run_at' => $now, 'started_at' => 0, 'cursor' => 0, 'counts' => pg_privacy_rule_counts(), 'left' => $st['left']);
        }

        if ($unfinished) {
            log_activity(pg_privacy_rule_failed_line($key, $done[$key]['failed'], $unfinished), 'UNKNOWN');
        }

        $state[$key] = $st;
        pg_config_text_save('privacy_rules_state', json_encode($state));
    }

    pg_contact_left_behind_batch(false);

    if ($wtables) {
        log_activity(pg_privacy_rule_wtables_line($wtables), 'UNKNOWN');
    }

    return $done;
}
