<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_o_seeder_cria_uma_conta_que_consegue_entrar(): void
    {
        $this->seed();

        $this->postJson('/api/auth/login', ['email' => 'test@example.com', 'password' => 'password'])
            ->assertOk();
    }
}
