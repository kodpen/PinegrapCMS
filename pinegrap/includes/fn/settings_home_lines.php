<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The one-line texts that lead from the card a person looks at first to the
 * place a setting is kept: the ERP's period lock and cost rates, the API's
 * allowed browser origins, and the Workspace's working calendar from the
 * lists that hold days off of their own. The setting stays where it is; only
 * the way there is drawn, and only for a person who may open that place.
 *
 * Loaded where it is needed, never by functions.php.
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
 * Whether a person may open a setting's home, from the facts of the site.
 * Asks what the place itself asks. Pure.
 *
 * @param string $home  period_lock, cost_rates, browser_origins or
 *                      working_calendar
 * @param array  $user  the row validate_user() returned
 * @param array  $facts pg_settings_home_facts()
 * @return bool
 */
function pg_settings_home_open($home, $user, array $facts)
{
    if (!is_array($user) || !isset($user['role'])) {
        return false;
    }

    $role = (int) $user['role'];
    $manager = ($role < 3);
    $readonly = !$manager && !empty($user['manage_erp_readonly']);

    switch ($home) {
        case 'period_lock':
            return !empty($facts['erp']) && ($manager || (!empty($user['manage_erp']) && !empty($user['manage_erp_settings']) && !$readonly));

        case 'cost_rates':
            return !empty($facts['erp']) && !empty($facts['order_profit']) && ($manager || !empty($user['manage_erp']));

        case 'browser_origins':
            return ($role <= 1);

        case 'working_calendar':
            return !empty($facts['calendar']);
    }

    return false;
}

/**
 * What pg_settings_home_open() needs to know of the site for one home; only
 * that home's facts are read.
 *
 * @param string $home
 * @param array  $user
 * @return array
 */
function pg_settings_home_facts($home, $user)
{
    if ($home === 'browser_origins') {
        return array();
    }

    if ($home === 'working_calendar') {
        // Defines PG_SETTINGS_MENU and loads the registry that holds the gate.
        pg_settings_link('workspace_team');

        if (!pg_settings_may_open('workspace_team', $user)) {
            return array('calendar' => false);
        }

        // The gate reads the rights alone; whether the card is drawn is asked
        // of the calendar's own columns.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/workdays.php');

        return array('calendar' => ws_workdays_ready());
    }

    $facts = array('erp' => defined('ERP_ENABLED') && ERP_ENABLED);

    if (($home === 'cost_rates') && $facts['erp']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');
        $facts['order_profit'] = erp_order_profit_ready();
    }

    return $facts;
}

/**
 * The address of a setting's home, with the anchor of its card or field.
 *
 * @param string $home
 * @return string
 */
function pg_settings_home_url($home)
{
    if ($home === 'working_calendar') {
        return pg_settings_link('workspace_team', 'pgset-ws-calendar');
    }

    $screens = array(
        'period_lock' => 'erp_accountant.php?tab=settings&row=lock#lock_date',
        'cost_rates' => 'erp_profitability.php#erp_profitability_settings',
        'browser_origins' => 'api_settings.php#api_cors',
    );

    return $screens[$home];
}

/**
 * The line that leads to a setting's home, as HTML; '' for a person who may
 * not open that place.
 *
 * @param string     $home
 * @param string     $text  the words, already translated, with {link} where
 *                          the link stands
 * @param string     $name  the link's words, already translated
 * @param array      $user  the row validate_user() returned
 * @param array|null $facts pg_settings_home_facts(), read when not given
 * @return string HTML
 */
function pg_settings_home_line($home, $text, $name, $user, $facts = null)
{
    if (!pg_settings_home_open($home, $user, is_array($facts) ? $facts : pg_settings_home_facts($home, $user))) {
        return '';
    }

    return '<p class="pg-field-help mt-3 mb-0" data-pg-settings-home="' . h($home) . '">'
        . str_replace('{link}', '<a href="' . h(pg_settings_home_url($home)) . '">' . h($name) . '</a>', h($text)) . '</p>';
}

/**
 * The line of a list that holds days off of its own, leading to the working
 * calendar. None of these lists reads that calendar, and the line says so.
 *
 * @param array      $user
 * @param string     $list  'list' for days a person types, 'check' for the
 *                          delivery check's fixed Monday to Friday
 * @param array|null $facts pg_settings_home_facts(), read when not given
 * @return string HTML
 */
function pg_settings_calendar_line($user, $list = 'list', $facts = null)
{
    $text = ($list === 'check')
        ? lang(array('string' => 'Working days are Monday to Friday here. The company\'s holidays are kept in the {var:1}, which this check does not read.', 'vars' => array('{link}')))
        : lang(array('string' => 'The company\'s holidays are kept in the {var:1}. This list does not read them, so add them here too.', 'vars' => array('{link}')));

    return pg_settings_home_line('working_calendar', $text, lang('Working calendar'), $user, $facts);
}
