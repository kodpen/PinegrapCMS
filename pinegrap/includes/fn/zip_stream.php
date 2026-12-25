<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A ZIP archive written as its files are read. Each file is compressed piece
 * by piece into a temporary stream (on disk past 2 MB, removed when it is
 * closed), so the memory an archive takes does not grow with its files, and
 * several files can be filled side by side.
 *
 *     $file = pg_zip_stream_file('orders.csv');
 *     pg_zip_stream_add($file, $text);         // as often as needed
 *     pg_zip_stream_print(array($file));       // the archive, to the output
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * An empty file of an archive.
 *
 * @param string $name its name in the archive
 * @return array
 */
function pg_zip_stream_file($name)
{
    return array(
        'name'    => str_replace('\\', '/', (string) $name),
        'stream'  => fopen('php://temp', 'w+b'),
        'deflate' => deflate_init(ZLIB_ENCODING_RAW, array('memory' => 9)),
        'crc'     => hash_init('crc32b'),
        'size'    => 0,
        'packed'  => 0,
    );
}

/**
 * Adds text to the end of a file.
 *
 * @param array  $file pg_zip_stream_file()
 * @param string $text
 * @return void
 */
function pg_zip_stream_add(array &$file, $text)
{
    $text = (string) $text;

    if ($text === '') {
        return;
    }

    hash_update($file['crc'], $text);
    $file['size'] += strlen($text);
    pg_zip_stream_keep($file, deflate_add($file['deflate'], $text, ZLIB_NO_FLUSH));
}

/**
 * Keeps compressed bytes in the file's stream; a temporary folder without
 * room is an error, as the archive would lack a part of the file.
 *
 * @param array  $file
 * @param string $packed
 * @return void
 */
function pg_zip_stream_keep(array &$file, $packed)
{
    $length = strlen((string) $packed);

    if (($length > 0) && (@fwrite($file['stream'], $packed) !== $length)) {
        throw new RuntimeException('The temporary folder has no room for ' . $file['name'] . '.');
    }

    $file['packed'] += $length;
}

/**
 * Prints the archive of the files, in the order given, and closes them.
 *
 * @param array $files list of pg_zip_stream_file()
 * @return void
 */
function pg_zip_stream_print(array $files)
{
    $directory = '';
    $offset = 0;

    foreach ($files as $file) {
        pg_zip_stream_keep($file, deflate_add($file['deflate'], '', ZLIB_FINISH));
        $sums = pack('V3', hexdec(hash_final($file['crc'])), $file['packed'], $file['size']);

        // Version 2.0, deflated, no date.
        $head = "\x14\x00\x00\x00\x08\x00\x00\x00\x00\x00" . $sums . pack('v2', strlen($file['name']), 0);
        $directory .= "PK\x01\x02\x00\x00" . $head . pack('v3VV', 0, 0, 0, 32, $offset) . $file['name'];

        echo "PK\x03\x04" . $head . $file['name'];
        rewind($file['stream']);

        while (!feof($file['stream'])) {
            echo fread($file['stream'], 65536);
        }

        fclose($file['stream']);

        // The sums once more behind the data, as the archives always had them.
        echo $sums;
        $offset += 30 + strlen($file['name']) + $file['packed'] + 12;
    }

    echo $directory . "PK\x05\x06\x00\x00\x00\x00" . pack('v2VV', count($files), count($files), strlen($directory), $offset) . "\x00\x00";
}
