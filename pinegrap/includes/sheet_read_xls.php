<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The .xls reader of the importers' sheet reader (includes/fn/sheet_read.php):
 * excel_reader2.php, the bundled php-excel-reader, with the parts it gets
 * wrong for an import taken over in subclasses, so the library file itself
 * stays as it is.
 *
 * - The compound file is read with every block chain bounded: the library
 *   follows a chain that loops, or a count the header makes up, until memory
 *   runs out.
 * - The workbook stream and the sheet are walked once before the library
 *   walks them, and refused when they do not end where they say: the
 *   library's own walk past the end of the data never stops.
 * - Only the sheet asked for is read.
 * - A number is read as the exact double it is stored as (the library's own
 *   arithmetic makes 0 a tiny non-zero number), and a date is known by its
 *   number format read from the file in full (the library cannot decode a
 *   format stored as UTF-16, as Excel and other writers store them).
 * - A boolean, an error and the result of a formula are told apart, and a
 *   LABEL, RSTRING or a formula's text is decoded from the workbook's code page.
 *
 * Loaded by pg_sheet_xls_load() after excel_reader2.php.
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
 * The compound file (OLE2) around the workbook stream, every chain bounded.
 */
class Pg_Sheet_Xls_Ole extends OLERead
{
    // Declared here, as the library sets them on the fly (deprecated from
    // PHP 8.2) in the version this code runs with.
    public $error;
    public $numBigBlockDepotBlocks;
    public $sbdStartBlock;
    public $rootStartBlock;
    public $extensionBlock;
    public $numExtensionBlocks;
    public $bigBlockChain;
    public $smallBlockChain;
    public $entry;
    public $props;
    public $wrkbook;
    public $rootentry;

    public function __construct()
    {
    }

    /**
     * Reads the compound file's header and chains, as OLERead::read() does,
     * refusing a count or a block the file does not hold.
     *
     * @param string $sFileName
     * @return bool
     */
    public function read($sFileName)
    {
        $this->error = 1;
        $this->props = array();
        $this->wrkbook = null;
        $this->rootentry = null;
        $data = is_readable((string) $sFileName) ? @file_get_contents((string) $sFileName) : false;

        if (!is_string($data) || (strlen($data) < BIG_BLOCK_SIZE) || (substr($data, 0, 8) !== IDENTIFIER_OLE)) {
            return false;
        }

        $this->data = $data;
        $blocks = (int) floor(strlen($data) / BIG_BLOCK_SIZE);
        $this->numBigBlockDepotBlocks = GetInt4d($data, NUM_BIG_BLOCK_DEPOT_BLOCKS_POS);
        $this->sbdStartBlock = GetInt4d($data, SMALL_BLOCK_DEPOT_BLOCK_POS);
        $this->rootStartBlock = GetInt4d($data, ROOT_START_BLOCK_POS);
        $this->extensionBlock = GetInt4d($data, EXTENSION_BLOCK_POS);
        $this->numExtensionBlocks = GetInt4d($data, NUM_EXTENSION_BLOCK_POS);

        if (($this->numBigBlockDepotBlocks < 0) || ($this->numBigBlockDepotBlocks > $blocks)
            || ($this->numExtensionBlocks < 0) || ($this->numExtensionBlocks > $blocks)) {
            return false;
        }

        $depot = array();
        $in_header = (int) ((BIG_BLOCK_SIZE - BIG_BLOCK_DEPOT_BLOCKS_POS) / 4);
        $count = ($this->numExtensionBlocks !== 0) ? $in_header : min($in_header, $this->numBigBlockDepotBlocks);
        $pos = BIG_BLOCK_DEPOT_BLOCKS_POS;

        for ($i = 0; $i < $count; $i++) {
            $depot[$i] = GetInt4d($data, $pos);
            $pos += 4;
        }

        for ($j = 0; $j < $this->numExtensionBlocks; $j++) {
            $pos = ($this->extensionBlock + 1) * BIG_BLOCK_SIZE;

            if (($this->extensionBlock < 0) || ($pos + BIG_BLOCK_SIZE > strlen($data))) {
                return false;
            }

            $to_read = min($this->numBigBlockDepotBlocks - $count, (int) (BIG_BLOCK_SIZE / 4) - 1);

            for ($i = 0; $i < $to_read; $i++) {
                $depot[$count + $i] = GetInt4d($data, $pos);
                $pos += 4;
            }

            $count += max(0, $to_read);

            if ($count < $this->numBigBlockDepotBlocks) {
                $this->extensionBlock = GetInt4d($data, $pos);
            }
        }

        $this->bigBlockChain = array();

        for ($i = 0; $i < $this->numBigBlockDepotBlocks; $i++) {
            if (!isset($depot[$i]) || !$this->pg_block_ok($depot[$i])) {
                return false;
            }

            $pos = ($depot[$i] + 1) * BIG_BLOCK_SIZE;

            for ($j = 0; $j < BIG_BLOCK_SIZE / 4; $j++) {
                $this->bigBlockChain[] = GetInt4d($data, $pos);
                $pos += 4;
            }
        }

        $this->smallBlockChain = array();

        foreach ($this->pg_chain($this->sbdStartBlock) as $block) {
            $pos = ($block + 1) * BIG_BLOCK_SIZE;

            for ($j = 0; $j < BIG_BLOCK_SIZE / 4; $j++) {
                $this->smallBlockChain[] = GetInt4d($data, $pos);
                $pos += 4;
            }
        }

        $this->entry = $this->__readData($this->rootStartBlock);
        $this->__readPropertySets();

        if (($this->wrkbook === null) || ($this->rootentry === null)) {
            return false;
        }

        $this->error = 0;

        return true;
    }

