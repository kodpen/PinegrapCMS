<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The automatic backup, written over as many runs as it takes.
 *
 * A run works a unit at a time - one table's dump, the views and triggers, a
 * part of the files, the closing step - with the unit order and the dump of
 * the backup a software update takes (pg_update_backup_state_next(),
 * pg_update_backup_dump_unit() in update.php), and saves the place it reached
 * after each. A run that is out of time, or that the server stops, leaves the
 * parts in data/temp/auto_backup_<id>/ and the next run goes on from there.
 * Nothing under data/backups shows until the backup is whole.
 *
 * The archive is not written with ZipArchive: every time it is opened to add
 * files it copies the archive so far, so a large site paid that copy for each
 * batch, and one entry had to fit into one run. pg_backup_append_*() only add
 * to the end of the file and can stop inside an entry. ZipArchive still opens
 * the finished archive before it counts as a backup.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}


/** Parts no run has gone on with for this long are cleared: seven days. */
const PG_BACKUP_PARTS_AGE = 604800;

/** Runs that stop at the same place before the backup is given up. */
const PG_BACKUP_SAME_PLACE_MAX = 5;

/** The bytes of the site one unit packs, and one read. */
const PG_BACKUP_UNIT_BYTES = 33554432;
const PG_BACKUP_READ_BYTES = 1048576;


// ----------------------------------------------------------------------------
// The archive writer
// ----------------------------------------------------------------------------

/**
 * The CRC-32 of two pieces of data joined, from the CRC-32 of each. PHP can
 * neither store a running checksum nor join two, and an entry packed over two
 * runs needs one of the whole. zlib's crc32_combine(). On 32-bit PHP a
 * checksum with its top bit set is a negative int, as crc32() gives it. Pure.
 *
 * @param int $first  crc32 of the first piece
 * @param int $second crc32 of the second piece
 * @param int $length bytes of the second piece
 * @return int
 */
function pg_backup_crc32_combine($first, $second, $length)
{
    $length = (int) $length;

    if ($length <= 0) {
        return $first;
    }

    $times = function (array $matrix, $vector) {
        $sum = 0;

        for ($i = 0; $vector !== 0; $i++, $vector = ($vector >> 1) & 0x7FFFFFFF) {
            if ($vector & 1) {
                $sum ^= $matrix[$i];
            }
        }

        return $sum;
    };

    // The operator for one zero bit, squared to 2, 4, then 8 (one byte).
    // 0xEDB88320, which 32-bit PHP would read as a float.
    $matrix = array((0x76DC4190 << 1));

    for ($i = 1; $i < 32; $i++) {
        $matrix[$i] = 1 << ($i - 1);
    }

    $square = function (array $matrix) use ($times) {
        $squared = array();

        for ($i = 0; $i < 32; $i++) {
            $squared[$i] = $times($matrix, $matrix[$i]);
        }

        return $squared;
    };

    $matrix = $square($square($matrix));

    while ($length > 0) {
        $matrix = $square($matrix);

        if ($length & 1) {
            $first = $times($matrix, $first);
        }

        $length >>= 1;
    }

    return $first ^ $second;
}


/**
 * Whether a file is packed as it is: its format is compressed already, and
 * packing it again takes the time and saves nothing. Pure.
 *
 * @param string $name
 * @return bool
 */
function pg_backup_append_stored($name)
{
    return in_array(strtolower(pathinfo((string) $name, PATHINFO_EXTENSION)), array(
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'heic', 'mp3', 'm4a', 'ogg', 'mp4', 'm4v', 'mov', 'webm',
        'zip', 'gz', 'bz2', 'xz', '7z', 'rar', 'docx', 'xlsx', 'pptx', 'woff', 'woff2',
    ), true);
}


/**
 * Write all of $data, or say that the disk did not take it. A short write is
 * what a full disk gives, not false.
 *
 * @param resource $handle
 * @param string $data
 * @throws Exception
 */
function pg_backup_append_write($handle, $data)
{
    if (($data !== '') && (@fwrite($handle, $data) !== strlen($data))) {
        throw new Exception(lang(array('string' => '{var:1} could not be written to disk.', 'vars' => array('archive.zip'))));
    }
}


/**
 * An entry's flags: its name is UTF-8, when it is. Pure.
 *
 * @param string $name
 * @return int
 */
function pg_backup_append_flags($name)
{
    return (preg_match('//u', (string) $name) === 1) ? 0x0800 : 0;
}


/**
 * The header in front of an entry's data. Pure.
 *
 * @param array $entry pg_backup_append_begin()'s entry
 * @param int   $packed bytes the data takes in the archive
 * @return string always as long, whatever the sizes are
 */
function pg_backup_append_local_header(array $entry, $packed)
{
    $extra = $entry['large'] ? pack('vvPP', 1, 16, $entry['bytes'], $packed) : '';

    return pack('VvvvvvVVVvv', 0x04034b50, $entry['large'] ? 45 : 20, pg_backup_append_flags($entry['name']), $entry['method'], $entry['time'], $entry['date'],
        $entry['crc'], $entry['large'] ? 0xFFFFFFFF : $packed, $entry['large'] ? 0xFFFFFFFF : $entry['bytes'], strlen($entry['name']), strlen($extra)) . $entry['name'] . $extra;
}


/**
 * An entry's line in the archive's table of contents. Pure.
 *
 * @param array $entry
 * @param int   $packed
 * @return string
 */
