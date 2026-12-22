<?php

/**
 * GlyphMetricsTest.php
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

use Com\Tecnick\Pdf\Font\Exception as FontException;
use Com\Tecnick\Pdf\Font\GlyphMetrics;
use Com\Tecnick\Pdf\Font\Import;

/**
 * Tests for the glyph metrics read from an sfnt font program.
 *
 * The fixture test/fixtures/glyphrun/glyphrun.ttf has 2048 units per em and 9 glyphs:
 * .notdef 1024, space 512, a 1100, b 1150, c 1000, acutecomb 0, a_b 2000, c.alt 1300
 * and c.swash, past the 8 long metrics.
 *
 * @category  Library
 * @package   PdfFont
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-font
 */
class GlyphMetricsTest extends TestUtil
{
    /**
     * Advances of the fixture glyphs in 1000 units per em.
     */
    protected const array FIXTURE_ADVANCES = [500, 250, 537, 562, 488, 0, 977, 635, 635];

    /**
     * Returns an sfnt program with head, hhea, maxp and hmtx tables, in this order.
     *
     * @param int             $upem        Units per em.
     * @param int             $numGlyphs   Glyph count.
     * @param int             $numHMetrics Number of long metrics declared in hhea.
     * @param array<int, int> $advances    Advance of each long metric written in hmtx.
     * @param int             $hmtxLength  Declared hmtx length, or -1 for the written length.
     */
    protected static function program(
        int $upem,
        int $numGlyphs,
        int $numHMetrics,
        array $advances,
        int $hmtxLength = -1,
    ): string {
        $hmtx = '';
        foreach ($advances as $advance) {
            $hmtx .= \pack('nn', $advance, 0);
        }

        $head = \str_repeat("\x00", 18) . \pack('n', $upem) . \str_repeat("\x00", 34);
        $hhea = \str_repeat("\x00", 34) . \pack('n', $numHMetrics);
        $maxp = "\x00\x00\x50\x00" . \pack('n', $numGlyphs);
        $start = 12 + (4 * 16);
        $tables = [
            ['head', $head, 54],
            ['hhea', $hhea, 36],
            ['maxp', $maxp, 6],
            ['hmtx', $hmtx, $hmtxLength < 0 ? \strlen($hmtx) : $hmtxLength],
        ];
        $dir = "\x00\x01\x00\x00" . \pack('nnnn', 4, 0, 0, 0);
        $body = '';
        foreach ($tables as [$tag, $data, $length]) {
            $dir .= $tag . \pack('NNN', 0, $start + \strlen($body), $length);
            $body .= $data;
        }

        return $dir . $body;
    }

    /**
     * Returns the metrics of a program, failing when they cannot be read.
     */
    protected function metrics(string $program, bool $compressed = false): GlyphMetrics
    {
        $metrics = GlyphMetrics::read($program, $compressed);
        $this->assertNotNull($metrics);

        return $metrics;
    }

    /**
     * @throws FontException
     */
    public function testReadsTheFixtureProgram(): void
    {
        $ttf = (string) \file_get_contents(__DIR__ . '/fixtures/glyphrun/glyphrun.ttf');
        foreach ([$this->metrics($ttf), $this->metrics((string) \gzcompress($ttf), true)] as $metrics) {
            $this->assertSame(2048, $metrics->getUnitsPerEm());
            $this->assertSame(9, $metrics->getNumGlyphs());
            $advances = [];
            for ($gid = 0; $gid < 9; ++$gid) {
                $advances[] = $metrics->getAdvance($gid);
            }

            $this->assertSame(self::FIXTURE_ADVANCES, $advances);
        }
    }

