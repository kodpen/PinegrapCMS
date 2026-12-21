<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Page Design Studio - the Assistant's operations that add to the site
 * rather than change a page: add_site_part (a part of the site kit: the
 * account, inbox, staff, blog, shop, search and error pages with their
 * e-mail pages), add_folder (a folder with who may open it), add_form (a
 * page with a form and its fields) and add_page (a page of a type).
 *
 * Each is a proposal a person applies. The page's tree is left as it is:
 * the operation answers what the Studio is handed at Apply, a small
 * template (pg_design_ai_site_template()) opened the way a design template
 * opens (pg_design_template_prepare_from()), so the folders are made or
 * found again, a widget row each, and the pages come as draft tabs. The
 * kit's parts are cut by the site kit's own builder (pg_site_kit_template()).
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
    return array('add_site_part', 'add_folder', 'add_form', 'add_page');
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
    $text = strtr(str_replace("i\xCC\x87", 'i', $text), array(
        'ı' => 'i', 'ğ' => 'g', 'ü' => 'u', 'ş' => 's', 'ö' => 'o', 'ç' => 'c', 'â' => 'a', 'î' => 'i', 'û' => 'u',
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'í' => 'i', 'ó' => 'o',
        'ú' => 'u', 'ñ' => 'n', 'ß' => 'ss',
    ));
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
 * (a plain page's only; a kit page keeps its own folder).
 *
 * @param array $op
 * @param bool  $commerce the shop is switched on
 * @return array ok, error, add
 */
function pg_design_ai_site_check($op, $commerce)
{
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
            return $fail('parts: the shop needs the site\'s shop switched on (Settings, Commerce); it is off, so no shop pages are added. Say so to the person.');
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

    $title = _pg_dai_site_words($op['title'] ?? '', 255);
    $address = pg_design_ai_site_address(isset($op['address']) && is_scalar($op['address']) && ((string) $op['address'] !== '') ? $op['address'] : $title);

    if ($name === 'add_page') {
        $types = pg_design_ai_site_page_types();
        $type = isset($op['type']) && is_scalar($op['type']) && ((string) $op['type'] !== '') ? strtolower((string) $op['type']) : 'standard';

        if (!isset($types[$type])) {
            return $fail('type: standard (a plain page) or one of ' . implode(', ', array_slice(array_keys($types), 1)) . '.');
        }

        if ($types[$type] === 'shop' && !$commerce) {
            return $fail('type: ' . $type . ' is a shop page and the site\'s shop is off (Settings, Commerce). Say so to the person.');
        }

        if ($type === 'standard' && $title === '') {
            return $fail('title: the page\'s title.');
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

        $fields[] = array('label' => $label, 'type' => $type, 'name' => $field_name, 'required' => !empty($f['required']), 'options' => $options);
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
 * @return array ok, error, code, tree, line, dropped, site, place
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
    );

    return array('ok' => true, 'error' => '', 'code' => '', 'tree' => $tree, 'dropped' => array(),
        'line' => strtolower((string) $op['op']) . ': ' . trim($what[$add['kind']]) . ' (added in the Studio when applied)',
        'site' => $add, 'place' => array('kind' => 'site', 'add' => $add));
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
    $parts = array(
        'account' => lang('Sign-in and account'), 'inbox' => lang('Contact form and inbox'), 'staff' => lang('Staff area'),
        'blog' => lang('Blog'), 'shop' => lang('Shop'), 'search' => lang('Search'), 'error' => lang('Error page'),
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
 * opened from the kit, or from a template made of it, by template key):
 * a part needed by another one is not added twice. A setting naming such a
 * page ({{tab:key}}) names its open tab, and a link ({{page:key}}) its
 * address. Pure.
 *
 * @param array $tpl  pg_design_ai_site_template()
 * @param mixed $held the design's tabs: list of {key, tab, name}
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
            return isset($tabs[$m[1]]) ? 'tab:' . $tabs[$m[1]] : $m[0];
        }, $value);
    };

    $tpl['pages'] = $walk($tpl['pages']);
    $tpl['widgets'] = $walk($tpl['widgets']);

    return $tpl;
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
            $control = _pg_dai_site_el('input', 'form-control', lang('Field'), array(), array('id' => $id, '_attrs' => array_merge(array($attr('type', $f['type'])), $attrs))); /* @pg-site-output */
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
 * An addition opened for the Studio at Apply: checked again (what the
 * browser sends is not trusted), cut as a template and opened the way a
 * design template opens. The kit's folders a site already has (site ›
 * public, registration, private, made by an earlier addition or a
 * "Describe it" run) are taken again rather than made a second time.
 *
 * @param mixed $add  the place's add, as the Studio sends it back, with
 *                    'held': the design's tabs (key, tab, name)
 * @param array $user
 * @return array pg_design_template_prepare_from()'s answer, with 'email_pages'
 */
