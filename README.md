# 📰 Lerama

[![Symfony 8.2](https://img.shields.io/badge/Symfony-8.2-black.svg)](https://symfony.com/)
[![PHP 8.4](https://img.shields.io/badge/PHP-8.4-purple.svg)](https://www.php.net/)
[![Docker](https://img.shields.io/badge/Docker-ready-blue.svg)](https://www.docker.com/)
[![GPL v3](https://img.shields.io/badge/license-GPL%20v3-blue.svg)](LICENSE.md)
[![en](https://img.shields.io/badge/lang-en-red.svg)](https://github.com/manualdousuario/lerama/blob/master/README.en.md)

Agregador de feeds leve e eficiente, desenvolvido como alternativa ao [OpenOrb](https://git.sr.ht/~lown/openorb) para o [PC do Manual](https://pcdomanual.com/).

🌐 **Instância pública**: [lerama.pcdomanual.com](https://lerama.pcdomanual.com/)

---

## ✨ Recursos

- RSS 1.0, RSS 2.0, ATOM, RDF, JSON Feed
- Importação via CSV
- Filtro por feed individual, categorias e tópicos/tags
- Busca textual em títulos e conteúdo
- Processamento em lote
- Atualização incremental
- Suporte a proxy para feeds bloqueados
- Download automático de thumbnails
- Cache de imagens
- Gerenciamento de feeds, categorias e tags
- Sugestões da comunidade
- Multi-idioma: Português (`pt_BR`), Inglês (`en`), Espanhol (`es`)

---

## 🚀 Instalação

1. **Baixe o arquivo de configuração:**
   ```bash
   curl -o compose.yml https://raw.githubusercontent.com/manualdousuario/lerama/main/compose.yml
   ```

2. **Configure as variáveis de ambiente:**
   ```bash
   nano compose.yml
   ```

   **Variáveis obrigatórias:**
   ```yaml
   APP_URL: https://seu-dominio.com
   LERAMA_DB_HOST: db
   LERAMA_DB_NAME: lerama
   LERAMA_DB_USER: root
   LERAMA_DB_PASS: senha_do_banco
   ADMIN_EMAIL: voce@seu-dominio.com
   ADMIN_PASSWORD: senha_com_8_ou_mais_caracteres
   ```

3. **Inicie os containers:**
   ```bash
   docker compose up -d
   ```

4. **Acesse o sistema:**
   - Frontend: `http://localhost`
   - Admin: `http://localhost/admin`

   O painel administrativo usa [EasyAdmin](https://symfony.com/bundles/EasyAdminBundle/current/index.html). O operador é
   criado no primeiro boot a partir de `ADMIN_EMAIL` e `ADMIN_PASSWORD` — o login
   é feito com o **e-mail**. Alterar `ADMIN_PASSWORD` e reiniciar o container
   redefine a senha.


---

## ⬆️ Atualizando da 4.x

A 5.0 trocou o Laravel pelo Symfony. URLs, banco, variáveis de ambiente e o
volume de `storage` continuam os mesmos: faça um backup do banco, troque a tag
da imagem para `5.0` e recrie o container.

- É preciso entrar de novo no painel uma vez; as senhas não mudam.
- `APP_KEY` e `SENTRY_LARAVEL_DSN` continuam aceitas. Os nomes novos são
  `APP_SECRET` e `SENTRY_DSN`.
- Comandos agora são `php bin/console ...` em vez de `php artisan ...`.
- O esquema do banco não mudou, então dá para voltar para a imagem 4.x.

---

## 🛠️ Comandos

```bash
php bin/console feed:process              # Processa feeds agendados (roda a cada 5 minutos)
php bin/console feed:id {ID}              # Processa um feed específico
php bin/console feed:check-status         # Verifica feeds pausados (roda 1x/dia)
php bin/console feed:check-real-content   # Reclassifica visibilidade dos itens
php bin/console image:extract {LIMITE}    # Busca a imagem de itens sem imagem (roda a cada 5 minutos)
php bin/console cache:warm                # Aquece o cache das páginas (roda a cada 15 minutos)
php bin/console lerama:setup-admin        # Cria/atualiza o operador a partir das ADMIN_*
php bin/console debug:scheduler           # Mostra a agenda
```

No Docker, a agenda roda sozinha. Para desligar, use `LERAMA_SCHEDULER=false`.

---

## 💻 Desenvolvimento

Requer PHP 8.4, MariaDB 10.11 e Node 22.

```bash
composer install
cp .env.example .env                     # ajuste o banco e use APP_ENV=dev
npm install && npm run build
php bin/console doctrine:migrations:migrate
php bin/console lerama:setup-admin
composer dev                             # servidor em http://127.0.0.1:8000
php bin/console messenger:consume scheduler_default   # agenda, se precisar
```

Os testes criam e recriam o banco `lerama_test`. Eles não leem o `.env`; para
trocar a conexão, defina `LERAMA_DB_*` no terminal:

```bash
composer test
vendor/bin/php-cs-fixer fix
```

---

## 💬 Suporte

- 🐛 Encontrou um bug? [Abra uma issue](https://github.com/manualdousuario/lerama/issues)
- 💡 Tem uma sugestão? [Abra uma issue](https://github.com/manualdousuario/lerama/issues)

---

Feito com ❤️ para o [PC do Manual](https://pcdomanual.com/)