    /**
     * Does a big block number name a block the file holds?
     *
     * @param int $block
     * @return bool
     */
    public function pg_block_ok($block)
    {
        return is_int($block) && ($block >= 0) && ((($block + 2) * BIG_BLOCK_SIZE) <= strlen($this->data));
    }

    /**
     * The big blocks of a chain in order, up to its end mark (-2). A chain
     * that loops, leaves the file or runs past the chain table ends the read
     * of it there.
     *
     * @param int $block the first block
     * @return int[]
     */
    public function pg_chain($block)
    {
        $out = array();
        $limit = count((array) $this->bigBlockChain);

        while (($block !== -2) && (count($out) < $limit) && $this->pg_block_ok($block)) {
            $out[] = $block;

            if (!isset($this->bigBlockChain[$block])) {
                break;
            }

            $block = $this->bigBlockChain[$block];
        }

        return $out;
    }

    /**
     * A stream kept in big blocks, from its first block.
     *
     * @param int $bl
     * @return string
     */
    public function __readData($bl) // phpcs:ignore PHPCompatibility.FunctionNameRestrictions.ReservedFunctionNames.MethodDoubleUnderscore -- overrides the library method OLERead::read() calls by this name
    {
        $data = '';

        foreach ($this->pg_chain($bl) as $block) {
            $data .= substr($this->data, ($block + 1) * BIG_BLOCK_SIZE, BIG_BLOCK_SIZE);
        }

        return $data;
    }

    /**
     * The workbook stream, from big blocks or from the root entry's small
     * blocks, as OLERead::getWorkBook() reads it, every chain bounded.
     *
     * @return string
     */
    public function getWorkBook()
    {
        if (!isset($this->props[$this->wrkbook], $this->props[$this->rootentry])) {
            return '';
        }

        $book = $this->props[$this->wrkbook];

        if ($book['size'] >= SMALL_BLOCK_THRESHOLD) {
            return substr($this->__readData($book['startBlock']), 0, max(0, (int) $book['size']));
        }

        $root = $this->__readData($this->props[$this->rootentry]['startBlock']);
        $stream = '';
        $block = $book['startBlock'];
        $limit = count((array) $this->smallBlockChain);
        $steps = 0;

        while (($block !== -2) && is_int($block) && ($block >= 0) && ($steps++ <= $limit) && (($block * SMALL_BLOCK_SIZE) < strlen($root))) {
            $stream .= substr($root, $block * SMALL_BLOCK_SIZE, SMALL_BLOCK_SIZE);

            if (!isset($this->smallBlockChain[$block])) {
                break;
            }

            $block = $this->smallBlockChain[$block];
        }

        return $stream;
    }
}

/**
 * One sheet of an .xls file, read by excel_reader2's Spreadsheet_Excel_Reader
 * with the checks and types the importers need.
 */
class Pg_Sheet_Xls_Reader extends Spreadsheet_Excel_Reader
{
    // Declared here, as the library sets them on the fly (deprecated from
    // PHP 8.2) in the version this code runs with.
    public $_encoderFunction;
    public $store_extended_info;
    public $version;
    public $nineteenFour;
    public $sn;

    /** @var int which worksheet is read, 0 for the first */
    public $pg_wanted = 0;

    /** @var int the boundsheet index of that worksheet, -1 until found */
    public $pg_found = -1;

    /** @var int worksheets met so far */
    public $pg_worksheets = 0;

    /** @var bool the stream was refused */
    public $pg_broken = false;

    /** @var array number format index => format code, decoded */
    public $pg_formats = array();

    /** @var string the code page of a BIFF5/7 workbook's text, as iconv names it */
    public $pg_codepage = 'CP1252';

    /**
     * @var array row => column => cell (0-based), each as its type letter
     * and value in one string (s, n, d, b or e, pg_sheet_rows()) or null for
     * an empty formula result: about a tenth of the memory of the library's
     * own cell, formatted text and details. The cells the walk types come
     * first; the library's addcell() fills in the rest.
     */
    public $pg_cells = array();

    /**
     * @var array the rows (row number => true) and columns (0-based => true)
     * the sheet hides: the hidden flag of a ROW or a COLINFO record, or a
     * size of 0
     */
    public $pg_hidden = array('rows' => array(), 'columns' => array());

