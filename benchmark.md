# Compiler benchmark

## Environment

- **Generated at**: 2026-12-16T16:59:46+05:00
- **OS**: Windows 11 25H2 (Build 10.0.26200.10251)
- **PHP version**: 8.5.13
- **Dart Sass version**: 1.109.0
- **scssphp version**: v2.1.0
- **Measured runs**: 5
- **Warmup runs**: 1
- **Operations per measured run**: 2
- **Timed operations per scenario**: 10
- **Memory metric**: PHP peak-memory delta; native child-process memory is not included

## Fixtures

| Profile | SCSS size (KB) | SHA-256 |
|---|---:|---|
| small | 34.06 | `8b7d1280791c70642891a591c8168b2f11dbee180585bacd3e08da22d9c10aba` |
| medium | 129.76 | `ec6811af8bd6ce616c1800399bd2e1930283362e43a65d6d7b14dddb20fd1134` |
| large | 579.59 | `8654e0756e7ce06b348c72ac3b2f348ceb1a7a10cbcde3fd33815f3662262711` |

## Results

Each sample is one compilation operation. The median averages the two middle samples for an even sample count. p95 uses nearest rank (ceil(0.95 × sample count)).

| Profile | Input | Mode | Compiler | Mean (ms/op) | Median (ms/op) | p95 (ms/op) | Compilations/s | CSS (KB) | PHP memory (MB) |
|---|---|---|---|---:|---:|---:|---:|---:|---:|
| small | string | cold | CLI Compiler | 226.452 | 225.829 | 236.616 | 4.42 | 45.38 | 0.15 |
| small | string | cold | EmbeddedCompiler | 172.098 | 170.139 | 205.025 | 5.81 | 45.38 | 0.42 |
| small | string | cold | scssphp/scssphp | 71.035 | 71.415 | 74.067 | 14.08 | 36.13 | 4.75 |
| small | string | warm | CLI Compiler | 222.818 | 221.957 | 230.265 | 4.49 | 45.38 | 0.15 |
| small | string | warm | EmbeddedCompiler | 10.326 | 7.598 | 27.741 | 96.85 | 45.38 | 0.40 |
| small | string | warm | scssphp/scssphp | 71.568 | 71.068 | 78.394 | 13.97 | 36.13 | 4.75 |
| small | file | cold | CLI Compiler | 205.842 | 205.969 | 211.822 | 4.86 | 45.38 | 0.15 |
| small | file | cold | EmbeddedCompiler | 182.614 | 182.919 | 219.810 | 5.48 | 45.38 | 0.28 |
| small | file | cold | scssphp/scssphp | 79.887 | 75.928 | 98.026 | 12.52 | 36.13 | 4.83 |
| small | file | warm | CLI Compiler | 204.765 | 205.802 | 212.183 | 4.88 | 45.38 | 0.15 |
| small | file | warm | EmbeddedCompiler | 10.946 | 9.850 | 20.344 | 91.36 | 45.38 | 0.30 |
| small | file | warm | scssphp/scssphp | 85.045 | 83.928 | 94.479 | 11.76 | 36.13 | 4.83 |
| medium | string | cold | CLI Compiler | 231.060 | 233.278 | 234.397 | 4.33 | 155.90 | 0.47 |
| medium | string | cold | EmbeddedCompiler | 247.521 | 242.766 | 298.187 | 4.04 | 155.90 | 1.33 |
| medium | string | cold | scssphp/scssphp | 321.998 | 306.832 | 452.601 | 3.11 | 122.59 | 16.52 |
| medium | string | warm | CLI Compiler | 220.965 | 220.368 | 234.659 | 4.53 | 155.90 | 0.47 |
| medium | string | warm | EmbeddedCompiler | 37.607 | 31.930 | 47.506 | 26.59 | 155.90 | 1.32 |
| medium | string | warm | scssphp/scssphp | 281.669 | 278.208 | 344.413 | 3.55 | 122.59 | 19.12 |
| medium | file | cold | CLI Compiler | 203.702 | 204.428 | 205.480 | 4.91 | 155.90 | 0.47 |
| medium | file | cold | EmbeddedCompiler | 221.888 | 220.752 | 236.112 | 4.51 | 155.90 | 0.82 |
| medium | file | cold | scssphp/scssphp | 296.371 | 298.617 | 332.757 | 3.37 | 122.59 | 16.07 |
| medium | file | warm | CLI Compiler | 205.231 | 204.279 | 214.178 | 4.87 | 155.90 | 0.47 |
| medium | file | warm | EmbeddedCompiler | 48.716 | 47.415 | 72.752 | 20.53 | 155.90 | 0.94 |
| medium | file | warm | scssphp/scssphp | 267.473 | 262.605 | 324.029 | 3.74 | 122.59 | 16.07 |
| large | string | cold | CLI Compiler | 226.777 | 226.129 | 234.266 | 4.41 | 670.72 | 1.98 |
| large | string | cold | EmbeddedCompiler | 314.984 | 308.732 | 370.598 | 3.17 | 670.72 | 5.59 |
| large | string | cold | scssphp/scssphp | 1240.815 | 1227.282 | 1322.224 | 0.81 | 527.62 | 65.94 |
| large | string | warm | CLI Compiler | 251.963 | 235.306 | 445.456 | 3.97 | 670.72 | 1.98 |
| large | string | warm | EmbeddedCompiler | 199.705 | 195.966 | 239.925 | 5.01 | 670.72 | 4.33 |
| large | string | warm | scssphp/scssphp | 1729.249 | 1744.064 | 1963.939 | 0.58 | 527.62 | 65.93 |
| large | file | cold | CLI Compiler | 411.139 | 409.271 | 420.534 | 2.43 | 670.72 | 1.98 |
| large | file | cold | EmbeddedCompiler | 339.372 | 336.153 | 369.910 | 2.95 | 670.72 | 3.33 |
| large | file | cold | scssphp/scssphp | 1399.963 | 1365.021 | 1612.240 | 0.71 | 527.62 | 66.29 |
| large | file | warm | CLI Compiler | 203.242 | 203.962 | 205.340 | 4.92 | 670.72 | 1.98 |
| large | file | warm | EmbeddedCompiler | 165.836 | 164.246 | 188.283 | 6.03 | 670.72 | 2.63 |
| large | file | warm | scssphp/scssphp | 1365.471 | 1375.230 | 1500.224 | 0.73 | 527.62 | 66.29 |

Cold mode creates and closes a compiler for every operation. Warm mode reuses one compiler instance for the complete scenario.
CSS stability and size are checked after each timed operation.
