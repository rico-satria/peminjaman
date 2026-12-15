<?php
declare(strict_types=1);

/**
 * Pure-PHP ISO/IEC 18004 QR Code SVG generator (Byte mode, ECC Level M, Versions 1-4).
 * Works 100% offline with zero external dependencies.
 */
final class QrSvg
{
    private const EXP = [];
    private static array $exp = [];
    private static array $log = [];

    // Version specs for ECC-M: [size, dataCodewords, ecPerBlock, blocks, alignmentCenters]
    private const SPECS = [
        1 => [21, 16, 10, 1, []],
        2 => [25, 28, 16, 1, [6, 18]],
        3 => [29, 44, 26, 1, [6, 22]],
        4 => [33, 64, 18, 2, [6, 26]],
    ];

    private static function initTables(): void
    {
        if (self::$exp) {
            return;
        }
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            self::$exp[$i] = $x;
            self::$log[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x11d;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            self::$exp[$i] = self::$exp[$i - 255];
        }
    }

    private static function gfMul(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }
        return self::$exp[self::$log[$a] + self::$log[$b]];
    }

    private static function rsEcc(array $data, int $ecLen): array
    {
        self::initTables();
        $gen = [1];
        for ($i = 0; $i < $ecLen; $i++) {
            $next = array_fill(0, count($gen) + 1, 0);
            $factor = self::$exp[$i];
            for ($j = 0, $n = count($gen); $j < $n; $j++) {
                $next[$j] ^= $gen[$j];
                $next[$j + 1] ^= self::gfMul($gen[$j], $factor);
            }
            $gen = $next;
        }

        $res = array_merge($data, array_fill(0, $ecLen, 0));
        $dataLen = count($data);
        for ($i = 0; $i < $dataLen; $i++) {
            $coef = $res[$i];
            if ($coef !== 0) {
                for ($j = 0; $j <= $ecLen; $j++) {
                    $res[$i + $j] ^= self::gfMul($gen[$j], $coef);
                }
            }
        }
        return array_slice($res, $dataLen);
    }

    public static function encode(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $len = count($bytes);
        $ver = 4;
        foreach (self::SPECS as $v => $spec) {
            // Byte mode: 4 bits mode + 8 bits len + 8*N bits + 4 bits terminator
            if ($len <= $spec[1] - 2) {
                $ver = $v;
                break;
            }
        }
        if ($len > self::SPECS[4][1] - 2) {
            $bytes = array_slice($bytes, 0, self::SPECS[4][1] - 2);
            $len = count($bytes);
        }

        [$size, $dataCount, $ecPerBlock, $blocks, $align] = self::SPECS[$ver];

        $bits = [];
        $pushBits = static function (int $val, int $count) use (&$bits): void {
            for ($i = $count - 1; $i >= 0; $i--) {
                $bits[] = ($val >> $i) & 1;
            }
        };

        $pushBits(0b0100, 4); // Byte mode
        $pushBits($len, 8);
        foreach ($bytes as $b) {
            $pushBits($b, 8);
        }
        $maxBits = $dataCount * 8;
        $termLen = min(4, $maxBits - count($bits));
        $pushBits(0, $termLen);
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }
        $pad = [0xec, 0x11];
        $padIdx = 0;
        while (count($bits) < $maxBits) {
            $pushBits($pad[$padIdx % 2], 8);
            $padIdx++;
        }

        $dataCodewords = [];
        for ($i = 0; $i < $maxBits; $i += 8) {
            $byte = 0;
            for ($j = 0; $j < 8; $j++) {
                $byte = ($byte << 1) | $bits[$i + $j];
            }
            $dataCodewords[] = $byte;
        }

        $blockSize = intdiv($dataCount, $blocks);
        $dataBlocks = [];
        $ecBlocks = [];
        for ($b = 0; $b < $blocks; $b++) {
            $chunk = array_slice($dataCodewords, $b * $blockSize, $blockSize);
            $dataBlocks[] = $chunk;
            $ecBlocks[] = self::rsEcc($chunk, $ecPerBlock);
        }

        $finalBytes = [];
        for ($i = 0; $i < $blockSize; $i++) {
            for ($b = 0; $b < $blocks; $b++) {
                $finalBytes[] = $dataBlocks[$b][$i];
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            for ($b = 0; $b < $blocks; $b++) {
                $finalBytes[] = $ecBlocks[$b][$i];
            }
        }

        $stream = [];
        foreach ($finalBytes as $fb) {
            for ($i = 7; $i >= 0; $i--) {
                $stream[] = ($fb >> $i) & 1;
            }
        }

        $matrix = array_fill(0, $size, array_fill(0, $size, null));
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        $setFn = static function (int $r, int $c, int $v) use (&$matrix, &$reserved, $size): void {
            if ($r >= 0 && $r < $size && $c >= 0 && $c < $size) {
                $matrix[$r][$c] = $v;
                $reserved[$r][$c] = true;
            }
        };

        $placeFinder = static function (int $tr, int $tc) use ($setFn): void {
            for ($r = -1; $r <= 7; $r++) {
                for ($c = -1; $c <= 7; $c++) {
                    $inBox = $r >= 0 && $r <= 6 && $c >= 0 && $c <= 6;
                    $val = $inBox && (
                        $r === 0 || $r === 6 || $c === 0 || $c === 6 ||
                        ($r >= 2 && $r <= 4 && $c >= 2 && $c <= 4)
                    ) ? 1 : 0;
                    $setFn($tr + $r, $tc + $c, $val);
                }
            }
        };

        $placeFinder(0, 0);
        $placeFinder(0, $size - 7);
        $placeFinder($size - 7, 0);

        if ($align) {
            foreach ($align as $ar) {
                foreach ($align as $ac) {
                    if ($reserved[$ar][$ac]) {
                        continue;
                    }
                    for ($r = -2; $r <= 2; $r++) {
                        for ($c = -2; $c <= 2; $c++) {
                            $val = (abs($r) === 2 || abs($c) === 2 || ($r === 0 && $c === 0)) ? 1 : 0;
                            $setFn($ar + $r, $ac + $c, $val);
                        }
                    }
                }
            }
        }

        for ($i = 8; $i < $size - 8; $i++) {
            $bit = ($i % 2 === 0) ? 1 : 0;
            if (!$reserved[6][$i]) {
                $setFn(6, $i, $bit);
            }
            if (!$reserved[$i][6]) {
                $setFn($i, 6, $bit);
            }
        }

        $setFn($size - 8, 8, 1);

        // Reserve format info cells
        for ($i = 0; $i < 9; $i++) {
            if ($i !== 6) {
                $reserved[8][$i] = true;
                $reserved[$i][8] = true;
            }
        }
        for ($i = 0; $i < 8; $i++) {
            $reserved[8][$size - 1 - $i] = true;
            if ($i < 7) {
                $reserved[$size - 1 - $i][8] = true;
            }
        }

        // Place data bits zigzag upward/downward
        $bitIdx = 0;
        $up = true;
        for ($col = $size - 1; $col > 0; $col -= 2) {
            if ($col === 6) {
                $col--;
            }
            for ($step = 0; $step < $size; $step++) {
                $r = $up ? ($size - 1 - $step) : $step;
                for ($dx = 0; $dx < 2; $dx++) {
                    $c = $col - $dx;
                    if (!$reserved[$r][$c]) {
                        $matrix[$r][$c] = $stream[$bitIdx] ?? 0;
                        $bitIdx++;
                    }
                }
            }
            $up = !$up;
        }

        // Choose best mask (0..7)
        $bestMask = 0;
        $bestScore = PHP_INT_MAX;
        $bestMatrix = $matrix;

        for ($mask = 0; $mask < 8; $mask++) {
            $cand = $matrix;
            for ($r = 0; $r < $size; $r++) {
                for ($c = 0; $c < $size; $c++) {
                    if ($reserved[$r][$c]) {
                        continue;
                    }
                    $inv = match ($mask) {
                        0 => ($r + $c) % 2 === 0,
                        1 => $r % 2 === 0,
                        2 => $c % 3 === 0,
                        3 => ($r + $c) % 3 === 0,
                        4 => (intdiv($r, 2) + intdiv($c, 3)) % 2 === 0,
                        5 => (($r * $c) % 2) + (($r * $c) % 3) === 0,
                        6 => ((($r * $c) % 2) + (($r * $c) % 3)) % 2 === 0,
                        7 => ((($r + $c) % 2) + (($r * $c) % 3)) % 2 === 0,
                    };
                    if ($inv) {
                        $cand[$r][$c] ^= 1;
                    }
                }
            }

            self::applyFormatBits($cand, $size, $mask);
            $score = self::penaltyScore($cand, $size);
            if ($score < $bestScore) {
                $bestScore = $score;
                $bestMask = $mask;
                $bestMatrix = $cand;
            }
        }

        return [$size, $bestMatrix];
    }

    private static function applyFormatBits(array &$m, int $size, int $mask): void
    {
        // ECC Level M = 00
        $data = (0b00 << 3) | $mask;
        $rem = $data << 10;
        $poly = 0b10100110111;
        for ($i = 14; $i >= 10; $i--) {
            if (($rem >> $i) & 1) {
                $rem ^= ($poly << ($i - 10));
            }
        }
        $fmt = (($data << 10) | $rem) ^ 0b101010000010010;

        $bits = [];
        for ($i = 14; $i >= 0; $i--) {
            $bits[] = ($fmt >> $i) & 1;
        }

        $coords1 = [
            [8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
            [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8],
        ];
        $coords2 = [
            [$size - 1, 8], [$size - 2, 8], [$size - 3, 8], [$size - 4, 8],
            [$size - 5, 8], [$size - 6, 8], [$size - 7, 8],
            [8, $size - 8], [8, $size - 7], [8, $size - 6], [8, $size - 5],
            [8, $size - 4], [8, $size - 3], [8, $size - 2], [8, $size - 1],
        ];
        for ($i = 0; $i < 15; $i++) {
            [$r1, $c1] = $coords1[$i];
            [$r2, $c2] = $coords2[$i];
            $m[$r1][$c1] = $bits[$i];
            $m[$r2][$c2] = $bits[$i];
        }
    }

    private static function penaltyScore(array $m, int $size): int
    {
        $score = 0;
        for ($r = 0; $r < $size; $r++) {
            $run = 1;
            for ($c = 1; $c < $size; $c++) {
                if ($m[$r][$c] === $m[$r][$c - 1]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $score += 3 + ($run - 5);
                    }
                    $run = 1;
                }
            }
            if ($run >= 5) {
                $score += 3 + ($run - 5);
            }
        }
        for ($c = 0; $c < $size; $c++) {
            $run = 1;
            for ($r = 1; $r < $size; $r++) {
                if ($m[$r][$c] === $m[$r - 1][$c]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $score += 3 + ($run - 5);
                    }
                    $run = 1;
                }
            }
            if ($run >= 5) {
                $score += 3 + ($run - 5);
            }
        }
        for ($r = 0; $r < $size - 1; $r++) {
            for ($c = 0; $c < $size - 1; $c++) {
                $v = $m[$r][$c];
                if ($v === $m[$r][$c + 1] && $v === $m[$r + 1][$c] && $v === $m[$r + 1][$c + 1]) {
                    $score += 3;
                }
            }
        }
        return $score;
    }
}

function render_qr_svg(string $payload, int $px = 128, string $label = 'Kode QR aset'): string
{
    [$size, $matrix] = QrSvg::encode($payload);
    $quiet = 2;
    $view = $size + $quiet * 2;
    $path = '';
    for ($r = 0; $r < $size; $r++) {
        for ($c = 0; $c < $size; $c++) {
            if ($matrix[$r][$c]) {
                $x = $c + $quiet;
                $y = $r + $quiet;
                $path .= "M{$x},{$y}h1v1h-1z";
            }
        }
    }
    $safeLabel = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
    return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $px . '" height="' . $px . '" viewBox="0 0 ' . $view . ' ' . $view . '" role="img" aria-label="' . $safeLabel . '" shape-rendering="crispEdges"><rect width="' . $view . '" height="' . $view . '" fill="#FFFFFF"/><path d="' . $path . '" fill="#1B2E26"/></svg>';
}
