<?php

/**
 * GlyphCountTest.php
 *
 * @category  Library
 * @package   PdfFont
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-font
 *
 * This file is part of tc-lib-pdf-font software library.
 */

namespace Test;

use Com\Tecnick\Pdf\Font\GlyphCount;

/**
 * Tests for the glyph count read from an sfnt font program.
 *
 * @category  Library
 * @package   PdfFont
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-font
 */
class GlyphCountTest extends TestUtil
{
    /**
     * Returns an sfnt program with the given table records followed by padding.
     *
     * @param string                                  $version Sfnt version tag.
     * @param array<int, array{0: string, 1: int, 2: int}> $tables  Tag, offset and length of each table.
     * @param string                                  $body    Bytes after the table directory.
     */
    protected static function program(string $version, array $tables, string $body): string
    {
        $out = $version . \pack('nnnn', \count($tables), 0, 0, 0);
        foreach ($tables as [$tag, $offset, $length]) {
            $out .= $tag . \pack('NNN', 0, $offset, $length);
        }

        return $out . $body;
    }

    /**
     * Returns a program with a maxp table holding the given glyph count right after the
     * directory of two tables.
     *
     * @param int    $num     Glyph count.
     * @param string $version Sfnt version tag.
     */
    protected static function maxpProgram(int $num, string $version = "\x00\x01\x00\x00"): string
    {
        return self::program($version, [['head', 200_000, 54], ['maxp', 44, 6]], "\x00\x00\x50\x00" . \pack('n', $num));
    }

    public function testReadsTheFixturePrograms(): void
    {
        $ttf = (string) \file_get_contents(__DIR__ . '/fixtures/shared/sharedtest.ttf');
        $this->assertSame(6, GlyphCount::read($ttf, false));
        $this->assertSame(6, GlyphCount::read((string) \gzcompress($ttf), true));
        $this->assertSame(6, GlyphCount::read((string) \gzcompress($ttf), true, \strlen($ttf)));

        $ivs = (string) \file_get_contents(__DIR__ . '/fixtures/ivs/ivstest.ttf');
        $this->assertSame(8, GlyphCount::read((string) \gzcompress($ivs), true));
    }

    public function testReadsEverySfntVersion(): void
    {
        $this->assertSame(1234, GlyphCount::read(self::maxpProgram(1234), false));
        $this->assertSame(65_535, GlyphCount::read(self::maxpProgram(65_535, 'true'), false));
        $this->assertSame(17, GlyphCount::read(self::maxpProgram(17, 'OTTO'), false));
        $this->assertSame(0, GlyphCount::read(self::maxpProgram(17, 'ttcf'), false));
        $this->assertSame(0, GlyphCount::read(self::maxpProgram(0), false));
    }

    /**
     * The last of two maxp records is read, as the TrueType importer does.
     */
    public function testReadsTheLastOfDuplicateRecords(): void
    {
        $maxp = "\x00\x00\x50\x00" . \pack('n', 11) . "\x00\x00\x50\x00" . \pack('n', 22);
        $program = self::program("\x00\x01\x00\x00", [['maxp', 44, 6], ['maxp', 50, 6]], $maxp);
        $this->assertSame(22, GlyphCount::read($program, false));
    }

    /**
     * A maxp table far into the program is reached across many compressed chunks.
     */
    public function testInflatesUpToTheGlyphCount(): void
    {
        $noise = '';
        for ($idx = 0; \strlen($noise) < 64_000; ++$idx) {
            $noise .= \md5((string) $idx, true);
        }

        $head = self::program("\x00\x01\x00\x00", [['maxp', 60_044, 6]], '');
        $program = $head . \substr($noise, 0, 60_044 - \strlen($head)) . "\x00\x00\x50\x00" . \pack('n', 4321);
        $compressed = (string) \gzcompress($program . $noise);
        $this->assertGreaterThan(60_000, \strlen($compressed));

        $this->assertSame(4321, GlyphCount::read($compressed, true));
        // a glyph count past the given program size is not read
        $this->assertSame(0, GlyphCount::read($compressed, true, 60_049));
        $this->assertSame(4321, GlyphCount::read($compressed, true, 60_050 + \strlen($noise)));
        // a program size smaller than the program still reads a glyph count within it
        $this->assertSame(4321, GlyphCount::read($compressed, true, 60_050));
    }

