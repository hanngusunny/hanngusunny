<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PwaShellTest extends TestCase
{
    use DatabaseTransactions;

    public function test_pwa_manifest_and_service_worker_shell_are_available(): void
    {
        $this->get(route('pwa.manifest'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json; charset=UTF-8')
            ->assertJsonPath('display', 'standalone')
            ->assertJsonPath('scope', url('/app'));

        $this->get(route('pwa.sw'))
            ->assertOk()
            ->assertHeader('Service-Worker-Allowed', '/app')
            ->assertSee('sunny-pwa-v7')
            ->assertSee('Bạn đang ngoại tuyến')
            ->assertDontSee("url.pathname.startsWith('/app') || url.pathname.includes('/assets/')");
    }

    public function test_guest_pwa_entry_and_login_screen_are_reachable(): void
    {
        $this->get(route('pwa.entry'))->assertRedirect(route('pwa.login'));
        $this->get(route('pwa.login'))->assertOk()->assertSee('pwa-install.js');
    }

    public function test_student_pwa_navigation_screens_render_without_a_course(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $this->actingAs($student);

        foreach ([
            'pwa.home',
            'pwa.courses',
            'pwa.zoom',
            'pwa.assessments',
            'pwa.profile',
            'pwa.evaluations',
        ] as $routeName) {
            $this->get(route($routeName))->assertOk();
        }
    }

    public function test_pwa_navigation_renders_for_each_supported_role(): void
    {
        foreach (['student', 'teacher', 'admin'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user);

            foreach (['pwa.home', 'pwa.courses', 'pwa.zoom', 'pwa.assessments', 'pwa.profile'] as $routeName) {
                $this->get(route($routeName))->assertOk();
            }

            $evaluationResponse = $this->get(route('pwa.evaluations'));
            if ($role === 'student') {
                $evaluationResponse->assertOk();
            } else {
                $evaluationResponse->assertRedirect(route('pwa.profile'));
            }
        }
    }
}
