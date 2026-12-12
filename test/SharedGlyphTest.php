<?php

/**
 * SharedGlyphTest.php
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
use Com\Tecnick\File\File as ObjFile;
use Com\Tecnick\Pdf\Font\Exception as FontException;
use Com\Tecnick\Pdf\Font\Import;
use Com\Tecnick\Pdf\Font\Stack;

/**
 * Tests for the glyphs shown for more than one text in a font without variation sequences.
 *
 * The fixture font test/fixtures/shared/sharedtest.ttf has the glyphs .notdef (0),
 * space (1), bar (2), dot (3), H (4) and i (5). U+0020 and U+00A0 map to space, U+007C
 * and U+2223 to bar, U+00B7 and U+2219 to dot.
 *
 * @category  Library
 * @package   PdfFont
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-font
 */
class SharedGlyphTest extends TestUtil
{
    protected function getFixturePath(): string
    {
        return __DIR__ . '/fixtures/shared/sharedtest.ttf';
    }

    /**
     * Returns a font stack with the fixture font loaded as the current font.
     *
     * @param bool         $linked     Link the font program instead of copying it.
     * @param bool         $legacy     Remove the glyph count from the definition file.
     * @param ObjFile|null $fileHelper File helper of the stack.
     *
     * @throws FileException
     * @throws FontException
     * @throws \RangeException
     */
    protected function getStack(bool $linked = false, bool $legacy = false, ?ObjFile $fileHelper = null): Stack
    {
        $this->setupTest();
        new Import($this->getFixturePath(), '', '', '', 32, 3, 1, $linked);
        if ($legacy) {
            $this->removeGlyphCount();
        }

        $objnum = 1;
        $stack = new Stack(1.0, true, true, false, $fileHelper);
        $stack->insert($objnum, 'sharedtest', '', 10);
        return $stack;
    }

    /**
     * Rewrite the fixture definition file without its glyph count.
     */
    protected function removeGlyphCount(): void
    {
        $file = $this->getFontPath() . 'sharedtest.json';
        $json = (string) \file_get_contents($file);
        $this->assertSame(1, \preg_match('/,"numGlyphs":6(?=[,}])/', $json));
        \file_put_contents($file, (string) \preg_replace('/,"numGlyphs":6(?=[,}])/', '', $json));
    }

    /**
     * Sets a member of the buffered fixture font.
     */
    protected function setFontMember(Stack $stack, string $name, mixed $value): void
    {
        $prop = new \ReflectionProperty(\Com\Tecnick\Pdf\Font\Buffer::class, 'font');
        /** @var array<string, array<string, mixed>> $fonts */
        $fonts = $prop->getValue($stack);
        $fonts['sharedtest'][$name] = $value;
        $prop->setValue($stack, $fonts);
    }

    /**
     * @throws FileException
     * @throws FontException
     * @throws \RangeException
     */
    public function testImportWritesTheGlyphCount(): void
    {
        $this->setupTest();
        new Import($this->getFixturePath());
        $def = $this->decodeDefinition($this->getFontPath() . 'sharedtest.json');

        $this->assertSame(6, $this->intMember($def, 'numGlyphs'));
        $this->assertArrayNotHasKey('uvs', $def);
    }

    /**
     * @throws FileException
     * @throws FontException
     * @throws \RangeException
     */
    public function testEachTextOfASharedGlyphGetsItsOwnCode(): void
    {
        $stack = $this->getStack();

        // U+2223, U+007C (same glyph), U+2223 again, H, i
        $this->assertSame('00020006000200040005', \bin2hex($stack->ordArrToGidStr([0x2223, 0x7C, 0x2223, 0x48, 0x69])));

        $font = $stack->getFont('sharedtest');
        $this->assertSame([6 => 2], $font['usedalias']);
        $this->assertSame([2 => 0x2223, 6 => 0x7C, 4 => 0x48, 5 => 0x69], $font['usedgid']);
        $this->assertSame([], $font['usedseq']);
    }

