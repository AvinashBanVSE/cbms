<?php

declare(strict_types=1);

/**
 * Validate the machine-readable requirement matrix embedded in the sole
 * Development Status Register. It reports provisional denominators honestly;
 * it never turns missing inventory into completion.
 */
$register = dirname(__DIR__, 2).'/Documentation/Development/Backlog/authorization-development-backlog.md';
$contents = file_get_contents($register);
if ($contents === false) {
    fwrite(STDERR, "Status Register could not be read.\n");
    exit(2);
}

$pattern = '/<!-- BEGIN CBMS_REQUIREMENT_MATRIX -->\s*```json\s*(.*?)\s*```\s*<!-- END CBMS_REQUIREMENT_MATRIX -->/s';
if (preg_match($pattern, $contents, $matches) !== 1) {
    fwrite(STDERR, "Requirement matrix block is missing from the sole Status Register.\n");
    exit(2);
}

try {
    /** @var array{version:int, inventory_status:string, packages:list<array<string,mixed>>} $matrix */
    $matrix = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $exception) {
    fwrite(STDERR, "Requirement matrix JSON is invalid: {$exception->getMessage()}\n");
    exit(2);
}

$requiredPackages = [
    'GF-04D', 'GF-05A', 'GF-05B', 'GF-05C', 'GF-06A', 'GF-06B', 'GF-06C', 'GF-06D',
    'GF-06E', 'GF-07A', 'GF-07B', 'GF-07C', 'GF-07D', 'GF-07E', 'GF-07F',
];
$implementationStates = ['NOT STARTED', 'IN PROGRESS', 'PARTIAL', 'IMPLEMENTED'];
$verificationStates = ['NOT VERIFIED', 'PARTIALLY VERIFIED', 'VERIFIED', 'FAILED'];
$acceptanceStates = ['PENDING', 'ACCEPTED', 'REJECTED'];
$inventoryStates = ['VALIDATED', 'PROVISIONAL'];
$requiredFields = [
    'id', 'source', 'package', 'outcome', 'implementation', 'verification', 'acceptance',
    'source_refs', 'test_refs', 'integration', 'publication_ci', 'remaining', 'dependency',
    'independent_acceptance', 'closure_criteria',
];
$repositoryRoot = dirname(__DIR__, 2);

$fail = static function (string $message): never {
    fwrite(STDERR, $message."\n");
    exit(2);
};

$referencePath = static function (mixed $reference): ?string {
    if (! is_string($reference) || trim($reference) === '') {
        return null;
    }

    $path = trim($reference);
    $path = preg_split('/\s+§/u', $path, 2)[0] ?? $path;
    $path = preg_split('/::|#/u', $path, 2)[0] ?? $path;
    if (preg_match('/^(.*\.(?:md|php|sh|json|yml|yaml|xml))(?:\s.*)?$/u', $path, $matches) === 1) {
        $path = $matches[1];
    }

    return trim($path) === '' ? null : trim($path);
};

if (($matrix['version'] ?? null) !== 1 || ! in_array($matrix['inventory_status'] ?? null, $inventoryStates, true)) {
    $fail('Requirement matrix version or inventory status is invalid.');
}

$packages = $matrix['packages'] ?? null;
if (! is_array($packages)) {
    $fail('Requirement matrix packages must be an array.');
}