    /**
     * The columns of a BIFF5 or BIFF8 sheet, A to IV: a cell past them is a
     * damaged file, not a row to pad out to 65,536 cells.
     */
    const PG_MAX_COLUMNS = 256;

    /**
     * The RSTRING record, a cell of styled text (Excel 5 and 95, and other
     * writers), which the library does not know.
     */
    const PG_RSTRING = 0xD6;

    /**
     * @param int $wanted which worksheet to read, 0 for the first
     */
    public function __construct($wanted = 0)
    {
        // The library's own constructor is not run: in the version written
        // for PHP 4 it is a method named like the class, which PHP 8 never
        // calls. Only what the read needs is set up.
        $this->_ole = new Pg_Sheet_Xls_Ole();
        $this->setUTFEncoder(function_exists('iconv') ? 'iconv' : 'mb');
        $this->store_extended_info = true;
        $this->nineteenFour = false;
        $this->pg_wanted = max(0, (int) $wanted);
    }

    /**
     * The workbook globals: walked once first, the formats and the code page
     * taken in full, and handed to the library only when every record lies
     * inside the stream and an EOF ends it.
     *
     * @return bool|int
     */
    public function _parse()
    {
        $data = (string) $this->data;
        $length = strlen($data);
        $pos = 0;
        $ended = false;
        $version = ($length >= 6) ? (ord($data[4]) | (ord($data[5]) << 8)) : 0;
        // The shared string table and its CONTINUE records, read here: the
        // library loses its place in a string whose formatting runs or
        // phonetic data a CONTINUE record cuts (and refuses the file), and
        // keeps only the last character of a string that goes on two bytes
        // a character after a split.
        $sst_at = -1;
        $sst = array();
        $in_sst = false;

        while ($pos + 4 <= $length) {
            $code = ord($data[$pos]) | (ord($data[$pos + 1]) << 8);
            $size = ord($data[$pos + 2]) | (ord($data[$pos + 3]) << 8);

            if ($pos + 4 + $size > $length) {
                break;
            }

            $record = substr($data, $pos + 4, $size);

            if ($code === SPREADSHEET_EXCEL_READER_TYPE_EOF) {
                $ended = true;
                break;
            }

            if ($code === SPREADSHEET_EXCEL_READER_TYPE_SST) {
                $sst_at = ($sst_at < 0) ? $pos : $sst_at;
                $sst[] = $record;
                $in_sst = true;
            } elseif (($code === SPREADSHEET_EXCEL_READER_TYPE_CONTINUE) && $in_sst) {
                $sst[] = $record;
            } else {
                $in_sst = false;
            }

            if (($code === 0x42) && ($size >= 2)) {
                $this->pg_codepage = $this->pg_codepage_name(ord($record[0]) | (ord($record[1]) << 8));
            } elseif (($code === SPREADSHEET_EXCEL_READER_TYPE_FORMAT) && ($size >= 3)) {
                $index = ord($record[0]) | (ord($record[1]) << 8);
                $this->pg_formats[$index] = ($version === SPREADSHEET_EXCEL_READER_BIFF8)
                    ? $this->pg_unicode($record, 2, true)
                    : $this->pg_bytes(substr($record, 3, ord($record[2])));
            } elseif (($code === SPREADSHEET_EXCEL_READER_TYPE_SST) && ($size >= 8)) {
                // The library loops once for every string the table says it
                // holds: a string takes at least three bytes.
                if ((ord($record[4]) | (ord($record[5]) << 8) | (ord($record[6]) << 16) | (ord($record[7]) << 24)) * 3 > $length) {
                    break;
                }
            }

            $pos += 4 + $size;
        }

        if (!$ended || ($length === 0)) {
            $this->pg_broken = true;

            return false;
        }

        if ($sst_at >= 0) {
            $this->sst = $this->pg_shared_strings($sst);
            // The library passes over a record it does not know: the table
            // is not read a second time.
            $this->data[$sst_at] = "\xFF";
            $this->data[$sst_at + 1] = "\xFF";
        }

        return parent::_parse();
    }

