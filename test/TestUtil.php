<?php

/**
 * TestUtil.php
 *
 * @category  Library
 * @package   PdfFont
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2015-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-font
 *
 * This file is part of tc-lib-pdf-font software library.
 */

namespace Test;

use Com\Tecnick\Pdf\Font\Stack;
use PHPUnit\Framework\TestCase;

/**
 * Test utilities
 *
 * @category  Library
 * @package   PdfFont
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2015-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-font
 *
 * @preserveGlobalState         disabled
 * @runTestsInSeparateProcesses
 */
class TestUtil extends TestCase
{
    protected function setupTest(): void
    {
        if (!\defined('K_PATH_FONTS')) {
            \define('K_PATH_FONTS', \dirname(__DIR__) . '/target/tmptest/');
        }

        self::resetDirectory((string) \constant('K_PATH_FONTS'));
    }

    /**
     * Remove a directory, if it exists, and create it again empty.
     */
    protected static function resetDirectory(string $path): void
    {
        self::removeDirectory($path);
        \mkdir($path, 0o755, true);
    }

    /**
     * Create a directory and its parents, if missing.
     */
    protected static function makeDirectory(string $path): void
    {
        if (!\is_dir($path)) {
            \mkdir($path, 0o755, true);
        }
    }

    /**
     * Remove a directory and everything below it, if it exists.
     */
    protected static function removeDirectory(string $path): void
    {
        if (\is_link($path) || \is_file($path)) {
            \unlink($path);
            return;
        }

        if (!\is_dir($path)) {
            return;
        }

        $entries = \scandir($path);
        foreach ($entries === false ? [] : $entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            self::removeDirectory($path . DIRECTORY_SEPARATOR . $entry);
        }

        \rmdir($path);
    }

    protected function getFontPath(): string
    {
        if (\defined('K_PATH_FONTS')) {
            return (string) \constant('K_PATH_FONTS');
        }

        return '';
    }

    public function bcAssertEqualsWithDelta(
        mixed $expected,
        mixed $actual,
        float $delta = 0.01,
        string $message = '',
    ): void {
        parent::assertEqualsWithDelta($expected, $actual, $delta, $message);
    }

    /**
     * @param class-string<\Throwable> $exception
     */
    public function bcExpectException(string $exception): void
    {
        parent::expectException($exception);
    }

    /**
     * Assert that the callback throws $exception and that the message mentions $needle.
     *
     * @param class-string<\Throwable> $exception
     */
    public function assertThrowsMessage(string $exception, string $needle, callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $thrown) {
            $this->assertInstanceOf($exception, $thrown);
            $this->assertStringContainsString($needle, $thrown->getMessage());
            return;
        }

