<?php
/**
 * QR code generator for Admin → QR Campaigns. No library and no GD needed.
 *
 * qr_matrix() encodes a short text (a campaign's tracking URL) in byte mode.
 * It picks the smallest version from 1 to 10 that fits at the error
 * correction level asked for, then raises the level as far as that version
 * still allows. qr_svg() and qr_png() draw the result with the standard
 * four-module quiet zone. Short codes like https://drawlead.com/q/abc234 come
 * out as version 3 (29 × 29 modules) at level Q, which scans easily from a
 * banner or across a room from a TV.
 *
 * The encoder follows ISO/IEC 18004 the way Project Nayuki's QR Code generator
 * library does (MIT License, https://www.nayuki.io/page/qr-code-generator-library):
 * same version tables, Reed-Solomon steps, module placement and mask scoring.
 * Versions above 10 are not needed for short links and are left out.
 */

/** Error correction codewords per block, by level and version (index 0 unused). */
const QR_ECC_PER_BLOCK = [
    'L' => [-1, 7, 10, 15, 20, 26, 18, 20, 24, 30, 18],
    'M' => [-1, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26],
    'Q' => [-1, 13, 22, 18, 26, 18, 24, 18, 22, 20, 24],
    'H' => [-1, 17, 28, 22, 16, 22, 28, 26, 26, 24, 28],
];

/** Number of error correction blocks, by level and version (index 0 unused). */
const QR_EC_BLOCKS = [
    'L' => [-1, 1, 1, 1, 1, 1, 2, 2, 2, 2, 4],
    'M' => [-1, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5],
    'Q' => [-1, 1, 1, 2, 2, 4, 4, 6, 6, 8, 8],
    'H' => [-1, 1, 1, 2, 4, 4, 4, 5, 6, 8, 8],
];

/** Alignment pattern centres per version. */
const QR_ALIGNMENT = [
    1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30],
    6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50],
];

/** The two format-information bits for each level. */
const QR_LEVEL_BITS = ['L' => 1, 'M' => 0, 'Q' => 3, 'H' => 2];

const QR_MAX_VERSION = 10;

/**
 * The QR code for $text as rows of booleans (true = dark), without the quiet
 * zone. $minLevel is the lowest error correction allowed: L, M, Q or H.
 *
 * @throws InvalidArgumentException when $text is too long for version 10.
 */
function qr_matrix(string $text, string $minLevel = 'M'): array
{
    $levels = ['L', 'M', 'Q', 'H'];
    $minIndex = array_search($minLevel, $levels, true);
    if ($minIndex === false) {
        throw new InvalidArgumentException('Unknown QR error correction level.');
    }
    $bytes = $text === '' ? [] : array_values(unpack('C*', $text));
    $n = count($bytes);

    $version = 0;
    for ($v = 1; $v <= QR_MAX_VERSION; $v++) {
        if (qr_bits_needed($n, $v) <= qr_data_codewords($v, $minLevel) * 8) {
            $version = $v;
            break;
        }
    }
    if ($version === 0) {
        throw new InvalidArgumentException('That text is too long for a QR code here.');
    }
    $level = $minLevel;
    foreach (array_slice($levels, $minIndex + 1) as $higher) {
        if (qr_bits_needed($n, $version) <= qr_data_codewords($version, $higher) * 8) {
            $level = $higher;
        }
    }

    // Data bits: byte mode, character count, the bytes, terminator, padding.
    $bits = [];
    $push = function (int $value, int $length) use (&$bits): void {
        for ($i = $length - 1; $i >= 0; $i--) {
            $bits[] = ($value >> $i) & 1;
        }
    };
    $push(0b0100, 4);
    $push($n, $version <= 9 ? 8 : 16);
    foreach ($bytes as $b) {
        $push($b, 8);
    }
    $capacity = qr_data_codewords($version, $level) * 8;
    $push(0, min(4, $capacity - count($bits)));
    $push(0, (8 - count($bits) % 8) % 8);
    for ($pad = 0xEC; count($bits) < $capacity; $pad ^= 0xEC ^ 0x11) {
        $push($pad, 8);
    }
    $codewords = array_fill(0, intdiv(count($bits), 8), 0);
    foreach ($bits as $i => $bit) {
        $codewords[$i >> 3] |= $bit << (7 - ($i & 7));
    }

    $qr = qr_new($version);
    qr_draw_function_patterns($qr, $level);
    qr_draw_codewords($qr, qr_add_ecc_and_interleave($codewords, $version, $level));

    // Try all eight masks and keep the one with the lowest penalty.
    $best = 0;
    $bestPenalty = PHP_INT_MAX;
    for ($mask = 0; $mask < 8; $mask++) {
        qr_apply_mask($qr, $mask);
        qr_draw_format_bits($qr, $level, $mask);
        $penalty = qr_penalty($qr['m']);
        if ($penalty < $bestPenalty) {
            $best = $mask;
            $bestPenalty = $penalty;
        }
        qr_apply_mask($qr, $mask); // masking is an XOR, so this undoes it
    }
    qr_apply_mask($qr, $best);
    qr_draw_format_bits($qr, $level, $best);
    return $qr['m'];
}

