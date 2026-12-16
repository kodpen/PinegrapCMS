<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * SLH-DSA-SHA2-192s signature verification (FIPS 205) in plain PHP.
 *
 * The verifier needs SHA-256 and SHA-512 from hash() and nothing else: no
 * OpenSSL, no extension beyond what every supported PHP ships. Only the pure
 * form of slh_verify (FIPS 205, Algorithm 24) is implemented, never the
 * pre-hash form. Parameters of the set (FIPS 205, Table 2): n = 24, h = 63,
 * d = 7, h' = 9, a = 14, k = 17, lg_w = 4, m = 39; F is SHA-256, H, T and
 * the message hash are SHA-512 (section 11.2.2).
 *
 * The 64-bit tree address is carried as an 8-byte string so that the code
 * gives the same answer where PHP integers are 32 bits wide.
 *
 * download_assistant.php at the root carries a twin of this module (the
 * da_slh_dsa_* functions): it runs where Pinegrap is not installed yet. The
 * two are kept identical in behaviour; tests/slh_dsa_test.php runs both
 * against the same vectors.
 *
 * Loaded by the code that verifies a release, not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Security parameter n in bytes, and the sizes derived from the set.
define('PG_SLH_DSA_N', 24);
define('PG_SLH_DSA_PUBLIC_KEY_BYTES', 48);
define('PG_SLH_DSA_SIGNATURE_BYTES', 16224);

/**
 * Verifies an SLH-DSA-SHA2-192s signature of $message (pure form).
 *
 * @param string $message    the signed bytes
 * @param string $signature  the 16,224 raw signature bytes
 * @param string $public_key the 48 raw bytes PK.seed || PK.root, or the
 *                           SubjectPublicKeyInfo PEM OpenSSL writes for it
 * @param string $context    the context string, at most 255 bytes; empty
 *                           for a release signature
 * @return bool true only when the signature verifies
 */
function pg_slh_dsa_verify($message, $signature, $public_key, $context = '')
{
    if (!is_string($message) || !is_string($signature) || !is_string($public_key) || !is_string($context)) {
        return false;
    }

    $key = pg_slh_dsa_public_key($public_key);

    if ($key === null || strlen($context) > 255 || strlen($signature) !== PG_SLH_DSA_SIGNATURE_BYTES) {
        return false;
    }

    // M' = toByte(0, 1) || toByte(|ctx|, 1) || ctx || M (FIPS 205, Algorithm 24).
    return pg_slh_dsa_verify_internal("\x00" . chr(strlen($context)) . $context . $message, $signature, $key);
}

/**
 * The 48 raw public key bytes from raw bytes or from a PEM public key.
 *
 * The PEM is the SubjectPublicKeyInfo of id-slh-dsa-sha2-192s
 * (2.16.840.1.101.3.4.3.22, RFC 9909): a fixed 18-byte DER prefix and the
 * key. Anything else, another parameter set included, is refused.
 *
 * @param string $public_key
 * @return string|null
 */
function pg_slh_dsa_public_key($public_key)
{
    if (strlen($public_key) === PG_SLH_DSA_PUBLIC_KEY_BYTES) {
        return $public_key;
    }

    if (!preg_match('/^\s*-----BEGIN PUBLIC KEY-----([A-Za-z0-9+\/=\s]+)-----END PUBLIC KEY-----\s*$/', $public_key, $match)) {
        return null;
    }

    $der = base64_decode(preg_replace('/\s+/', '', $match[1]), true);
    $prefix = "\x30\x40\x30\x0b\x06\x09\x60\x86\x48\x01\x65\x03\x04\x03\x16\x03\x31\x00";

    if (!is_string($der) || strlen($der) !== strlen($prefix) + PG_SLH_DSA_PUBLIC_KEY_BYTES || strncmp($der, $prefix, strlen($prefix)) !== 0) {
        return null;
    }

    return substr($der, strlen($prefix));
}

/**
 * slh_verify_internal (FIPS 205, Algorithm 20).
 *
 * @param string $message   M'
 * @param string $signature 16,224 bytes
 * @param string $key       48 bytes
 * @return bool
 */
