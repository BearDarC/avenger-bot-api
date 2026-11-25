<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiDocsAccessTest extends TestCase
{
    public function test_api_docs_are_forbidden_in_production_environment(): void
    {
        $this->app['env'] = 'production';

        $this->get('/docs/api')->assertStatus(403);
        $this->getJson('/docs/api.json')->assertStatus(403);
    }

    public function test_api_docs_are_forbidden_in_testing_environment(): void
    {
        $this->get('/docs/api')->assertStatus(403);
        $this->getJson('/docs/api.json')->assertStatus(403);
    }

    public function test_api_docs_are_accessible_in_local_environment_and_exclude_webhooks(): void
    {
        $this->app['env'] = 'local';

        $this->get('/docs/api')->assertStatus(200);

        $response = $this->getJson('/docs/api.json');
        $response->assertStatus(200);

        $spec = $response->json();
        $paths = array_keys($spec['paths'] ?? []);

        $this->assertContains('/heroes', $paths);
        $this->assertContains('/bosses', $paths);
        $this->assertContains('/auth/verify', $paths);
        $this->assertContains('/typos/groups', $paths);

        $this->assertNotContains('/line', $paths);
        $this->assertNotContains('/telegram', $paths);
        $this->assertNotContains('/info', $paths);

        $this->assertArrayHasKey('AdminTokenAuth', $spec['components']['securitySchemes'] ?? []);
    }
}