/** Bits the data takes in byte mode at this version: mode + count + bytes. */
function qr_bits_needed(int $byteCount, int $version): int
{
    $countBits = $version <= 9 ? 8 : 16;
    if ($byteCount >= (1 << $countBits)) {
        return PHP_INT_MAX;
    }
    return 4 + $countBits + 8 * $byteCount;
}

/** Modules left for data and error correction once the function patterns are drawn. */
function qr_raw_data_modules(int $version): int
{
    $result = (16 * $version + 128) * $version + 64;
    if ($version >= 2) {
        $numAlign = intdiv($version, 7) + 2;
        $result -= (25 * $numAlign - 10) * $numAlign - 55;
        if ($version >= 7) {
            $result -= 36;
        }
    }
    return $result;
}

function qr_data_codewords(int $version, string $level): int
{
    return intdiv(qr_raw_data_modules($version), 8)
        - QR_ECC_PER_BLOCK[$level][$version] * QR_EC_BLOCKS[$level][$version];
}

/** An empty symbol: 'm' = modules, 'f' = which modules are function patterns. */
function qr_new(int $version): array
{
    $size = $version * 4 + 17;
    $row = array_fill(0, $size, false);
    return ['v' => $version, 's' => $size, 'm' => array_fill(0, $size, $row), 'f' => array_fill(0, $size, $row)];
}

function qr_set_function(array &$qr, int $x, int $y, bool $dark): void
{
    $qr['m'][$y][$x] = $dark;
    $qr['f'][$y][$x] = true;
}

function qr_draw_function_patterns(array &$qr, string $level): void
{
    $size = $qr['s'];
    for ($i = 0; $i < $size; $i++) { // timing patterns
        qr_set_function($qr, 6, $i, $i % 2 === 0);
        qr_set_function($qr, $i, 6, $i % 2 === 0);
    }
    foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$cx, $cy]) { // finder patterns + separators
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $x = $cx + $dx;
                $y = $cy + $dy;
                if ($x >= 0 && $x < $size && $y >= 0 && $y < $size) {
                    $dist = max(abs($dx), abs($dy));
                    qr_set_function($qr, $x, $y, $dist !== 2 && $dist !== 4);
                }
            }
        }
    }
    $pos = QR_ALIGNMENT[$qr['v']];
    $last = count($pos) - 1;
    foreach ($pos as $i => $ay) { // alignment patterns, except where they would hit a finder
        foreach ($pos as $j => $ax) {
            if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) {
                continue;
            }
            for ($dy = -2; $dy <= 2; $dy++) {
                for ($dx = -2; $dx <= 2; $dx++) {
                    qr_set_function($qr, $ax + $dx, $ay + $dy, max(abs($dx), abs($dy)) !== 1);
                }
            }
        }
    }
    qr_draw_format_bits($qr, $level, 0); // reserves the area; redrawn once the mask is chosen
    if ($qr['v'] >= 7) {
        $rem = $qr['v'];
        for ($i = 0; $i < 12; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
        }
        $bits = ($qr['v'] << 12) | $rem;
        for ($i = 0; $i < 18; $i++) {
            $dark = (($bits >> $i) & 1) === 1;
            $a = $size - 11 + $i % 3;
            $b = intdiv($i, 3);
            qr_set_function($qr, $a, $b, $dark);
            qr_set_function($qr, $b, $a, $dark);
        }
    }
}

