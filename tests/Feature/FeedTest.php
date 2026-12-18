<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FeedTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;

    private User $bia;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ana = User::factory()->create();
        $this->bia = User::factory()->create();
        $this->ana->following()->attach($this->bia);
        Sanctum::actingAs($this->ana);
    }

    public function test_o_feed_so_tem_posts_de_quem_a_pessoa_segue(): void
    {
        $daBia = Post::factory()->for($this->bia)->create();
        Post::factory()->for($this->ana)->create();
        Post::factory()->create();

        $this->getJson('/api/feed')
            ->assertOk()
            ->assertJsonPath('items.*.id', [$daBia->id])
            ->assertJsonPath('next_cursor', null);
    }

    public function test_o_feed_vai_do_mais_novo_para_o_mais_velho(): void
    {
        $velho = Post::factory()->for($this->bia)->create(['created_at' => now()->subDays(2)]);
        $novo = Post::factory()->for($this->bia)->create(['created_at' => now()]);
        $meio = Post::factory()->for($this->bia)->create(['created_at' => now()->subDay()]);

        $this->getJson('/api/feed')
            ->assertOk()
            ->assertJsonPath('items.*.id', [$novo->id, $meio->id, $velho->id]);
    }

    public function test_o_feed_marca_o_que_a_pessoa_curtiu(): void
    {
        [$primeiro, $segundo] = Post::factory()->count(2)->for($this->bia)->sequence(
            ['created_at' => now()->subHour()],
            ['created_at' => now()],
        )->create();
        $this->postJson("/api/posts/{$primeiro->id}/like")->assertOk();

        $this->getJson('/api/feed')
            ->assertOk()
            ->assertJsonPath('items.0.id', $segundo->id)
            ->assertJsonPath('items.0.liked_by_me', false)
            ->assertJsonPath('items.1.liked_by_me', true);
    }

    public function test_a_paginacao_entrega_todos_os_posts_mesmo_publicados_no_mesmo_segundo(): void
    {
        $this->freezeSecond();
        $posts = Post::factory()->count(20)->for($this->bia)->create();

        $primeira = $this->getJson('/api/feed')->assertOk();
        $segunda = $this->getJson('/api/feed?cursor='.$primeira->json('next_cursor'))->assertOk();

        $this->assertSame(
            $posts->pluck('id')->reverse()->values()->all(),
            [...$primeira->json('items.*.id'), ...$segunda->json('items.*.id')],
        );
        $segunda->assertJsonPath('next_cursor', null);
    }

    public function test_per_page_define_o_tamanho_da_pagina(): void
    {
        Post::factory()->count(3)->for($this->bia)->create();

        $this->getJson('/api/feed?per_page=2')->assertOk()->assertJsonCount(2, 'items');
    }

    #[DataProvider('perPageInvalidos')]
    public function test_per_page_invalido_e_recusado(string $valor): void
    {
        $this->getJson("/api/feed?per_page={$valor}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function perPageInvalidos(): array
    {
        return [
            'zero' => ['0'],
            'acima do limite' => ['51'],
            'texto' => ['muitos'],
        ];
    }
}
