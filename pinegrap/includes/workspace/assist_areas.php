<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the areas of an assistant's job (the "Complete with an
 * assistant" flow box, flow_assist_box.php): the rows of its Permissions
 * tab. An area groups kinds of change of the change catalogue
 * (ws_change_types()) under one level: off, read, propose or apply. The box
 * keeps a level for each area, what an area is narrowed to (forms, a page
 * folder, languages) and its own "Do not touch" records; the job's gate
 * (ws_assist_gate(), assist_jobs.php) decides from them with the actor's
 * rights and the site's settings (assist_site.php).
 *
 * An area is listed once its tool and change kinds exist ("ready"); a kind
 * in no ready area is read with the actor's right and never changed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The form creating area's kind and tool.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_form_new.php');

// The translations area's kinds, tool and filter.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_translation.php');

// The page text and review date areas' kinds and tool.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_page_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_review.php');

// The comments and redirects areas' kinds and the site upkeep sources.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_upkeep.php');

// New records and products, and the instruction's checklist.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_record_new.php');

// The new page area's kinds, tool and drawer.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_page_new.php');

/** Forms one area may be narrowed to, languages too. */
define('WS_ASSIST_SCOPE_FORMS_MAX', 50);
define('WS_ASSIST_SCOPE_LANGUAGES_MAX', 20);

/** The box's own "Do not touch" records at most. */
define('WS_ASSIST_NEVER_MAX', 50);

/**
 * The levels, lowest first. Pure.
 *
 * @return string[]
 */
function ws_assist_levels()
{
    return array('off', 'read', 'propose', 'apply');
}

/**
 * The levels the Permissions tab offers. Pure.
 *
 * @return string[]
 */
function ws_assist_levels_offered()
{
    return ws_assist_levels();
}

/**
 * The lower of two levels; an unknown one counts as off. Pure.
 *
 * @param string $a
 * @param string $b
 * @return string
 */
function ws_assist_level_min($a, $b)
{
    $levels = ws_assist_levels();
    $a = array_search((string) $a, $levels, true);
    $b = array_search((string) $b, $levels, true);

    return $levels[min(($a === false) ? 0 : $a, ($b === false) ? 0 : $b)];
}

/**
 * The areas without their words: the kinds of change each holds with the
 * actions a job may propose of them (a deletion never yet), whether it is
 * ready and what it is narrowed by (forms, folder, languages, '' for
 * nothing). In the tab's order. Pure.
 *
 * @return array key => kinds (type => actions), ready, narrow
 */
function ws_assist_area_rows()
{
    $area = function ($kinds, $ready, $narrow = '') {
        return array('kinds' => $kinds, 'ready' => $ready, 'narrow' => $narrow);
    };

    return array(
        'page_info'    => $area(array('page' => array('update')), true, 'folder'),
        'page_text'    => $area(array('page_text' => array('update')), true, 'folder'),
        // The page tools' proposals (assist_design.php): they are no change of
        // the catalogue, so it holds no kind.
        'page_design'  => $area(array(), true, 'folder'),
        'page_new'     => $area(array('page_new' => array('create'), 'page_publish' => array('update')), true, 'folder'),
        'records'      => $area(array('form' => array('update'), 'record_new' => array('create')), true, 'forms'),
        'form_new'     => $area(array('form_new' => array('create')), true),
        'translations' => $area(array('translation' => array('update'), 'record_translation' => array('update')), true, 'languages'),
        'comments'     => $area(array('comment' => array('update')), true),
        'redirects'    => $area(array('redirect' => array('update')), true),
        'files'        => $area(array('file' => array('update', 'create')), true),
        // Pictures and canvas designs a job makes (assist_making.php): a file
        // and no change of a record, so it holds no kind.
        'makes'        => $area(array(), true),
        'products'     => $area(array(
            'product'       => array('update'),
            'product_new'   => array('create'),
            'stock'         => array('update'),
            'product_group' => array('update', 'add', 'remove'),
            'variant_set'   => array(),
            'offer'         => array('update'),
        ), true),
        'review_dates' => $area(array('review_date' => array('update'), 'record_review_date' => array('update')), true),
        'workspace'    => $area(array(
            'task'           => array('update'),
            'task_note'      => array('create'),
            'task_file'      => array('create'),
            'note'           => array('create'),
            'calendar_event' => array('update', 'create'),
        ), true),
    );
}

