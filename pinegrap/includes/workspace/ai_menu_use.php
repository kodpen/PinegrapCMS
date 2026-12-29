<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the panel's assistant is told of a menu no page draws: beside the
 * menus and menu items it reads, in the refusal of a change to such a menu's
 * items, and as one line on the card of a change the person asked for by the
 * menu's name. Whether a menu is drawn is pg_menu_use()'s
 * (includes/fn/menu_use.php). Loaded only where menus are read or changed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/menu_use.php');

// How many shared components are named in one answer.
const WS_AI_MENU_USE_COMPONENTS = 3;

/**
 * The menus of a list that no page draws. Each is asked once a request.
 *
 * @param array $menus menu id => name
 * @return array menu id => name
 */
function ws_ai_menu_use_unused(array $menus)
{
    static $drawn = array();

    $ask = array_diff_key($menus, $drawn);
    $drawn += $ask ? pg_menu_use($ask) : array();

    return array_filter($menus, function ($id) use ($drawn) {
        return !$drawn[$id];
    }, ARRAY_FILTER_USE_KEY);
}

/**
 * The shared components a visitor sees links of, for the model: those that
 * hold one of the words as a link's text, else (with $any) those with several
 * links. The address is given to a person who may open the component; another
 * is told who can.
 *
 * @param array    $viewer
 * @param string[] $words
 * @param bool     $any
 * @return array[]
 */
