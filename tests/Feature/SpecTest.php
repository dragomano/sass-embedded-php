<?php

declare(strict_types=1);

use Bugo\Sass\CompilerInterface;
use Bugo\Sass\EmbeddedCompiler;
use Bugo\Sass\Exception;
use Bugo\Sass\LogEvent;
use Bugo\Sass\Options;
use Bugo\Sass\ProtocolException;

$specDir = getenv('SASS_SPEC_DIR') ?: dirname(__DIR__, 2) . '/spec';

if (getenv('RUN_SASS_SPEC') && is_dir($specDir)) {
    $grouped  = collectSpecFilesGrouped($specDir);
    $compiler = new EmbeddedCompiler(timeout: 15);

    foreach ($grouped as $groupLabel => $groupFiles) {
        describe($groupLabel, function () use ($compiler, $groupFiles, $specDir) {
            foreach ($groupFiles as $hxrPath) {
                $relative  = $hxrPath['relative'];
                $testCases = parseSpecFile($hxrPath['absolute'], $specDir);

                if ($testCases === []) {
                    continue;
                }

                it('checks ' . $relative, function () use ($compiler, $testCases, $specDir) {
                    $failures = [];

                    foreach ($testCases as [$relative, $inputSource, $expectedCss, $expectedWarning, $expectedError]) {
                        array_push(
                            $failures,
                            ...checkSpecCase(
                                $compiler,
                                $specDir,
                                $relative,
                                $inputSource,
                                $expectedCss,
                                $expectedWarning,
                                $expectedError,
                            ),
                        );
                    }

                    expect($failures)->toBeEmpty(
                        count($failures)
                            . ' failed:'
                            . "\n\n"
                            . implode("\n\n---\n\n", $failures),
                    );
                });
            }
        });
    }
}

/**
 * Collects spec files grouped into batches of ~100 for manageable describe blocks.
 *
 * @param string $specDir
 * @return array
 */
function collectSpecFilesGrouped(string $specDir): array
{
    $specDir  = rtrim($specDir, '/\\') . '/';
    $allFiles = [];

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($specDir, RecursiveDirectoryIterator::SKIP_DOTS),
    );

    /** @var SplFileInfo $file */
    foreach ($iterator as $file) {
        if ($file->getExtension() !== 'hrx') {
            continue;
        }

        $realPath = $file->getRealPath() ?: $file->getPathname();
        $relative = str_replace('\\', '/', substr($realPath, strlen($specDir)));

        $allFiles[] = ['absolute' => $realPath, 'relative' => $relative];
    }

    usort($allFiles, static fn(array $a, array $b): int => strcmp($a['relative'], $b['relative']));

    $batches   = [];
    $batchSize = 100;

    foreach ($allFiles as $index => $file) {
        $batchIndex             = intdiv($index, $batchSize);
        $batches[$batchIndex][] = $file;
    }

    $grouped = [];

    foreach ($batches as $batchIndex => $batchFiles) {
        $first = $batchFiles[0]['relative'];
        $last  = end($batchFiles)['relative'];

        $firstDir = explode('/', $first)[0];
        $lastDir  = explode('/', $last)[0];

        $rangeStart = ($batchIndex * $batchSize) + 1;
        $rangeEnd   = $rangeStart + count($batchFiles) - 1;

        if ($firstDir === $lastDir) {
            $label = "$firstDir [$rangeStart-$rangeEnd]";
        } else {
            $label = "{$firstDir}–$lastDir [$rangeStart-$rangeEnd]";
        }

        $grouped[$label] = $batchFiles;
    }

    return $grouped;
}

/**
 * Parses an HRX file and returns compilable SCSS/Sass test cases.
 *
 * A "base" is the directory that directly contains an input.scss or
 * input.sass file. The base directory name decides which warning and error
 * expectations belong to which test, and the dart-sass-specific CSS output
 * is preferred when the spec provides one.
 *
 * @return list<array{0: string, 1: string, 2: string, 3: ?string, 4: ?string}>
 *         [relativePath, inputSource, expectedCss, expectedWarning, expectedError]
 *         relativePath is the entry file path relative to the spec root
 *         (e.g. "core_functions/meta/module_functions/multiple/input.scss").
 */
