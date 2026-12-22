<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Small QR Code generator (byte mode, error correction level M, versions 1–10, up to 213 bytes) that draws SVG.
 * Enough for the short attendance check-in links; no third-party package needed.
 * The algorithm follows the QR Code standard (ISO/IEC 18004) as laid out in Project Nayuki's reference implementation (MIT).
 */
class QrCode
{
    /** Error correction codewords per block and number of blocks, level M, versions 1–10. */
    private const ECC_PER_BLOCK = [10, 16, 26, 18, 24, 16, 18, 22, 22, 26];
    private const BLOCKS = [1, 1, 1, 2, 2, 4, 4, 4, 5, 5];

    private int $size;
    /** @var array<int, array<int, bool>> */
    private array $modules = [];
    /** @var array<int, array<int, bool>> */
    private array $isFunction = [];

    private function __construct(private int $version) {}

    public static function svg(string $text, int $quiet = 4, string $label = 'QR code'): string
    {
        $qr = self::encode($text);
        $n = $qr->size + 2 * $quiet;
        $path = '';
        for ($y = 0; $y < $qr->size; $y++) {
            for ($x = 0; $x < $qr->size; $x++) {
                if ($qr->modules[$y][$x]) {
                    $path .= 'M'.($x + $quiet).' '.($y + $quiet).'h1v1h-1z';
                }
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$n.' '.$n.'" shape-rendering="crispEdges" role="img" aria-label="'.e($label).'">'
            .'<rect width="'.$n.'" height="'.$n.'" fill="#fff"/><path d="'.$path.'" fill="#000"/></svg>';
    }

    /** @return array<int, array<int, bool>> rows of dark (true) / light modules, without the quiet zone */
    public static function matrix(string $text): array
    {
        return self::encode($text)->modules;
    }

    private static function encode(string $text): self
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        for ($v = 1; $v <= 10; $v++) {
            $capacity = self::dataCodewords($v) * 8;
            $needed = 4 + ($v < 10 ? 8 : 16) + 8 * count($bytes);
            if ($needed <= $capacity) {
                break;
            }
        }
        if ($v > 10) {
            throw new InvalidArgumentException('Text is too long for a QR code here.');
        }

        // Bit stream: byte mode, length, data, terminator, padding
        $bits = [];
        $push = function (int $value, int $len) use (&$bits) {
            for ($i = $len - 1; $i >= 0; $i--) {
                $bits[] = ($value >> $i) & 1;
            }
        };
        $push(0b0100, 4);
        $push(count($bytes), $v < 10 ? 8 : 16);
        foreach ($bytes as $b) {
            $push($b, 8);
        }
        $capacity = self::dataCodewords($v) * 8;
        $push(0, min(4, $capacity - count($bits)));
        $push(0, (8 - count($bits) % 8) % 8);
        for ($pad = 0xEC; count($bits) < $capacity; $pad ^= 0xEC ^ 0x11) {
            $push($pad, 8);
        }
        $data = [];
        foreach (array_chunk($bits, 8) as $chunk) {
            $data[] = array_reduce($chunk, fn ($c, $b) => ($c << 1) | $b, 0);
        }

        $qr = new self($v);
        $qr->size = $v * 4 + 17;
        $qr->modules = array_fill(0, $qr->size, array_fill(0, $qr->size, false));
        $qr->isFunction = $qr->modules;
        $qr->drawFunctionPatterns();
        $qr->drawCodewords(self::addEccAndInterleave($data, $v));

        // Pick the mask with the lowest penalty
        $best = 0;
        $bestPenalty = PHP_INT_MAX;
        for ($m = 0; $m < 8; $m++) {
            $qr->applyMask($m);
            $qr->drawFormatBits($m);
            $p = $qr->penalty();
            if ($p < $bestPenalty) {
                [$best, $bestPenalty] = [$m, $p];
            }
            $qr->applyMask($m); // undo
        }
        $qr->applyMask($best);
        $qr->drawFormatBits($best);

        return $qr;
    }

    private static function rawCodewords(int $v): int
    {
        $r = (16 * $v + 128) * $v + 64;
        if ($v >= 2) {
            $align = intdiv($v, 7) + 2;
            $r -= (25 * $align - 10) * $align - 55;
            if ($v >= 7) {
                $r -= 36;
            }
        }

        return intdiv($r, 8);
    }

    private static function dataCodewords(int $v): int
    {
        return self::rawCodewords($v) - self::ECC_PER_BLOCK[$v - 1] * self::BLOCKS[$v - 1];
    }

    /** @param int[] $data */
    private static function addEccAndInterleave(array $data, int $v): array
    {
        $numBlocks = self::BLOCKS[$v - 1];
        $eccLen = self::ECC_PER_BLOCK[$v - 1];
        $raw = self::rawCodewords($v);
        $numShort = $numBlocks - $raw % $numBlocks;
        $shortLen = intdiv($raw, $numBlocks);
        $divisor = self::rsDivisor($eccLen);
        $blocks = [];
        for ($i = 0, $k = 0; $i < $numBlocks; $i++) {
            $len = $shortLen - $eccLen + ($i < $numShort ? 0 : 1);
            $dat = array_slice($data, $k, $len);
            $k += $len;
            $ecc = self::rsRemainder($dat, $divisor);
            if ($i < $numShort) {
                $dat[] = 0;
            }
            $blocks[] = array_merge($dat, $ecc);
        }
        $out = [];
        for ($i = 0, $n = count($blocks[0]); $i < $n; $i++) {
            foreach ($blocks as $j => $block) {
                if ($i !== $shortLen - $eccLen || $j >= $numShort) {
                    $out[] = $block[$i];
                }
            }
        }

        return $out;
    }

    private static function gfMul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF;
            $z ^= (($y >> $i) & 1) * $x;
        }

