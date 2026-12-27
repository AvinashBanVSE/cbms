<?php

declare(strict_types=1);

/**
 * Validate the machine-readable requirement matrix embedded in the sole
 * Development Status Register. It reports provisional denominators honestly;
 * it never turns missing inventory into completion.
 */
$register = dirname(__DIR__, 2).'/Documentation/Development/Backlog/authorization-development-backlog.md';
$arguments = array_slice($argv, 1);
$jsonOutput = in_array('--json', $arguments, true);
if (array_diff($arguments, ['--json']) !== []) {
    fwrite(STDERR, "Usage: php tools/validate-requirement-matrix.php [--json]\n");
    exit(2);
}

$contents = file_get_contents($register);
if ($contents === false) {
    fwrite(STDERR, "Status Register could not be read.\n");
    exit(2);
}

$beginMarker = '<!-- BEGIN CBMS_REQUIREMENT_MATRIX -->';
$endMarker = '<!-- END CBMS_REQUIREMENT_MATRIX -->';
$beginOffset = strpos($contents, $beginMarker);
$jsonFence = $beginOffset === false ? false : strpos($contents, '```json', $beginOffset + strlen($beginMarker));
$jsonStart = $jsonFence === false ? false : $jsonFence + strlen('```json');
$jsonEnd = $jsonStart === false ? false : strpos($contents, '```', $jsonStart);
$endOffset = $jsonEnd === false ? false : strpos($contents, $endMarker, $jsonEnd + 3);
if ($beginOffset === false || $jsonStart === false || $jsonEnd === false || $endOffset === false) {
    fwrite(STDERR, "Requirement matrix block is missing from the sole Status Register.\n");
    exit(2);
}

