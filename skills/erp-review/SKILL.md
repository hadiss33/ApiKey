---
name: erp-review
description: Check changed PHP code in ERP_Backend against project conventions and security rules (branch isolation, items/payload/error/empty output, lang keys, no dd/env, error detail leaks, route overwrites). Use when the user asks to review/check changes or before committing in this project.
---

# ERP_Backend convention review

Reply in Persian. Scope: `git diff` (staged + unstaged) unless the user names files.

For each changed PHP file check:

1. **Tenant isolation** — queries on customer data filter by `$request->get('branch')`; `operator`/`branch` never read from request body.
2. **Output shape** — new/edited responses go through a JsonResource with `items`/`payload`/`error`/`empty`. Pre-existing non-compliant endpoints: do not fix, list them for `.claude/CLAUDE.md`.
3. **Hardcoded text** — user-facing strings use `__()`; keys exist in `resources/lang/fa` and `en` (verify with Grep).
4. **Debug leftovers** — active `dd(`, `dump(`, `var_dump(`, `print_r(` (ignore commented-out ones).
5. **Config** — no `env(` outside `config/`.
6. **Secrets** — `hash_equals` for token/code comparisons; fail closed when config is empty.
7. **Error leaks** — `getTrace`, `getFile`, `getLine` in responses only under `environment('local')`.
8. **Routes** — `Route::any`/`Route::match` overlapping a named `Route::get`; auth middleware present on non-public routes; `throttle` on login/OTP.
9. **Placement** — no new code in `app/Lib/BaseService.php`; no edits to `app/Http/Kernel.php`; auth middleware changes flagged for user approval.

Report as a short list: file:line, rule, fix. Don't apply fixes unless asked.
