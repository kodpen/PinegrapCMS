<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Bootstrap 3 to 5.3.8 converter of a Legacy design: one class map and
 * pure functions that turn a page tree, a class list or a stylesheet's
 * selectors from Bootstrap 3 names to their 5.3.8 names, and count what was
 * converted, what stayed and what needs a designer's hand.
 *
 * Nothing here reads or writes the database: the card, the trial design and
 * the page move call these functions on rows they read themselves.
 *
 * Breakpoints are mapped by name (xs to the base, sm, md, lg), as the grid's
 * col-sm-* and col-md-* keep their names in 5.3.8.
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
 * The class map: a Bootstrap 3 name (or a theme name 5.3.8 took over) and
 * its 5.3.8 classes, space separated; '' drops the class. Visibility
 * classes, push/pull and icons are worked by their own rules
 * (pg_lbs_classes()) and are not listed here.
 *
 * @return array  name => replacement
 */
function pg_lbs_class_map()
{
    static $map = null;
    if ($map !== null) return $map;

    $map = array(
        // Helpers and text.
        'pull-left' => 'float-start', 'pull-right' => 'float-end',
        'text-left' => 'text-start', 'text-right' => 'text-end',
        'center-block' => 'd-block mx-auto',
        'sr-only' => 'visually-hidden', 'sr-only-focusable' => 'visually-hidden-focusable',
        'blockquote-reverse' => 'text-end',
        // Buttons.
        'btn-default' => 'btn-light', 'btn-xs' => 'btn-sm', 'btn-block' => 'w-100',
        'btn-group-xs' => 'btn-group-sm', 'btn-group-justified' => 'd-flex',
        // Images and embeds.
        'img-responsive' => 'img-fluid', 'img-circle' => 'rounded-circle', 'img-rounded' => 'rounded',
        'embed-responsive' => 'ratio', 'embed-responsive-16by9' => 'ratio-16x9',
        'embed-responsive-4by3' => 'ratio-4x3', 'embed-responsive-item' => '',
        // Panels and wells to cards, labels to badges.
        'panel' => 'card', 'panel-heading' => 'card-header', 'panel-body' => 'card-body',
        'panel-footer' => 'card-footer', 'panel-title' => 'card-title', 'panel-default' => '',
        'panel-primary' => 'border-primary', 'panel-success' => 'border-success', 'panel-info' => 'border-info',
        'panel-warning' => 'border-warning', 'panel-danger' => 'border-danger', 'panel-group' => '',
        'well' => 'card card-body', 'well-sm' => '', 'well-lg' => '', 'thumbnail' => 'card',
        'label' => 'badge', 'label-default' => 'text-bg-secondary', 'label-primary' => 'text-bg-primary',
        'label-success' => 'text-bg-success', 'label-info' => 'text-bg-info',
        'label-warning' => 'text-bg-warning', 'label-danger' => 'text-bg-danger',
        'jumbotron' => 'p-5 mb-4 bg-body-tertiary rounded-3', 'page-header' => 'pb-2 mt-4 mb-2 border-bottom',
        // Forms.
        'form-group' => 'mb-3', 'control-label' => 'form-label', 'help-block' => 'form-text',
        'form-control-static' => 'form-control-plaintext', 'input-group-addon' => 'input-group-text',
        'input-lg' => 'form-control-lg', 'input-sm' => 'form-control-sm',
        'form-group-lg' => '', 'form-group-sm' => '', 'form-horizontal' => '',
        'checkbox' => 'form-check', 'radio' => 'form-check',
        'checkbox-inline' => 'form-check form-check-inline', 'radio-inline' => 'form-check form-check-inline',
        // Navs, navbars, dropdowns, lists, tables, alerts, progress, media.
        'nav-stacked' => 'flex-column', 'nav-tabs-justified' => 'nav-justified',
        'navbar-default' => 'bg-body-tertiary', 'navbar-inverse' => 'navbar-dark text-bg-dark',
        'navbar-toggle' => 'navbar-toggler', 'navbar-header' => '', 'navbar-right' => 'ms-auto',
        'navbar-left' => 'me-auto', 'navbar-fixed-top' => 'fixed-top', 'navbar-fixed-bottom' => 'fixed-bottom',
        'navbar-static-top' => '', 'navbar-form' => 'd-flex', 'navbar-btn' => '', 'navbar-link' => '',
        'dropdown-menu-right' => 'dropdown-menu-end', 'dropdown-menu-left' => 'dropdown-menu-start',
        'caret' => '', 'table-condensed' => 'table-sm', 'alert-dismissable' => 'alert-dismissible',
        'progress-bar-success' => 'bg-success', 'progress-bar-info' => 'bg-info',
        'progress-bar-warning' => 'bg-warning', 'progress-bar-danger' => 'bg-danger',
        'media' => 'd-flex', 'media-body' => 'flex-grow-1', 'media-left' => 'flex-shrink-0 me-3',
        'media-right' => 'flex-shrink-0 ms-3', 'media-middle' => 'align-self-center',
        'media-bottom' => 'align-self-end', 'media-heading' => 'mt-0', 'media-object' => '',
        'media-list' => 'list-unstyled',
    );

    // The grid: col-xs-N to col-N, offsets to offset-*, the reset of a push
    // or pull (-0) dropped; 5.3.8 has no offset-12 and no base offset-0.
    foreach (array('xs', 'sm', 'md', 'lg') as $bp) {
        $infix = ($bp === 'xs') ? '' : $bp . '-';
        for ($n = 0; $n <= 12; $n++) {
            if ($bp === 'xs' && $n > 0) $map['col-xs-' . $n] = 'col-' . $n;
            $map['col-' . $bp . '-offset-' . $n] = ($n === 12 || ($n === 0 && $bp === 'xs')) ? '' : 'offset-' . $infix . $n;
        }
        $map['col-' . $bp . '-push-0'] = '';
        $map['col-' . $bp . '-pull-0'] = '';
    }

    // Theme names that 5.3.8 owns as !important utilities: the theme's rule
    // would lose to them, so the markup and the sheet copies both get the
    // theme's own name. Never a name this map writes, or a second pass would
    // rename the map's own output.
    foreach (pg_lbs_theme_names() as $name) {
        $map[$name] = 'legacy-' . $name;
    }
    return $map;
}

/**
 * The theme names 5.3.8 took over as !important utilities, found in the
 * starting sites' themes (census, docs/memory/designer/legacy-bootstrap-census.md).
 */
function pg_lbs_theme_names()
{
    return array('bg-primary', 'bg-secondary', 'bg-dark', 'bg-light', 'bg-white',
                 'overflow-hidden', 'align-top', 'align-bottom');
}

/**
 * Glyphicons and Themify icons with a Bootstrap Icons twin.
 *
 * @return array  icon class => Bootstrap Icons name (without bi-)
 */
