<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PostGenerateTest extends TestCase
{
    use RefreshDatabase;

    public function test_post_copy_is_generated_via_openrouter(): void
    {
        config([
            'services.openrouter.api_key' => 'test-key',
            'services.openrouter.model' => 'google/gemini-2.0-flash-001',
        ]);

        Http::fake([
            'openrouter.ai/*' => Http::response([
                'choices' => [
                    [
                        'message' => [
                            'content' => json_encode([
                                'title' => 'Summer AC Service',
                                'description' => "20% off this week.\nBook now!",
                                'hashtags' => ['ACService', 'Chennai'],
                            ]),
                        ],
                    ],
                ],
            ]),
        ]);

        $response = $this
            ->actingAs(User::factory()->create())
            ->postJson('/posts/generate', [
                'prompt' => 'Summer AC service offer in Chennai, 20% off this week',
                'platforms' => ['facebook', 'instagram'],
            ]);

        $response
            ->assertOk()
            ->assertJson([
                'success' => true,
                'title' => 'Summer AC Service',
                'description' => "20% off this week.\nBook now!",
                'hashtags' => '#ACService #Chennai',
            ]);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://openrouter.ai/api/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer test-key')
                && $request['model'] === 'google/gemini-2.0-flash-001'
                && $request['response_format'] === ['type' => 'json_object']
                && $request['messages'][0]['role'] === 'system'
                && $request['messages'][1]['role'] === 'user'
                && $request['messages'][1]['content'] === 'Summer AC service offer in Chennai, 20% off this week';
        });
    }

    public function test_generation_fails_when_openrouter_key_is_missing(): void
    {
        config(['services.openrouter.api_key' => null]);

        Http::fake();

        $response = $this
            ->actingAs(User::factory()->create())
            ->postJson('/posts/generate', [
                'prompt' => 'Test prompt',
            ]);

        $response
            ->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'OPENROUTER_API_KEY is not configured.',
            ]);

        Http::assertNothingSent();
    }
}