function pg_backup_append_central_header(array $entry, $packed)
{
    $far = ($entry['start'] >= 0xFFFFFFFF);
    $wide = $entry['large'] || $far;
    $values = ($entry['large'] ? pack('PP', $entry['bytes'], $packed) : '') . ($far ? pack('P', $entry['start']) : '');
    $extra = ($values !== '') ? pack('vv', 1, strlen($values)) . $values : '';

    return pack('VvvvvvvVVVvvvvvVV', 0x02014b50, $wide ? 45 : 20, $wide ? 45 : 20, pg_backup_append_flags($entry['name']), $entry['method'], $entry['time'], $entry['date'],
        $entry['crc'], $entry['large'] ? 0xFFFFFFFF : $packed, $entry['large'] ? 0xFFFFFFFF : $entry['bytes'], strlen($entry['name']), strlen($extra),
        0, 0, 0, 0, $far ? 0xFFFFFFFF : $entry['start']) . $entry['name'] . $extra;
}


/**
 * The end of the archive, behind its table of contents. Pure.
 *
 * @param int $count  entries
 * @param int $size   bytes of the table of contents
 * @param int $offset where it starts
 * @return string
 */
function pg_backup_append_tail($count, $size, $offset)
{
    $tail = '';

    if (($count >= 0xFFFF) || ($size >= 0xFFFFFFFF) || ($offset >= 0xFFFFFFFF)) {
        $tail = pack('VPvvVVPPPP', 0x06064b50, 44, 45, 45, 0, 0, $count, $count, $size, $offset)
            . pack('VVPV', 0x07064b50, 0, $offset + $size, 1);
    }

    return $tail . pack('VvvvvVVv', 0x06054b50, 0, 0, min($count, 0xFFFF), min($count, 0xFFFF), min($size, 0xFFFFFFFF), min($offset, 0xFFFFFFFF), 0);
}


/**
 * What identifies the files an entry is read from: their sizes and times. An
 * entry left half-way starts again when it no longer matches.
 *
 * @param array $paths
 * @return array array('stamp' => string, 'sizes' => int[]), sizes empty when
 *               one of them cannot be read
 */
function pg_backup_append_source(array $paths)
{
    $sizes = array();
    $stamp = '';

    foreach ($paths as $path) {
        clearstatcache(true, $path);

        if (!is_file($path) || !is_readable($path)) {
            return array('stamp' => '', 'sizes' => array());
        }

        $sizes[] = (int) filesize($path);
        $stamp .= filesize($path) . '-' . filemtime($path) . ' ';
    }

    return array('stamp' => md5($stamp), 'sizes' => $sizes);
}


/**
 * Whether PHP can count the archive once an entry is in it. An int of 32-bit
 * PHP ends at 2 GB, where places and sizes would come out wrong and the
 * archive unreadable; 64-bit PHP has no such end.
 *
 * @param int   $size  bytes of the archive so far
 * @param array $paths the entry's files
 * @param array $sizes their sizes
 * @param int   $bytes PHP_INT_SIZE
 * @return bool
 */
function pg_backup_append_fits($size, array $paths, array $sizes, $bytes = PHP_INT_SIZE)
{
    if ($bytes >= 8) {
        return true;
    }

    foreach ($sizes as $i => $length) {

        // A size past 2 GB is reported negative, one past 4 GB small again.
        $in = ($length >= 0) ? @fopen($paths[$i], 'rb') : false;
        $more = ($in === false) || (fseek($in, $length) !== 0) || ((string) fread($in, 1) !== '');

        if ($in !== false) {
            fclose($in);
        }

        if ($more) {
            return false;
        }
    }

    // Room for the headers and the table of contents.
    return ($size + array_sum($sizes)) < 2000000000;
}


/**
 * Pack a part of one entry, and the header and its line in the table of
 * contents with it. The state says where the archive stands:
 * 'size' and 'central' (bytes written of each file), 'count' and 'entry', the
 * entry a run stopped inside, or null.
 *
 * The data is read up to the size it had when the entry began, so a file that
 * grows meanwhile still gives an entry whose sizes and checksum are right.
 *
 * @param resource $archive open for reading and writing
 * @param resource $contents the table of contents, likewise
 * @param array    $state
 * @param string   $name    the entry's name in the archive
 * @param array    $paths   the files it holds, one after the other
 * @param int      $budget  bytes to read at most
 * @return array array(the state, bytes read); 'entry' is null once it is whole
 * @throws Exception when a file cannot be read or the disk is full
 */
