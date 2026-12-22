# Shared UI conventions

Before adding a formatter or changing how existing data is displayed, inspect nearby callers and reuse the shared helper. If a performance change makes a helper unsuitable, optimize it rather than introducing a different display convention.

For person selection and disambiguation, use `Family_Wiki\Editor::label_for()` in `src/Editor.php`. The family tree, relative picker, and autocomplete must use the same labels. This helper adds birth/death years, birthplace, and parents only as needed, and uses `(#ID)` only when those details still cannot distinguish namesakes. Pass the person ID separately when saving selections; do not append it to every visible label.

Keep regression coverage for shared display conventions when adding another caller. The person-label and autocomplete checks live in `tests/relatives.php` (`php tests/relatives.php`).