    /**
     * The first text keeps the glyph index, whichever codepoint it is.
     *
     * @throws FileException
     * @throws FontException
     * @throws \RangeException
     */
    public function testTheFirstTextKeepsTheGlyphIndex(): void
    {
        $stack = $this->getStack();

        $this->assertSame('000200060006', \bin2hex($stack->ordArrToGidStr([0x7C, 0x2223, 0x2223])));
        $this->assertSame([2 => 0x7C, 6 => 0x2223], $stack->getFont('sharedtest')['usedgid']);
    }

    /**
     * Every alias code keeps its own text, also across many texts of one glyph.
     *
     * @throws FileException
     * @throws FontException
     * @throws \RangeException
     */
    public function testAliasCodesAreReusedForTheirText(): void
    {
        $stack = $this->getStack();

        $codes = [];
        foreach ([0x7C, 0x2223, 0x7C, 0x2223, 0x3A, 0x3A, 0x2223] as $ord) {
            $codes[] = $stack->addUsedGlyph('sharedtest', 2, [$ord]);
        }

        $this->assertSame([2, 6, 2, 6, 7, 7, 6], $codes);
        $this->assertSame(8, $stack->addUsedGlyph('sharedtest', 2, [0x7C, 0x338]));
        $this->assertSame(8, $stack->addUsedGlyph('sharedtest', 2, [0x7C, 0x338]));
        $this->assertSame(3, $stack->addUsedGlyph('sharedtest', 3, [0xB7]));
        $this->assertSame(9, $stack->addUsedGlyph('sharedtest', 3, [0x2219]));
        $this->assertSame([6 => 2, 7 => 2, 8 => 2, 9 => 3], $stack->getFont('sharedtest')['usedalias']);
    }

    /**
     * An alias index that does not match the alias codes is rebuilt from them.
     *
     * @throws FileException
     * @throws FontException
     * @throws \RangeException
     */
    public function testAliasIndexIsRebuiltFromTheAliasCodes(): void
    {
        $stack = $this->getStack();
        $this->assertSame(2, $stack->addUsedGlyph('sharedtest', 2, [0x7C]));
        $this->assertSame(6, $stack->addUsedGlyph('sharedtest', 2, [0x2223]));

        (new \ReflectionProperty(\Com\Tecnick\Pdf\Font\Buffer::class, 'aliasIndex'))->setValue($stack, []);
        $this->assertSame(6, $stack->addUsedGlyph('sharedtest', 2, [0x2223]));
        $this->assertSame(7, $stack->addUsedGlyph('sharedtest', 2, [0x3A]));
    }

    /**
     * An indexed alias code whose glyph or text was replaced is not returned.
     *
     * @throws FileException
     * @throws FontException
     * @throws \RangeException
     */
    public function testStaleAliasIndexIsNotUsed(): void
    {
        $stack = $this->getStack();
        $this->assertSame(2, $stack->addUsedGlyph('sharedtest', 2, [0x7C]));
        $this->assertSame(6, $stack->addUsedGlyph('sharedtest', 2, [0x2223]));

        // an alias map of the same size that gives code 6 to another glyph and text
        $this->setFontMember($stack, 'usedalias', [6 => 3]);
        $this->setFontMember($stack, 'usedgid', [2 => 0x7C, 3 => 0xB7, 6 => 0x2219]);

        $this->assertSame(7, $stack->addUsedGlyph('sharedtest', 2, [0x2223]));
        $this->assertSame(6, $stack->addUsedGlyph('sharedtest', 3, [0x2219]));
        $this->assertSame([6 => 3, 7 => 2], $stack->getFont('sharedtest')['usedalias']);
    }