function pg_lbs_icon_map()
{
    return array(
        'glyphicon-ok' => 'check-lg', 'glyphicon-remove' => 'x-lg', 'glyphicon-search' => 'search',
        'glyphicon-user' => 'person', 'glyphicon-shopping-cart' => 'cart', 'glyphicon-envelope' => 'envelope',
        'glyphicon-home' => 'house', 'glyphicon-star' => 'star-fill', 'glyphicon-star-empty' => 'star',
        'glyphicon-heart' => 'heart-fill', 'glyphicon-heart-empty' => 'heart', 'glyphicon-trash' => 'trash',
        'glyphicon-pencil' => 'pencil', 'glyphicon-plus' => 'plus-lg', 'glyphicon-minus' => 'dash-lg',
        'glyphicon-chevron-left' => 'chevron-left', 'glyphicon-chevron-right' => 'chevron-right',
        'glyphicon-chevron-up' => 'chevron-up', 'glyphicon-chevron-down' => 'chevron-down',
        'glyphicon-arrow-left' => 'arrow-left', 'glyphicon-arrow-right' => 'arrow-right',
        'glyphicon-arrow-up' => 'arrow-up', 'glyphicon-arrow-down' => 'arrow-down',
        'glyphicon-calendar' => 'calendar', 'glyphicon-time' => 'clock', 'glyphicon-lock' => 'lock-fill',
        'glyphicon-info-sign' => 'info-circle-fill', 'glyphicon-question-sign' => 'question-circle-fill',
        'glyphicon-exclamation-sign' => 'exclamation-circle-fill', 'glyphicon-warning-sign' => 'exclamation-triangle-fill',
        'glyphicon-ok-sign' => 'check-circle-fill', 'glyphicon-remove-sign' => 'x-circle-fill',
        'glyphicon-ok-circle' => 'check-circle', 'glyphicon-remove-circle' => 'x-circle',
        'glyphicon-menu-hamburger' => 'list', 'glyphicon-map-marker' => 'geo-alt-fill', 'glyphicon-phone' => 'phone',
        'glyphicon-earphone' => 'telephone-fill', 'glyphicon-download-alt' => 'download', 'glyphicon-upload' => 'upload',
        'glyphicon-refresh' => 'arrow-clockwise', 'glyphicon-cog' => 'gear-fill', 'glyphicon-print' => 'printer',
        'glyphicon-camera' => 'camera-fill', 'glyphicon-picture' => 'image', 'glyphicon-film' => 'film',
        'glyphicon-tag' => 'tag-fill', 'glyphicon-tags' => 'tags-fill', 'glyphicon-comment' => 'chat-fill',
        'glyphicon-log-in' => 'box-arrow-in-right', 'glyphicon-log-out' => 'box-arrow-right',
        'glyphicon-th' => 'grid-3x3-gap-fill', 'glyphicon-th-list' => 'list-ul', 'glyphicon-list' => 'list',
        'glyphicon-globe' => 'globe', 'glyphicon-link' => 'link-45deg', 'glyphicon-eye-open' => 'eye',
        'glyphicon-eye-close' => 'eye-slash', 'glyphicon-thumbs-up' => 'hand-thumbs-up',
        'glyphicon-thumbs-down' => 'hand-thumbs-down', 'glyphicon-file' => 'file-earmark',
        'glyphicon-folder-open' => 'folder2-open', 'glyphicon-folder-close' => 'folder-fill', 'glyphicon-flag' => 'flag-fill',
        'glyphicon-bell' => 'bell-fill', 'glyphicon-gift' => 'gift-fill', 'glyphicon-credit-card' => 'credit-card',
        'glyphicon-share' => 'share', 'glyphicon-share-alt' => 'share-fill', 'glyphicon-play' => 'play-fill',
        'glyphicon-pause' => 'pause-fill', 'glyphicon-stop' => 'stop-fill',
        'ti-facebook' => 'facebook', 'ti-twitter' => 'twitter', 'ti-twitter-alt' => 'twitter', 'ti-youtube' => 'youtube',
        'ti-vimeo' => 'vimeo', 'ti-vimeo-alt' => 'vimeo', 'ti-linkedin' => 'linkedin', 'ti-pinterest' => 'pinterest',
        'ti-pinterest-alt' => 'pinterest', 'ti-dribbble' => 'dribbble', 'ti-instagram' => 'instagram',
        'ti-github' => 'github', 'ti-google' => 'google', 'ti-skype' => 'skype', 'ti-wordpress' => 'wordpress',
        'ti-email' => 'envelope', 'ti-search' => 'search', 'ti-menu' => 'list', 'ti-user' => 'person',
        'ti-heart' => 'heart', 'ti-gift' => 'gift', 'ti-shopping-cart' => 'cart', 'ti-shopping-cart-full' => 'cart-fill',
        'ti-settings' => 'gear', 'ti-lock' => 'lock', 'ti-cloud' => 'cloud', 'ti-palette' => 'palette',
        'ti-layers' => 'layers', 'ti-layers-alt' => 'stack', 'ti-location-arrow' => 'cursor',
        'ti-location-pin' => 'geo-alt', 'ti-comments' => 'chat-dots', 'ti-comment' => 'chat', 'ti-book' => 'book',
        'ti-archive' => 'archive', 'ti-receipt' => 'receipt', 'ti-shield' => 'shield', 'ti-stats-up' => 'graph-up-arrow',
        'ti-world' => 'globe', 'ti-rocket' => 'rocket', 'ti-pulse' => 'activity', 'ti-help-alt' => 'question-circle',
        'ti-id-badge' => 'person-badge', 'ti-notepad' => 'journal-text', 'ti-package' => 'box-seam',
        'ti-panel' => 'sliders', 'ti-infinite' => 'infinity', 'ti-medall' => 'award', 'ti-harddrives' => 'hdd-stack',
        'ti-ruler-pencil' => 'rulers', 'ti-layout-grid4' => 'grid-3x3', 'ti-time' => 'clock', 'ti-check' => 'check-lg',
        'ti-close' => 'x-lg', 'ti-angle-left' => 'chevron-left', 'ti-angle-right' => 'chevron-right',
        'ti-angle-up' => 'chevron-up', 'ti-angle-down' => 'chevron-down', 'ti-arrow-left' => 'arrow-left',
        'ti-arrow-right' => 'arrow-right', 'ti-plus' => 'plus-lg', 'ti-minus' => 'dash-lg', 'ti-mobile' => 'phone',
        'ti-headphone-alt' => 'headset', 'ti-video-camera' => 'camera-video', 'ti-camera' => 'camera',
        'ti-music' => 'music-note', 'ti-calendar' => 'calendar', 'ti-star' => 'star', 'ti-bag' => 'bag',
        'ti-home' => 'house', 'ti-map' => 'map', 'ti-tag' => 'tag', 'ti-download' => 'download', 'ti-upload' => 'upload',
        'ti-share' => 'share', 'ti-link' => 'link-45deg',
    );
}

/**
 * Bootstrap 3 names that 5.3.8 does not know and the map leaves: they stay
 * and are counted, so the report can say what a designer finishes by hand.
 * Push and pull (but -0) and icons with no twin are counted the same way.
 */
function pg_lbs_by_hand_names()
{
    return array('affix', 'carousel-control', 'close', 'dl-horizontal', 'form-control-feedback', 'form-inline',
                 'has-error', 'has-feedback', 'has-success', 'has-warning', 'icon-bar', 'icon-next', 'icon-prev',
                 'input-group-btn', 'list-group-item-heading', 'list-group-item-text', 'nav-divider', 'pager',
                 'popover-content', 'popover-title', 'pre-scrollable', 'progress-striped', 'text-hide', 'text-justify');
}

/**
 * One element's class list converted.
 *
 * @param string $class  the class attribute's value
 * @param array  $rules  for markup no Legacy theme styles (a page type's
 *                       layout): 'theme_names' => false leaves the names of
 *                       pg_lbs_theme_names() alone, 'keep' (names) leaves
 *                       each as written and counts it as kept, 'beside'
 *                       (names) writes each after its 5.3.8 names, 'display'
 *                       is the element's own display (pg_lbs_visibility())
 * @return array  'class' (string), 'converted', 'kept', 'by_hand'
 *                (name => count each)
 */
function pg_lbs_classes($class, $rules = array())
{
    $out = array('class' => '', 'converted' => array(), 'kept' => array(), 'by_hand' => array());
    $tokens = preg_split('/\s+/', trim((string)$class), -1, PREG_SPLIT_NO_EMPTY);
    if (!$tokens) {
        $out['class'] = (string)$class;
        return $out;
    }
    $map = pg_lbs_class_map();
    $icons = pg_lbs_icon_map();
    $by_hand = array_flip(pg_lbs_by_hand_names());
    $have = array_flip($tokens);
    $count = function (&$list, $name) {
        $list[$name] = (isset($list[$name]) ? $list[$name] : 0) + 1;
    };
    $keep = array_flip((array)($rules['keep'] ?? array()));
    $beside = array_flip((array)($rules['beside'] ?? array()));
    // Without a Legacy theme its names are 5.3.8's own utilities.
    $own = (($rules['theme_names'] ?? true) === false) ? array_flip(pg_lbs_theme_names()) : array();

    // The visibility classes of the element become one display set, placed
    // where the first of them stood.
    $visibility = array();
    foreach ($tokens as $t) {
        if (!isset($keep[$t]) && pg_lbs_is_visibility($t)) $visibility[] = $t;
    }
    $display = $visibility ? pg_lbs_visibility($visibility, isset($rules['display']) ? $rules['display'] : 'block') : array();

    $icon_twin = false;
    $result = array();
    $placed = false;
    foreach ($tokens as $t) {
        if (isset($keep[$t])) {
            $count($out['kept'], $t);
            $result[] = $t;
            continue;
        }
        if (isset($own[$t])) {
            $result[] = $t;
            continue;
        }
        if (pg_lbs_is_visibility($t)) {
            if (!$placed) {
                foreach ($display as $d) $result[] = $d;
                $placed = true;
            }
            $count($out['converted'], $t);
            continue;
        }
        if ($t === 'in' && array_intersect(array('fade', 'collapse', 'panel-collapse', 'modal', 'tooltip', 'popover'), $tokens)) {
            $result[] = 'show';
            $count($out['converted'], $t);
            continue;
        }
        if (isset($icons[$t])) {
            $result[] = 'bi';
            $result[] = 'bi-' . $icons[$t];
            $icon_twin = true;
            // An icon kept beside its twin is not converted twice.
            if (!isset($beside[$t]) || !isset($have['bi-' . $icons[$t]])) $count($out['converted'], $t);
            if (isset($beside[$t])) $result[] = $t;
            continue;
        }
        if (isset($map[$t])) {
            $to = preg_split('/\s+/', $map[$t], -1, PREG_SPLIT_NO_EMPTY);
            // What the element already says in its own name is not written
            // over it: 5.3.8 would let btn-light beat the btn-primary beside
            // btn-default, and mb-3 the margin named beside form-group.
            if (($t === 'btn-default' && preg_grep('/^btn-(?:primary|secondary|success|info|warning|danger|light|dark|link|outline-[a-z]+)$/', $tokens))
                || ($t === 'form-group' && preg_grep('/^(?:m|mb|my)-?(?:\d+|auto)$/', $tokens))) {
                $to = array();
            }
            // A name kept beside its 5.3.8 names is not converted twice.
            if (!isset($beside[$t]) || array_diff($to, $tokens)) {
                foreach ($to as $r) $result[] = $r;
                $count($out['converted'], $t);
            }
            if (isset($beside[$t])) $result[] = $t;
            continue;
        }
        if (preg_match('/^col-(xs|sm|md|lg)-(push|pull)-\d+$/', $t) || isset($by_hand[$t])) {
            $count($out['by_hand'], $t);
        } elseif (preg_match('/^glyphicon-/', $t)) {
            $count($out['kept'], $t);
        }
        $result[] = $t;
    }

    // The base class of an icon set goes with its last twin; it stays when
    // an icon of the element has none.
    if ($icon_twin) {
        $twinless = false;
        foreach ($tokens as $t) {
            if ((strpos($t, 'glyphicon-') === 0 || strpos($t, 'ti-') === 0) && !isset($icons[$t])) $twinless = true;
        }
        if (!$twinless && isset($have['glyphicon']) && !isset($keep['glyphicon']) && !isset($beside['glyphicon'])) {
            $result = array_values(array_diff($result, array('glyphicon')));
            $count($out['converted'], 'glyphicon');
        }
    }

    $out['class'] = implode(' ', array_values(array_unique($result)));
    return $out;
}

