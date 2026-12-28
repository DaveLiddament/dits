# Test Selector

Given a `TestCoverageReport` and a `Differences` object, determine which tests need to run.

The rule behind all of this: a slow run is safer than a false pass. When the effect of a change is unknown, select more tests.

## Logic

Build inverse indexes from the coverage report (one pass through the coverage data):
- `fileToTests` — file name → set of tests covering any line in that file
- `fileLineToTests` — file name + line number → set of tests covering that exact line
- `classToTests` — test class without namespace → its tests

Then iterate the diffs. A file that matches an ignored path is skipped.

### Files with coverage

- A removed file selects all tests covering it.
- A changed line that tests execute selects the tests covering that line and the lines directly before and after it.
- Inserted lines do the same if the line before or after them is executed.
- Any other changed or inserted line selects all tests covering the file. It may be a constant, a default value or a method signature, which can affect any test that uses the file.

### Files without coverage

| File | Selects |
|---|---|
| Changed file named after a test class in the TCR | All tests in that class |
| New `*Test.php` file | All tests in that class |
| Deleted file named after a test class in the TCR | Nothing |
| Other new PHP file | Nothing. Existing code can only use it if it changed too |
| Anything else, such as `phpunit.xml`, `composer.lock`, a base test case, an interface or a fixture | Every test |

Test classes are matched by file name, without looking at the namespace. PHPUnit requires a test class to be named after its file.

## Result

A `Selection` holds:
- `tests` — the `TestName`s in the TCR to run, deduplicated
- `testClasses` — new and changed test classes. They may have tests that aren't in the TCR, so all their tests must run
- `undeterminedFile` — the first file that caused every test to be selected, or null

We iterate the (small) diff and look up affected tests, rather than iterating every coverage entry to check if it's affected. This scales with diff size rather than coverage size.

## Examples

Assume each diff starts are line 1. 


### Original code

| Test   | Lines executed | 
|--------|----------------|
| Test 1 | 2, 3, 4, 5, 6, 10 |
| Test 2 | 2, 3, 8, 10    |

```php
  function handlePerson(string $name): void {
    $person = lookup($name);
    if ($person->isManager()) {
        $salary = $person->getSalary();
        $salary += 1000;
        $person->setSalary($salary);
    } else {
       $person->fire();
    }
    save($person);
  }
```

### Example 1: Single line updated

Select Tests 1 and 2.

```diff
  function handlePerson(string $name): void {
    $person = lookup($name);
-   if ($person->isManager()) {
+   if ($person->isSupervisor()) {
        $salary = $person->getSalary();
        $salary += 1000;
        $person->setSalary($salary);
    } else {
       $person->fire();
    }
    save($person);
  }
```

### Example 2: Single line removed

Select Tests 1.

```diff
  function handlePerson(string $name): void {
    $person = lookup($name);
    if ($person->isManager()) {
        $salary = $person->getSalary();
        $salary += 1000;
-       $person->setSalary($salary);
    } else {
       $person->fire();
    }
    save($person);
  }
```

### Example 3: Single line added

Tests selected: 1, 2

```diff
  function handlePerson(string $name): void {
    $person = lookup($name);
    if ($person->isManager()) {
        $salary = $person->getSalary();
        $salary += 1000;
        $person->setSalary($salary);
    } else {
+      $person->blankEmail();
       $person->fire();
    }
    save($person);
  }
```

### Example 4: Multiple lines added

Tests selected: 1, 2

```diff
  function handlePerson(string $name): void {
    $person = lookup($name);
    if ($person->isManager()) {
        $salary = $person->getSalary();
        $salary += 1000;
        $person->setSalary($salary);
    } else {
+      $salary = $person->getSalary();
+      $salary -= 1000;
+      $person->setSalary();
       $person->fire();
    }
    save($person);
  }
```

### Example 5: Line added at start

Tests selected: 1, 2

```diff
  function handlePerson(string $name): void {
+   $name = strtolower($name);
    $person = lookup($name);
    if ($person->isManager()) {
        $salary = $person->getSalary();
        $salary += 1000;
        $person->setSalary($salary);
    } else {
       $person->fire();
    }
    save($person);
  }
```

### Example 6: Line added at end

Tests selected: 1, 2

```diff
  function handlePerson(string $name): void {
+   $name = strtolower($name);
    $person = lookup($name);
    if ($person->isManager()) {
        $salary = $person->getSalary();
        $salary += 1000;
        $person->setSalary($salary);
    } else {
       $person->fire();
    }
    save($person);
+   email($person);
  }
```

### Example 7: Statement removed

Tests selected: 1, 2

```diff
  function handlePerson(string $name): void {
+   $name = strtolower($name);
    $person = lookup($name);
    if ($person->isManager()) {
        $salary = $person->getSalary();
        $salary += 1000;
        $person->setSalary($salary);
-   } else {
       $person->fire();
    }
    save($person);
  }
```
