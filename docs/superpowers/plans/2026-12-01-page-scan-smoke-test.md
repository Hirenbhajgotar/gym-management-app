# Page-scan smoke test Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ek PHPUnit feature test jo saare Filament aur non-Filament pages ko real HTTP request se khol ke unme se har 500/crash ko ek hi failure message me report kare.

**Architecture:** Test runtime me `Filament::getPanels()` se panel/resource pages aur `Route::getRoutes()` se web pages enumerate karta hai, har page ko panel-specific user + tenant ke saath `$this->get()` se hit karta hai, aur 403/404/redirect ko ignore karke baaki errors collect karta hai. Synthetic data (records, signed URLs, tokens) parameter wale pages ke liye test khud banata hai; external HTTP `Http::fake()` se block hota hai.

**Tech Stack:** Laravel 12, Filament 3, Livewire 3, PHP 8.2 (`declare(strict_types=1)`), PHPUnit 11, Spatie Permission (team-scoped), MySQL `gym_app_test`.

**Spec:** `docs/superpowers/specs/2026-12-01-page-scan-smoke-test-design.md`

## Global Constraints

- Laravel 12 / Filament 3 / Livewire 3, PHP 8.2, strict types, PHPUnit 11 — spec se exact values.
- Test DB sirf `gym_app_test`; bare `php artisan migrate:fresh` / `db:seed` kabhi nahi. Artisan/test commands `docker-compose exec app ...` se chalao.
- Har PHP file me `declare(strict_types=1);`, explicit return types, curly braces, single quotes; Pint `vendor/bin/pint --dirty --format agent`.
- Koi nayi dependency ya naya top-level folder nahi — sab kuch existing `tests/Feature/` me ek hi test file ke andar.
- External network calls page render ke dauran `Http::fake()` se block; koi real email/webhook/download nahi.
- Error definition: sirf HTTP 500 ya unhandled exception. Expected 403/404/redirect fail nahi hote.
- Saare failures ek assertion me aggregate; data-provider-per-page nahi.
- Implementation ke baad changes working tree me chhod do; commit ke liye user ki explicit authorization chahiye.

## Review Focus

- Signed/token routes (`biometric.consent.show`, `attendance.qr.*`, `shared-reports.show`) — synthetic values ke saath page 500 nahi de; Task 3 ka `test_parameterized_pages_get_concrete_synthetic_urls` isse pin karta hai.
- Panel/tenant switching — owner → manager → super-admin ke baad stale tenant ya team-scoped permissions false crash nahi banate; Task 2 ka `test_scan_collects_all_crashing_pages_and_ignores_expected_4xx` aur Task 4 ka full scan isse exercise karte hain.
- External HTTP — page render me koi bhi live call nahi; Task 2 me `Http::fake()` setup aur Task 3 ka parameterized test isse proof deta hai.
- Expected 403/404/redirect — error list me nahi aate; Task 2 ka probe test explicitly 404 probe ko ignore karta hai.
- Filament Edit/View record pages — sahi tenant ke synthetic record se khulte hain; Task 3 ka parameterized test ek Edit page ko shamil karta hai.

---

### Task 1: Test skeleton, fixtures aur target discovery

**Files:**
- Create: `tests/Feature/PageScanSmokeTest.php`

**Interfaces:**
- Consumes: `Tests\TestCase`, `Tests\Concerns\ReusesMigratedTestDatabase`, `Filament\Facades\Filament`, `Illuminate\Routing\Route`.
- Produces (private methods, sab task isi shape use karenge):
  - `setUp(): void` — `$this->gym` (Gym), `$this->ownerUser`, `$this->managerUser`, `$this->superAdminUser` banayega; roles `gym_owner`/`manager` gym team scope me, `super_admin` global; owner/manager ko gym ki saari permissions.
  - `discoverTargets(): array` — list of shape `['label' => string, 'url' => string, 'panel' => ?string, 'tenant' => ?Gym, 'userId' => int, 'kind' => 'filament'|'web']`.

- [ ] **Step 1: Failing discovery test likho**

`tests/Feature/PageScanSmokeTest.php` me class `PageScanSmokeTest extends TestCase` (trait `ReusesMigratedTestDatabase`) aur ye test likho:

```php
#[Test]
public function test_discovers_pages_from_all_panels_and_web_routes(): void
{
    $targets = $this->discoverTargets();

    $labels = array_column($targets, 'label');
    foreach ([
        'App\\Filament\\Admin\\Pages\\Dashboard',
        'App\\Filament\\Staff\\Pages\\Dashboard',
        'App\\Filament\\SuperAdmin\\Pages\\Dashboard',
        'home',
        'blog',
        'profile',
    ] as $expected) {
        $this->assertContains($expected, $labels, "Missing scan target: {$expected}");
    }

    foreach ($targets as $target) {
        $this->assertStringNotContainsString('{', $target['url']);
        $this->assertNotNull($target['userId']);
    }
}
```