/**
 * The areas with their label and help line, as the tab shows them. Pure but
 * for the words.
 *
 * @return array key => key, label, help, kinds, ready, narrow
 */
function ws_assist_areas()
{
    $words = array(
        'page_info'    => array(lang('Page information'), lang('title, description, search')),
        'page_text'    => array(lang('Page text'), lang('the words in the visual designer')),
        'page_design'  => array(lang('Page design'), lang('layout, sections and look in the visual designer')),
        'page_new'     => array(lang('New page'), lang('always opened as a draft')),
        'records'      => array(lang('Blog and collection records'), lang('update, new record')),
        'form_new'     => array(lang('Creating forms and fields'), ''),
        'translations' => array(lang('Translations'), ''),
        'comments'     => array(lang('Comments'), lang('answer, publish, hide')),
        'redirects'    => array(lang('Redirects'), ''),
        'files'        => array(lang('Files'), ''),
        'makes'        => array(lang('Pictures and designs'), lang('kept in the box\'s folder')),
        'products'     => array(lang('Products and stock'), ''),
        'review_dates' => array(lang('Review dates'), ''),
        'workspace'    => array(lang('Workspace'), lang('task, note, calendar event')),
    );
    $out = array();

    foreach (ws_assist_area_rows() as $key => $row) {
        $out[$key] = array('key' => $key, 'label' => $words[$key][0], 'help' => $words[$key][1]) + $row;
    }

    return $out;
}

/**
 * The area a kind of change belongs to: for read, the area that holds the
 * kind; for another action, the area that lets a job propose it. '' for
 * none. Pure.
 *
 * @param string $type
 * @param string $action read, update, create...
 * @return string
 */
function ws_assist_area_of($type, $action)
{
    foreach (ws_assist_area_rows() as $key => $row) {
        if (!isset($row['kinds'][(string) $type])) {
            continue;
        }

        // A deletion belongs to the area that holds its kind: it is offered
        // only where the catalogue has it and the box allows tier 3.
        if (in_array((string) $action, array('read', 'delete'), true) || in_array((string) $action, $row['kinds'][(string) $type], true)) {
            return $key;
        }
    }

    return '';
}

/**
 * The levels an area is offered at: the area "Pictures and designs" is Off
 * or Makes (kept as propose: what it makes changes nothing on the site),
 * "Page design" is proposed at most, the others take every level. Pure.
 *
 * @param string $key
 * @return string[]
 */
function ws_assist_area_levels($key)
{
    $levels = array('makes' => array('off', 'propose'), 'page_design' => array('off', 'read', 'propose'));

    return $levels[(string) $key] ?? ws_assist_levels_offered();
}

/**
 * A level as its area keeps it: "Pictures and designs" has nothing to read,
 * so Reads is off there and Applies is Makes; "Page design" waits for a
 * person, so Applies is Proposes. Pure.
 *
 * @param string $key
 * @param string $level
 * @return string
 */
function ws_assist_area_level_kept($key, $level)
{
    if ((string) $key === 'page_design') {
        return ((string) $level === 'apply') ? 'propose' : (string) $level;
    }

    if ((string) $key !== 'makes') {
        return (string) $level;
    }

    return in_array((string) $level, array('propose', 'apply'), true) ? 'propose' : 'off';
}

/**
 * The level of each area in a box saved before the Permissions tab: page
 * information and records proposed, as the first gate did, and
 * translations, page text, page design, comments, a new page and pictures
 * and designs too, so such a box still reads as "Content editor"; the rest read.
 * A new page is made only once its template page is chosen. Pure.
 *
 * @return array key => level
 */