    /**
     * The shared string table (SST) as UTF-8 strings, from its record and
     * the CONTINUE records after it.
     *
     * A string's head (character count, option flags, run and phonetic
     * counts) is never split; its characters may be, and the part in the
     * next record starts with an option byte saying whether it is one or two
     * bytes a character; its formatting runs and phonetic data may be split
     * anywhere, with no byte added.
     *
     * @param string[] $records the SST record's data, then each CONTINUE's
     * @return string[]
     */
    public function pg_shared_strings($records)
    {
        $records = array_values($records);
        $strings = array();

        if (!isset($records[0]) || (strlen($records[0]) < 8)) {
            return $strings;
        }

        $unique = unpack('V', substr($records[0], 4, 4));
        $unique = (int) $unique[1];
        $record = 0;
        $pos = 8;
        $count = count($records);

        // Bytes taken across records with no option byte between them.
        $take = function ($bytes) use (&$records, &$record, &$pos, $count) {
            $out = '';

            while ($bytes > 0) {
                if ($pos >= strlen($records[$record])) {
                    if (++$record >= $count) {
                        return null;
                    }

                    $pos = 0;
                    continue;
                }

                $part = substr($records[$record], $pos, $bytes);
                $out .= $part;
                $pos += strlen($part);
                $bytes -= strlen($part);
            }

            return $out;
        };

        for ($index = 0; $index < $unique; $index++) {
            $head = $take(3);

            if ($head === null) {
                break;
            }

            $chars = ord($head[0]) | (ord($head[1]) << 8);
            $flags = ord($head[2]);
            $runs = 0;
            $phonetic = 0;

            if ($flags & 0x08) {
                $runs = $take(2);
                $runs = ($runs === null) ? 0 : (ord($runs[0]) | (ord($runs[1]) << 8));
            }

            if ($flags & 0x04) {
                $phonetic = $take(4);
                $phonetic = ($phonetic === null) ? 0 : (ord($phonetic[0]) | (ord($phonetic[1]) << 8) | (ord($phonetic[2]) << 16) | (ord($phonetic[3]) << 24));
            }

            $wide = ($flags & 0x01) !== 0;
            $utf16 = '';

            while ($chars > 0) {
                if ($pos >= strlen($records[$record])) {
                    // The characters go on in the next record, after its
                    // option byte.
                    if ((++$record >= $count) || ($records[$record] === '')) {
                        break 2;
                    }

                    $wide = (ord($records[$record][0]) & 0x01) !== 0;
                    $pos = 1;
                    continue;
                }

                $room = strlen($records[$record]) - $pos;
                $n = min($chars, $wide ? (int) floor($room / 2) : $room);

                if ($n < 1) {
                    // Half a two-byte character left: a damaged table.
                    break 2;
                }

                $part = substr($records[$record], $pos, $wide ? $n * 2 : $n);
                $utf16 .= $wide ? $part : implode("\0", str_split($part)) . "\0";
                $pos += strlen($part);
                $chars -= $n;
            }

            $strings[] = $this->pg_convert($utf16, 'UTF-16LE');

            if (($runs * 4 + $phonetic > 0) && ($take($runs * 4 + $phonetic) === null)) {
                break;
            }
        }

        return $strings;
    }