- [ ] **Step 2: Test fail hone do**

Run: `docker-compose exec app php artisan test --compact tests/Feature/PageScanSmokeTest.php --filter=test_discovers_pages_from_all_panels_and_web_routes`
Expected: FAIL — `Call to undefined method ...::discoverTargets()` ya class missing.

- [ ] **Step 3: Fixtures aur `discoverTargets()` implement karo**

`setUp()` me `ReusesMigratedTestDatabase` ke through gym aur teen users banao (model factories use karo); `Role::firstOrCreate()` + `setPermissionsTeamId($gym->id)` + `assignRole()`; super-admin user ko `super_admin` role do; `tearDown()` me `PermissionRegistrar::forgetCachedPermissions()`.

`discoverTargets()` me:
- Har panel ke liye `Filament::setCurrentPanel(Filament::getPanel($id))`; `$panel->getPages()` se top-level pages, `$panel->getResources()` me se har resource ki `getPages()` (`Filament\Resources\Pages\PageRegistration::getPage()`) se resource pages, aur `$panel->getClusters()` me se har cluster ke liye `Filament::getClusteredComponents($cluster::class)` se clustered pages/resources lo. Tenant wale panels ke liye `$tenant = $this->gym`, warna `null`. Har page ke liye `PageClass::getUrl([], true, $panelId, $tenant)` se URL banao; label = page class name.
- Non-Filament ke liye `Route::getRoutes()->getRoutes()` me se GET methods wale, `filament.` se shuru hone wale names, `/api/`, `iclock`, `download`, `webhook`, aur auth-provider routes chhod kar baaki ko lo; label = route name, URL = `route($name)`. Jin routes me abhi `{param}` bache ho unhe Task 3 tak target list se bahar rakho — Task 3 unhe synthetic entries se add karega. Isliye is task me saare target URLs placeholder-free honge.
- Identity map: `admin` → `$this->ownerUser`, `staff` → `$this->managerUser`, `super-admin` → `$this->superAdminUser`, `web` → `$this->ownerUser`.
- Duplicate (panel + URL) targets hata do.

- [ ] **Step 4: Test pass hone do**

Run: `docker-compose exec app php artisan test --compact tests/Feature/PageScanSmokeTest.php --filter=test_discovers_pages_from_all_panels_and_web_routes`
Expected: PASS.

- [ ] **Step 5: Changes uncommitted chhodo**

Commit mat karo. User review karega; commit ki explicit authorization maangni hai.

---

### Task 2: Scan runner aur aggregated failure reporting

**Files:**
- Modify: `tests/Feature/PageScanSmokeTest.php`

**Interfaces:**
- Consumes: `discoverTargets(): array` (Task 1).
- Produces:
  - `scanTargets(array $targets): array` — har target ke liye identity/panel/tenant set karke request bhejta hai; returns list `['label' => string, 'url' => string, 'error' => string]`.
  - `formatFailures(array $failures, int $visited): string` — ek line per broken page (`label | url | error`) + visited count.

- [ ] **Step 1: Failing probe test likho**

Class me do temporary probe routes register karo (test ke andar `Route::get('/__page_scan_probe_a', fn () => throw new RuntimeException('boom A'))` aur `..._b` similarly), plus ek route jo `abort(404)` kare. `scanTargets()` ko teen targets ke saath call karo aur assert karo:
- `$failures` me exactly 2 entries hain,
- dono labels/messages (`boom A`, `boom B`) present hain,
- 404 wala target failures me nahi hai,
- `formatFailures($failures, 3)` me dono labels aur `3` visited count hai.

- [ ] **Step 2: Test fail hone do**

Run: `docker-compose exec app php artisan test --compact tests/Feature/PageScanSmokeTest.php --filter=test_scan_collects_all_crashing_pages_and_ignores_expected_4xx`
Expected: FAIL — `scanTargets()` undefined.

- [ ] **Step 3: `scanTargets()` aur `formatFailures()` implement karo**

`setUp()` me `Http::fake()` add karo (sab outbound calls block). `scanTargets()` me har target ke liye: `Auth::guard('web')->loginUsingId($target['userId'])`, `setPermissionsTeamId($gym->id)` (super-admin ke liye team `null`), Filament panel set + tenant set, `withoutExceptionHandling()`, phir `$this->get($target['url'])` ko `try/catch (Throwable)` me chalao. `NotFoundHttpException`, `AuthorizationException`, aur status `< 500` wale responses skip; baaki ko error string ke saath collect. Har target se pehle `Filament::setCurrentPanel(null)` + `Filament::setTenant(null, true)` karo taaki purana tenant/panel agle target me leak na ho; `tearDown()` me `withExceptionHandling()` restore karo. `formatFailures()` poori list ko ek newline-separated string me badalta hai, last line me visited count.

