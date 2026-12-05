<?php

declare(strict_types=1);

const COVERAGE_THRESHOLD = 90.0;

$reportPath = $argv[1] ?? null;
$markerPath = $argv[2] ?? null;
if ($reportPath === null || ! is_file($reportPath) || ! is_readable($reportPath)) {
    fwrite(STDERR, "Coverage report is missing or unreadable.\n");
    exit(2);
}
if ($markerPath === null || ! is_file($markerPath) || trim((string) file_get_contents($markerPath)) !== hash_file('sha256', $reportPath)) {
    fwrite(STDERR, "Coverage report is not from the current test run.\n");
    exit(2);
}

$document = new DOMDocument;
$document->preserveWhiteSpace = false;
if (@$document->load($reportPath) !== true || $document->documentElement?->nodeName !== 'coverage') {
    fwrite(STDERR, "Coverage report is not valid Clover XML.\n");
    exit(2);
}

$files = $document->getElementsByTagName('file');
$totalLines = 0;
$coveredLines = 0;
$includedFiles = 0;

$sourceRoot = realpath(__DIR__.'/../app');
if ($sourceRoot === false) {
    fwrite(STDERR, "Application source directory is unavailable.\n");
    exit(2);
}

$expectedFiles = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sourceRoot, FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $sourceFile) {
    if ($sourceFile->isFile() && $sourceFile->getExtension() === 'php') {
        $expectedFiles[$sourceFile->getRealPath()] = true;
    }
}

$reportedFiles = [];
foreach ($files as $file) {
    $path = realpath((string) $file->getAttribute('name'));
    if ($path === false || ! isset($expectedFiles[$path])) {
        fwrite(STDERR, "Coverage report contains a file outside the application source scope.\n");
        exit(2);
    }
    if (isset($reportedFiles[$path])) {
        fwrite(STDERR, "Coverage report contains a duplicate application source file.\n");
        exit(2);
    }
    $reportedFiles[$path] = true;
    $includedFiles++;
    $lines = $file->getElementsByTagName('line');
    $reportedLines = [];

    foreach ($lines as $line) {
        if ($line->getAttribute('type') !== 'stmt') {
            continue;
        }

        $lineNumber = $line->getAttribute('num');
        $count = $line->getAttribute('count');
        if (! preg_match('/^[1-9][0-9]*$/', $lineNumber) || isset($reportedLines[$lineNumber])) {
            fwrite(STDERR, "Coverage report contains an invalid or duplicate executable line identifier.\n");
            exit(2);
        }
        if (! preg_match('/^[0-9]+$/', $count)) {
            fwrite(STDERR, "Coverage report contains an invalid executable line count.\n");
            exit(2);
        }
        $reportedLines[$lineNumber] = true;
        $totalLines++;
        if ((int) $count > 0) {
            $coveredLines++;
        }
    }
}

if ($includedFiles === 0 || $totalLines === 0 || count($reportedFiles) !== count($expectedFiles)) {
    fwrite(STDERR, "Coverage report does not contain every application source file with executable lines.\n");
    exit(2);
}

$percentage = ($coveredLines / $totalLines) * 100;
printf("Line coverage: %d/%d (%.2f%%), files: %d\n", $coveredLines, $totalLines, $percentage, $includedFiles);

if ($percentage < COVERAGE_THRESHOLD) {
    fwrite(STDERR, "Line coverage is below the 90% threshold.\n");
    exit(1);
}
