<?php

/**
 * BuildFontsScriptTest.php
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
 * Rebuild decisions of util/build_fonts.php.
 *
 * The script runs on a copy of the package layout where Composer and bulk_convert.php
 * are replaced by stubs that record each call in a log file.
 *
 * @category  Library
 * @package   PdfFont
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-font
 */
class BuildFontsScriptTest extends TestUtil
{
    /** Root of the test layout. */
    private string $base = '';

    /** Package root inside the test layout. */
    private string $pkg = '';

    #[\Override]
    protected function setUp(): void
    {
        $this->base = \dirname(__DIR__) . '/target/tmpbuildfonts';
        $this->pkg = $this->base . '/pkg';
        self::resetDirectory($this->base);
        self::makeDirectory($this->pkg . '/util');
        self::makeDirectory($this->pkg . '/src');
        self::makeDirectory($this->pkg . '/vendor/composer');

        \copy(\dirname(__DIR__) . '/util/build_fonts.php', $this->pkg . '/util/build_fonts.php');
        \file_put_contents($this->pkg . '/util/composer.json', "{\"require\": {}}\n");
        \file_put_contents($this->pkg . '/util/convert.php', "<?php\n");
        \file_put_contents($this->pkg . '/util/otf2ttf.ff', "Open(\$1)\n");
        \file_put_contents($this->pkg . '/src/Glyph.php', "<?php\n// glyph table\n");
        \file_put_contents($this->pkg . '/vendor/autoload.php', "<?php\n");
        \file_put_contents(
            $this->pkg . '/composer.json',
            '{"require": {"php": "^8.2", "ext-zlib": "*", "quill/glyphmap": "~1.0.0"}}',
        );
        $this->writeInstalled('1.0.0');
        \file_put_contents($this->base . '/log.txt', '');

        \file_put_contents(
            $this->base . '/composer.php',
            "<?php\nfile_put_contents(__DIR__ . '/log.txt', 'composer' . PHP_EOL, FILE_APPEND);\nexit(0);\n",
        );
        \file_put_contents(
            $this->pkg . '/util/bulk_convert.php',
            "<?php\n"
            . "file_put_contents(dirname(__DIR__, 2) . '/log.txt', 'convert' . PHP_EOL, FILE_APPEND);\n"
            . "\$out = dirname(__DIR__) . '/target/fonts/mono';\n"
            . "if (!is_dir(\$out)) { mkdir(\$out, 0755, true); }\n"
            . "file_put_contents(\$out . '/quillmono.json', '{\"type\":\"TrueTypeUnicode\"}');\n"
            . "file_put_contents(\$out . '/LICENSE', 'Quill Mono terms');\n"
            . "\$code = __DIR__ . '/exit_code.txt';\n"
            . "exit(is_file(\$code) ? (int) file_get_contents(\$code) : 0);\n",
        );
    }

    #[\Override]
    protected function tearDown(): void
    {
        self::removeDirectory($this->base);
    }

    /**
     * Write the Composer installed.json with the required package and an unrelated one.
     */
    private function writeInstalled(string $required, string $unrelated = '2.0.0'): void
    {
        \file_put_contents(
            $this->pkg . '/vendor/composer/installed.json',
            '{"packages": ['
            . '{"name": "quill/glyphmap", "version": "'
            . $required
            . '", "dist": {"reference": "a1b2c3"}}, '
            . '{"name": "quill/unrelated", "version": "'
            . $unrelated
            . '", "dist": {"reference": "d4e5f6"}}'
            . ']}',
        );
    }

    /**
     * Run the script and return its exit code and standard output.
     *
     * @param array<int, string> $args Script arguments.
     *
     * @return array{0: int, 1: string}
     */
    private function runScript(array $args = []): array
    {
        $env = \getenv();
        $env['COMPOSER_BINARY'] = $this->base . '/composer.php';
        $cmd = \array_merge([PHP_BINARY, $this->pkg . '/util/build_fonts.php'], $args);
        $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $pipes = [];
        $proc = \proc_open($cmd, $spec, $pipes, null, $env);
        $this->assertIsResource($proc);
        \fclose($pipes[0]);
        $out = (string) \stream_get_contents($pipes[1]);
        \fclose($pipes[1]);
        \fclose($pipes[2]);
        return [\proc_close($proc), $out];
    }