function pg_backup_append_entry($archive, $contents, array $state, $name, array $paths, $budget)
{
    $source = pg_backup_append_source($paths);
    $source['stamp'] = md5($name . "\0" . $source['stamp']);

    // Gone or not readable: left out, as every backup does.
    if (!$source['sizes']) {
        if (!empty($state['entry'])) {
            $state['size'] = $state['entry']['start'];
        }
        $state['entry'] = null;
        return array($state, 0);
    }

    if (!pg_backup_append_fits($state['size'], $paths, $source['sizes'])) {
        throw new Exception(lang('A backup of more than 2 GB needs 64-bit PHP on the server.'));
    }

    if (!empty($state['entry']) && ($state['entry']['stamp'] !== $source['stamp'])) {
        $state['size'] = $state['entry']['start'];
        $state['entry'] = null;
    }

    if (empty($state['entry'])) {
        $time = getdate(max(315619200, (int) filemtime($paths[0])));
        $entry = array(
            'name'   => (string) $name,
            'stamp'  => $source['stamp'],
            'start'  => (int) $state['size'],
            'part'   => 0,
            'offset' => 0,
            'bytes'  => 0,
            'crc'    => 0,
            'method' => (pg_backup_append_stored($name) || !function_exists('deflate_init')) ? 0 : 8,
            // Room for sizes a 32-bit field cannot hold; packed data can come
            // out a little larger than it went in.
            'large'  => (array_sum($source['sizes']) >= 0xF0000000),
            'time'   => ($time['hours'] << 11) | ($time['minutes'] << 5) | ($time['seconds'] >> 1),
            'date'   => (($time['year'] - 1980) << 9) | ($time['mon'] << 5) | $time['mday'],
        );
        $header = pg_backup_append_local_header($entry, 0);

        fseek($archive, $entry['start']);
        pg_backup_append_write($archive, $header);
        $state['size'] = $entry['start'] + strlen($header);
    } else {
        $entry = array('name' => (string) $name) + $state['entry'];
        fseek($archive, $state['size']);
    }

    // Every part is packed on its own: a run cannot take over the packer's
    // memory from the last one.
    $packer = ($entry['method'] === 8) ? deflate_init(ZLIB_ENCODING_RAW, array('level' => 6)) : null;
    $crc = hash_init('crc32b');
    $read = 0;

    while (($entry['part'] < count($paths)) && ($read < $budget)) {

        $left = $source['sizes'][$entry['part']] - $entry['offset'];

        if ($left <= 0) {
            $entry['part']++;
            $entry['offset'] = 0;
            continue;
        }

        $in = @fopen($paths[$entry['part']], 'rb');

        if (($in === false) || (fseek($in, $entry['offset']) !== 0)) {
            throw new Exception(lang(array('string' => 'The file {var:1} cannot be read.', 'vars' => array($name))));
        }

        while (($left > 0) && ($read < $budget)) {
            $data = fread($in, min($left, PG_BACKUP_READ_BYTES));

            if (($data === false) || ($data === '')) {
                fclose($in);
                throw new Exception(lang(array('string' => 'The file {var:1} cannot be read.', 'vars' => array($name))));
            }

            $length = strlen($data);
            hash_update($crc, $data);
            // Every read is written out: PHP ignores a flush without data, so
            // a part that ends here could not be closed afterwards.
            $data = ($packer !== null) ? deflate_add($packer, $data, ZLIB_SYNC_FLUSH) : $data;
            pg_backup_append_write($archive, $data);
            $state['size'] += strlen($data);
            $entry['offset'] += $length;
            $read += $length;
            $left -= $length;
        }

        fclose($in);
    }

    while (($entry['part'] < count($paths)) && ($entry['offset'] >= $source['sizes'][$entry['part']])) {
        $entry['part']++;
        $entry['offset'] = 0;
    }

    $whole = ($entry['part'] >= count($paths));

    if ($whole && ($packer !== null)) {
        $data = deflate_add($packer, '', ZLIB_FINISH);
        pg_backup_append_write($archive, $data);
        $state['size'] += strlen($data);
    }

    $entry['crc'] = pg_backup_crc32_combine($entry['crc'], current(unpack('N', hash_final($crc, true))), $read);
    $entry['bytes'] += $read;

    if (!$whole) {
        // Without the name: the state is JSON, which holds only UTF-8.
        unset($entry['name']);
        $state['entry'] = $entry;
        return array($state, $read);
    }

    $packed = $state['size'] - $entry['start'] - strlen(pg_backup_append_local_header($entry, 0));

    fseek($archive, $entry['start']);
    pg_backup_append_write($archive, pg_backup_append_local_header($entry, $packed));

    $line = pg_backup_append_central_header($entry, $packed);

    fseek($contents, $state['central']);
    pg_backup_append_write($contents, $line);
    $state['central'] += strlen($line);
    $state['count']++;
    $state['entry'] = null;

    return array($state, $read);
}


/**
 * Pack the entries $from to $to, as many as $budget bytes allow.
 *
 * What a stopped run wrote past the saved place is written over; the two
 * files are cut to length when the archive is closed.
 *
 * @param string $work  the working folder
 * @param array  $state pg_backup_append_entry()'s
 * @param array  $items array(array('name' => string, 'paths' => array), ...)
 * @param int    $from
 * @param int    $to
 * @param int    $budget
 * @return array array(the state, the next entry to pack)
 * @throws Exception
 */
function pg_backup_append_items($work, array $state, array $items, $from, $to, $budget)
{
    $archive = @fopen($work . '/archive.zip', 'c+b');
    $contents = @fopen($work . '/contents.bin', 'c+b');

    if (($archive === false) || ($contents === false)) {
        throw new Exception(lang(array('string' => '{var:1} could not be written to disk.', 'vars' => array('archive.zip'))));
    }

    try {
        while (($from < $to) && ($budget > 0)) {
            list($state, $read) = pg_backup_append_entry($archive, $contents, $state, $items[$from]['name'], $items[$from]['paths'], $budget);
            $budget -= $read;

            if ($state['entry'] === null) {
                $from++;
            }
        }
    } finally {
        // What the system still held back is written here, so a full disk can
        // show at the close.
        $written = @fflush($archive) && @fflush($contents);
        $written = @fclose($archive) && $written;
        $written = @fclose($contents) && $written;
    }

    if (!$written) {
        throw new Exception(lang(array('string' => '{var:1} could not be written to disk.', 'vars' => array('archive.zip'))));
    }

    return array($state, $from);
}


/**
 * Close the archive: the table of contents behind the entries. The archive is
 * then opened as the restore opens it. Can run again after a stop.
 *
 * @param string $work
 * @param array  $state
 * @return bool false when it was not written whole
 */
function pg_backup_append_close($work, array $state)
{
    $archive = @fopen($work . '/archive.zip', 'c+b');
    $contents = @fopen($work . '/contents.bin', 'rb');
    $ok = false;

    if (($archive !== false) && ($contents !== false) && @ftruncate($archive, $state['size']) && (fseek($archive, $state['size']) === 0)) {
        $tail = pg_backup_append_tail($state['count'], $state['central'], $state['size']);
        $ok = (@stream_copy_to_stream($contents, $archive, $state['central']) === $state['central'])
            && (@fwrite($archive, $tail) === strlen($tail));
    }

    if ($contents !== false) {
        fclose($contents);
    }

    if ($archive !== false) {
        $ok = @fclose($archive) && $ok;
    }

    if (!$ok) {
        return false;
    }

    $zip = new ZipArchive();

    if ($zip->open($work . '/archive.zip') !== true) {
        return false;
    }

    $ok = ($zip->numFiles === $state['count']) && ($zip->locateName('sql.sql') !== false);
    $zip->close();

    return $ok;
}


