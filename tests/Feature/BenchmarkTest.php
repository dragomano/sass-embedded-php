<?php

declare(strict_types=1);

use Bugo\BenchmarkUtils\TimingStatistics;
use Symfony\Component\Process\Process;

require_once __DIR__ . '/../../benchmark.php';

it('runs the cold and warm benchmark matrix', function () {
    $root = dirname(__DIR__, 2);

    if (! benchmarkNativeSassIsAvailable($root)) {
        test()->markTestSkipped('Native Dart Sass binary is not available in this environment.');
    }

    $process = new Process([
        PHP_BINARY,
        $root . '/benchmark.php',
        '--runs=1',
        '--warmup=0',
        '--batch=2',
        '--profile=small',
        '--input=string',
        '--no-write',
    ], $root);

    $process->setTimeout(120);
    $process->run();

    expect($process->isSuccessful())
        ->toBeTrue($process->getErrorOutput() ?: $process->getOutput())
        ->and($process->getOutput())
        ->toContain(
            '- **Timed operations per scenario**: 2',
            'Each sample is one compilation operation.',
            '| Median (ms/op) | p95 (ms/op) |',
            '| small | string | cold | CLI Compiler |',
            '| small | string | cold | EmbeddedCompiler |',
            '| small | string | warm | EmbeddedCompiler |',
            '| small | string | warm | scssphp/scssphp |',
        );
});

it('records individual operations and releases cold compilers between calls', function (
    string $mode,
    array $expectedEvents,
) {
    $events = new ArrayObject();
    $result = benchmarkScenario(
        compilerName: 'test',
        factory: static fn() => new class($events) {
            public function __construct(
                private readonly ArrayObject $events,
            ) {
                $this->events[] = 'create';
            }

            public function compileString(string $code): string
            {
                $this->events[] = 'compile';

                return $code;
            }

            public function __destruct()
            {
                $this->events[] = 'release';
            }
        },
        scss: '.test {color: red}',
        file: '',
        profile: 'small',
        inputKind: 'string',
        mode: $mode,
        runs: 2,
        warmupRuns: 1,
        batchSize: 2,
    );

    expect($events->getArrayCopy())
        ->toBe($expectedEvents)
        ->and($result['samplesSeconds'])
        ->toHaveCount(4)
        ->and($result['statistics'])
        ->toBe(TimingStatistics::calculate($result['samplesSeconds']));
})->with([
    'cold' => ['cold', array_merge(...array_fill(0, 5, ['create', 'compile', 'release']))],
    'warm' => ['warm', ['create', 'compile', 'compile', 'compile', 'compile', 'compile', 'release']],
]);

it('checks CSS from intermediate operations within a batch', function () {
    expect(static fn() => benchmarkScenario(
        compilerName: 'test',
        factory: static fn() => new class {
            private int $calls = 0;

            public function compileString(string $code): string
            {
                return ++$this->calls === 3 ? 'different CSS' : $code;
            }
        },
        scss: '.test {color: red}',
        file: '',
        profile: 'small',
        inputKind: 'string',
        mode: 'warm',
        runs: 2,
        warmupRuns: 0,
        batchSize: 2,
    ))
        ->toThrow(RuntimeException::class, 'test produced unstable benchmark output in run 2, operation 1.');
});

it('reports the median and p95 of individual operation durations', function () {
    $report = benchmarkReport(
        [[
            'profile'    => 'small',
            'input'      => 'string',
            'mode'       => 'warm',
            'compiler'   => 'test',
            'statistics' => TimingStatistics::calculate([0.001, 0.002, 0.008, 0.009]),
            'cssBytes'   => 0,
            'memory'     => 0,
        ]],
        [],
        2,
        0,
        2,
    );

    expect($report)->toContain(
        '- **Timed operations per scenario**: 4',
        '| small | string | warm | test | 5.000 | 5.000 | 9.000 | 200.00 |',
    );
});

function benchmarkNativeSassIsAvailable(string $root): bool
{
    if (PHP_OS_FAMILY === 'Windows') {
        return is_file($root . '/bin/sass.bat');
    }

    return is_file($root . '/bin/sass');
}
