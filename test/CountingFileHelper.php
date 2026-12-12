<?php

/**
 * CountingFileHelper.php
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

use Com\Tecnick\File\File as ObjFile;

/**
 * File helper counting the files it opens, the reads on them and the bytes read.
 *
 * @category  Library
 * @package   PdfFont
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-font
 */
class CountingFileHelper extends ObjFile
{
    /**
     * Number of files opened.
     */
    public int $opens = 0;

    /**
     * Number of reads.
     */
    public int $reads = 0;

    /**
     * Number of bytes read.
     */
    public int $bytes = 0;

    #[\Override]
    public function fopenLocal(string $file, string $mode): mixed
    {
        ++$this->opens;
        return parent::fopenLocal($file, $mode);
    }

    #[\Override]
    public function rfRead(mixed $resource, int $length): string
    {
        ++$this->reads;
        $data = parent::rfRead($resource, $length);
        $this->bytes += \strlen($data);
        return $data;
    }
}
