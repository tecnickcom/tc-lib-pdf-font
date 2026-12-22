<?php

/**
 * StackRepeatedWorkTest.php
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
use Com\Tecnick\Pdf\Font\Import;
use Com\Tecnick\Pdf\Font\Stack;
use Com\Tecnick\Unicode\Data\BidiClass;
use Com\Tecnick\Unicode\Data\Type as UnicodeType;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Results of the Stack methods that keep data between calls, compared with the data they
 * are computed from.
 *
 * @category  Library
 * @package   PdfFont
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-font
 */
class StackRepeatedWorkTest extends TestUtil
{
    private const array SEPARATORS = [
        BidiClass::B->value,
        BidiClass::S->value,
        BidiClass::WS->value,
        BidiClass::BN->value,
    ];

    /**
     * getOrdArrDims() reads the separator class from the explicit entries of the data.
     */
    public function testEverySeparatorIsListed(): void
    {
        $mismatch = [];
        for ($ord = 0; $ord <= 0x10_FFFF; ++$ord) {
            $class = UnicodeType::getType($ord);
            $listed = UnicodeType::UNI[$ord] ?? '';
            $expected = \in_array($class, self::SEPARATORS, true);
            if ($expected === \in_array($listed, self::SEPARATORS, true) && (!$expected || $listed === $class)) {
                continue;
            }

            $mismatch[] = \sprintf('U+%04X', $ord);
        }

        $this->assertSame([], $mismatch);
    }

    /**
     * @throws FontException
     * @throws \Com\Tecnick\File\Exception
     * @throws \RangeException
     */
    public function testSeparatorTypes(): void
    {
        $this->setupTest();
        $objnum = 1;
        $stack = new Stack(1.0);
        $stack->insert($objnum, $this->importIsolatedSans(), '', 10);

        // tab (S), line feed (B), space (WS), soft hyphen (BN), no-break space (CS), ZWSP (BN)
        $dims = $stack->getOrdArrDims([0x61, 0x09, 0x62, 0x0A, 0x63, 0x20, 0x64, 0xAD, 0x65, 0xA0, 0x66, 0x200B, 0x67]);
        $this->assertSame(
            [[1, 'S'], [3, 'B'], [5, 'WS'], [7, 'BN'], [11, 'BN'], [13, 'BN']],
            \array_map(static fn(array $split): array => [$split['pos'], $split['septype']], $dims['split']),
        );
        $this->assertSame(1, $dims['spaces']);
    }

    /**
     * @return array<string, array{string, list<list<int>>}>
     */
    public static function encodingDataProvider(): array
    {
        return [
            'sequences' => [
                'ivs/ivstest.ttf',
                [
                    [0x41],
                    [0x41, 0xFE01],
                    [0x41],
                    [0x42, 0xFE01],
                    [0x41, 0xFE00],
                    [0x41, 0x41, 0x41],
                    [0xFE01, 0x42, 0xFE0F, 0xE_0100, 0x41],
                    [0x908A, 0xE_0101, 0x908A],
                    [0x42],
                    [0x43, 0x41, 0xFE01],
                ],
            ],
            'shared glyph' => [
                'shared/sharedtest.ttf',
                [
                    [0x2223, 0x7C, 0x2223],
                    [0x7C],
                    [0x48, 0x2223, 0x69, 0x7C],
                    [0x7C, 0x7C, 0x48],
                ],
            ],
        ];
    }

    /**
     * The codes kept between calls are the codes the font records anew, and the recorded
     * glyphs and subset are the same.
     *
     * @param list<list<int>> $texts
     *
     * @throws FontException
     * @throws \Com\Tecnick\File\Exception
     * @throws \RangeException
     */
    #[DataProvider('encodingDataProvider')]
    public function testCodeCacheMatchesNewRecords(string $fixture, array $texts): void
    {
        $this->setupTest();
        $import = new Import(__DIR__ . '/fixtures/' . $fixture);
        $name = $import->getFontName();
        $objnum = 1;
        $cached = new StackTestHarness(1.0, true, true, false);
        $cached->insert($objnum, $name, '', 10);
        $uncached = new StackTestHarness(1.0, true, true, false);
        $uncached->insert($objnum, $name, '', 10);

        foreach ($texts as $text) {
            $this->assertSame(
                \bin2hex($uncached->runOrdArrToGidStrUncached($text)),
                \bin2hex($cached->ordArrToGidStr($text)),
            );
        }

        $want = $uncached->getFont($name);
        $have = $cached->getFont($name);
        foreach (['usedgid', 'usedalias', 'usedseq', 'subsetchars'] as $member) {
            $this->assertSame($want[$member], $have[$member], $member);
        }
    }