function qr_draw_format_bits(array &$qr, string $level, int $mask): void
{
    $data = (QR_LEVEL_BITS[$level] << 3) | $mask;
    $rem = $data;
    for ($i = 0; $i < 10; $i++) {
        $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
    }
    $bits = (($data << 10) | $rem) ^ 0x5412;
    $bit = fn (int $i): bool => (($bits >> $i) & 1) === 1;
    $size = $qr['s'];

    for ($i = 0; $i <= 5; $i++) { // first copy, around the top-left finder
        qr_set_function($qr, 8, $i, $bit($i));
    }
    qr_set_function($qr, 8, 7, $bit(6));
    qr_set_function($qr, 8, 8, $bit(7));
    qr_set_function($qr, 7, 8, $bit(8));
    for ($i = 9; $i < 15; $i++) {
        qr_set_function($qr, 14 - $i, 8, $bit($i));
    }
    for ($i = 0; $i < 8; $i++) { // second copy, split between the other two finders
        qr_set_function($qr, $size - 1 - $i, 8, $bit($i));
    }
    for ($i = 8; $i < 15; $i++) {
        qr_set_function($qr, 8, $size - 15 + $i, $bit($i));
    }
    qr_set_function($qr, 8, $size - 8, true); // the dark module
}

/** Split the data into blocks, add Reed-Solomon codewords to each, and interleave them. */
function qr_add_ecc_and_interleave(array $data, int $version, string $level): array
{
    $numBlocks = QR_EC_BLOCKS[$level][$version];
    $eccLen = QR_ECC_PER_BLOCK[$level][$version];
    $rawCodewords = intdiv(qr_raw_data_modules($version), 8);
    $numShort = $numBlocks - $rawCodewords % $numBlocks;
    $shortLen = intdiv($rawCodewords, $numBlocks);
    $divisor = qr_rs_divisor($eccLen);

    $blocks = [];
    for ($i = 0, $k = 0; $i < $numBlocks; $i++) {
        $dat = array_slice($data, $k, $shortLen - $eccLen + ($i < $numShort ? 0 : 1));
        $k += count($dat);
        $ecc = qr_rs_remainder($dat, $divisor);
        if ($i < $numShort) {
            $dat[] = 0; // placeholder, skipped below
        }
        $blocks[] = array_merge($dat, $ecc);
    }
    $result = [];
    $blockLen = count($blocks[0]);
    for ($i = 0; $i < $blockLen; $i++) {
        foreach ($blocks as $j => $block) {
            if ($i !== $shortLen - $eccLen || $j >= $numShort) {
                $result[] = $block[$i];
            }
        }
    }
    return $result;
}

function qr_rs_multiply(int $x, int $y): int
{
    $z = 0;
    for ($i = 7; $i >= 0; $i--) {
        $z = ($z << 1) ^ (($z >> 7) * 0x11D);
        $z ^= (($y >> $i) & 1) * $x;
    }
    return $z;
}

function qr_rs_divisor(int $degree): array
{
    $result = array_fill(0, $degree, 0);
    $result[$degree - 1] = 1;
    $root = 1;
    for ($i = 0; $i < $degree; $i++) {
        for ($j = 0; $j < $degree; $j++) {
            $result[$j] = qr_rs_multiply($result[$j], $root);
            if ($j + 1 < $degree) {
                $result[$j] ^= $result[$j + 1];
            }
        }
        $root = qr_rs_multiply($root, 0x02);
    }
    return $result;
}

