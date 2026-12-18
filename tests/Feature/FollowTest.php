<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FollowTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;

    private User $bia;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ana = User::factory()->create();
        $this->bia = User::factory()->create();
        Sanctum::actingAs($this->ana);
    }

    public function test_seguir_aparece_nas_listas_das_duas_pessoas(): void
    {
        $this->postJson("/api/users/{$this->bia->id}/follow")->assertOk();

        $this->getJson("/api/users/{$this->bia->id}/followers")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$this->ana->id]);
        $this->getJson("/api/users/{$this->ana->id}/following")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$this->bia->id]);
    }

    public function test_seguir_duas_vezes_conta_uma(): void
    {
        $this->postJson("/api/users/{$this->bia->id}/follow")->assertOk();
        $this->postJson("/api/users/{$this->bia->id}/follow")->assertOk();

        $this->assertDatabaseCount('follows', 1);
    }

    public function test_deixar_de_seguir(): void
    {
        $this->ana->following()->attach($this->bia);

        $this->deleteJson("/api/users/{$this->bia->id}/follow")->assertOk();

        $this->assertDatabaseEmpty('follows');
    }

    public function test_deixar_de_seguir_quem_nao_segue_nao_da_erro(): void
    {
        $this->deleteJson("/api/users/{$this->bia->id}/follow")->assertOk();
    }

    public function test_ninguem_segue_a_si_mesmo(): void
    {
        $this->postJson("/api/users/{$this->ana->id}/follow")->assertForbidden();

        $this->assertDatabaseEmpty('follows');
    }

    public function test_is_following_so_vale_no_sentido_de_quem_segue(): void
    {
        $this->bia->following()->attach($this->ana);

        $this->getJson("/api/users/{$this->bia->id}/is-following")
            ->assertOk()
            ->assertExactJson(['is_following' => false]);

        $this->ana->following()->attach($this->bia);

        $this->getJson("/api/users/{$this->bia->id}/is-following")
            ->assertExactJson(['is_following' => true]);
    }
}