// A Bootstrap 3 visibility class: hidden-*, visible-*, hidden, hide.
function pg_lbs_is_visibility($t)
{
    return $t === 'hidden' || $t === 'hide'
        || (bool)preg_match('/^(hidden-(xs|sm|md|lg|print)|visible-(xs|sm|md|lg|print)(-block|-inline|-inline-block)?)$/', $t);
}

/**
 * One element's Bootstrap 3 visibility classes as one 5.3.8 display set.
 * visible-* shows the element only at its breakpoints, hidden-* hides it at
 * its own; a breakpoint no class names keeps the element's own display,
 * written d-*-<display> where a hidden one comes before it.
 *
 * @param array  $classes
 * @param string $display  the element's own display, where the caller knows
 *                         its tag: a table cell shown again as a block
 *                         leaves its row. A bare visible-* is a block but on
 *                         a table, a row or a cell, as in Bootstrap 3.
 * @return array  5.3.8 classes in breakpoint order
 */
function pg_lbs_visibility($classes, $display = 'block')
{
    $bps = array('xs', 'sm', 'md', 'lg');
    $state = array_fill_keys($bps, null);
    $print = null;
    $visible = false;
    $shown = (strpos($display, 'table') === 0) ? $display : 'block';
    foreach ($classes as $c) {
        if (preg_match('/^visible-(xs|sm|md|lg)(?:-(block|inline|inline-block))?$/', $c)) $visible = true;
    }
    if ($visible) $state = array_fill_keys($bps, 'none');
    foreach ($classes as $c) {
        if (preg_match('/^visible-(xs|sm|md|lg)(?:-(block|inline|inline-block))?$/', $c, $m)) {
            $state[$m[1]] = isset($m[2]) ? $m[2] : $shown;
        } elseif (preg_match('/^visible-print(?:-(block|inline|inline-block))?$/', $c, $m)) {
            $print = isset($m[1]) ? $m[1] : $shown;
            if (!$visible) $state = array_fill_keys($bps, 'none');
        }
    }
    foreach ($classes as $c) {
        if (preg_match('/^hidden-(xs|sm|md|lg)$/', $c, $m)) $state[$m[1]] = 'none';
        if ($c === 'hidden' || $c === 'hide') $state = array_fill_keys($bps, 'none');
        if ($c === 'hidden-print') $print = 'none';
    }

    $out = array();
    $prev = null;
    foreach ($bps as $bp) {
        $now = $state[$bp];
        if ($now !== $prev) {
            $infix = ($bp === 'xs') ? '' : $bp . '-';
            if ($now !== null) {
                $out[] = 'd-' . $infix . $now;
            } elseif ($bp !== 'xs') {
                $out[] = 'd-' . $infix . $display;
            }
        }
        $prev = $now;
    }
    if ($print !== null) $out[] = 'd-print-' . $print;
    return $out;
}

/**
 * The data attributes Bootstrap's scripts read (without data-): the ones
 * that start a plugin first, then the options beside them.
 */
function pg_lbs_data_names()
{
    return array('toggle', 'dismiss', 'ride', 'slide', 'slide-to', 'spy', 'target', 'parent', 'offset', 'placement',
                 'container', 'trigger', 'backdrop', 'keyboard', 'interval', 'pause', 'wrap');
}

/**
 * The data attributes Bootstrap's scripts read, 3 to 5.3.8.
 */
function pg_lbs_data_attribute($name)
{
    $name = (string)$name;
    if (strncasecmp($name, 'data-', 5) === 0 && in_array(strtolower(substr($name, 5)), pg_lbs_data_names(), true)) {
        return 'data-bs-' . strtolower(substr($name, 5));
    }
    return $name;
}

/**
 * The class and data attributes inside a piece of HTML (a custom HTML
 * node, a heading's text), the rest byte for byte.
 *
 * @return array  'html', 'converted', 'kept', 'by_hand'
 */
function pg_lbs_html($html)
{
    $acc = array('converted' => array(), 'kept' => array(), 'by_hand' => array());
    // The class names the text's own scripts select or change: a state name
    // stays alone, or a removeClass('hidden') would leave d-none behind; any
    // other is written beside its 5.3.8 names.
    $scripted = pg_lbs_layout_script_names((string)$html);
    $scripted = $scripted ? $scripted['classes'] : array();
    // A quoted value may hold ">"; a quote that never closes leaves its tag.
    $out = preg_replace_callback('/<([a-zA-Z][a-zA-Z0-9-]*)(?:"[^"]*"|\'[^\']*\'|[^<>"\'])*+>/', function ($tag) use (&$acc, $scripted) {
        // An element hidden at one width is shown again as its tag's display.
        $display = pg_lbs_layout_display(strtolower($tag[1]));
        $t = preg_replace_callback('/(\sclass\s*=\s*)(["\'])(.*?)\2/s', function ($m) use (&$acc, $display, $scripted) {
            $rules = array('display' => $display, 'keep' => array(), 'beside' => array());
            foreach ($scripted ? preg_split('/\s+/', $m[3], -1, PREG_SPLIT_NO_EMPTY) : array() as $name) {
                if (!isset($scripted[$name])) continue;
                if ($name === 'in' || pg_lbs_is_visibility($name)) $rules['keep'][] = $name; else $rules['beside'][] = $name;
            }
            $c = pg_lbs_classes($m[3], $rules);
            pg_lbs_add_counts($acc, $c);
            return $m[1] . $m[2] . $c['class'] . $m[2];
        }, $tag[0]);
        return preg_replace_callback('/(\s)(data-[a-zA-Z-]+)(?=\s*=)/', function ($m) use (&$acc) {
            $new = pg_lbs_data_attribute($m[2]);
            if ($new !== $m[2]) $acc['converted'][$m[2]] = (isset($acc['converted'][$m[2]]) ? $acc['converted'][$m[2]] : 0) + 1;
            return $m[1] . $new;
        }, $t);
    }, (string)$html);
    $acc['html'] = ($out === null) ? (string)$html : $out;
    return $acc;
}

// Adds one result's counts to an accumulator of the same keys.
function pg_lbs_add_counts(&$acc, $r)
{
    foreach (array('converted', 'kept', 'by_hand') as $k) {
        foreach ((array)($r[$k] ?? array()) as $name => $n) {
            $acc[$k][$name] = (isset($acc[$k][$name]) ? $acc[$k][$name] : 0) + $n;
        }
    }
}

/**
 * A page tree (or a shared part's tree) converted: each node's class, the
 * class and data attributes in its HTML text and its _attrs; the li items of
 * a list-inline get list-inline-item. A placed part (shared_ref) is left as
 * it is: its own tree is converted on its own.
 *
 * @param array $tree
 * @return array  'tree', 'converted', 'kept', 'by_hand'
 */
function pg_lbs_tree($tree)
{
    $acc = array('converted' => array(), 'kept' => array(), 'by_hand' => array());
    $walk = function ($node) use (&$walk, &$acc) {
        if (!is_array($node) || ($node['type'] ?? '') === 'shared_ref') return $node;
        if (isset($node['props']) && is_array($node['props'])) {
            // An element hidden at one width is shown again as its tag's
            // display: a table cell made a block leaves its row.
            $tag = is_string($node['props']['tag'] ?? null) ? strtolower($node['props']['tag']) : '';
            $display = array('display' => pg_lbs_layout_display($tag));
            foreach ($node['props'] as $k => $v) {
                if ($k === 'cssClass' && is_string($v)) {
                    $c = pg_lbs_classes($v, $display);
                    pg_lbs_add_counts($acc, $c);
                    $node['props'][$k] = $c['class'];
                } elseif ($k === '_attrs' && is_array($v)) {
                    foreach ($v as $i => $a) {
                        if (!is_array($a) || !isset($a['name'])) continue;
                        if ($a['name'] === 'class' && is_string($a['value'] ?? null)) {
                            $c = pg_lbs_classes($a['value'], $display);
                            pg_lbs_add_counts($acc, $c);
                            $node['props'][$k][$i]['value'] = $c['class'];
                            continue;
                        }
                        $new = pg_lbs_data_attribute($a['name']);
                        if ($new !== $a['name']) {
                            $acc['converted'][$a['name']] = (isset($acc['converted'][$a['name']]) ? $acc['converted'][$a['name']] : 0) + 1;
                            $node['props'][$k][$i]['name'] = $new;
                        }
                    }
                } elseif (is_string($v) && strpos($v, '<') !== false) {
                    $h = pg_lbs_html($v);
                    pg_lbs_add_counts($acc, $h);
                    $node['props'][$k] = $h['html'];
                }
            }
        }
        if (!empty($node['children']) && is_array($node['children'])) {
            $inline = preg_match('/(^|\s)list-inline(\s|$)/', (string)($node['props']['cssClass'] ?? '')) === 1;
            foreach ($node['children'] as $i => $child) {
                $child = $walk($child);
                if ($inline && is_array($child) && ($child['type'] ?? '') === 'semantic' && strtolower((string)($child['props']['tag'] ?? '')) === 'li') {
                    $cls = trim((string)($child['props']['cssClass'] ?? ''));
                    if (!preg_match('/(^|\s)list-inline-item(\s|$)/', $cls)) {
                        $child['props']['cssClass'] = trim('list-inline-item ' . $cls);
                        $acc['converted']['list-inline'] = (isset($acc['converted']['list-inline']) ? $acc['converted']['list-inline'] : 0) + 1;
                    }
                }
                $node['children'][$i] = $child;
            }
        }
        return $node;
    };
    $acc['tree'] = $walk($tree);
    return $acc;
}

