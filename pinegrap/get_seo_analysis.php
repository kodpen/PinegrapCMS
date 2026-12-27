<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// HTML fragment of a record's SEO analysis: the heading, the score checklist
// and an edit link, or with fragment=checklist the checklist alone (a list's
// Details panel and the run buttons). It renders no page frame. A page or
// product is recalculated first, unless read=stored asks for the stored
// analysis (a list's Details panel).

include('init.php');
require_once(dirname(__FILE__) . '/seo.php');
require_once(dirname(__FILE__) . '/seo_structure.php');

// The panel is fetched into the page, so a refusal is a short fragment with a
// status the callers check. validate_user() would redirect to the sign-in page
// and validate_token_field() would draw the site's designed error page with
// its stylesheets; fetch() follows the one and both would land in the panel.
function pg_seo_analysis_refuse($status)
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    exit('<div class="alert theme-warning mb-0" role="alert">' . h(lang('Your session has expired. Please sign in again.')) . '</div>');
}

if (!isset($_SESSION['sessionuserid']) || ($_SESSION['sessionuserid'] === '')) {
    pg_seo_analysis_refuse(401);
}

// No validate_area_access(): each kind of record below has the gate of its
// own edit screen. A user role with commerce or forms rights but no folder
// edit rights may open Edit Product or the Products list, and the area check
// would draw the site's designed error page into that screen's SEO panel.
$user = validate_user();

// A token sent as a list never matches.
if (
    !isset($_GET['token'])
    || !is_string($_GET['token'])
    || !isset($_SESSION['software']['token'])
    || !hash_equals((string) $_SESSION['software']['token'], $_GET['token'])
) {
    pg_seo_analysis_refuse(403);
}

