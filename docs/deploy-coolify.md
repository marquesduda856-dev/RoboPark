# Deploy no Coolify

Repita este procedimento para cada fork. Cada cadastro gera containers, rede e volume de banco independentes.

O banco utilizado pelo projeto é MySQL 8.4.

## Criar a aplicação

1. No projeto da turma, escolha **New Resource** e **Application**.
2. Conecte o fork do grupo e selecione a branch `main`.
3. Escolha **Docker Compose** como build pack.
4. Informe `compose.yaml` como arquivo Compose.
5. Mantenha o modo Compose normal do Coolify; não use Raw Compose.
6. Configure o domínio do serviço `app`.

## Variáveis obrigatórias

Defina valores diferentes e fortes em cada aplicação:

```dotenv
APP_ENV=production
DB_HOST=db
DB_PORT=3306
DB_DATABASE=integrador
DB_USERNAME=integrador
DB_PASSWORD=senha-exclusiva-do-grupo
DB_ROOT_PASSWORD=outra-senha-exclusiva
```

O Coolify detecta as referências do `compose.yaml` e apresenta essas variáveis no painel. Não copie o `.env` local para o servidor.

Opcionais (só para o "Esqueci minha senha" por e-mail): `APP_URL` (com `https://`), `MAIL_HOST`, `MAIL_PORT`, `MAIL_ENCRYPTION`, `MAIL_USERNAME`, `MAIL_PASSWORD` (senha de app do Google), `MAIL_FROM` e `MAIL_FROM_NAME`.

Mantenha `APP_ENV=production`: com outro valor, as páginas de diagnóstico em `app/ferramentas/` ficam acessíveis pela internet.

## Como o banco é criado

O MySQL só roda `database/schema.sql` quando o volume `db_data` é criado pela primeira vez. As tabelas e os dados iniciais são criados pelo próprio PHP (`app/banco/migracao.php`) na primeira visita ao site, então abra o domínio uma vez após o deploy.

`DB_PASSWORD` e `DB_ROOT_PASSWORD` valem a partir da primeira criação do volume. Se trocar depois, o MySQL continua com a senha antiga: apague o volume `db_data` em **Persistent Storage** (isso apaga os dados) e faça novo deploy.

## Após o primeiro deploy

1. Confirme que `app` está em execução e que `db` está saudável.
2. Abra o domínio e confira que a tela de login carrega. O endereço `/health.php` deve responder `ok` (é o que o healthcheck do `app` usa).
3. Ative o deploy automático da branch `main`, se desejado.
4. Configure backups para o volume `db_data`.

Não exponha o serviço `db` por domínio ou porta pública.

## Rotina de confirmações (opcional)

O site já processa lembretes e cancelamentos automáticos a cada página aberta. Para rodar no minuto exato mesmo sem ninguém navegando, crie em **Scheduled Tasks** do Coolify, no serviço `app`, a cada minuto (`* * * * *`):

```bash
php /var/www/html/ferramentas/cron_confirmacoes.php
```

## Problemas comuns

- **Deploy falha dizendo que o volume não existe:** confira que o `compose.yaml` não tem `external: true` no volume `db_data`.
- **`app` fica "unhealthy":** abra `/health.php` e os logs do `db`; resposta `erro` significa que o PHP não conectou no banco (variáveis `DB_*`).
- **Horários errados nas reservas:** o `db` precisa subir com `--default-time-zone=-03:00` (já está no `compose.yaml`).

