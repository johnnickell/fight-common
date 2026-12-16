# Testing and completion evidence

Features: write testable code first, then tests. Bugs: reproduce locally, capture useful evidence, add one meaningful failing regression test proving the defect, then repair it. Verify that the initial failure is the expected bug rather than broken test setup. Keep the regression test and add coverage for the finished behavior. If reproduction is blocked, report why; never fabricate a red result.

Require **100% Unit-only line coverage** of owned unit-testable production behavior. Report the source
denominator, covered/total executable lines, driver and exact justified exclusions; include unexecuted source.
Generated/vendor code and non-behavioral composition may have explicit, justified exclusions. Do not exclude
difficult behavior or simple DTOs to reach the number. Integration/Functional hits cannot fill Unit gaps.
Report branch coverage separately where available. Missing proof or a result below 100% is an unmet requirement,
not a pass. Preserve existing stronger gates; identify missing enforcement and its bounded correction honestly.
This guidance alone does not change the gate or establish a coverage result.

Choose collaborators according to what a test proves. A handler unit test may mock a specification. A specification may test against controlled repositories/services. Container integration may resolve them together with a mocked database boundary; label that as composition proof, not real database integration. Prefer real value objects, but do not reject a test arrangement merely because the reviewer prefers different mocks.

Cover failure paths and business effects, not only successful calls. Use project fixtures/builders, test naming, namespaces, and assertion conventions. Avoid tests that mirror implementation or mechanically inspect text.

## Test quality and suite balance

The current source denominator is all `src/` PHP files, with no source-file exclusions. Retain the
existing exact statement gate and required coverage metadata. Common already requires direct Unit
statement coverage; report the required line metric explicitly rather than silently renaming statements.

Test one behavior with clear setup, one execution and preferably one assertion. A few related assertions may
prove one outcome; do not split cohesive checks or hide them in a giant Boolean expression to satisfy a count.
Use the clearest helper: `self::assertSame(20, $total)` for an exact value, `self::assertTrue($allowed)` for a
Boolean. Expected values must come from the contract, not copied production output. Names and whitespace can
show Arrange/Act/Assert or Given/When/Then; redundant phase comments are unnecessary.

Immutable Commands, Events and Queries carry important contracts. Test meaningful assignment, defaults,
validation and transformations; do not discard them because they are small or repeatedly test PHP guarantees.
Look for tautological tests (assertions guaranteed by their own setup), duplicated scenarios and assertions
that would pass after the protected behavior broke. Before removing a test, identify its unique protection
and retain equivalent proof. Remove redundant comments while preserving required docblocks and useful reasons.

Review the suite against roughly **1000 Unit : 100 Integration : 10 Functional** expanded runnable cases,
including data-provider cases; report skipped cases separately. This is a review guide, not a quota or a
coverage ratio. Unit tests isolate behavior without real databases, filesystems, networks or processes;
Integration tests prove real boundaries; Functional tests cover critical journeys and smoke behavior.
Classify by actual behavior, not folder names. Record counts and measured runtime, use the cheapest boundary
that proves the contract, and explain risk-based or small-project exceptions. Never pad Unit counts, relabel
slow tests or delete unique security, concurrency or external-contract protection to meet the ratio.

Do not add tests proving that Deptrac, PHPStan, wrappers, build/planning tools or test infrastructure detect
seeded failures. Validate tooling directly with its owning command. Focused mutation analysis of application
code is allowed: it checks whether assertions detect changed behavior, not whether a quality tool works.
It is optional, not an automatic dependency installation or routine gate. Measure its runtime; surviving
mutants can be equivalent code or missing assertions and are not a test-deletion list.

## Gate boundaries

Use focused checks while iterating. Implementation and changes to build inputs require the complete canonical product gate before commit/PR: tests, exact coverage, style, static analysis, architecture checks, docs/planning validation, and frontend build/type checking as applicable. For documentation-only follow-ups, apply the evidence-reuse rule below. Hooks must succeed; never bypass them to claim a completed gate.

