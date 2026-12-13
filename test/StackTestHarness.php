<?php

/**
 * StackTestHarness.php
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

/**
 * Test helper exposing the protected metric helpers of Stack.
 *
 * @category  Library
 * @package   PdfFont
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-font
 *
 * @phpstan-import-type TFontMetric from \Com\Tecnick\Pdf\Font\Stack
 */
class StackTestHarness extends \Com\Tecnick\Pdf\Font\Stack
{
    /**
     * Returns the metric of a stack entry, read from the metric cache.
     *
     * @return TFontMetric
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    public function runGetFontMetric(int $idx): array
    {
        return $this->getFontMetric($idx);
    }

    /**
     * Encodes the codepoints with an empty code cache.
     *
     * @param array<int, int> $uniarr Array of character codepoints.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    public function runOrdArrToGidStrUncached(array $uniarr): string
    {
        $this->gidcode = [];
        return $this->ordArrToGidStr($uniarr);
    }
}
