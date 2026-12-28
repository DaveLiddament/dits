# Diff Finder

Finds differences between the current state and a reference branch, returning a `Differences` object.

## Interface

```
DiffFinder::find(string $branch, bool $includeUnstaged): Differences
```

- `$branch` — the branch or commit to compare against (e.g. `main`). It is resolved to a SHA first, so that git can't treat it as an option. If it isn't a commit in the repository, `CommitNotFoundException` is thrown
- `$includeUnstaged` — if `true`, include uncommitted working tree changes; if `false`, only committed changes since the branch

## File classification

Uses `git diff --name-status --find-renames` to classify each changed file:

| Git status | Result |
|---|---|
| `A` (added) | `FileDiff` — new file, no original lines to match against coverage |
| `D` (deleted) | `FileDiff` — entire file removed |
| `R` (renamed) | `FileDiff` — file path changed, coverage data uses old path |
| `M` (modified) | Parse unified diff for changed line numbers → `LineDiff` entries |

## Line-level diff parsing (modified files)

For modified files, parse the unified diff output to find which lines in the **original** file were changed or removed:

- Only hunk headers (`@@ -old,count +new,count @@`) are read. With no context lines, they say which old lines changed whatever the lines contain
- Each removed or changed old line produces a `LineDiff`
- Added lines produce one `LineDiff` per hunk, at the old line position where they were inserted
- The diff is taken with `--unified=0` and `--inter-hunk-context=0`, so no context lines appear, and with `--text`, so files marked as binary still have line numbers

## Git commands

- `includeUnstaged = true`: `git diff --name-status --find-renames <branch>` and `git diff <branch> -- <file>`, plus `git ls-files --others --exclude-standard` to pick up untracked files as `FileDiff` entries
- `includeUnstaged = false`: `git diff --name-status --find-renames <branch>..HEAD` and `git diff <branch>..HEAD -- <file>` (no untracked files)

Commands run from the repository root, so `dits` works from any subdirectory. `core.quotePath` is off, so names such as `Café.php` are not escaped.

## Testability

Git command execution is behind a `GitCommandRunner` interface so DiffFinder can be unit tested with known git output.