    /**
     * One sheet: only the worksheet asked for is read, after a walk that
     * finds its EOF inside the stream and takes the cells the library reads
     * without their type.
     *
     * @param int $spos where the sheet's BOF record starts
     * @return int
     */
    public function _parsesheet($spos)
    {
        $data = (string) $this->data;
        $length = strlen($data);

        if (($spos < 0) || ($spos + 8 > $length)) {
            return -1;
        }

        $substream = ord($data[$spos + 6]) | (ord($data[$spos + 7]) << 8);

        // A chart, macro or dialog sheet holds no cells and is not counted
        // as a sheet.
        if ($substream !== SPREADSHEET_EXCEL_READER_WORKSHEET) {
            return -2;
        }

        if ($this->pg_worksheets++ !== $this->pg_wanted) {
            return 0;
        }

        $version = ord($data[$spos + 4]) | (ord($data[$spos + 5]) << 8);
        $biff8 = ($version === SPREADSHEET_EXCEL_READER_BIFF8);
        $pos = $spos + 4 + (ord($data[$spos + 2]) | (ord($data[$spos + 3]) << 8));
        $ended = false;
        $formula_at = null;

        while ($pos + 4 <= $length) {
            $code = ord($data[$pos]) | (ord($data[$pos + 1]) << 8);
            $size = ord($data[$pos + 2]) | (ord($data[$pos + 3]) << 8);

            if ($pos + 4 + $size > $length) {
                break;
            }

            // The library reads only the low byte of the code for an EOF.
            if (($code & 0xFF) === SPREADSHEET_EXCEL_READER_TYPE_EOF) {
                $ended = true;
                break;
            }

            // Column widths, links and merged ranges are not read, and the
            // library walks every column, cell or range they name (a COLINFO
            // over 65,536 columns, a link over the whole sheet): the record
            // is passed over as one the library does not know.
            if (($code === SPREADSHEET_EXCEL_READER_TYPE_COLINFO) || ($code === SPREADSHEET_EXCEL_READER_TYPE_HYPER) || ($code === SPREADSHEET_EXCEL_READER_TYPE_MERGEDCELLS)) {
                $this->data[$pos] = "\xFF";
                $this->data[$pos + 1] = "\xFF";
            }

            $record = substr($data, $pos + 4, $size);
            $pos += 4 + $size;

            if ($size < 6) {
                continue;
            }

            if (($code === SPREADSHEET_EXCEL_READER_TYPE_ROW) || ($code === SPREADSHEET_EXCEL_READER_TYPE_COLINFO)) {
                $this->pg_note_hidden($code, $record);
            }

            $row = ord($record[0]) | (ord($record[1]) << 8);
            $column = ord($record[2]) | (ord($record[3]) << 8);

            if (!$this->pg_cell_columns_ok($code, $record, $column)) {
                $this->pg_broken = true;
                $this->pg_cells = array();

                return -1;
            }

            switch ($code) {
                case SPREADSHEET_EXCEL_READER_TYPE_BOOLERR:
                    if ($size >= 8) {
                        $this->pg_cells[$row][$column] = (ord($record[7]) === 0)
                            ? ('b' . ((ord($record[6]) !== 0) ? '1' : '0'))
                            : ('e' . $this->pg_error_text(ord($record[6])));
                    }
                    break;

                case SPREADSHEET_EXCEL_READER_TYPE_FORMULA:
                case SPREADSHEET_EXCEL_READER_TYPE_FORMULA2:
                    $formula_at = null;

                    // A result that is not a number has 0xFFFF in its last
                    // two bytes and its kind in the first.
                    if (($size >= 14) && (ord($record[12]) === 0xFF) && (ord($record[13]) === 0xFF)) {
                        $kind = ord($record[6]);

                        if ($kind === 0) {
                            // Text, in the STRING record that follows.
                            $formula_at = array($row, $column);
                        } elseif ($kind === 1) {
                            $this->pg_cells[$row][$column] = 'b' . ((ord($record[8]) !== 0) ? '1' : '0');
                        } elseif ($kind === 2) {
                            $this->pg_cells[$row][$column] = 'e' . $this->pg_error_text(ord($record[8]));
                        } elseif ($kind === 3) {
                            $this->pg_cells[$row][$column] = null;
                        }
                    }
                    break;

                case SPREADSHEET_EXCEL_READER_TYPE_STRING:
                    if ($formula_at !== null) {
                        $this->pg_cells[$formula_at[0]][$formula_at[1]] = 's' . ($biff8 ? $this->pg_unicode($record, 0, false) : $this->pg_bytes(substr($record, 2, ord($record[0]) | (ord($record[1]) << 8))));
                        $formula_at = null;
                    }
                    break;

                case SPREADSHEET_EXCEL_READER_TYPE_LABEL:
                case self::PG_RSTRING:
                    // A rich text cell (RSTRING) starts as a LABEL does; its
                    // formatting runs after the text are not read.
                    $this->pg_cells[$row][$column] = 's' . ($biff8 ? $this->pg_unicode($record, 6, false) : $this->pg_bytes(substr($record, 8, ord($record[6]) | (ord($record[7]) << 8))));
                    break;
            }

            if (($code !== SPREADSHEET_EXCEL_READER_TYPE_STRING) && ($code !== SPREADSHEET_EXCEL_READER_TYPE_FORMULA) && ($code !== SPREADSHEET_EXCEL_READER_TYPE_FORMULA2)) {
                $formula_at = null;
            }
        }

        if (!$ended) {
            $this->pg_broken = true;
            $this->pg_cells = array();

            return -1;
        }

        $this->pg_found = $this->sn;

        return parent::_parsesheet($spos);
    }

    /**
     * Does a cell record stay inside columns A to IV? A MULRK record's last
     * column must also be the one its length holds: the library reads as
     * many cells as the last column says, out of the bytes after the record
     * when it holds fewer. Other records are not cells and pass.
     *
     * @param int    $code   the record's type
     * @param string $record its data
     * @param int    $column its first column
     * @return bool
     */
    public function pg_cell_columns_ok($code, $record, $column)
    {
        if ($code === SPREADSHEET_EXCEL_READER_TYPE_MULRK) {
            $size = strlen($record);
            $last = ord($record[$size - 2]) | (ord($record[$size - 1]) << 8);

            return ($last < self::PG_MAX_COLUMNS) && ($last >= $column) && (($size - 6) === ($last - $column + 1) * 6);
        }

        $cells = array(
            SPREADSHEET_EXCEL_READER_TYPE_NUMBER, SPREADSHEET_EXCEL_READER_TYPE_RK, SPREADSHEET_EXCEL_READER_TYPE_RK2,
            SPREADSHEET_EXCEL_READER_TYPE_LABELSST, SPREADSHEET_EXCEL_READER_TYPE_LABEL, self::PG_RSTRING, SPREADSHEET_EXCEL_READER_TYPE_BOOLERR,
            SPREADSHEET_EXCEL_READER_TYPE_FORMULA, SPREADSHEET_EXCEL_READER_TYPE_FORMULA2,
        );

        return !in_array($code, $cells, true) || ($column < self::PG_MAX_COLUMNS);
    }

    /**
     * A NUMBER record's value, the double stored at its seventh byte, read
     * as it is (little-endian in the file).
     *
     * @param int $spos
     * @return float
     */
    public function createNumber($spos)
    {
        return $this->pg_double(substr((string) $this->data, $spos + 6, 8));
    }