function pg_slh_dsa_verify_internal($message, $signature, $key)
{
    $n = PG_SLH_DSA_N;
    $seed = substr($key, 0, $n);
    $root = substr($key, $n, $n);

    $r = substr($signature, 0, $n);
    $fors = substr($signature, $n, 17 * 15 * $n);
    $hypertree = substr($signature, $n + 17 * 15 * $n);

    // H_msg: MGF1-SHA-512(R || PK.seed || SHA-512(R || PK.seed || PK.root || M), m).
    $inner = $r . $seed . hash('sha512', $r . $seed . $root . $message, true);
    $digest = substr(hash('sha512', $inner . "\x00\x00\x00\x00", true), 0, 39);

    $md = substr($digest, 0, 30);

    // idx_tree: 7 bytes mod 2^54, as an 8-byte big-endian string.
    $tree = "\x00" . substr($digest, 30, 7);
    $tree[1] = chr(ord($tree[1]) & 0x3f);

    // idx_leaf: 2 bytes mod 2^9.
    $leaf = ((ord($digest[37]) << 8) | ord($digest[38])) & 0x1ff;

    $hash = pg_slh_dsa_hashers($seed);

    $address = array(0, $tree, 3, $leaf, 0, 0);
    $fors_key = pg_slh_dsa_fors_pk_from_sig($fors, $md, $hash, $address);

    return pg_slh_dsa_ht_verify($fors_key, $hypertree, $hash, $tree, $leaf, $root);
}

/**
 * The SHA-256 and SHA-512 states after PK.seed and its zero padding, the
 * prefix every F, H and T call shares (FIPS 205, section 11.2.2).
 *
 * @param string $seed PK.seed
 * @return array
 */
function pg_slh_dsa_hashers($seed)
{
    $f = hash_init('sha256');
    hash_update($f, $seed . str_repeat("\x00", 64 - PG_SLH_DSA_N));

    $h = hash_init('sha512');
    hash_update($h, $seed . str_repeat("\x00", 128 - PG_SLH_DSA_N));

    return array('f' => $f, 'h' => $h);
}

/**
 * F, H or T over the compressed address and $input, truncated to n bytes.
 *
 * @param array  $hash    pg_slh_dsa_hashers()
 * @param string $which   'f' for F, 'h' for H and T_l
 * @param array  $address array(layer, tree as 8 bytes, type, word 1, word 2, word 3)
 * @param string $input
 * @return string
 */
function pg_slh_dsa_hash(array $hash, $which, array $address, $input)
{
    $context = hash_copy($hash[$which]);
    hash_update($context, chr($address[0]) . $address[1] . chr($address[2]) . pack('NNN', $address[3], $address[4], $address[5]) . $input);

    return substr(hash_final($context, true), 0, PG_SLH_DSA_N);
}

/**
 * base_2b (FIPS 205, Algorithm 4): $count integers of $bits bits from $bytes.
 *
 * @param string $bytes
 * @param int    $bits
 * @param int    $count
 * @return int[]
 */
function pg_slh_dsa_base_2b($bytes, $bits, $count)
{
    $out = array();
    $in = 0;
    $held = 0;
    $total = 0;

    for ($i = 0; $i < $count; $i++) {
        while ($held < $bits) {
            $total = (($total << 8) | ord($bytes[$in])) & 0xffffff;
            $in++;
            $held += 8;
        }

        $held -= $bits;
        $out[] = ($total >> $held) & ((1 << $bits) - 1);
    }

    return $out;
}

/**
 * fors_pkFromSig (FIPS 205, Algorithm 17).
 *
 * @param string $signature SIG_FORS
 * @param string $md
 * @param array  $hash
 * @param array  $address   a FORS_TREE address with its key pair set
 * @return string
 */
function pg_slh_dsa_fors_pk_from_sig($signature, $md, array $hash, array $address)
{
    $n = PG_SLH_DSA_N;
    $indices = pg_slh_dsa_base_2b($md, 14, 17);
    $roots = '';

    for ($i = 0; $i < 17; $i++) {
        $offset = $i * 15 * $n;
        $address[4] = 0;
        $address[5] = ($i << 14) + $indices[$i];
        $node = pg_slh_dsa_hash($hash, 'f', $address, substr($signature, $offset, $n));

        for ($j = 0; $j < 14; $j++) {
            $sibling = substr($signature, $offset + ($j + 1) * $n, $n);
            $address[4] = $j + 1;

            if ((($indices[$i] >> $j) & 1) === 0) {
                $address[5] = $address[5] >> 1;
                $node = pg_slh_dsa_hash($hash, 'h', $address, $node . $sibling);
            } else {
                $address[5] = ($address[5] - 1) >> 1;
                $node = pg_slh_dsa_hash($hash, 'h', $address, $sibling . $node);
            }
        }

        $roots .= $node;
    }

    // FORS_ROOTS keeps the layer, tree and key pair and clears the rest.
    return pg_slh_dsa_hash($hash, 'h', array($address[0], $address[1], 4, $address[3], 0, 0), $roots);
}

