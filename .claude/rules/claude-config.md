---
paths:
  - ".claude/**"
---

# scout — the Claude config inventory and its rationale

Moved verbatim from CLAUDE.md on 2026-11-30 (`docs/plans/instruction-budget.plan.md`); CLAUDE.md keeps the hook and agent names (drift-scan S3 reads them there), the skills rule and the deny rule. A § reference names a CLAUDE.md section.

## § "Claude config in this repo" — the annotated inventory

```
CLAUDE.md                          This file — project scope, wins on any conflict
.claude/settings.json              Allow-list permissions, defaultMode auto, hook wiring
.claude/progress.json              Adapter for ~/.claude/bin/project-state.sh — what /progress,
                                   /next and /goal-brief read. Names the test_cmd (the CORE
                                   suite only; the ledger takes hours and is a nightly CI job,
                                   and a `certified` marker needing a two-hour run is one
                                   nobody produces), the required tools, the cursor files and
                                   what to exclude. Without it `--record-test` dies and NO plan
                                   step can ever reach the `certified` state — a row could say
                                   `done` with a sha and never anything stronger
.claude/hooks/tenure-guard.sh      PostToolUse tripwire on the §1 rule; exits 2 when it fires
tests/test-tenure-guard.sh         Sabotage test FOR that hook — must-fire and must-stay-silent halves
tests/test-vehicle-guard.sh        The CAR half. Found four defects in the patterns it tests,
                                   none by design: the domain signal had to be the PATH,
                                   `opposition` was missing outright, the multi-word terms
                                   matched spaces only (so the config spelling `pour_pieces`
                                   went through), and `config/car/` was wrongly a domain
                                   signal — firing on a shipped file whose empty list is
                                   the ordinary user one, not the §1 set
.claude/hooks/lint-on-write.sh     Lints the file just written (ruff / yamllint / shellcheck / json)
tests/test-lint-on-write.sh        Proves a finding reaches the MODEL (additionalContext) and clean files stay silent
.claude/hooks/format-on-write.sh   Reports formatting drift; never rewrites behind Claude's back
(log_obs(): the three hooks above source the GLOBAL ~/.claude/hooks/log-helpers.sh when it
                                     exists and degrade to a no-op stub otherwise — CI, fresh machines.
                                     No repo copy: global-is-reference ruling, 2026-08-18)
.claude/agents/tenure-correctness-reviewer.md    correctness + regression lens
.claude/agents/source-resilience-reviewer.md    resilience + legal posture + secrets lens
.claude/agents/completeness-reviewer.md         completeness + blast-radius lens
.claude/skills/                    Repo-native slash skills; `ls` is the authoritative list
.claude/skills/scout-repair/drift-scan.sh  The mechanical half of /scout-repair — run it in a gate; it never
                                   reads docs/plans/archive/ (history is not edited to satisfy it)
tests/sabotage-check.sh            Breaks the classifier many ways; the suite must catch every one
tests/test-fetch-phpunit.sh        Proves the runner fetch refuses a bad signature
tests/test-drift-scan.sh           Sabotage test FOR that gate — each S8 sub-check must go red, and
                                   the hook/agent inventory both ways (S3 unlisted P2, S2 missing P1)
tests/test-sabotage-applies.sh     Proves every sabotage expression still matches something. It
                                   checks each expression INDIVIDUALLY — it used to apply a case's
                                   expressions together and compare once, so a multi-expression case
                                   could rot one expression at a time while the case still reported
                                   `ok`. A `markNotified()` signature change did exactly that on
                                   2026-08-24. Splitting a compound sed script needs sed's own
                                   syntax, not a split on `;`: this ledger's patterns contain
                                   semicolons
tests/test-dotenv-cli.sh          Proves the .env loader every CLI verb reads
tests/test-scrub-eml.sh           Sabotage test FOR the fixture scrubber. "The address is
                                  absent" is the wrong test: every Bien'ici link carries a
                                  JWT whose payload decodes to it, so the old check passed
                                  on a file the address was one `base64 -d` away from
tests/test-sabotage-baseline.sh    Sabotage test for the LEDGER's own scratch-baseline guard. The
                                   ledger copies an explicit file list into a throwaway tree and
                                   judges every case there; `.env.example` was missing from that
                                   list for ~27 hours on 2026-08-22/23, so ONE test failed in
                                   every scratch run, the
                                   `Failures: [1-9]` detection assertion was satisfied
                                   unconditionally, and all ~375 cases reported `ok` while proving
                                   nothing — nightly green throughout, closing real ledger issues
tests/test-ci-workflow.sh          Proves ci.yml still wires every step this file claims CI runs,
                                   and that the ledger's baseline gate is satisfiable (executes it)
.github/workflows/ci.yml           CI: suite+guards on every push/PR; sabotage ledger nightly+dispatch
(PreCompact handoffs: the GLOBAL ~/.claude/hooks/precompact-handoff.sh handles them — writes to
                                     ~/.claude/projects/<slug>/memory/sessions/. The repo briefly
                                     vendored its own copy on 2026-08-18; removed the same day
                                     under the global-is-reference ruling)
```