    /**
     * Four bytes as a signed 32-bit number. The library's own reading keeps
     * the sign bit as a value on 64-bit PHP (a negative whole number in an
     * RK cell read as 1,073,741,817) and folds the two largest into -2, its
     * chain end mark, which made an RK -0.01 read as -1. Inside the
     * workbook stream nothing is a chain mark.
     *
     * @param string $data
     * @param int    $pos
     * @return int
     */
    public function _GetInt4d($data, $pos)
    {
        $bytes = substr((string) $data, (int) $pos, 4);

        if (strlen($bytes) !== 4) {
            return 0;
        }

        $value = unpack('V', $bytes);
        $value = (int) $value[1];

        return ($value >= 0x80000000) ? ($value - 0x100000000) : $value;
    }

    /**
     * An RK value: a whole number in the upper 30 bits, or the upper 30 bits
     * of a double; either divided by 100 when the lowest bit is set.
     *
     * @param int $rknum _GetInt4d()
     * @return float|int
     */
    public function _GetIEEE754($rknum)
    {
        $rknum = (int) $rknum;

        if (($rknum & 0x02) !== 0) {
            // An arithmetic shift keeps the sign of a signed number.
            $value = $rknum >> 2;
        } else {
            $value = $this->pg_double("\0\0\0\0" . pack('V', $rknum & 0xFFFFFFFC));
        }

        if (($rknum & 0x01) !== 0) {
            $value /= 100;
        }

        return $value;
    }

    /**
     * Eight bytes of a little-endian double as a float.
     *
     * @param string $bytes
     * @return float
     */
    public function pg_double($bytes)
    {
        if (strlen($bytes) !== 8) {
            return 0.0;
        }

        if (pack('d', 1.0) !== "\0\0\0\0\0\0\xf0\x3f") {
            $bytes = strrev($bytes);
        }

        $value = unpack('d', $bytes);

        return (float) $value[1];
    }

    /**
     * A cell the library read, kept in pg_cells unless the walk typed it
     * first. The library's own cell, its formatted text and its details are
     * not kept.
     *
     * @param int        $row    0-based
     * @param int        $col    0-based
     * @param mixed      $string what the library holds for it
     * @param array|null $info   its details (raw value, xfIndex)
     * @return void
     */
    public function addcell($row, $col, $string, $info = null)
    {
        if (isset($this->pg_cells[$row]) && array_key_exists($col, $this->pg_cells[$row])) {
            return;
        }

        $cell = $this->pg_cell($string, (array) $info);

        if ($cell !== null) {
            $this->pg_cells[$row][$col] = $cell['t'] . $cell['v'] . (isset($cell['currency']) ? "\0" . $cell['currency'] : '');
        }
    }

    /**
     * Why the sheet cannot be given: 'read' when the file could not be read,
     * 'sheet' when it has no such worksheet, '' when it was read.
     *
     * @return string
     */
    public function pg_error()
    {
        if ($this->pg_broken || ($this->_ole->error !== 0)) {
            return 'read';
        }

        if ($this->pg_found < 0) {
            // A workbook with no worksheet at all is not one.
            return ($this->pg_worksheets > 0) ? 'sheet' : 'read';
        }

        return '';
    }

    /**
     * The workbook's bytes and what only the read needed, let go once the
     * sheet is read: only pg_cells is kept.
     *
     * @return void
     */
    public function pg_release()
    {
        $this->data = '';
        $this->sst = array();
        $this->sheets = array();
        $this->_ole->data = '';
        $this->_ole->entry = '';
        $this->_ole->bigBlockChain = array();
        $this->_ole->smallBlockChain = array();
    }

    /**
     * The rows read, row number => row (pg_sheet_rows()), each made when it
     * is given.
     *
     * @return Generator
     */
    public function pg_each_row()
    {
        ksort($this->pg_cells);

        foreach (array_keys($this->pg_cells) as $index) {
            $columns = $this->pg_cells[$index];
            ksort($columns);
            $row = array();

            foreach ($columns as $column => $packed) {
                if (($packed === null) || ($packed === '')) {
                    continue;
                }

                while (count($row) < $column) {
                    $row[] = null;
                }

                // The currency of a number's format stands behind a zero byte.
                $parts = ($packed[0] === 'n') ? explode("\0", $packed, 2) : array($packed);
                $row[$column] = array('t' => $packed[0], 'v' => (string) substr($parts[0], 1)) + (isset($parts[1]) ? array('currency' => $parts[1]) : array());
            }

            // Given rows are let go as the walk goes on.
            unset($this->pg_cells[$index]);

            if (!empty($row)) {
                yield ((int) $index + 1) => $row;
            }
        }
    }

