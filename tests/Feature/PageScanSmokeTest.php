<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Admin\Clusters\Reports\Pages\MemberReports;
use App\Filament\Admin\Pages\WhatsApp\MessageActivity;
use App\Filament\Admin\Pages\WhatsApp\MessageActivityBroadcast;
use App\Filament\Admin\Resources\BroadcastSeriesResource\Pages\ViewBroadcastSeries;
use App\Filament\Admin\Resources\GymMemberResource\Pages\EditGymMember;
use App\Filament\Admin\Resources\WhatsAppBroadcastActivityResource\Pages\ViewWhatsAppBroadcastActivity;
use App\Models\Blog;
use App\Models\BroadcastSeries;
use App\Models\CmsPage;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\Permission;
use App\Models\ShareableReportLink;
use App\Models\User;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppTemplate;
use App\Services\RolesAndPermissionsService;
use Filament\Clusters\Cluster;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Resources\Resource;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;
use Throwable;

class PageScanSmokeTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    protected Gym $gym;

    protected User $ownerUser;

    protected User $managerUser;

    protected User $superAdminUser;

    protected \Illuminate\Routing\Redirector $originalRedirector;

    protected function setUp(): void
    {
        parent::setUp();

        if (! extension_loaded('imagick')) {
            $this->fail('PageScanSmokeTest renders QRCodeManager pages through larazeus/qr and requires the imagick extension. Run it inside the app container: docker-compose exec -T app php artisan test --compact tests/Feature/PageScanSmokeTest.php');
        }

        Http::fake();
        $this->originalRedirector = app('redirect');

        $this->gym = Gym::factory()
            ->withCheckInQrCodeToken('page-scan-checkin-token')
            ->withCheckoutQrCodeToken('page-scan-checkout-token')
            ->create(['slug' => 'page-scan-gym']);

        $this->ownerUser = User::factory()->create(['email' => 'owner@page-scan.test', 'email_verified_at' => now()]);
        $this->managerUser = User::factory()->create(['email' => 'manager@page-scan.test', 'email_verified_at' => now()]);
        $this->superAdminUser = User::factory()->create(['email' => 'super@page-scan.test', 'email_verified_at' => now()]);

        $permissionNames = resolve(RolesAndPermissionsService::class)->discoverFilamentPermissions();
        $existingNames = Permission::query()->whereIn('name', $permissionNames)->pluck('name')->all();
        $missingNames = array_values(array_diff($permissionNames, $existingNames));
        $now = now();

        foreach (array_chunk($missingNames, 100) as $chunk) {
            Permission::query()->insertOrIgnore(array_map(
                fn (string $name): array => [
                    'name' => $name,
                    'guard_name' => 'web',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                $chunk,
            ));
        }

        $permissions = Permission::query()->get()->all();

        foreach (['gym_owner' => $this->ownerUser, 'manager' => $this->managerUser] as $roleName => $user) {
            $role = Role::query()->firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
                'gym_id' => $this->gym->id,
            ]);
            $role->syncPermissions($permissions);

            setPermissionsTeamId($this->gym->id);
            $user->assignRole($role);
            $user->gyms()->attach($this->gym, ['role' => $roleName, 'active' => true]);
            $user->load('gyms');
        }

        setPermissionsTeamId(null);
        $superAdminRole = Role::query()->firstOrCreate([
            'name' => 'super_admin',
            'guard_name' => 'web',
        ]);
        $superAdminRole->syncPermissions($permissions);
        $this->superAdminUser->assignRole($superAdminRole);
        $this->superAdminUser->gyms()->attach($this->gym, ['role' => 'super_admin', 'active' => true]);
        $this->superAdminUser->load('gyms');

        resolve(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function tearDown(): void
    {
        Auth::guard('web')->logout();
        setPermissionsTeamId(null);
        Filament::setCurrentPanel(null);
        Filament::setTenant(null, true);
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();

        parent::tearDown();
    }

    #[Test]
    public function test_discovers_pages_from_all_panels_and_web_routes(): void
    {
        $targets = $this->discoverTargets();

        $labels = array_column($targets, 'label');
        foreach ([
            'App\\Filament\\Admin\\Pages\\Dashboard',
            'App\\Filament\\Admin\\Pages\\WhatsApp\\MessageActivity',
            'App\\Filament\\Admin\\Pages\\WhatsApp\\MessageActivityBroadcast',
            'App\\Filament\\Admin\\Resources\\WhatsAppBroadcastActivityResource\\Pages\\ListWhatsAppBroadcastActivities',
            'App\\Filament\\Admin\\Resources\\WhatsAppBroadcastActivityResource\\Pages\\ViewWhatsAppBroadcastActivity',
            'App\\Filament\\Admin\\Pages\\Tenancy\\EditGymProfile',
            'App\\Filament\\Admin\\Pages\\Tenancy\\RegisterGym',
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

    #[Test]
    public function test_parameterized_pages_get_concrete_synthetic_urls(): void
    {
        $cases = $this->makeSpecialCases();

        foreach (['blog.show', 'cms.page', 'shared-reports.show', 'biometric.consent.show', 'attendance.qr.checkin', 'attendance.qr.checkout'] as $key) {
            $this->assertArrayHasKey($key, $cases);
        }

        $this->assertNotEmpty(array_filter(
            array_keys($cases),
            fn (string $key): bool => str_contains($key, 'EditGymMember'),
        ));

        foreach ($cases as $key => $case) {
            $this->assertStringNotContainsString('{', $case['url'], $key);
        }

        foreach ($this->parameterizedWebRouteNames() as $name) {
            $this->assertTrue(
                isset($cases[$name]) || array_key_exists($name, $this->placeholderRouteExclusions()),
                "Parameterized route [{$name}] is neither special-cased nor explicitly excluded.",
            );
        }

        $targets = [];
        foreach ($cases as $key => $case) {
            $targets[] = [
                'label' => $key,
                'url' => $case['url'],
                'panel' => $case['panel'],
                'tenant' => $case['tenant'],
                'userId' => $case['userId'],
                'kind' => $case['kind'],
            ];
        }

        $failures = $this->scanTargets($targets);

        $this->assertSame([], $failures, $this->formatFailures($failures, count($targets)));
    }

    #[Test]
    public function test_scan_collects_all_crashing_pages_and_ignores_expected_4xx(): void
    {
        Route::get('/__page_scan_probe_a', fn () => throw new RuntimeException('boom A'))->name('page.scan.probe.a');
        Route::get('/__page_scan_probe_b', fn () => throw new RuntimeException('boom B'))->name('page.scan.probe.b');
        Route::get('/__page_scan_probe_404', fn () => abort(404))->name('page.scan.probe.404');

        $targets = [
            ['label' => 'boom A probe', 'url' => '/__page_scan_probe_a', 'panel' => null, 'tenant' => null, 'userId' => $this->ownerUser->id, 'kind' => 'web'],
            ['label' => 'boom B probe', 'url' => '/__page_scan_probe_b', 'panel' => null, 'tenant' => null, 'userId' => $this->ownerUser->id, 'kind' => 'web'],
            ['label' => '404 probe', 'url' => '/__page_scan_probe_404', 'panel' => null, 'tenant' => null, 'userId' => $this->ownerUser->id, 'kind' => 'web'],
        ];

        $failures = $this->scanTargets($targets);

        $this->assertCount(2, $failures);
        $this->assertSame(['boom A probe', 'boom B probe'], array_column($failures, 'label'));
        $this->assertStringContainsString('boom A', $failures[0]['error']);
        $this->assertStringContainsString('boom B', $failures[1]['error']);

        $report = $this->formatFailures($failures, 3);
        $this->assertStringContainsString('boom A probe', $report);
        $this->assertStringContainsString('boom B probe', $report);
        $this->assertStringContainsString('3 pages visited', $report);
    }

    #[Test]
    public function test_filament_resource_pages_are_renderable_for_panel_users(): void
    {
        $targets = array_values(array_filter(
            $this->discoverTargets(),
            fn (array $target): bool => in_array($target['label'], [
                'App\\Filament\\Admin\\Resources\\GymMemberResource\\Pages\\ListGymMembers',
                EditGymMember::class,
            ], true),
        ));

        $this->assertGreaterThanOrEqual(2, count($targets));

        foreach ($targets as $target) {
            Auth::guard('web')->loginUsingId($target['userId']);
            Auth::shouldUse('web');
            Filament::setCurrentPanel(Filament::getPanel($target['panel']));
            Filament::setTenant($target['tenant'], true);
            setPermissionsTeamId($this->gym->id);

            $this->get($target['url'])->assertOk();
        }
    }

    #[Test]
    public function test_all_pages_render_without_server_errors(): void
    {
        $targets = $this->filterTargets($this->discoverTargets());
        $this->assertNotSame([], $targets, 'PAGE_SCAN_FILTER matched no scan targets.');

        $failures = $this->scanTargets($targets);

        $this->assertSame([], $failures, $this->formatFailures($failures, count($targets)));
    }

    #[Test]
    public function test_page_scan_filter_matches_label_url_and_panel(): void
    {
        $targets = [
            ['label' => 'App\\Filament\\Admin\\Pages\\QRCodeManager', 'url' => '/admin/qr-code', 'panel' => 'admin', 'tenant' => $this->gym, 'userId' => $this->ownerUser->id, 'kind' => 'filament'],
            ['label' => 'App\\Filament\\Admin\\Resources\\GymMemberResource\\Pages\\ListGymMembers', 'url' => '/admin/members', 'panel' => 'admin', 'tenant' => $this->gym, 'userId' => $this->ownerUser->id, 'kind' => 'filament'],
            ['label' => 'blog', 'url' => '/blog/hello', 'panel' => null, 'tenant' => $this->gym, 'userId' => $this->ownerUser->id, 'kind' => 'web'],
            ['label' => 'App\\Filament\\SuperAdmin\\Pages\\Dashboard', 'url' => '/super-admin', 'panel' => 'super-admin', 'tenant' => null, 'userId' => $this->superAdminUser->id, 'kind' => 'filament'],
        ];

        $this->assertSame(
            ['App\\Filament\\Admin\\Pages\\QRCodeManager'],
            array_column($this->filterTargets($targets, 'qrcode'), 'label'),
        );
        $this->assertSame(
            ['App\\Filament\\Admin\\Resources\\GymMemberResource\\Pages\\ListGymMembers'],
            array_column($this->filterTargets($targets, '/admin/members'), 'label'),
        );
        $this->assertSame(
            ['App\\Filament\\SuperAdmin\\Pages\\Dashboard'],
            array_column($this->filterTargets($targets, 'super-admin'), 'label'),
        );
        $this->assertSame(
            ['blog', 'App\\Filament\\SuperAdmin\\Pages\\Dashboard'],
            array_column($this->filterTargets($targets, 'blog, super-admin'), 'label'),
        );
        $this->assertSame($targets, $this->filterTargets($targets, ''));
    }

    /**
     * @return array<int, string>
     */
    private function parameterizedWebRouteNames(): array
    {
        $names = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();

            if ($name === null
                || str_starts_with($name, 'filament.')
                || ! in_array('GET', $route->methods(), true)
                || ! str_contains($route->uri(), '{')) {
                continue;
            }

            $names[] = $name;
        }

        return array_values(array_unique($names));
    }

    /**
     * Routes with URL parameters that are intentionally not page targets.
     *
     * @return array<string, string>
     */
    private function placeholderRouteExclusions(): array
    {
        return [
            'debugbar.clockwork' => 'debug toolbar endpoint',
            'livewire.preview-file' => 'temporary upload preview endpoint',
            'log-viewer.folders.request-download' => 'log download endpoint',
            'log-viewer.files.request-download' => 'log download endpoint',
            'log-viewer.folders.download' => 'log download endpoint',
            'log-viewer.files.download' => 'log download endpoint',
            'log-viewer.index' => 'log viewer UI with optional path parameter',
            'vantage.jobs.show' => 'queue monitoring JSON endpoint',
            'api.webhooks.test.status' => 'JSON API endpoint',
            'api.leads.by-source' => 'JSON API endpoint',
            'api.social-config.show' => 'JSON API endpoint',
            'download.failed.rows' => 'CSV download endpoint',
            'download.sample' => 'template file download endpoint',
            'download.sample.excel' => 'template file download endpoint',
            'subscription.payment.complete' => 'payment gateway return flow',
            'member.invoice.show' => 'invoice PDF download',
            'sitemap' => 'XML sitemap file',
            'whatsapp.embedded-signup.redirect' => 'external Meta embedded-signup redirect',
            'password.reset' => 'auth provider page',
            'verification.verify' => 'auth provider page',
        ];
    }

    /**
     * @return array<string, array{url: string, panel: ?string, tenant: ?Gym, userId: int, kind: string}>
     */
    private function makeSpecialCases(): array
    {
        $blog = Blog::factory()->create();
        $cmsPage = CmsPage::factory()->create(['is_published' => true]);
        $member = GymMember::factory()->create(['gym_id' => $this->gym->id]);
        $series = BroadcastSeries::factory()->create(['gym_id' => $this->gym->id]);
        $template = WhatsAppTemplate::factory()->create(['gym_id' => $this->gym->id]);
        $broadcast = WhatsAppBroadcast::factory()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $template->id,
        ]);
        $link = ShareableReportLink::query()->create([
            'gym_id' => $this->gym->id,
            'user_id' => $this->ownerUser->id,
            'report_type' => MemberReports::class,
        ]);

        $web = fn (string $url): array => [
            'url' => $url,
            'panel' => null,
            'tenant' => $this->gym,
            'userId' => $this->ownerUser->id,
            'kind' => 'web',
        ];

        return [
            'blog.show' => $web(route('blog.show', $blog->slug)),
            'cms.page' => $web(route('cms.page', $cmsPage->slug)),
            'shared-reports.show' => $web(route('shared-reports.show', $link->token)),
            'biometric.consent.show' => $web(URL::temporarySignedRoute(
                'biometric.consent.show',
                now()->addDays(7),
                ['gym_member_id' => $member->id, 'gym_id' => $this->gym->id],
            )),
            'attendance.qr.checkin' => $web(route('attendance.qr.checkin', [
                'gymId' => $this->gym->id,
                'token' => 'page-scan-checkin-token',
            ])),
            'attendance.qr.checkout' => $web(route('attendance.qr.checkout', [
                'gymId' => $this->gym->id,
                'token' => 'page-scan-checkout-token',
            ])),
            'payments.checkout' => $web(route('payments.checkout', [
                'tenantId' => $this->gym->id,
                'order_id' => 'order_page_scan',
                'amount' => 100,
                'key' => 'rzp_test_page_scan',
            ])),
            'payments.success' => $web(route('payments.success', ['tenant' => $this->gym->id])),
            'payments.failure' => $web(route('payments.failure', ['tenant' => $this->gym->id])),
            EditGymMember::class => [
                'url' => EditGymMember::getUrl([$member], true, 'admin', $this->gym),
                'panel' => 'admin',
                'tenant' => $this->gym,
                'userId' => $this->ownerUser->id,
                'kind' => 'filament',
            ],
            ViewBroadcastSeries::class => [
                'url' => ViewBroadcastSeries::getUrl([$series], true, 'admin', $this->gym),
                'panel' => 'admin',
                'tenant' => $this->gym,
                'userId' => $this->ownerUser->id,
                'kind' => 'filament',
            ],
            MessageActivity::class => [
                'url' => MessageActivity::getUrl([], true, 'admin', $this->gym),
                'panel' => 'admin',
                'tenant' => $this->gym,
                'userId' => $this->ownerUser->id,
                'kind' => 'filament',
            ],
            MessageActivityBroadcast::class => [
                'url' => MessageActivityBroadcast::getUrl(['broadcast' => $broadcast->id], true, 'admin', $this->gym),
                'panel' => 'admin',
                'tenant' => $this->gym,
                'userId' => $this->ownerUser->id,
                'kind' => 'filament',
            ],
            ViewWhatsAppBroadcastActivity::class => [
                'url' => ViewWhatsAppBroadcastActivity::getUrl(['record' => $broadcast->id], true, 'admin', $this->gym),
                'panel' => 'admin',
                'tenant' => $this->gym,
                'userId' => $this->ownerUser->id,
                'kind' => 'filament',
            ],
        ];
    }

    /**
     * @param  array<int, array{label: string, url: string, panel: ?string, tenant: ?Gym, userId: int, kind: string}>  $targets
     * @return array<int, array{label: string, url: string, panel: ?string, tenant: ?Gym, userId: int, kind: string}>
     */
    private function filterTargets(array $targets, ?string $filter = null): array
    {
        $filter ??= getenv('PAGE_SCAN_FILTER');

        if (! is_string($filter) || trim($filter) === '') {
            return $targets;
        }

        $needles = array_values(array_filter(array_map(
            static fn (string $needle): string => strtolower(trim($needle)),
            explode(',', $filter),
        ), static fn (string $needle): bool => $needle !== ''));

        if ($needles === []) {
            return $targets;
        }

        return array_values(array_filter(
            $targets,
            static function (array $target) use ($needles): bool {
                $haystack = strtolower($target['label'] . ' ' . $target['url'] . ' ' . ($target['panel'] ?? ''));

                foreach ($needles as $needle) {
                    if (str_contains($haystack, $needle)) {
                        return true;
                    }
                }

                return false;
            },
        ));
    }

    /**
     * @param  array<int, array{label: string, url: string, panel: ?string, tenant: ?Gym, userId: int, kind: string}>  $targets
     * @return array<int, array{label: string, url: string, error: string}>
     */
    private function scanTargets(array $targets): array
    {
        $failures = [];

        foreach ($targets as $target) {
            Auth::guard('web')->loginUsingId($target['userId']);
            Auth::shouldUse('web');
            Filament::setCurrentPanel(null);
            Filament::setTenant(null, true);

            if ($target['panel'] !== null) {
                Filament::setCurrentPanel(Filament::getPanel($target['panel']));
            }
            if ($target['tenant'] !== null) {
                Filament::setTenant($target['tenant'], true);
            }
            setPermissionsTeamId($target['panel'] === 'super-admin' ? null : $this->gym->id);

            $this->withoutExceptionHandling();

            try {
                $response = $this->get($target['url']);

                if ($response->getStatusCode() >= 500) {
                    $failures[] = [
                        'label' => $target['label'],
                        'url' => $target['url'],
                        'error' => 'HTTP ' . $response->getStatusCode(),
                    ];
                }
            } catch (NotFoundHttpException|AuthorizationException) {
                // Expected permission/route gating is not a page crash.
            } catch (HttpException $e) {
                if ($e->getStatusCode() >= 500) {
                    $failures[] = [
                        'label' => $target['label'],
                        'url' => $target['url'],
                        'error' => get_class($e) . ': HTTP ' . $e->getStatusCode() . ' ' . $e->getMessage(),
                    ];
                }
            } catch (Throwable $e) {
                $failures[] = [
                    'label' => $target['label'],
                    'url' => $target['url'],
                    'error' => get_class($e) . ': ' . $e->getMessage(),
                ];
            } finally {
                $this->withExceptionHandling();
                app()->instance('redirect', $this->originalRedirector);
            }
        }

        return $failures;
    }

    /**
     * @param  array<int, array{label: string, url: string, error: string}>  $failures
     */
    private function formatFailures(array $failures, int $visited): string
    {
        if ($failures === []) {
            return "{$visited} pages visited, no server errors.";
        }

        $lines = array_map(
            fn (array $failure): string => sprintf('%s | %s | %s', $failure['label'], $failure['url'], $failure['error']),
            $failures,
        );

        return count($failures) . ' pages returned server errors:' . PHP_EOL
            . implode(PHP_EOL, $lines) . PHP_EOL
            . "{$visited} pages visited";
    }

    /**
     * @return array<int, array{label: string, url: string, panel: ?string, tenant: ?Gym, userId: int, kind: string}>
     */
    private function discoverTargets(): array
    {
        $targets = [];
        $seen = [];
        $special = $this->makeSpecialCases();

        foreach (Filament::getPanels() as $panel) {
            $panelId = $panel->getId();
            Filament::setCurrentPanel($panel);

            $tenant = $panel->hasTenancy() ? $this->gym : null;
            $pages = $panel->getPages();
            $pageUrlOverrides = [];

            $registrationPage = $panel->getTenantRegistrationPage();
            if ($registrationPage !== null) {
                $pages[] = $registrationPage;
                $pageUrlOverrides[$registrationPage] = route("filament.{$panelId}.tenant.registration");
            }

            $profilePage = $panel->getTenantProfilePage();
            if ($profilePage !== null) {
                $pages[] = $profilePage;
                $pageUrlOverrides[$profilePage] = route("filament.{$panelId}.tenant.profile", [
                    'tenant' => $tenant?->slug,
                ]);
            }

            foreach ($panel->getResources() as $resourceClass) {
                foreach ($resourceClass::getPages() as $registration) {
                    $pages[] = $registration->getPage();
                }
            }

            foreach ($panel->getClusteredComponents() as $components) {
                foreach ($components as $component) {
                    if (is_subclass_of($component, Page::class)) {
                        $pages[] = $component;
                    } elseif (is_subclass_of($component, Resource::class)) {
                        foreach ($component::getPages() as $registration) {
                            $pages[] = $registration->getPage();
                        }
                    }
                }
            }

            $user = match ($panelId) {
                'admin' => $this->ownerUser,
                'staff' => $this->managerUser,
                'super-admin' => $this->superAdminUser,
                default => null,
            };

            foreach (array_unique($pages) as $pageClass) {
                if (is_subclass_of($pageClass, Cluster::class)) {
                    continue;
                }

                $case = $special[$pageClass] ?? null;
                $override = $pageUrlOverrides[$pageClass] ?? null;

                try {
                    $url = $case['url'] ?? $override ?? $pageClass::getUrl([], true, $panelId, $tenant);
                } catch (Throwable) {
                    continue;
                }

                if ($override === null) {
                    $route = Route::getRoutes()->getByName($pageClass::getRouteName($panelId));
                    if ($route?->getActionName() !== ltrim($pageClass, '\\')) {
                        continue;
                    }
                }

                $key = $panelId . '|' . $url;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;

                $targets[] = [
                    'label' => $pageClass,
                    'url' => $url,
                    'panel' => $case['panel'] ?? $panelId,
                    'tenant' => $case['tenant'] ?? $tenant,
                    'userId' => $case['userId'] ?? ($user?->id ?? $this->ownerUser->id),
                    'kind' => 'filament',
                ];
            }
        }

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();

            if ($name === null
                || str_starts_with($name, 'filament.')
                || in_array($name, ['login', 'logout', 'register', 'password.request', 'password.email', 'password.reset', 'password.confirm', 'verification.notice', 'verification.verify', 'verification.resend'], true)
                || str_contains($route->uri(), '/api/')
                || str_starts_with($route->uri(), 'api/')
                || str_contains($route->uri(), 'iclock')
                || str_contains($name, 'download')
                || str_contains($route->uri(), 'webhook')) {
                continue;
            }

            $case = $special[$name] ?? null;

            if ($case !== null) {
                $url = $case['url'];
            } else {
                try {
                    $url = route($name);
                } catch (Throwable) {
                    continue;
                }

                if (str_contains($url, '{')) {
                    continue;
                }
            }

            $key = 'web|' . $url;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $targets[] = [
                'label' => $name,
                'url' => $url,
                'panel' => $case['panel'] ?? null,
                'tenant' => $case['tenant'] ?? $this->gym,
                'userId' => $case['userId'] ?? $this->ownerUser->id,
                'kind' => 'web',
            ];
        }

        return $targets;
    }
}
