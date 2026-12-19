# AGENTS.md

Guidance for AI agents working in this repository.

`bugo/sass-embedded-php` is a PHP bridge to native Dart Sass. During installation, the Composer plugin downloads the Dart Sass build for the current platform into `bin/`. The PHP compiler classes then launch that build.

The package requires PHP `^8.3` and the `zip` extension.

## Commands

| Task | Command |
| --- | --- |
| Install the Dart Sass binary | `composer install-binary` |
| Run tests | `composer test` |
| Check coverage with a 100% threshold | `composer test-coverage` |
| Format code with Mago | `composer fix` |
| Check formatting, lint, and run static analysis | `composer mago:check` |
| Run Rector in dry-run mode or apply its changes | `composer check` / `composer rector` |
| Download the pinned sass-spec revision | `composer update-spec` |
| Run sass-spec | `composer test-spec` |
| Benchmark CLI, embedded, and scssphp compilers | `composer benchmark` |

CI (`.github/workflows/ci.yml`) runs the jobs in the order `quality` → `test` → `sass-spec`.

- On Ubuntu with PHP 8.5, `quality` runs `composer mago:check` and invokes Rector in dry-run mode through `composer check`. These checks leave source files untouched.
- `test` runs `composer test` on Ubuntu, macOS, and Windows with PHP 8.3, 8.4, 8.5, and 8.6. The Ubuntu job on PHP 8.5 generates the Clover report and uploads it to Coveralls. The local `composer test-coverage` command enforces the 100% threshold.
- On Ubuntu with PHP 8.5, `sass-spec` runs `composer test-spec`, which sets `RUN_SASS_SPEC=1`.

Before pushing, run `composer fix`, `composer rector`, and `composer mago:check` locally.

## Repository layout

```
src/
  Compiler.php            launches the CLI for each compilation and passes options through argv
  EmbeddedCompiler.php    launches and reuses a Dart Sass process with --embedded
  CompilerInterface.php   shared interface for both compilers
  Options.php             readonly options object with null defaults
  HandlesSourceMaps.php   shared sourceMapPath behavior for both compilers
  Exception.php           extends RuntimeException for compilation and local operation failures
  ProtocolException.php   extends Exception for startup, protocol, and transport failures
  TransportException.php  extends ProtocolException for retryable transport failures
  LogEvent.php            @warn, @debug, or deprecation message
  LogType.php             enum corresponding to LogEventType in the protocol
  Plugin.php              Composer plugin that downloads and extracts Dart Sass
scripts/update-spec.php   downloads the spec/ directory from a selected sass/sass-spec revision
benchmark.php             measures Compiler (CLI), EmbeddedCompiler, and scssphp
tests/{Unit,Feature,Integration}/
```

Git ignores `bin/` and `spec/`. Use the repository commands to populate them.

## Compiler implementations

Use `EmbeddedCompiler` for repeated compilations in the same PHP process. `Compiler` remains supported for one-off calls and existing integrations. Both use the `HandlesSourceMaps` trait to handle `sourceMapPath` (`inline`, an explicit file, a directory, or a URL) and expose `getSourceMap()`.

- For string and file inputs, `Compiler` applies `Options::url` to `sources` in the generated map. For `compileString()`, `EmbeddedCompiler` passes the value as `StringInput.url` and lets Sass populate `sources`. The protocol's `path` input accepts only a file path.
- `EmbeddedCompiler::compileString()` uses `Options::sourceFile` for `StringInput.url` when `url` is unset. In `Compiler::compileString()`, the same option names the map when writing to a directory and `url` is unset.
- Only `EmbeddedCompiler` forwards `Options::verbose` to Dart Sass.
- `getLogs()` and `setLogHandler()` are available on `EmbeddedCompiler`. `CompilerInterface` covers the shared compilation contract. Structured log events are specific to the embedded implementation.

Check which implementation supports an option before applying the README's `Options` table.