**Parser repairs:** Run the parser's own Unit tests with coverage. For `RulesParser`, use the selected checkout's
[prepared PHP tooling](../LOCAL_TOOLING.md#select-the-checkout). Change `rules-parser-focus` in both options for
each rerun so you inspect a fresh report:

```sh
./bin/phpunit tests/Application/Validation/RulesParserTest.php \
  --coverage-html var/reports/rules-parser-focus/html \
  --coverage-clover var/reports/rules-parser-focus/clover.xml
```

Open `html/Application/Validation/RulesParser.php.html` in that report directory. In a sibling worktree, look under
`output/reports/rules-parser-focus/` in the runtime directory reported by `./bin/runtime inspect`. Inspect the
changed executable lines and confirm a direct test calls the parser, declares `#[CoversClass(RulesParser::class)]`,
and asserts the changed behavior. For example, a validator test can pass with a padded label while the parser's
trim statement is still marked uncovered in the focused report. Add a parser test that passes a padded label and
asserts that the resulting error uses the trimmed label, then confirm the new report credits that test on the trim line.

A passing test run alone is not coverage evidence. If the report is missing, stale, unreadable, or cannot show
whether the direct test exercised the change, report that focused coverage could not be established and use
`./bin/build`. Run `./bin/build` on the final parser candidate even when the focused check succeeds: the report
only covers the selected tests and does not replace the exact direct Unit statement gate or the required
Unit-only line metric.

**Workflow:** `work` implements and establishes local verification; independent `review` assesses that content and evidence; independent [QA](QA.md) challenges the accepted behavior; authorized `land` records completion and publishes the PR. TASK `done` requires independent acceptance and satisfied required QA (or justified overall N/A), not a builder's successful gate alone. Work/review/QA do not require publication to obtain ordinary acceptance evidence. Commit, push and PR creation remain distinct permissions; work does not publish merely because it can commit locally.

**Implementation scope:** the builder must establish local pre-submit evidence: run the full gate for implementation/build-input changes, or retain a verified earlier full pass plus the targeted checks permitted below. Retain and report actual results. Hosted CI is not a builder or pre-publication review gate in either public or private repositories. Label it “not run before land” rather than implying a pass; do not scan runs, poll checks or fetch hosted logs merely to complete work or review. Reviewers first validate the builder's saved full-gate result against the reviewed content; a trustworthy receipt remains usable. Do not rerun gates merely to accumulate receipts. If evidence is missing, stale or contradictory, identify the exact gap and request the needed proof or run the canonical gate when necessary to establish acceptance. Focused checks to investigate a finding remain appropriate; review never applies repairs.

Preserve existing release tests and certification probes/checks; do not add new tests of packaging or the release process, whether in product suites, a separate release suite, or a renamed harness. Do not recreate a removed suite. The actual retained inventory is in the [project profile](../../../planning/agents/project-profile.md#retained-release-verification). Release qualification remains separate from product coverage/default builds and requires separate authority to run its owning command. Do not add tests for Markdown, wrapper/config text, generated files, or planning validators to product suites; validate them directly. A feature does not inherit a fake-SSH or long deployment rehearsal suite.

This boundary does not prohibit meaningful tests of Common's published runtime behavior, shipped coding standard, or reusable framework integrations: those are product capabilities. Preserve ADR 0004's versioned consumer ruleset contract and the project's exact direct-unit statement coverage gate. Do not weaken coverage or move product behavior out of its denominator to avoid proving it.

Surface warnings, notices, deprecations, and non-failing advisories. Fold easy relevant fixes into the current TASK; record larger issues and their impact. Do not quietly disable checks or suppress newly introduced failures. A passing local build is distinct from hosted CI, release certification, and production qualification. Unavailable, skipped, or unreadable hosted evidence is not a pass; follow the project's documented policy or obtain the missing decision.

## Local acceptance and hosted delivery

The builder must save a durable local gate receipt beside its complete build log and actual process exit result in the TASK's ignored run directory, and link it from the build handoff. Identify the repository/TASK, command and execution environment, start/end times, tested revision or content snapshot, result, warnings and evidence paths. After publication, record the resulting commit and its mapping to tested content. A fresh run starts as running and becomes passed only after the canonical command actually exits zero; an interrupted/missing result remains incomplete. Never reuse an old exit file or report the exit of a logging process as the build's exit. Existing equivalent logs and reconstructed receipts are acceptable if their provenance can be established; a new receipt format alone does not require rerunning the build.

**Local verification and sufficient acceptance evidence support independent acceptance regardless of repository visibility.** An absent PR or hosted run does not make a review criterion Unverified or require draft publication before acceptance. Workflow files, previous CI usage and hosting configuration do not create pre-land acceptance prerequisites. Do not query repository visibility solely to decide whether local review may accept.

Land marks the TASK `done`, refreshes planning, and publishes the subject PR ready for human review. Convert an existing draft to ready. Verify the published head and ready state, report hosted CI as observed, and remove eligible task resources and the worktree in the same session. Required hosted checks gate merge. A demonstrated product defect returns to Work.

Common's [publication closeout](../../../planning/CONVENTIONS.md#publication-closeout) removes the tracked delivery
mechanism and recurring post-merge planning chore, not verification: full/focused gate evidence, independent
Review/QA and direct exact owned-PR/default/base/head live checks before publication and at final handoff remain
required. A successful offline planning check proves no live PR state. Validate workflow prose/links directly,
not with new product text tests.

A future exception requiring hosted proof before technical acceptance needs a new explicit human decision, a named
requirement and a publication plan. Historical workflow/ADR wording does not by itself establish a current hosted
delivery gate: apply the accepted project/TASK policy and actual host restrictions. Do not recreate a circular
review-before-publication dependency.

## Reusing a full-gate result after documentation-only follow-ups

A new commit hash alone does not invalidate a successful local full-gate result. For follow-ups limited to non-executable standards, documentation, planning prose/metadata or their generated Markdown views, retain the earlier full pass and run the applicable current documentation, link, planning and view-consistency checks instead of rebuilding the unchanged product.

First inspect the complete intervening diff from the tested revision/content snapshot through the reviewed state, including uncommitted changes. Confirm production code, tests/fixtures, dependencies, runtime/build configuration, scripts, migrations, generated executable artifacts and other relevant gate inputs are unchanged. Classify by effect, not filename or commit message: executable examples consumed by tests, schemas, generator inputs or configuration embedded in documentation do not receive a prose-only exemption. Changes to verification policy still require review of the new requirements and proof that the retained evidence satisfies them.

Record in the ignored handoff the successful run/log/exit result, its tested revision or reconstructable content snapshot, current revision, intervening files and why they cannot affect retained product checks, plus the targeted check results. Existing Git/run records can establish the mapping; the original receipt need not literally contain the later commit hash. An unexplained exit-zero file or timestamp alone is insufficient. If the source or input equivalence cannot be established, identify the specific uncertainty and request missing evidence or a justified engineer rerun. Do not require a rerun solely because hashes differ.

Report “Earlier full gate retained; documentation/planning checks passed for current content,” rather than claiming a fresh full build ran at the new head. Actual implementation/build-input changes require a new full gate from the engineer. Review the changed documentation and applicable standards normally; this rule does not carry old review acceptance forward automatically or waive explicitly required post-publication delivery checks. A justified reuse decision is valid verification evidence, not an acceptance override or an Unverified criterion merely because the full run used an earlier hash.

## Evidence

[QA](QA.md) owns independent behavioral evidence, dispositions and its canonical report; this standard owns
product gates and the evidence-reuse rule. A successful gate does not replace QA. Explicit accepted TASK exclusions
bound required proof: TASK-00172 updates Common's binding to existing shared workflows without new workflow tests,
simulations or live requalification. Validate its Common-specific documents and links; retain independent Review
and applicable documentation QA without claiming fresh upstream execution evidence.

**Explicit exclusion — planning-only sessions:** authoring or updating maps, EPICs, TICKETs, TASKs, Boards and other planning records requires no screenshots or Before/After section. Verify the records, links, dependencies and generated views as applicable, and summarize that verification in the handoff or PR. This exclusion does not waive an explicit screenshot request or evidence for implementation included in the same session.

For visible changes, capture a before screenshot before editing and an after screenshot demonstrating the same scenario after implementation. Rendered documentation and Boards count as visible changes outside the planning-only exclusion above. Include a reproduced bug where feasible. Keep viewport, scenario and relevant state comparable; explain intentional differences. For APIs/libraries with no useful visual, use request/response transcripts or executable behavior proof and explain why that evidence is appropriate.

Record scenario, environment/URL, capture timestamp, source revision, expected result and actual result. If the work is already implemented, a verified prior revision or saved baseline may be rendered retrospectively; identify its source and actual capture time. A screenshot of the new state is not before evidence. Sanitize credentials and personal data.

Store logs and captures under the TASK's ignored run directory. Outside that exclusion, the PR must have a labeled **Before/After evidence** section containing the useful screenshots, embedded through attachments or an approved location accessible to its intended reviewers. Provide captions tying each image to the behavior and revision. Keep `.runs` ignored; do not stage scratch evidence or add images to product assets merely to obtain a URL.

If screenshots add no useful proof, state the reason in that section and include the nonvisual evidence. If capture or upload is blocked, state the specific obstacle, available local artifacts, useful accessible alternative and remaining human step in both the PR and handoff. “When possible” is not permission for silent omission. Required acceptance proof that is still missing remains unverified; recording an obstacle does not make it pass.

After creating or updating the PR, read back its published description and verify that the evidence links resolve and images render for the intended audience. A local filesystem path, saved screenshot, or unexecuted upload instruction does not prove publication. Preserve the chronology of failures and subsequent focused/full reruns. A detached run needs its final exit status and complete log; partial output is not completion evidence.
