# Q-Maker Docker deployment (1Panel)

This deployment runs Laravel + Inertia in Apache/PHP and reuses the existing 1Panel MySQL container.

## 1. Prepare the application environment

On the VPS, clone this branch and create the production environment file:

```bash
git clone -b before-ai-integration https://github.com/ayoubderdouri/q-maker.git
cd q-maker
cp .env.example .env
```

Edit `.env`. Set at least:

```dotenv
APP_NAME="Q-Maker"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://YOUR_DOMAIN

DB_CONNECTION=mysql
DB_HOST=q-maker-mysql
DB_PORT=3306
DB_DATABASE=q-maker
DB_USERNAME=q-maker
DB_PASSWORD=YOUR_DATABASE_PASSWORD

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database

MAIL_MAILER=smtp
MAIL_HOST=YOUR_SMTP_HOST
MAIL_PORT=587
MAIL_USERNAME=YOUR_SMTP_USERNAME
MAIL_PASSWORD=YOUR_SMTP_PASSWORD
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=YOUR_FROM_ADDRESS
MAIL_FROM_NAME="Q-Maker"

OPENAI_API_KEY=YOUR_OPENAI_API_KEY
OPENAI_MODEL=gpt-4o-mini
```

Generate a strong APP_KEY with `docker compose run --rm app php artisan key:generate --show`, then put the returned value in `.env`. Do not commit `.env`.

## 2. Connect to the existing 1Panel MySQL container

The Compose file creates a dedicated Docker network named `q-maker_default`. Find the exact MySQL container name:

```bash
docker ps --format 'table {{.Names}}\t{{.Image}}\t{{.Ports}}'
```

Attach that existing MySQL container to the app network (replace the container name if it differs):

```bash
docker network connect --alias q-maker-mysql q-maker_default 1Panel-mysql-V6Za
```

The database user must be allowed to connect from another container (normally MySQL host `%`), not only from `localhost`. Use the database/user created in 1Panel. Do not expose MySQL publicly.

## 3. Build and start

```bash
docker compose build --no-cache
docker compose up -d
docker compose ps
docker compose logs -f app
```

The app listens on host `127.0.0.1:8088`. In 1Panel OpenResty, configure the website reverse proxy to `http://127.0.0.1:8088` and enable HTTPS for the domain.

## 4. First-time Laravel setup

After the app is running:

```bash
docker compose exec app php artisan migrate --force
docker compose exec app php artisan storage:link
docker compose exec app php artisan about
```

Confirm that the database migrations complete before using the site. The application storage is persisted in the Docker volume `q-maker_storage`.

## 5. Update after pushing new code

```bash
git pull origin before-ai-integration
docker compose build
docker compose up -d
docker compose exec app php artisan migrate --force
```

## Notes

- The app container does not publish a public port; only 1Panel/OpenResty should proxy to it.
- MySQL remains in its existing 1Panel container and its data volume is not changed by this Compose project.
- Keep `.env`, `APP_KEY`, database credentials, SMTP credentials and OpenAI key private.
- Back up the MySQL database and the `q-maker_storage` volume regularly.
- The container uses PHP 8.3 Apache, required Laravel extensions, Composer production dependencies and the Vite production build.
