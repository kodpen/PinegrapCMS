<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The file box of a site form (pg_file_box_*): the line beside it that says
// which types and what size it takes, and what assets/js/pg_file_box.js needs
// to refuse a file at the box before anything is sent. Both read the types
// and the size from the functions the server's own check reads
// (pg_pfu_rule_extensions() and pg_pfu_size_cap() for a product form,
// pg_coll_image_types() for a form's image field,
// pg_review_photo_extensions() for a review's photo, pg_volunteer_doc_types()
// and pg_volunteer_doc_cap() for a volunteer's document, pg_upload_limits()
// for all), so the line never promises what the check refuses. The server's
// check does not depend on anything here.
//
// Not in the functions.php manifest: loaded with require_once by the places
// that draw a file box.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// A line names at most this many types; of a longer list it names one less
// and says how many more there are.
if (!defined('PG_FILE_BOX_NAMES')) {
    define('PG_FILE_BOX_NAMES', 6);
}

/**
 * What a box takes: its types and the largest file, held to what one request
 * may carry, and the most all files of one request may be together.
 *
 * @param array      $extensions the types taken, empty: any the site does not block
 * @param int        $file_max   bytes, the largest file the server's check takes (0: no limit)
 * @param array|null $limits     pg_upload_limits()
 * @return array extensions, max, total (bytes, 0: no limit)
 */
function pg_file_box_takes($extensions, $file_max, $limits = null)
{
    if (!is_array($limits)) {
        $limits = pg_upload_limits();
    }

    $total = max(0, (int) ($limits['request_max'] ?? 0));
    $max = max(0, (int) $file_max);

    if (($total > 0) && (($max <= 0) || ($max > $total))) {
        $max = $total;
    }

    return array('extensions' => array_values((array) $extensions), 'max' => $max, 'total' => $total);
}

/**
 * What a File Upload field of a product form takes.
 *
 * @param mixed      $rules  form_fields.rules
 * @param array|null $limits pg_upload_limits()
 * @return array pg_file_box_takes()
 */
function pg_file_box_for_rule($rules, $limits = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');

    if (!is_array($limits)) {
        $limits = pg_upload_limits();
    }

    $rule = pg_pfu_rule_clean($rules);

    return pg_file_box_takes(pg_pfu_rule_extensions($rule), pg_pfu_size_cap($rule, $limits['file_max'] ?? 0), $limits);
}

/**
 * What a file upload field of a custom form takes: pictures for an image
 * field of a collection, else any file.
 *
 * @param string     $kind   form_fields.collection_kind
 * @param array|null $limits pg_upload_limits()
 * @return array pg_file_box_takes()
 */
function pg_file_box_for_kind($kind, $limits = null)
{
    if (!is_array($limits)) {
        $limits = pg_upload_limits();
    }

    $image = (pg_coll_field_kind($kind, 'file upload') === 'image');

    return pg_file_box_takes($image ? array_keys(pg_coll_image_types()) : array(), $limits['file_max'] ?? 0, $limits);
}

/**
 * pg_file_box_for_kind() of one field of the custom form on $page_id.
 *
 * @param int $page_id
 * @param int $field_id
 * @return array pg_file_box_takes()
 */
function pg_file_box_for_field($page_id, $field_id)
{
    $kinds = pg_coll_field_kinds((int) $page_id);

    return pg_file_box_for_kind($kinds[(int) $field_id]['kind'] ?? '');
}

/**
 * What the attachment box of a comment form takes: a photo on a product
 * review, else any file, as add_comment.php checks it.
 *
 * @param bool       $review the thread is a product's reviews (pg_review_gate_applies())
 * @param array|null $limits pg_upload_limits()
 * @return array pg_file_box_takes()
 */
function pg_file_box_for_comment($review, $limits = null)
{
    if (!is_array($limits)) {
        $limits = pg_upload_limits();
    }

    return pg_file_box_takes($review ? pg_review_photo_extensions() : array(), $limits['file_max'] ?? 0, $limits);
}

/**
 * Whether the page is read from right to left: the language it is served in,
 * else the site's own.
 *
 * @return bool
 */
function pg_file_box_rtl()
{
    $language = pg_lang_frontend_language();

    return pg_tr_language_rtl(($language !== '') ? $language : (string) pg_tr_source_language());
}

/**
 * A type, a size or a file name inside a right-to-left sentence, set apart
 * (U+2068, U+2069), or the browser would lay "PDF, JPG" and "10 MB" out from
 * left to right within it. Plain text, so a script and a screen reader take
 * it as it is.
 *
 * @param string    $text
 * @param bool|null $rtl null: pg_file_box_rtl()
 * @return string
 */