// ----------------------------------------------------------------------------
// The parts of an unfinished backup
// ----------------------------------------------------------------------------

/**
 * Whether the state of an unfinished backup can be gone on with: written by
 * this version of the software for this database at this version, by the same
 * way of writing, and touched within PG_BACKUP_PARTS_AGE. After an upgrade the
 * tables already dumped would not match the rest. Pure.
 *
 * @param mixed  $state
 * @param string $site    pg_backup_parts_site()
 * @param int    $touched when a run last saved it
 * @param int    $newest  the newest whole automatic backup's time, 0 for none
 * @param int    $now
 * @return bool
 */
function pg_backup_parts_usable($state, $site, $touched, $newest, $now)
{
    if (!is_array($state) || !isset($state['site'], $state['tables'], $state['zip'], $state['began']) || ($state['site'] !== $site)) {
        return false;
    }

    // Whole already, with only what follows to do: the archive it moved in is
    // the newest one itself.
    if (!empty($state['packing'])) {
        return (($now - $touched) <= PG_BACKUP_PARTS_AGE);
    }

    return (($now - $touched) <= PG_BACKUP_PARTS_AGE) && ($newest <= $state['began']);
}


/**
 * What the parts belong to, for pg_backup_parts_usable().
 *
 * @return string
 */
function pg_backup_parts_site()
{
    return md5(DB_HOST . "\0" . DB_DATABASE . "\0" . VERSION . "\0" . db_value('SELECT version FROM config') . "\0" . (class_exists('ZipArchive') ? 'zip' : 'folder'));
}


/**
 * The working folders of the automatic backup in data/temp.
 *
 * @param string|null $temp null for data/temp
 * @return array path => array('state' => array|null, 'touched' => int)
 */
function pg_backup_parts($temp = null)
{
    $temp = ($temp === null) ? PG_FUNCTIONS_DIR . '/data/temp' : $temp;
    $found = array();
    $entries = is_dir($temp) ? @scandir($temp) : false;

    foreach ((array) $entries as $entry) {

        $path = $temp . '/' . $entry;

        if (!preg_match('/^auto_backup_\d{14}_[0-9a-f]{8}$/', (string) $entry) || !is_dir($path)) {
            continue;
        }

        $file = is_file($path . '/state.json') ? $path . '/state.json' : '';
        $state = ($file !== '') ? json_decode((string) @file_get_contents($file), true) : null;

        $found[$path] = array(
            'state'   => is_array($state) ? $state : null,
            'touched' => (int) @filemtime(($file !== '') ? $file : $path),
        );
    }

    return $found;
}


/**
 * Save the state, whole or not at all: a run stopped while it wrote the file
 * would otherwise leave nothing to go on from.
 *
 * @param string $work
 * @param array  $state
 * @return bool
 */
function pg_backup_parts_save($work, array $state)
{
    $json = json_encode($state);

    if (@file_put_contents($work . '/state.tmp', $json) !== strlen($json)) {
        return false;
    }

    // rename() does not replace an existing file on every Windows server.
    return @rename($work . '/state.tmp', $work . '/state.json')
        || (@unlink($work . '/state.json') && @rename($work . '/state.tmp', $work . '/state.json'));
}


/**
 * Remove the parts of one backup, the folder copy a server without ZipArchive
 * writes beside data/backups with it.
 *
 * @param string     $work
 * @param array|null $state
 */
function pg_backup_parts_delete($work, $state)
{
    if (is_array($state) && isset($state['name']) && pg_backup_is_auto_name($state['name'])) {
        pg_backup_delete_tree(pg_backup_directory() . '/.' . $state['name'] . '.new');
    }

    pg_backup_delete_tree($work);
}


/**
 * The one run that may write the parts. The lock is the system's own: it goes
 * with the process, however that ends, where the job's lock in cron_runs only
 * runs out.
 *
 * @return resource|null null while another run holds it
 */
function pg_backup_parts_lock()
{
    $handle = @fopen(PG_FUNCTIONS_DIR . '/data/temp/auto_backup.lock', 'c');

    if ($handle === false) {
        return null;
    }

    if (!flock($handle, LOCK_EX | LOCK_NB)) {
        fclose($handle);
        return null;
    }

    return $handle;
}


/**
 * Whether an unfinished backup writes a folder of this name.
 *
 * @param string $name
 * @return bool
 */
function pg_backup_parts_own($name)
{
    foreach (pg_backup_parts() as $part) {
        if (isset($part['state']['name']) && ($part['state']['name'] === $name) && ((time() - $part['touched']) <= PG_BACKUP_PARTS_AGE)) {
            return true;
        }
    }

    return false;
}


/**
 * Whether an earlier run left something to go on with, the remote copy of a
 * whole backup included.
 *
 * @return bool
 */
function pg_backup_parts_waiting()
{
    foreach (pg_backup_parts() as $part) {
        if (($part['state'] !== null) && ((time() - $part['touched']) <= PG_BACKUP_PARTS_AGE)) {
            return true;
        }
    }

    return false;
}


/**
 * Clear the parts no run goes on with any more. For a site whose automatic
 * backup was switched off half-way; a run clears its own leftovers.
 *
 * @param int $now
 */
