<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Page Design Studio - the Assistant's operations that add to the site
 * rather than change a page: add_site_part (a part of the site kit: the
 * account, inbox, staff, blog, shop, search and error pages with their
 * e-mail pages), add_folder (a folder with who may open it), add_form (a
 * page with a form and its fields), add_page (a page of a type) and
 * add_capability (what a site does beyond its pages: a forum, listings,
 * jobs, rentals, booking, events, courses).
 *
 * Each is a proposal a person applies. The page's tree is left as it is:
 * the operation answers what the Studio is handed at Apply, a small
 * template (pg_design_ai_site_template()) opened the way a design template
 * opens (pg_design_template_prepare_from()), so the folders are made or
 * found again, a widget row each, and the pages come as draft tabs. The
 * kit's parts are cut by the site kit's own builder (pg_site_kit_template()),
 * a capability by the plan's (pg_site_capability_template()).
 *
 * Everything above pg_design_ai_site_prepare() is pure.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_capability.php');

/** The most fields one form proposal makes. */
define('PG_DESIGN_AI_SITE_FIELDS', 20);

/** The most answers a pick list takes. */
define('PG_DESIGN_AI_SITE_OPTIONS', 20);

/**
 * The operations of this file, in the order their tools are offered.
 *
 * @return string[]
 */
function pg_design_ai_site_op_names()
{
    return array('add_site_part', 'add_folder', 'add_form', 'add_page', 'add_capability');
}

/**
 * Who may open what is added: the folder kinds a design template writes,
 * as the plan screen names them (everyone, members, staff).
 *
 * @return array access => the words a refusal lists it with
 */
function pg_design_ai_site_accesses()
{
    return array('public' => 'everyone', 'registration' => 'signed-in members', 'private' => 'staff only');
}

/**
 * The kinds of a form field and the control each becomes.
 *
 * @return string[]
 */
function pg_design_ai_site_field_types()
{
    return array('text', 'email', 'tel', 'number', 'date', 'url', 'textarea', 'select', 'checkbox');
}

/**
 * The page types add_page makes: a plain page, or one page of the site kit
 * (its key), never an e-mail page. Pure.
 *
 * @return array type => the kit part it is cut from ('' for a plain page)
 */
function pg_design_ai_site_page_types()
{
    $types = array('standard' => '');
    $mail = array_flip(pg_site_kit_email_pages());

    foreach (pg_site_kit_parts() as $part => $def) {
        foreach ($def['pages'] as $key) {
            if (!isset($types[$key]) && !isset($mail[$key])) {
                $types[$key] = $part;
            }
        }
    }

    return $types;
}

/**
 * Whether a list of operations adds to the site (only the Studio applies
 * them).
 *
 * @param mixed $ops
 * @return bool
 */
function pg_design_ai_site_any($ops)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

    foreach ((array) pg_design_ai_ops_in($ops) as $op) {
        if (is_array($op) && in_array(strtolower((string) ($op['op'] ?? '')), pg_design_ai_site_op_names(), true)) {
            return true;
        }
    }

    return false;
}

/**
 * A page's address made of what was given: lower case, Latin letters,
 * digits and dashes, at most 60 characters. Pure.
 *
 * @param mixed $text
 * @return string
 */
function pg_design_ai_site_address($text)
{
    $text = is_scalar($text) ? mb_strtolower(trim((string) $text), 'UTF-8') : '';
    $text = strtr(str_replace("i\xCC\x87", 'i', $text), array('ș' => 's', 'ț' => 't', 'đ' => 'd'));
    $text = strtolower(pg_ascii_file_name($text));
    $text = trim((string) preg_replace('/[^a-z0-9]+/', '-', $text), '-');

    return rtrim(substr($text, 0, 60), '-');
}

// A short plain text of a field, or '' (a list or an object is not one).
function _pg_dai_site_words($value, $max)
{
    if (!is_scalar($value)) {
        return '';
    }

    return trim(mb_substr(trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $value))), 0, $max));
}

/**
 * An add_* operation checked and written out as what the Studio is handed
 * ('add'). Pure: whether the shop is on is given.
 *
 * add_site_part: parts (names of pg_site_kit_parts(); the parts they need
 * come along). add_folder: name, access. add_form: title, address, access,
 * fields ({label, type, required, options}), submit, confirmation.
 * add_page: type (pg_design_ai_site_page_types()), title, address, access
 * (a plain page's only; a kit page keeps its own folder). add_capability:
 * capability (a key of pg_site_capability_items()).
 *
 * @param array $op
 * @param bool  $commerce the shop is switched on
 * @return array ok, error, add
 */