- [ ] **Step 4: Test pass hone do**

Run: `docker-compose exec app php artisan test --compact tests/Feature/PageScanSmokeTest.php --filter=test_scan_collects_all_crashing_pages_and_ignores_expected_4xx`
Expected: PASS.

- [ ] **Step 5: Changes uncommitted chhodo**

---

### Task 3: Parameter wale pages ke liye synthetic data

**Files:**
- Modify: `tests/Feature/PageScanSmokeTest.php`

**Interfaces:**
- Consumes: `scanTargets(array $targets): array` (Task 2), `discoverTargets(): array` (Task 1).
- Produces: `makeSpecialCases(): array` — route-name/page-class keyed map, har entry `['url' => string, 'userId' => int, 'panel' => ?string, 'tenant' => ?Gym]`.

- [ ] **Step 1: Failing parameterized test likho**

Naya test `test_parameterized_pages_get_concrete_synthetic_urls` likho:
- `makeSpecialCases()` ke har entry ki `url` me `{` na ho,
- in keys present hon: `blog.show`, `cms.page`, `shared-reports.show`, `biometric.consent.show`, `attendance.qr.checkin`, `attendance.qr.checkout`, aur kam se kam ek Filament Edit page class,
- in special targets ko `scanTargets()` se chalao aur `assertSame([], $failures)` karo (expected 403/404 scan me ignore hote hain).

- [ ] **Step 2: Test fail hone do**

Run: `docker-compose exec app php artisan test --compact tests/Feature/PageScanSmokeTest.php --filter=test_parameterized_pages_get_concrete_synthetic_urls`
Expected: FAIL — `makeSpecialCases()` undefined.

- [ ] **Step 3: `makeSpecialCases()` implement karo**

Har require kiye gaye route ke liye existing tests se pattern follow karke concrete value banao (un tests ko pehle padho):
- `blog.show` → `Blog::factory()->create()` ka slug; `cms.page` → `CmsPage::factory()->create()` ka slug.
- `shared-reports.show` → `ShareableReportLink::query()->create([...])` ka token (`tests/Feature/ShareableReportLinkTest.php` se fields).
- `biometric.consent.show` → `URL::signedRoute('biometric.consent.show', [...])` (`BiometricConsentTest` se parameters).
- `attendance.qr.checkin` / `checkout` → gym ID + valid token (`QRAttendanceServiceTest` se token banane ka tarika).
- Ek Filament Edit page → `$this->gym` se related `GymMember::factory()->create()` aur `App\Filament\Admin\Resources\GymMemberResource\Pages\EditGymMember::getUrl([$record], true, 'admin', $this->gym)`.
- Baaki raw-placeholder wale web routes (payment/subscription/embedded-signup/download) ke liye bhi concrete entries do ya explicit reason ke saath exclude list me daalo; payment/WhatsApp flows ke liye `Http::fake()` responses set karo.

`discoverTargets()` ko update karo: jab route name/page class special map me ho to uski entry se URL/user/tenant use karo.

- [ ] **Step 4: Test pass hone do**

Run: `docker-compose exec app php artisan test --compact tests/Feature/PageScanSmokeTest.php --filter=test_parameterized_pages_get_concrete_synthetic_urls`
Expected: PASS.

- [ ] **Step 5: Changes uncommitted chhodo**

---

### Task 4: Poori scan ka final test aur verification

**Files:**
- Modify: `tests/Feature/PageScanSmokeTest.php`

**Interfaces:**
- Consumes: `discoverTargets(): array` (Task 1), `scanTargets(array): array` (Task 2), `formatFailures(array, int): string` (Task 2).

- [ ] **Step 1: Final scan test likho**

```php
#[Test]
public function test_all_pages_render_without_server_errors(): void
{
    $targets = $this->discoverTargets();
    $failures = $this->scanTargets($targets);

    $this->assertSame([], $failures, $this->formatFailures($failures, count($targets)));
}
```

- [ ] **Step 2: Poori test file chalao**

Run: `docker-compose exec app php artisan test --compact tests/Feature/PageScanSmokeTest.php`
Expected: PASS. Agar koi asli page 500 de to test us page ko name ke saath fail karega — ye feature ka asli kaam hai; us crash ko isi change me fix mat karo, user ko report karo.

- [ ] **Step 3: Pint chalao aur dobara test**

Run: `vendor/bin/pint --dirty --format agent`
Run: `docker-compose exec app php artisan test --compact tests/Feature/PageScanSmokeTest.php`
Expected: DONO PASS / clean.

- [ ] **Step 4: Review ke liye chhodo**

Commit mat karo. User ko batao ki saare changes working tree me hain; poore suite ki run ki izazat maangni hai (Boost rule ke hisaab se focused test ke baad poora suite user se poocha jata hai).
