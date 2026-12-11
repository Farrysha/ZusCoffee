## What this changes
<!-- one or two sentences -->

## Which requirement it covers
<!-- e.g. FR-05 Shopping Cart Management, rubric LU4 Interactivity -->

## Checked before asking for a review
- [ ] `php -l` passes on every file I touched
- [ ] `php tests/selftest.php` still reports 59 passed
- [ ] Protected pages still 403 for the wrong role (tested with a customer account)
- [ ] No `config/config.php` in the diff, and no password anywhere in the code
- [ ] Output is escaped with `e()` in PHP or `UI.esc()` in JavaScript
- [ ] Queries use `db_run($sql, [':param' => $value])`, never string concatenation
- [ ] Looked at it on a phone-width window (no sideways scrolling)