function pg_design_ai_site_check($op, $commerce)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'add' => null);
    };
    $name = strtolower((string) ($op['op'] ?? ''));
    $accesses = pg_design_ai_site_accesses();
    $access_list = implode(', ', array_map(function ($k, $v) { return $k . ' (' . $v . ')'; }, array_keys($accesses), $accesses));
    $access = isset($op['access']) && is_scalar($op['access']) && ((string) $op['access'] !== '') ? strtolower((string) $op['access']) : 'public';

    if (!isset($accesses[$access])) {
        return $fail('access: one of ' . $access_list . '.');
    }

    if ($name === 'add_site_part') {
        $all = pg_site_kit_parts();
        $asked = array();

        foreach ((is_array($op['parts'] ?? null) ? $op['parts'] : (is_scalar($op['parts'] ?? null) ? preg_split('/[\s,]+/', (string) $op['parts']) : array())) as $part) {
            $part = is_scalar($part) ? strtolower(trim((string) $part)) : '';

            if ($part === '') {
                continue;
            }

            if (!isset($all[$part])) {
                return $fail('parts: no part "' . pg_design_ai_cut($part) . '"; the parts are ' . implode(', ', array_keys($all)) . '.');
            }

            $asked[$part] = true;
        }

        if (!$asked) {
            return $fail('parts: a list of ' . implode(', ', array_keys($all)) . '.');
        }

        if (isset($asked['shop']) && !$commerce) {
            return $fail('parts: the shop needs the site\'s shop switched on (Site Settings › Ecommerce); it is off, so no shop pages are added. Say so to the person.');
        }

        $parts = pg_site_kit_resolve_parts(array_keys($asked));

        // A part another one needs and the shop is off for comes along
        // only where it works.
        if (!$commerce) {
            $parts = array_values(array_diff($parts, array('shop')));
        }

        return array('ok' => true, 'error' => '', 'add' => array('kind' => 'part', 'parts' => $parts, 'asked' => array_keys($asked)));
    }

    if ($name === 'add_folder') {
        $folder = _pg_dai_site_words($op['name'] ?? '', 100);

        if ($folder === '' || preg_match('/[\/\\\\<>"]/', $folder)) {
            return $fail('name: the folder\'s name, up to 100 characters, without slashes or quotes.');
        }

        return array('ok' => true, 'error' => '', 'add' => array('kind' => 'folder', 'name' => $folder, 'access' => $access));
    }

    if ($name === 'add_capability') {
        $all = pg_site_capability_items();
        $cap = is_scalar($op['capability'] ?? null) ? strtolower(trim((string) $op['capability'])) : '';

        if (!isset($all[$cap])) {
            return $fail('capability: one of ' . implode(', ', array_keys($all)) . '. Another one cannot be added; say so to the person.');
        }

        // The kit's parts its pages lead to come first.
        return array('ok' => true, 'error' => '', 'add' => array('kind' => 'capability', 'capability' => $cap,
            'parts' => pg_site_kit_resolve_parts(pg_site_capability_needs(array($cap), $commerce))));
    }

    $title = _pg_dai_site_words($op['title'] ?? '', 255);
    $address = pg_design_ai_site_address(isset($op['address']) && is_scalar($op['address']) && ((string) $op['address'] !== '') ? $op['address'] : $title);

    if ($name === 'add_page') {
        $types = pg_design_ai_site_page_types();
        $type = isset($op['type']) && is_scalar($op['type']) && ((string) $op['type'] !== '') ? strtolower((string) $op['type']) : 'standard';

        if (!isset($types[$type])) {
            return $fail('type: standard (a plain page) or one of ' . implode(', ', array_slice(array_keys($types), 1)) . '.');
        }

        if ($types[$type] === 'shop' && !$commerce) {
            return $fail('type: ' . $type . ' is a shop page and the site\'s shop is off (Site Settings › Ecommerce). Say so to the person.');
        }

        if ($type === 'standard' && $title === '') {
            return $fail('title: the page\'s title.');
        }

        if ($type === 'standard' && $address === '') {
            return $fail('address: the page\'s address, in Latin letters.');
        }

        // A kit page keeps the folder it works from (a sign-in page open
        // to everyone, a staff page to staff).
        if ($type !== 'standard' && isset($op['access']) && ($access !== 'public')) {
            return $fail('access: a ' . $type . ' page keeps its own folder; give access only with type standard.');
        }

        return array('ok' => true, 'error' => '', 'add' => array('kind' => 'page', 'type' => $type, 'part' => $types[$type],
            'title' => $title, 'address' => $address, 'access' => ($type === 'standard') ? $access : ''));
    }

    // add_form
    if ($title === '') {
        return $fail('title: the form\'s title, such as Recipe or Job application.');
    }

    if ($address === '') {
        return $fail('address: the form page\'s address, in Latin letters.');
    }

    $given = $op['fields'] ?? null;

    if (!is_array($given) || !$given) {
        return $fail('fields: a list of {"label":"…","type":"text","required":true}; types: ' . implode(', ', pg_design_ai_site_field_types()) . '.');
    }

    if (count($given) > PG_DESIGN_AI_SITE_FIELDS) {
        return $fail('fields: at most ' . PG_DESIGN_AI_SITE_FIELDS . '.');
    }

    $fields = array();
    $names = array();
    $not_before = array();

    foreach (array_values($given) as $i => $f) {
        $at = 'fields[' . $i . ']: ';
        $label = is_array($f) ? _pg_dai_site_words($f['label'] ?? '', 80) : '';
        $type = (is_array($f) && is_scalar($f['type'] ?? null) && ((string) $f['type'] !== '')) ? strtolower((string) $f['type']) : 'text';

        if ($label === '') {
            return $fail($at . 'label: the words over the field.');
        }

        if (!in_array($type, pg_design_ai_site_field_types(), true)) {
            return $fail($at . 'type: one of ' . implode(', ', pg_design_ai_site_field_types()) . '.');
        }

        // The name the answer is kept under: the label's letters, once.
        $base = str_replace('-', '_', pg_design_ai_site_address($label));
        $base = ($base !== '') ? substr($base, 0, 40) : 'field';
        $field_name = $base;

        for ($n = 2; isset($names[$field_name]); $n++) {
            $field_name = $base . '_' . $n;
        }

        $names[$field_name] = true;
        $options = array();

        if ($type === 'select') {
            foreach ((is_array($f['options'] ?? null) ? $f['options'] : array()) as $o) {
                $o = _pg_dai_site_words($o, 80);

                if ($o !== '' && !in_array($o, $options, true)) {
                    $options[] = $o;
                }
            }

            if (count($options) < 2 || count($options) > PG_DESIGN_AI_SITE_OPTIONS) {
                return $fail($at . 'options: a pick list takes 2 to ' . PG_DESIGN_AI_SITE_OPTIONS . ' answers.');
            }
        }

        $fields[] = array('label' => $label, 'type' => $type, 'name' => $field_name, 'required' => is_scalar($f['required'] ?? null) && pg_design_ai_flag($f['required']), 'options' => $options);
        $not_before[] = $f['not_before'] ?? null;
    }

    $fields = pg_cf_not_before_given($fields, $not_before);

    if (is_string($fields)) {
        return $fail($fields);
    }

    $submit = _pg_dai_site_words($op['submit'] ?? '', 40);
    $confirmation = _pg_dai_site_words($op['confirmation'] ?? '', 255);

    return array('ok' => true, 'error' => '', 'add' => array('kind' => 'form', 'title' => $title, 'address' => $address, 'access' => $access,
        'fields' => $fields, 'submit' => $submit, 'confirmation' => $confirmation));
}

/**
 * The operation as _pg_dai_op() runs it: the tree as it came, the line of
 * the work, and what the Studio is handed at Apply.
 *
 * @param array $tree
 * @param array $op
 * @return array ok, error, code, tree, line, dropped, site, places (what
 *               the Studio is handed, in order)
 */