try {
    /** @var array{version:int, inventory_status:string, packages:list<array<string,mixed>>} $matrix */
    $matrix = json_decode(trim(substr($contents, $jsonStart, $jsonEnd - $jsonStart)), true, 512, JSON_THROW_ON_ERROR);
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

$foundationMap = $repositoryRoot.'/Documentation/Development/Architecture/CBMS-Foundation-Requirement-Map.md';
$foundationRequirementIds = [];
$foundationClauseLocators = [];
if (is_readable($foundationMap)) {
    foreach (file($foundationMap, FILE_IGNORE_NEW_LINES) as $lineNumber => $line) {
        if (trim($line) === '' || ! str_starts_with($line, '|') || substr_count($line, '|') < 4 || str_contains($line, 'Canonical source')) {
            continue;
        }
        $columns = array_map('trim', explode('|', trim($line, '|')));
        if (count($columns) < 4) {
            continue;
        }
        // Stable IDs can be declared in the canonical scope, outcome or
        // verification column. Inspect the complete Foundation row so the
        // forward-coverage check cannot silently miss a binding that is
        // already authoritative in this map.
        $scope = implode(' | ', $columns);
        $deliveryPackages = preg_split('/\s*,\s*/u', $columns[2]) ?: [];
        $deliveryPackages = array_map(static function (string $package): string {
            $package = trim($package);

            return preg_match('/^0[4-7][A-F]$/', $package) === 1 ? 'GF-'.$package : $package;
        }, $deliveryPackages);
        if (! array_intersect($requiredPackages, $deliveryPackages)) {
            continue;
        }

        $lineRequirementIds = [];
        $prefix = null;
        if (preg_match_all('/\b(?:(?<explicit>[A-Z][A-Z0-9]{1,8})\.)?(?<type>[RS])(?<start>\d{1,3})(?:–(?<end>(?:[RS])?\d{1,3}))?/u', $scope, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $explicit = $match['explicit'] ?? '';
                if ($explicit !== '') {
                    $prefix = $explicit;
                }
                if ($prefix === null) {
                    continue;
                }
                $start = (int) $match['start'];
                $endValue = $match['end'] ?? '';
                $end = $endValue === '' ? $start : (int) preg_replace('/^[RS]/', '', $endValue);
                for ($number = $start; $number <= $end; $number++) {
                    $id = $prefix.'.'.$match['type'].str_pad((string) $number, 3, '0', STR_PAD_LEFT);
                    $foundationRequirementIds[$id] = true;
                    $lineRequirementIds[$id] = true;
                }
            }
        }
        if (preg_match_all('/\b(AR-)(\d{1,3})(?:–\2?([0-9]{1,3}))?/u', $scope, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $start = (int) $match[2];
                $endValue = $match[3] ?? '';
                $end = $endValue === '' ? $start : (int) $endValue;
                for ($number = $start; $number <= $end; $number++) {
                    $id = $match[1].str_pad((string) $number, strlen($match[2]), '0', STR_PAD_LEFT);
                    $foundationRequirementIds[$id] = true;
                    $lineRequirementIds[$id] = true;
                }
            }
        }
        if ($lineRequirementIds === []) {
            $foundationClauseLocators['FOUNDATION.ROW.'.($lineNumber + 1)] = true;
        }
    }
}
$group12Document = $repositoryRoot.'/Documentation/Normative/Groups-01-14/12-Notification-and-Communication-Architecture.md';
$group12LocatorIds = [];
$group12ScenarioIds = [];
if (is_readable($group12Document)) {
    foreach (file($group12Document, FILE_IGNORE_NEW_LINES) as $line) {
        if (preg_match('/^\|\s*(G12\.[A-Z]\d{3})\s*\|/u', $line, $matches) === 1) {
            $group12LocatorIds[$matches[1]] = true;
        }
        if (preg_match('/^\|\s*([LI]\d{2})\s*\|/u', $line, $matches) === 1) {
            $group12ScenarioIds['G12.'.$matches[1]] = $matches[1];
        }
    }
}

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
$packageReports = [];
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
    $packageReports[] = [
        'package' => $packageName,
        'inventory_status' => $package['inventory_status'],
        'total' => $counts['total'],
        'not_started' => count(array_filter($package['requirements'], static fn (array $requirement): bool => $requirement['implementation'] === 'NOT STARTED')),
        'in_progress' => count(array_filter($package['requirements'], static fn (array $requirement): bool => $requirement['implementation'] === 'IN PROGRESS')),
        'partial' => $counts['partial'],
        'implemented' => $counts['implemented'],
        'verified' => $counts['verified'],
        'accepted' => $counts['accepted'],
        // Percentages are deliberately unavailable while the denominator is
        // provisional. This prevents observed-row counts from being reported
        // as semantic completion.
        'implementation_percentage' => $package['inventory_status'] === 'VALIDATED'
            ? round($counts['implemented'] / $counts['total'] * 100, 2) : null,
        'verification_percentage' => $package['inventory_status'] === 'VALIDATED'
            ? round($counts['verified'] / $counts['total'] * 100, 2) : null,
        'acceptance_percentage' => $package['inventory_status'] === 'VALIDATED'
            ? round($counts['accepted'] / $counts['total'] * 100, 2) : null,
        'percentage_status' => $package['inventory_status'] === 'VALIDATED'
            ? 'VALIDATED_DENOMINATOR' : 'PROVISIONAL_DENOMINATOR',
    ];
}

if (array_diff($requiredPackages, array_keys($seenPackages)) !== []) {
    $fail('Requirement matrix does not cover every authorized package.');
}

$missingFoundationRequirements = array_values(array_diff(array_keys($foundationRequirementIds), array_keys($seenRequirements)));
if ($missingFoundationRequirements !== []) {
    $sample = implode(', ', array_slice($missingFoundationRequirements, 0, 12));
    $fail('Requirement matrix is missing Foundation Map stable IDs: '.$sample.(count($missingFoundationRequirements) > 12 ? ', ...' : ''));
}
$missingFoundationClauses = array_values(array_diff(array_keys($foundationClauseLocators), array_keys($seenRequirements)));
if ($missingFoundationClauses !== []) {
    $sample = implode(', ', array_slice($missingFoundationClauses, 0, 12));
    $fail('Requirement matrix is missing Foundation Map clause locators: '.$sample.(count($missingFoundationClauses) > 12 ? ', ...' : ''));
}
$missingGroup12Locators = array_values(array_diff(array_keys($group12LocatorIds), array_keys($seenRequirements)));
if ($missingGroup12Locators !== []) {
    $sample = implode(', ', array_slice($missingGroup12Locators, 0, 12));
    $fail('Requirement matrix is missing current Group 12 verification locators: '.$sample.(count($missingGroup12Locators) > 12 ? ', ...' : ''));
}
$missingGroup12Scenarios = array_values(array_diff(array_keys($group12ScenarioIds), array_keys($seenRequirements)));
if ($missingGroup12Scenarios !== []) {
    $sample = implode(', ', array_slice($missingGroup12Scenarios, 0, 12));
    $fail('Requirement matrix is missing Group 12 supplementary/integrated scenarios: '.$sample.(count($missingGroup12Scenarios) > 12 ? ', ...' : ''));
}

