# Lerama

Agregador de feeds (RSS, Atom, RDF, JSON Feed e CSV) feito para o [PC do Manual](https://pcdomanual.com/). Veja funcionando em [lerama.pcdomanual.com](https://lerama.pcdomanual.com/).

## Instalação

```bash
curl -O https://raw.githubusercontent.com/manualdousuario/lerama/main/compose.yml
```

Edite o `compose.yml` e preencha `APP_URL`, `ADMIN_EMAIL` e `ADMIN_PASSWORD` (mínimo de 8 caracteres). Depois, defina a senha do banco e suba:

```bash
echo "LERAMA_DB_PASS=sua_senha" > .env
docker compose up -d
```

O site abre em `http://localhost` e o painel em `/admin`, com login por e-mail. Para trocar a senha do painel, altere `ADMIN_PASSWORD` e recrie o container.

As outras variáveis estão em [`config/services.yaml`](config/services.yaml).

### Atualizando da 4.x

Faça um backup do banco, troque a tag da imagem para `5.0` e recrie o container. O resto do `compose.yml` continua valendo, e será preciso entrar de novo no painel. Os comandos passaram de `php artisan` para `php bin/console`.

## Webring

Sites cadastrados podem entrar no webring do Lerama colando o código mostrado em `/webring`. O script `public/webring.js` consulta `/webring/check` e mostra uma barra com o site anterior, o próximo e um aleatório. O site entra na primeira vez que o script roda nele, desde que o endereço bata com o `site_url` do feed e o feed esteja online ou pausado. Sai se o script ficar `lerama.webring.ttl_days` dias (30 por padrão) sem aparecer.

## Comandos

O container já executa a coleta, a verificação e o cache nos horários certos. Para rodar à mão:

```bash
php bin/console feed:process              # feeds que estão na vez
php bin/console feed:id {ID}              # um feed específico
php bin/console feed:check-status         # feeds pausados
php bin/console feed:check-real-content   # oculta artigos só para assinantes
php bin/console image:extract             # busca imagens que faltam
```

## Desenvolvimento

Requer PHP 8.4, MariaDB 10.11 e Node 22.

```bash
cp .env.example .env
composer install
npm install && npm run build
php bin/console doctrine:migrations:migrate
php bin/console lerama:setup-admin
composer dev
```

`composer test` apaga e recria o banco `lerama_test`. Os testes não leem o `.env`: se o banco não for `root` sem senha em `127.0.0.1`, exporte as `LERAMA_DB_*` antes.

## Licença

[GPL-3.0](LICENSE.md)