function pg_backup_parts_sweep($now)
{
    $old = array();

    foreach (pg_backup_parts() as $path => $part) {
        if (($now - $part['touched']) > PG_BACKUP_PARTS_AGE) {
            $old[$path] = $part['state'];
        }
    }

    if (!$old) {
        return;
    }

    $lock = pg_backup_parts_lock();

    if ($lock === null) {
        return;
    }

    foreach ($old as $path => $state) {
        pg_backup_parts_delete($path, $state);
    }

    fclose($lock);
}


/**
 * The automatic backup that is not whole yet, for the screens and the alert.
 *
 * @return array|null array('since' => when the site first tried, 'began' =>
 *                    when this one began, 'runs' => int); null for none
 */
function pg_backup_unfinished()
{
    $found = null;

    foreach (pg_backup_parts() as $part) {

        $state = $part['state'];

        if (($state === null) || !empty($state['packed']) || !isset($state['began'], $state['runs']) || ((time() - $part['touched']) > PG_BACKUP_PARTS_AGE)) {
            continue;
        }

        if (($found === null) || ($state['began'] > $found['began'])) {
            $found = array(
                'since' => isset($state['since']) ? (int) $state['since'] : (int) $state['began'],
                'began' => (int) $state['began'],
                'runs'  => (int) $state['runs'],
            );
        }
    }

    return $found;
}


/**
 * One sentence about it, '' when no backup is unfinished.
 *
 * @param array|null $unfinished pg_backup_unfinished()
 * @return string
 */
function pg_backup_unfinished_text($unfinished)
{
    if ($unfinished === null) {
        return '';
    }

    return lang(array(
        'string' => 'A new automatic backup began {var:1} and goes on at the next run; runs so far: {var:2}.',
        'vars'   => array(get_absolute_time(array('timestamp' => $unfinished['began'], 'format' => 'plain_text', 'timezone_type' => 'site')), pg_format_number($unfinished['runs'], 0)),
    ));
}


// ----------------------------------------------------------------------------
// The run
// ----------------------------------------------------------------------------

/**
 * How many seconds a run may work, 0 for no limit.
 *
 * JOB_TIME_LIMIT is the host's word and is kept. PHP's own limit counts only
 * where it could not be lifted. A stop from outside (a process manager, a
 * proxy) is known only from the last run: the parts say how long it worked
 * before it was cut, and this one ends in good time before that. Pure.
 *
 * @param int  $setting JOB_TIME_LIMIT, 0 for none
 * @param int  $php     max_execution_time as the request began
 * @param bool $lifted  whether PHP's limit was lifted
 * @param int  $cut     seconds the last run worked before it was stopped, 0 for none
 * @return int
 */
function pg_backup_run_limit($setting, $php, $lifted, $cut)
{
    $limits = array();

    if ($setting > 0) {
        $limits[] = (int) $setting;
    } elseif (!$lifted && ($php > 0)) {
        $limits[] = (int) $php;
    }

    if ($cut > 0) {
        $limits[] = max(10, (int) $cut);
    }

    return $limits ? min($limits) : 0;
}


/**
 * The state after the start of another run: the run is counted, and one that
 * stopped at the same place as the one before leaves a mark. Pure.
 *
 * @param array $state
 * @param float $now microtime
 * @return array 'same' is how many runs in a row got no further
 */
function pg_backup_run_started(array $state, $now)
{
    $place = md5(json_encode(array($state['table_next'], $state['objects_done'], $state['file_next'], $state['zip'], $state['packed'])));

    $state['same'] = (isset($state['place']) && ($state['place'] === $place)) ? (int) $state['same'] + 1 : 0;
    $state['place'] = $place;
    $state['runs'] = (int) $state['runs'] + 1;

    // The last run never reached its end: it was stopped after it had last
    // saved. One stopped in its first unit says nothing about the time.
    if (!empty($state['open']) && ($state['saved'] > ($state['open'] + 1))) {
        $state['cut'] = (int) ceil($state['saved'] - $state['open']);
    }

    $state['open'] = $now;
    $state['saved'] = $now;

    return $state;
}


/**
 * The state of the backup this run works on: the parts an earlier run left,
 * or a new one. Every other leftover is removed.
 *
 * @param int $now
 * @return array array(working folder, state) -- folder '' when it could not be made
 */