function pg_file_box_apart($text, $rtl = null)
{
    if ($rtl === null) {
        $rtl = pg_file_box_rtl();
    }

    return $rtl ? "\u{2068}" . $text . "\u{2069}" : (string) $text;
}

/**
 * The names people know the types by, each once, PDF first: "JPG" for jpg
 * and jpeg, "Word" for doc and docx, else the extension in capitals.
 *
 * @param array $extensions
 * @return array
 */
function pg_file_box_type_names($extensions)
{
    $known = array(
        'jpeg' => 'JPG', 'tif' => 'TIFF', 'webp' => 'WebP', 'heif' => 'HEIC', 'htm' => 'HTML', 'mpg' => 'MPEG',
        'doc' => 'Word', 'docx' => 'Word', 'xls' => 'Excel', 'xlsx' => 'Excel', 'ppt' => 'PowerPoint', 'pptx' => 'PowerPoint',
    );
    $names = in_array('pdf', (array) $extensions, true) ? array('PDF') : array();

    foreach ((array) $extensions as $extension) {
        $name = $known[$extension] ?? strtoupper((string) $extension);

        if (($name !== '') && !in_array($name, $names, true)) {
            $names[] = $name;
        }
    }

    return $names;
}

/**
 * Names joined as the page's language joins them: "PDF, JPG or PNG".
 *
 * @param array $names
 * @param int   $most  the most to name, 0: all
 * @return string
 */
function pg_file_box_join($names, $most = 0)
{
    $names = array_values(array_map('pg_file_box_apart', (array) $names));
    $more = 0;

    if (($most > 1) && (count($names) > $most)) {
        $more = count($names) - ($most - 1);
        $names = array_slice($names, 0, $most - 1);
    }

    $out = '';

    foreach ($names as $i => $name) {
        if ($i === 0) {
            $out = $name;
        } else {
            $out = lang(array(
                'string' => (($more === 0) && ($i === count($names) - 1)) ? '{var:1} or {var:2}' : '{var:1}, {var:2}',
                'vars'   => array($out, $name)));
        }
    }

    return ($more > 0)
        ? lang(array('string' => '{var:1} and {var:2} more types', 'vars' => array($out, pg_format_number($more, 0))))
        : $out;
}

/**
 * A size in the page's figures and units. Never more than the limit is: 7.94
 * MB is "7.9 MB", 127.9 MB is "127 MB".
 *
 * @param int $bytes
 * @return string
 */
function pg_file_box_size($bytes)
{
    $bytes = max(0, (int) $bytes);
    $unit = ($bytes >= 1073741824) ? 3 : (($bytes >= 1048576) ? 2 : 1);
    $size = $bytes / pow(1024, $unit);
    $size = ($size >= 10) ? floor($size) : floor($size * 10 + 1e-9) / 10;
    $figure = pg_format_number($size, (floor($size) == $size) ? 0 : 1);

    if ($unit === 3) {
        return lang(array('string' => '{var:1} GB', 'vars' => array($figure)));
    }

    return ($unit === 2)
        ? lang(array('string' => '{var:1} MB', 'vars' => array($figure)))
        : lang(array('string' => '{var:1} KB', 'vars' => array($figure)));
}

/**
 * The line beside the box: "PDF, JPG or PNG, up to 10 MB". A box that takes
 * any file says the size alone.
 *
 * @param array $takes pg_file_box_takes()
 * @return string plain text, '' when nothing limits the box
 */
function pg_file_box_line($takes)
{
    $types = pg_file_box_join(pg_file_box_type_names($takes['extensions']), PG_FILE_BOX_NAMES);

    if ($takes['max'] <= 0) {
        return $types;
    }

    $size = pg_file_box_apart(pg_file_box_size($takes['max']));

    return ($types === '')
        ? lang(array('string' => 'Up to {var:1}', 'vars' => array($size)))
        : lang(array('string' => '{var:1}, up to {var:2}', 'vars' => array($types, $size)));
}

/**
 * What pg_file_box.js reads from the box: the types, the two limits, and the
 * sentences of a refusal, the ones the server's check gives, with {file} for
 * the file's name.
 *
 * @param array $takes pg_file_box_takes()
 * @return string JSON, '' when nothing limits the box
 */
