# InstaClone — Backend API

[![Testes](https://github.com/matheusbren/instaclone/actions/workflows/testes.yml/badge.svg?branch=master)](https://github.com/matheusbren/instaclone/actions/workflows/testes.yml)

REST API para rede social inspirada no Instagram. Construída com Laravel 11 + FrankenPHP + MySQL, rodando via Docker.

## Stack

- **PHP 8.3** com **Laravel 11**
- **FrankenPHP** (servidor HTTP baseado em Caddy)
- **MySQL 8**
- **Laravel Sanctum** para autenticação por token
- **Swagger** (L5-Swagger) para a documentação da API
- **MinIO** (armazenamento compatível com S3): sobe no Docker, mas a API ainda não o usa. As imagens ficam no disco `public` do Laravel

## Requisitos

- Docker e Docker Compose

## Como rodar

```bash
# Clone o repositório
git clone https://github.com/matheusbren/instaclone.git
cd instaclone

# Crie o arquivo de configuração
cp .env.example .env

# Suba os containers
docker compose up -d --build

# Gere a chave da aplicação (ela fica só no seu .env, que o git ignora)
docker compose exec app php artisan key:generate
```

| O que | Endereço |
|---|---|
| Frontend | http://localhost:3000 |
| API | http://localhost:8000/api |
| Documentação (Swagger) | http://localhost:8000/api/documentation |

As migrations rodam sozinhas quando o container sobe. Para experimentar, crie uma conta pelo frontend ou pelo Swagger.

## Testes

Fora do Docker, com o `.env` já criado, PHP 8.2 ou mais novo (extensões `gd` e `pdo_sqlite`) e Composer:

```bash
composer install
php artisan test
```

Os testes cobrem conta, perfil, seguidores, posts, feed, curtidas e comentários. Eles usam um SQLite em memória, então não tocam no banco do seu `.env`. O GitHub roda os mesmos testes a cada push.

## Variáveis de ambiente (.env)

| Variável | Descrição |
|---|---|
| `APP_KEY` | Chave de criptografia do Laravel (o `key:generate` preenche) |
| `DB_DATABASE` | Nome do banco (padrão: `instaclone`) |
| `DB_USERNAME` | Usuário do banco (padrão: `instaclone`) |
| `DB_PASSWORD` | Senha do banco (padrão: `secret`) |

## Endpoints

Todos, menos o cadastro e o login, pedem o cabeçalho `Authorization: Bearer <access_token>`.

### Auth
| Método | Rota | Descrição |
|---|---|---|
| POST | `/api/auth/register` | Cadastro |
| POST | `/api/auth/login` | Login |
| POST | `/api/auth/logout` | Logout |
| POST | `/api/auth/refresh` | Renovar token |
| GET | `/api/auth/me` | Usuário autenticado |

### Usuários
| Método | Rota | Descrição |
|---|---|---|
| GET | `/api/users/{username}` | Perfil por username |
| PUT | `/api/users/me` | Editar perfil |
| POST | `/api/users/me/avatar` | Atualizar avatar |
| GET | `/api/users/search?q=` | Buscar usuários |
| GET | `/api/users/suggestions` | Sugestões de quem seguir |
| GET | `/api/users/{user}/posts` | Posts do usuário |
| POST | `/api/users/{user}/follow` | Seguir |
| DELETE | `/api/users/{user}/follow` | Deixar de seguir |
| GET | `/api/users/{user}/followers` | Seguidores |
| GET | `/api/users/{user}/following` | Seguindo |
| GET | `/api/users/{user}/is-following` | Verificar se segue |

### Posts
| Método | Rota | Descrição |
|---|---|---|
| GET | `/api/feed` | Feed paginado por cursor (`?cursor=` e `?per_page=`, de 1 a 50) |
| POST | `/api/posts` | Criar post (multipart) |
| GET | `/api/posts/{post}` | Ver post |
| PUT | `/api/posts/{post}` | Editar legenda |
| DELETE | `/api/posts/{post}` | Deletar post |

### Curtidas
| Método | Rota | Descrição |
|---|---|---|
| POST | `/api/posts/{post}/like` | Curtir |
| DELETE | `/api/posts/{post}/like` | Descurtir |
| GET | `/api/posts/{post}/likers` | Quem curtiu |

### Comentários
| Método | Rota | Descrição |
|---|---|---|
| GET | `/api/posts/{post}/comments` | Listar comentários |
| POST | `/api/posts/{post}/comments` | Comentar |
| PUT | `/api/comments/{comment}` | Editar comentário |
| DELETE | `/api/comments/{comment}` | Deletar comentário |

## Frontend

O frontend, em Vue 3, está na branch [`frontend`](https://github.com/matheusbren/instaclone/tree/frontend) deste repositório. O `docker compose up` já baixa e monta essa branch.

Quem fez foi [@victor-raphael17](https://github.com/victor-raphael17), autor de 9 dos 10 commits dela.