    /**
     * A program file is read only up to the chunk that holds the glyph count.
     *
     * @throws \Com\Tecnick\File\Exception
     */
    public function testReadsOnlyThePrefixOfAFile(): void
    {
        $this->setupTest();
        $dir = $this->getFontPath();
        $tail = '';
        for ($idx = 0; \strlen($tail) < 400_000; ++$idx) {
            $tail .= \md5((string) $idx, true);
        }

        $program = self::maxpProgram(321) . $tail;
        \file_put_contents($dir . 'raw.ttf', $program);
        \file_put_contents($dir . 'packed.z', (string) \gzcompress($program));

        $helper = new CountingFileHelper(allowedPaths: [\rtrim($dir, '/')]);
        $this->assertSame(321, GlyphCount::readFile($helper, $dir . 'raw.ttf', false));
        $this->assertSame(1, $helper->opens);
        $this->assertSame(1, $helper->reads);
        $this->assertSame(4096, $helper->bytes);

        $helper = new CountingFileHelper(allowedPaths: [\rtrim($dir, '/')]);
        $this->assertSame(321, GlyphCount::readFile($helper, $dir . 'packed.z', true, \strlen($program)));
        $this->assertSame(1, $helper->reads);
        $this->assertSame(4096, $helper->bytes);
    }

    /**
     * @throws \Com\Tecnick\File\Exception
     */
    public function testUnreadableFilesHaveNoGlyphCount(): void
    {
        $this->setupTest();
        $dir = $this->getFontPath();
        \file_put_contents($dir . 'short.ttf', \substr(self::maxpProgram(5), 0, 30));
        $helper = new CountingFileHelper(allowedPaths: [\rtrim($dir, '/')]);

        // missing, outside the allowed paths, and shorter than the directory
        $this->assertSame(0, GlyphCount::readFile($helper, $dir . 'missing.ttf', false));
        $this->assertSame(0, GlyphCount::readFile($helper, __DIR__ . '/fixtures/shared/sharedtest.ttf', false));
        $this->assertSame(0, GlyphCount::readFile($helper, $dir . 'short.ttf', false));
        $this->assertSame(30, $helper->bytes);
    }

    public function testInvalidProgramsHaveNoGlyphCount(): void
    {
        $valid = self::maxpProgram(99);
        $this->assertSame(99, GlyphCount::read($valid, false));

        $this->assertSame(0, GlyphCount::read('', false));
        $this->assertSame(0, GlyphCount::read('', true));
        // truncated header, directory and maxp table
        $this->assertSame(0, GlyphCount::read(\substr($valid, 0, 10), false));
        $this->assertSame(0, GlyphCount::read(\substr($valid, 0, 30), false));
        $this->assertSame(0, GlyphCount::read(\substr($valid, 0, 49), false));
        $this->assertSame(0, GlyphCount::read((string) \gzcompress(\substr($valid, 0, 49)), true));
        // no table, too many tables, no maxp table, maxp table too short
        $this->assertSame(0, GlyphCount::read(self::program("\x00\x01\x00\x00", [], \str_repeat("\x00", 64)), false));
        $many = \array_fill(0, 513, ['maxp', 12 + (513 * 16), 6]);
        $this->assertSame(0, GlyphCount::read(self::program("\x00\x01\x00\x00", $many, \str_repeat("\x00", 6)), false));
        $this->assertSame(0, GlyphCount::read(self::program('OTTO', [['head', 28, 6]], \str_repeat("\x00", 6)), false));
        $this->assertSame(0, GlyphCount::read(self::program('OTTO', [['maxp', 28, 4]], \str_repeat("\x01", 6)), false));
        // maxp offset past the end of the program and past the size limit
        $this->assertSame(0, GlyphCount::read(self::program('true', [['maxp', 0xFFFF_FFF0, 6]], ''), false));
        $this->assertSame(0, GlyphCount::read($valid, false, 40));
        // not a zlib stream, and a corrupted one
        $this->assertSame(0, GlyphCount::read($valid, true));
        $compressed = (string) \gzcompress($valid);
        $this->assertSame(0, GlyphCount::read(\substr($compressed, 0, 2) . \str_repeat("\xFF", 40), true));
    }
}