function ws_assist_area_defaults()
{
    $out = array();

    foreach (array_keys(ws_assist_area_rows()) as $key) {
        $out[$key] = in_array($key, array('page_info', 'page_text', 'page_design', 'page_new', 'records', 'translations', 'comments', 'makes'), true) ? 'propose' : 'read';
    }

    return $out;
}

/**
 * The presets, in the tab's order. Pure.
 *
 * @return string[]
 */
function ws_assist_preset_keys()
{
    return array('reads', 'editor', 'full');
}

/**
 * The levels a preset sets: "Reads only" reads every area but the
 * late ones, which are off; "Content editor" proposes in the page and record areas,
 * translations and comments, makes pictures and designs and reads the
 * rest; "Full" gives every area the highest level offered, no
 * more than the site's highest. Pure.
 *
 * @param string $preset  reads, editor or full
 * @param string $ceiling the site's highest level (ws_assist_site_settings())
 * @return array key => level, empty for an unknown preset
 */
function ws_assist_preset_levels($preset, $ceiling)
{
    $offered = ws_assist_levels_offered();
    $top = ws_assist_level_min(end($offered), (string) $ceiling);
    $out = array();

    foreach (array_keys(ws_assist_area_rows()) as $key) {
        switch ((string) $preset) {
            case 'reads':
                $out[$key] = in_array($key, ws_assist_areas_late(), true) ? 'off' : 'read';
                break;

            case 'editor':
                $writes = in_array($key, array('page_info', 'page_text', 'page_design', 'page_new', 'records', 'translations', 'comments', 'makes'), true);
                $out[$key] = ws_assist_level_min($writes ? 'propose' : 'read', $top);
                break;

            case 'full':
                $out[$key] = $top;
                break;

            default:
                return array();
        }

        $out[$key] = ws_assist_area_level_kept($key, $out[$key]);
    }

    return $out;
}

/**
 * The preset a box's levels match on the ready areas, custom for none.
 * Pure.
 *
 * @param array  $areas   ws_assist_areas_normalize()
 * @param string $ceiling
 * @return string reads, editor, full or custom
 */
function ws_assist_preset_of($areas, $ceiling)
{
    foreach (ws_assist_preset_keys() as $preset) {
        $levels = ws_assist_preset_levels($preset, $ceiling);
        $same = true;

        foreach (ws_assist_area_rows() as $key => $row) {
            if ($row['ready'] && (($areas[$key] ?? '') !== $levels[$key])) {
                $same = false;
                break;
            }
        }

        if ($same) {
            return $preset;
        }
    }

    return 'custom';
}

/**
 * A preset's name. Pure but for the words.
 *
 * @param string $preset ws_assist_preset_of()
 * @return string
 */
function ws_assist_preset_label($preset)
{
    $labels = array(
        'reads'  => lang('Reads only'),
        'editor' => lang('Content editor'),
        'full'   => lang('Full access'),
    );

    return $labels[(string) $preset] ?? lang('Custom');
}

/**
 * The areas added after the Permissions tab: a box saved before one of them
 * has no level for it. Pure.
 *
 * @return string[]
 */
function ws_assist_areas_late()
{
    return array('makes', 'page_design');
}

/**
 * Every set of levels a preset gives at any of the site's highest levels,
 * each once: what a box saved before an area is held against, here and on
 * the Permissions tab. Pure.
 *
 * @return array[] area => level
 */
function ws_assist_area_maps()
{
    $out = array();

    foreach (ws_assist_preset_keys() as $preset) {
        foreach (array('apply', 'propose', 'read') as $ceiling) {
            $levels = ws_assist_preset_levels($preset, $ceiling);

            if (!in_array($levels, $out, true)) {
                $out[] = $levels;
            }
        }
    }

    return $out;
}

/**
 * The levels of the late areas a box lacks. It keeps what its preset means
 * now; a box of its own levels has them off. The site's highest level at the
 * save is not known here, so a box fits a preset at any of them. Pure.
 *
 * @param array    $areas   the box's levels, of every area it has one for
 * @param string[] $missing the late areas it lacks
 * @return array key => level
 */
