<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An export file that is sent only once every row was read.
 *
 * A download has no way to say that it failed once its first bytes are out:
 * a query that fails later ends the file early or prints the error page into
 * it, and the person takes a part of the list for all of it. Between
 * pg_export_hold_start() and pg_export_hold_send() everything the export
 * prints is kept in a temporary stream (a file past 2 MB, so a long list
 * does not fill the memory) and any error ends in pg_export_hold_stop():
 * the error page and no file.
 *
 *     pg_list_excel_capture($types, $title);   // when the list has an Excel form
 *     pg_export_hold_start();
 *     ... echo the rows, run the queries ...
 *     pg_export_hold_ready();                  // every row is kept from here on
 *     ... the log line, what the export changes ...
 *     pg_export_hold_send(pg_csv_download_headers('list.csv'));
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
 * Starts holding back what the export prints, and turns every error into
 * pg_export_hold_stop(). Call it after pg_list_excel_capture(): an Excel
 * export keeps its rows in that capture's stream, so they are stored once.
 *
 * No header of the file is sent before pg_export_hold_send(), so a request
 * that dies in between never looks like a download.
 *
 * @return void
 */
function pg_export_hold_start()
{
    $excel = pg_list_excel_capturing();

    $GLOBALS['pg_export_hold'] = array(
        'excel'  => $excel,
        'buffer' => $excel ? null : fopen('php://temp', 'w+b'),
        'bytes'  => 0,
        'throws' => pg_error_throws(),
        'level'  => ob_get_level() + 1,
    );

    // In pieces of 64 KB: without a size PHP keeps the whole output in memory
    // until the buffer is closed.
    ob_start('pg_export_hold_collect', 65536);
    register_shutdown_function('pg_export_hold_died');

    // output_error() prints its page and exits; thrown instead, it reaches
    // the handler, which first drops the rows held so far.
    pg_error_throws(true);
    set_exception_handler('pg_export_hold_stop');
}

/**
 * The output handler: keeps what is printed and passes nothing on. A buffer
 * PHP closes itself, because the request died, drops what was kept.
 *
 * @param string $chunk
 * @param int    $phase PHP_OUTPUT_HANDLER_* flags
 * @return string
 */
function pg_export_hold_collect($chunk, $phase = 0)
{
    if (empty($GLOBALS['pg_export_hold'])) {
        return '';
    }

    if ($phase & PHP_OUTPUT_HANDLER_FINAL) {
        pg_export_hold_drop();
    } elseif ($GLOBALS['pg_export_hold']['excel']) {
        pg_list_excel_collect($chunk);
    } elseif ($chunk !== '') {
        @fwrite($GLOBALS['pg_export_hold']['buffer'], $chunk);
        $GLOBALS['pg_export_hold']['bytes'] += strlen($chunk);
    }

    return '';
}

/**
 * Empties the stream the rows are kept in.
 *
 * @return void
 */
function pg_export_hold_drop()
{
    $name = $GLOBALS['pg_export_hold']['excel'] ? 'pg_list_excel' : 'pg_export_hold';

    if (!empty($GLOBALS[$name]['buffer'])) {
        ftruncate($GLOBALS[$name]['buffer'], 0);
        rewind($GLOBALS[$name]['buffer']);
        $GLOBALS[$name]['bytes'] = 0;
    }
}

/**
 * At the end of the request: a hold still open means that it died (no
 * memory, no time) or ended early. After a fatal error PHP no longer calls
 * the output handler and prints what the buffer holds, so it is emptied here.
 *
 * @return void
 */
function pg_export_hold_died()
{
    if (!empty($GLOBALS['pg_export_hold'])) {
        pg_export_hold_drop();
        pg_export_hold_end();
    }
}

/**
 * Every row has been read: checks that all of it was kept (the temporary
 * folder may be full), and ends in the error page when it was not. What an
 * export writes down about itself (its log line, orders marked as exported)
 * comes after this call.
 *
 * @return void
 */
function pg_export_hold_ready()
{
    while (ob_get_level() > $GLOBALS['pg_export_hold']['level']) {
        ob_end_flush();
    }

    ob_flush();

    if (!pg_list_excel_whole($GLOBALS['pg_export_hold']['excel'] ? $GLOBALS['pg_list_excel'] : $GLOBALS['pg_export_hold'])) {
        pg_export_hold_stop();
    }
}

/**
 * Ends the hold: the buffer closed, errors shown as anywhere again.
 *
 * @return array the state it had
 */
function pg_export_hold_end()
{
    $state = $GLOBALS['pg_export_hold'];
    $GLOBALS['pg_export_hold'] = null;

    while (ob_get_level() >= $state['level']) {
        ob_end_clean();
    }

    pg_error_throws($state['throws']);
    restore_exception_handler();

    return $state;
}

/**
 * Sends the file with its headers. An Excel export only names them here:
 * pg_list_excel_finish() makes the workbook at the end of the request.
 *
 * @param array $headers header lines, Content-Type and Content-Disposition among them
 * @return void
 */
function pg_export_hold_send($headers)
{
    pg_export_hold_ready();
    $state = pg_export_hold_end();

    foreach ($headers as $header) {
        header($header);
    }

    if ($state['excel']) {
        return;
    }

    rewind($state['buffer']);

    // Pushed out piece by piece, so an output buffer around the request does
    // not take the whole file into memory.
    while (!feof($state['buffer'])) {
        echo fread($state['buffer'], 65536);

        if (ob_get_level() > 0) {
            @ob_flush();
        }

        flush();
    }

    fclose($state['buffer']);
}

/**
 * Ends the request with the error page and no file. The exception handler
 * while an export is held back, so it also gets what output_error() throws.
 *
 * @param Throwable|null $error recorded, as the page does not name the cause
 * @return void does not return
 */
function pg_export_hold_stop($error = null)
{
    pg_export_hold_died();

    if ($error !== null) {
        pg_error_record_throwable($error);
    }

    output_error(lang('The export file could not be created. Please try again.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 500);
}