    /**
     * The widths of the glyphs the cmap reaches are the widths of the definition file.
     *
     * @throws \Throwable
     */
    public function testAdvancesMatchTheDefinitionWidths(): void
    {
        $this->setupTest();
        $fixture = __DIR__ . '/fixtures/glyphrun/glyphrun.ttf';
        new Import($fixture);
        $def = $this->decodeDefinition($this->getFontPath() . 'glyphrun.json');
        $cw = $this->intMap($this->arrayMember($def, 'cw'));
        $metrics = $this->metrics((string) \file_get_contents($fixture));

        // space, a, b, c, acutecomb
        foreach ([0x20 => 1, 0x61 => 2, 0x62 => 3, 0x63 => 4, 0x301 => 5] as $ord => $gid) {
            $this->assertSame($cw[$ord] ?? -1, $metrics->getAdvance($gid));
        }

        $font = (string) \realpath(__DIR__ . '/../util/vendor/tecnickcom/tc-font-mirror/dejavu/ttf/DejaVuSans.ttf');
        if ($font === '') {
            return;
        }

        new Import($font);
        $def = $this->decodeDefinition($this->getFontPath() . 'dejavusans.json');
        $cw = $this->intMap($this->arrayMember($def, 'cw'));
        $ctg = (string) \gzuncompress((string) \file_get_contents($this->getFontPath() . 'dejavusans.ctg.z'));
        $metrics = $this->metrics((string) \file_get_contents($font));
        $checked = 0;
        foreach ($cw as $ord => $width) {
            if ($ord > 0xFFFF) {
                continue;
            }

            $gid = (\ord($ctg[$ord * 2]) << 8) | \ord($ctg[($ord * 2) + 1]);
            $this->assertSame($width, $metrics->getAdvance($gid), \sprintf('U+%04X', $ord));
            ++$checked;
        }

        $this->assertGreaterThan(1000, $checked);
    }

    /**
     * @throws FontException
     */
    public function testScalesAndRoundsAsTheImporter(): void
    {
        // 1000 * 1 / 3 = 333.3, 1000 * 2 / 3 = 666.7, 1000 * 3 / 2048 = 1.46
        $metrics = $this->metrics(self::program(3000, 3, 3, [1000, 2000, 1500]));
        $this->assertSame([333, 667, 500], [$metrics->getAdvance(0), $metrics->getAdvance(1), $metrics->getAdvance(2)]);
        $metrics = $this->metrics(self::program(2048, 1, 1, [3]));
        $this->assertSame(1, $metrics->getAdvance(0));
    }

    /**
     * Glyphs past the last long metric take its advance; the declared number of long
     * metrics is bounded by the length of the hmtx table.
     *
     * @throws FontException
     */
    public function testGlyphsPastTheLastLongMetricTakeItsAdvance(): void
    {
        $metrics = $this->metrics(self::program(1000, 5, 2, [400, 700]));
        $this->assertSame([400, 700, 700, 700, 700], \array_map($metrics->getAdvance(...), [0, 1, 2, 3, 4]));

        // hhea declares 3 long metrics, hmtx holds 2
        $metrics = $this->metrics(self::program(1000, 4, 3, [400, 700, 900], 8));
        $this->assertSame([400, 700, 700, 700], \array_map($metrics->getAdvance(...), [0, 1, 2, 3]));
    }

    /**
     * The last of two hmtx records is read, as the TrueType importer does.
     *
     * @throws FontException
     */
    public function testReadsTheLastOfDuplicateRecords(): void
    {
        $program = self::program(1000, 1, 1, [400]);
        // a fifth record, hmtx again, pointing to one metric appended to the program
        $numTables = \pack('n', 5);
        $dir = \substr($program, 0, 4) . $numTables . \substr($program, 6, 6);
        $records = '';
        for ($idx = 0; $idx < 4; ++$idx) {
            $rec = \substr($program, 12 + ($idx * 16), 16);
            /** @var array{1: int} $pos */
            $pos = \unpack('N', $rec, 8);
            $records .= \substr($rec, 0, 8) . \pack('N', $pos[1] + 16) . \substr($rec, 12, 4);
        }

        $body = \substr($program, 12 + (4 * 16));
        $records .= 'hmtx' . \pack('NNN', 0, 12 + (5 * 16) + \strlen($body), 4);
        $metrics = $this->metrics($dir . $records . $body . \pack('nn', 900, 0));

        $this->assertSame(900, $metrics->getAdvance(0));
    }

