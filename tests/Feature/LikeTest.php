<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LikeTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;

    private Post $post;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ana = User::factory()->create();
        $this->post = Post::factory()->create();
        Sanctum::actingAs($this->ana);
    }

    public function test_curtir_soma_no_contador(): void
    {
        $this->postJson("/api/posts/{$this->post->id}/like")
            ->assertOk()
            ->assertExactJson(['likes_count' => 1]);

        $this->getJson("/api/posts/{$this->post->id}")
            ->assertJsonPath('data.likes_count', 1)
            ->assertJsonPath('data.liked_by_me', true);
    }

    public function test_curtir_duas_vezes_conta_uma(): void
    {
        $this->postJson("/api/posts/{$this->post->id}/like")->assertOk();
        $this->postJson("/api/posts/{$this->post->id}/like")
            ->assertOk()
            ->assertExactJson(['likes_count' => 1]);

        $this->assertDatabaseCount('likes', 1);
    }

    public function test_descurtir_tira_do_contador(): void
    {
        $this->postJson("/api/posts/{$this->post->id}/like")->assertOk();

        $this->deleteJson("/api/posts/{$this->post->id}/like")
            ->assertOk()
            ->assertExactJson(['likes_count' => 0]);

        $this->assertDatabaseEmpty('likes');
    }

    public function test_descurtir_sem_ter_curtido_nao_mexe_no_contador(): void
    {
        $this->deleteJson("/api/posts/{$this->post->id}/like")
            ->assertOk()
            ->assertExactJson(['likes_count' => 0]);
    }

    public function test_lista_quem_curtiu(): void
    {
        $this->postJson("/api/posts/{$this->post->id}/like")->assertOk();

        $this->getJson("/api/posts/{$this->post->id}/likers")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$this->ana->id]);
    }
}
