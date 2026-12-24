<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PwaShellTest extends TestCase
{
    use DatabaseTransactions;

    public function test_unified_pwa_manifest_and_service_workers_are_available(): void
    {
        $rootUrl = rtrim(url('/'), '/').'/';

        foreach ([route('pwa.manifest.root'), route('pwa.manifest.json'), route('pwa.manifest')] as $manifestUrl) {
            $response = $this->get($manifestUrl)
                ->assertOk()
                ->assertHeader('Content-Type', 'application/manifest+json; charset=UTF-8')
                ->assertJsonPath('display', 'standalone')
                ->assertJsonPath('start_url', $rootUrl)
                ->assertJsonPath('scope', $rootUrl)
                ->assertJsonPath('id', $rootUrl)
                ->assertJsonPath('background_color', '#EFF5FD')
                ->assertJsonPath('theme_color', '#EFF5FD');

            $icons = $response->json('icons');
            $this->assertIsArray($icons);
            $this->assertGreaterThanOrEqual(5, count($icons));

            $purposes = array_column($icons, 'purpose');
            $this->assertContains('any', $purposes);
            $this->assertContains('maskable', $purposes);

            foreach ($icons as $icon) {
                $path = (string) parse_url((string) ($icon['src'] ?? ''), PHP_URL_PATH);
                $this->assertFileExists(public_path(ltrim($path, '/')));
            }
        }

        $rootSw = $this->get(route('pwa.sw.root'))
            ->assertOk()
            ->assertHeader('Service-Worker-Allowed', '/')
            ->assertSee('sunny-web-')
            ->assertSee('sunny-pwa-')
            ->assertSee('Bạn đang ngoại tuyến')
            ->assertSee("url.searchParams.has('ping')", false)
            ->assertSee('/lop-hoc-online/');

        $this->assertStringContainsString('no-store', (string) $rootSw->headers->get('Cache-Control'));

        $legacySw = $this->get(route('pwa.sw'))
            ->assertOk()
            ->assertHeader('Service-Worker-Allowed', '/app')
            ->assertSee('sunny-pwa-')
            ->assertSee('skipWaiting');

        $this->assertStringContainsString('no-store', (string) $legacySw->headers->get('Cache-Control'));
    }

    public function test_guest_login_and_legacy_pwa_entry_use_unified_mobile_web_ui(): void
    {
        $this->get(route('pwa.entry'))->assertRedirect(route('login'));
        $this->get(route('pwa.login'))->assertRedirect(route('login'));

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('viewport-fit=cover')
            ->assertSee('rel="manifest"', false)
            ->assertSee('apple-mobile-web-app-capable', false)
            ->assertSee('apple-touch-icon', false)
            ->assertSee('pwa-register.js')
            ->assertSee('pwa-install.js');
    }

    public function test_legacy_pwa_routes_redirect_each_role_to_unified_mobile_web_screens(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $this->actingAs($student);

        $this->withSession(['pwa_client' => true])
            ->get(route('pwa.entry'))
            ->assertRedirect(route('overview'))
            ->assertSessionMissing('pwa_client');

        $this->get(route('pwa.home'))->assertRedirect(route('overview'));
        $this->get(route('pwa.zoom'))->assertRedirect(route('overview'));
        $this->get(route('pwa.assessments'))->assertRedirect(route('student.assessments'));
        $this->get(route('pwa.profile'))->assertRedirect(route('profile.show'));
        $this->get(route('pwa.evaluations'))->assertRedirect(route('student.evaluations'));

        $this->get(route('student.assessments'))->assertRedirect(route('overview'));

        foreach (['overview', 'student.evaluations', 'student.video-library', 'school-rules.show'] as $routeName) {
            $this->get(route($routeName))
                ->assertOk()
                ->assertSee('viewport-fit=cover')
                ->assertSee('rel="manifest"', false)
                ->assertSee('pwa-register.js');
        }

        foreach (['profile.show', 'profile.password', 'notifications.index'] as $secondaryRoute) {
            $this->get(route($secondaryRoute))
                ->assertOk()
                ->assertSee('data-pwa-back', false);
        }

        $teacher = User::factory()->create(['role' => 'teacher']);
        $this->actingAs($teacher);
        $this->get(route('pwa.home'))->assertRedirect(route('dashboard'));
        $this->get(route('pwa.courses'))->assertRedirect(route('teacher.course.index'));
        $this->get(route('pwa.zoom'))->assertRedirect(route('classroom.index'));
        $this->get(route('pwa.assessments'))->assertRedirect(route('teacher.grading'));
        $this->get(route('pwa.evaluations'))->assertRedirect(route('profile.show'));

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        $this->get(route('pwa.home'))->assertRedirect(route('admin.programs.index'));
        $this->get(route('pwa.courses'))->assertRedirect(route('admin.courses.index'));
        $this->get(route('pwa.zoom'))->assertRedirect(route('admin.classrooms.index'));
        $this->get(route('pwa.evaluations'))->assertRedirect(route('profile.show'));
    }

    public function test_student_mobile_figma_shell_is_scoped_only_to_students(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $this->actingAs($student);

        $this->get(route('overview'))
            ->assertOk()
            ->assertSee('is-student-mobile', false)
            ->assertSee('student-mobile-figma.css')
            ->assertSee('student-mobile-figma.js')
            ->assertSee('id="snMobileMoreTabBtn"', false)
            ->assertSee('id="snMobileMoreView"', false)
            ->assertSee('id="snMobileSettingsSheet"', false)
            ->assertSee('id="snMobileLogoutSheet"', false);

        foreach (['notifications.index', 'profile.show', 'profile.password', 'student.video-library', 'school-rules.show'] as $subRoute) {
            $this->get(route($subRoute))
                ->assertOk()
                ->assertSee('is-student-subpage', false)
                ->assertSee('sn-m-subbar-left', false);
        }

        $teacher = User::factory()->create(['role' => 'teacher']);
        $this->actingAs($teacher);
        $this->get(route('profile.show'))
            ->assertOk()
            ->assertDontSee('is-student-mobile', false)
            ->assertDontSee('student-mobile-figma.css')
            ->assertDontSee('id="snMobileMoreTabBtn"', false);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        $this->get(route('profile.show'))
            ->assertOk()
            ->assertDontSee('is-student-mobile', false)
            ->assertDontSee('student-mobile-figma.css')
            ->assertDontSee('id="snMobileSettingsSheet"', false);
    }
}
