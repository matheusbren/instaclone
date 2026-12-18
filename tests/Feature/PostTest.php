<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PostTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->ana = User::factory()->create();
        Sanctum::actingAs($this->ana);
    }

    public function test_cria_o_post_e_guarda_a_imagem(): void
    {
        $this->publicar(['caption' => 'Pôr do sol'])
            ->assertCreated()
            ->assertJsonPath('caption', 'Pôr do sol')
            ->assertJsonPath('user.id', $this->ana->id)
            ->assertJsonPath('liked_by_me', false);

        Storage::disk('public')->assertExists(Post::sole()->image_path);
    }

    public function test_o_post_novo_ja_vem_com_os_contadores_em_zero(): void
    {
        $this->publicar()
            ->assertCreated()
            ->assertJsonPath('likes_count', 0)
            ->assertJsonPath('comments_count', 0);
    }

    public function test_o_endereco_da_imagem_aponta_para_o_disco_onde_ela_foi_salva(): void
    {
        config(['filesystems.default' => 's3']);
        Storage::fake('s3', ['url' => 'http://outro-disco.test']);
        Storage::fake('public', ['url' => 'http://api.test/storage']);

        $url = $this->publicar()->assertCreated()->json('image_url');

        $this->assertSame('http://api.test/storage/'.Post::sole()->image_path, $url);
    }

    public function test_nao_cria_post_sem_imagem(): void
    {
        $this->postJson('/api/posts', ['caption' => 'Só texto'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('image');

        $this->assertDatabaseEmpty('posts');
    }

    public function test_nao_cria_post_com_arquivo_que_nao_e_imagem(): void
    {
        $this->publicar(['image' => UploadedFile::fake()->create('nota.pdf', 10, 'application/pdf')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('image');

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_nao_cria_post_com_legenda_longa_demais(): void
    {
        $this->publicar(['caption' => str_repeat('a', 2201)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('caption');
    }

    public function test_mostra_um_post(): void
    {
        $post = Post::factory()->create();

        $this->getJson("/api/posts/{$post->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $post->id)
            ->assertJsonPath('data.user.id', $post->user_id);
    }

    public function test_edita_a_legenda_do_proprio_post(): void
    {
        $post = Post::factory()->for($this->ana)->create();

        $this->putJson("/api/posts/{$post->id}", ['caption' => 'Legenda nova'])
            ->assertOk()
            ->assertJsonPath('data.caption', 'Legenda nova');

        $this->assertSame('Legenda nova', $post->fresh()->caption);
    }

    public function test_nao_edita_o_post_de_outra_pessoa(): void
    {
        $post = Post::factory()->create(['caption' => 'Original']);

        $this->putJson("/api/posts/{$post->id}", ['caption' => 'Trocada'])->assertForbidden();

        $this->assertSame('Original', $post->fresh()->caption);
    }

    public function test_apagar_o_proprio_post_tambem_apaga_o_arquivo(): void
    {
        $this->publicar()->assertCreated();
        $post = Post::sole();

        $this->deleteJson("/api/posts/{$post->id}")->assertOk();

        $this->assertModelMissing($post);
        Storage::disk('public')->assertMissing($post->image_path);
    }

    public function test_nao_apaga_o_post_de_outra_pessoa(): void
    {
        $imagem = UploadedFile::fake()->image('foto.jpg')->store('posts', 'public');
        $post = Post::factory()->create(['image_path' => $imagem]);

        $this->deleteJson("/api/posts/{$post->id}")->assertForbidden();

        $this->assertModelExists($post);
        Storage::disk('public')->assertExists($imagem);
    }

    public function test_lista_so_os_posts_da_pessoa_do_mais_novo_para_o_mais_velho(): void
    {
        $this->freezeSecond();
        [$primeiro, $segundo] = Post::factory()->count(2)->for($this->ana)->create();
        Post::factory()->create();

        $this->getJson("/api/users/{$this->ana->id}/posts")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$segundo->id, $primeiro->id]);
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    private function publicar(array $dados = []): TestResponse
    {
        return $this->postJson('/api/posts', [
            'image' => UploadedFile::fake()->image('foto.jpg'),
            ...$dados,
        ]);
    }
}