`/scout-repair` (renamed from the bundle's `/repair` — global-is-reference ruling, 2026-08-18) detects drift between what this config *claims* and what exists. Its mechanical half is
`bash .claude/skills/scout-repair/drift-scan.sh` — exit 1 on any P0/P1, so it works as a gate. Run it after
adding a skill, agent or hook, and after any port from a sibling repo. It exists because one session
found five such defects by hand, including a shipped framework that denied having a skill it had.

## § "Certification ladder" — why reviewers probe in a worktree

**Reviewers probe in a pinned `git worktree`, never in the live tree**, and the author does not edit
while a round is running. Reviewers test claims by breaking things; doing that in the working tree
has gone wrong three ways, all observed: a reviewer contaminating its own evidence (every sabotage
case copies `src/` and `tests/` wholesale, so an edit landing mid-run changes what is under test),
three concurrent lenses contaminating each other, and a stop-hook flagging an in-flight probe as
uncommitted work — one commit away from a deliberate sabotage landing on `master`. Copy the tree with
`cp -a`; **do not symlink `vendor/`**, because Composer's PSR-4 map resolves relative to its own
location and a symlink points it back at the pristine `src/`, which silently reports every sabotage
as undetected. The full recipe is in each agent charter under § "Probe in a worktree".

## § "Git autonomy" — why `deny` is empty

**`deny` is EMPTY, and stays empty** (developer ruling, 2026-08-06): *"there should be no permissions
denies in this env… because if you are denied to do something I can't run it myself, so there must be
full autonomy."* In a web session there is no terminal in which to run a blocked command by hand, so a
`deny` entry is not a guardrail — it is an unrecoverable dead end that halts the work with no path
forward. This repo previously carried four `Read`/`Edit` denies on `.env`, argued for on the grounds
that a *path* deny has no dead-end failure mode. That argument was wrong on the developer's actual
constraint: a denied `Read` still blocks a legitimate audit with no way to unblock it.

**What protects `.env` instead**, and it is enough: the file is gitignored, `.env.example` is the
committed template, and hard rule 7 above is the control. `drift-scan.sh` asserts `deny` is empty, so
the entry cannot creep back in a later port from a sibling repo.


## Moved from CLAUDE.md on 2026-11-30 — second tranche

Verbatim from `CLAUDE.md` (`docs/plans/instruction-budget.plan.md`); CLAUDE.md keeps the operative rule.

### § "Questions" — the mode and D-7, full text

**Mode — the global `~/.claude/CLAUDE.md` § Mode decides what stops** (developer rulings 2026-09-27).
The mode is a property of the ask-human gate family (`ah`) for this tree, NOT of this file: read it with
`bash ~/.claude/bin/project-state.sh --tier 0 | jq -r .identity.mode` or `/next` (the SessionStart
banner prints a `▸ MODE:` line in every mode, but it is not guaranteed to reach the model's context; it
did not on 2026-11-15) — never from prose here, which goes stale on the next `/gates-bypass --run|--spec`
(this paragraph claimed autonomous while the tree read `spec`, found 2026-11-15). In **spec** mode the
size gate and the plan gate ask; the per-gate tier question does not (advisor-only ruling, § Certification
ladder). In **both** modes a mid-task ambiguity takes the
recommended option and is logged as `ASSUMED (review)` in the plan's Decisions Log (D-7 below holds in
both); in **autonomous** mode the size and plan are also announced and built without stopping.
Confident picks (`cf`), when armed, replace the mid-task rule in either mode (global § Mode). In BOTH
modes phase markers, evidence grades and the Rule 6 table still show (output parity), and both still
stop for the cases in § "When a question is
mandatory here" of that skill — a user-visible product decision, anything that would weaken an invariant
below, a destructive step. **Never ask whether
to weaken the social-housing exclusion** — ask *how* to satisfy it.