### Source map placement

`HandlesSourceMaps` determines where the map goes and which comment to add to the CSS.

- When `sourceMapPath` is nonempty, `buildSassArgs()` passes `--embed-source-map` to get the map along with the CSS on stdout. `Compiler::applySourceMap()` extracts the map from the percent-encoded data URI. Use `rawurldecode()` to preserve `+` characters in VLQ mappings.
- The embedded protocol returns the map as a separate string and leaves the `sourceMappingURL` comment and the map's `file` key to the host.
- The bridge leaves `file` unset because the calling code determines where the output CSS goes.

## Embedded protocol

`EmbeddedCompiler` implements its own Protobuf codec without a `google/protobuf` dependency.

- Check field numbers against the embedded protocol schema in `sass/sass` for the supported protocol version. `scripts/update-spec.php` populates the local `spec/` directory from `sass/sass-spec`. [`embedded_sass.proto` schema](https://github.com/sass/sass/blob/main/spec/embedded_sass.proto)
- Packets use `varint(length) varint(compilationId) protobufMessage`, where `length` **includes** the compilation ID.
- Compilation ID `0` is reserved for `VersionRequest` and `VersionResponse`. ID `4294967295` is reserved for protocol errors. Compilations use `1..n`.
- `EmbeddedCompiler::PROTOCOL_MAJOR` is `3`. At startup, `handshake()` checks that the protocol major version in `VersionResponse` matches this constant. [Protocol version in `sass/sass`](https://github.com/sass/sass/blob/main/spec/EMBEDDED_PROTOCOL_VERSION)
- `fillReadBuffer()` actively polls for up to 10 ms after it starts waiting or receives the latest data. After that it calls `usleep(1000)` between empty polls. Preserve both phases. Active polling reduces latency for short compilations on Windows, and sleeping limits CPU usage during longer waits.

### Exceptions and retries

- A plain `Exception` from a Sass compilation error propagates without closing the process.
- `ProtocolException` signals failures such as unsuccessful startup, incompatible protocol versions, malformed packets, or timeouts. The compiler closes the process and rethrows the exception.
- `TransportException` extends `ProtocolException` and allows a retry after a write failure or an unexpected process exit. The compiler closes the process and retries compilation if it owns the process and has not exhausted `maxRetries`. The default allows one retry.

Keep separate handlers for `TransportException` and `ProtocolException` in `EmbeddedCompiler::compile()`. The test `reports Sass compilation errors without killing the process` verifies that the process can handle another compilation after a stylesheet error.

`start()` wraps startup and `processFactory` failures in `ProtocolException`. The factory must return a `Symfony\Component\Process\Process`.

## Coding conventions

**Mago** checks `src/`, `tests/`, and `benchmark.php`. `mago.toml` specifies PSR-12, a print width of 120, single quotes, and alignment of consecutive assignments. Rector checks `src/` at level 10 for `withTypeCoverageLevel`, `withDeadCodeLevel`, `withCodeQualityLevel`, and `withCodingStyleLevel`. `ClassPropertyAssignToConstructorPromotionRector` is disabled.

- Align consecutive assignments on `=`.
- Put a space after `!`, as in `! $value`.
- Use single quotes where no escaping is needed.
- Order declarations by visibility as `public` → `protected` → `private`. Apply the order separately to properties and methods.
- Call global functions without qualification in `src/` and omit `use function` imports, in line with Mago and Rector output.
- Prefer modern syntax such as enums, readonly classes, and first-class callables. Write promoted properties explicitly.

## Testing notes

The suite uses Pest without a shared `Pest.php` or base `TestCase`. Define helpers in the test files alongside the tests that use them.

- Maintain 100% coverage. Include tests in the same commit as new code.
- In source map tests, use HTTPS URLs for virtual sources, such as `https://example.test/virtual/input.scss`. On Windows, Dart Sass adds the current drive letter to `file:` URLs that omit it.
- `withEmbeddedOutput()` in `tests/Unit/EmbeddedCompilerTest.php` runs `php -r` through `Symfony\Component\Process\Process` to replay prepared protocol bytes. It injects `process`, `input`, `ownsProcess`, and `maxRetries` through reflection. `start()` uses the running test process. Separate tests call `handshake()` directly. Use this helper to test protocol edge cases.
- `EmbeddedCompilerLifecycleTest` and `EmbeddedCompilerCoverageTest` cover transport recovery. `EmbeddedCompilerCoverageTest` also checks two startup failures, one where `processFactory` throws and one where it returns an object of the wrong type.
- Tests that run native Dart Sass require a populated `bin/`. `CompilerFeatureTest` uses `nativeSassIsAvailableForTests()` and `CompilerContractTest` uses `contractNativeSassIsAvailable()`. `benchmarkNativeSassIsAvailable()` skips the benchmark scenario if the binary is unavailable. The native compilation tests in `EmbeddedCompilerTest` require the binary to pass.
- `Plugin::createTarProcess()` and `createLinuxFixtureArchive()` in `PluginIntegrationTest` give system `tar` a relative archive path and set its working directory through `cwd`. Keep this form for Windows. GNU tar from Git Bash treats an absolute drive-letter path passed to `-f` as a remote location, and the system bsdtar does not support `--force-local`.

### sass-spec checks

`SpecTest` registers tests when `RUN_SASS_SPEC` is enabled and the suite directory exists. The default directory is `spec/`, and `SASS_SPEC_DIR` can override it. The entire suite reuses one `EmbeddedCompiler` instance.

- `specTreeDir()` extracts HRX archives and copies loose files into one temporary tree. The test runner adds the tree root to `loadPaths` so imports across archives resolve.
- The runner checks CSS and any diagnostic expectations. It compares `warning` with the `formatted` field of log events. It compares a nonempty `error` file with the warnings and compilation error message. An empty `error` file requires a Sass compilation failure without checking its text. Protocol errors fail the test.
- `normalizeStackPaths()` makes diagnostic paths relative to the input file's directory. `normalizeDiagnostic()` normalizes code frame borders and path prefixes in `DEBUG` lines. Cases with a `warning` or `error` file use `verbose: true` so Dart Sass emits repeated warnings in full.
- `parseSpecFile()` skips cases marked `:todo:`, cases without an expectation the runner can check, and inputs filtered by `isProblematicInput()`. By default, `scripts/update-spec.php` downloads a pinned revision and marks known incompatible cases. Use `composer update-spec -- <ref>` to select another revision.

Before running the suite, install the selected Dart Sass version with `composer install-binary` and download a compatible revision with `composer update-spec`.

## Additional notes

- `Plugin::getSassVersion()` reads the `SASS_VERSION` environment variable. If the variable is unset, the plugin reads the same key from `.env` next to the root project's `composer.json`. If the selected value is absent or empty, the plugin uses Dart Sass `2.2.0`. Specify an exact release version, such as `SASS_VERSION=2.2.0`. After changing the version, run `composer install` in the root project or `composer install-binary` in this repository. The plugin downloads the selected release archive and reuses an installed binary when its version matches. The handshake checks compatibility with the embedded protocol major version.
- In both compilers, `compileFileAndSave()` compares the modification times of the input file and output CSS. A change to an imported file alone does not trigger recompilation. `EmbeddedCompiler` does not currently use `CompileResponse.loaded_urls` to track dependencies. [`CompileResponse` schema](https://github.com/sass/sass/blob/main/spec/embedded_sass.proto)
- `benchmark.php` compares `Compiler`, `EmbeddedCompiler`, and `scssphp/scssphp` on string and file inputs. In `cold` mode, it creates an instance for each operation. In `warm` mode, it reuses one instance throughout the scenario.