function pg_backup_run_open($now)
{
    $site = pg_backup_parts_site();
    $newest = pg_backup_newest_auto();
    $use = '';
    $since = $now;
    $parts = pg_backup_parts();

    foreach ($parts as $path => $part) {
        if (pg_backup_parts_usable($part['state'], $site, $part['touched'], $newest, $now) && (($use === '') || ($part['state']['began'] > $parts[$use]['state']['began']))) {
            $use = $path;
        }
    }

    foreach ($parts as $path => $part) {
        if ($path !== $use) {
            // A backup begun again still waits since the first try.
            if (isset($part['state']['since']) && ((int) $part['state']['since'] > $newest)) {
                $since = min($since, (int) $part['state']['since']);
            }
            pg_backup_parts_delete($path, $part['state']);
        }
    }

    if ($use !== '') {
        return array($use, $parts[$use]['state']);
    }

    $work = PG_FUNCTIONS_DIR . '/data/temp/auto_backup_' . date('YmdHis', $now) . '_' . bin2hex(random_bytes(4));

    if (!@mkdir($work . '/sql', 0755, true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_full_disk.php');
        pg_backup_full_disk_look(dirname($work));
        pg_backup_delete_tree($work);
        $full = pg_backup_full_disk_text(pg_backup_needed_bytes(), lang('The automatic backup was not made and nothing half-made was kept.'));
        pg_backup_last_error(($full !== '') ? $full : lang(array('string' => 'Software Auto Backup error: the folder {var:1} could not be created.', 'vars' => array('data/temp/' . basename($work)))));
        return array('', array());
    }

    $tables = array();

    foreach (db_items("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
        $table = (string) reset($row);

        if (!in_array($table, pg_backup_skipped_tables(), true)) {
            $tables[] = $table;
        }
    }

    return array($work, array(
        'site'         => $site,
        'name'         => pg_backup_auto_name($now),
        'began'        => $now,
        'since'        => $since,
        'runs'         => 0,
        'tables'       => $tables,
        'table_next'   => 0,
        'objects_done' => false,
        'file_next'    => 0,
        'files'        => 0,
        'zip'          => array('size' => 0, 'central' => 0, 'count' => 0, 'entry' => null),
        'packing'      => false,
        'packed'       => false,
        'closed'       => false,
        'sends'        => 0,
    ));
}


/**
 * When the newest whole automatic backup was written.
 *
 * @return int 0 for none
 */
function pg_backup_newest_auto()
{
    $directory = pg_backup_directory();
    $newest = 0;

    foreach ((array) (is_dir($directory) ? @scandir($directory) : array()) as $entry) {
        if (pg_backup_is_auto_name($entry) && (is_file($directory . '/' . $entry) || pg_backup_folder_complete($directory . '/' . $entry))) {
            $newest = max($newest, pg_backup_taken_time($directory . '/' . $entry));
        }
    }

    return $newest;
}


/**
 * What the backup holds, in order: the dump, then the site's files and
 * layouts. Listed once, when the database is dumped: a file whose record is
 * in the dump is in the list.
 *
 * @return array names in the backup: 'sql.sql', 'files/…', 'layouts/…'
 */
function pg_backup_run_names()
{
    $names = array('sql.sql');

    foreach (array('files' => FILE_DIRECTORY_PATH, 'layouts' => LAYOUT_DIRECTORY_PATH) as $folder => $path) {
        foreach ((array) (is_dir($path) ? @scandir($path) : array()) as $entry) {
            if (($entry !== '.') && ($entry !== '..') && is_file($path . '/' . $entry)) {
                $names[] = $folder . '/' . $entry;
            }
        }
    }

    return $names;
}


/**
 * The files on disk behind a name of pg_backup_run_names().
 *
 * @param string $work
 * @param string $name
 * @param int    $tables tables dumped
 * @return array
 */
function pg_backup_run_paths($work, $name, $tables)
{
    if ($name !== 'sql.sql') {
        list($folder, $file) = explode('/', $name, 2);
        return array((($folder === 'files') ? FILE_DIRECTORY_PATH : LAYOUT_DIRECTORY_PATH) . '/' . $file);
    }

    $paths = array($work . '/sql/note.sql');

    for ($i = 0; $i < $tables; $i++) {
        $paths[] = $work . '/sql/' . $i . '.sql';
    }

    $paths[] = $work . '/sql/objects.sql';

    return $paths;
}


/**
 * Do one unit of pg_update_backup_state_next().
 *
 * @param string $work
 * @param array  $state
 * @param array  $unit
 * @param array  $names pg_backup_run_names(), from the database's end on
 * @return array the state with the unit done
 * @throws Throwable when it could not be done
 */
function pg_backup_run_unit($work, array $state, array $unit, array $names)
{
    if (($unit['kind'] === 'table') || ($unit['kind'] === 'objects')) {

        $table = ($unit['kind'] === 'table') ? $unit['table'] : '';
        $file = $work . '/sql/' . (($table !== '') ? $unit['index'] : 'objects') . '.sql';

        try {
            pg_update_backup_dump_unit($file, $table, $state['tables']);
        } catch (Exception $e) {
            // A table dropped since the backup began is no part of the site.
            if (($table === '') || db_value("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '" . e($table) . "'")) {
                throw $e;
            }
            file_put_contents($file, '');
        }

        if ($unit['kind'] === 'objects') {
            $names = pg_backup_run_names();

            // Not JSON: a file's name need not be UTF-8.
            $list = implode("\0", $names);

            if ((@file_put_contents($work . '/names.txt', $list) !== strlen($list)) || (@file_put_contents($work . '/sql/note.sql', pg_backup_dump_note()) === false)) {
                throw new Exception(lang(array('string' => '{var:1} could not be written to disk.', 'vars' => array('names.txt'))));
            }

            $state['files'] = count($names);
        }

    } elseif (($unit['kind'] === 'files') && class_exists('ZipArchive')) {

        $items = array();

        for ($i = $unit['from']; $i < $unit['to']; $i++) {
            $items[$i] = array('name' => $names[$i], 'paths' => pg_backup_run_paths($work, $names[$i], count($state['tables'])));
        }

        list($state['zip'], $unit['to']) = pg_backup_append_items($work, $state['zip'], $items, $unit['from'], $unit['to'], PG_BACKUP_UNIT_BYTES);

    } elseif ($unit['kind'] === 'files') {
        pg_backup_run_copy($work, $state, array_slice($names, $unit['from'], $unit['to'] - $unit['from']));
    } elseif (class_exists('ZipArchive')) {

        $target = pg_backup_directory() . '/' . $state['name'] . '.zip';

        // Moved in by a run that was stopped before it could say so.
        $moved = !is_file($work . '/archive.zip') && is_file($target) && (filemtime($target) >= $state['began']);

        if (!$moved && (!pg_backup_append_close($work, $state['zip']) || !pg_backup_move_in($work . '/archive.zip', $target))) {
            throw new Exception(lang(array('string' => 'The archive {var:1} could not be written.', 'vars' => array($state['name'] . '.zip'))));
        }

    } elseif ((!is_file(pg_backup_directory() . '/.' . $state['name'] . '.new/sql.sql') && !pg_backup_folder_complete(pg_backup_directory() . '/' . $state['name']))
        || !pg_backup_folder_finish(pg_backup_directory() . '/' . $state['name'])) {
        throw new Exception(lang(array('string' => 'The folder {var:1} could not be created.', 'vars' => array('data/backups/' . $state['name']))));
    }

    return pg_update_backup_state_advance($state, $unit);
}


/**
 * Copy a batch into the folder backup of a server without ZipArchive: sql.sql,
 * files/, layouts/ and a deny-all .htaccess, written beside data/backups'
 * list under a dotted name until the backup is whole.
 *
 * @param string $work
 * @param array  $state
 * @param array  $names
 * @throws Exception
 */
function pg_backup_run_copy($work, array $state, array $names)
{
    $folder = pg_backup_directory() . '/.' . $state['name'] . '.new';

    foreach (array('/files', '/layouts') as $sub) {
        if (!is_dir($folder . $sub)) {
            @mkdir($folder . $sub, 0777, true);
        }
    }

    pg_backup_folder_writing($folder, true);
    @file_put_contents($folder . '/.htaccess', 'deny from all');

    $failed = array();

    foreach ($names as $name) {

        if ($name === 'sql.sql') {
            if (!pg_update_backup_join_dump($work, count($state['tables'])) || !pg_backup_move_in($work . '/sql.sql', $folder . '/sql.sql')) {
                $failed[] = $name;
            }
            continue;
        }

        $paths = pg_backup_run_paths($work, $name, 0);

        // Deleted from the site since the list was made.
        if (!is_file($paths[0])) {
            continue;
        }

        clearstatcache(true, $folder . '/' . $name);

        if (!@copy($paths[0], $folder . '/' . $name) || (@filesize($folder . '/' . $name) !== @filesize($paths[0]))) {
            $failed[] = $name;
        }
    }

    if ($failed) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_full_disk.php');
        throw new Exception(pg_backup_copy_failure_message($failed, 3, file_exists(pg_backup_directory() . '/' . $state['name'])));
    }
}


/**
 * Work on the automatic backup until it is whole or the time is up.
 *
 * Call under pg_backup_parts_lock().
 *
 * @param int $limit   seconds the run may take, 0 for none; a cut the parts
 *                     remember shortens it (pg_backup_run_limit())
 * @param float $started microtime the process began
 * @return array array('ok' => bool, 'done' => bool, 'work' => string, 'state' => array);
 *               not ok: the reason is in pg_backup_last_error() and the parts are gone
 */
function pg_backup_run_parts($limit, $started)
{
    list($work, $state) = pg_backup_run_open(time());

    if ($work === '') {
        return array('ok' => false, 'done' => false, 'work' => '', 'state' => array());
    }

    $state = pg_backup_run_started($state, microtime(true));
    $limit = pg_backup_run_limit($limit, 0, true, isset($state['cut']) ? $state['cut'] : 0);
    $names = array();

    try {

        if ($state['same'] >= PG_BACKUP_SAME_PLACE_MAX) {
            $unit = pg_update_backup_state_next(array('sources' => array_fill(0, $state['files'], '')) + $state, 1);
            throw new Exception(lang(array(
                'string' => 'The server stopped {var:1} runs in a row at the same place: {var:2}.',
                'vars'   => array($state['same'], ($unit['kind'] === 'table') ? $unit['table'] : (($unit['kind'] === 'files') ? lang('Files') : $state['name'])),
            )));
        }

        while (true) {

            if (!pg_backup_parts_save($work, $state)) {
                throw new Exception(lang(array('string' => '{var:1} could not be written to disk.', 'vars' => array('state.json'))));
            }

            if ($state['objects_done'] && !$names && !$state['packed']) {
                $names = explode("\0", (string) @file_get_contents($work . '/names.txt'));

                if (count($names) !== $state['files']) {
                    throw new Exception(lang(array('string' => 'The file {var:1} cannot be read.', 'vars' => array('names.txt'))));
                }
            }

            $unit = pg_update_backup_state_next(array('sources' => $names) + $state, pg_update_backup_file_batch());

            if ($unit['kind'] === 'done') {
                break;
            }

            // The first unit is always tried: a run that starts late in its
            // time would otherwise never get anywhere.
            if (($limit > 0) && ($state['saved'] > $state['open']) && (microtime(true) >= ($started + $limit - min(15, max(1, $limit / 5))))) {
                $state['open'] = 0;
                pg_backup_parts_save($work, $state);
                return array('ok' => true, 'done' => false, 'work' => $work, 'state' => $state);
            }

            if ($unit['kind'] === 'pack') {
                $state['packing'] = true;
                pg_backup_parts_save($work, $state);
            }

            $state = pg_backup_run_unit($work, $state, $unit, $names);
            $state['saved'] = microtime(true);
            pg_cron_lock_extend('auto_backup');

            // The dump is in the archive: its parts would take its size again.
            if (($unit['kind'] === 'files') && ($unit['from'] === 0) && ($state['file_next'] > 0)) {
                pg_backup_parts_save($work, $state);
                pg_backup_delete_tree($work . '/sql');
            }
        }

    } catch (Throwable $e) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_full_disk.php');
        pg_backup_full_disk_look($work, pg_backup_directory());

        // The dump's own size, while its parts are there and all written.
        $dump = !empty($state['objects_done']) && is_dir($work . '/sql') ? folderSize($work . '/sql') : null;

        pg_backup_parts_delete($work, $state);
        $full = pg_backup_full_disk_text(pg_backup_needed_bytes($dump), lang('The automatic backup was not made and nothing half-made was kept.'));
        pg_backup_last_error(lang(array('string' => 'Software Auto Backup error: {var:1}', 'vars' => array(($full !== '') ? $full : $e->getMessage()))));
        return array('ok' => false, 'done' => false, 'work' => '', 'state' => $state);
    }

    return array('ok' => true, 'done' => true, 'work' => $work, 'state' => $state);
}