function pg_design_ai_site_op($tree, $op)
{
    $check = pg_design_ai_site_check($op, defined('ECOMMERCE') && ECOMMERCE);

    if (!$check['ok']) {
        return array('ok' => false, 'error' => $check['error'], 'code' => 'design_op_invalid', 'tree' => null, 'line' => '', 'dropped' => array());
    }

    $add = $check['add'];
    $what = array(
        'part'   => 'parts ' . implode(', ', $add['parts'] ?? array()),
        'folder' => 'folder ' . ($add['name'] ?? ''),
        'form'   => 'form ' . ($add['title'] ?? '') . ', ' . count($add['fields'] ?? array()) . ' fields',
        'page'   => 'page ' . ($add['type'] ?? '') . ' ' . ($add['address'] ?? ''),
        'capability' => 'capability ' . ($add['capability'] ?? '') . ' with parts ' . implode(', ', $add['parts'] ?? array()),
    );
    $places = array(array('kind' => 'site', 'add' => $add));

    // A capability opens after the parts its pages lead to.
    if (($add['kind'] === 'capability') && $add['parts']) {
        array_unshift($places, array('kind' => 'site', 'add' => array('kind' => 'part', 'parts' => $add['parts'])));
    }

    return array('ok' => true, 'error' => '', 'code' => '', 'tree' => $tree, 'dropped' => array(),
        'line' => strtolower((string) $op['op']) . ': ' . trim($what[$add['kind']]) . ' (added in the Studio when applied)',
        'site' => $add, 'places' => $places);
}

/**
 * The card's lines of what a proposal adds to the site, in the person's
 * language.
 *
 * @param array $site the proposal's steps.site
 * @return array of line, values
 */
function pg_design_ai_site_present($site)
{
    // The search page's name: the noun its address key holds. The key 'Search'
    // is the word on a search button, a verb in most languages.
    $search = (string) lang('search');
    $search = mb_strtoupper(mb_substr($search, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($search, 1, null, 'UTF-8');
    $parts = array(
        'account' => lang('Sign-in and account'), 'inbox' => lang('Contact form and inbox'), 'staff' => lang('Staff area'),
        'comment' => lang('New Comment E-mail'), 'blog' => lang('Blog'), 'shop' => lang('Shop'), 'search' => $search,
        'error' => lang('Error page'),
    );
    $who = array('public' => lang('Everyone'), 'registration' => lang('Members'), 'private' => lang('Staff'));
    $out = array();

    foreach ((array) $site as $add) {
        if (!is_array($add) || !isset($add['kind'])) {
            continue;
        }

        $values = array();

        if ($add['kind'] === 'part') {
            $names = array();

            foreach ((array) ($add['parts'] ?? array()) as $part) {
                $names[] = $parts[$part] ?? (string) $part;
            }

            $line = lang('Pages the site needs to work');
            $values[] = array('label' => lang('Adds'), 'value' => implode(', ', $names));
            $values[] = array('label' => lang('Pages'), 'value' => (string) count(pg_site_kit_page_keys($add['parts'] ?? array())));
        } elseif ($add['kind'] === 'capability') {
            $caps = pg_site_capability_names();
            $items = pg_site_capability_items();
            $cap = (string) ($add['capability'] ?? '');
            $names = array();

            foreach ((array) ($add['parts'] ?? array()) as $part) {
                $names[] = $parts[$part] ?? (string) $part;
            }

            $line = $caps[$cap] ?? $cap;
            $values[] = array('label' => lang('Pages'), 'value' => (string) count($items[$cap]['pages'] ?? array()));

            if ($names) {
                $values[] = array('label' => lang('With it, where the site lacks them'), 'value' => implode(', ', $names));
            }
        } elseif ($add['kind'] === 'folder') {
            $line = lang(array('string' => 'Folder “{var:1}”', 'vars' => array((string) $add['name'])));
            $values[] = array('label' => lang('Who may open it'), 'value' => $who[$add['access']] ?? '');
        } elseif ($add['kind'] === 'form') {
            $line = lang(array('string' => 'Form “{var:1}”', 'vars' => array((string) $add['title'])));
            $labels = array();

            foreach ((array) ($add['fields'] ?? array()) as $f) {
                $labels[] = (string) $f['label'] . (empty($f['required']) ? '' : ' *');
            }

            $values[] = array('label' => lang('Fields'), 'value' => implode(', ', $labels));
            $values[] = array('label' => lang('Address'), 'value' => (string) $add['address']);
            $values[] = array('label' => lang('Who may open it'), 'value' => $who[$add['access']] ?? '');
        } else {
            $line = lang(array('string' => 'Page “{var:1}”', 'vars' => array((string) (($add['title'] ?? '') !== '' ? $add['title'] : $add['type']))));

            if (($add['address'] ?? '') !== '') {
                $values[] = array('label' => lang('Address'), 'value' => (string) $add['address']);
            }

            if (($add['access'] ?? '') !== '') {
                $values[] = array('label' => lang('Who may open it'), 'value' => $who[$add['access']] ?? '');
            }
        }

        $values[] = array('label' => lang('When applied'), 'value' => ($add['kind'] === 'folder')
            ? lang('Made on Apply; pages are put in it in their settings.') : lang('Added as draft tabs; Publish writes them.'));
        $out[] = array('line' => $line, 'values' => $values);
    }

    return $out;
}

/**
 * The template without the pages the design has open already (its tabs
 * opened from the kit, or from a template made of it, by template key) or
 * the site has saved (pg_design_ai_site_saved_pages()): a part needed by
 * another one is not added twice. A setting naming such a page
 * ({{tab:key}}) names its open tab or its id, and a link ({{page:key}})
 * its address. Pure.
 *
 * @param array $tpl  pg_design_ai_site_template()
 * @param mixed $held list of {key, tab, name}, a saved page's tab its id
 * @return array the template
 */
function pg_design_ai_site_link_held($tpl, $held)
{
    $tabs = array();
    $names = array();

    foreach ((array) $held as $h) {
        $key = is_array($h) && is_string($h['key'] ?? null) ? $h['key'] : '';
        $tab = is_array($h) && is_string($h['tab'] ?? null) ? $h['tab'] : '';

        if (!preg_match('/^[a-z0-9_-]+$/', $key) || !preg_match('/^[A-Za-z0-9_-]+$/', $tab)) {
            continue;
        }

        $tabs[$key] = $tab;
        $name = is_string($h['name'] ?? null) ? trim($h['name']) : '';

        if ($name !== '') {
            $names[$key] = mb_substr($name, 0, 255);
        }
    }

    if (!$tabs) {
        return $tpl;
    }

    $tpl['pages'] = array_values(array_filter((array) ($tpl['pages'] ?? array()), function ($p) use ($tabs) {
        return !isset($tabs[(string) ($p['key'] ?? '')]);
    }));
    $tpl['widgets'] = array_filter((array) ($tpl['widgets'] ?? array()), function ($w) use ($tabs) {
        return !isset($tabs[(string) ($w['page'] ?? '')]);
    });
    $tpl['page_links'] = array_merge((array) ($tpl['page_links'] ?? array()), $names);

    $walk = function ($value) use (&$walk, $tabs) {
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                $value[$k] = $walk($v);
            }

            return $value;
        }

        if (!is_string($value) || strpos($value, '{{tab:') === false) {
            return $value;
        }

        return preg_replace_callback('/\{\{tab:([a-z0-9_-]+)\}\}/', function ($m) use ($tabs) {
            return isset($tabs[$m[1]]) ? (ctype_digit($tabs[$m[1]]) ? '' : 'tab:') . $tabs[$m[1]] : $m[0];
        }, $value);
    };

    $tpl['pages'] = $walk($tpl['pages']);
    $tpl['widgets'] = $walk($tpl['widgets']);

    return $tpl;
}