// Every row must point back to an authoritative requirement identity.  The
// Foundation Map is the canonical allocation source; ROADMAP rows preserve a
// package-level roadmap obligation and CLAUSE rows preserve a named
// authoritative clause group.  A free-form matrix-only identifier would make
// reverse traceability impossible to review.
$canonicalFoundationIds = array_fill_keys(array_keys($foundationRequirementIds), true)
    + array_fill_keys(array_keys($foundationClauseLocators), true);
$normativeIdBindings = ['checked' => 0, 'bound' => 0];
$group12LocatorBindings = ['checked' => 0, 'bound' => 0];
$group12ScenarioBindings = ['checked' => 0, 'bound' => 0];
foreach ($packages as $package) {
    foreach ($package['requirements'] as $requirement) {
        $id = $requirement['id'];
        $sourcePaths = array_map($referencePath, $requirement['source_refs']);
        if (is_string($id) && preg_match('/^[A-Z][A-Z0-9]{1,8}\.[RS]\d{3}$/u', $id) === 1) {
            $normativeIdBindings['checked']++;
            $normativePaths = array_values(array_filter(
                $sourcePaths,
                static fn (?string $path): bool => $path !== null && str_starts_with($path, 'Documentation/Normative/'),
            ));
            if ($normativePaths === []) {
                $fail("{$package['package']} requirement {$id} has no direct normative source binding.");
            }
            $pattern = '/(?<![A-Z0-9])'.preg_quote($id, '/').'(?![A-Z0-9])/u';
            $bound = false;
            foreach ($normativePaths as $path) {
                $normativeSource = file_get_contents($repositoryRoot.'/'.$path);
                if ($normativeSource !== false && preg_match($pattern, $normativeSource) === 1) {
                    $bound = true;
                    break;
                }
            }
            if (! $bound) {
                $fail("{$package['package']} requirement {$id} is not present in any direct normative source binding.");
            }
            $normativeIdBindings['bound']++;
        }
        $isGroup12Locator = is_string($id) && isset($group12LocatorIds[$id]);
        if ($isGroup12Locator) {
            $group12LocatorBindings['checked']++;
            if (! in_array(
                'Documentation/Normative/Groups-01-14/12-Notification-and-Communication-Architecture.md',
                $sourcePaths,
                true,
            )) {
                $fail("{$package['package']} requirement {$id} is not bound to the current Group 12 specification.");
            }
            $pattern = '/(?<![A-Z0-9])'.preg_quote($id, '/').'(?![A-Z0-9])/u';
            $group12Source = file_get_contents($group12Document);
            if ($group12Source === false || preg_match($pattern, $group12Source) !== 1) {
                $fail("{$package['package']} requirement {$id} is not present in the current Group 12 specification.");
            }
            $group12LocatorBindings['bound']++;
        }
        $isGroup12Scenario = is_string($id) && isset($group12ScenarioIds[$id]);
        if ($isGroup12Scenario) {
            $group12ScenarioBindings['checked']++;
            if (! in_array(
                'Documentation/Normative/Groups-01-14/12-Notification-and-Communication-Architecture.md',
                $sourcePaths,
                true,
            )) {
                $fail("{$package['package']} requirement {$id} is not bound to the current Group 12 specification.");
            }
            $pattern = '/^\|\s*'.preg_quote($group12ScenarioIds[$id], '/').'\s*\|/mu';
            $group12Source = file_get_contents($group12Document);
            if ($group12Source === false || preg_match($pattern, $group12Source) !== 1) {
                $fail("{$package['package']} requirement {$id} is not present in the current Group 12 scenario tables.");
            }
            $group12ScenarioBindings['bound']++;
        }
        $isRoadmap = is_string($id) && str_starts_with($id, 'ROADMAP.');
        $isClause = is_string($id) && str_starts_with($id, 'CLAUSE.');
        if (! isset($canonicalFoundationIds[$id]) && ! $isRoadmap && ! $isClause && ! $isGroup12Locator && ! $isGroup12Scenario) {
            $fail("{$package['package']} requirement {$id} has no canonical Foundation, Roadmap or clause identity.");
        }
        if (isset($canonicalFoundationIds[$id]) && ! in_array(
            'Documentation/Development/Architecture/CBMS-Foundation-Requirement-Map.md',
            $sourcePaths,
            true,
        )) {
            $fail("{$package['package']} requirement {$id} is not bound to the Foundation Requirement Map.");
        }
        if ($isRoadmap && ! in_array(
            'Documentation/Development/Architecture/CBMS-Greenfield-Development-Roadmap.md',
            $sourcePaths,
            true,
        )) {
            $fail("{$package['package']} requirement {$id} is not bound to the Greenfield Roadmap.");
        }
        if ($isClause && ! in_array(
            'Documentation/Development/Architecture/CBMS-Foundation-Requirement-Map.md',
            $sourcePaths,
            true,
        )) {
            $fail("{$package['package']} requirement {$id} is not bound to the Foundation Requirement Map.");
        }
        if ($requirement['implementation'] === 'IMPLEMENTED' && $requirement['test_refs'] === []) {
            $fail("{$package['package']} requirement {$id} claims implementation without test references.");
        }
        if ($requirement['verification'] === 'VERIFIED'
            && ($requirement['test_refs'] === [] || str_contains($requirement['publication_ci'], 'No requirement-specific'))) {
            $fail("{$package['package']} requirement {$id} claims verification without test and publication evidence.");
        }
        if ($requirement['implementation'] === 'NOT STARTED'
            && in_array($requirement['verification'], ['PARTIALLY VERIFIED', 'VERIFIED'], true)) {
            $fail("{$package['package']} requirement {$id} claims verification before implementation.");
        }
    }
}

