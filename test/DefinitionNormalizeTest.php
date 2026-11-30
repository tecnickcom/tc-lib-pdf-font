<?php

/**
 * DefinitionNormalizeTest.php
 *
 * @since     2026-11-30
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

use Com\Tecnick\Pdf\Font\Definition;

/**
 * Normalizing the list and map members of a decoded font definition file.
 *
 * @since     2026-11-30
 * @category  Library
 * @package   PdfFont
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-font
 */
class DefinitionNormalizeTest extends TestUtil
{
    /**
     * Returns a normalized member of a JSON definition, or null when it is dropped.
     */
    private function member(string $json, string $name): mixed
    {
        /** @var array<array-key, mixed> $raw */
        $raw = \json_decode($json, true, 5, JSON_OBJECT_AS_ARRAY);

        return Definition::normalize($raw)[$name] ?? null;
    }

    public function testNumericGlyphBoxesAreKept(): void
    {
        $this->assertSame(
            [65 => [0, -10, 500, 700], 66 => [1.5, 0, 2, 3.25]],
            $this->member('{"cbbox":{"65":[0,-10,500,700],"66":[1.5,0,2,3.25]}}', 'cbbox'),
        );
    }

    public function testGlyphBoxWithStringsOrCodeSpellingIsConverted(): void
    {
        $this->assertSame(
            [65 => [0, -10, 500.5, 700], 66 => [0, 1, 2, 3]],
            $this->member('{"cbboxu":{"065":[0,"-10","500.5",700],"66":["0",1,2,3]}}', 'cbboxu'),
        );
    }

    public function testGlyphBoxSpelledAsObjectIsReadInIndexOrder(): void
    {
        $this->assertSame([65 => [1, 2, 3, 4]], $this->member('{"cbbox":{"65":{"3":4,"0":1,"1":2,"2":3}}}', 'cbbox'));
    }

    public function testGlyphBoxWithoutFourNumbersIsDropped(): void
    {
        $this->assertSame(
            [],
            $this->member(
                '{"cbbox":{"65":[0,1,2],"66":[0,1,2,"x"],"67":5,"x":[0,1,2,3],"68":["a",0,1,2,3],'
                . '"69":{"0":0,"1":1,"2":2,"4":3}}}',
                'cbbox',
            ),
        );
    }

    public function testWidthMapKeepsNumbersAndConvertsStrings(): void
    {
        $this->assertSame(
            [32 => 250, 33 => 333.5, 34 => 400, 65 => 600],
            $this->member('{"cw":{"32":250,"33":333.5,"34":"400","35":"wide","065":600,"x":1}}', 'cw'),
        );
    }

    public function testFontBBoxKeepsNumbersAndConvertsStrings(): void
    {
        $this->assertSame([-10, 20, 30.5, 40], $this->member('{"FontBBox":[-10,"20",30.5,"40"]}', 'FontBBox'));
        $this->assertSame([1, 2, 3, 4], $this->member('{"FontBBox":{"3":4,"0":1,"1":2,"2":3}}', 'FontBBox'));
    }

    public function testFontBBoxWithoutFourNumbersIsDropped(): void
    {
        $this->assertNull($this->member('{"FontBBox":[-10,"x",-200,1000,900]}', 'FontBBox'));
        $this->assertNull($this->member('{"FontBBox":[-10,20,30.5,"x"]}', 'FontBBox'));
        $this->assertNull($this->member('{"FontBBox":[-10,20,30.5]}', 'FontBBox'));
    }

    public function testDescriptorFontBBoxIsWrittenOnlyForFourNumbers(): void
    {
        $this->assertSame(
            ['FontBBox' => '[1 2 3 4]'],
            $this->member('{"desc":{"FontBBox":{"3":4,"0":1,"1":2,"2":"3"}}}', 'desc'),
        );
        $this->assertSame([], $this->member('{"desc":{"FontBBox":[-10,"x",-200,1000,900]}}', 'desc'));
    }
}