/**
 * The template's {{folder:key}} settings of the folders the site has
 * already, by their ids. Pure.
 *
 * @param mixed $value
 * @param array $found folder key => id
 * @return mixed
 */
function pg_design_ai_site_link_folders($value, $found)
{
    if (is_array($value)) {
        foreach ($value as $k => $v) {
            $value[$k] = pg_design_ai_site_link_folders($v, $found);
        }

        return $value;
    }

    return (is_string($value) && preg_match('/^\{\{folder:([a-z0-9_-]+)\}\}$/', $value, $m) && isset($found[$m[1]])) ? (int) $found[$m[1]] : $value;
}

/* ---------------------------------------------------------------------------
   The template each addition opens as
   --------------------------------------------------------------------------- */

// A node of the template format (as the design templates write them).
function _pg_dai_site_el($tag, $class, $name, $children = array(), $extra = array())
{
    $props = array('tag' => $tag, 'cssClass' => $class);

    if ($name !== '') {
        $props['customName'] = $name;
    }

    return array('type' => 'semantic', 'props' => array_merge($props, $extra), 'children' => $children);
}

// A page's head and the section under it, inside a container.
function _pg_dai_site_content($title, $section)
{
    $container = function ($children) {
        return array('type' => 'container', 'props' => array('fluid' => false, 'cssClass' => ''), 'children' => $children);
    };

    return array(
        _pg_dai_site_el('header', 'py-5 bg-body-tertiary border-bottom', lang('Page Header'), array($container(array( /* @pg-site-output */
            array('type' => 'content', 'props' => array('contentType' => 'heading', 'tag' => 'h1', 'text' => $title, 'cssClass' => 'display-6 fw-bold mb-0'), 'children' => array()), /* @pg-site-output */
        )))),
        _pg_dai_site_el('section', 'py-5', lang('Content'), array($container($section))),
    );
}

/**
 * The controls of a form's widget: a labelled field each, the CAPTCHA, the
 * button and the loop area the widget's messages use. Pure.
 *
 * @param array $fields pg_design_ai_site_check()'s fields
 * @param string $submit the button's words
 * @return array the widget's tree
 */
function pg_design_ai_site_form_tree($fields, $submit)
{
    $attr = function ($name, $value) {
        return array('name' => $name, 'value' => (string) $value);
    };
    $children = array();

    foreach ((array) $fields as $f) {
        $id = 'ai-form-' . str_replace('_', '-', $f['name']);
        $attrs = array($attr('name', $f['name']));

        if (!empty($f['required'])) {
            $attrs[] = $attr('required', '');
        }

        $label = _pg_dai_site_el('label', ($f['type'] === 'checkbox') ? 'form-check-label' : 'form-label', lang('Label'), array(), /* @pg-site-output */
            array('text' => $f['label'], '_attrs' => array($attr('for', $id))));

        if ($f['type'] === 'checkbox') {
            $attrs = array_merge(array($attr('type', 'checkbox'), $attr('value', 'yes')), $attrs);
            $children[] = _pg_dai_site_el('div', 'form-check mb-3', $f['label'], array( /* @pg-site-output */
                _pg_dai_site_el('input', 'form-check-input', lang('Field'), array(), array('id' => $id, '_attrs' => $attrs)), /* @pg-site-output */
                $label,
            ));
            continue;
        }

        if ($f['type'] === 'textarea') {
            $attrs[] = $attr('rows', '5');
            $control = _pg_dai_site_el('textarea', 'form-control', lang('Field'), array(), array('id' => $id, '_attrs' => $attrs)); /* @pg-site-output */
        } elseif ($f['type'] === 'select') {
            $options = array(_pg_dai_site_el('option', '', lang('Option'), array(), array('text' => lang('Choose'), '_attrs' => array($attr('value', '')))));

            foreach ($f['options'] as $o) {
                $options[] = _pg_dai_site_el('option', '', lang('Option'), array(), array('text' => $o, '_attrs' => array($attr('value', $o))));
            }

            $control = _pg_dai_site_el('select', 'form-select', lang('Field'), $options, array('id' => $id, '_attrs' => $attrs)); /* @pg-site-output */
        } else {
            $control = _pg_dai_site_el('input', 'form-control', lang('Field'), array(), array('id' => $id, '_attrs' => array_merge(array($attr('type', $f['type'])), $attrs)) /* @pg-site-output */
                + (empty($f['not_before']) ? array() : array('_cf' => array('rules' => array('not_before' => $f['not_before'])))));
        }

        $children[] = _pg_dai_site_el('div', 'mb-3', $f['label'], array($label, $control));
    }

    $children[] = _pg_dai_site_el('div', 'mb-3', lang('CAPTCHA'), array(), array('_bindings' => array('section' => 'captcha')));
    $children[] = _pg_dai_site_el('button', 'btn btn-primary px-4', lang('Send'), array(), array('text' => ($submit !== '') ? $submit : lang('Send'), '_attrs' => array($attr('type', 'submit')))); /* @pg-site-output */
    $children[] = array('type' => 'loop_area', 'props' => array(), 'children' => array());

    return array('type' => 'root', 'props' => array(), 'children' => $children);
}