/**
 * The automatic backup: a run's share of the work and, once the backup is
 * whole, the retention and the remote copy.
 *
 * With ZipArchive the week's backup is one archive, data/backups/<name>.zip,
 * holding sql.sql, files/ and layouts/. Without it the backup is a folder of
 * the same name and content, and no remote copy is made.
 *
 * @return string 'done', 'more' when the next run goes on, 'busy' while
 *                another run writes, 'failed' with the reason in
 *                pg_backup_last_error()
 */
function pg_backup_run_auto()
{
    pg_backup_last_error('');

    $clock = pg_cron_clock();
    $setting = defined('JOB_TIME_LIMIT') ? (int) JOB_TIME_LIMIT : 0;
    $limit = pg_backup_run_limit($setting, $clock['limit'], ((int) ini_get('max_execution_time') === 0), 0);

    $lock = pg_backup_parts_lock();

    if ($lock === null) {
        return 'busy';
    }

    $directory = pg_backup_directory();

    if (!is_dir($directory)) {
        @mkdir($directory, 0777, true);
    }

    $run = pg_backup_run_parts($limit, $clock['started']);

    if (!$run['ok']) {
        log_activity(pg_backup_last_error(), 'SYSTEM');
        fclose($lock);
        return 'failed';
    }

    if (!$run['done']) {
        fclose($lock);
        return 'more';
    }

    $answer = pg_backup_run_close($run['work'], $run['state'], $limit, $clock['started']);

    // Leftovers of folder backups; not before, it would take this one's.
    pg_backup_folder_sweep($directory);
    fclose($lock);

    return $answer;
}