    /**
     * A new alias code skips the codes already recorded, such as a glyph index at or above
     * the glyph count.
     *
     * @throws FileException
     * @throws FontException
     * @throws \RangeException
     */
    public function testAliasCodesSkipTheRecordedCodes(): void
    {
        $stack = $this->getStack();
        $this->assertSame(6, $stack->addUsedGlyph('sharedtest', 6, [0x41]));
        $this->assertSame(2, $stack->addUsedGlyph('sharedtest', 2, [0x7C]));
        $this->assertSame(7, $stack->addUsedGlyph('sharedtest', 2, [0x2223]));

        $font = $stack->getFont('sharedtest');
        $this->assertSame([7 => 2], $font['usedalias']);
        $this->assertSame([6 => 0x41, 2 => 0x7C, 7 => 0x2223], $font['usedgid']);
    }

    /**
     * A glyph index already given as an alias code of another glyph gets an alias code of
     * its own.
     *
     * @throws FileException
     * @throws FontException
     * @throws \RangeException
     */
    public function testGlyphIndexTakenByAnAliasGetsAnAlias(): void
    {
        $stack = $this->getStack();
        $this->assertSame(2, $stack->addUsedGlyph('sharedtest', 2, [0x7C]));
        $this->assertSame(6, $stack->addUsedGlyph('sharedtest', 2, [0x2223]));

        $this->assertSame(7, $stack->addUsedGlyph('sharedtest', 6, [0x41]));
        $this->assertSame(7, $stack->addUsedGlyph('sharedtest', 6, [0x41]));
        // the text of alias code 6, drawn with glyph 6
        $this->assertSame(8, $stack->addUsedGlyph('sharedtest', 6, [0x2223]));
        $this->assertSame([6 => 2, 7 => 6, 8 => 6], $stack->getFont('sharedtest')['usedalias']);
    }

    /**
     * @throws FileException
     * @throws FontException
     * @throws \RangeException
     * @throws \Com\Tecnick\Pdf\Encrypt\Exception
     */
    public function testOutputMapsEachCodeToItsText(): void
    {
        $stack = $this->getStack();
        $this->assertSame(
            '000200060003000700010008',
            \bin2hex($stack->ordArrToGidStr([0x7C, 0x2223, 0xB7, 0x2219, 0x20, 0xA0])),
        );
        $block = $this->getFontsBlock($stack);

        $cmap = $this->getStreamData($block, $this->getRef($block, 'ToUnicode'));
        $this->assertStringContainsString(
            "6 beginbfchar\n<0001> <0020>\n<0002> <007c>\n<0003> <00b7>\n"
            . "<0006> <2223>\n<0007> <2219>\n<0008> <00a0>\nendbfchar",
            $cmap,
        );

        // alias codes take the width of their glyph
        $this->assertStringContainsString('/W [ 1 [ 250 300 320 ] 6 [ 300 320 250 ] ]', $block);

        $ctg = $this->undoPngUp($this->getStreamData($block, $this->getRef($block, 'CIDToGIDMap')));
        $this->assertSame('000000010002000300040005000200030001', \bin2hex($ctg));
        $this->assertStringNotContainsString('/CIDToGIDMap /Identity', $block);

        // CIDs 0, 1, 2, 3, 6, 7 and 8
        $this->assertSame('f380', \bin2hex($this->getStreamData($block, $this->getRef($block, 'CIDSet'))));

        // the subset keeps the glyph indices and the outlines of the shared glyphs
        $this->assertStringContainsString('/BaseFont /AAAAAB+SharedTest-Regular', $block);
        $loca = $this->getLoca($this->getStreamData($block, $this->getRef($block, 'FontFile2')));
        $this->assertCount(7, $loca);
        $this->assertGreaterThan(0, ($loca[3] ?? 0) - ($loca[2] ?? 0));
        $this->assertGreaterThan(0, ($loca[4] ?? 0) - ($loca[3] ?? 0));
    }

    /**
     * A definition file without a glyph count takes it from the compressed font program.
     *
     * @throws FileException
     * @throws FontException
     * @throws \RangeException
     */
    public function testLegacyDefinitionReadsTheGlyphCountFromTheProgram(): void
    {
        $stack = $this->getStack(false, true);
        $this->assertSame(0, $stack->getFont('sharedtest')['numGlyphs']);

        $this->assertSame('00020006', \bin2hex($stack->ordArrToGidStr([0x7C, 0x2223])));
        $this->assertSame(6, $stack->getFont('sharedtest')['numGlyphs']);
    }