/**
 * What an addition opens as: a template array for
 * pg_design_template_prepare_from(), cut from the site kit's source
 * template. Pure.
 *
 * A part is the kit's (pg_site_kit_template()); a kit page is that page of
 * its part alone, with its widgets; a plain page and a form page stand in
 * the kit's folder of their access (site › public, registration, private);
 * a folder is a folder under the site's root and no page.
 *
 * @param array $add pg_design_ai_site_check()'s add
 * @param array $src the kit's source template (pg_design_template())
 * @return array the template, with 'id'
 */
function pg_design_ai_site_template($add, $src)
{
    $id = pg_site_kit_source_id();

    if ($add['kind'] === 'folder') {
        return array('id' => $id, 'name' => '', 'version' => '', 'framework' => 'bootstrap5', 'pages' => array(), 'widgets' => array(),
            'folders' => array('folder' => array('name' => $add['name'], 'access' => $add['access'])), 'header_widgets' => array());
    }

    if ($add['kind'] === 'part') {
        return array('id' => $id) + pg_site_kit_template($src, $add['parts']);
    }

    if ($add['kind'] === 'page' && $add['type'] !== 'standard') {
        $kit = array('id' => $id) + pg_site_kit_template($src, array($add['part']));
        $kit['pages'] = array_values(array_filter($kit['pages'], function ($p) use ($add) {
            return isset($p['key']) && ((string) $p['key'] === $add['type']);
        }));

        foreach ($kit['pages'] as $i => $p) {
            if ($add['address'] !== '') {
                $kit['pages'][$i]['name'] = $add['address'];
            }

            if ($add['title'] !== '') {
                $kit['pages'][$i]['title'] = $add['title'];
            }
        }

        $kit['widgets'] = array_filter($kit['widgets'], function ($w) use ($add) {
            return isset($w['page']) && ((string) $w['page'] === $add['type']);
        });
        $kit['header_widgets'] = array();
        $kit['shared'] = array();

        return $kit;
    }

    // A plain page or a form page, in the kit's folders.
    $kit = pg_site_kit_template($src, array());
    $frame = array('props' => array(), 'before' => array(), 'after' => array());
    $page = array('key' => 'page', 'name' => $add['address'], 'folder' => $add['access'], 'title' => $add['title'], 'search' => ($add['access'] === 'public'),
        'sitemap' => ($add['access'] === 'public'), 'noindex' => ($add['access'] !== 'public'));
    $widgets = array();

    if ($add['kind'] === 'form') {
        $page['key'] = 'form';
        $page['form'] = array('form_name' => $add['title'], 'confirmation_message' => ($add['confirmation'] !== '') ? $add['confirmation'] : lang('Thank you, your form has been sent.'));
        $page['tree'] = pg_feature_pages_framed_tree($frame, _pg_dai_site_content($add['title'], array(
            array('type' => 'row', 'props' => array('gutter' => '', 'justify' => 'center', 'align' => '', 'cssClass' => ''), 'children' => array(
                array('type' => 'col', 'props' => array('xs' => '12', 'sm' => '', 'md' => '', 'lg' => '8', 'xl' => '', 'xxl' => '', 'offsetXs' => '', 'offsetMd' => '', 'order' => '', 'cssClass' => ''), 'children' => array(
                    array('type' => 'shared_ref', 'props' => array('templateWidget' => 'form'), 'children' => array()),
                )),
            )),
        )));
        $widgets['form'] = array('page' => 'form', 'slug' => 'form', 'config' => array('regionType' => 'custom_form', 'form_source' => 'page'),
            'tree' => pg_design_ai_site_form_tree($add['fields'], $add['submit']));
    } else {
        $page['tree'] = pg_feature_pages_framed_tree($frame, _pg_dai_site_content($add['title'], array(
            array('type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => $add['title'], 'cssClass' => 'lead'), 'children' => array()), /* @pg-site-output */
        )));
    }

    $folders = array();

    foreach ($kit['folders'] as $key => $def) {
        if ($key === 'root' || $key === $add['access']) {
            $folders[$key] = $def;
        }
    }

    return array('id' => $id, 'name' => $kit['name'], 'version' => $kit['version'], 'framework' => $kit['framework'], 'folders' => $folders,
        'pages' => array($page), 'widgets' => $widgets, 'shared' => array(), 'header_widgets' => array());
}

/**
 * The pages of a template the site has saved already, found by the widgets
 * they place: each widget row keeps the template and the key it was made
 * from (template_origin). A page of no widget (the staff area) is found by
 * the settings that name it.
 *
 * @param array $src the template, as pg_design_template() gives it, with 'id'
 * @return array list of {key, tab: the page's id, name}
 */
function pg_design_ai_site_saved_pages($src)
{
    $prefix = (string) $src['id'] . '/';
    $rows = db_items("SELECT id, system_region_config FROM shared_components
        WHERE system_region_config LIKE '%\"template_origin\":\"" . e(escape_like($prefix)) . "%'");
    $key_of = array();
    $named = array();

    foreach ($rows as $row) {
        foreach (pg_site_kit_rows_by_key(array($row), (string) $src['id']) as $wkey => $made) {
            $key = isset($src['widgets'][$wkey]['page']) ? (string) $src['widgets'][$wkey]['page'] : '';

            if ($key !== '') {
                $key_of[(int) $made['id']] = $key;
            }

            $named += pg_design_ai_site_named_pages((array) ($src['widgets'][$wkey]['config'] ?? array()), json_decode((string) $row['system_region_config'], true));
        }
    }

    $out = array();

    foreach ($key_of ? db_items("SELECT page_id, page_name, page_tree_json FROM page
        WHERE page_style > 0 AND " . pg_tree_search_shared_ref_sql('page_tree_json', array_keys($key_of)) . pg_designer_not_binned_sql('page_folder') . "
        ORDER BY page_id") : array() as $page) {
        foreach (array_intersect_key($key_of, _pg_tpl_used_shared_ids(array($page['page_tree_json']), array())) as $key) {
            if (!isset($out[$key])) {
                $out[$key] = array('key' => $key, 'tab' => (string) (int) $page['page_id'], 'name' => (string) $page['page_name']);
            }
        }
    }

    foreach (array_diff_key($named, $out) as $key => $id) {
        $page = db_item("SELECT page_name FROM page WHERE page_id = '" . (int) $id . "'" . pg_designer_not_binned_sql('page_folder') . " LIMIT 1");

        if (is_array($page)) {
            $out[$key] = array('key' => (string) $key, 'tab' => (string) $id, 'name' => (string) $page['page_name']);
        }
    }

    return array_values($out);
}

/**
 * The pages a widget's saved settings name where its template's name a
 * template page ({{tab:key}}). Pure.
 *
 * @param array $config the template's settings
 * @param mixed $saved  the row's
 * @return array page key => page id
 */
function pg_design_ai_site_named_pages($config, $saved)
{
    $out = array();

    foreach ($config as $name => $value) {
        $id = (is_array($saved) && is_scalar($saved[$name] ?? null)) ? (string) $saved[$name] : '';

        if (is_string($value) && preg_match('/^\{\{tab:([a-z0-9_-]+)\}\}$/', $value, $m) && preg_match('/^[1-9]\d*$/', $id)) {
            $out[$m[1]] = (int) $id;
        }
    }

    return $out;
}

// Whether an addition is its own each time (a folder, a form, a plain page)
// rather than pages of the kit or of a capability.
function pg_design_ai_site_own($add)
{
    return ($add['kind'] === 'folder') || ($add['kind'] === 'form') || (($add['kind'] === 'page') && ($add['type'] === 'standard'));
}

/**
 * The pages an addition is not made beside and its settings and links
 * reach: those the design has open and those the site has saved, an open
 * one first. A kit page asked for by its type is added beside a saved one
 * of its kind. A plain page and a form are their own each time, so what is
 * there says nothing about them. Pure.
 *
 * @param array $add   pg_design_ai_site_check()'s add
 * @param array $open  the design's tabs, as the Studio sends them (key, tab, name)
 * @param array $saved the same of the site (pg_design_ai_site_saved_pages())
 * @return array for pg_design_ai_site_link_held()
 */
function pg_design_ai_site_held($add, $open, $saved)
{
    if (pg_design_ai_site_own($add)) {
        return array();
    }

    if ($add['kind'] === 'page') {
        $saved = array_filter($saved, function ($p) use ($add) {
            return (string) $p['key'] !== $add['type'];
        });
    }

    return array_merge(array_values($saved), $open);
}

/**
 * The answer when what the design and the site have leaves nothing of an
 * addition to add, with the note the person reads; null when pages are
 * left. Pages of no widget are told apart by nothing on the site: beside a
 * capability's own pages they are not added alone. Pure but for lang().
 *
 * @param array  $tpl  the template, after pg_design_ai_site_link_held()
 * @param string $kind the addition's kind
 * @return array|null
 */
function pg_design_ai_site_nothing($tpl, $kind)
{
    if ($tpl['pages'] && (($kind !== 'capability') || $tpl['widgets'])) {
        return null;
    }

    return array('ok' => true, 'pages' => array(), 'widgets' => array(), 'shared' => array(), 'folders' => array(), 'home_key' => '', 'email_pages' => array(),
        'note' => lang('The site has these pages already; nothing was added.'));
}

/**
 * The folder of the site the kit's pages stand in, found again: the first
 * named as the kit's root folder is, numbered or not (site, site-2), that
 * holds one of the kit's own folders, told by its name and its access. A
 * folder of that name without one of them is the person's own. Pure.
 *
 * @param array $defs  the template's folders ('root' and those inside it)
 * @param array $roots the site's folders of that name: {id, name, access,
 *                     children: the same}
 * @return array id (0: none), name, found (key => {id, name}), missing
 *               (key => the name to make it under)
 */
function pg_design_ai_site_kit_home($defs, $roots)
{
    foreach ($roots as $root) {
        if (!preg_match('/^' . preg_quote((string) ($defs['root']['name'] ?? ''), '/') . '(?:-\d+)?$/iu', (string) $root['name'])) {
            continue;
        }

        $found = array();
        $missing = array();

        foreach ($defs as $key => $def) {
            if (($def['parent'] ?? '') !== 'root') {
                continue;
            }

            $names = array();

            foreach ($root['children'] as $child) {
                $name = mb_strtolower((string) $child['name'], 'UTF-8');
                $names[$name] = true;

                if (!isset($found[$key]) && ((string) $child['access'] === pg_dtc_folder_access($def['access'] ?? ''))
                    && preg_match('/^' . preg_quote(mb_strtolower((string) $def['name'], 'UTF-8'), '/') . '(?:-\d+)?$/u', $name)) {
                    $found[$key] = array('id' => (int) $child['id'], 'name' => (string) $child['name']);
                }
            }

            if (!isset($found[$key])) {
                $missing[$key] = (string) $def['name'];

                for ($n = 2; isset($names[mb_strtolower($missing[$key], 'UTF-8')]); $n++) {
                    $missing[$key] = $def['name'] . '-' . $n;
                }
            }
        }

        if ($found) {
            return array('id' => (int) $root['id'], 'name' => (string) $root['name'], 'found' => $found, 'missing' => $missing);
        }
    }

    return array('id' => 0, 'name' => '', 'found' => array(), 'missing' => array());
}

// The folders right under the site's root whose name starts with $name, each
// with the folders in it, for pg_design_ai_site_kit_home().
function _pg_dai_site_root_folders($name)
{
    $root = (int) db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");
    $read = function ($parent, $where = '') {
        return db_items("SELECT folder_id AS id, folder_name AS name, folder_access_control_type AS access FROM folder
            WHERE folder_parent = '" . (int) $parent . "'" . $where . " ORDER BY folder_id");
    };
    $out = array();

    foreach ((($root > 0) && ($name !== '')) ? (array) $read($root, " AND folder_name LIKE '" . e(escape_like($name)) . "%'") : array() as $folder) {
        $out[] = $folder + array('children' => (array) $read($folder['id']));
    }

    return $out;
}

// A folder made in another, as _pg_tpl_folders() makes a template's; its id.
function _pg_dai_site_folder_make($name, $parent, $access, $user_id)
{
    $level = (int) db_value("SELECT folder_level FROM folder WHERE folder_id = '" . (int) $parent . "' LIMIT 1") + 1;
    db("INSERT INTO folder (folder_name, folder_parent, folder_level, folder_order, folder_access_control_type, folder_archived, folder_timestamp, folder_user)
        VALUES ('" . e(mb_substr($name, 0, 100)) . "', '" . (int) $parent . "', '$level', '0', '" . e($access) . "', '0', UNIX_TIMESTAMP(), '" . (int) $user_id . "')");

    return (int) mysqli_insert_id(db::$con);
}

/**
 * The answer to an add_folder whose name a folder right under the site's
 * root has: that folder when it opens to the same people, else an error;
 * null when there is none. A folder that is there is never changed, so
 * what it holds stays as closed as it was. Pure but for lang().
 *
 * @param array      $add    pg_design_ai_site_check()'s add
 * @param array|null $folder {id, name, access, binned: it is the Recycle Bin}
 * @return array|null
 */
function pg_design_ai_site_folder_there($add, $folder)
{
    if (!$folder) {
        return null;
    }

    if (!empty($folder['binned']) || ((string) $folder['access'] !== $add['access'])) {
        return array('ok' => false, 'error' => lang(array('string' => 'The site has a folder “{var:1}” open to other people; it was not changed. Give the new folder another name.', 'vars' => array((string) $folder['name']))));
    }

    return array('ok' => true, 'pages' => array(), 'widgets' => array(), 'shared' => array(), 'home_key' => '', 'email_pages' => array(),
        'folders' => array(array('key' => 'folder', 'folder_id' => (int) $folder['id'], 'label' => (string) $folder['name'])),
        'note' => lang('The site has this folder already; nothing was added.'));
}

// The folder of a name right under the site's root, for
// pg_design_ai_site_folder_there(); one with no access of its own has the
// root's. Null when there is none.
function _pg_dai_site_root_folder($name)
{
    $folder = db_item("SELECT f.folder_id AS id, f.folder_name AS name, r.folder_access_control_type AS root_access, f.folder_access_control_type AS access
        FROM folder AS f JOIN folder AS r ON r.folder_id = f.folder_parent
        WHERE r.folder_id = (SELECT MIN(folder_id) FROM folder WHERE folder_parent = '0') AND f.folder_name = '" . e($name) . "' ORDER BY f.folder_id LIMIT 1");

    if (!is_array($folder)) {
        return null;
    }

    if ((string) $folder['access'] === '') {
        $folder['access'] = $folder['root_access'];
    }

    return $folder + array('binned' => pg_folder_binned((int) $folder['id']));
}

/**
 * An addition opened for the Studio at Apply: checked again (what the
 * browser sends is not trusted), cut as a template and opened the way a
 * design template opens. The kit's folders a site already has (site ›
 * public, registration, private, made by an earlier addition or a
 * "Describe it" run) are taken again rather than made a second time.
 *
 * @param mixed $add  the place's add, as the Studio sends it back, with
 *                    'held': the design's tabs (key, tab, name)
 * @param array $user
 * @return array pg_design_template_prepare_from()'s answer, with
 *               'email_pages' and 'kit_parts'; 'note' when nothing is added
 */
function pg_design_ai_site_prepare($add, $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

    if (!pg_design_ai_user_may($user)) {
        return array('ok' => false, 'error' => lang('Only a designer may add pages, forms and folders.'));
    }

    $op = is_array($add) ? $add : array();
    $kinds = array('part' => 'add_site_part', 'folder' => 'add_folder', 'form' => 'add_form', 'page' => 'add_page',
        'capability' => 'add_capability');
    $op['op'] = $kinds[(string) ($op['kind'] ?? '')] ?? '';

    if ($op['op'] === '') {
        return array('ok' => false, 'error' => lang('An error occurred'));
    }

    $check = pg_design_ai_site_check($op, defined('ECOMMERCE') && ECOMMERCE);

    if (!$check['ok']) {
        return array('ok' => false, 'error' => $check['error']);
    }

    $src = pg_design_template(pg_site_kit_source_id());

    if (!is_array($src) || empty($src['builtin'])) {
        return array('ok' => false, 'error' => lang('The template could not be found.'));
    }

    $kind = $check['add']['kind'];
    $held = pg_design_ai_site_held($check['add'], is_array($add['held'] ?? null) ? $add['held'] : array(),
        pg_design_ai_site_own($check['add']) ? array() : pg_design_ai_site_saved_pages(array('id' => pg_site_kit_source_id()) + $src));

    if ($kind === 'capability') {
        $cap = $check['add']['capability'];
        $cap_id = pg_site_capability_items()[$cap]['template'];
        $cap_src = pg_design_template($cap_id);

        if (!is_array($cap_src) || empty($cap_src['builtin'])) {
            return array('ok' => false, 'error' => lang('The template could not be found.'));
        }

        $held = array_merge(pg_design_ai_site_saved_pages(array('id' => $cap_id) + $cap_src), $held);
        $has = array_column(array_filter($held, 'is_array'), 'key');
        $home = (string) db_value("SELECT page_name FROM page WHERE page_home = 'yes'" . pg_designer_not_binned_sql('page_folder') . " LIMIT 1");
        $tpl = pg_site_capability_template($cap, $cap_src, defined('ECOMMERCE') && ECOMMERCE, ($home !== '') ? array_merge($has, array('home')) : $has);
        $tpl['page_links'] = ($home !== '') ? array('home' => $home) : array();
    } else {
        $tpl = pg_design_ai_site_template($check['add'], $src);
    }

    if ($kind === 'folder') {
        $there = pg_design_ai_site_folder_there($check['add'], _pg_dai_site_root_folder($check['add']['name']));

        if ($there !== null) {
            return $there;
        }
    } else {
        // What the design has open already is not added again.
        $tpl = pg_design_ai_site_link_held($tpl, $held);

        $nothing = pg_design_ai_site_nothing($tpl, $kind);

        if ($nothing !== null) {
            return $nothing;
        }
    }

    // The kit's folders found again, and the ones it lacks made in it.
    $kit = pg_design_ai_site_kit_home(array_merge(pg_site_kit_template($src, array())['folders'], $tpl['folders']),
        ($kind === 'folder') ? array() : _pg_dai_site_root_folders($tpl['folders']['root']['name'] ?? ''));
    $found = array();
    $found_names = array();

    if ($kit['id'] > 0) {
        foreach (array_intersect_key($kit['missing'], $tpl['folders']) as $key => $name) {
            $kit['found'][$key] = array('id' => _pg_dai_site_folder_make($name, $kit['id'], pg_dtc_folder_access($tpl['folders'][$key]['access'] ?? ''), (int) $user['id']), 'name' => $name);
        }

        foreach (array_intersect_key($kit['found'], $tpl['folders']) as $key => $one) {
            if ($one['id'] > 0) {
                $found[$key] = $one['id'];
                $found_names[$key] = $one['name'];
            }
        }

        $tpl['pages'] = pg_design_ai_site_link_folders($tpl['pages'], $found);
        $tpl['widgets'] = pg_design_ai_site_link_folders($tpl['widgets'], $found);
        $tpl['folders'] = array_diff_key($tpl['folders'], $found);

        if (count($tpl['folders']) === 1 && isset($tpl['folders']['root'])) {
            $tpl['folders'] = array();
        }
    }

    $page_folder = array();

    foreach ($tpl['pages'] as $p) {
        $page_folder[(string) $p['key']] = (string) ($p['folder'] ?? '');
    }

    $tp = pg_design_template_prepare_from($tpl, $user);

    if (empty($tp['ok'])) {
        return $tp;
    }

    foreach ($tp['pages'] as $i => $p) {
        $fkey = $page_folder[(string) $p['key']] ?? '';

        if (isset($found[$fkey])) {
            $tp['pages'][$i]['page_folder'] = $found[$fkey];
        }
    }

    // The folders taken again are listed in the page settings too.
    foreach ($found as $key => $fid) {
        $tp['folders'][] = array('key' => $key, 'folder_id' => $fid, 'label' => $kit['name'] . ' › ' . (string) $found_names[$key]);
    }

    $tp['home_key'] = '';
    $tp['email_pages'] = ($kind === 'capability') ? pg_site_capability_email_pages($cap) : pg_site_kit_email_pages();
    // What Publish switches on for them (designer/template_setup).
    $tp['kit_parts'] = $tpl['kit_parts'] ?? array();

    return $tp;
}

/* ---------------------------------------------------------------------------
   The tools
   --------------------------------------------------------------------------- */

/**
 * The tools of the add_* operations, in the chat API's function format, in
 * pg_design_ai_site_op_names() order.
 *
 * @return array[]
 */
function pg_design_ai_site_add_tools()
{
    $tool = function ($name, $description, $properties, $required) {
        return array('type' => 'function', 'function' => array(
            'name'        => $name,
            'description' => $description,
            'parameters'  => array('type' => 'object', 'properties' => (object) $properties, 'required' => $required),
        ));
    };
    $page = array('type' => 'integer', 'description' => 'The page id of the request.');
    $access = array('type' => 'string', 'enum' => array_keys(pg_design_ai_site_accesses()),
        'description' => 'Who may open it: public (everyone), registration (signed-in members), private (staff only).');
    $types = pg_design_ai_site_page_types();
    $caps = array();

    foreach (pg_site_capability_lines() as $key => $line) {
        $caps[] = $key . ' (' . $line . ')';
    }

    $caps = implode('; ', $caps);

    return array(
        $tool('add_site_part', 'Add the pages a part of the site needs to work, as the design templates have them: account (sign-in, register, my account, profile, password), inbox (the contact page with its form and the inbox), staff (the staff area), blog (list, post, the staff page to write posts), shop (shop, product, cart, checkout, order; only with the shop on), search, error; with their folders, forms and e-mail pages. The parts a part needs come along.', array(
            'page_id' => $page,
            'parts'   => array('type' => 'array', 'items' => array('type' => 'string', 'enum' => array_keys(pg_site_kit_parts()))),
        ), array('parts')),
        $tool('add_folder', 'Add a folder under the site\'s root with who may open the pages in it.', array(
            'page_id' => $page,
            'name'    => array('type' => 'string', 'description' => 'The folder\'s name, such as members.'),
            'access'  => $access,
        ), array('name', 'access')),
        $tool('add_form', 'Add a page with a form and its fields; what is sent is kept as the form\'s records (a collection). It starts with the header and footer most of the design\'s pages carry, where they carry any: add neither. Use it for a contact form of its own, an application, an order request, a recipe members send.', array(
            'page_id'      => $page,
            'title'        => array('type' => 'string', 'description' => 'The form\'s and the page\'s title.'),
            'address'      => array('type' => 'string', 'description' => 'The page\'s address, such as send-a-recipe; empty makes one of the title.'),
            'access'       => $access,
            'fields'       => array('type' => 'array', 'items' => array('type' => 'object', 'properties' => (object) array(
                'label'    => array('type' => 'string'),
                'type'     => array('type' => 'string', 'enum' => pg_design_ai_site_field_types()),
                'required' => array('type' => 'boolean'),
                'options'  => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'The answers of a select.'),
                'not_before' => pg_cf_not_before_tool_property(),
            ), 'required' => array('label', 'type'))),
            'submit'       => array('type' => 'string', 'description' => 'The button\'s words.'),
            'confirmation' => array('type' => 'string', 'description' => 'What the sender reads once it is sent.'),
        ), array('title', 'fields')),
        $tool('add_page', 'Add a new page: type standard is a plain page with its title; another type is that one page of the site kit alone (such as login, search, blog, cart), with its widgets. It starts with the header and footer most of the design\'s pages carry, where they carry any: add neither.', array(
            'page_id' => $page,
            'type'    => array('type' => 'string', 'enum' => array_keys($types)),
            'title'   => array('type' => 'string'),
            'address' => array('type' => 'string', 'description' => 'The page\'s address; empty makes one of the title.'),
            'access'  => $access,
        ), array('type')),
        $tool('add_capability', 'Add what the site does beyond its pages, as the design templates have it, with its pages, folders, forms and e-mail pages: ' . $caps . '. The account and staff pages it leads to come along where the site has none.', array(
            'page_id'    => $page,
            'capability' => array('type' => 'string', 'enum' => array_keys(pg_site_capability_items())),
        ), array('capability')),
    );
}

/**
 * An add_* tool call as its operation: only the fields it takes.
 *
 * @param string $name
 * @param array  $args
 * @return array
 */
function pg_design_ai_site_add_tool_op($name, $args)
{
    $keys = array(
        'add_site_part' => array('parts'),
        'add_folder'    => array('name', 'access'),
        'add_form'      => array('title', 'address', 'access', 'fields', 'submit', 'confirmation'),
        'add_page'      => array('type', 'title', 'address', 'access'),
        'add_capability' => array('capability'),
    );
    $op = array('op' => $name);

    foreach ($keys[$name] ?? array() as $key) {
        if (isset($args[$key]) && ($args[$key] !== '') && ($args[$key] !== array())) {
            $op[$key] = $args[$key];
        }
    }

    return $op;
}