    /**
     * getOrdArrDims() adds each codepoint to the subset once and leaves out the selectors.
     *
     * @throws FontException
     * @throws \Com\Tecnick\File\Exception
     * @throws \RangeException
     */
    public function testDimsAddTheSubsetOnce(): void
    {
        $this->setupTest();
        $import = new Import(__DIR__ . '/fixtures/ivs/ivstest.ttf');
        $objnum = 1;
        $stack = new Stack(1.0, true, true, false);
        $stack->insert($objnum, $import->getFontName(), '', 10);

        // the subset of a new font starts with the codepoints 0..255
        $stack->getOrdArrDims([0x42, 0x41, 0xFE01, 0x908A]);
        $stack->getOrdArrDims([0x41, 0x908A, 0x4E00, 0x4E00]);
        $chars = $stack->getFont($import->getFontName())['subsetchars'];
        $this->assertSame(\array_fill(0, 256, true) + [0x908A => true, 0x4E00 => true], $chars);
    }

    /**
     * @throws FontException
     */
    private function assertCurrentMetric(StackTestHarness $stack): void
    {
        $idx = $stack->getCurrentFontIndex();
        $this->assertSame($stack->runGetFontMetric($idx), $stack->getCurrentFont());
        $this->assertSame($idx, $stack->getCurrentFont()['idx']);
    }

    /**
     * @throws FontException
     * @throws \Com\Tecnick\File\Exception
     * @throws \RangeException
     */
    public function testCurrentFontFollowsTheStack(): void
    {
        $this->setupTest();
        $family = $this->importIsolatedSans();
        $objnum = 1;
        $stack = new StackTestHarness(0.75, false, true, false);

        $stack->insert($objnum, $family, '', 12);
        $this->assertCurrentMetric($stack);
        $stack->insert($objnum, $family, '', 12);
        $this->assertCurrentMetric($stack);
        $stack->insert($objnum, $family, 'B', 9, 0.5, 0.8);
        $this->assertCurrentMetric($stack);
        $this->assertSame('B', $stack->getCurrentFont()['style']);
        $stack->cloneFont($objnum, 0, null, 20);
        $this->assertCurrentMetric($stack);
        $this->bcAssertEqualsWithDelta(20.0, $stack->getCurrentFont()['size'], 0.0001);
        $this->assertSame(3, $stack->popLastFont()['idx']);
        $this->assertCurrentMetric($stack);
        $this->assertSame('B', $stack->getCurrentFont()['style']);
        $stack->popLastFont();
        $this->assertCurrentMetric($stack);
        $this->assertSame('', $stack->getCurrentFont()['style']);
        $clone = clone $stack;
        $stack->popLastFont();
        $stack->popLastFont();
        $this->assertSame(1, $clone->getCurrentFont()['idx']);

        $this->bcExpectException(FontException::class);
        $stack->getCurrentFont();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function boxFontDataProvider(): array
    {
        return [
            'TrueTypeUnicode' => ['freefont/FreeSans.ttf', ''],
            'TrueType' => ['freefont/FreeSerif.ttf', 'TrueType'],
            'CID-0' => ['cid0/cid0jp.ttf', 'CID0JP'],
        ];
    }

    /**
     * getCharBBox() scales the box of the font data as the font metric did for every glyph.
     *
     * @throws FontException
     * @throws \Com\Tecnick\File\Exception
     * @throws \RangeException
     */
    #[DataProvider('boxFontDataProvider')]
    public function testCharBBoxIsTheScaledBox(string $file, string $type): void
    {
        $this->setupTest();
        $import = new Import(\dirname(__DIR__) . '/util/vendor/tecnickcom/tc-font-mirror/' . $file, '', $type);
        $name = $import->getFontName();
        $objnum = 1;
        $stack = new Stack(0.75);
        $metric = $stack->insert($objnum, $name, '', 13, 0.0, 0.85);
        $data = $stack->getFont($name);
        $cratio = 13 / 1000;
        $wratio = $cratio * 0.85;
        $this->assertSame($cratio, $metric['cratio']);

        $ords = \array_keys($data['cbboxu'] + $data['cbbox']);
        $this->assertNotSame([], $ords);
        foreach ($ords as $ord) {
            $box = \array_values($data['cbboxu'][$ord] ?? $data['cbbox'][$ord] ?? []);
            $this->assertCount(4, $box);
            $this->assertSame(
                [
                    (float) ($box[0] ?? 0) * $wratio,
                    (float) ($box[1] ?? 0) * $cratio,
                    (float) ($box[2] ?? 0) * $wratio,
                    (float) ($box[3] ?? 0) * $cratio,
                ],
                $stack->getCharBBox($ord),
            );
        }
    }
}
