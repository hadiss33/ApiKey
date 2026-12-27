---
name: erp-endpoint
description: Create or modify an API endpoint in ERP_Backend following project conventions (route file placement, authWithJwt/branch isolation, FormRequest, Service, JsonResource with items/payload/error/empty, lang keys instead of hardcoded text). Use whenever adding a new endpoint, controller action, route, or resource, or editing an existing one.
---

# Building an endpoint in ERP_Backend

Full reference: `docs/DEVELOPER_GUIDE.md`. Reply to the user in Persian.

## 1. Pick the route file

| Audience | File | Final prefix |
|---|---|---|
| Operator panel | `routes/api/console/panel/<closest domain>.php` | `api/v2` |
| Accounting | `routes/api/console/accounting.php` | `api/v2/accounting` |
| Website / passenger | `routes/api/website.php` | `api/b2c/v1` |
| Bale/Telegram bot | `routes/api/bot.php` | `api/b2c/v1/bot` |
| Partners | `routes/reservation.php` | `api/v2/reservation/v1` |

Read the target file first and match its style (`Route::prefix(...)->controller(...)->middleware(['authWithJwt'])->group(...)`).
Use exact HTTP verbs — never `Route::any`/`Route::match` on a URI that also has a named `Route::get`.

## 2. Files to create (namespaced by domain)

- `app/Http/Requests/<Domain>/<Action>Request.php` — validation; messages via lang.
- `app/Http/Controllers/Api/Panel/V2/<Domain>/<Name>Controller.php` — thin.
- `app/Services/<Domain>/<Name>Service.php` — business logic.
- `app/Http/Resources/<Domain>/<Name>Resource.php` — output shape.

Never add new code to `app/Lib/BaseService.php` or `app/Lib/B2C/BaseService.php`.

## 3. Mandatory rules

- `$operator = $request->get('operator'); $branch = $request->get('branch');` — never read user id or branch from the body.
- Every tenant query filters by `branch`.
- Output only through a JsonResource; top-level keys `items` | `payload` | `error` | `empty` (+ `meta.timestamp`). No raw `response()->json`, no raw models, no `Status`/`Data`/`Table` keys.
  - `App\Http\Resources\ApiResource` does not exist yet. Check with Glob; if still missing, tell the user and offer to create it before relying on it.
- No hardcoded user-facing strings: `__('<file>.<key>')`, add the key to `resources/lang/fa` and `resources/lang/en` (and `ar`, `tr` if the file exists there). Console (`/console`) messages stay English.
- Secrets via `config()`, never `env()`. Compare secrets with `hash_equals`. Fail closed.
- No `dd()`/`dump()`; use `logger()->warning(...)`.
- Error details (trace/file) only when `app()->environment('local')`.
- Login/OTP endpoints: `throttle`, identical response for existing/non-existing users.
- Client-side JS calls use relative URLs, not `url()`/`route()`.

## 4. Editing existing endpoints

If you touch an endpoint that violates the output or lang convention, **do not rewrite its response shape** unless the user approves (breaks production clients). Add it to the non-compliant list in `.claude/CLAUDE.md` and mention it in your reply.

Changes to auth/security middleware (`AuthWithJWT`, `DomainAccess`, `IpTrust`, `ReservationAuthenticate`, `CoreAccess`, `bootstrap/app.php`) need explicit user approval first. Never edit `app/Http/Kernel.php`.

## 5. Finish

Run `php -l` on changed files and `php artisan route:list --path=<prefix>` to confirm the route. Then walk the checklist at the end of `docs/DEVELOPER_GUIDE.md` and report anything that needs manual testing on the server.