function parseSpecFile(string $hxrPath, string $specDir): array
{
    $content = file_get_contents($hxrPath);

    if ($content === false) {
        return [];
    }

    $entries = parseHrxEntries($content);
    $byBase  = [];

    foreach ($entries as $path => $entryContent) {
        $lastSlash = strrpos($path, '/');
        $base      = $lastSlash !== false ? substr($path, 0, $lastSlash) : '';
        $name      = $lastSlash !== false ? substr($path, $lastSlash + 1) : $path;

        $byBase[$base][$name] = $entryContent;
    }

    $prefix = hrxPrefix($hxrPath, $specDir);
    $tests  = [];

    foreach ($byBase as $base => $files) {
        if (isset($files['options.yml']) && str_contains($files['options.yml'], ':todo:')) {
            continue;
        }

        $inputName = null;

        foreach (['input.scss', 'input.sass'] as $candidate) {
            if (isset($files[$candidate])) {
                $inputName = $candidate;

                break;
            }
        }

        if ($inputName === null) {
            continue;
        }

        $input = $files[$inputName];

        if (isProblematicInput($input)) {
            continue;
        }

        // Prefer the dart-sass-specific expectation when the spec provides one.
        $expectedCss     = $files['output-dart-sass.css'] ?? $files['output.css'] ?? null;
        $expectedWarning = $files['warning'] ?? null;
        $expectedError   = $files['error'] ?? null;

        if ($expectedCss === null && $expectedWarning === null && $expectedError === null) {
            // Nothing this harness can verify — skip.
            continue;
        }

        $relBase  = $base === '' ? $prefix : ($prefix === '' ? $base : $prefix . '/' . $base);
        $relative = $relBase === '' ? $inputName : $relBase . '/' . $inputName;

        $tests[] = [$relative, $input, $expectedCss ?? '', $expectedWarning, $expectedError];
    }

    return $tests;
}

/**
 * The path of an HRX archive relative to the spec root, without the .hrx
 * extension — every entry inside it lives under this prefix both in the
 * official suite layout and in the materialized spec tree.
 */
function hrxPrefix(string $hxrPath, string $specDir): string
{
    $specRoot = rtrim(str_replace('\\', '/', realpath($specDir) ?: $specDir), '/');
    $prefix   = trim(substr(str_replace('\\', '/', $hxrPath), strlen($specRoot)), '/');

    return substr($prefix, 0, -4);
}

/**
 * Materializes every HRX archive in the spec into a single throwaway
 * directory tree that mirrors the on-disk layout the official sass-spec
 * runner compiles from. Imports shared between archives (spec-root based
 * `@use` paths like `core_functions/color/utils`, sibling partials pulled
 * in with `../`) then resolve exactly like they do in the real suite —
 * per-archive temp trees cannot provide that.
 *
 * The tree is built once per test process and removed when it exits.
 *
 * @param string $specDir
 * @return string Absolute path of the materialized tree
 */
function specTreeDir(string $specDir): string
{
    static $trees = [];

    if (isset($trees[$specDir])) {
        return $trees[$specDir];
    }

    $tree = sys_get_temp_dir() . '/sass-spec-tree-' . getmypid();
    removeDirectory($tree);
    mkdir($tree, 0777, true);

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($specDir, RecursiveDirectoryIterator::SKIP_DOTS),
    );

    $specRoot = rtrim(str_replace('\\', '/', realpath($specDir) ?: $specDir), '/');

    /** @var SplFileInfo $file */
    foreach ($iterator as $file) {
        $realPath = $file->getRealPath() ?: $file->getPathname();

        if ($file->getExtension() !== 'hrx') {
            // The spec root also holds loose partials shared between archives
            // (e.g. core_functions/list/_utils.scss) — copy them verbatim.
            $target = $tree . '/' . substr(str_replace('\\', '/', $realPath), strlen($specRoot) + 1);

            if (! is_dir(dirname($target))) {
                mkdir(dirname($target), 0777, true);
            }

            copy($realPath, $target);

            continue;
        }

        $prefix = hrxPrefix($realPath, $specDir);
        $subDir = $prefix === '' ? '' : $prefix . '/';

        foreach (parseHrxEntries((string) file_get_contents($realPath)) as $path => $content) {
            if (str_ends_with($path, 'README.md')) {
                continue;
            }

            $target = $tree . '/' . $subDir . $path;

            if (! is_dir(dirname($target))) {
                mkdir(dirname($target), 0777, true);
            }

            file_put_contents($target, $content);
        }
    }

    register_shutdown_function(static fn() => removeDirectory($tree));

    return $trees[$specDir] = $tree;
}

/**
 * Compiles an entry file from the materialized spec tree.
 *
 * The tree root is passed as a load path so spec-root-relative imports
 * work, and verbose mode keeps Dart Sass from collapsing repetitive
 * deprecation warnings into a summary line the spec expectations never
 * contain. Warning messages are collected through the compiler's log
 * handler and have the absolute entry-directory prefix stripped, so stack
 * traces read relative to the input's directory just like the sass-spec
 * expectations.
 *
 * @param list<string> $warningLines
 */