/**
 * A stylesheet's selectors renamed by the map, the rest byte for byte:
 * declarations, comments, strings, @font-face and @keyframes are not read.
 * A class the map drops, and the visibility, push/pull and icon classes, are
 * left in the selector and counted as kept.
 *
 * @param string        $css
 * @param callable|null $selectors  run on each rule's renamed selector list
 *                                  (pg_lbs_twin_selectors() for a trial's
 *                                  copies); null for none
 * @return array  'css', 'converted', 'kept'
 */
function pg_lbs_css($css, $selectors = null)
{
    $css = (string)$css;
    $map = pg_lbs_class_map();
    $acc = array('converted' => array(), 'kept' => array());

    $rename = function ($prelude) use ($map, &$acc) {
        // Comments and the quoted strings of attribute selectors are left as
        // they are.
        $parts = preg_split('/(\/\*.*?\*\/|"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\')/s', $prelude, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $i => $p) {
            if ($i % 2 === 1) continue;
            $parts[$i] = preg_replace_callback('/\.(-?[_a-zA-Z][_a-zA-Z0-9-]*)/', function ($m) use ($map, &$acc) {
                $name = $m[1];
                if (isset($map[$name]) && $map[$name] !== '') {
                    $acc['converted'][$name] = (isset($acc['converted'][$name]) ? $acc['converted'][$name] : 0) + 1;
                    return '.' . implode('.', preg_split('/\s+/', $map[$name], -1, PREG_SPLIT_NO_EMPTY));
                }
                if (isset($map[$name]) || pg_lbs_is_visibility($name) || preg_match('/^col-(xs|sm|md|lg)-(push|pull)-\d+$/', $name)) {
                    $acc['kept'][$name] = (isset($acc['kept'][$name]) ? $acc['kept'][$name] : 0) + 1;
                }
                return $m[0];
            }, $p);
        }
        return implode('', $parts);
    };

    $out = '';
    $n = strlen($css);
    $i = 0;
    $start = 0;          // where the current prelude starts
    $stack = array();    // 'rules' (top level, @media...) or 'skip'
    $context = function () use (&$stack) {
        return $stack ? end($stack) : 'rules';
    };
    while ($i < $n) {
        $c = $css[$i];
        if ($c === '/' && $i + 1 < $n && $css[$i + 1] === '*') {
            $end = strpos($css, '*/', $i + 2);
            $i = ($end === false) ? $n : $end + 2;
            continue;
        }
        if ($c === '"' || $c === "'") {
            for ($i++; $i < $n && $css[$i] !== $c; $i++) {
                if ($css[$i] === '\\') $i++;
            }
            $i++;
            continue;
        }
        if ($c === '{') {
            if ($context() === 'rules') {
                $prelude = substr($css, $start, $i - $start);
                $trim = ltrim(preg_replace('#/\*.*?\*/#s', '', $prelude));
                if ($trim !== '' && $trim[0] === '@') {
                    $stack[] = preg_match('/^@(media|supports|layer|container|document|-moz-document)\b/i', $trim) ? 'rules' : 'skip';
                    $out .= $prelude;
                } else {
                    $stack[] = 'skip';
                    $out .= ($selectors !== null) ? (string)call_user_func($selectors, $rename($prelude)) : $rename($prelude);
                }
            } else {
                $stack[] = 'skip';
                $out .= substr($css, $start, $i - $start);
            }
            $out .= '{';
            $i++;
            $start = $i;
            continue;
        }
        if ($c === '}') {
            $out .= substr($css, $start, $i + 1 - $start);
            array_pop($stack);
            $i++;
            $start = $i;
            continue;
        }
        if ($c === ';' && $context() === 'rules') {
            $out .= substr($css, $start, $i + 1 - $start);
            $i++;
            $start = $i;
            continue;
        }
        $i++;
    }
    $out .= substr($css, $start);
    $acc['css'] = $out;
    return $acc;
}

/**
 * The counts of several conversions (trees, sheets) as one report.
 *
 * @param array $results  each with 'converted', 'kept', 'by_hand'
 * @return array  'converted', 'kept', 'by_hand' (name => count, most first)
 *                and 'totals' (the three sums)
 */
function pg_lbs_report($results)
{
    $acc = array('converted' => array(), 'kept' => array(), 'by_hand' => array());
    foreach ((array)$results as $r) pg_lbs_add_counts($acc, (array)$r);
    $totals = array();
    foreach (array('converted', 'kept', 'by_hand') as $k) {
        arsort($acc[$k]);
        $totals[$k] = array_sum($acc[$k]);
    }
    $acc['totals'] = $totals;
    return $acc;
}

/**
 * Bootstrap 3 names a site also gives its own meaning. In a page type's
 * markup they are converted only where Bootstrap 3's shape shows
 * (pg_lbs_layout_classes()); a bare one stays and is counted as kept.
 */
function pg_lbs_layout_ambiguous_names()
{
    return array('label', 'checkbox', 'radio', 'panel', 'well', 'media', 'thumbnail', 'caret');
}

/**
 * The values with which a data attribute starts one of Bootstrap 3's
 * plugins that 5.3.8 still has; an empty list takes any value. Other
 * libraries use the same attribute names (data-toggle="lightbox").
 */
function pg_lbs_layout_triggers()
{
    return array(
        'data-toggle' => array('modal', 'dropdown', 'tab', 'pill', 'collapse', 'tooltip', 'popover', 'button', 'buttons'),
        'data-dismiss' => array('modal', 'alert'),
        'data-ride' => array('carousel'),
        'data-slide' => array('prev', 'next'),
        'data-slide-to' => array(),
        'data-spy' => array('scroll'),
    );
}

/**
 * A Legacy theme's own form widgets that hold a drawn icon: the chevron of
 * a .select-option and the tick of a .check-box's .unchecked box. The
 * theme's sheet lays the icon over the field and shows the tick only when
 * the box is ticked. A page that does not load that sheet would show a
 * Bootstrap Icons twin beside the field instead, a tick beside every box,
 * ticked or not, so the icon right inside such a widget keeps its name and
 * is counted as kept.
 */
function pg_lbs_layout_theme_widgets()
{
    return array('select-option', 'unchecked');
}

/**
 * One tag's class list by the rules of a page type's markup: the map
 * without the theme names, an ambiguous name only in Bootstrap 3's shape,
 * and no name taken from a script that uses it.
 *
 * @param string $class
 * @param bool   $block     the element is Bootstrap 3's checkbox or radio
 *                          block (pg_lbs_layout_choice_block())
 * @param array  $scripted  class names the markup's own scripts select or
 *                          change (name => true)
 * @param string $display   the element's own display (pg_lbs_layout_display())
 * @param bool   $drawn     the element is the icon of a theme widget
 *                          (pg_lbs_layout_theme_widgets()): its icon names stay
 * @param array  $shape     what the element's tag and parent ask
 *                          (pg_lbs_layout_shapes()): 'rename' (name => 5.3.8
 *                          names), 'add' (names), 'handled' and 'count'
 *                          (Bootstrap 3 names of the shape)
 * @return array  as pg_lbs_classes(), and 'shaped': the shape changed the list
 */
function pg_lbs_layout_classes($class, $block = false, $scripted = array(), $display = 'block', $drawn = false, $shape = array())
{
    $tokens = preg_split('/\s+/', trim((string)$class), -1, PREG_SPLIT_NO_EMPTY);
    $map = pg_lbs_class_map();
    $icons = $drawn ? pg_lbs_icon_map() : array();
    $ambiguous = array_flip(pg_lbs_layout_ambiguous_names());
    $keep = array();
    $beside = array();
    foreach ($tokens as $t) {
        if (isset($ambiguous[$t]) && !($block && ($t === 'checkbox' || $t === 'radio'))) {
            // Bootstrap 3's shape on the element itself: a partner name of
            // the map (label label-success, panel panel-default, well well-sm).
            $partner = false;
            foreach ($tokens as $p) {
                if (isset($map[$p]) && strpos($p, $t . '-') === 0) $partner = true;
            }
            if (!$partner) {
                $keep[] = $t;
                continue;
            }
        }
        if ($drawn && ($t === 'glyphicon' || isset($icons[$t]))) {
            $keep[] = $t;
            continue;
        }
        if (isset($scripted[$t])) {
            // A script that takes "hidden" or "in" off would leave the 5.3.8
            // name behind, so a state name stays alone; any other name is
            // found beside its 5.3.8 names.
            if ($t === 'in' || pg_lbs_is_visibility($t)) $keep[] = $t; else $beside[] = $t;
        }
    }
    $r = pg_lbs_classes($class, array('theme_names' => false, 'keep' => $keep, 'beside' => $beside, 'display' => $display));
    $r['shaped'] = false;
    if (!$shape) return $r;

    // The names the tag or the parent decides, over the map's result. A name
    // renamed here is converted where it was written (form-control on a
    // select), or was counted already under the name the map took it from
    // (input-sm, which the map wrote as form-control-sm).
    $written = array_flip($tokens);
    $rename = isset($shape['rename']) ? $shape['rename'] : array();
    $before = preg_split('/\s+/', $r['class'], -1, PREG_SPLIT_NO_EMPTY);
    $after = array();
    foreach ($before as $t) {
        if (!isset($rename[$t])) {
            $after[] = $t;
            continue;
        }
        foreach (preg_split('/\s+/', $rename[$t], -1, PREG_SPLIT_NO_EMPTY) as $new) $after[] = $new;
        if (isset($scripted[$t])) $after[] = $t;
        unset($r['by_hand'][$t]);
        if (isset($written[$t])) $r['converted'][$t] = (isset($r['converted'][$t]) ? $r['converted'][$t] : 0) + 1;
    }
    foreach (isset($shape['add']) ? $shape['add'] : array() as $new) $after[] = $new;
    $after = array_values(array_unique($after));
    foreach (isset($shape['handled']) ? $shape['handled'] : array() as $name) unset($r['by_hand'][$name]);
    foreach (isset($shape['count']) ? $shape['count'] : array() as $name) {
        $r['converted'][$name] = (isset($r['converted'][$name]) ? $r['converted'][$name] : 0) + 1;
    }
    if ($after !== $before) {
        $r['class'] = implode(' ', $after);
        $r['shaped'] = true;
    }
    return $r;
}