        $this->fail($exception . ' mentioning "' . $needle . '" was not thrown.');
    }

    /**
     * Import FreeSans under a family name the generated font set does not contain, so no
     * styled variant of the family can be found.
     *
     * @return string Font family name.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function importIsolatedSans(): string
    {
        $copy = $this->getFontPath() . 'isolatedsans.ttf';
        \copy(\dirname(__DIR__) . '/util/vendor/tecnickcom/tc-font-mirror/freefont/FreeSans.ttf', $copy);
        $import = new \Com\Tecnick\Pdf\Font\Import($copy);

        return $import->getFontName();
    }

    /**
     * Decode a font definition file into an array of members.
     *
     * @return array<string, mixed>
     */
    protected function decodeDefinition(string $path): array
    {
        $raw = \file_get_contents($path);
        $this->assertIsString($raw, 'unable to read the definition file: ' . $path);

        /** @var mixed $decoded */
        $decoded = \json_decode($raw, true);
        $this->assertIsArray($decoded, 'the definition file must be valid JSON: ' . $path);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * Returns an integer member of an array, failing when it is absent or of another type.
     *
     * @param array<array-key, mixed> $data
     */
    protected function intMember(array $data, string|int $key): int
    {
        $this->assertArrayHasKey($key, $data);
        /** @var mixed $value */
        $value = $data[$key] ?? null;
        $this->assertIsInt($value, 'member ' . $key . ' must be an integer');

        return $value;
    }

    /**
     * Returns a string member of an array, failing when it is absent or of another type.
     *
     * @param array<array-key, mixed> $data
     */
    protected function stringMember(array $data, string|int $key): string
    {
        $this->assertArrayHasKey($key, $data);
        /** @var mixed $value */
        $value = $data[$key] ?? null;
        $this->assertIsString($value, 'member ' . $key . ' must be a string');

        return $value;
    }

    /**
     * Returns an array member of an array, failing when it is absent or of another type.
     *
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    protected function arrayMember(array $data, string|int $key): array
    {
        $this->assertArrayHasKey($key, $data);
        /** @var mixed $value */
        $value = $data[$key] ?? null;
        $this->assertIsArray($value, 'member ' . $key . ' must be an array');

        return $value;
    }

    /**
     * Returns the integer values of an array, keyed as they are.
     *
     * @param array<array-key, mixed> $data
     *
     * @return array<int, int>
     */
    protected function intMap(array $data): array
    {
        $map = [];
        /** @var mixed $value */
        foreach ($data as $key => $value) {
            $this->assertIsInt($value, 'entry ' . $key . ' must be an integer');
            $map[(int) $key] = $value;
        }

        return $map;
    }

    /**
     * Returns the fonts block written with the CIDSet streams.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Encrypt\Exception
     */
    protected function getFontsBlock(Stack $stack): string
    {
        $objnum = 100;
        $out = new \Com\Tecnick\Pdf\Font\Output(
            $stack->getFonts(),
            $objnum,
            new \Com\Tecnick\Pdf\Encrypt\Encrypt(false),
            null,
            null,
            true,
        );
        return $out->getFontsBlock();
    }

    /**
     * Returns the uncompressed data of the stream of the given object.
     */
    protected function getStreamData(string $block, int $objnum): string
    {
        $objpos = \strpos($block, $objnum . " 0 obj\n");
        $this->assertNotFalse($objpos);
        $start = \strpos($block, " stream\n", $objpos);
        $this->assertNotFalse($start);
        $start += 8;
        $end = \strpos($block, "\nendstream", $start);
        $this->assertNotFalse($end);

        $data = \gzuncompress(\substr($block, $start, $end - $start));
        $this->assertNotFalse($data);
        return $data;
    }

    /**
     * Returns the object number referenced by the given dictionary key.
     */
    protected function getRef(string $block, string $name): int
    {
        $matches = [];
        $this->assertSame(1, \preg_match('#/' . $name . ' (\d+) 0 R#', $block, $matches));
        return (int) ($matches[1] ?? 0);
    }

    /**
     * Returns the data of a stream encoded with the PNG Up predictor over rows of two bytes.
     *
     * @param string $data Predicted rows, each one prefixed with its filter type.
     */
    protected function undoPngUp(string $data): string
    {
        $out = '';
        $prev = "\0\0";
        foreach (\str_split($data, 3) as $row) {
            $this->assertSame("\x02", $row[0]);
            $cur =
                \chr((\ord($row[1] ?? "\0") + \ord($prev[0])) & 0xFF)
                . \chr((\ord($row[2] ?? "\0") + \ord($prev[1])) & 0xFF);
            $out .= $cur;
            $prev = $cur;
        }

        return $out;
    }

    /**
     * Returns the glyph offsets of the loca table of a font program.
     *
     * @return array<int, int>
     */
    protected function getLoca(string $program): array
    {
        $numTables = (\ord($program[4] ?? "\0") << 8) | \ord($program[5] ?? "\0");
        $short = false;
        $loca = '';
        for ($idx = 0; $idx < $numTables; ++$idx) {
            $rec = 12 + ($idx * 16);
            $tag = \substr($program, $rec, 4);
            /** @var array{1: int, 2: int} $pos */
            $pos = \unpack('N2', $program, $rec + 8);
            if ($tag === 'head') {
                $short = \substr($program, $pos[1] + 50, 2) === "\0\0";
            } elseif ($tag === 'loca') {
                $loca = \substr($program, $pos[1], $pos[2]);
            }
        }

        $this->assertNotSame('', $loca);
        /** @var array<int, int> $offsets */
        $unpacked = \unpack($short ? 'n*' : 'N*', $loca);
        $offsets = \array_values($unpacked === false ? [] : $unpacked);
        return $short ? \array_map(static fn(int $off): int => $off * 2, $offsets) : $offsets;
    }
}
