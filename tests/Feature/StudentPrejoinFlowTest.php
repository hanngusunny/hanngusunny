<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\StudentSessionActionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery;
use Tests\TestCase;

class StudentPrejoinFlowTest extends TestCase
{
    use DatabaseTransactions;

    public function test_join_route_forwards_prejoin_confirmation_and_keeps_legacy_join(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $actions = Mockery::mock(StudentSessionActionService::class);
        $actions->shouldReceive('join')
            ->once()
            ->with('session-code', (int) $student->id, true)
            ->andReturn(redirect('/lop-hoc-online/25/vao'));
        $actions->shouldReceive('join')
            ->once()
            ->with('session-code', (int) $student->id, false)
            ->andReturn(redirect('/lop-hoc-online/25/phong-cho'));
        $this->app->instance(StudentSessionActionService::class, $actions);

        $this->actingAs($student)
            ->post(route('student.session.join', 'session-code'), ['prejoin' => '1'])
            ->assertRedirect('/lop-hoc-online/25/vao');

        $this->post(route('student.session.join', 'session-code'))
            ->assertRedirect('/lop-hoc-online/25/phong-cho');
    }
}