    public function testGlyphIndexOutsideTheFontIsRejected(): void
    {
        $metrics = $this->metrics(self::program(1000, 2, 2, [400, 700]));
        foreach ([-1, 2, 0x1_0000] as $gid) {
            $this->assertThrowsMessage(
                FontException::class,
                'outside the 0..1 range',
                /** @throws \Throwable */
                static fn() => $metrics->getAdvance($gid),
            );
        }
    }

    public function testInvalidProgramsHaveNoMetrics(): void
    {
        $valid = self::program(1000, 2, 2, [400, 700]);
        $this->assertNotNull(GlyphMetrics::read($valid, false));

        $this->assertNull(GlyphMetrics::read('', false));
        $this->assertNull(GlyphMetrics::read('', true));
        $this->assertNull(GlyphMetrics::read((string) \gzcompress('not a font'), true));
        // truncated before the end of hmtx
        $this->assertNull(GlyphMetrics::read(\substr($valid, 0, -1), false));
        // unitsPerEm out of range, no glyph, no long metric, hmtx shorter than one metric
        $this->assertNull(GlyphMetrics::read(self::program(15, 2, 2, [400, 700]), false));
        $this->assertNull(GlyphMetrics::read(self::program(16_385, 2, 2, [400, 700]), false));
        $this->assertNull(GlyphMetrics::read(self::program(1000, 0, 2, [400, 700]), false));
        $this->assertNull(GlyphMetrics::read(self::program(1000, 2, 0, [400, 700]), false));
        $this->assertNull(GlyphMetrics::read(self::program(1000, 2, 2, [400, 700], 3), false));
        // a missing or short table
        $this->assertNull(GlyphMetrics::read(\str_replace('hmtx', 'hmtX', $valid), false));
        $this->assertNull(GlyphMetrics::read(\str_replace('head', 'heaD', $valid), false));
        $this->assertNull(GlyphMetrics::read(\str_replace('hhea', 'hheA', $valid), false));
        $this->assertNull(GlyphMetrics::read(\str_replace('maxp', 'maxP', $valid), false));
        $short = \substr_replace($valid, \pack('N', 19), 12 + 12, 4);
        $this->assertNull(GlyphMetrics::read($short, false));
        $short = \substr_replace($valid, \pack('N', 35), 12 + 16 + 12, 4);
        $this->assertNull(GlyphMetrics::read($short, false));
        $short = \substr_replace($valid, \pack('N', 5), 12 + 32 + 12, 4);
        $this->assertNull(GlyphMetrics::read($short, false));
        // a program size smaller than the tables
        $this->assertNull(GlyphMetrics::read($valid, false, 100));
    }

    /**
     * @throws \Com\Tecnick\File\Exception
     * @throws FontException
     */
    public function testReadsAProgramFile(): void
    {
        $this->setupTest();
        $dir = $this->getFontPath();
        $tail = '';
        for ($idx = 0; \strlen($tail) < 400_000; ++$idx) {
            $tail .= \md5((string) $idx, true);
        }

        $program = self::program(1000, 2, 2, [400, 700]) . $tail;
        \file_put_contents($dir . 'raw.ttf', $program);
        \file_put_contents($dir . 'packed.z', (string) \gzcompress($program));

        // the tables are in the first chunk, so the rest of the file is not read
        $helper = new CountingFileHelper(allowedPaths: [\rtrim($dir, '/')]);
        $metrics = GlyphMetrics::readFile($helper, $dir . 'raw.ttf', false);
        $this->assertSame(700, $metrics?->getAdvance(1));
        $this->assertSame(1, $helper->reads);

        $helper = new CountingFileHelper(allowedPaths: [\rtrim($dir, '/')]);
        $metrics = GlyphMetrics::readFile($helper, $dir . 'packed.z', true, \strlen($program));
        $this->assertSame(400, $metrics?->getAdvance(0));
        $this->assertSame(1, $helper->reads);

        $this->assertNull(GlyphMetrics::readFile($helper, $dir . 'missing.ttf', false));
    }
}
