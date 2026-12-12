<?php

declare(strict_types=1);

/**
 * GlyphCount.php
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

namespace Com\Tecnick\Pdf\Font;

use Com\Tecnick\File\Exception as FileException;
use Com\Tecnick\File\File as ObjFile;

/**
 * Com\Tecnick\Pdf\Font\GlyphCount
 *
 * Reads the glyph count of an sfnt font program (TrueType or OpenType) from its maxp table.
 *
 * The program is read, and inflated when it is a zlib stream, only up to the end of the
 * glyph count field.
 *
 * @category  Library
 * @package   PdfFont
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-font
 */
final class GlyphCount
{
    /**
     * Size in bytes of the sfnt header: version, numTables, searchRange, entrySelector, rangeShift.
     */
    private const HEADER_SIZE = 12;

    /**
     * Size in bytes of a table record: tag, checksum, offset, length.
     */
    private const RECORD_SIZE = 16;

    /**
     * Highest number of table records accepted.
     */
    private const MAX_TABLES = 512;

    /**
     * Size in bytes of the chunks read from the program.
     */
    private const CHUNK_SIZE = 4096;

    /**
     * Largest program prefix decoded when no program size is given (128 MiB).
     */
    private const MAX_LENGTH = 134_217_728;

    /**
     * Decoded program prefix.
     */
    private string $data = '';

    /**
     * Inflate context of a compressed program, or null for a raw program.
     */
    private ?\InflateContext $inflater = null;

    /**
     * True when the current chunk of the iterator was already decoded.
     */
    private bool $consumed = false;

    /**
     * @param \Iterator<int, string> $chunks     Consecutive chunks of the program.
     * @param bool                   $compressed True when the program is a zlib stream.
     * @param int                    $limit      Largest program prefix to decode.
     */
    private function __construct(
        private readonly \Iterator $chunks,
        private readonly bool $compressed,
        private readonly int $limit,
    ) {
        if ($compressed) {
            $context = \inflate_init(ZLIB_ENCODING_DEFLATE);
            $this->inflater = $context === false ? null : $context;
        }
    }

    /**
     * Returns the glyph count of an sfnt font program, or 0 when it cannot be read.
     *
     * @param string $program    Font program.
     * @param bool   $compressed True when the program is a zlib stream.
     * @param int    $length     Size of the uncompressed program, or 0 when unknown.
     */
    public static function read(string $program, bool $compressed, int $length = 0): int
    {
        $chunks = $compressed ? \str_split($program, self::CHUNK_SIZE) : [$program];
        return (new self(new \ArrayIterator($chunks), $compressed, self::limit($length)))->count();
    }

    /**
     * Returns the glyph count of an sfnt font program file, or 0 when it cannot be read.
     *
     * The file is opened through the file helper, so it must be in one of its allowed paths.
     *
     * @param ObjFile $fileHelper File helper.
     * @param string  $file       Font program file.
     * @param bool    $compressed True when the program is a zlib stream.
     * @param int     $length     Size of the uncompressed program, or 0 when unknown.
     */
    public static function readFile(ObjFile $fileHelper, string $file, bool $compressed, int $length = 0): int
    {
        try {
            $handle = $fileHelper->fopenLocal($file, 'rb');
        } catch (FileException) {
            return 0;
        }

        try {
            return (new self(self::fileChunks($fileHelper, $handle), $compressed, self::limit($length)))->count();
        } finally {
            if (\is_resource($handle)) {
                \fclose($handle);
            }
        }
    }

    /**
     * Returns the largest program prefix to decode for the given program size.
     *
     * @param int $length Size of the uncompressed program, or 0 when unknown.
     */
    private static function limit(int $length): int
    {
        return $length > 0 ? \min($length, self::MAX_LENGTH) : self::MAX_LENGTH;
    }

    /**
     * Yields the consecutive chunks of an open file, up to its end or the first read error.
     *
     * @param ObjFile  $fileHelper File helper.
     * @param resource $handle     File pointer resource.
     *
     * @return \Generator<int, string>
     */
    private static function fileChunks(ObjFile $fileHelper, mixed $handle): \Generator
    {
        while (true) {
            try {
                yield $fileHelper->rfRead($handle, self::CHUNK_SIZE);
            } catch (FileException) {
                return;
            }
        }
    }

    /**
     * Returns the value of the maxp numGlyphs field, or 0 when it cannot be read.
     */
    private function count(): int
    {
        if (!$this->fill(self::HEADER_SIZE)) {
            return 0;
        }

        $version = \substr($this->data, 0, 4);
        if ($version !== "\x00\x01\x00\x00" && $version !== 'true' && $version !== 'OTTO') {
            return 0;
        }

        $numTables = self::ushort($this->data, 4);
        if ($numTables < 1 || $numTables > self::MAX_TABLES) {
            return 0;
        }

        if (!$this->fill(self::HEADER_SIZE + ($numTables * self::RECORD_SIZE))) {
            return 0;
        }

        for ($idx = 0; $idx < $numTables; ++$idx) {
            $rec = self::HEADER_SIZE + ($idx * self::RECORD_SIZE);
            if (\substr($this->data, $rec, 4) !== 'maxp') {
                continue;
            }

            $offset = self::ulong($this->data, $rec + 8);
            if (self::ulong($this->data, $rec + 12) < 6 || !$this->fill($offset + 6)) {
                return 0;
            }

            return self::ushort($this->data, $offset + 4);
        }

        return 0;
    }

    /**
     * Decode the program until the prefix holds at least the given number of bytes.
     *
     * @param int $length Number of bytes required.
     *
     * @return bool False when the program is shorter, the length is over the limit, or the
     *              program is not a valid zlib stream.
     */
    private function fill(int $length): bool
    {
        if ($length > $this->limit) {
            return false;
        }

        while (\strlen($this->data) < $length) {
            // the iterator moves to the next chunk only when that chunk is needed
            if ($this->consumed) {
                $this->chunks->next();
            }

            if (!$this->chunks->valid()) {
                return false;
            }

            $chunk = (string) $this->chunks->current();
            $this->consumed = true;
            if ($this->compressed) {
                $chunk = $this->inflater === null ? false : self::inflate($this->inflater, $chunk);
                if ($chunk === false) {
                    return false;
                }
            }

            $this->data .= $chunk;
        }

        return true;
    }

    /**
     * Inflate a chunk of the compressed program.
     *
     * The E_WARNING inflate_add() emits for a corrupt stream is silenced.
     *
     * @param \InflateContext $inflater Inflate context.
     * @param string          $chunk    Compressed data.
     *
     * @return string|false The decoded data, or false when the stream is not valid.
     */
    private static function inflate(\InflateContext $inflater, string $chunk): string|false
    {
        \set_error_handler(static fn(): bool => true, E_WARNING);

        try {
            return \inflate_add($inflater, $chunk, ZLIB_SYNC_FLUSH);
        } finally {
            \restore_error_handler();
        }
    }

    /**
     * Returns the big-endian unsigned 16-bit value at the given offset.
     *
     * @param string $data   Binary data.
     * @param int    $offset Byte offset.
     */
    private static function ushort(string $data, int $offset): int
    {
        return (\ord($data[$offset]) << 8) | \ord($data[$offset + 1]);
    }

    /**
     * Returns the big-endian unsigned 32-bit value at the given offset.
     *
     * @param string $data   Binary data.
     * @param int    $offset Byte offset.
     */
    private static function ulong(string $data, int $offset): int
    {
        return (self::ushort($data, $offset) << 16) | self::ushort($data, $offset + 2);
    }
}
