<?php

/**
 * GlyphByIndexTest.php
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

use Com\Tecnick\File\Exception as FileException;
use Com\Tecnick\Pdf\Font\Exception as FontException;
use Com\Tecnick\Pdf\Font\Import;
use Com\Tecnick\Pdf\Font\Stack;

/**
 * Tests for the glyphs recorded by glyph index with Stack::addCurrentGlyph().
 *
 * The fixture test/fixtures/glyphrun/glyphrun.ttf has 2048 units per em and 9 glyphs:
 * .notdef (0), space (1, U+0020), a (2, U+0061), b (3, U+0062), c (4, U+0063),
 * acutecomb (5, U+0301, zero advance), a_b (6) and c.alt (7), reached only through GSUB,
 * and c.swash (8), past the 8 long metrics. In 1000 units per em the advances are
 * 500, 250, 537, 562, 488, 0, 977, 635 and 635.
 *
 * @category  Library
 * @package   PdfFont
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-font
 */
class GlyphByIndexTest extends TestUtil
{
    /**
     * Returns a font stack with the fixture font loaded as the current font.
     *
     * @param bool $subset Embed only the glyphs used.
     *
     * @throws FileException
     * @throws FontException
     * @throws \RangeException
     */
    protected function getStack(bool $subset = true): Stack
    {
        $this->setupTest();
        new Import(__DIR__ . '/fixtures/glyphrun/glyphrun.ttf');
        $objnum = 1;
        $stack = new Stack(1.0, $subset, true, false);
        $stack->insert($objnum, 'glyphrun', '', 10);
        return $stack;
    }

    /**
     * @throws \Throwable
     */
    public function testProgramMetrics(): void
    {
        $stack = $this->getStack();

        $this->assertSame(9, $stack->getCurrentGlyphCount());
        $this->assertSame(2048, $stack->getCurrentUnitsPerEm());
        $this->assertSame(977, $stack->getCurrentGlyphWidth(6));
        $this->assertSame(635, $stack->getCurrentGlyphWidth(8));
        foreach ([-1, 9] as $gid) {
            $this->assertThrowsMessage(
                FontException::class,
                'outside the 0..8 range',
                /** @throws \Throwable */
                static fn() => $stack->getCurrentGlyphWidth($gid),
            );
        }
    }

    /**
     * Each glyph gets the width of its program advance, whatever text it extracts as.
     *
     * @throws \Throwable
     */
    public function testWidthsComeFromTheProgram(): void
    {
        $stack = $this->getStack();

        // a_b for "ab", c.alt for "c" (whose own glyph is narrower), c.swash past the long metrics
        $this->assertSame(6, $stack->addCurrentGlyph(6, [0x61, 0x62]));
        $this->assertSame(7, $stack->addCurrentGlyph(7, [0x63]));
        $this->assertSame(8, $stack->addCurrentGlyph(8, [0x63]));
        $this->assertSame([6 => 977, 7 => 635, 8 => 635], $stack->getFont('glyphrun')['gw']);

        $block = $this->getFontsBlock($stack);
        $this->assertStringContainsString('/W [ 6 [ 977 635 635 ] ]', $block);
    }

    /**
     * A glyph with no text extracts as nothing; the same glyph with a text gets another code.
     *
     * @throws \Throwable
     */
    public function testGlyphWithNoText(): void
    {
        $stack = $this->getStack();

        $this->assertSame(5, $stack->addCurrentGlyph(5, []));
        $this->assertSame(9, $stack->addCurrentGlyph(5, [0x301]));
        $this->assertSame(5, $stack->addCurrentGlyph(5, []));
        $this->assertSame([], $stack->getCurrentCodeText(5));
        $this->assertSame([0x301], $stack->getCurrentCodeText(9));

        $block = $this->getFontsBlock($stack);
        $cmap = $this->getStreamData($block, $this->getRef($block, 'ToUnicode'));
        $this->assertStringContainsString("2 beginbfchar\n<0005> <>\n<0009> <0301>\nendbfchar", $cmap);
        $this->assertDoesNotMatchRegularExpression('/^<[0-9a-f]{4}> <0000>$/m', $cmap);
        $this->assertStringContainsString('/W [ 5 5 0 9 9 0 ]', $block);
    }

    /**
     * The subset keeps the outlines of the glyphs recorded by index, and only those.
     *
     * @throws \Throwable
     */
    public function testSubsetKeepsTheRecordedGlyphs(): void
    {
        $stack = $this->getStack();
        $stack->addCurrentGlyph(6, [0x61, 0x62]);
        $block = $this->getFontsBlock($stack);

        $loca = $this->getLoca($this->getStreamData($block, $this->getRef($block, 'FontFile2')));
        $this->assertCount(10, $loca);
        // a_b is kept, c.alt and c.swash are not
        $this->assertGreaterThan(0, ($loca[7] ?? 0) - ($loca[6] ?? 0));
        $this->assertSame(0, ($loca[8] ?? 0) - ($loca[7] ?? 0));
        $this->assertSame(0, ($loca[9] ?? 0) - ($loca[8] ?? 0));
    }

