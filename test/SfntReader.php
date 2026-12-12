<?php

/**
 * SfntReader.php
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

use Com\Tecnick\File\Byte;

/**
 * Minimal reader of the sfnt structures a test needs to inspect an emitted font program.
 *
 * The table directory, the loca table and the glyph offsets are read here independently of
 * the library under test.
 *
 * @category  Library
 * @package   PdfFont
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-font
 */
final class SfntReader
{
    /**
     * Records of the table directory, keyed by tag, in the order they appear.
     *
     * @var array<string, array{'offset': int, 'length': int}>
     */
    private array $records = [];

    /**
     * @throws \RangeException if the table directory is truncated.
     */
    public function __construct(
        private readonly string $program,
    ) {
        $data = new Byte($this->program);
        $count = $data->getUShort(4);
        for ($idx = 0; $idx < $count; ++$idx) {
            $record = 12 + ($idx * 16);
            $this->records[\substr($this->program, $record, 4)] = [
                'offset' => $data->getULong($record + 8),
                'length' => $data->getULong($record + 12),
            ];
        }
    }

    /**
     * Returns the tags of the table directory, in the order they appear in it.
     *
     * @return array<int, string>
     */
    public function getTags(): array
    {
        return \array_keys($this->records);
    }

    /**
     * Returns the records of the table directory, keyed by tag.
     *
     * @return array<string, array{'offset': int, 'length': int}>
     */
    public function getRecords(): array
    {
        return $this->records;
    }

    /**
     * Returns the position of the first byte that follows the table directory.
     */
    public function getDirectoryEnd(): int
    {
        return 12 + (\count($this->records) * 16);
    }

    /**
     * Returns the bytes of a table.
     *
     * @throws \LogicException if the program does not carry the table.
     */
    public function getTable(string $tag): string
    {
        $record = $this->records[$tag] ?? null;
        if ($record === null) {
            throw new \LogicException('the font program has no ' . $tag . ' table');
        }

        return \substr($this->program, $record['offset'], $record['length']);
    }

    /**
     * Returns the number of bytes the glyf table stores for a glyph index.
     *
     * @throws \LogicException if the program carries no loca or head table.
     * @throws \RangeException if the head or loca table is truncated.
     */
    public function getGlyphLength(int $gid): int
    {
        return $this->getLocaEntry($gid + 1) - $this->getLocaEntry($gid);
    }

    /**
     * Returns the glyf offset the loca table declares for a glyph index.
     *
     * @throws \LogicException if the program carries no loca or head table.
     * @throws \RangeException if the head or loca table is truncated.
     */
    private function getLocaEntry(int $index): int
    {
        $loca = new Byte($this->getTable('loca'));
        // head.indexToLocFormat, at offset 50: zero selects the short (halved) offsets
        if ((new Byte($this->getTable('head')))->getUShort(50) === 0) {
            return $loca->getUShort($index * 2) * 2;
        }

        return $loca->getULong($index * 4);
    }
}