function pg_file_box_data($takes)
{
    if (!$takes['extensions'] && ($takes['max'] <= 0)) {
        return '';
    }

    $file = pg_file_box_apart('{file}');
    $says = array('remove' => lang('Remove the file'));

    if ($takes['extensions']) {
        $says['type'] = lang(array(
            'string' => '{var:1} cannot be uploaded here. Accepted types: {var:2}.',
            'vars'   => array($file, pg_file_box_join(pg_file_box_type_names($takes['extensions'])))));

        if (in_array('jpg', $takes['extensions'], true) && !array_intersect(array('heic', 'heif'), $takes['extensions'])) {
            $says['heic'] = str_replace('{file}', $file, pg_image_heic_refusal('{file}'));
        }
    }

    if ($takes['max'] > 0) {
        $says['size'] = lang(array(
            'string' => '{var:1} is larger than {var:2}, the biggest file this field accepts.',
            'vars'   => array($file, pg_file_box_apart(pg_file_box_size($takes['max'])))));
    }

    if ($takes['total'] > 0) {
        $says['total'] = lang(array(
            'string' => 'The files chosen in this form are too large to send together: at most {var:1} in all.',
            'vars'   => array(pg_file_box_apart(pg_file_box_size($takes['total'])))));
    }

    return (string) json_encode(array(
        'types' => $takes['extensions'],
        'max'   => $takes['max'],
        'total' => $takes['total'],
        'says'  => $says,
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * The id of the line of a box, which the box names in aria-describedby.
 *
 * @param string $id the box's id, or its name when it has none
 * @return string
 */
function pg_file_box_line_id($id)
{
    return preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $id) . '-takes';
}

/**
 * The attributes a box is drawn with, for liveform::output_field().
 *
 * @param array  $takes pg_file_box_takes()
 * @param string $id    the box's id, or its name when it has none
 * @return array attribute => value
 */
function pg_file_box_attributes($takes, $id)
{
    $attributes = array();

    if (pg_file_box_line($takes) !== '') {
        $attributes['aria-describedby'] = pg_file_box_line_id($id);
    }

    $data = pg_file_box_data($takes);

    if ($data !== '') {
        $attributes['data-pg-file-box'] = $data;
    }

    if ($takes['extensions']) {
        $attributes['accept'] = '.' . implode(',.', $takes['extensions']);
    }

    return $attributes;
}

/**
 * pg_file_box_attributes() as written in a tag, with a leading space.
 *
 * @param array  $takes
 * @param string $id
 * @return string HTML
 */
function pg_file_box_attributes_html($takes, $id)
{
    $out = '';

    foreach (pg_file_box_attributes($takes, $id) as $name => $value) {
        $out .= ' ' . $name . '="' . h($value) . '"';
    }

    return $out;
}

/**
 * The line as it stands under the box.
 *
 * @param array  $takes pg_file_box_takes()
 * @param string $id    the box's id, or its name when it has none
 * @param string $class
 * @return string HTML, '' when nothing limits the box
 */
function pg_file_box_line_html($takes, $id, $class = 'form-text')
{
    $line = pg_file_box_line($takes);

    return ($line === '') ? '' : '<div id="' . h(pg_file_box_line_id($id)) . '" class="' . h(trim($class . ' pg-file-box-line')) . '">' . h($line) . '</div>';
}

/**
 * Whether a node of a design is the line of a file box: an element with
 * data-pg-file-line, which the palette's File upload block brings.
 *
 * @param array $node
 * @return bool
 */
function pg_file_box_is_line($node)
{
    return isset($node['type']) && ($node['type'] === 'semantic') && array_key_exists('data-pg-file-line', _pg_cf_node_attrs($node));
}

/**
 * The file boxes of a designed form, after pg_cf_apply_field_bindings() has
 * named them by their fields (pg_file_box_draw()).
 *
 * @param array $tree
 * @param array $map pg_cf_field_map()
 */
function pg_file_box_draw_form(&$tree, $map)
{
    $takes = array();

    foreach ((array) $map as $row) {
        if ((string) ($row['type'] ?? '') === 'file upload') {
            $takes[(string) (int) $row['id']] = pg_file_box_for_kind((string) ($row['collection_kind'] ?? ''));
        }
    }

    pg_file_box_draw($tree, $takes);
}

/**
 * The file boxes of a design, found by the names they post. A line the design holds takes the words of the
 * box nearest to it and stays as it was drawn: styled, moved or hidden. A
 * box without one, as in every form designed before the line was, gets it
 * after it, for this drawing only; the stored design is not changed.
 *
 * @param array $tree
 * @param array $takes a box's name => pg_file_box_takes()
 */
function pg_file_box_draw(&$tree, array $takes)
{
    // Every box and every line, as paths of child indexes, in document order.
    $boxes = array();
    $lines = array();
    $walk = function ($node, $path) use (&$walk, &$boxes, &$lines, $takes) {
        if (!is_array($node)) {
            return;
        }

        if (pg_file_box_is_line($node)) {
            $lines[] = $path;
        } elseif ((($node['type'] ?? '') === 'semantic') && (strtolower((string) ($node['props']['tag'] ?? '')) === 'input')) {
            $attrs = _pg_cf_node_attrs($node);

            if ((strtolower($attrs['type'] ?? '') === 'file') && isset($takes[$attrs['name'] ?? ''])) {
                $boxes[] = array('path' => $path, 'takes' => $takes[$attrs['name']], 'described' => trim($attrs['aria-describedby'] ?? ''),
                    'line' => pg_file_box_line_id((($attrs['id'] ?? '') !== '') ? $attrs['id'] : 'pg-field-' . $attrs['name']));
            }
        }

        foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $i => $child) {
            $walk($child, array_merge($path, array($i)));
        }
    };
    $walk($tree, array());

    $pairs = pg_file_box_pairs(array_column($boxes, 'path'), $lines);

    // A line whose box is not drawn says nothing; its sample words are for
    // the designer.
    foreach ($lines as $i => $path) {
        $box = array_search($i, $pairs, true);
        $node = &_pg_form_node_at($tree, $path);
        $node['props']['text'] = ($box === false) ? '' : pg_file_box_line($boxes[$box]['takes']);
        unset($node['props']['html']);
        $node['children'] = array();

        if ($box !== false) {
            $node['props']['id'] = $boxes[$box]['line'];
        }

        unset($node);
    }

    // From the last box back, so an added line moves no path still to be used.
    foreach (array_reverse($boxes, true) as $i => $box) {
        $text = pg_file_box_line($box['takes']);
        $data = pg_file_box_data($box['takes']);
        $node = &_pg_form_node_at($tree, $box['path']);

        if ($data !== '') {
            _pg_form_node_set_attr($node, 'data-pg-file-box', $data);
        }

        if ($text !== '') {
            _pg_form_node_set_attr($node, 'aria-describedby', trim($box['described'] . ' ' . $box['line']));
        }

        unset($node);

        if (($text !== '') && !isset($pairs[$i]) && $box['path']) {
            pg_file_box_add_line($tree, $box['path'], array(
                'type'     => 'semantic',
                'props'    => array('tag' => 'div', 'id' => $box['line'], 'cssClass' => 'form-text pg-file-box-line', 'text' => $text),
                'children' => array(),
            ));
        }
    }
}

/**
 * Which line belongs to which box: the two that share the deepest element
 * first, each once. Pure.
 *
 * @param array $boxes paths of child indexes
 * @param array $lines paths of child indexes
 * @return array box index => line index
 */
function pg_file_box_pairs($boxes, $lines)
{
    $found = array();

    foreach ($boxes as $b => $box) {
        foreach ($lines as $l => $line) {
            $shared = 0;

            while (isset($box[$shared], $line[$shared]) && ($box[$shared] === $line[$shared])) {
                $shared++;
            }

            $found[] = array($shared, $b, $l);
        }
    }

    usort($found, function ($x, $y) {
        return ($y[0] - $x[0]) ?: (($x[1] - $y[1]) ?: ($x[2] - $y[2]));
    });

    $pairs = array();

    foreach ($found as $one) {
        if (!isset($pairs[$one[1]]) && !in_array($one[2], $pairs, true)) {
            $pairs[$one[1]] = $one[2];
        }
    }

    return $pairs;
}

/**
 * Adds a line after the box at $path: after the label right behind it, and
 * after the input group or the floating label it stands in, which hold one
 * row.
 *
 * @param array $tree
 * @param array $path child indexes of the box, not empty
 * @param array $line the line's element
 */
function pg_file_box_add_line(&$tree, $path, $line)
{
    $index = array_pop($path);
    $parent = &_pg_form_node_at($tree, $path);

    if ($path && preg_match('/(^|\s)(input-group|form-floating)(\s|$)/', (string) ($parent['props']['cssClass'] ?? ''))) {
        unset($parent);
        $index = array_pop($path);
        $parent = &_pg_form_node_at($tree, $path);
    }

    $at = (int) array_search($index, array_keys($parent['children']), true) + 1;
    $children = array_values($parent['children']);

    if (is_array($children[$at] ?? null) && (strtolower((string) ($children[$at]['props']['tag'] ?? '')) === 'label')) {
        $at++;
    }

    array_splice($children, $at, 0, array($line));
    $parent['children'] = $children;
}

/**
 * The script tag of the check in the browser.
 *
 * @return string HTML
 */
function pg_file_box_script()
{
    return '<script defer src="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_file_box.js?v=' . (int) @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_file_box.js')) . '"></script>';
}

/**
 * Adds the script before the last </body> of a page that draws a file box
 * with a rule; any other page comes back as it was.
 *
 * @param string $content page HTML
 * @return string
 */
function pg_file_box_inject($content)
{
    $content = (string) $content;

    if ((strpos($content, ' data-pg-file-box="') === false) || (strpos($content, '/assets/js/pg_file_box.js') !== false)) {
        return $content;
    }

    $body = strripos($content, '</body>');

    return ($body !== false) ? substr_replace($content, pg_file_box_script() . "\n", $body, 0) : $content . pg_file_box_script();
}