$type = $_GET['type'] ?? '';
// An id sent as an array counts as not given (it would read as record 1).
$id = is_scalar($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;

if (!in_array($type, array('page', 'product', 'product_group', 'record')) || !$id) {
    exit(lang('Sorry, we could not find that record.'));
}

// A record (a blog post or collection record, includes/fn/seo_record.php):
// the edit screen's gate (a manager or above, or a user who manages forms
// and may edit the form's folder), then its stored audit, or with
// action=structure a fresh one, which renders its record page.
if ($type == 'record') {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_record.php');

    $record = db_item(
        "SELECT forms.id, forms.page_id, page.page_folder
        FROM forms
        LEFT JOIN page ON page.page_id = forms.page_id
        WHERE forms.id = '" . (int) $id . "'");

    if (!$record) {
        exit(lang('Sorry, we could not find that record.'));
    }

    if (($user['role'] > 2) && (!$user['manage_forms'] || !pg_page_edit_access($record['page_id'], $record['page_folder']))) {
        log_activity(lang('access denied to forms'), $_SESSION['sessionusername']);
        exit(lang('Access denied.'));
    }

    if ((($_GET['action'] ?? '') === 'structure') && class_exists('DOMDocument') && pg_seo_structure_schema_ready()) {
        require_once(dirname(__FILE__) . '/seo_links.php');
        pg_seo_record_run($id);
    }

    // Only the checklist: the record's screen and the list's Details panel
    // already name the record.
    // Without a row (a record Analyze HTML found no longer public) the
    // list's bar still turns to the dash of a record without a score.
    $seo_row = pg_seo_record_row($id);

    echo pg_seo_record_panel($id) . pg_seo_render_fresh_indicators($seo_row ? $seo_row : array('seo_score' => 0, 'seo_checked_at' => 0), 'record', $id);
    exit;
}

// Authorization is per record, not per screen. Without this the id is an
// enumeration handle: the panel reports the record's name, its checklist and
// its stored structure findings - whose detail field carries up to 250
// characters of real page content - and it recalculates, so a GET here also
// writes. The list screens this panel is opened from already gate on exactly
// these two checks.
if ($type == 'page') {
    $seo_page_folder = db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $id . "'");

    // A page that does not exist is a missing record, as for products: it is
    // not an access denial and leaves no log line.
    if ($seo_page_folder === NULL) {
        exit(lang('Sorry, we could not find that record.'));
    }

    if (!pg_page_edit_access($id, $seo_page_folder)) {
        log_activity(lang('access denied to SEO detail because user does not have access to page'), $_SESSION['sessionusername']);
        exit(lang('Access denied.'));
    }
} elseif (($user['role'] > 2) && !$user['manage_ecommerce']) {
    // The gate of validate_ecommerce_access(), answered as a fragment: that
    // function's output_error() would draw the designed error page here.
    log_activity(lang('access denied to commerce'), $_SESSION['sessionusername']);
    exit(lang('Access denied.'));
}

// The HTML pass, when a button asked for it. Runs before the recomposition
// below, which is what turns the new structure score into the composed total.
//
// Guarded rather than trusted: this is a GET that renders a page, and an
// installation without the DOM extension would otherwise spend the render and
// store nothing.
if (($_GET['action'] ?? '') === 'structure') {
    if (class_exists('DOMDocument') && pg_seo_structure_schema_ready()) {
        pg_seo_analyze_record($type, $id);
    }
}

// The panel is the one place freshness is worth a synchronous computation:
// one record, a handful of queries, and the operator is explicitly asking
// for its current state. This is also the whole of what action=score does -
// the button asks for the panel, and building the panel recomputes.
//
// read=stored answers from the stored analysis without recomputing: a list's
// Details panel asks for it with every row it shows, and a walk down the
// list with the arrow keys would otherwise recalculate each row it passes.
// A button's action always recomputes.
$seo_read_stored = (($_GET['read'] ?? '') === 'stored') && !isset($_GET['action']);

if (pg_seo_schema_ready() && !$seo_read_stored) {
    pg_seo_recalculate($type, array($id));
}

if ($type == 'page') {
    $record = db_item(
        "SELECT
            page_id AS id,
            page_name AS name,
            seo_score,
            " . (pg_seo_schema_ready() ? "seo_flags, seo_checked_at," : "'0' AS seo_flags,") . "
            seo_analysis,
            seo_analysis_current
        FROM page
        WHERE page_id = '" . (int) $id . "'");
    $edit_url = 'edit_page.php?id=' . (int) $id;
} elseif ($type == 'product') {
    $record = db_item(
        "SELECT
            id,
            name,
            seo_score,
            " . (pg_seo_schema_ready() ? "seo_flags, seo_checked_at," : "'0' AS seo_flags,") . "
            seo_analysis,
            seo_analysis_current
        FROM products
        WHERE id = '" . (int) $id . "'");
    $edit_url = 'edit_product.php?id=' . (int) $id;
} else {
    $record = db_item(
        "SELECT
            id,
            name,
            seo_score,
            " . (pg_seo_schema_ready() ? "seo_flags, seo_checked_at," : "'0' AS seo_flags,") . "
            seo_analysis,
            seo_analysis_current
        FROM product_groups
        WHERE id = '" . (int) $id . "'");
    $edit_url = 'edit_product_group.php?id=' . (int) $id;
}

if (!$record) {
    exit(lang('Sorry, we could not find that record.'));
}

// The buttons at the foot of the panel replace only the checklist wrapper, so
// they ask for that on its own. The name and the edit link above it do not
// change and re-sending them would put a second copy inside the first.
if (($_GET['fragment'] ?? '') === 'checklist') {
    echo pg_seo_render_checklist($record, $type, $id) . pg_seo_render_fresh_indicators($record, $type, $id);
    exit;
}

echo
    '<div class="d-flex align-items-center mb-3">
        <strong class="text-truncate">' . h($record['name']) . '</strong>
        <a class="btn btn-sm btn-outline theme-primary ms-auto" href="' . h($edit_url) . '"><i class="bi bi-pencil me-1"></i>' . lang('Edit') . '</a>
    </div>'
    . pg_seo_render_checklist($record, $type, $id);