    /**
     * Glyph 0 (.notdef) is shown with code 0 and is not recorded, as ordArrToGidStr() does.
     *
     * @throws \Throwable
     */
    public function testNotdefIsNotRecorded(): void
    {
        $stack = $this->getStack();

        $this->assertSame(0, $stack->addCurrentGlyph(0, [0x4E00]));
        $this->assertArrayNotHasKey(0, $stack->getFont('glyphrun')['usedgid']);
        $this->assertArrayNotHasKey(0, $stack->getFont('glyphrun')['gw']);
        $this->assertThrowsMessage(
            FontException::class,
            'has not been recorded',
            /** @throws \Throwable */
            static fn() => $stack->getCurrentCodeText(0),
        );
    }

    /**
     * Buffer::addUsedGlyph() does not read the glyph width, so it does not take an empty text.
     *
     * @throws \Throwable
     */
    public function testAddUsedGlyphRejectsAnEmptyText(): void
    {
        $stack = $this->getStack();
        $this->assertThrowsMessage(
            FontException::class,
            'is empty',
            /** @throws \Throwable */
            static fn() => $stack->addUsedGlyph('glyphrun', 5, []),
        );
    }

    /**
     * A definition without a glyph count takes it from the program read for the metrics,
     * so the program is opened once.
     *
     * @throws \Throwable
     */
    public function testDefinitionWithoutGlyphCountReadsTheProgramOnce(): void
    {
        $this->setupTest();
        new Import(__DIR__ . '/fixtures/glyphrun/glyphrun.ttf');
        $file = $this->getFontPath() . 'glyphrun.json';
        $json = (string) \file_get_contents($file);
        $this->assertSame(1, \preg_match('/,"numGlyphs":9(?=[,}])/', $json));
        \file_put_contents($file, (string) \preg_replace('/,"numGlyphs":9(?=[,}])/', '', $json));

        $helper = new CountingFileHelper(allowedPaths: [$this->getFontPath()]);
        $objnum = 1;
        $stack = new Stack(1.0, true, true, false, $helper);
        $stack->insert($objnum, 'glyphrun', '', 10);
        $opens = $helper->opens;

        $this->assertSame(6, $stack->addCurrentGlyph(6, [0x61, 0x62]));
        // the alias codes start at the glyph count of the program
        $this->assertSame(9, $stack->addCurrentGlyph(6, [0x66, 0x66]));
        $this->assertSame($opens + 1, $helper->opens);
    }

    /**
     * @throws \Throwable
     */
    public function testCodeTextOfAnUnrecordedCode(): void
    {
        $stack = $this->getStack();
        $this->assertThrowsMessage(
            FontException::class,
            'has not been recorded',
            /** @throws \Throwable */
            static fn() => $stack->getCurrentCodeText(6),
        );
    }

    /**
     * When the alias codes are exhausted the code extracts the text it was first recorded with.
     *
     * @throws \Throwable
     */
    public function testExhaustedAliasCodesAreReported(): void
    {
        $stack = $this->getStack();
        $prop = new \ReflectionProperty(\Com\Tecnick\Pdf\Font\Buffer::class, 'font');
        /** @var array<string, array<string, mixed>> $fonts */
        $fonts = $prop->getValue($stack);
        $fonts['glyphrun']['numGlyphs'] = 65_535;
        $prop->setValue($stack, $fonts);

        $this->assertSame(7, $stack->addCurrentGlyph(7, [0x63]));
        $this->assertSame(65_535, $stack->addCurrentGlyph(7, [0x43]));
        $this->assertSame(7, $stack->addCurrentGlyph(7, [0x2C6F]));
        $this->assertSame([0x63], $stack->getCurrentCodeText(7));
        $this->assertSame([0x43], $stack->getCurrentCodeText(65_535));
    }

    /**
     * @throws \Throwable
     */
    public function testGlyphIndexOutsideTheFontIsRejected(): void
    {
        $stack = $this->getStack();
        foreach ([-1, 9, 0x1_0000] as $gid) {
            $this->assertThrowsMessage(
                FontException::class,
                'outside the 0..8 range',
                /** @throws \Throwable */
                static fn() => $stack->addCurrentGlyph($gid, [0x61]),
            );
        }
    }

    /**
     * @throws \Throwable
     */
    public function testFontsNotEncodedByGlyphIndexAreRejected(): void
    {
        $this->setupTest();
        $objnum = 1;
        $stack = new Stack(1.0, false, true, false);
        $stack->insert($objnum, 'helvetica', '', 10);
        $this->assertThrowsMessage(
            FontException::class,
            'does not encode its text as glyph indices',
            /** @throws \Throwable */
            static fn() => $stack->addCurrentGlyph(1, [0x61]),
        );
        $this->assertThrowsMessage(FontException::class, 'has no font program', $stack->getCurrentGlyphCount(...));
    }

    /**
     * A font whose program cannot be read has no glyph metrics, and the program is read once.
     *
     * @throws \Throwable
     */
    public function testUnreadableProgram(): void
    {
        $this->setupTest();
        new Import(__DIR__ . '/fixtures/glyphrun/glyphrun.ttf');
        \file_put_contents($this->getFontPath() . 'glyphrun.z', (string) \gzcompress('not a font'));
        $helper = new CountingFileHelper(allowedPaths: [$this->getFontPath()]);
        $objnum = 1;
        $stack = new Stack(1.0, true, true, false, $helper);
        $stack->insert($objnum, 'glyphrun', '', 10);
        $opens = $helper->opens;

        for ($idx = 0; $idx < 2; ++$idx) {
            $this->assertThrowsMessage(
                FontException::class,
                'Unable to read the glyph metrics',
                $stack->getCurrentUnitsPerEm(...),
            );
        }

        $this->assertSame($opens + 1, $helper->opens);
    }
}