if ($jsonOutput) {
    echo json_encode([
        'status' => 'valid',
        'matrix_version' => $matrix['version'],
        'inventory_status' => $matrix['inventory_status'],
        'total_rows' => count($seenRequirements),
        'package_count' => count($seenPackages),
        'foundation_map' => [
            'stable_ids' => count($foundationRequirementIds),
            'clause_locators' => count($foundationClauseLocators),
        ],
        'normative_id_bindings' => $normativeIdBindings,
        'group12_locator_bindings' => $group12LocatorBindings,
        'group12_scenario_bindings' => $group12ScenarioBindings,
        'packages' => $packageReports,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
}

echo 'Requirement matrix: valid; '.count($seenRequirements).' rows across '.count($seenPackages).' packages; Foundation Map coverage '.count($foundationRequirementIds).' stable IDs + '.count($foundationClauseLocators)." clause locators.\n";
echo 'Reverse traceability: every row has a canonical identity and authoritative source binding.\n';
echo 'Normative ID bindings: '.$normativeIdBindings['bound'].'/'.$normativeIdBindings['checked']." explicit IDs resolve to their direct normative source.\n";
echo 'Group 12 locator bindings: '.$group12LocatorBindings['bound'].'/'.$group12LocatorBindings['checked']." current verification locators resolve to the current specification.\n";
echo 'Group 12 scenario bindings: '.$group12ScenarioBindings['bound'].'/'.$group12ScenarioBindings['checked']." supplementary/integrated scenarios resolve to the current specification.\n";
foreach ($requiredPackages as $package) {
    [$inventory, $counts] = $summary[$package];
    $progress = $inventory === 'VALIDATED'
        ? sprintf('implemented %d/%d, verified %d/%d, accepted %d/%d', $counts['implemented'], $counts['total'], $counts['verified'], $counts['total'], $counts['accepted'], $counts['total'])
        : sprintf('provisional denominator; observed rows %d, implemented %d, verified %d, accepted %d', $counts['total'], $counts['implemented'], $counts['verified'], $counts['accepted']);
    echo "{$package}: {$progress}\n";
}
