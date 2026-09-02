<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        // Root '/' is intentionally redirected to '/choose-role' by design;
        // do not assert 200 here. Follow the redirect to confirm landing page.
        $response = $this->get('/');

        $response->assertRedirect('/choose-role');
        $response->assertStatus(302);

        $welcome = $this->get($response->headers->get('Location'));

        $welcome->assertOk();
    }
}