function ws_assist_areas_before($areas, $missing)
{
    $missing = array_fill_keys((array) $missing, 'off');
    $areas = array_diff_key((array) $areas, $missing);

    foreach (ws_assist_area_maps() as $levels) {
        if (array_diff_key($levels, $missing) == $areas) {
            return array_intersect_key($levels, $missing);
        }
    }

    return $missing;
}

/**
 * The level of every area as the box keeps them: a missing area, or one of
 * an unknown level, takes its default; a late one what the box's preset
 * means (ws_assist_areas_before()). Pure.
 *
 * @param mixed $areas key => level
 * @return array key => level
 */
function ws_assist_areas_normalize($areas)
{
    $out = ws_assist_area_defaults();
    $missing = array();

    if (!is_array($areas)) {
        return $out;
    }

    foreach ($out as $key => $level) {
        if (isset($areas[$key]) && is_string($areas[$key]) && in_array($areas[$key], ws_assist_levels(), true)) {
            $out[$key] = ws_assist_area_level_kept($key, $areas[$key]);
        } elseif (in_array($key, ws_assist_areas_late(), true)) {
            $missing[] = $key;
        }
    }

    return $missing ? array_merge($out, ws_assist_areas_before($out, $missing)) : $out;
}

/**
 * What each area is narrowed to, as the box keeps it: forms (custom form
 * page ids) for records, a page folder for the page areas, languages for
 * translations; an area narrowed to nothing is left out. Pure.
 *
 * @param mixed $scope key => {forms, folder, languages}
 * @return array key => forms | folder | languages
 */