**No interrupts mid-task; one closing question** (developer ruling, 2026-10-08, D-7). Routine work runs
without stopping, but a turn that finishes its work closes with ONE `AskUserQuestion` ("what next?"),
per the global § Mode table, never with a prose offer such as "say which to fix". If a keep-going
toggle is later armed for this tree, the global § Mode exception applies and the toggle wins. **D-7
holds in BOTH modes** (developer ruling, 2026-11-15): in spec mode it overrides the global spec row for
a mid-task ambiguity; the size and plan gates and the mandatory cases above still ask (the per-task tier
is fixed at `advisor()`, § Certification ladder).

### § "Git autonomy" — NOT authorised, and the push guards, full text

- **NOT authorised**: `--force` / `--force-with-lease` push, rewriting published history, pushing to any
  branch other than `master` from the developer's machine (a cloud session pushes only its harness
  branch), opening a pull request unless explicitly asked. **In a cloud session** the kit installs the
  global `~/.claude` in spec mode (firewall and gate hooks), a push guard (`ccs-push-guard.sh`) and a git
  pre-push hook that refuse a push to `master`, but not the PC's permission engine; the `master-signed`
  ruleset on GitHub is the guarantee. **On the developer's local machine** `~/.claude/hooks/ask-bash-firewall.sh`
  denies `git push --force`, `-f`, `--mirror` and `+refspec` at every level (since 2026-09-27); it allows
  `--force-with-lease`, which this repo still does not authorise. `~/.claude/settings.json` holds no
  force-push rule (dropped 2026-08-29; an earlier blanket `Bash(git push *)` deny went 2026-08-23).

### § "Git autonomy" — the harness identity, full text

- A harness may set a different default identity (the dead cloud container's SessionStart set
  `Claude <noreply@anthropic.com>`), so the repo identity must be **verified**, not assumed:
  `git config user.name` / `user.email` at the start of a session.
  **Check it before the first commit of any session — and check the CASE too: a
  `Takieddine Messaoudi` that differs from the ruling's `Takieddine MESSAOUDI` is exactly the kind of
  near-match a glance passes over.**

### § "Run everything in Docker" — what stays on the host, full text

What stays on the host, and why: `tools/verify-deploy.sh` and `docker compose …` (they ARE the Docker
client), `tools/backup-state.sh` (it copies the live `state/`, which the dev image masks so no test
can write to the seen-set), the Claude hooks in `.claude/hooks/` (their `python3` is hook-protocol JSON
plumbing, and a fail-open tripwire must not depend on the Docker daemon being up), and CI, which keeps
`setup-php` on purpose: its PCRE2 is 10.42 against the image's 10.44, and that divergence is what caught
the variable-length lookbehind (§ `.claude/rules/tests.md`). The image's PHP version is one build ARG
(`PHP_VERSION`) shared by all three Dockerfile stages, so dev and the watchers cannot drift apart. A dev service lives in `compose.dev.yaml`
under its own project name, never in `compose.yaml`: `tools/verify-deploy.sh` classifies every container
carrying the watchers' project labels, and a redeploy runs `--remove-orphans`.

### tenure-guard — when the diagnosis fails (from `.claude/rules/tooling.md`)

  > **TWO THINGS THAT MAKE THE DIAGNOSIS ABOVE FAIL, both learned 2026-09-04 after three more
  > firings in one session.** First, **the hook matches the EDIT PAYLOAD, not the file** — so
  > re-running it against the file on disk can come back silent while the write was blocked, which
  > reads as a phantom and wastes the next ten minutes. Second, `[^.]{0,80}` **spans newlines**, so
  > the window reaches across a closing brace and a blank line into the NEXT function: one firing
  > was an assertion message ending on *"never"* immediately before a docblock beginning *"A DOUBT
  > IS CLEARED"*, two declarations apart. Neither is visible from the matched line.
  >
  > The reliable diagnosis is a SET DIFFERENCE of the pattern's matches over the whole file, before
  > and after the write — `git show HEAD:<file>` against the working copy, both lowercased, both run
  > through the hook's own regex in `python3` (`re.S`), printing only what is new. That names the
  > match in one step. The three firings that session were `array $fields = []` in a test helper, a
  > constant named `…CLEARING_CONFIDENCE` sitting inside the window of an `isExcluded()` call, and
  > the cross-declaration one above. All three were reworded; no pattern was touched.
