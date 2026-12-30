<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

/**
 * Run one file through the image engine and write the result back to its row.
 *
 * Two modes, and the difference is the reason there are two buttons:
 *
 *   'optimize'  strips metadata and recompresses at the same pixel size. What
 *               this function has always done, and what every screen that
 *               calls it without a mode still gets.
 *
 *   'resize'    scales the longest edge down to the configured ceiling first,
 *               and only for images above the configured trigger. This is the
 *               only thing that helps with a camera original: compression
 *               alone takes an 8 MB photo to about 6 MB, because the weight is
 *               in the pixel count.
 *
 * Resizing is never the default. A design asset placed at exact dimensions
 * must survive the optimize button, so the button that changes dimensions is
 * a separate one that says so.
 *
 * A caller with its own ceiling passes it in $limits: the product screen's
 * picture menu scales down to the shop's product ceiling
 * (image_product_max_dimension), not the File Manager's.
 *
 * @param int    $file_id
 * @param string $mode   'optimize' (default) or 'resize'
 * @param array  $limits 'max_dimension' and 'resize_trigger' in place of
 *                       the Image Optimization settings, resize mode only
 * @return array status => 'success' | 'error', message => string; on success
 *               also bytes_before, bytes_after, width, height, resized and
 *               changed
 */
function optimize_image($file_id, $mode = 'optimize', $limits = array()) {

    $resize = ($mode === 'resize');

    $file = db_item(
        "SELECT
            id,
            name,
            type,
            size,
            optimized
        FROM files
        WHERE id = '" . e($file_id) . "'");

    if (!$file) {
        return array(
            'status' => 'error',
            'message' => lang('Sorry, we could not find that file.'));
    }

    // Checked here, not only on the screens: the dashboard's and the design
    // file list's links reach this through optimize.php with an id alone.
    $refusal = pg_optimize_refusal($file, pg_files_include_erp_document(array($file['id'])), pg_recycle_file_binned($file['id']));

    if ($refusal !== '') {
        return array(
            'status' => 'error',
            'message' => $refusal);
    }

    $file['type'] = mb_strtolower($file['type']);

    if (!in_array($file['type'], pg_optimizable_image_types(), true)) {
        return array(
            'status' => 'error',
            'message' => pg_optimize_unsupported_message($file['name'], $file['type']));
    }

    // Only the plain mode refuses a file that has already been through it.
    // An image can be optimized and still be 6000 pixels wide — that is the
    // exact case the resize button exists for, so the flag must not lock it
    // out of the one operation that would help.
    if ($file['optimized'] and !$resize) {
        return array(
            'status' => 'error',
            'message' => lang(array('string'=>'Sorry, that image ({var:1}) has already been optimized.','vars'=>$file['name'] )) );
    }

    // Processed in the file directory; a stored file is brought there first.
    $file['path'] = function_exists('pg_file_make_local') ? pg_file_make_local($file['name']) : '';

    if ($file['path'] === '') {
        $file['path'] = FILE_DIRECTORY_PATH . '/' . $file['name'];
    }

    $settings = pg_image_settings();

    // A large image takes seconds to resample and the caller may be working
    // through a selection of them.
    pg_time_limit(300);

    $max_dimension = isset($limits['max_dimension']) ? (int) $limits['max_dimension'] : (int) $settings['file_max_dimension'];
    $resize_trigger = isset($limits['resize_trigger']) ? (int) $limits['resize_trigger'] : (int) $settings['file_resize_trigger'];

    if ($resize) {
        $edges = is_file($file['path']) ? @getimagesize($file['path']) : false;

        if (is_array($edges) && pg_optimize_resize_done($file['optimized'], $edges[0], $edges[1], $resize_trigger)) {
            return array(
                'status' => 'success',
                'message' => lang(array(
                    'string' => '{var:1} is already as small as we can make it.',
                    'vars'   => $file['name'])),
                'bytes_before' => (int) $file['size'],
                'bytes_after' => (int) $file['size'],
                'width' => (int) $edges[0],
                'height' => (int) $edges[1],
                'resized' => false,
                'changed' => false);
        }
    }

    $report = pg_process_image_file($file['path'], $resize
        ? array(
            'max_dimension'  => $max_dimension,
            'resize_trigger' => $resize_trigger,
            'quality'        => $settings['resize_quality'])
        : array());

    if ($report['status'] !== 'success') {

        $message = pg_optimize_failure_message($report['reason'], $file['name']);

        log_activity($message);

        return array(
            'status' => 'error',
            'message' => $message);
    }

    // Nothing was worth writing. Still flagged, so the file stops appearing on
    // the "needs optimizing" lists and offering a saving it cannot deliver —
    // without that, the same file is picked up by every bulk run for ever.
    if (!$report['changed']) {

        db(
            "UPDATE files
            SET
                optimized = '1',
                image_width = '" . (int) $report['width'] . "',
                image_height = '" . (int) $report['height'] . "',
                optimization_percent = '0'
            WHERE id = '" . $file['id'] . "'");

        return array(
            'status' => 'success',
            'message' => lang(array(
                'string' => '{var:1} is already as small as we can make it.',
                'vars'   => $file['name'])),
            'bytes_before' => (int) $file['size'],
            'bytes_after' => (int) $file['size'],
            'width' => (int) $report['width'],
            'height' => (int) $report['height'],
            'resized' => false,
            'changed' => false);
    }

    // timestamp and user move because the bytes on disk changed; the file
    // screens sort and report on those two columns.
    db(
        "UPDATE files
        SET
            size = '" . e($report['bytes_after']) . "',
            optimized = '1',
            image_width = '" . (int) $report['width'] . "',
            image_height = '" . (int) $report['height'] . "',
            optimization_percent = '0',
            timestamp = " . pg_file_next_stamp_sql() . ",
            user = '" . USER_ID . "'
        WHERE id = '" . $file['id'] . "'");

    if ($report['resized']) {

        $message = lang(array(
            'string' => '{var:1} was resized to {var:2} x {var:3} pixels and optimized ({var:4} -> {var:5}, {var:6}%).',
            'vars' => array(
                $file['name'],
                $report['width'],
                $report['height'],
                convert_bytes_to_string($report['bytes_before'], 'auto'),
                convert_bytes_to_string($report['bytes_after'], 'auto'),
                $report['percent'])));

    } else {

        $message = lang(array(
            'string' => '{var:1} has been optimized ({var:2} -> {var:3}, {var:4}%).',
            'vars' => array(
                $file['name'],
                convert_bytes_to_string($report['bytes_before'], 'auto'),
                convert_bytes_to_string($report['bytes_after'], 'auto'),
                $report['percent'])));
    }

    log_activity($message);

    return array(
        'status' => 'success',
        'message' => $message,
        'bytes_before' => (int) $report['bytes_before'],
        'bytes_after' => (int) $report['bytes_after'],
        'width' => (int) $report['width'],
        'height' => (int) $report['height'],
        'resized' => !empty($report['resized']),
        'changed' => true);
}
