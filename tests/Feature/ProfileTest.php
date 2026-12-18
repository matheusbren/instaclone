<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->ana = User::factory()->create(['name' => 'Ana', 'username' => 'ana']);
        Sanctum::actingAs($this->ana);
    }

    public function test_perfil_de_outra_pessoa_mostra_os_contadores_e_esconde_o_email(): void
    {
        $bia = User::factory()->hasPosts(3)->create(['username' => 'bia']);
        $this->ana->following()->attach($bia);

        $this->getJson('/api/users/bia')
            ->assertOk()
            ->assertJsonPath('data.username', 'bia')
            ->assertJsonPath('data.posts_count', 3)
            ->assertJsonPath('data.followers_count', 1)
            ->assertJsonPath('data.is_following', true)
            ->assertJsonMissingPath('data.email');
    }

    public function test_perfil_que_nao_existe_responde_404(): void
    {
        $this->getJson('/api/users/ninguem')->assertNotFound();
    }

    #[DataProvider('usernamesQueOCadastroAceita')]
    public function test_o_perfil_abre_com_todo_username_que_o_cadastro_aceita(string $username): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Nova Pessoa',
            'username' => $username,
            'email' => 'nova@example.com',
            'password' => 'senha-segura',
            'password_confirmation' => 'senha-segura',
        ])->assertCreated();

        $this->getJson('/api/users/'.rawurlencode($username))
            ->assertOk()
            ->assertJsonPath('data.username', $username);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function usernamesQueOCadastroAceita(): array
    {
        return [
            'com hífen' => ['ana-maria'],
            'com acento' => ['joão'],
            'com 30 letras' => [str_repeat('a', 30)],
        ];
    }

    public function test_edita_o_proprio_perfil(): void
    {
        $this->putJson('/api/users/me', ['name' => 'Ana Lima', 'username' => 'ana_lima', 'bio' => 'Oi!'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Ana Lima')
            ->assertJsonPath('data.username', 'ana_lima')
            ->assertJsonPath('data.bio', 'Oi!');

        $this->assertDatabaseHas('users', ['id' => $this->ana->id, 'username' => 'ana_lima', 'bio' => 'Oi!']);
    }

    public function test_pode_salvar_o_perfil_sem_trocar_o_username(): void
    {
        $this->putJson('/api/users/me', ['username' => 'ana', 'bio' => 'Só mudei a bio'])->assertOk();
    }

    public function test_nao_pega_o_username_de_outra_pessoa(): void
    {
        User::factory()->create(['username' => 'bia']);

        $this->putJson('/api/users/me', ['username' => 'bia'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('username');
    }

    public function test_nao_edita_o_perfil_de_outra_pessoa(): void
    {
        $bia = User::factory()->create(['name' => 'Bia']);

        $this->putJson("/api/users/{$bia->id}", ['name' => 'Trocado'])->assertForbidden();

        $this->assertSame('Bia', $bia->fresh()->name);
    }

    public function test_o_avatar_novo_substitui_o_antigo_no_disco(): void
    {
        $this->enviarAvatar('primeiro.jpg');
        $antigo = $this->ana->fresh()->avatar;
        Storage::disk('public')->assertExists($antigo);

        $this->enviarAvatar('segundo.jpg');
        $novo = $this->ana->fresh()->avatar;

        Storage::disk('public')->assertExists($novo);
        Storage::disk('public')->assertMissing($antigo);
    }

    public function test_o_avatar_precisa_ser_imagem(): void
    {
        $this->postJson('/api/users/me/avatar', [
            'avatar' => UploadedFile::fake()->create('contrato.pdf', 10, 'application/pdf'),
        ])->assertUnprocessable()->assertJsonValidationErrors('avatar');
    }

    public function test_o_endereco_do_avatar_aponta_para_o_disco_onde_ele_foi_salvo(): void
    {
        config(['filesystems.default' => 's3']);
        Storage::fake('s3', ['url' => 'http://outro-disco.test']);
        Storage::fake('public', ['url' => 'http://api.test/storage']);

        $url = $this->enviarAvatar('foto.jpg')->json('data.avatar_url');

        $this->assertSame('http://api.test/storage/'.$this->ana->fresh()->avatar, $url);
    }

    public function test_busca_por_nome_e_por_username(): void
    {
        User::factory()->create(['name' => 'Carla Souza', 'username' => 'cacau']);
        User::factory()->create(['name' => 'Outra Pessoa', 'username' => 'souza_99']);
        User::factory()->create(['name' => 'Diego', 'username' => 'diego']);

        $achados = $this->getJson('/api/users/search?q=souza')->assertOk()->json('data.*.username');

        $this->assertEqualsCanonicalizing(['cacau', 'souza_99'], $achados);
    }

    public function test_busca_vazia_e_recusada(): void
    {
        $this->getJson('/api/users/search?q=')->assertUnprocessable()->assertJsonValidationErrors('q');
    }

    public function test_sugestoes_deixam_de_fora_a_propria_pessoa_e_quem_ela_ja_segue(): void
    {
        $seguida = User::factory()->create();
        $desconhecida = User::factory()->create();
        $this->ana->following()->attach($seguida);

        $sugeridos = $this->getJson('/api/users/suggestions')->assertOk()->json('data.*.id');

        $this->assertSame([$desconhecida->id], $sugeridos);
    }

    private function enviarAvatar(string $nome): TestResponse
    {
        return $this->postJson('/api/users/me/avatar', ['avatar' => UploadedFile::fake()->image($nome)])
            ->assertOk();
    }
}
