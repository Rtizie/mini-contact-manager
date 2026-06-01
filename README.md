# Mini Contact Manager

Small full-stack contact manager for the technical assignment. The app uses a Laravel REST API, Vue 3 + TypeScript frontend, Sanctum token authentication, Sail/MySQL runtime, and OpenAI Structured Outputs to extract a saved JSON profile from a contact description.

## Stack

- Laravel 12, PHP 8.2+
- Laravel Sail with MySQL 8.4
- Laravel Sanctum bearer-token API authentication
- Vue 3 + TypeScript + Vite
- OpenAI Responses API with structured JSON schema output

## Features

- User registration, login, logout, and current-user endpoint
- Authenticated CRUD for contacts owned by the current user only
- Contact fields: `name`, `email`, `phone`, `description`
- `Extract profil` action that sends `description` to OpenAI and stores this JSON shape on the contact:

```json
{
  "techSkills": ["string"],
  "yearsOfExperience": 6,
  "seniority": "junior | medior | senior | null",
  "locationPreference": "string | null"
}
```

## Quick start with Sail

> Prerequisite: Docker / Docker Desktop.

```bash
cp .env.example .env
composer install
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate
./vendor/bin/sail npm install
./vendor/bin/sail npm run build
```

Add your OpenAI key to `.env`:

```dotenv
OPENAI_API_KEY=sk-...
OPENAI_MODEL=gpt-4o-mini
```

Then open the app at:

```text
http://localhost
```

For active frontend development you can run:

```bash
./vendor/bin/sail npm run dev
```

## API overview

Public endpoints:

```text
POST /api/register
POST /api/login
```

Authenticated endpoints, using `Authorization: Bearer <token>`:

```text
GET    /api/me
POST   /api/logout
GET    /api/contacts
POST   /api/contacts
GET    /api/contacts/{contact}
PUT    /api/contacts/{contact}
DELETE /api/contacts/{contact}
POST   /api/contacts/{contact}/extract-profile
```

## Tests and checks

```bash
./vendor/bin/sail artisan test
./vendor/bin/sail npm run build
./vendor/bin/sail npm run typecheck
./vendor/bin/sail pint --test
```

Locally in this environment I verified the same commands without Sail where possible:

```text
php artisan test                       # 3 passed, 10 assertions
npm run build                          # Vite production build OK
npm run typecheck                     # OK
./vendor/bin/pint --test               # OK after formatting
php artisan route:list --path=api      # 10 API routes registered
```

## AI workflow note

I used Codex as the AI coding agent to translate the assignment into a small vertical slice: Laravel/Sail scaffold, Sanctum API auth, contact CRUD, OpenAI extraction service, Vue UI, and verification commands. I trusted it for repetitive scaffolding and first-pass implementation, but manually checked the OpenAI payload shape, user ownership checks, validation boundaries, generated routes, formatter output, tests, and production build.

## If I had more time

I would move OpenAI extraction to a queued job with explicit retry/backoff and a visible processing state in the UI. I would also add database-backed feature tests for auth, contact ownership, and the extraction endpoint inside Sail/MySQL, plus more polished validation messages and loading states.
