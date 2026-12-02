<?php

/**
 * Fails when line coverage in a PHPUnit Clover report is below a minimum.
 *
 * Usage: php .github/scripts/check-coverage.php <clover.xml> <minimum percent>
 */

declare(strict_types=1);

if ($argc !== 3 || !is_numeric($argv[2])) {
    fwrite(STDERR, "Usage: php check-coverage.php <clover.xml> <minimum percent>\n");
    exit(2);
}

[, $file, $minimum] = $argv;
$minimum = (float) $minimum;

if (!is_file($file)) {
    fwrite(STDERR, "Coverage report not found: {$file}\n");
    exit(2);
}

$xml = simplexml_load_file($file);
$metrics = $xml === false ? null : $xml->project->metrics;

if ($metrics === null || !isset($metrics['statements'], $metrics['coveredstatements'])) {
    fwrite(STDERR, "No project metrics in {$file}\n");
    exit(2);
}

$lines = (int) $metrics['statements'];
$covered = (int) $metrics['coveredstatements'];
$percent = $lines === 0 ? 0.0 : $covered / $lines * 100;
$summary = sprintf('Line coverage: %.2f%% (%d of %d lines), minimum %.2f%%', $percent, $covered, $lines, $minimum);

if ($percent < $minimum) {
    echo "::error::{$summary}\n";
    exit(1);
}

echo "{$summary}\n";
