<?php

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProfessorCourseTest extends TestCase
{

    public function testProfessorCourse()
    {
        $professorId = 1;

        Http::fake([
            "/api/professor_course/{$professorId}" => Http::response([
                'courseName'      => 'Test Course',
                'courseInfo'      => 'Test Info',
                'courseStartTime' => '1000',
                'courseEndTime'   => '1200',
            ], 200)
        ]);

        $response = $this->getJson('/api/professor_course/' . $professorId);
        $response->assertStatus(200)
            ->assertJsonStructure([
                [
                    'courseName',
                    'courseInfo',
                    'courseStartTime',
                    'courseEndTime'
                ]
            ]);
    }

    public function testDeleteCourse()
    {
        $courseId = 1;

        Http::fake([
            "api/course/{$courseId}" => Http::response([
                'code'    => 200,
                'message' => '刪除成功',
            ], 200),
        ]);

        $response = $this->deleteJson("/api/course/{$courseId}");

        $response->assertStatus(200)
            ->assertJson([
                'code'    => 200,
                'message' => '刪除成功'
            ]);
    }

    public function testCreateProfessor()
    {
        $data = [
            'professorName'  => 'John Doe',
            'professorEmail' => 'john@example.com',
            'canCourseId'    => [1, 2, 4]
        ];

        Http::fake([
            '/api/professor' => Http::response([
                'code'    => 200,
                'message' => '新增成功'
            ], 200),
        ]);

        $response = $this->postJson('/api/professor', $data);

        $response->assertStatus(200)
            ->assertJson([
                'code'    => 200,
                'message' => '新增成功'
            ]);
    }
}