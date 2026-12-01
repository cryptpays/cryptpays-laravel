<?php

declare(strict_types=1);

const MINIMUM_COVERAGE = 90.0;

$reportPath = $argv[1] ?? dirname(__DIR__).'/build/coverage.xml';
$report = simplexml_load_file($reportPath);

if ($report === false || ! isset($report->project->metrics)) {
    throw new RuntimeException('The Clover coverage report is missing or invalid.');
}

/**
 * @param  list<string>  $suffixes
 * @return array{statements: int, covered: int}
 */
function metricsForFiles(SimpleXMLElement $report, array $suffixes): array
{
    $statements = 0;
    $covered = 0;
    $matched = [];

    foreach ($report->xpath('//file') ?: [] as $file) {
        $name = str_replace('\\', '/', (string) $file['name']);

        foreach ($suffixes as $suffix) {
            if (! str_ends_with($name, $suffix)) {
                continue;
            }

            $metrics = $file->metrics;
            $statements += (int) $metrics['statements'];
            $covered += (int) $metrics['coveredstatements'];
            $matched[$suffix] = true;
        }
    }

    $missing = array_values(array_diff($suffixes, array_keys($matched)));
    if ($missing !== []) {
        throw new RuntimeException('Coverage is missing for: '.implode(', ', $missing));
    }

    return ['statements' => $statements, 'covered' => $covered];
}

/** @param array{statements: int, covered: int} $metrics */
function assertThreshold(string $name, array $metrics): void
{
    $percentage = $metrics['statements'] === 0
        ? 100.0
        : ($metrics['covered'] / $metrics['statements']) * 100;

    printf(
        "%s: %.2f%% (%d/%d)\n",
        $name,
        $percentage,
        $metrics['covered'],
        $metrics['statements'],
    );

    if ($percentage < MINIMUM_COVERAGE) {
        throw new RuntimeException(sprintf(
            '%s coverage %.2f%% is below the required %.2f%%.',
            $name,
            $percentage,
            MINIMUM_COVERAGE,
        ));
    }
}

$projectMetrics = $report->project->metrics;
assertThreshold('Overall line', [
    'statements' => (int) $projectMetrics['statements'],
    'covered' => (int) $projectMetrics['coveredstatements'],
]);

$groups = [
    'Callback verification middleware and context' => [
        '/src/Callback/CallbackVerifierFactory.php',
        '/src/Callback/VerifiedCallbackContext.php',
        '/src/Http/Middleware/VerifyCryptPaysCallback.php',
    ],
    'Public-key cache and refresh' => [
        '/src/Callback/CachedCallbackPublicKeyProvider.php',
    ],
];

foreach ($groups as $name => $files) {
    assertThreshold($name, metricsForFiles($report, $files));
}
