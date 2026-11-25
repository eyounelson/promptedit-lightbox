# Lightbox

Lightbox lets signed-in users generate images through a provider, Pixelforge, and pay for each
generation in credits. Before a generation is submitted, the user sees its estimate: the most it
can cost. Once it is successful, the user pays its price, which is the provider cost plus a 25%
markup. A failed generation has no price. The words used in the code and the UI are defined in
[GLOSSARY.md](GLOSSARY.md), and the main decisions are recorded in [docs/adr](docs/adr).

Built with Laravel 13, Inertia 3, Vue 3, TypeScript and Tailwind 4, on MySQL 8 and Redis, with
Horizon running the queues.

## Local setup

Requirements: PHP 8.4, Composer, Node 24, MySQL 8 and Redis.

```bash
mysql -uroot -e "CREATE DATABASE lightbox; CREATE DATABASE lightbox_testing;"
composer setup
composer dev
```

`composer setup` installs the dependencies, creates `.env` from `.env.example`, generates the
app key, runs the migrations and builds the assets. Adjust the `DB_*` and `REDIS_*` values in
`.env` if your local MySQL or Redis differ from the defaults. `composer dev` starts the web
server, Horizon, the log tail and Vite.

## Checks

```bash
composer ci:check
```

This runs the frontend lint and format check, `vue-tsc`, Pint, Larastan and the Pest suite. The
tests run against the `lightbox_testing` MySQL database. Fix formatting with `composer lint` and
`npm run check:fix`.