function pg_design_ai_site_prepare($add, $user)
{
    if (!pg_design_ai_user_may($user)) {
        return array('ok' => false, 'error' => lang('Only a designer may add pages, forms and folders.'));
    }

    $op = is_array($add) ? $add : array();
    $kinds = array('part' => 'add_site_part', 'folder' => 'add_folder', 'form' => 'add_form', 'page' => 'add_page');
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

    $tpl = pg_design_ai_site_template($check['add'], $src);

    // What the design has open already is not added again.
    if ($check['add']['kind'] !== 'folder') {
        $tpl = pg_design_ai_site_link_held($tpl, is_array($add) ? ($add['held'] ?? array()) : array());

        if (!$tpl['pages']) {
            return array('ok' => true, 'pages' => array(), 'widgets' => array(), 'shared' => array(), 'folders' => array(), 'home_key' => '', 'email_pages' => array());
        }
    }

    // The kit's folders found again: the root folder "site" under the
    // site's root, and its child of each access.
    $found = array();
    $found_names = array();
    $tpl_root_name = isset($tpl['folders']['root']['name']) ? (string) $tpl['folders']['root']['name'] : '';
    $root = (int) db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");
    $site = ($root > 0 && $tpl_root_name !== '')
        ? (int) db_value("SELECT folder_id FROM folder WHERE folder_parent = '$root' AND folder_name = '" . e($tpl_root_name) . "' ORDER BY folder_id LIMIT 1") : 0;

    if ($site > 0) {
        foreach ($tpl['folders'] as $key => $def) {
            if (($def['parent'] ?? '') !== 'root') {
                continue;
            }

            $fid = (int) db_value("SELECT folder_id FROM folder WHERE folder_parent = '$site' AND folder_name = '" . e((string) $def['name']) . "'
                AND folder_access_control_type = '" . e(pg_dtc_folder_access($def['access'] ?? '')) . "' ORDER BY folder_id LIMIT 1");

            if ($fid > 0) {
                $found[(string) $key] = $fid;
                $found_names[(string) $key] = (string) $def['name'];
            }
        }

        if ($found) {
            $tpl['folders'] = array_diff_key($tpl['folders'], $found);

            if (count($tpl['folders']) === 1 && isset($tpl['folders']['root'])) {
                $tpl['folders'] = array();
            }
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
    $site_name = (string) $tpl_root_name;

    foreach ($found as $key => $fid) {
        $tp['folders'][] = array('key' => $key, 'folder_id' => $fid, 'label' => $site_name . ' › ' . (string) $found_names[$key]);
    }

    $tp['home_key'] = '';
    $tp['email_pages'] = pg_site_kit_email_pages();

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
        $tool('add_form', 'Add a page with a form and its fields; what is sent is kept as the form\'s records (a collection). Use it for a contact form of its own, an application, an order request, a recipe members send.', array(
            'page_id'      => $page,
            'title'        => array('type' => 'string', 'description' => 'The form\'s and the page\'s title.'),
            'address'      => array('type' => 'string', 'description' => 'The page\'s address, such as send-a-recipe; empty makes one of the title.'),
            'access'       => $access,
            'fields'       => array('type' => 'array', 'items' => array('type' => 'object', 'properties' => (object) array(
                'label'    => array('type' => 'string'),
                'type'     => array('type' => 'string', 'enum' => pg_design_ai_site_field_types()),
                'required' => array('type' => 'boolean'),
                'options'  => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'The answers of a select.'),
            ), 'required' => array('label', 'type'))),
            'submit'       => array('type' => 'string', 'description' => 'The button\'s words.'),
            'confirmation' => array('type' => 'string', 'description' => 'What the sender reads once it is sent.'),
        ), array('title', 'fields')),
        $tool('add_page', 'Add a new page: type standard is a plain page with its title; another type is that one page of the site kit alone (such as login, search, blog, cart), with its widgets.', array(
            'page_id' => $page,
            'type'    => array('type' => 'string', 'enum' => array_keys($types)),
            'title'   => array('type' => 'string'),
            'address' => array('type' => 'string', 'description' => 'The page\'s address; empty makes one of the title.'),
            'access'  => $access,
        ), array('type')),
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
    );
    $op = array('op' => $name);

    foreach ($keys[$name] ?? array() as $key) {
        if (isset($args[$key]) && ($args[$key] !== '') && ($args[$key] !== array())) {
            $op[$key] = $args[$key];
        }
    }

    return $op;
}