    /**
     * Notes in pg_hidden the row or the columns a ROW or a COLINFO record
     * hides.
     *
     * ROW: the row, two bytes; its height in the low 15 bits at 6; flags at
     * 12, 0x20 hidden. COLINFO: first and last column; the width at 4; flags
     * at 8, 0x01 hidden.
     *
     * @param int    $code
     * @param string $record
     * @return void
     */
    public function pg_note_hidden($code, $record)
    {
        $word = function ($at) use ($record) {
            return ord($record[$at]) | (ord($record[$at + 1]) << 8);
        };

        if ($code === SPREADSHEET_EXCEL_READER_TYPE_ROW) {
            if ((strlen($record) >= 14) && (($word(12) & 0x20) || (($word(6) & 0x7FFF) === 0))) {
                $this->pg_hidden['rows'][$word(0) + 1] = true;
            }

            return;
        }

        if ((strlen($record) >= 10) && (($word(8) & 0x01) || ($word(4) === 0))) {
            for ($column = $word(0); $column <= min($word(2), self::PG_MAX_COLUMNS - 1); $column++) {
                $this->pg_hidden['columns'][$column] = true;
            }
        }
    }

    /**
     * A cell the library read: a number (with its raw value and cell
     * style) or text.
     *
     * @param mixed $value   what the library holds for it
     * @param array $details its cellsInfo
     * @return array|null
     */
    public function pg_cell($value, $details)
    {
        if (isset($details['raw']) && (is_int($details['raw']) || is_float($details['raw']))) {
            $number = (float) $details['raw'];
            $xf = isset($details['xfIndex']) ? (int) $details['xfIndex'] : -1;

            if (($xf >= 0) && $this->pg_xf_is_date($xf)) {
                // A time alone (under one day) stays a fraction of a day.
                return array('t' => 'd', 'v' => ($this->nineteenFour && ($number >= 1)) ? pg_sheet_float_text($number + 1462) : pg_sheet_excel_serial(pg_sheet_float_text($number)));
            }

            // The float to Excel's 15 significant digits, written as PHP
            // writes a float otherwise ((string) keeps only 14, which cut a
            // 15-digit whole number to 1.2345678901234E+14); a whole number
            // under a format of zeros as the sheet shows it.
            $cell = array('t' => 'n', 'v' => pg_sheet_small_number_text(sprintf('%.15G', $number)));
            $digits = ($xf >= 0) ? $this->pg_xf_zero_digits($xf) : 0;

            if ($digits > 0) {
                return pg_sheet_zero_pad($cell, $digits);
            }

            $format = ($xf >= 0) ? (int) ($this->xfRecords[$xf]['formatIndex'] ?? -1) : -1;
            $currency = isset($this->pg_formats[$format]) ? pg_sheet_format_currency($this->pg_formats[$format]) : '';

            return $cell + (($currency !== '') ? array('currency' => $currency) : array());
        }

        if (($value === null) || ($value === '')) {
            return null;
        }

        return array('t' => 's', 'v' => (string) $value);
    }