/**
 * ht_verify (FIPS 205, Algorithm 13).
 *
 * @param string $message   the FORS public key
 * @param string $signature SIG_HT
 * @param array  $hash
 * @param string $tree      idx_tree as 8 bytes
 * @param int    $leaf      idx_leaf
 * @param string $root      PK.root
 * @return bool
 */
function pg_slh_dsa_ht_verify($message, $signature, array $hash, $tree, $leaf, $root)
{
    $size = (9 + 51) * PG_SLH_DSA_N;
    $node = $message;

    for ($layer = 0; $layer < 7; $layer++) {
        if ($layer > 0) {
            // idx_leaf = idx_tree mod 2^h', idx_tree = idx_tree >> h'.
            $leaf = ((ord($tree[6]) << 8) | ord($tree[7])) & 0x1ff;
            $tree = pg_slh_dsa_shift_tree($tree);
        }

        $node = pg_slh_dsa_xmss_pk_from_sig($leaf, substr($signature, $layer * $size, $size), $node, $hash, $layer, $tree);
    }

    return hash_equals($root, $node);
}

/**
 * An 8-byte big-endian value shifted right by h' = 9 bits.
 *
 * @param string $tree
 * @return string
 */
function pg_slh_dsa_shift_tree($tree)
{
    // A shift by one whole byte, then by the one bit left.
    $tree = "\x00" . substr($tree, 0, 7);
    $out = '';
    $carry = 0;

    for ($i = 0; $i < 8; $i++) {
        $byte = ord($tree[$i]);
        $out .= chr(($byte >> 1) | $carry);
        $carry = ($byte & 1) << 7;
    }

    return $out;
}

/**
 * xmss_pkFromSig (FIPS 205, Algorithm 11).
 *
 * @param int    $leaf
 * @param string $signature SIG_XMSS
 * @param string $message
 * @param array  $hash
 * @param int    $layer
 * @param string $tree
 * @return string
 */
function pg_slh_dsa_xmss_pk_from_sig($leaf, $signature, $message, array $hash, $layer, $tree)
{
    $n = PG_SLH_DSA_N;
    $node = pg_slh_dsa_wots_pk_from_sig(substr($signature, 0, 51 * $n), $message, $hash, array($layer, $tree, 0, $leaf, 0, 0));

    // A TREE address has no key pair word.
    $address = array($layer, $tree, 2, 0, 0, $leaf);

    for ($k = 0; $k < 9; $k++) {
        $sibling = substr($signature, (51 + $k) * $n, $n);
        $address[4] = $k + 1;

        if ((($leaf >> $k) & 1) === 0) {
            $address[5] = $address[5] >> 1;
            $node = pg_slh_dsa_hash($hash, 'h', $address, $node . $sibling);
        } else {
            $address[5] = ($address[5] - 1) >> 1;
            $node = pg_slh_dsa_hash($hash, 'h', $address, $sibling . $node);
        }
    }

    return $node;
}

/**
 * wots_pkFromSig (FIPS 205, Algorithm 8), with chain (Algorithm 5) inline.
 *
 * @param string $signature the 51 chain values
 * @param string $message   n bytes
 * @param array  $hash
 * @param array  $address   a WOTS_HASH address with its key pair set
 * @return string
 */
function pg_slh_dsa_wots_pk_from_sig($signature, $message, array $hash, array $address)
{
    $n = PG_SLH_DSA_N;
    $digits = pg_slh_dsa_base_2b($message, 4, 48);
    $checksum = 0;

    foreach ($digits as $digit) {
        $checksum += 15 - $digit;
    }

    // len2 * lg_w = 12 bits, shifted left by 4 to fill two bytes.
    $checksum <<= 4;
    $digits = array_merge($digits, pg_slh_dsa_base_2b(chr(($checksum >> 8) & 0xff) . chr($checksum & 0xff), 4, 3));

    $ends = '';

    for ($i = 0; $i < 51; $i++) {
        $value = substr($signature, $i * $n, $n);
        $address[4] = $i;

        for ($j = $digits[$i]; $j < 15; $j++) {
            $address[5] = $j;
            $value = pg_slh_dsa_hash($hash, 'f', $address, $value);
        }

        $ends .= $value;
    }

    return pg_slh_dsa_hash($hash, 'h', array($address[0], $address[1], 1, $address[3], 0, 0), $ends);
}