$seenPackages = [];
$seenRequirements = [];
$summary = [];
foreach ($packages as $package) {
    if (! is_array($package) || ! is_string($package['package'] ?? null)
        || ! in_array($package['package'], $requiredPackages, true)
        || isset($seenPackages[$package['package']])) {
        $fail('Requirement matrix contains an unknown or duplicate package.');
    }
    $packageName = $package['package'];
    $seenPackages[$packageName] = true;
    if (! in_array($package['inventory_status'] ?? null, $inventoryStates, true) || ! is_array($package['requirements'] ?? null)
        || $package['requirements'] === []) {
        $fail("{$packageName} has no valid requirement inventory.");
    }

    $counts = ['total' => 0, 'implemented' => 0, 'partial' => 0, 'verified' => 0, 'accepted' => 0];
    foreach ($package['requirements'] as $requirement) {
        if (! is_array($requirement)) {
            $fail("{$packageName} contains a malformed requirement row.");
        }
        foreach ($requiredFields as $field) {
            if (! array_key_exists($field, $requirement)) {
                $fail("{$packageName} requirement is missing {$field}.");
            }
        }
        $id = $requirement['id'];
        if (! is_string($id) || $id === '' || isset($seenRequirements[$id])) {
            $fail("{$packageName} contains an empty or duplicate requirement ID.");
        }
        $seenRequirements[$id] = true;
        if ($requirement['package'] !== $packageName
            || ! in_array($requirement['implementation'], $implementationStates, true)
            || ! in_array($requirement['verification'], $verificationStates, true)
            || ! in_array($requirement['acceptance'], $acceptanceStates, true)
            || ! is_array($requirement['source_refs']) || $requirement['source_refs'] === []
            || ! is_array($requirement['test_refs'])) {
            $fail("{$packageName} requirement {$id} has invalid ownership, status or references.");
        }
        foreach (['source_refs', 'test_refs'] as $referenceField) {
            foreach ($requirement[$referenceField] as $reference) {
                $path = $referencePath($reference);
                if ($path === null || str_starts_with($path, '/') || preg_match('#(^|/)\.\.?(/|$)#', $path) === 1) {
                    $fail("{$packageName} requirement {$id} has an invalid {$referenceField} path.");
                }
                $absolutePath = realpath($repositoryRoot.'/'.$path);
                if ($absolutePath === false || ! str_starts_with($absolutePath, $repositoryRoot.'/')) {
                    $fail("{$packageName} requirement {$id} references a missing {$referenceField} file: {$path}.");
                }
            }
        }
        if ($requirement['verification'] === 'VERIFIED'
            && $requirement['implementation'] !== 'IMPLEMENTED') {
            $fail("{$packageName} requirement {$id} claims verification without implementation closure.");
        }
        if ($requirement['acceptance'] === 'ACCEPTED' && $requirement['independent_acceptance'] !== 'RECORDED') {
            $fail("{$packageName} requirement {$id} claims acceptance without recorded independent acceptance.");
        }
        if ($requirement['acceptance'] === 'ACCEPTED'
            && ($requirement['implementation'] !== 'IMPLEMENTED' || $requirement['verification'] !== 'VERIFIED')) {
            $fail("{$packageName} requirement {$id} claims acceptance before implementation and verification closure.");
        }
        $counts['total']++;
        $counts['implemented'] += $requirement['implementation'] === 'IMPLEMENTED' ? 1 : 0;
        $counts['partial'] += $requirement['implementation'] === 'PARTIAL' ? 1 : 0;
        $counts['verified'] += $requirement['verification'] === 'VERIFIED' ? 1 : 0;
        $counts['accepted'] += $requirement['acceptance'] === 'ACCEPTED' ? 1 : 0;
    }
    $summary[$packageName] = [$package['inventory_status'], $counts];
}

if (array_diff($requiredPackages, array_keys($seenPackages)) !== []) {
    $fail('Requirement matrix does not cover every authorized package.');
}

echo 'Requirement matrix: valid; '.count($seenRequirements).' rows across '.count($seenPackages)." packages.\n";
foreach ($requiredPackages as $package) {
    [$inventory, $counts] = $summary[$package];
    $progress = $inventory === 'VALIDATED'
        ? sprintf('implemented %d/%d, verified %d/%d, accepted %d/%d', $counts['implemented'], $counts['total'], $counts['verified'], $counts['total'], $counts['accepted'], $counts['total'])
        : sprintf('provisional denominator; observed rows %d, implemented %d, verified %d, accepted %d', $counts['total'], $counts['implemented'], $counts['verified'], $counts['accepted']);
    echo "{$package}: {$progress}\n";
}