    /**
     * Does a cell style's number format show a date or a time? The built-in
     * date and time formats (14 to 22, 45 to 47) and any format whose code
     * names a day, month, year, hour, minute or second
     * (pg_office_xlsx_format_kind()).
     *
     * @param int $xf
     * @return bool
     */
    public function pg_xf_is_date($xf)
    {
        if (!isset($this->xfRecords[$xf]['formatIndex'])) {
            return false;
        }

        $format = (int) $this->xfRecords[$xf]['formatIndex'];

        if ((($format >= 14) && ($format <= 22)) || (($format >= 45) && ($format <= 47))) {
            return true;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/office.php');

        return isset($this->pg_formats[$format]) && (pg_office_xlsx_format_kind($this->pg_formats[$format]) !== '');
    }

    /**
     * The digits a cell style's number format always shows when it is a run
     * of zeros (pg_sheet_zero_digits()), 0 for any other format. No
     * built-in format is one.
     *
     * @param int $xf
     * @return int
     */
    public function pg_xf_zero_digits($xf)
    {
        if (!isset($this->xfRecords[$xf]['formatIndex'])) {
            return 0;
        }

        $format = (int) $this->xfRecords[$xf]['formatIndex'];

        return isset($this->pg_formats[$format]) ? pg_sheet_zero_digits($this->pg_formats[$format]) : 0;
    }

    /**
     * A BIFF8 unicode string: its character count (2 bytes), option flags,
     * the optional run and extension counts, then the characters, one byte
     * each (Latin-1) or two (UTF-16LE).
     *
     * @param string $record
     * @param int    $start    where the character count is
     * @param bool   $extended rich text and extension blocks may follow the flags
     * @return string UTF-8
     */
    public function pg_unicode($record, $start, $extended)
    {
        if (strlen($record) < $start + 3) {
            return '';
        }

        $chars = ord($record[$start]) | (ord($record[$start + 1]) << 8);
        $flags = ord($record[$start + 2]);
        $pos = $start + 3;

        if ($extended) {
            $pos += (($flags & 0x08) ? 2 : 0) + (($flags & 0x04) ? 4 : 0);
        }

        if ($flags & 0x01) {
            return $this->pg_convert(substr($record, $pos, $chars * 2), 'UTF-16LE');
        }

        return $this->pg_convert(substr($record, $pos, $chars), 'ISO-8859-1');
    }

    /**
     * Text of a BIFF5/7 workbook, in its code page, as UTF-8.
     *
     * @param string $bytes
     * @return string
     */
    public function pg_bytes($bytes)
    {
        return $this->pg_convert((string) $bytes, $this->pg_codepage);
    }

    /**
     * Bytes in an encoding as UTF-8; as they are when neither iconv nor
     * mbstring knows the encoding.
     *
     * @param string $bytes
     * @param string $encoding
     * @return string
     */
    public function pg_convert($bytes, $encoding)
    {
        if (($bytes === '') || ($encoding === 'UTF-8')) {
            return $bytes;
        }

        if (function_exists('iconv')) {
            $text = @iconv($encoding, 'UTF-8//IGNORE', $bytes);

            if (is_string($text)) {
                return $text;
            }
        }

        if (function_exists('mb_convert_encoding')) {
            $text = @mb_convert_encoding($bytes, 'UTF-8', $encoding);

            if (is_string($text)) {
                return $text;
            }
        }

        return $bytes;
    }

    /**
     * A CODEPAGE record's number as the encoding name iconv knows.
     *
     * @param int $codepage
     * @return string
     */
    public function pg_codepage_name($codepage)
    {
        switch ($codepage) {
            case 367:
                return 'ASCII';

            case 1200:
                return 'UTF-16LE';

            case 10000:
            case 32768:
                return 'MACINTOSH';

            case 32769:
                return 'CP1252';

            case 65001:
                return 'UTF-8';
        }

        return in_array($codepage, array(437, 737, 775, 850, 852, 855, 857, 858, 860, 861, 862, 863, 864, 865, 866, 869, 874, 932, 936, 949, 950, 1250, 1251, 1252, 1253, 1254, 1255, 1256, 1257, 1258), true) ? 'CP' . $codepage : 'CP1252';
    }

    /**
     * A BIFF error code as the text a spreadsheet shows.
     *
     * @param int $code
     * @return string
     */
    public function pg_error_text($code)
    {
        $errors = array(0x00 => '#NULL!', 0x07 => '#DIV/0!', 0x0F => '#VALUE!', 0x17 => '#REF!', 0x1D => '#NAME?', 0x24 => '#NUM!', 0x2A => '#N/A');

        return isset($errors[$code]) ? $errors[$code] : '#N/A';
    }

    /**
     * The worksheets in their order, as the reader counts them: the
     * BOUNDSHEET records of the workbook globals, a chart, macro or dialog
     * sheet left out by its own BOF, as _parsesheet() leaves it out. Each
     * gives its name in UTF-8 (a BIFF8 short unicode string, or bytes in the
     * code page) and whether it is hidden (1 hidden, 2 very hidden); 'read'
     * when the workbook could not be read or holds no worksheet.
     *
     * @return array|string
     */
    public function pg_sheet_list()
    {
        if ($this->pg_broken || ($this->_ole->error !== 0)) {
            return 'read';
        }

        $data = (string) $this->data;
        $length = strlen($data);
        $biff8 = ($length >= 6) && ((ord($data[4]) | (ord($data[5]) << 8)) === SPREADSHEET_EXCEL_READER_BIFF8);
        $pos = 0;
        $out = array();

        // _parse() has found an EOF inside the stream before the globals'
        // end, so this walk ends there.
        while ($pos + 4 <= $length) {
            $code = ord($data[$pos]) | (ord($data[$pos + 1]) << 8);
            $size = ord($data[$pos + 2]) | (ord($data[$pos + 3]) << 8);

            if (($code === SPREADSHEET_EXCEL_READER_TYPE_EOF) || ($pos + 4 + $size > $length)) {
                break;
            }

            $record = substr($data, $pos + 4, $size);
            $pos += 4 + $size;

            if (($code !== SPREADSHEET_EXCEL_READER_TYPE_BOUNDSHEET) || ($size < 8)) {
                continue;
            }

            $at = ord($record[0]) | (ord($record[1]) << 8) | (ord($record[2]) << 16) | (ord($record[3]) << 24);

            if (($at < 0) || ($at + 8 > $length) || ((ord($data[$at + 6]) | (ord($data[$at + 7]) << 8)) !== SPREADSHEET_EXCEL_READER_WORKSHEET)) {
                continue;
            }

            if ($biff8) {
                $wide = (ord($record[7]) & 0x01) !== 0;
                $name = $this->pg_convert(substr($record, 8, ord($record[6]) * ($wide ? 2 : 1)), $wide ? 'UTF-16LE' : 'ISO-8859-1');
            } else {
                $name = $this->pg_bytes(substr($record, 7, ord($record[6])));
            }

            $out[] = array('name' => $name, 'hidden' => (ord($record[4]) & 0x03) !== 0);
        }

        return empty($out) ? 'read' : $out;
    }
}