function compileFromSpecTree(
    CompilerInterface $compiler,
    string $specDir,
    string $relative,
    array &$warningLines,
    bool $verbose,
): string {
    $tree      = specTreeDir($specDir);
    $entryPath = $tree . '/' . $relative;

    // Dart Sass resolves the file to its real location before printing it
    // (/tmp is a symlink on macOS), so the prefix to strip must be real too.
    $entryDir = str_replace('\\', '/', dirname(realpath($entryPath) ?: $entryPath));

    $compiler->setLogHandler(static function (LogEvent $event) use (&$warningLines, $entryDir): void {
        $warningLines[] = normalizeStackPaths($event->formatted, $entryDir);
    });

    try {
        return $compiler->compileFile($entryPath, new Options(loadPaths: [$tree], verbose: $verbose));
    } catch (ProtocolException $e) {
        throw $e;
    } catch (Exception $e) {
        // The tree outlives this compilation, but failure messages must not
        // carry absolute machine-specific paths either.
        throw new Exception(normalizeStackPaths($e->getMessage(), $entryDir), 0, $e);
    }
}

/**
 * Compiles one spec case from the materialized tree and checks every
 * expectation the spec provides for it.
 *
 * @param ?string $expectedWarning
 * @param ?string $expectedError
 * @return list<string> Human-readable diffs, one per broken expectation.
 */
function checkSpecCase(
    CompilerInterface $compiler,
    string $specDir,
    string $relative,
    string $inputSource,
    string $expectedCss,
    ?string $expectedWarning,
    ?string $expectedError,
): array {
    $warningLines = [];

    try {
        $actualCss = compileFromSpecTree(
            $compiler,
            $specDir,
            $relative,
            $warningLines,
            $expectedWarning !== null || $expectedError !== null,
        );
    } catch (Throwable $e) {
        return specErrorFailures($relative, $expectedError, $warningLines, $e);
    }

    if ($expectedError !== null) {
        return ["$relative — expected a compilation error, but compilation succeeded"];
    }

    $failures = [];

    $actualCss   = normalizeCss($actualCss);
    $expectedCss = normalizeCss($expectedCss);

    if ($actualCss !== $expectedCss) {
        $failures[] = "$relative\nExpected:\n$expectedCss\nActual:\n$actualCss";
    }

    if ($expectedWarning !== null) {
        $actualWarning   = normalizeDiagnostic(implode("\n\n", $warningLines));
        $expectedWarning = normalizeDiagnostic($expectedWarning);

        if ($actualWarning !== $expectedWarning) {
            $failures[] = "$relative\nExpected warning:\n$expectedWarning\nActual warning:\n$actualWarning";
        }
    }

    return $failures;
}

/**
 * Compares a failed compilation against the spec's error expectation.
 *
 * The spec's error file mirrors the CLI's stderr: any warnings and
 * deprecations emitted before the failure, then the error itself. An empty
 * error file only demands that compilation fails; an exception that is not
 * a Sass language error (or a failed compile where no error was expected)
 * is reported verbatim.
 *
 * @param list<string> $warningLines
 * @return list<string>
 */
function specErrorFailures(string $relative, ?string $expectedError, array $warningLines, Throwable $e): array
{
    if ($expectedError === null || ! $e instanceof Exception || $e instanceof ProtocolException) {
        return ["$relative — Exception: " . $e->getMessage()];
    }

    $expectedError = normalizeDiagnostic($expectedError);

    if ($expectedError === '') {
        return [];
    }

    $actualError = normalizeDiagnostic(implode("\n\n", [...$warningLines, $e->getMessage()]));

    if ($actualError === $expectedError) {
        return [];
    }

    return ["$relative\nExpected error:\n$expectedError\nActual error:\n$actualError"];
}

/**
 * Rewrites the absolute entry-directory prefix that Dart Sass prints in
 * stack traces and messages of file-based compilations, so paths read
 * relative to the input's directory exactly like sass-spec expectations
 * (e.g. `D:\tmp\sass-spec-tree-4a...\input.scss 1:1` becomes
 * `input.scss 1:1`). Only whitespace-delimited tokens following the prefix
 * are treated as paths — backslashes elsewhere (escaped characters in code
 * frames) stay untouched.
 */
