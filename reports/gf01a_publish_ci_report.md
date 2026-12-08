# GF-01A Backend Publication and CI Report

Execution marker: `PM_GF01A_CI2_70554D716ED44C12`

## E1 — Credential store

- Owner-authorized credential was written to `/home/openhands/.git-credentials` in the approved HTTPS format.
- File mode: `600`.
- Non-secret verification found one `github.com` host entry.
- The credential is not included in this report, repository files, or command output.

## E2 — Non-interactive push verification

- Credential-free origin: `https://github.com/AvinashBanVSE/cbms.git`.
- `GIT_TERMINAL_PROMPT=0 git push --dry-run origin HEAD:refs/heads/development/backend`: **PASS**.
- Candidate HEAD: `2ee5d2733aaa0d25a34e54be963c1632713b700e`.
- GitHub API authentication returned HTTP 200; the token still did not grant the workflow scope required for this repository push.

## E3 — Publication

The authorized non-force initial push was attempted, but GitHub rejected it before creating the branch:

`refusing to allow a Personal Access Token to create or update workflow .github/workflows/backend.yml without workflow scope`

- `development/backend`: not created.
- `main`: unchanged at `1e48c05bec846122e2df3913f191bd7141103abd`.
- `docs/consolidated-final-documentation`: unchanged at `1e48c05bec846122e2df3913f191bd7141103abd`.
- Force push: not used.

## E4 — GitHub Actions

No workflow run exists because publication was rejected. Therefore there is no actual run ID, run commit SHA, job result, CI test result, or CI coverage result to report. The local candidate evidence remains 3 tests / 6 assertions and 4/4 lines (100%), but it is not remote CI evidence.

## E5 — Register and verdict

- The sole Status Register GF-01A row was updated with the actual candidate, dry-run result, rejection, unchanged protected refs, and blocked acceptance.
- Accepted revision: none.
- Defects resolved: none.
- Final verdict: **BLOCKED**.

### Unresolved blocker

An Owner-authorized GitHub credential with permission to create or update workflow files is required before publication and independent CI acceptance can proceed. The credential itself remains redacted everywhere.