        return $z;
    }

    private static function rsDivisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::gfMul($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::gfMul($root, 0x02);
        }

        return $result;
    }

    private static function rsRemainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $d) {
                $result[$i] ^= self::gfMul($d, $factor);
            }
        }

        return $result;
    }

    private function set(int $x, int $y, bool $dark): void
    {
        $this->modules[$y][$x] = $dark;
        $this->isFunction[$y][$x] = true;
    }

    private function drawFunctionPatterns(): void
    {
        for ($i = 0; $i < $this->size; $i++) {
            $this->set(6, $i, $i % 2 === 0);
            $this->set($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$this->size - 4, 3], [3, $this->size - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $x = $cx + $dx;
                    $y = $cy + $dy;
                    if ($x >= 0 && $x < $this->size && $y >= 0 && $y < $this->size) {
                        $d = max(abs($dx), abs($dy));
                        $this->set($x, $y, $d !== 2 && $d !== 4);
                    }
                }
            }
        }
        $align = $this->alignmentPositions();
        $n = count($align);
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $n - 1) || ($i === $n - 1 && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->set($align[$i] + $dx, $align[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        $this->drawFormatBits(0); // reserved, redrawn after masking
        if ($this->version >= 7) {
            $rem = $this->version;
            for ($i = 0; $i < 12; $i++) {
                $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            }
            $bits = ($this->version << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $dark = (($bits >> $i) & 1) === 1;
                $a = $this->size - 11 + $i % 3;
                $b = intdiv($i, 3);
                $this->set($a, $b, $dark);
                $this->set($b, $a, $dark);
            }
        }
    }

    private function alignmentPositions(): array
    {
        if ($this->version === 1) {
            return [];
        }
        $num = intdiv($this->version, 7) + 2;
        $step = (int) ceil(($this->version * 4 + 4) / ($num * 2 - 2)) * 2;
        $result = [6];
        for ($pos = $this->size - 7; count($result) < $num; $pos -= $step) {
            array_splice($result, 1, 0, [$pos]);
        }

        return $result;
    }

    private function drawFormatBits(int $mask): void
    {
        $data = (0b00 << 3) | $mask; // level M = 00
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $bit = fn (int $i) => (($bits >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) {
            $this->set(8, $i, $bit($i));
        }
        $this->set(8, 7, $bit(6));
        $this->set(8, 8, $bit(7));
        $this->set(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->set(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->set($this->size - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->set(8, $this->size - 15 + $i, $bit($i));
        }
        $this->set(8, $this->size - 8, true);
    }

    private function drawCodewords(array $data): void
    {
        $i = 0;
        $total = count($data) * 8;
        for ($right = $this->size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $this->size; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $this->size - 1 - $vert : $vert;
                    if (! $this->isFunction[$y][$x] && $i < $total) {
                        $this->modules[$y][$x] = (($data[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->isFunction[$y][$x]) {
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
                    7 => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
                };
                if ($invert) {
                    $this->modules[$y][$x] = ! $this->modules[$y][$x];
                }
            }
        }
    }

    /** Standard penalty rules: runs, 2×2 blocks, finder-like patterns, dark/light balance. */
    private function penalty(): int
    {
        $n = $this->size;
        $p = 0;
        $dark = 0;
        $lines = [];
        for ($y = 0; $y < $n; $y++) {
            $lines[] = $this->modules[$y];
            $lines[] = array_column($this->modules, $y);
        }
        foreach ($lines as $line) {
            $run = 1;
            for ($i = 1; $i <= $n; $i++) {
                if ($i < $n && $line[$i] === $line[$i - 1]) {
                    $run++;
                    continue;
                }
                if ($run >= 5) {
                    $p += 3 + $run - 5;
                }
                $run = 1;
            }
            $s = implode('', array_map(fn ($b) => $b ? '1' : '0', $line));
            $p += 40 * (substr_count('0000'.$s.'0000', '00001011101') + substr_count('0000'.$s.'0000', '10111010000'));
        }
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                $c = $this->modules[$y][$x];
                $dark += $c ? 1 : 0;
                if ($x < $n - 1 && $y < $n - 1 && $c === $this->modules[$y][$x + 1] && $c === $this->modules[$y + 1][$x] && $c === $this->modules[$y + 1][$x + 1]) {
                    $p += 3;
                }
            }
        }
        $p += 10 * intdiv(abs($dark * 20 - $n * $n * 10), $n * $n);

        return $p;
    }
}