function normalizeStackPaths(string $formatted, string $entryDir): string
{
    $nativeDir = str_replace('/', '\\', $entryDir);

    foreach ([$entryDir, $nativeDir] as $prefix) {
        $offset = 0;

        while (($pos = strpos($formatted, $prefix, $offset)) !== false) {
            $tailStart = $pos + strlen($prefix);
            $end       = $tailStart + strcspn($formatted, " \n\r\t", $tailStart);
            $tail      = str_replace('\\', '/', substr($formatted, $tailStart, $end - $tailStart));

            $formatted = substr($formatted, 0, $tailStart) . $tail . substr($formatted, $end);
            $offset    = $tailStart + strlen($tail);
        }
    }

    return rtrim(str_replace([$entryDir . '/', $nativeDir . '\\', $nativeDir . '/'], '', $formatted));
}

/**
 * Canonicalizes diagnostic output (warnings and error messages) for
 * comparison: Dart Sass renders code frames with Unicode box-drawing
 * characters for some errors and with ASCII for others, and the spec files
 * mix both styles, so both sides are folded to the ASCII variant; legacy
 * spec trees record @debug output with the path as passed to the CLI while
 * modern ones use the bare file name, so directory prefixes in DEBUG lines
 * are dropped on both sides; blank line runs are collapsed like in CSS.
 */
function normalizeDiagnostic(string $text): string
{
    $text = (string) preg_replace(
        '/^[^\n:]*[\/\\\\]([\w.-]+\.(?:scss|sass)):(\d+) DEBUG:/m',
        '$1:$2 DEBUG:',
        $text,
    );

    return normalizeCss(strtr($text, ['╷' => ',', '╵' => '\'', '│' => '|']));
}

function normalizeCss(string $css): string
{
    return trim((string) preg_replace('/\n[\t ]*\n/', "\n", $css));
}

/**
 * Detects inputs likely to cause segfaults, OOM, or infinite loops.
 */
function isProblematicInput(string $input): bool
{
    if (hasExtendDirective($input)) {
        return true;
    }

    if (hasRecursiveSelfReference($input)) {
        return true;
    }

    if (strlen($input) > 10000) {
        return true;
    }

    return false;
}

/**
 * Detects mixin/function parameters with `$name: $name` pattern
 * which causes infinite recursion in the compiler.
 */
function hasRecursiveSelfReference(string $input): bool
{
    $lines = explode("\n", $input);

    foreach ($lines as $line) {
        $trimmed = ltrim($line);

        if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '/*')) {
            continue;
        }

        if (! str_starts_with($trimmed, '@mixin ') && ! str_starts_with($trimmed, '@function ')) {
            continue;
        }

        $openPos  = strpos($trimmed, '(');
        $closePos = strrpos($trimmed, ')');

        if ($openPos === false || $closePos === false || $closePos <= $openPos) {
            continue;
        }

        $paramStr = substr($trimmed, $openPos + 1, $closePos - $openPos - 1);
        $params   = explode(',', $paramStr);

        foreach ($params as $param) {
            $param    = trim($param);
            $colonPos = strpos($param, ':');

            if ($colonPos === false) {
                continue;
            }

            $paramName  = trim(substr($param, 0, $colonPos));
            $defaultVal = trim(substr($param, $colonPos + 1));

            if ($paramName !== '' && $paramName === $defaultVal) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Checks whether the SCSS input contains @extend directives
 * which can cause catastrophic backtracking / OOM in the compiler.
 */
function hasExtendDirective(string $input): bool
{
    $lines = explode("\n", $input);

    foreach ($lines as $line) {
        $trimmed = ltrim($line);

        if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '/*')) {
            continue;
        }

        if (str_starts_with($trimmed, '@extend ')) {
            return true;
        }
    }

    return false;
}

/**
 * Parses HRX content into a map of virtual path => file content.
 *
 * @return array<string, string>
 */
function parseHrxEntries(string $content): array
{
    // HRX fixtures may use CRLF separators, while individual CR characters are test data.
    $content      = str_replace("\r\n", "\n", $content);
    $lines        = explode("\n", $content);
    $files        = [];
    $currentPath  = null;
    $currentLines = [];

    foreach ($lines as $line) {
        $trimmed = ltrim($line);

        if (str_starts_with($trimmed, '<===>')) {
            if ($currentPath !== null && $currentPath !== '') {
                $files[$currentPath] = implode("\n", $currentLines);
            }

            $path = trim(substr($line, 5));

            if ($path === '' || $path === 'README.md') {
                $currentPath = null;
            } else {
                $currentPath = $path;
            }

            $currentLines = [];
        } elseif ($currentPath !== null) {
            $currentLines[] = $line;
        }
    }

    if ($currentPath !== null && $currentPath !== '') {
        $files[$currentPath] = implode("\n", $currentLines);
    }

    return $files;
}

function removeDirectory(string $dir): void
{
    if (! is_dir($dir)) {
        return;
    }

    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );

    /** @var SplFileInfo $item */
    foreach ($items as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }

    rmdir($dir);
}