function qr_rs_remainder(array $data, array $divisor): array
{
    $result = array_fill(0, count($divisor), 0);
    foreach ($data as $b) {
        $factor = $b ^ array_shift($result);
        $result[] = 0;
        foreach ($divisor as $i => $coef) {
            $result[$i] ^= qr_rs_multiply($coef, $factor);
        }
    }
    return $result;
}

/** Place the codeword bits in the zigzag order, skipping function patterns. */
function qr_draw_codewords(array &$qr, array $data): void
{
    $size = $qr['s'];
    $total = count($data) * 8;
    $i = 0;
    for ($right = $size - 1; $right >= 1; $right -= 2) {
        if ($right === 6) {
            $right = 5; // skip the vertical timing column
        }
        $upward = (($right + 1) & 2) === 0;
        for ($vert = 0; $vert < $size; $vert++) {
            for ($j = 0; $j < 2; $j++) {
                $x = $right - $j;
                $y = $upward ? $size - 1 - $vert : $vert;
                if (!$qr['f'][$y][$x] && $i < $total) {
                    $qr['m'][$y][$x] = (($data[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                    $i++;
                }
                // Any remainder bits stay light, as initialised.
            }
        }
    }
}

function qr_apply_mask(array &$qr, int $mask): void
{
    $size = $qr['s'];
    for ($y = 0; $y < $size; $y++) {
        for ($x = 0; $x < $size; $x++) {
            if ($qr['f'][$y][$x]) {
                continue;
            }
            $invert = match ($mask) {
                0 => ($x + $y) % 2 === 0,
                1 => $y % 2 === 0,
                2 => $x % 3 === 0,
                3 => ($x + $y) % 3 === 0,
                4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                5 => $x * $y % 2 + $x * $y % 3 === 0,
                6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
                default => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
            };
            if ($invert) {
                $qr['m'][$y][$x] = !$qr['m'][$y][$x];
            }
        }
    }
}

/** The standard mask penalty: long runs, 2×2 blocks, finder look-alikes, dark/light balance. */
function qr_penalty(array $m): int
{
    $size = count($m);
    $result = 0;
    $lines = [];
    for ($i = 0; $i < $size; $i++) {
        $lines[] = $m[$i];
        $lines[] = array_column($m, $i);
    }
    foreach ($lines as $line) {
        $runColor = false;
        $run = 0;
        $history = [0, 0, 0, 0, 0, 0, 0];
        foreach ($line as $cell) {
            if ($cell === $runColor) {
                $run++;
                if ($run === 5) {
                    $result += 3;
                } elseif ($run > 5) {
                    $result++;
                }
            } else {
                qr_finder_history_add($run, $history, $size);
                if (!$runColor) {
                    $result += qr_finder_count($history) * 40;
                }
                $runColor = $cell;
                $run = 1;
            }
        }
        if ($runColor) { // terminate: close a dark run, then add the light border
            qr_finder_history_add($run, $history, $size);
            $run = 0;
        }
        qr_finder_history_add($run + $size, $history, $size);
        $result += qr_finder_count($history) * 40;
    }
    $dark = 0;
    for ($y = 0; $y < $size; $y++) {
        for ($x = 0; $x < $size; $x++) {
            $dark += $m[$y][$x] ? 1 : 0;
            if ($y < $size - 1 && $x < $size - 1) {
                $c = $m[$y][$x];
                if ($c === $m[$y][$x + 1] && $c === $m[$y + 1][$x] && $c === $m[$y + 1][$x + 1]) {
                    $result += 3;
                }
            }
        }
    }
    $total = $size * $size;
    $result += ((int) ceil(abs($dark * 20 - $total * 10) / $total) - 1) * 10;
    return $result;
}

function qr_finder_history_add(int $run, array &$history, int $size): void
{
    if ($history[0] === 0) {
        $run += $size; // the light border before the first run
    }
    array_pop($history);
    array_unshift($history, $run);
}

function qr_finder_count(array $h): int
{
    $n = $h[1];
    $core = $n > 0 && $h[2] === $n && $h[3] === $n * 3 && $h[4] === $n && $h[5] === $n;
    return ($core && $h[0] >= $n * 4 && $h[6] >= $n ? 1 : 0)
         + ($core && $h[6] >= $n * 4 && $h[0] >= $n ? 1 : 0);
}

// ── Drawing ──

/**
 * The code as an SVG: one path of dark runs on a white square, quiet zone
 * included, so it scales to any print size. $size sets width/height in px
 * (0 leaves them out, for inline use sized by CSS).
 */
function qr_svg(array $m, int $size = 0, string $label = ''): string
{
    $quiet = 4;
    $n = count($m);
    $box = $n + 2 * $quiet;
    $d = '';
    foreach ($m as $y => $row) {
        for ($x = 0; $x < $n; $x++) {
            if (!$row[$x]) {
                continue;
            }
            $run = 1;
            while ($x + $run < $n && $row[$x + $run]) {
                $run++;
            }
            $d .= 'M' . ($x + $quiet) . ' ' . ($y + $quiet) . 'h' . $run . 'v1h-' . $run . 'z';
            $x += $run - 1;
        }
    }
    $dims = $size > 0 ? ' width="' . $size . '" height="' . $size . '"' : '';
    $a11y = $label !== '' ? ' role="img" aria-label="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '"' : '';
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $box . ' ' . $box . '"' . $dims . $a11y
        . ' shape-rendering="crispEdges"><rect width="' . $box . '" height="' . $box . '" fill="#fff"/>'
        . '<path fill="#000" d="' . $d . '"/></svg>';
}

/**
 * The code as a black-and-white PNG exactly $px wide and high. Every module is
 * a whole number of pixels so edges stay sharp; the few pixels left over go
 * into the white margin. Tagged 300 dpi, so 1200 px prints at 4 inches.
 */
function qr_png(array $m, int $px = 1200): string
{
    $quiet = 4;
    $n = count($m);
    $scale = max(1, intdiv($px, $n + 2 * $quiet));
    $size = max($px, $scale * ($n + 2 * $quiet));
    $offset = intdiv($size - $scale * $n, 2);
    $rowBytes = intdiv($size + 7, 8);

    // 1-bit greyscale: a set bit is white.
    $white = "\0" . str_repeat("\xFF", $rowBytes);
    $raw = str_repeat($white, $offset);
    foreach ($m as $row) {
        $line = array_fill(0, $rowBytes, 0xFF);
        foreach ($row as $x => $dark) {
            if (!$dark) {
                continue;
            }
            for ($p = $offset + $x * $scale, $end = $p + $scale; $p < $end; $p++) {
                $line[$p >> 3] &= ~(0x80 >> ($p & 7)) & 0xFF;
            }
        }
        $raw .= str_repeat("\0" . pack('C*', ...$line), $scale);
    }
    $raw .= str_repeat($white, $size - $offset - $scale * $n);

    $chunk = fn (string $type, string $data): string =>
        pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    return "\x89PNG\r\n\x1a\n"
        . $chunk('IHDR', pack('NNCCCCC', $size, $size, 1, 0, 0, 0, 0))
        . $chunk('pHYs', pack('NNC', 11811, 11811, 1)) // 11811 px per metre = 300 dpi
        . $chunk('IDAT', qr_zlib($raw))
        . $chunk('IEND', '');
}

/** zlib-wrapped deflate; stored (uncompressed) blocks if PHP's zlib is missing. */
function qr_zlib(string $data): string
{
    if (function_exists('gzcompress')) {
        return gzcompress($data, 9);
    }
    $out = "\x78\x01";
    $chunks = str_split($data, 65535) ?: [''];
    foreach ($chunks as $i => $c) {
        $len = strlen($c);
        $out .= chr($i === count($chunks) - 1 ? 1 : 0) . pack('vv', $len, $len ^ 0xFFFF) . $c;
    }
    return $out . pack('N', hexdec(hash('adler32', $data)));
}