/**
 * What follows a whole backup: it is recorded, old ones go, the copy is sent.
 * The copy is its own step: a run stopped while it sent leaves the parts'
 * state, and the next run sends again, three times at most.
 *
 * @param string $work
 * @param array  $state
 * @param int    $limit
 * @param float  $started
 * @return string 'done' or 'more'
 */
function pg_backup_run_close($work, array $state, $limit, $started)
{
    $zip_path = class_exists('ZipArchive') ? pg_backup_directory() . '/' . $state['name'] . '.zip' : '';
    $settings = pg_backup_settings();

    if (!$state['closed']) {

        db("UPDATE config SET last_software_auto_backup = UNIX_TIMESTAMP()");

        // Scheduled job: there is no signed-in user to attribute the entry to.
        log_activity(($state['runs'] > 1)
            ? lang(array('string' => 'Software Auto Backup Success: finished in {var:1} runs.', 'vars' => array($state['runs'])))
            : lang('Software Auto Backup Success: finished in one run.'), 'SYSTEM');

        // Retention starts once the operator can see the setting: on a site that
        // has the code but not yet the 2026.4.8 columns, nothing is deleted.
        if (pg_backup_settings_ready()) {
            pg_backup_prune($settings['backup_keep']);
        }

        $state['closed'] = true;
        pg_backup_parts_save($work, $state);
    }

    if (($zip_path === '') || ($settings['backup_remote_type'] === '') || !is_file($zip_path)) {
        pg_backup_delete_tree($work);
        return 'done';
    }

    // An upload needs a run of its own when most of this one is used up.
    if (($limit > 0) && empty($state['waited']) && ((microtime(true) - $started) > ($limit / 2))) {
        $state['waited'] = true;
        $state['open'] = 0;
        pg_backup_parts_save($work, $state);
        return 'more';
    }

    $state['sends']++;

    if ($state['sends'] > 3) {
        pg_backup_remote_record(array('ok' => false, 'error' => lang('The server stopped the copy before it was sent whole.')));
        pg_backup_delete_tree($work);
        return 'done';
    }

    pg_backup_parts_save($work, $state);

    // An upload may take hours and has no units to extend the lock after.
    pg_cron_lock_extend('auto_backup', 14400);
    pg_backup_run_remote($zip_path);
    pg_backup_delete_tree($work);

    return 'done';
}


/**
 * Send the whole backup to the remote destination and apply the retention
 * there.
 *
 * @param string $zip_path
 */
function pg_backup_run_remote($zip_path)
{
    $settings = pg_backup_settings();

    list($type, $config) = pg_backup_remote_config();

    // Under the same names this archive would replace the week's archive of
    // the site at the address before, and the retention would delete its
    // older ones.
    if (pg_backup_remote_shared($type, $config) && pg_outside_waits()) {
        log_activity(lang(array('string' => 'The remote backup copy was not sent: the backups there belong to {var:1}.', 'vars' => array(pg_outside_other_site()))), 'SYSTEM');

        // A failure on record is the other site's: this copy tried nothing.
        if ($settings['backup_remote_error'] !== '') {
            db("UPDATE config SET backup_remote_error = ''");
        }

        return;
    }

    $sent = pg_backup_remote_send($zip_path, $type, $config);

    pg_backup_remote_record($sent);

    if ($sent['ok'] && pg_backup_cloud_is_type($type)) {
        pg_backup_cloud_folder_record($type, $config);
    }

    // The bucket or cloud folder keeps as many weeks as data/backups does.
    if ($sent['ok'] && (($type === 's3') || pg_backup_cloud_is_type($type))) {

        $pruned = ($type === 's3')
            ? pg_backup_s3_prune($config, $settings['backup_keep'])
            : pg_backup_cloud_prune($type, $config, $settings['backup_keep']);

        foreach ($pruned['deleted'] as $name) {
            log_activity(lang(array('string' => 'Old automatic backup {var:1} was deleted from the remote copy.', 'vars' => array($name))), 'SYSTEM');
        }

        if (!$pruned['ok']) {
            log_activity(lang(array('string' => 'Old automatic backups could not be deleted from the remote copy: {var:1}', 'vars' => array($pruned['error']))), 'SYSTEM');
        }
    }
}