/**
 * The display a tag has by itself, as far as 5.3.8 has a d-* name for it:
 * what an element hidden at one width is shown as at the next.
 */
function pg_lbs_layout_display($tag)
{
    static $displays = null;
    if ($displays === null) {
        $displays = array('table' => 'table', 'tr' => 'table-row', 'td' => 'table-cell', 'th' => 'table-cell')
            + array_fill_keys(array('img', 'button', 'input', 'select', 'textarea'), 'inline-block')
            + array_fill_keys(array('a', 'abbr', 'b', 'cite', 'code', 'em', 'i', 'label', 'mark', 'q', 's', 'small', 'span',
                                    'strong', 'sub', 'sup', 'time', 'u'), 'inline');
    }
    return isset($displays[$tag]) ? $displays[$tag] : 'block';
}

/**
 * The names the inline scripts of a piece of markup use: the classes they
 * select or change and the Bootstrap data attributes they read. The pass
 * leaves each findable.
 *
 * @return array|null  'classes' and 'attributes' (name => true each); null
 *                     when the scripts cannot be read
 */
function pg_lbs_layout_script_names($html)
{
    $names = array('classes' => array(), 'attributes' => array());
    if (stripos($html, '<script') === false) return $names;
    if (preg_match_all('~<script\b[^>]*+>(.*?)</script\b~is', $html, $scripts) === false) return null;
    $literal = '~"(?:[^"\\\\\n]|\\\\.)*+"|\'(?:[^\'\\\\\n]|\\\\.)*+\'~';
    $family = implode('|', array_map('preg_quote', pg_lbs_data_names()));
    foreach ($scripts[1] as $js) {
        if (trim($js) === '') continue;
        // Class selectors and data attributes inside the string literals.
        if (preg_match_all($literal, $js, $literals) === false) return null;
        foreach ($literals[0] as $text) {
            if (preg_match_all('~\.(-?[a-zA-Z_][\w-]*)~', $text, $m)) $names['classes'] += array_fill_keys($m[1], true);
            if (preg_match_all('~data-(?:' . $family . ')(?![\w-])~i', $text, $m)) $names['attributes'] += array_fill_keys(array_map('strtolower', $m[0]), true);
        }
        // The names a class method is given.
        if (preg_match_all('~(?:addClass|removeClass|toggleClass|hasClass|classList\s*\.\s*(?:add|remove|toggle|contains|replace))\s*\(([^()]*)~', $js, $calls) === false) return null;
        foreach ($calls[1] as $arguments) {
            if (!preg_match_all($literal, $arguments, $m)) continue;
            foreach ($m[0] as $text) {
                $names['classes'] += array_fill_keys(preg_split('/\s+/', substr($text, 1, -1), -1, PREG_SPLIT_NO_EMPTY), true);
            }
        }
        // jQuery's .data('target') reads data-target.
        if (preg_match_all('~\.data\(\s*["\'](' . $family . '|slideTo)["\']~', $js, $m)) {
            foreach ($m[1] as $name) $names['attributes']['data-' . ($name === 'slideTo' ? 'slide-to' : $name)] = true;
        }
    }
    return $names;
}

/**
 * The patterns of the layout pass: a start tag and one attribute, read as a
 * browser reads them. A value may hold ">", and a class= inside another
 * attribute's value is no attribute. An attribute whose quote never closes
 * matches nothing, so its tag fails and the pass with it.
 */
function pg_lbs_layout_patterns()
{
    static $patterns = null;
    if ($patterns === null) {
        $s = ' \t\n\f\r';
        $value = '"[^"]*+"|\'[^\']*+\'|[^' . $s . '>"\'][^' . $s . '>]*+';
        $name = '[^' . $s . '/>][^' . $s . '/>=]*+';
        $patterns = array(
            'tag' => '~\G<([a-zA-Z][^' . $s . '/>]*+)((?:[' . $s . '/]++|' . $name
                . '(?:[' . $s . ']*+=[' . $s . ']*+(?:' . $value . '|(?=>))|(?![' . $s . ']*+=)))*+)>~',
            'attribute' => '~(' . $name . ')(?:([' . $s . ']*+=[' . $s . ']*+)(' . $value . ')?+)?+~',
        );
    }
    return $patterns;
}

/**
 * Whether the element opened right before $after is one of Bootstrap 3's
 * checkbox or radio blocks: its first tag is an input of the type, or a
 * label that opens with one. A site's own .radio around other markup is not.
 * In a layout file's text the marks of PHP blocks count as white space.
 */
function pg_lbs_layout_choice_block($html, $after, $type)
{
    $gap = '(?:[ \t\n\f\r]|\x01\d+\x01)*+';
    return preg_match('~\G' . $gap . '(?:<label\b[^>]*+>' . $gap . ')?+<input\b[^>]*\stype\s*=\s*["\']?' . $type . '(?![\w-])~i', $html, $m, 0, $after) === 1;
}

/**
 * One start tag's attributes by the layout rules: its class attribute and,
 * where Bootstrap 3's scripts read the tag, the data-toggle family. Every
 * other attribute is returned byte for byte.
 *
 * @param string $tag       the tag's name, lower case
 * @param string $attrs     the text between the name and ">"
 * @param string $html      the markup, for a look past the tag
 * @param int    $after     where the tag ends in it
 * @param array  $scripted  pg_lbs_layout_script_names()
 * @param array  $acc       counts, added to
 * @param array  $memo      class lists converted so far
 * @param bool   $drawn     the tag is the first inside a theme widget
 *                          (pg_lbs_layout_theme_widgets())
 * @param bool   $widget    set: the tag opens a theme widget
 * @param array  $shape     what the tag and its parent ask (pg_lbs_layout_shapes())
 * @param array  $found     the attributes as read already (pg_lbs_layout_elements())
 * @return string|null  the attribute text; null when it cannot be read
 */
