# scout gotchas — tooling

Moved verbatim from CLAUDE.md § "Gotchas & pitfalls" on 2026-09-28 (review-remediation 5.4, /rules-split). Scope: Claude Code, git, Composer and tenure-guard behaviour that bites from any directory. New lessons for this area go HERE, not into CLAUDE.md. A § reference names a heading in CLAUDE.md or in docs/ENGINEERING-NOTES.md.

- **`allow` rules in `.claude/settings.json` are inert in cloud sessions.** [Unverified 2026-09-28: Claude Code
  behaviour, not checkable from the repo.] They need an accepted
  workspace-trust dialog, which a cloud session never shows. `defaultMode` is what actually takes
  effect. Don't grow the allow list expecting cloud effect.
- **New skills need a session restart to appear.** [Unverified 2026-09-28: Claude Code behaviour, not checkable
  from the repo.] Claude Code watches an existing `.claude/skills/`
  directory live, but a newly-created one is not watched until the CLI restarts. The `CLAUDE.md`
  sections bind immediately; the slash commands appear next session.
- **Commit messages: always `git commit -F -` with a QUOTED heredoc (`<<'EOF'`), never `-m "…"`.**
  A double-quoted `-m` string runs backtick command substitution, so any `` `Identifier` `` in the message
  is executed and replaced with its (usually empty) output. Hit on 2026-08-06 in commit `7234550`:
  `` `using` `` was eaten, leaving *"Closable + for the connection"*, and `bash` reported
  `using: command not found`. History was **not** rewritten — force-push is unauthorised here and the loss
  was one word in a message — so the cause is fixed instead. A `<<'EOF'` heredoc is literal: no expansion,
  no substitution, backticks safe.
- **Zero Composer dependencies, on purpose: do not "fix" anything by adding a dev dependency.** The runner is
  PHPUnit's PHAR (`tools/fetch-phar.sh`); why Composer could not install here → `.claude/rules/toolchain.md`.
- **`.claude/hooks/tenure-guard.sh` false-positives on ordinary PHP, and that is a known cost.** It
  fired five times while the first PHP was written, every time on prose or syntax: `$flat[] =`
  (PHP's array append, read as an empty-list literal — the pattern now enumerates the shapes that
  actually empty something: `= []`, `=> []`, `return []`, `: []`, `: null`, `= array()`), a
  `0.0001` float epsilon read as a lowered confidence threshold, and phrases like *"no tenure
  signal"*, *"clear the floor"* and *"must never be deleted"*. When it fires, check WHICH pattern
  matched before assuming a real problem — reproduce with
  `tr '[:upper:]' '[:lower:]' < file | grep -oE '<pattern from the hook>'`. Reword prose to keep the
  tripwire credible; never weaken a pattern without a matching case in `tests/test-tenure-guard.sh`.
  When a firing reads as a phantom (silent against the file on disk), the hook matched the EDIT PAYLOAD and its
  window spans newlines: diff the pattern's matches before and after → `.claude/rules/claude-config.md`
  § "tenure-guard — when the diagnosis fails".
- **`core.fileMode=false` makes a PATHSPEC commit drop a mode change (2026-10-03).** `tools/in-docker.sh` was staged `100755`
  (`git update-index --chmod=+x`), `git commit -- <paths>` still recorded `100644`, and `git ls-files -s` (the index) said
  `100755` the whole time — so a guard reading the index passed on a wrapper a fresh clone could not run. Commit a mode change
  from the index (`git diff --cached --name-only` must list ONLY that file, then a plain `git commit -F`), and have a guard read
  `git ls-tree HEAD -- <path>`, never `git ls-files -s`.
- **`docker build` on this box uses the docker-container driver: pass `--load` or the image never reaches the daemon (2026-10-03).**
  Without it the build exits 0 and the next `docker run` reports `pull access denied`, which reads as a registry problem.
  `docker compose build` of the dev image needs no flag.
- **drift-scan reads a never-created `.claude/…` path as a missing local file (2026-11-16).** Writing "no" plus
  the hook's `.claude`-prefixed path to record a hook deliberately NOT created turned the gate P1 in three files. Name such a
  path without the `.claude/` prefix (the kit's `cloud-setup.sh` under `.claude`), or on a line matching its `CITE`
  words. Run drift-scan before the commit: CI checks the pushed tip only, so a commit red on its own hides in a batch.
