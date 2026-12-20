# Nosso Voto

Plataforma web (mobile-first e desktop) para gestão completa de casamentos — orçamento integrado a fornecedores, captura de inspirações do Pinterest, colaboração com cerimonialistas e lista de presentes em dinheiro.

## Stack (100% Docker)
- **PHP & Runtime HTTP:** `PHP 8.5` + **FrankenPHP** (`dunglas/frankenphp:1-php8.5-alpine`) + **Laravel Octane**
- **Framework:** `Laravel 13.x` + `Livewire 4.x`
- **Cache & Sessões:** `Redis 7` (`redis:7-alpine`, cliente nativo `phpredis`) — DB `0` locks, DB `1` cache, DB `2` sessões
- **Estilização:** `Tailwind CSS` (Paleta **Terracota & Areia**: `#FBF9F7`, `#FFFFFF`, `#C25E38`, `#2C2523`)
- **Frontend / HMR:** `Node 22 + Vite (HMR)` (`node:22-alpine`)
- **Banco de Dados:** `PostgreSQL 18` (`postgres:18-alpine`)

## Documentação Geral
Consulte a documentação completa de produto, modelo de negócio, fluxos e modelagem do banco em:
- [docs/DOCUMENTACAO_GERAL.md](docs/DOCUMENTACAO_GERAL.md)

## Como Subir o Ambiente de Desenvolvimento via Docker
```bash
cd /root/projetos/nosso-voto
docker compose up -d --build
docker compose exec -T app php -v
docker compose exec -T app php artisan --version
docker compose exec -T app php artisan octane:status
```
- Aplicação web (FrankenPHP + Octane com `--watch --poll`): `http://localhost:8000`
- Vite Dev Server (HMR): `http://localhost:5173`
- PostgreSQL 18 (porta exposta no host): `localhost:5435` (usuário/senha/banco: `nossovoto`)
- Redis 7 (rede interna Docker): `redis:6379` (DB `0` locks, DB `1` cache, DB `2` sessões)

## Operação Útil (Octane & Produção)
```bash
# Recarregar workers sem downtime (após alterar .env ou config/)
docker compose exec -T app php artisan octane:reload

# Build e stack de produção (Dockerfile multi-stage target: prod)
docker compose -f docker-compose.prod.yml up -d --build
docker compose -f docker-compose.prod.yml exec -T app php artisan migrate --force
```