    /**
     * Return the calls recorded by the stubs since the previous call.
     *
     * @return array<int, string>
     */
    private function takeLog(): array
    {
        $log = (string) \file_get_contents($this->base . '/log.txt');
        \file_put_contents($this->base . '/log.txt', '');
        return \array_values(\array_filter(\explode(PHP_EOL, $log), static fn(string $line): bool => $line !== ''));
    }

    /**
     * Build once and clear the log.
     */
    private function buildOnce(): void
    {
        [$code] = $this->runScript();
        $this->assertSame(0, $code);
        $this->assertSame(['composer', 'convert'], $this->takeLog());
        $this->assertFileExists($this->pkg . '/target/fonts/.buildinfo.json');
    }

    public function testUpToDateFontsAreNotRebuilt(): void
    {
        $this->buildOnce();

        [$code, $out] = $this->runScript();
        $this->assertSame(0, $code);
        $this->assertSame([], $this->takeLog());
        $this->assertStringContainsString('Fonts are up to date', $out);
        $this->assertFileExists($this->pkg . '/target/fonts/mono/quillmono.json');
    }

    public function testForceOptionRebuilds(): void
    {
        $this->buildOnce();

        [$code] = $this->runScript(['--force']);
        $this->assertSame(0, $code);
        $this->assertSame(['composer', 'convert'], $this->takeLog());
    }

    public function testChangedSourceRebuilds(): void
    {
        $this->buildOnce();

        \file_put_contents($this->pkg . '/src/Glyph.php', "<?php\n// glyph table v2\n");
        [$code] = $this->runScript();
        $this->assertSame(0, $code);
        $this->assertSame(['composer', 'convert'], $this->takeLog());
    }

    public function testChangedFontSourceListRebuilds(): void
    {
        $this->buildOnce();

        \file_put_contents($this->pkg . '/util/composer.json', "{\"require\": {\"quill/mirror\": \"1.1.0\"}}\n");
        [$code] = $this->runScript();
        $this->assertSame(0, $code);
        $this->assertSame(['composer', 'convert'], $this->takeLog());
    }

    public function testChangedRequiredPackageRebuilds(): void
    {
        $this->buildOnce();

        $this->writeInstalled('1.0.1');
        [$code] = $this->runScript();
        $this->assertSame(0, $code);
        $this->assertSame(['composer', 'convert'], $this->takeLog());
    }

    public function testChangedUnrelatedPackageDoesNotRebuild(): void
    {
        $this->buildOnce();

        $this->writeInstalled('1.0.0', '2.1.0');
        [$code] = $this->runScript();
        $this->assertSame(0, $code);
        $this->assertSame([], $this->takeLog());
    }

    public function testMissingFontFileRebuilds(): void
    {
        $this->buildOnce();

        \unlink($this->pkg . '/target/fonts/mono/quillmono.json');
        [$code] = $this->runScript();
        $this->assertSame(0, $code);
        $this->assertSame(['composer', 'convert'], $this->takeLog());
        $this->assertFileExists($this->pkg . '/target/fonts/mono/quillmono.json');
    }

    public function testTruncatedFontFileRebuilds(): void
    {
        $this->buildOnce();

        \file_put_contents($this->pkg . '/target/fonts/mono/quillmono.json', '{');
        [$code] = $this->runScript();
        $this->assertSame(0, $code);
        $this->assertSame(['composer', 'convert'], $this->takeLog());
    }

    public function testFailedConversionIsRetried(): void
    {
        \file_put_contents($this->pkg . '/util/exit_code.txt', '9');
        [$code] = $this->runScript();
        $this->assertSame(9, $code);
        $this->assertSame(['composer', 'convert'], $this->takeLog());
        $this->assertFileDoesNotExist($this->pkg . '/target/fonts/.buildinfo.json');

        \unlink($this->pkg . '/util/exit_code.txt');
        $this->buildOnce();
    }

    public function testInvalidBuildInfoRebuilds(): void
    {
        $this->buildOnce();

        \file_put_contents($this->pkg . '/target/fonts/.buildinfo.json', '{"fingerprint": "", "files": {}}');
        [$code] = $this->runScript();
        $this->assertSame(0, $code);
        $this->assertSame(['composer', 'convert'], $this->takeLog());
    }
}