function ws_ai_menu_use_components($viewer, array $words, $any = true)
{
    $words = array_values(array_filter(array_map('trim', $words), 'strlen'));
    $found = $words ? pg_menu_use_link_components($words, WS_AI_MENU_USE_COMPONENTS) : array();
    $found = (!$found && $any) ? pg_menu_use_link_components(array(), WS_AI_MENU_USE_COMPONENTS) : $found;

    require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');

    return array_map(function ($component) use ($viewer) {
        $line = array('shared_component' => $component['name'], 'drawn_on_pages' => $component['pages']);

        if ($component['words']) {
            $line['link_texts'] = $component['words'];
        }

        return $line + (pg_designer_component_editable($viewer, $component['id'])
            ? array('edit_url' => URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/edit_system_style.php?component=' . $component['id'])
            : array('who_can_edit' => 'The person who asked may not open this component: a site designer or an administrator can change it. Give no address.'));
    }, $found);
}

/**
 * What the model is told to do with the components. Pure.
 *
 * @param array[] $components ws_ai_menu_use_components()
 * @return string
 */
function ws_ai_menu_use_where(array $components)
{
    return $components
        ? 'Visitors see the links of the shared components named here. No change of yours edits one from here: name the component and on how many pages it stands, and send the person to its screen by edit_url, or say who can change it.'
        : 'No shared component with links was found either: say that the menu visitors see was not found, and do not guess where it is.';
}

/**
 * Adds to menu items or menus just read which of their menus no page draws,
 * and where the links visitors see come from. Rows of drawn menus stay as
 * they are, and an answer about drawn menus alone does not change.
 *
 * @param array    $viewer
 * @param array    $answer  the tool's answer
 * @param array[]  $rows    the rows read, by reference
 * @param string   $id_key  the row's menu id: menu_id, or id for menus
 * @param string   $name_key the row's menu name
 * @param string[] $words   what was searched for
 * @return array $answer, with menus_note and seen_header when there is
 *               something to tell
 */
function ws_ai_menu_use_told($viewer, array $answer, array &$rows, $id_key, $name_key, array $words = array())
{
    $menus = array();

    foreach ($rows as $row) {
        $menus[(int) $row[$id_key]] = (string) $row[$name_key];
    }

    $unused = $menus ? ws_ai_menu_use_unused($menus) : array();

    foreach ($rows as $index => $row) {
        if (isset($unused[(int) $row[$id_key]])) {
            $rows[$index]['menu_drawn'] = 'on no page';
        }
    }

    // Words no menu item holds may be a link's of a component.
    if (!$unused && ($rows || !array_filter(array_map('trim', $words), 'strlen'))) {
        return $answer;
    }

    $components = ws_ai_menu_use_components($viewer, $words, (bool) $unused);

    if (!$unused) {
        return $components ? $answer + array('menus_note' => 'No menu item holds these words, but a link of a shared component does. ' . ws_ai_menu_use_where($components), 'seen_header' => $components) : $answer;
    }

    return $answer + array(
        'menus_note'  => 'No page draws ' . (count($unused) > 1 ? 'these menus: ' : 'this menu: ') . implode(', ', $unused) . '. Changing an item there changes nothing visitors see, so propose none unless the person named that menu itself. ' . ws_ai_menu_use_where($components),
        'seen_header' => $components,
    );
}

/**
 * read_site's menus with what ws_ai_menu_use_told() adds.
 *
 * @param array  $viewer
 * @param array  $body   menus.list or menus.get
 * @param string $query  what was searched for
 * @return array
 */
function ws_ai_menu_use_site($viewer, array $body, $query)
{
    $one = !isset($body['data']);
    $rows = $one ? array($body) : (array) $body['data'];
    $told = ws_ai_menu_use_told($viewer, array(), $rows, 'id', 'name', array((string) $query));

    return $told + ($one ? $rows[0] : array('data' => $rows) + $body);
}

/**
 * The words a person put in quotation marks. Pure.
 *
 * @param string $text
 * @return string[]
 */
function ws_ai_menu_use_quoted($text)
{
    preg_match_all('/"([^"\n]{1,100})"|“([^”\n]{1,100})”|«([^»\n]{1,100})»|‘([^’\n]{1,100})’|(?<!\pL)\'([^\'\n]{1,100})\'(?!\pL)/u', (string) $text, $found, PREG_SET_ORDER);

    return array_values(array_unique(array_filter(array_map(function ($match) { return trim((string) end($match)); }, $found), 'strlen')));
}

/**
 * Did the person name this menu itself? Its name stands in the text as it is
 * written (site-menu), in quotation marks beside the word menu, or by its
 * number (menu 12). "The site's top menu" names none, though a menu may be
 * called so: that is how the menu visitors see is spoken of. Pure.
 *
 * @param string $text
 * @param int    $id
 * @param string $name
 * @return bool
 */
function ws_ai_menu_use_named($text, $id, $name)
{
    $text = ' ' . pg_menu_use_fold(str_replace(array('’', '‘'), "'", (string) $text)) . ' ';
    $name = pg_menu_use_fold($name);
    $menu = 'menu\pL*';

    if (preg_match('/(?<![\pL\pN])menu(?:\'?\pL+)?\s*#?' . (int) $id . '(?![\pN])/u', $text)) {
        return true;
    }

    if ($name === '') {
        return false;
    }

    $exact = preg_quote($name, '/');
    $edge = '(?<![\pL\pN_-])';
    $end = '(?![\pL\pN_-])';

    // A name with a dash is no word of a sentence.
    if (preg_match('/[-_]/', $name)) {
        return (bool) preg_match('/' . $edge . $exact . $end . '/u', $text)
            || (!ws_ai_menu_use_general($name) && preg_match('/' . $edge . preg_replace('/(?:\\\\?-|_)/', '[\s_-]', $exact) . $end . '/u', $text));
    }

    $said = '["“”«»\']' . $exact . '["“”«»\']';
    $said = ws_ai_menu_use_general($name) ? $said : '(?:' . $said . '|' . $edge . $exact . $end . ')';

    return (bool) preg_match('/' . $said . '(?:\'?\pL+)?\s+' . $menu . '|' . $edge . $menu . '\s+' . $said . '/u', $text);
}

/**
 * Is a menu's name made only of the words any site's menu is spoken of with?
 * Pure.
 *
 * @param string $name pg_menu_use_fold()
 * @return bool
 */
function ws_ai_menu_use_general($name)
{
    return !array_diff(preg_split('/[\s_-]+/', $name, -1, PREG_SPLIT_NO_EMPTY),
        array('site', 'web', 'menu', 'menusu', 'top', 'main', 'header', 'footer', 'bottom', 'nav', 'navbar', 'navigation', 'primary', 'secondary', 'mobile', 'side', 'left', 'right', 'ust', 'alt', 'ana', 'yan', 'sol', 'sag', 'mobil', 'gezinme', '1', '2', '3'));
}

/**
 * Why no card is made for an item of a menu no page draws: the person asked
 * for the menu visitors see, and did not name this one.
 *
 * @param array  $row    ws_ai_requests
 * @param array  $state  the conversation: request
 * @param string $action
 * @param int    $id     the item, 0 for a new one
 * @param string $field
 * @param mixed  $value
 * @return string '' when the card may be made
 */
function ws_ai_menu_use_refusal($row, $state, $action, $id, $field, $value)
{
    // A new item names its menu; its other fields are asked nothing.
    if (($action === 'create') && ($field !== 'menu_id')) {
        return '';
    }

    $menu = ws_ai_menu_use_menu($action, $id, array('menu_id' => $value));

    if (!$menu || !ws_ai_menu_use_unused(array((int) $menu['id'] => (string) $menu['name']))) {
        return '';
    }

    $viewer = ws_ai_viewer((int) ($row['requested_by'] ?? 0));
    $request = ws_talk_person_words((string) ($state['request'] ?? ''));

    if ((trim($request) === '') && ((int) ($row['task_id'] ?? 0) > 0)) {
        $task = db_item("SELECT title, description FROM ws_tasks WHERE id = '" . (int) $row['task_id'] . "' AND " . ws_task_live_sql());
        $request = is_array($task) ? $task['title'] . "\n" . $task['description'] : '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_request_asks.php');

    foreach (array_merge(array($request), $viewer ? ws_ai_lines_before($row, $viewer) : array()) as $line) {
        if (ws_ai_menu_use_named($line, (int) $menu['id'], (string) $menu['name'])) {
            return '';
        }
    }

    $components = $viewer ? ws_ai_menu_use_components($viewer, array_merge(ws_ai_menu_use_quoted($request), array((string) ($menu['item'] ?? '')))) : array();

    return 'No page draws the menu ' . $menu['name'] . ', so this change would change nothing visitors see, and no card was made. Do not say it is done. ' . ws_ai_menu_use_where($components)
        . ($components ? ' ' . json_encode($components, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '')
        . ' If the person wants this unused menu changed all the same, they name it: "' . $menu['name'] . '" menu.';
}

/**
 * The menu a change of a menu item is about.
 *
 * @param string $action
 * @param int    $id     the item
 * @param array  $values menu_id of a new item
 * @return array|null id, name, item (the item's name, for one that is there)
 */
function ws_ai_menu_use_menu($action, $id, array $values)
{
    $menu = ($action === 'create')
        ? (is_scalar($values['menu_id'] ?? null) && ((int) $values['menu_id'] > 0) ? db_item("SELECT id, name FROM menus WHERE id = '" . (int) $values['menu_id'] . "'") : null)
        : db_item("SELECT m.id, m.name, mi.name AS item FROM menu_items mi JOIN menus m ON m.id = mi.menu_id WHERE mi.id = '" . (int) $id . "'");

    return is_array($menu) ? $menu : null;
}

/**
 * That the items under a menu item go with it, by their names, the first ten
 * and how many more. Pure.
 *
 * @param string[] $names
 * @return string
 */
function ws_ai_menu_use_under_said(array $names)
{
    if (!$names) {
        return '';
    }

    $more = count($names) - 10;
    $told = implode(', ', array_slice($names, 0, 10));

    return ($more > 0)
        ? lang(array('string' => 'The items under it are deleted too: {var:1} and {var:2} more.', 'vars' => array($told, $more)))
        : lang(array('string' => 'The items under it are deleted too: {var:1}.', 'vars' => array($told)));
}

/**
 * The names of the items a delete takes with a menu item, those of its own
 * menu under it at any depth.
 *
 * @param int $id
 * @return string[]
 */
function ws_ai_menu_use_under($id)
{
    $parents = array();
    $names = array();

    foreach ((array) db_items("SELECT id, parent_id, name FROM menu_items
        WHERE menu_id = (SELECT menu_id FROM menu_items WHERE id = '" . (int) $id . "') ORDER BY sort_order, id") as $item) {
        $parents[(int) $item['id']] = (int) $item['parent_id'];
        $names[(int) $item['id']] = (string) $item['name'];
    }

    $under = array_diff(ws_ai_content_menu_branch($parents, $id), array((int) $id));

    return array_map(function ($item) use ($names) { return $names[$item]; }, array_values($under));
}

/**
 * The lines of a waiting menu item card: that no page draws its menu, and
 * the items a delete takes with it.
 *
 * @param string $action
 * @param int    $id
 * @param array  $values
 * @return string
 */
function ws_ai_menu_use_card_line($action, $id, array $values)
{
    $menu = ws_ai_menu_use_menu($action, $id, $values);
    $unused = ($menu && ws_ai_menu_use_unused(array((int) $menu['id'] => (string) $menu['name']))) ? lang('No page draws this menu.') : '';

    return trim($unused . ' ' . ((($action === 'delete') && $menu) ? ws_ai_menu_use_under_said(ws_ai_menu_use_under($id)) : ''));
}
