# Diff value objects

Value objects representing changes between a reference commit and the current working tree.

## FileDiff

Represents a file that was added or removed. A renamed file is one of each.

- `fileName` — relative path from project root (e.g. `src/Service/Logger.php`)
- `isNew` — true if the file was added, false if it was removed

## LineDiff

Represents a changed line in the original file (before the diff). Used for targeted test selection.

- `fileName` — relative path from project root
- `lineNumber` — line number in the original file (before changes)
- `isInsertion` — true if lines were inserted after this line, false if the line was changed or removed
