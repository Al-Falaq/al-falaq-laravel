# v0.1.0 release checklist

This is the gate record for the first release. No item is marked green without command output or explicit external confirmation. It is updated on the release branch before the tag; corrections after tagging become `v0.1.1`.

## Local gates

Recorded on `feat/m4-release` (PHP 8.4, Laravel 13.46.0, core v0.5.0), 2026-12-12:

| Gate | Command | Result |
|---|---|---|
| Dependency audit | `composer audit:deps` | Pass — advisory blocking left enabled |
| Manifest hygiene | `composer validate:strict` | Pass |
| Manifest hygiene | `composer normalize:check` | Pass |
| Manifest hygiene | `composer deps:analyse` | Pass |
| Style | `composer pint` | Pass |
| Static analysis | `composer stan` | Pass — PHPStan max + Larastan |
| Modernisation | `composer rector` | Pass — dry-run clean |
| Tests | `composer test` | Pass — 404 tests, 1343 assertions |
| Line coverage | `composer test:coverage && composer coverage:check` | Pass — 573/578 lines, **99.13%** (95% minimum) |
| Mutation score | `composer infection` | Pass — **96% MSI** (514/534 mutants killed, 95% minimum) |

`COMPOSER_PROCESS_TIMEOUT=1200 composer ci` runs every gate above in order and passed end to end. CI additionally covers PHP 8.2/Laravel 12 (`prefer-lowest`) and PHP 8.3–8.4/Laravel 13 (`prefer-stable`); the "main green" check in the tag sequence below is mandatory.

## API stability

```php
use AlFalaq\Laravel\Contracts\AlFalaqService;

$contract = AlFalaqService::class; // Exactly 16 staged methods; M4 changes no signature.
```

- The contract has exactly 16 methods (5 M1 + 4 M2 + 7 M3), locked by `GovernanceTest`.
- Five discovery aliases, unchanged; no new facade or alias in M4.
- No `AlFalaq\AlFalaq\*` class, no `Astro\` import, no Carbon in a core signature; no core file modified.
- `docs/api.md`, the contract, facade `@method` docblocks and the parity suite agree.

## Acceptance criteria (DESIGN §24)

| # | Criterion | Status |
|---|---|---|
| 1 | No file in `al-falaq/al-falaq` modified | Verified |
| 2 | No `AlFalaq\AlFalaq\*` class or `Astro\` import | Verified (boundary tests) |
| 3 | Wrapper results equal direct core calls | Verified (parity suite) |
| 4 | `composer require` registers provider and facades | Verified (discovery tests) |
| 5 | `vendor:publish` and `config:cache` work | Verified (config-cache tests) |
| 6 | Carbon used at the edge only | Verified (timezone tests) |
| 7 | `nextPrayer()` deterministic under fake clock | Verified (clock tests) |
| 8 | Caching opt-in, version-keyed, safely bypassed | Verified (cache tests) |
| 9 | Core exceptions/status/`toArray()` unchanged | Verified (parity + propagation tests) |
| 10 | Laravel 12/13 matrix, Pint, PHPStan max, strict validation green | Verified locally + CI matrix |
| 11 | Maintenance owner confirmed and §4 statement published | Verified — sign-off confirmed 2026-12-12; §4 published in README and DESIGN |
| 12 | DESIGN and README agree with shipped code | Verified at release commit |

## Maintainer sign-off

- **Owner:** al-falaq core team (DESIGN §23, §24.11; core P1.7 Definition of Ready).
- **Requirement:** an explicit confirmation that the core team approves the v0.1.0 release. Silence, inferred approval, or this checklist itself is not confirmation.
- **Status:** **CONFIRMED** — explicit approval for v0.1.0 given by the maintainer.
- **Confirmed by / channel / date:** repository maintainer, in response to the direct sign-off request in this OpenCode session, 2026-12-12. No approval was inferred from silence.

**Tag rule:** tag only with this status CONFIRMED and a green `main` run on the exact commit; never tag a red `main`.

## Tag sequence

1. Final release commit on `feat/m4-release` (README warning → v0.1.0 "approved for release" status; CHANGELOG date; §21/§22/§24.11 marked delivered) with `composer ci` green. Keep README/DESIGN/CHANGELOG wording at "approved" until step 5 completes — do not claim the tag exists before it is pushed.
2. Push the branch, open the PR, and wait for `gh pr checks --watch`; resolve every review thread.
3. Squash-merge, switch to `main`, pull.
4. Wait for the `main` workflow whose `headSha` equals `git rev-parse HEAD` and whose conclusion is `success`. `gh pr checks` alone is not sufficient — it checks the PR head, not the merge commit.
5. Only then: `git tag v0.1.0 && git push origin v0.1.0`. Do not move or delete the tag; ship fixes as `v0.1.1`.