function pg_lbs_layout_attributes($tag, $attrs, $html, $after, $scripted, &$acc, &$memo, $drawn = false, &$widget = null, $shape = array(), $found = null)
{
    $patterns = pg_lbs_layout_patterns();
    if ($found === null && preg_match_all($patterns['attribute'], $attrs, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === false) return null;

    // A browser reads the first of a repeated attribute.
    $values = array();
    $class = null;
    $family = array();
    foreach ($found as $k => $a) {
        $name = strtolower($a[1][0]);
        if (isset($values[$name])) continue;
        $value = isset($a[3]) ? $a[3][0] : '';
        if ($value !== '' && ($value[0] === '"' || $value[0] === "'")) $value = substr($value, 1, -1);
        $values[$name] = $value;
        if ($name === 'class') {
            if (isset($a[3])) $class = $k;
        } elseif (strncmp($name, 'data-', 5) === 0 && pg_lbs_data_attribute($name) !== $name) {
            $family[$k] = pg_lbs_data_attribute($name);
        }
    }

    // Applied from the end: key offset * 2, plus 1 for a replacement, so an
    // attribute written twice at the end of one attribute never lands inside
    // the next one's name when no white space parts them.
    $edits = array();   // key => array(offset, length, text)
    $widget = false;
    if ($class !== null) {
        $value = $values['class'];
        $widget = (bool)array_intersect(pg_lbs_layout_theme_widgets(), preg_split('/\s+/', $value, -1, PREG_SPLIT_NO_EMPTY));
        // A class list PHP writes in part, in a layout file's text.
        if (isset($acc['php']) && strpos($value, "\x01") !== false) $acc['php']++;
        $block = $tag !== 'input' && preg_match('/(?:^|\s)(checkbox|radio)(?:\s|$)/', $value, $m)
            && pg_lbs_layout_choice_block($html, $after, $m[1]);
        $display = pg_lbs_layout_display($tag);
        $key = ($block ? '1' : '0') . ($drawn ? '1' : '0') . $display . ' ' . $value . ($shape ? "\x02" . json_encode($shape) : '');
        if (!isset($memo[$key])) $memo[$key] = pg_lbs_layout_classes($value, $block, $scripted['classes'], $display, $drawn, $shape);
        pg_lbs_add_counts($acc, $memo[$key]);
        // A list with nothing to convert keeps its bytes, white space too.
        if ($memo[$key]['converted'] || $memo[$key]['shaped']) {
            $written = $found[$class][3][0];
            $new = $memo[$key]['class'];
            $quote = ($written[0] === '"' || $written[0] === "'") ? $written[0] : (($new === '' || strpos($new, ' ') !== false) ? '"' : '');
            $at = $found[$class][3][1];
            $edits[$at * 2 + 1] = array($at, strlen($written), $quote . $new . $quote);
        }
    } elseif (!empty($shape['add']) && pg_lbs_layout_class_writable($attrs, isset($values['class']) ? false : null)) {
        // An element Bootstrap 3 styled through its parent alone gets the
        // class attribute 5.3.8 needs, after its last attribute.
        $last = $found ? $found[count($found) - 1][0] : array('', 0);
        $at = $last[1] + strlen($last[0]);
        $edits[$at * 2] = array($at, 0, ' class="' . implode(' ', $shape['add']) . '"');
        foreach (isset($shape['count']) ? $shape['count'] : array() as $name) {
            $acc['converted'][$name] = (isset($acc['converted'][$name]) ? $acc['converted'][$name] : 0) + 1;
        }
    }

    if ($family) {
        // Bootstrap's scripts read the tag: it starts a plugin, or it is the
        // modal or the carousel that carries its own options.
        $reads = (bool)array_intersect(array('modal', 'carousel'), preg_split('/\s+/', isset($values['class']) ? $values['class'] : '', -1, PREG_SPLIT_NO_EMPTY));
        foreach (pg_lbs_layout_triggers() as $trigger => $starts) {
            if (isset($values[$trigger]) && (!$starts || in_array($values[$trigger], $starts, true))) $reads = true;
        }
        foreach ($reads ? $family : array() as $k => $new) {
            $old = strtolower($found[$k][1][0]);
            // Already written under its 5.3.8 name too.
            if (isset($values[$new])) continue;
            $acc['converted'][$old] = (isset($acc['converted'][$old]) ? $acc['converted'][$old] : 0) + 1;
            if (isset($scripted['attributes'][$old])) {
                // A script reads the old name: the attribute is written twice.
                $at = $found[$k][0][1] + strlen($found[$k][0][0]);
                $text = ' ' . $new . substr($found[$k][0][0], strlen($found[$k][1][0]));
                // After the class attribute written at the same place.
                if (isset($edits[$at * 2])) $text = $edits[$at * 2][2] . $text;
                $edits[$at * 2] = array($at, 0, $text);
            } else {
                $at = $found[$k][1][1];
                $edits[$at * 2 + 1] = array($at, strlen($found[$k][1][0]), $new);
            }
        }
    }

    krsort($edits);
    foreach ($edits as $edit) {
        $attrs = substr_replace($attrs, $edit[2], $edit[0], $edit[1]);
    }
    return $attrs;
}

/**
 * Whether a start tag can be given class names: it has a class attribute
 * with a value, or none at all and no PHP block in a layout file's text
 * that may write one (`<input <?=$attributes?>>`; a block inside a quoted
 * value writes none).
 *
 * @param string            $attrs  the text between the tag's name and ">"
 * @param string|false|null $class  the class attribute's value, false
 *                                  when it has none, null without one
 */
function pg_lbs_layout_class_writable($attrs, $class)
{
    if (is_string($class)) return true;
    if ($class === false) return false;
    $bare = preg_replace('~"[^"]*+"|\'[^\']*+\'~', '', $attrs);
    return $bare !== null && strpos($bare, "\x01") === false;
}

/**
 * The start tags of a piece of markup with the element each opens in: as a
 * browser nests them, but lighter. A void element and the inside of script,
 * style, textarea and pre hold no element; an end tag closes the nearest
 * open element of its name and every one opened inside it, and one with no
 * open element of its name is passed over; an li, dt, dd, option, row or
 * cell closes the one of its kind still open in the same list or table, and
 * a block closes an open p.
 *
 * @param string $html
 * @return array|null  per start tag: 'lt' and 'end' (where it starts and
 *                     ends), 'name' (as written), 'tag' (lower case),
 *                     'attrs', 'found' (its attributes as
 *                     pg_lbs_layout_patterns() reads them, where it has a
 *                     class or is an input), 'class' (the first class attribute's value,
 *                     false when it has none, null without one), 'type' (an
 *                     input's), 'parent' (its index, -1 at the top), 'kids'
 *                     (the indexes of the elements right inside it); null
 *                     when a tag cannot be read
 */
function pg_lbs_layout_elements($html)
{
    static $raw = array('script' => 1, 'style' => 1, 'textarea' => 1, 'pre' => 1, 'title' => 1, 'xmp' => 1,
                        'iframe' => 1, 'noembed' => 1, 'noframes' => 1);
    static $void = array('area' => 1, 'base' => 1, 'br' => 1, 'col' => 1, 'embed' => 1, 'hr' => 1, 'img' => 1,
                         'input' => 1, 'link' => 1, 'meta' => 1, 'param' => 1, 'source' => 1, 'track' => 1, 'wbr' => 1);
    // The elements a start tag closes (names) and where the search stops.
    static $closes = array(
        'li' => array(array('li'), array('ul', 'ol', 'menu')),
        'dt' => array(array('dt', 'dd'), array('dl')),
        'dd' => array(array('dt', 'dd'), array('dl')),
        'option' => array(array('option'), array('select', 'datalist', 'optgroup')),
        'optgroup' => array(array('optgroup', 'option'), array('select')),
        'tr' => array(array('tr'), array('table', 'thead', 'tbody', 'tfoot')),
        'td' => array(array('td', 'th'), array('tr', 'table')),
        'th' => array(array('td', 'th'), array('tr', 'table')),
        'thead' => array(array('thead', 'tbody', 'tfoot'), array('table')),
        'tbody' => array(array('thead', 'tbody', 'tfoot'), array('table')),
        'tfoot' => array(array('thead', 'tbody', 'tfoot'), array('table')),
    );
    static $blocks = null;
    if ($blocks === null) {
        $blocks = array_flip(array('address', 'article', 'aside', 'blockquote', 'center', 'details', 'dialog', 'dir', 'div',
                                   'dl', 'dd', 'dt', 'fieldset', 'figcaption', 'figure', 'footer', 'form', 'h1', 'h2', 'h3',
                                   'h4', 'h5', 'h6', 'header', 'hgroup', 'hr', 'li', 'main', 'menu', 'nav', 'ol', 'p', 'pre',
                                   'section', 'summary', 'table', 'ul'));
    }
    $patterns = pg_lbs_layout_patterns();
    $els = array();
    $open = array();     // indexes of the open elements, innermost last
    $opened = array();   // tag => how many of the open elements have it
    $n = strlen($html);
    $i = 0;
    $close = function ($names, $stops) use (&$open, &$opened, &$els) {
        for ($j = count($open) - 1; $j >= 0; $j--) {
            $tag = $els[$open[$j]]['tag'];
            if (in_array($tag, $names, true)) {
                foreach (array_splice($open, $j) as $k) $opened[$els[$k]['tag']]--;
                return;
            }
            if (in_array($tag, $stops, true)) return;
        }
    };
    while ($i < $n && ($lt = strpos($html, '<', $i)) !== false) {
        $c = ($lt + 1 < $n) ? $html[$lt + 1] : '';
        if ($c === '!' || $c === '?' || $c === '/') {
            // A comment, a declaration or an end tag. A comment that never
            // closes runs to the end, as a browser reads it; an end tag that
            // never closes is a broken tag.
            $comment = substr_compare($html, '<!--', $lt, 4) === 0;
            $end = strpos($html, $comment ? '-->' : '>', $lt + 2);
            if ($end === false) {
                if ($c === '/' && $lt + 2 < $n && ctype_alpha($html[$lt + 2])) return null;
                break;
            }
            if ($c === '/' && $lt + 2 < $n && ctype_alpha($html[$lt + 2])) {
                $name = strtolower(substr($html, $lt + 2, strcspn($html, " \t\n\f\r/>", $lt + 2)));
                if ($open && $els[$open[count($open) - 1]]['tag'] === $name) {
                    array_pop($open);
                    $opened[$name]--;
                } elseif (!empty($opened[$name])) {
                    $close(array($name), array());
                }
            }
            $i = $end + ($comment ? 3 : 1);
            continue;
        }
        if (!ctype_alpha($c)) {
            $i = $lt + 1;
            continue;
        }
        if (preg_match($patterns['tag'], $html, $m, 0, $lt) !== 1) return null;
        $i = $lt + strlen($m[0]);
        $tag = strtolower($m[1]);
        if (isset($closes[$tag])) {
            foreach ($closes[$tag][0] as $name) {
                if (!empty($opened[$name])) {
                    $close($closes[$tag][0], $closes[$tag][1]);
                    break;
                }
            }
        }
        if (isset($blocks[$tag]) && !empty($opened['p'])) $close(array('p'), array('button', 'table', 'td', 'th', 'caption', 'object', 'template', 'svg', 'math'));

        $class = null;
        $type = '';
        $found = null;
        if (stripos($m[2], 'class') !== false || $tag === 'input') {
            if (preg_match_all($patterns['attribute'], $m[2], $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === false) return null;
            foreach ($found as $a) {
                $name = strtolower($a[1][0]);
                if ($name !== 'class' && $name !== 'type') continue;
                $value = isset($a[3]) ? $a[3][0] : '';
                if ($value !== '' && ($value[0] === '"' || $value[0] === "'")) $value = substr($value, 1, -1);
                if ($name === 'class' && $class === null) $class = isset($a[3]) ? $value : false;
                if ($name === 'type' && $type === '') $type = strtolower(trim($value));
            }
        }
        $k = count($els);
        $parent = $open ? $open[count($open) - 1] : -1;
        $els[$k] = array('lt' => $lt, 'end' => $i, 'name' => $m[1], 'tag' => $tag, 'attrs' => $m[2], 'found' => $found,
                         'class' => $class, 'type' => $type, 'parent' => $parent, 'kids' => array());
        if ($parent >= 0) $els[$parent]['kids'][] = $k;

        if (isset($raw[$tag])) {
            // What such an element holds is not markup: on to its end tag.
            $ends = preg_match('~</' . $tag . '(?=[ \t\n\f\r/>])~i', $html, $e, PREG_OFFSET_CAPTURE, $i);
            if ($ends === false) return null;
            if ($ends === 0) break;
            $i = $e[0][1];
            continue;
        }
        // Inside svg and math, "/>" closes the tag.
        if (isset($void[$tag]) || ((!empty($opened['svg']) || !empty($opened['math'])) && substr(rtrim($m[2]), -1) === '/')) continue;
        $open[] = $k;
        $opened[$tag] = isset($opened[$tag]) ? $opened[$tag] + 1 : 1;
    }
    return $els;
}

/**
 * The order 5.3.8 gives a row's columns for Bootstrap 3's push and pull:
 * where, at each width, a column is drawn once pushed or pulled. Only a
 * move that reorders whole columns has one (the swap of a sidebar and its
 * content); a move that leaves a gap or an overlap, a row with an offset or
 * an order of its own, or more columns than 5.3.8 has orders for, has none.
 *
 * @param array $columns  each column's class names (name => true), in the
 *                        order they are written
 * @return array|null  per column: breakpoint (xs, sm, md, lg) => its place
 *                     from 0, where it differs from the width below; null
 *                     when nothing moves or the move is no reorder
 */
function pg_lbs_layout_column_orders($columns)
{
    $bps = array('xs', 'sm', 'md', 'lg');
    $columns = array_values($columns);
    $n = count($columns);
    if ($n < 2 || $n > 6) return null;
    $width = array();
    $move = array();
    $moved = false;
    foreach ($columns as $i => $names) {
        $w = 12;
        $p = 0;
        foreach (array_keys($names) as $name) {
            if (preg_match('/^(?:col-[a-z]+-)?(?:offset|order)-/', $name)) return null;
        }
        // A width or a move holds from its breakpoint up.
        foreach ($bps as $bp) {
            foreach (array_keys($names) as $name) {
                if (preg_match('/^col-' . $bp . '-(\d+)$/', $name, $m)) $w = (int)$m[1];
                if (preg_match('/^col-' . $bp . '-(push|pull)-(\d+)$/', $name, $m)) $p = ($m[1] === 'push' ? 1 : -1) * (int)$m[2];
            }
            $width[$i][$bp] = $w;
            $move[$i][$bp] = $p;
            if ($p) $moved = true;
        }
    }
    if (!$moved) return null;

    $orders = array_fill(0, $n, array());
    $previous = range(0, $n - 1);
    foreach ($bps as $bp) {
        $place = range(0, $n - 1);
        $start = 0;
        $at = array();
        $moves = false;
        foreach ($columns as $i => $names) {
            $at[$i] = $start + $move[$i][$bp];
            $start += $width[$i][$bp];
            if ($move[$i][$bp]) $moves = true;
        }
        if ($moves) {
            // The columns as drawn, left to right: one line, no gap, no overlap.
            if ($start > 12) return null;
            $drawn = range(0, $n - 1);
            usort($drawn, function ($a, $b) use ($at) {
                return ($at[$a] === $at[$b]) ? $a - $b : $at[$a] - $at[$b];
            });
            $edge = 0;
            foreach ($drawn as $rank => $i) {
                if ($at[$i] !== $edge) return null;
                $edge += $width[$i][$bp];
                $place[$i] = $rank;
            }
        }
        if ($place !== $previous) {
            foreach ($place as $i => $rank) $orders[$i][$bp] = $rank;
        }
        $previous = $place;
    }
    return $orders;
}

/**
 * The 5.3.8 names that Bootstrap 3 gave an element through its tag or its
 * parent, where the map alone cannot see them:
 * - a select styled as a field: form-select for form-control (but in a
 *   theme's .select-option, whose sheet draws the arrow);
 * - the input of a checkbox or radio block: form-check-input;
 * - dl-horizontal: a row of col-sm-3 terms and col-sm-9 definitions;
 * - pager: the "slightly customized buttons" it was, in a centred inline list;
 * - the items and links of nav, navbar-nav, pagination, breadcrumb and
 *   list-inline lists, the link of an active or disabled item marked;
 * - input-group-btn: its buttons squared where they meet the field, and a
 *   wrapper the group's table filled (a theme's .select-option) grown;
 * - push and pull: the order of a row's columns.
 * A name 5.3.8 does not know stays on the element, as a theme's sheet may
 * still select it (.fieldset .dl-horizontal dd). Names already there are
 * not written again, so 5.3.8 markup and a second pass get nothing.
 *
 * @param array  $els   pg_lbs_layout_elements()
 * @param string $html  the markup, for the shape of a checkbox block
 * @return array  element index => shape (pg_lbs_layout_classes())
 */
function pg_lbs_layout_shapes($els, $html)
{
    $tokens = array();
    foreach ($els as $k => $e) {
        $tokens[$k] = is_string($e['class']) ? array_flip(preg_split('/\s+/', $e['class'], -1, PREG_SPLIT_NO_EMPTY)) : array();
    }
    $shapes = array();
    // Adds the names an element lacks and can be given; true when it lacked any.
    $add = function ($k, $names) use (&$shapes, $tokens, $els) {
        if (!pg_lbs_layout_class_writable($els[$k]['attrs'], $els[$k]['class'])) return false;
        $missing = array_values(array_diff($names, array_keys($tokens[$k])));
        foreach ($missing as $name) $shapes[$k]['add'][] = $name;
        return (bool)$missing;
    };
    // A Bootstrap 3 name the shape takes care of: no longer by hand, and
    // converted where this pass changed something for it.
    $note = function ($k, $name, $changed) use (&$shapes) {
        $shapes[$k]['handled'][] = $name;
        if ($changed) $shapes[$k]['count'][] = $name;
    };
    $first = function ($k) use ($els) {
        return $els[$k]['kids'] ? $els[$k]['kids'][0] : -1;
    };
    // The elements right inside one that a page shows.
    $shown = function ($k) use ($els) {
        $kids = array();
        foreach ($els[$k]['kids'] as $c) {
            $tag = $els[$c]['tag'];
            if ($tag === 'script' || $tag === 'style' || $tag === 'template' || ($tag === 'input' && $els[$c]['type'] === 'hidden')) continue;
            $kids[] = $c;
        }
        return $kids;
    };
    $lists = array('nav' => array('nav-item', 'nav-link'), 'navbar-nav' => array('nav-item', 'nav-link'),
                   'pagination' => array('page-item', 'page-link'), 'breadcrumb' => array('breadcrumb-item', null),
                   'list-inline' => array('list-inline-item', null));
    $wrappers = array_flip(array('form-control', 'form-select', 'form-floating', 'input-group-text', 'input-group-addon',
                                 'input-group-btn', 'dropdown-menu', 'invalid-feedback', 'valid-feedback', 'invalid-tooltip',
                                 'valid-tooltip'));

    foreach ($els as $k => $e) {
        $t = $tokens[$k];
        if (!$t) continue;
        $tag = $e['tag'];

        if ($tag === 'select' && array_intersect_key($t, array_flip(array('form-control', 'form-control-sm', 'form-control-lg', 'input-sm', 'input-lg')))
            && !($e['parent'] >= 0 && isset($tokens[$e['parent']]['select-option']))) {
            $shapes[$k]['rename'] = array('form-control' => 'form-select', 'form-control-sm' => 'form-select-sm', 'form-control-lg' => 'form-select-lg');
        }

        // The input a checkbox or radio block opens with, right inside it or
        // inside the label it opens with.
        $input = -1;
        if ($tag !== 'input' && preg_match('/(?:^|\s)(checkbox|radio)(?:\s|$)/', $e['class'], $m) && pg_lbs_layout_choice_block($html, $e['end'], $m[1])) {
            $input = $first($k);
            if ($input >= 0 && $els[$input]['tag'] === 'label') $input = $first($input);
        } elseif (isset($t['checkbox-inline']) || isset($t['radio-inline'])) {
            $input = $first($k);
        }
        if ($input >= 0 && $els[$input]['tag'] === 'input' && ($els[$input]['type'] === 'checkbox' || $els[$input]['type'] === 'radio')) {
            $add($input, array('form-check-input'));
        }

        if ($tag === 'ul' || $tag === 'ol') {
            foreach ($lists as $list => $names) {
                if (!isset($t[$list])) continue;
                $changed = false;
                foreach ($e['kids'] as $li) {
                    if ($els[$li]['tag'] !== 'li') continue;
                    $changed = $add($li, array($names[0])) || $changed;
                    $a = $first($li);
                    if ($names[1] === null || $a < 0 || !in_array($els[$a]['tag'], ($list === 'pagination') ? array('a', 'span') : array('a'), true)) continue;
                    $want = array($names[1]);
                    if ($list !== 'pagination') {
                        if (isset($tokens[$li]['active'])) $want[] = 'active';
                        if (isset($tokens[$li]['disabled'])) $want[] = 'disabled';
                    }
                    $changed = $add($a, $want) || $changed;
                }
                if ($changed) $shapes[$k]['count'][] = $list;
            }
            if (isset($t['pager'])) {
                $changed = $add($k, array('list-inline', 'text-center'));
                foreach ($e['kids'] as $li) {
                    if ($els[$li]['tag'] !== 'li') continue;
                    $want = array('list-inline-item');
                    if (isset($tokens[$li]['previous'])) $want[] = 'float-start';
                    if (isset($tokens[$li]['next'])) $want[] = 'float-end';
                    $changed = $add($li, $want) || $changed;
                    $a = $first($li);
                    if ($a >= 0 && ($els[$a]['tag'] === 'a' || $els[$a]['tag'] === 'span') && !isset($tokens[$a]['btn'])) {
                        $want = array('btn', 'btn-outline-secondary', 'rounded-pill');
                        if (isset($tokens[$li]['disabled'])) $want[] = 'disabled';
                        $changed = $add($a, $want) || $changed;
                    }
                }
                $note($k, 'pager', $changed);
            }
        }

        if ($tag === 'dl' && isset($t['dl-horizontal'])) {
            $changed = $add($k, array('row'));
            $before = '';
            foreach ($e['kids'] as $c) {
                $ct = $els[$c]['tag'];
                if (($ct === 'dt' || $ct === 'dd') && !preg_grep('/^col-/', array_keys($tokens[$c]))) {
                    // A second definition of one term keeps the column of the first.
                    $want = ($ct === 'dt') ? array('col-sm-3', 'text-sm-end') : (($before === 'dt') ? array('col-sm-9') : array('col-sm-9', 'offset-sm-3'));
                    $changed = $add($c, $want) || $changed;
                }
                $before = $ct;
            }
            $note($k, 'dl-horizontal', $changed);
        }

        if (isset($t['input-group'])) {
            $kids = $shown($k);
            $bs3 = false;
            foreach ($kids as $c) {
                if (isset($tokens[$c]['input-group-btn']) || isset($tokens[$c]['input-group-addon'])) $bs3 = true;
            }
            foreach ($bs3 ? $kids : array() as $j => $c) {
                if (isset($tokens[$c]['input-group-btn'])) {
                    $buttons = array();
                    foreach ($shown($c) as $b) {
                        if (isset($tokens[$b]['btn'])) $buttons[] = $b;
                    }
                    $changed = false;
                    foreach ($buttons as $x => $b) {
                        // Squared where the button meets the group's next or previous part.
                        $start = $j > 0 && $x === 0;
                        $end = $j < count($kids) - 1 && $x === count($buttons) - 1;
                        if ((!$start && !$end) || preg_grep('/^rounded/', array_keys($tokens[$b]))) continue;
                        $changed = $add($b, array(($start && $end) ? 'rounded-0' : ($start ? 'rounded-start-0' : 'rounded-end-0'))) || $changed;
                    }
                    $note($c, 'input-group-btn', $changed);
                } elseif ($els[$c]['tag'] === 'div' && !array_intersect_key($tokens[$c], $wrappers)) {
                    $add($c, array('flex-grow-1'));
                }
            }
        }

        if (isset($t['row'])) {
            $kids = $shown($k);
            $columns = array();
            foreach ($kids as $c) $columns[] = $tokens[$c];
            $orders = pg_lbs_layout_column_orders($columns);
            foreach ($orders ? $kids : array() as $x => $c) {
                foreach (array_keys($tokens[$c]) as $name) {
                    if (preg_match('/^col-(?:xs|sm|md|lg)-(?:push|pull)-\d+$/', $name)) $shapes[$c]['rename'][$name] = '';
                }
                $want = array();
                foreach ($orders[$x] as $bp => $rank) $want[] = 'order-' . (($bp === 'xs') ? '' : $bp . '-') . $rank;
                $add($c, $want);
            }
        }
    }
    return $shapes;
}

/**
 * The layout pass over a piece of markup: every start tag's attributes by
 * pg_lbs_layout_attributes(), with the names its tag and parent ask
 * (pg_lbs_layout_shapes()); the rest byte for byte.
 *
 * @param string $html
 * @param array  $acc   counts, added to
 * @return string|null  null when the pass cannot finish
 */
function pg_lbs_layout_pass($html, &$acc)
{
    $scripted = pg_lbs_layout_script_names($html);
    if ($scripted === null) return null;
    $els = pg_lbs_layout_elements($html);
    if ($els === null) return null;
    $shapes = pg_lbs_layout_shapes($els, $html);
    $memo = array();
    $gap = '~\G(?:[ \t\n\f\r]|\x01\d+\x01)*+<~';
    $widget_end = -1;   // where the last theme widget's start tag ends
    $out = '';
    $from = 0;   // the start of what is not yet in $out
    foreach ($els as $k => $e) {
        $lt = $e['lt'];
        // The first tag inside a theme widget, with only white space between.
        $drawn = $widget_end >= 0 && ($widget_end === $lt || preg_match($gap, $html, $g, 0, $widget_end) && $widget_end + strlen($g[0]) - 1 === $lt);
        $widget_end = -1;
        $shape = isset($shapes[$k]) ? $shapes[$k] : array();
        if ($e['class'] === null && stripos($e['attrs'], 'data-') === false && !$shape) continue;
        $attrs = pg_lbs_layout_attributes($e['tag'], $e['attrs'], $html, $e['end'], $scripted, $acc, $memo, $drawn, $widget, $shape, $e['found']);
        if ($attrs === null) return null;
        if ($widget) $widget_end = $e['end'];
        if ($attrs !== $e['attrs']) {
            $out .= substr($html, $from, $lt - $from) . '<' . $e['name'] . $attrs . '>';
            $from = $e['end'];
        }
    }
    return $out . substr($html, $from);
}

/**
 * A page type's rendered markup with its Bootstrap 3 names printed as their
 * 5.3.8 names: the class attributes and the data-toggle family of its tags,
 * by the one map without the theme names, and the names 5.3.8 needs where
 * Bootstrap 3 styled an element through its tag or parent
 * (pg_lbs_layout_shapes()); such an element with no class attribute gets
 * one. Text between tags, comments, the
 * inside of script, style, textarea and pre and every other attribute stay
 * byte for byte, so a visitor's escaped text never changes; 5.3.8 markup
 * passes untouched and a second pass changes nothing.
 *
 * When the pass cannot finish (a tag that never ends, a failed match) the
 * markup comes back as it was given and 'done' is false.
 *
 * @param string $html
 * @return array  'html', 'converted', 'kept', 'by_hand' (name => count
 *                each), 'done'
 */
function pg_lbs_layout_html($html)
{
    $html = (string)$html;
    $acc = array('converted' => array(), 'kept' => array(), 'by_hand' => array());
    $out = pg_lbs_layout_pass($html, $acc);
    if ($out === null) {
        return array('html' => $html, 'converted' => array(), 'kept' => array(), 'by_hand' => array(), 'done' => false);
    }
    return array('html' => $out) + $acc + array('done' => true);
}

/**
 * A system region's output with its page type's markup printed through
 * pg_lbs_layout_html(). The bytes before $from (a secondary region's header,
 * which is the page's own content) stay as written, and so does the whole
 * output when the pass cannot finish.
 *
 * @param string $output  the region's output so far
 * @param int    $from    where the page type's markup starts in it
 * @return string
 */
function pg_lbs_layout_region($output, $from = 0)
{
    $output = (string)$output;
    $from = max(0, (int)$from);
    if ($from >= strlen($output)) return $output;
    $r = pg_lbs_layout_html(substr($output, $from));
    return $r['done'] ? substr($output, 0, $from) . $r['html'] : $output;
}

/**
 * Whether a page's system regions print their page type's markup through
 * pg_lbs_layout_html(): only on a page drawn in a browser whose style is a
 * visual design built on Bootstrap 5.3.8. The framework key alone is not
 * enough, as a classic style has none and reads as bootstrap5; a Legacy
 * design keeps Bootstrap 3, and an e-mail is drawn as it was.
 *
 * @param string $style_layout   the style's layout ('visual_designer' …)
 * @param string $framework_key  pg_design_framework()'s key for the style
 * @param bool   $email          the page is drawn as an e-mail
 * @return bool
 */
function pg_lbs_layout_output_applies($style_layout, $framework_key, $email = false)
{
    return !$email && $style_layout === 'visual_designer' && $framework_key === 'bootstrap5';
}

/**
 * The same pass over the text of a layout file or a template, for a count
 * before any page is drawn: PHP blocks stay byte for byte and a class list
 * PHP writes in part is counted in 'php', since only the output shows its
 * names.
 *
 * @param string $code
 * @return array  'code', 'converted', 'kept', 'by_hand', 'php', 'done'
 */
function pg_lbs_layout_source($code)
{
    $code = (string)$code;
    $failed = array('code' => $code, 'converted' => array(), 'kept' => array(), 'by_hand' => array(), 'php' => 0, 'done' => false);
    // Each PHP block becomes a mark no rule of the pass reads: not white
    // space, not a quote, and nothing a class name or a tag is made of.
    if (strpos($code, "\x01") !== false) return $failed;
    $blocks = array();
    if (function_exists('token_get_all')) {
        // As PHP reads the file: a closing tag written inside a PHP string
        // ends no block.
        $marked = '';
        $php = null;
        foreach (token_get_all($code) as $t) {
            if (is_array($t) && $t[0] === T_INLINE_HTML) {
                if ($php !== null) {
                    $blocks[] = $php;
                    $marked .= "\x01" . (count($blocks) - 1) . "\x01";
                    $php = null;
                }
                $marked .= $t[1];
            } else {
                $php .= is_array($t) ? $t[1] : $t;
            }
        }
        if ($php !== null) {
            $blocks[] = $php;
            $marked .= "\x01" . (count($blocks) - 1) . "\x01";
        }
    } else {
        $marked = preg_replace_callback('/<\?.*?(?:\?>|\z)/s', function ($m) use (&$blocks) {
            $blocks[] = $m[0];
            return "\x01" . (count($blocks) - 1) . "\x01";
        }, $code);
        if ($marked === null) return $failed;
    }
    $acc = array('converted' => array(), 'kept' => array(), 'by_hand' => array(), 'php' => 0);
    $out = pg_lbs_layout_pass($marked, $acc);
    if ($out !== null) {
        $out = preg_replace_callback('/\x01(\d+)\x01/', function ($m) use ($blocks) {
            return $blocks[(int)$m[1]];
        }, $out);
    }
    if ($out === null) return $failed;
    return array('code' => $out) + $acc + array('done' => true);
}
