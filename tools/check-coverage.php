<?php

declare(strict_types=1);

$path = $argv[1] ?? 'build/coverage/clover.xml';
$minimum = isset($argv[2]) ? (float) $argv[2] : 95.0;

if (! is_file($path)) {
    fwrite(STDERR, sprintf("Coverage report not found: %s\n", $path));
    exit(1);
}

$xml = simplexml_load_file($path);

if ($xml === false) {
    fwrite(STDERR, sprintf("Could not parse coverage report: %s\n", $path));
    exit(1);
}

$metrics = $xml->project->metrics;

if ($metrics === null) {
    fwrite(STDERR, "Coverage report has no project metrics.\n");
    exit(1);
}

$statements = (int) $metrics['statements'];
$covered = (int) $metrics['coveredstatements'];

if ($statements === 0) {
    fwrite(STDERR, "Coverage report contains no statements.\n");
    exit(1);
}

$percent = ($covered / $statements) * 100;

printf("Line coverage: %.2f%% (%d/%d), minimum %.2f%%\n", $percent, $covered, $statements, $minimum);

if ($percent + 0.00001 < $minimum) {
    fwrite(STDERR, sprintf("FAIL: line coverage %.2f%% is below the enforced minimum %.2f%%.\n", $percent, $minimum));
    exit(1);
}

echo "PASS: line coverage threshold met.\n";
