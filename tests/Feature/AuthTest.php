<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_cadastro_cria_a_conta_e_devolve_um_token_que_funciona(): void
    {
        $resposta = $this->postJson('/api/auth/register', $this->cadastro());

        $resposta->assertCreated()->assertJsonPath('user.username', 'ana_maria');
        $this->assertDatabaseHas('users', ['username' => 'ana_maria', 'email' => 'ana@example.com']);

        $this->withToken($resposta->json('access_token'))
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.username', 'ana_maria');
    }

    /**
     * @param  array<string, string>  $mudanca
     */
    #[DataProvider('cadastrosInvalidos')]
    public function test_cadastro_recusa_dado_invalido(array $mudanca, string $campo): void
    {
        User::factory()->create(['username' => 'ja_existe', 'email' => 'ja@example.com']);

        $this->postJson('/api/auth/register', $this->cadastro($mudanca))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($campo);

        $this->assertDatabaseCount('users', 1);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function cadastrosInvalidos(): array
    {
        return [
            'username repetido' => [['username' => 'ja_existe'], 'username'],
            'username com espaço' => [['username' => 'ana maria'], 'username'],
            'username maior que o da edição de perfil' => [['username' => str_repeat('a', 31)], 'username'],
            'e-mail repetido' => [['email' => 'ja@example.com'], 'email'],
            'e-mail sem arroba' => [['email' => 'ana'], 'email'],
            'senha curta' => [['password' => '1234567', 'password_confirmation' => '1234567'], 'password'],
            'confirmação diferente' => [['password_confirmation' => 'outra-senha'], 'password'],
        ];
    }

    public function test_login_com_a_senha_certa_devolve_um_token_que_funciona(): void
    {
        $ana = User::factory()->create(['password' => 'senha-da-ana']);

        $resposta = $this->postJson('/api/auth/login', [
            'email' => $ana->email,
            'password' => 'senha-da-ana',
        ]);

        $resposta->assertOk()->assertJsonPath('user.id', $ana->id);

        $this->esquecerQuemEntrou();
        $this->withToken($resposta->json('access_token'))
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $ana->id);
    }

    public function test_login_com_a_senha_errada_nao_devolve_token(): void
    {
        $ana = User::factory()->create(['password' => 'senha-da-ana']);

        $this->postJson('/api/auth/login', ['email' => $ana->email, 'password' => 'senha-errada'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email')
            ->assertJsonMissingPath('access_token');
    }

    public function test_me_devolve_a_propria_conta_com_os_contadores(): void
    {
        $ana = User::factory()->hasPosts(2)->create();
        $ana->followers()->attach(User::factory()->create());

        $this->withToken($ana->createToken('api')->plainTextToken)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', $ana->email)
            ->assertJsonPath('data.posts_count', 2)
            ->assertJsonPath('data.followers_count', 1)
            ->assertJsonPath('data.following_count', 0);
    }

    public function test_logout_invalida_o_token(): void
    {
        $token = User::factory()->create()->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson('/api/auth/logout')->assertOk();

        $this->esquecerQuemEntrou();
        $this->withToken($token)->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_refresh_troca_o_token_e_o_antigo_para_de_funcionar(): void
    {
        $antigo = User::factory()->create()->createToken('api')->plainTextToken;

        $novo = $this->withToken($antigo)
            ->postJson('/api/auth/refresh')
            ->assertOk()
            ->assertJsonStructure(['access_token'])
            ->json('access_token');

        $this->esquecerQuemEntrou();
        $this->withToken($antigo)->getJson('/api/auth/me')->assertUnauthorized();

        $this->esquecerQuemEntrou();
        $this->withToken($novo)->getJson('/api/auth/me')->assertOk();
    }

    public function test_sem_token_responde_401_mesmo_sem_o_cabecalho_de_json(): void
    {
        $this->get('/api/feed')
            ->assertUnauthorized()
            ->assertJson(['message' => 'Unauthenticated.']);
    }

    /**
     * @param  array<string, string>  $mudanca
     * @return array<string, string>
     */
    private function cadastro(array $mudanca = []): array
    {
        return [
            'name' => 'Ana Maria',
            'username' => 'ana_maria',
            'email' => 'ana@example.com',
            'password' => 'senha-da-ana',
            'password_confirmation' => 'senha-da-ana',
            ...$mudanca,
        ];
    }

    /**
     * No teste, a mesma aplicação atende todos os pedidos e lembra quem entrou no
     * anterior. Na vida real, cada pedido começa do zero.
     */
    private function esquecerQuemEntrou(): void
    {
        $this->app['auth']->forgetGuards();
    }
}