    /**
     * A linked font program is read as it is.
     *
     * @throws FileException
     * @throws FontException
     * @throws \RangeException
     */
    public function testLegacyDefinitionReadsTheGlyphCountFromALinkedProgram(): void
    {
        $helper = new ObjFile(allowedPaths: [$this->getFontPathRoot(), \dirname($this->getFixturePath())]);
        $stack = $this->getStack(true, true, $helper);
        $this->assertStringEndsWith('.ttf', $stack->getFont('sharedtest')['file']);

        $this->assertSame('00020006', \bin2hex($stack->ordArrToGidStr([0x7C, 0x2223])));
        $this->assertSame(6, $stack->getFont('sharedtest')['numGlyphs']);
    }

    /**
     * The font program is read once per font key, also when it gives no glyph count.
     *
     * @throws FileException
     * @throws FontException
     * @throws \RangeException
     */
    public function testTheProgramIsReadOnce(): void
    {
        $stack = $this->getStack(false, true);
        $program = $this->getFontPath() . 'sharedtest.z';
        $saved = (string) \file_get_contents($program);
        \unlink($program);

        $this->assertSame('00020002', \bin2hex($stack->ordArrToGidStr([0x7C, 0x2223])));
        $this->assertSame(0, $stack->getFont('sharedtest')['numGlyphs']);

        \file_put_contents($program, $saved);
        $this->assertSame('00030003', \bin2hex($stack->ordArrToGidStr([0xB7, 0x2219])));
        $this->assertSame(0, $stack->getFont('sharedtest')['numGlyphs']);
        $this->assertSame([], $stack->getFont('sharedtest')['usedalias']);
    }

    /**
     * Two fonts backed by the same program file read it once, and only its first chunk.
     *
     * @throws FileException
     * @throws FontException
     * @throws \RangeException
     */
    public function testAProgramSharedByTwoFontsIsReadOnce(): void
    {
        $this->setupTest();
        new Import($this->getFixturePath());
        $this->removeGlyphCount();
        $dir = $this->getFontPath();
        \copy($dir . 'sharedtest.json', $dir . 'sharedcopy.json');

        $helper = new CountingFileHelper(allowedPaths: [$this->getFontPathRoot()]);
        $objnum = 1;
        $stack = new Stack(1.0, true, true, false, $helper);
        $stack->insert($objnum, 'sharedtest', '', 10);
        $stack->insert($objnum, 'sharedcopy', '', 10);

        $this->assertSame(2, $stack->addUsedGlyph('sharedtest', 2, [0x7C]));
        $this->assertSame(6, $stack->addUsedGlyph('sharedtest', 2, [0x2223]));
        $this->assertSame(2, $stack->addUsedGlyph('sharedcopy', 2, [0x7C]));
        $this->assertSame(6, $stack->addUsedGlyph('sharedcopy', 2, [0x2223]));

        $this->assertSame(1, $helper->opens);
        $this->assertSame(1, $helper->reads);
    }

    /**
     * A glyph count outside the 1..65535 range is read from the font program.
     *
     * @throws FileException
     * @throws FontException
     * @throws \RangeException
     */
    public function testOutOfRangeGlyphCountIsReadFromTheProgram(): void
    {
        foreach ([-5, 70_000] as $num) {
            $stack = $this->getStack();
            $this->setFontMember($stack, 'numGlyphs', $num);
            $this->assertSame(2, $stack->addUsedGlyph('sharedtest', 2, [0x7C]));
            $this->assertSame(6, $stack->addUsedGlyph('sharedtest', 2, [0x2223]));
            $this->assertSame(6, $stack->getFont('sharedtest')['numGlyphs']);
        }
    }

    /**
     * Returns the font directory without a trailing separator.
     */
    protected function getFontPathRoot(): string
    {
        return \rtrim($this->getFontPath(), '/');
    }
}
