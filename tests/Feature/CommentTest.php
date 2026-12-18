<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CommentTest extends TestCase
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

    public function test_comentar_soma_no_contador_do_post(): void
    {
        $this->postJson("/api/posts/{$this->post->id}/comments", ['body' => 'Que foto!'])
            ->assertCreated()
            ->assertJsonPath('body', 'Que foto!')
            ->assertJsonPath('user.id', $this->ana->id);

        $this->getJson("/api/posts/{$this->post->id}")->assertJsonPath('data.comments_count', 1);
    }

    public function test_comentario_vazio_ou_longo_demais_e_recusado(): void
    {
        foreach (['', str_repeat('a', 1001)] as $texto) {
            $this->postJson("/api/posts/{$this->post->id}/comments", ['body' => $texto])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('body');
        }

        $this->assertDatabaseEmpty('comments');
        $this->assertSame(0, $this->post->fresh()->comments_count);
    }

    public function test_lista_so_os_comentarios_do_post_do_mais_novo_para_o_mais_velho(): void
    {
        $this->freezeSecond();
        [$primeiro, $segundo] = Comment::factory()->count(2)->for($this->post)->create();
        Comment::factory()->create();

        $this->getJson("/api/posts/{$this->post->id}/comments")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$segundo->id, $primeiro->id]);
    }

    public function test_edita_o_proprio_comentario(): void
    {
        $comentario = Comment::factory()->for($this->ana)->create();

        $this->putJson("/api/comments/{$comentario->id}", ['body' => 'Corrigido'])
            ->assertOk()
            ->assertJsonPath('data.body', 'Corrigido');
    }

    public function test_apagar_o_proprio_comentario_tira_do_contador(): void
    {
        $id = $this->postJson("/api/posts/{$this->post->id}/comments", ['body' => 'Ops'])->json('id');

        $this->deleteJson("/api/comments/{$id}")->assertOk();

        $this->assertDatabaseEmpty('comments');
        $this->assertSame(0, $this->post->fresh()->comments_count);
    }

    public function test_nao_mexe_no_comentario_de_outra_pessoa(): void
    {
        $comentario = Comment::factory()->create(['body' => 'Original']);

        $this->putJson("/api/comments/{$comentario->id}", ['body' => 'Trocado'])->assertForbidden();
        $this->deleteJson("/api/comments/{$comentario->id}")->assertForbidden();

        $this->assertSame('Original', $comentario->fresh()->body);
    }
}