function ws_assist_scope_normalize($scope)
{
    $out = array();

    if (!is_array($scope)) {
        return $out;
    }

    $number = function ($value) {
        return (is_int($value) || (is_string($value) && preg_match('/^[1-9][0-9]{0,9}$/', $value))) ? max(0, (int) $value) : 0;
    };

    foreach (ws_assist_area_rows() as $key => $row) {
        $area = (isset($scope[$key]) && is_array($scope[$key])) ? $scope[$key] : null;

        if (!$area || ($row['narrow'] === '')) {
            continue;
        }

        if ($row['narrow'] === 'folder') {
            $folder = $number($area['folder'] ?? 0);

            if ($folder > 0) {
                $out[$key] = array('folder' => $folder);
            }

            continue;
        }

        $list = array();

        foreach ((is_array($area[$row['narrow']] ?? null) ? $area[$row['narrow']] : array()) as $value) {
            if ($row['narrow'] === 'forms') {
                $value = $number($value);
                $value = ($value > 0) ? $value : null;
            } else {
                $value = (is_string($value) && preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/i', $value)) ? strtolower($value) : null;
            }

            if (($value !== null) && !in_array($value, $list, true)) {
                $list[] = $value;
            }
        }

        $list = array_slice($list, 0, ($row['narrow'] === 'forms') ? WS_ASSIST_SCOPE_FORMS_MAX : WS_ASSIST_SCOPE_LANGUAGES_MAX);

        if (!empty($list)) {
            $out[$key] = array($row['narrow'] => $list);
        }
    }

    return $out;
}

/**
 * The box's own "Do not touch" records: {type, id, label}, each once.
 * Pure.
 *
 * @param mixed $never
 * @return array[]
 */
function ws_assist_never_normalize($never)
{
    $out = array();
    $seen = array();

    foreach (is_array($never) ? $never : array() as $entry) {
        if (!is_array($entry) || !is_string($entry['type'] ?? null) || !preg_match('/^[a-z][a-z_]{0,19}$/', $entry['type'])) {
            continue;
        }

        $id = $entry['id'] ?? 0;
        $id = (is_int($id) || (is_string($id) && preg_match('/^[1-9][0-9]{0,9}$/', $id))) ? (int) $id : 0;

        if (($id <= 0) || isset($seen[$entry['type'] . ':' . $id])) {
            continue;
        }

        $seen[$entry['type'] . ':' . $id] = true;
        $label = is_string($entry['label'] ?? null) ? trim(mb_substr(preg_replace('/\s+/u', ' ', $entry['label']), 0, 120)) : '';
        $out[] = array('type' => $entry['type'], 'id' => $id, 'label' => $label);

        if (count($out) >= WS_ASSIST_NEVER_MAX) {
            break;
        }
    }

    return $out;
}

/**
 * The kind of the record a change counts for in "Do not touch": the one its
 * kind's tag names (ws_change_types()), as the change's id is that record's:
 * a publication is its page's, a stock change its product's. A kind without
 * a tag (a comment, a redirect) is a record of its own. Pure.
 *
 * @param string      $type
 * @param string|null $tag  the kind's tag, read from ws_change_types() when not given
 * @return string
 */
function ws_assist_never_type($type, $tag = null)
{
    $type = (string) $type;

    // A translation is its page's or record's (assist_translation.php).
    $item = function_exists('ws_assist_item_type') ? ws_assist_item_type($type) : $type;

    if ($item !== $type) {
        return $item;
    }

    $tag = ($tag === null) ? (string) (ws_change_types()[$type]['tag'] ?? '') : (string) $tag;

    return ($tag !== '') ? $tag : $type;
}

/**
 * Is the record a change is made to in a "Do not touch" list
 * (ws_assist_never_type())? Pure.
 *
 * @param array  $never [{type, id}], the site's and the box's
 * @param string $type
 * @param int    $id
 * @return bool
 */
function ws_assist_never_has($never, $type, $id)
{
    $type = ws_assist_never_type($type);

    foreach ((array) $never as $entry) {
        if (is_array($entry) && ((string) ($entry['type'] ?? '') === $type) && ((int) ($entry['id'] ?? 0) === (int) $id) && ((int) $id > 0)) {
            return true;
        }
    }

    return false;
}

/**
 * The gate's answer from what is known of a record, each line only
 * lowering the one before it. Pure.
 *
 * 1. The actor cannot read it: off; cannot change it: read at most.
 * 2. It is in "Do not touch": read at most.
 * 3. The level of its area in the box: the area of the kind for reading
 *    (off hides the kind), the area of the action for a change (a kind or
 *    action in no ready area is read only).
 * 4. Outside what the area is narrowed to: read at most.
 * 5. The site's highest level.
 * 6. A change of tier 3 (a deletion, a money field, an order's status) is
 *    read only unless the box's "Changes that cannot be undone" is on, and
 *    proposed unless the site's is on too.
 * 7. Publishing is proposed at most unless the box's "May publish" is on;
 *    what only a person applies (a new product put on sale) always is.
 * 8. Outside "Hours changes may be applied": proposed at most.
 *
 * @param array $facts may_read, may_change, never (bool), kind_level,
 *                     action_level, inside (bool), ceiling, action, tier
 *                     (int; not given: 3 for a deletion, else 2),
 *                     tier3_box, tier3_site, hours_open (bool; not given:
 *                     open), publishes, may_publish, person (bool)
 * @return string off | read | propose | apply
 */
function ws_assist_gate_answer($facts)
{
    if (empty($facts['may_read']) || (($facts['kind_level'] ?? 'off') === 'off')) {
        return 'off';
    }

    if ((string) ($facts['action'] ?? 'read') === 'read') {
        return 'read';
    }

    $level = empty($facts['may_change']) ? 'read' : 'apply';

    if (!empty($facts['never'])) {
        $level = ws_assist_level_min($level, 'read');
    }

    $level = ws_assist_level_min($level, (string) ($facts['action_level'] ?? 'read'));

    if (empty($facts['inside'])) {
        $level = ws_assist_level_min($level, 'read');
    }

    $level = ws_assist_level_min($level, (string) ($facts['ceiling'] ?? 'read'));

    // A deletion is tier 3 whoever forgets to say so.
    $tier = isset($facts['tier']) ? (int) $facts['tier'] : ((($facts['action'] ?? '') === 'delete') ? WS_TIER_IRREVERSIBLE : WS_TIER_REVERSIBLE);

    if ($tier >= WS_TIER_IRREVERSIBLE) {
        $level = ws_assist_level_min($level, empty($facts['tier3_box']) ? 'read' : (empty($facts['tier3_site']) ? 'propose' : 'apply'));
    }

    // Line seven: publishing waits for a person unless "May publish" is on.
    if (!empty($facts['publishes']) && empty($facts['may_publish'])) {
        $level = ws_assist_level_min($level, 'propose');
    }

    // And what only a person applies, whatever the box allows.
    if (!empty($facts['person'])) {
        $level = ws_assist_level_min($level, 'propose');
    }

    // Line eight: outside the box's hours a change waits as a proposal.
    if (array_key_exists('hours_open', $facts) && empty($facts['hours_open'])) {
        $level = ws_assist_level_min($level, 'propose');
    }

    return $level;
}

/**
 * The tier of a job's change for the gate's line six: 3 for a deletion or
 * an invoice, a kind of ws_change_tier3_types(), a money field, a field its
 * kind lists under tier3 (a page's address and folder), a field of
 * ws_change_tier3_fields() (an order's status or cancellation reason, a
 * stock count, a submission's status) and a new submission, which is made
 * complete, the same map ws_change_tier() reads; else 2. Unlike
 * ws_change_tier() a field the catalogue does not know (or a create-only
 * one) is not raised: the catalogue refuses it on its own. Pure but for
 * the catalogue.
 *
 * @param string     $type
 * @param string     $action
 * @param string[]   $fields the names of the fields it writes
 * @param array|null $types  ws_change_types()
 * @return int
 */
function ws_assist_change_tier($type, $action, $fields = array(), $types = null)
{
    if (in_array((string) $action, array('delete', 'invoice', 'ship', 'reply', 'contact', 'edocument', 'waybill', 'unbill', 'return_inv', 'label', 'email', 'paid', 'credit', 'refund'), true) || in_array((string) $type, ws_change_tier3_types(), true)
        || (((string) $type === 'form') && ((string) $action === 'create'))) {
        return WS_TIER_IRREVERSIBLE;
    }

    $types = ($types === null) ? ws_change_types() : $types;
    $kind = $types[(string) $type] ?? array();

    foreach ((array) $fields as $field) {
        $spec = $kind['fields'][(string) $field] ?? ($kind['create'][(string) $field] ?? null);

        // A field its kind marks as reaching past the record (a page's
        // address: visitors' links; its folder: who may open it), as
        // ws_change_tier() reads it.
        if ((is_array($spec) && in_array((string) ($spec[0] ?? ''), ws_change_money_kinds(), true))
            || in_array((string) $field, (array) ($kind['tier3'] ?? array()), true)
            || in_array((string) $field, ws_change_tier3_fields()[(string) $type] ?? array(), true)) {
            return WS_TIER_IRREVERSIBLE;
        }
    }

    return WS_TIER_REVERSIBLE;
}

/**
 * The level a box gives a kind or an action: its area's, read for a kind
 * or action in no ready area (an off area still hides the kind). Pure.
 *
 * @param array  $areas  ws_assist_areas_normalize()
 * @param string $type
 * @param string $action
 * @return string
 */
function ws_assist_area_level($areas, $type, $action)
{
    $key = ws_assist_area_of($type, $action);
    $rows = ws_assist_area_rows();

    if ($key === '') {
        return 'read';
    }

    $level = (string) ($areas[$key] ?? 'read');

    if (!$rows[$key]['ready']) {
        return ($level === 'off') ? 'off' : 'read';
    }

    return $level;
}

/**
 * Is a record inside what its area is narrowed to? Records by their form,
 * pages by their folder and the folders below it. Pure over the record's
 * facts.
 *
 * @param array $narrowed ws_assist_scope_normalize() of the area, or null
 * @param array $record   form (custom form page id), folder, folders (the
 *                        narrowed folder and those below it), languages
 *                        (the codes a translation writes)
 * @return bool
 */
function ws_assist_scope_inside($narrowed, $record)
{
    if (!is_array($narrowed) || empty($narrowed)) {
        return true;
    }

    if (isset($narrowed['forms'])) {
        return in_array((int) ($record['form'] ?? 0), $narrowed['forms'], true);
    }

    if (isset($narrowed['folder'])) {
        return in_array((int) ($record['folder'] ?? -1), array_map('intval', (array) ($record['folders'] ?? array())), true);
    }

    // Languages narrow translations: every language a change writes must
    // be one of them.
    if (isset($narrowed['languages'])) {
        $languages = array_map('strtolower', array_map('strval', (array) ($record['languages'] ?? array())));

        return array_diff($languages, $narrowed['languages']) === array();
    }

    return true;
}

/**
 * The kinds a job may propose, with their actions: those of the ready
 * areas the box proposes in or applies, no more than the site allows; with
 * the box's "Changes that cannot be undone" on, a deletion too where the
 * catalogue has one. Pure but for the catalogue.
 *
 * @param array      $areas   ws_assist_areas_normalize()
 * @param string     $ceiling the site's highest level
 * @param bool       $tier3   the box's "Changes that cannot be undone"
 * @param array|null $types   ws_change_types()
 * @return array type => actions
 */
function ws_assist_proposable($areas, $ceiling, $tier3 = false, $types = null)
{
    $types = ($tier3 && ($types === null)) ? ws_change_types() : $types;

    $out = array();

    foreach (ws_assist_area_rows() as $key => $row) {
        $level = ws_assist_level_min((string) ($areas[$key] ?? 'read'), (string) $ceiling);

        if (!$row['ready'] || !in_array($level, array('propose', 'apply'), true)) {
            continue;
        }

        foreach ($row['kinds'] as $type => $actions) {
            if ($tier3 && isset($types[$type]) && in_array('delete', (array) $types[$type]['actions'], true)) {
                $actions[] = 'delete';
            }

            if (!empty($actions)) {
                $out[$type] = array_values(array_unique(array_merge($out[$type] ?? array(), $actions)));
            }
        }
    }

    return $out;
}

/**
 * The readable kinds less those of the areas the box turns off. Pure.
 *
 * @param array $readable type => label
 * @param array $areas    ws_assist_areas_normalize()
 * @return array type => label
 */
function ws_assist_readable_in($readable, $areas)
{
    foreach (array_keys((array) $readable) as $type) {
        if (ws_assist_area_level($areas, $type, 'read') === 'off') {
            unset($readable[$type]);
        }
    }

    return $readable;
}

/**
 * What the Permissions tab offers: the ready areas, the levels, the
 * presets' levels, the site's highest level and its "Do not touch" entries
 * with their names as the person reads them, and the folders of pages the
 * person may edit.
 *
 * @param array $viewer
 * @return array areas, levels, presets, ceiling, never, folders, languages
 */
function ws_assist_areas_offer($viewer)
{
    $site = function_exists('ws_assist_site_settings') ? ws_assist_site_settings() : array('ceiling' => 'apply', 'never' => array());
    $areas = array();

    foreach (ws_assist_areas() as $key => $area) {
        if ($area['ready']) {
            $areas[] = array('key' => $key, 'label' => $area['label'], 'help' => $area['help'], 'narrow' => $area['narrow'], 'levels' => ws_assist_area_levels($key));
        }
    }

    $presets = array();

    foreach (ws_assist_preset_keys() as $preset) {
        $presets[$preset] = ws_assist_preset_levels($preset, $site['ceiling']);
    }

    $never = array();

    foreach ((array) $site['never'] as $entry) {
        $ref = function_exists('ws_assist_record_ref') ? ws_assist_record_ref($viewer, (string) $entry['type'], (int) $entry['id']) : null;
        $never[] = array('type' => (string) $entry['type'], 'id' => (int) $entry['id'], 'label' => $ref ? (string) $ref['label'] : '#' . (int) $entry['id']);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making_server.php');

    return array(
        'areas'    => $areas,
        'levels'   => ws_assist_levels_offered(),
        'presets'  => $presets,
        'defaults' => ws_assist_area_defaults(),
        'ceiling'  => (string) $site['ceiling'],
        'never'    => $never,
        'folders'  => ws_assist_folders_offered($viewer),
        // Why "Pictures and designs" makes none on this server, '' where it does.
        'makes_closed' => ws_assist_making_offer_text(),
        // The languages translations may be narrowed to.
        'languages' => ws_assist_tr_languages_offered(),
        // The new page area's template pages and "May publish" (assist_page_new.php).
        // What a box saved before a late area has there, for the tab.
        'late'      => ws_assist_areas_late(),
        'late_maps' => ws_assist_area_maps(),
        'design_held' => lang('Only read here: a page design is applied by one person\'s yes, and “Limits and approval” asks for more than one, or for all or nothing.'),
        'page_new'  => function_exists('ws_assist_pn_offer') ? ws_assist_pn_offer($viewer) : null,
    );
}

/**
 * The page folders a person may edit, as the Pages list's picker gives
 * them (the Workspace's folder and the Recycle Bin left out), indented by
 * level.
 *
 * @param array $viewer
 * @return array[] id, label
 */
function ws_assist_folders_offered($viewer)
{
    if (!function_exists('pg_page_quick_folder_choices')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table_edit.php');
    }

    $rows = db_items("SELECT folder_id, folder_name, folder_parent, folder_archived FROM folder ORDER BY folder_level, folder_order, folder_name");
    $choices = pg_page_quick_folder_choices(is_array($rows) ? $rows : array(), function ($folder_id) use ($viewer) {
        return ws_viewer_folder_open($viewer, $folder_id);
    }, function_exists('pg_workspace_folder_id') ? (int) pg_workspace_folder_id() : 0, function_exists('pg_recycle_bin_folder_id') ? (int) pg_recycle_bin_folder_id() : 0);
    $out = array();

    foreach ($choices as $id => $label) {
        $out[] = array('id' => (int) $id, 'label' => (string) $label);
    }

    return $out;
}

/**
 * A folder and every folder below it, read once a request.
 *
 * @param int $folder_id
 * @return int[]
 */
function ws_assist_folder_tree($folder_id)
{
    static $parents = null;

    if ($parents === null) {
        $parents = array();

        foreach ((array) db_items("SELECT folder_id, folder_parent FROM folder") as $row) {
            $parents[(int) $row['folder_parent']][] = (int) $row['folder_id'];
        }
    }

    $out = array((int) $folder_id);

    for ($at = 0; $at < count($out); $at++) {
        foreach ($parents[$out[$at]] ?? array() as $child) {
            if (!in_array($child, $out, true)) {
                $out[] = $child;
            }
        }
    }

    return $out;
}

/**
 * Is a record inside what the box narrows its area to? Reads the record's
 * form or folder only when the area is narrowed.
 *
 * @param array  $scope  ws_assist_scope_normalize()
 * @param string $type
 * @param string $action
 * @param int    $id     0 for a new record, which no narrowing reaches yet
 * @param string[] $fields the fields a change writes (a translation's languages)
 * @param string $area   the area of what is no kind of change, '' for the kind's own
 * @return bool
 */
function ws_assist_scope_reaches($scope, $type, $action, $id, $fields = array(), $area = '')
{
    $key = ((string) $area !== '') ? (string) $area : ws_assist_area_of($type, $action);
    $narrowed = ($key !== '') ? ($scope[$key] ?? null) : null;

    // A translation's fields are its languages.
    if (is_array($narrowed) && isset($narrowed['languages'])) {
        return ws_assist_scope_inside($narrowed, array('languages' => (array) $fields));
    }

    if (!is_array($narrowed) || ((int) $id <= 0)) {
        return true;
    }

    $record = array();

    if (isset($narrowed['forms'])) {
        $record['form'] = (int) db_value("SELECT page_id FROM forms WHERE id = '" . (int) $id . "'");
    } elseif (isset($narrowed['folder'])) {
        $folder = db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $id . "'");
        $record['folder'] = ($folder === null || $folder === false) ? -1 : (int) $folder;
        $record['folders'] = ws_assist_folder_tree((int) $narrowed['folder']);
    }

    return ws_assist_scope_inside($narrowed, $record);
}
