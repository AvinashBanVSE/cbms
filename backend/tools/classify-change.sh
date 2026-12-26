#!/usr/bin/env bash
set -euo pipefail

# This classifier is reporting-only. It never authorizes a reduced gate.
# Unknown, malformed or unresolvable input is intentionally engineering_or_uncertain.
if [[ $# -ne 2 ]]; then
    printf '%s\n' 'engineering_or_uncertain (base and head revisions are required)'
    exit 0
fi

base=$1
head=$2

if ! git rev-parse --verify "$base^{commit}" >/dev/null 2>&1 \
    || ! git rev-parse --verify "$head^{commit}" >/dev/null 2>&1; then
    printf '%s\n' 'engineering_or_uncertain (revision could not be resolved)'
    exit 0
fi

mapfile -t changed < <(git diff --name-only --diff-filter=ACDMRTUXB "$base" "$head")
if ((${#changed[@]} == 0)); then
    printf '%s\n' 'engineering_or_uncertain (no changed files were identified)'
    exit 0
fi

for path in "${changed[@]}"; do
    if [[ "$path" != "Documentation/Development/Backlog/authorization-development-backlog.md" ]]; then
        printf '%s\n' "engineering_or_uncertain (engineering-affecting or unclassified path: $path)"
        exit 0
    fi
done

printf '%s\n' 'administrative_evidence_only (sole Status Register evidence path changed)'
