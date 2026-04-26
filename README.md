# SafeSpace

SafeSpace is a PHP/MySQL web application for a mental health support community. It provides role-based authentication, an admin panel for moderation and verification workflows, community/forum-style content, direct messaging, and a simple points/badges/rewards layer.

This repository is primarily intended for educational use (DBMS/course project).

## Core features

- Role-based accounts: patient/client, professional, volunteer, admin
- Authentication: registration, login, sessions, bcrypt password hashing
- Admin panel: user management, verification queues, announcements, reports, analytics
- Community + forums: posts, reactions, reporting/moderation hooks
- Gamification: points, badges, rewards (see `dashboard/api_*` and `docs/rewards-system.md`)

## Tech stack

- PHP 8+
- MySQL/MariaDB
- Apache (XAMPP/WAMP/Laragon recommended for local development)
- HTML/CSS/JS (no build step required)

## Local setup (Windows + XAMPP)

### 1) Prerequisites

- XAMPP (Apache + PHP + MySQL/MariaDB) or equivalent local stack

### 2) Place the project under the web root

Copy this folder into your web server document root, for example:

- XAMPP: `C:\xampp\htdocs\safespace\`

Then open:

- `http://localhost/safespace/`

If you use a different folder name, update `SITE_URL` in `config/config.php`.

### 3) Create the database and import the schema

1. Open phpMyAdmin: `http://localhost/phpmyadmin`
2. Create a database named `safe_space_db`
3. Import `database/schema.sql`

### 4) Configure database credentials (recommended: local override)

Do not commit secrets into `config/config.php`. Instead, create `config/config.local.php` (this file is ignored by git).

1. Copy `config/config.local.php.example` to `config/config.local.php`
2. Edit values to match your MySQL credentials

Alternatively, you can configure via environment variables:

- `SAFESPACE_DB_HOST`
- `SAFESPACE_DB_PORT`
- `SAFESPACE_DB_USER`
- `SAFESPACE_DB_PASS`
- `SAFESPACE_DB_NAME`

Optional:

- `SAFESPACE_DEBUG` (default: `1`)
- `SAFESPACE_DEMO_SEED` (default: `1` when debug is enabled)

## Project layout (high level)

- `index.php`: landing page
- `auth/`: authentication pages
- `dashboard/`: logged-in experience (forums, communities, tests, rewards, messaging)
- `admin/`: admin panel
- `config/`: configuration and database helpers
- `database/`: schema scripts
- `assets/`, `images/`: UI assets
- `uploads/`: runtime user uploads (ignored by git)

## Security notes

- Passwords are hashed using bcrypt.
- Database access uses prepared statements in most places; review any custom queries before production use.
- This codebase is designed for local development and coursework; treat it as a starting point if deploying publicly.

## Troubleshooting

- Database connection error: verify MySQL is running and check `config/config.local.php` values.
- Wrong base URL / broken links: update `SITE_URL` in `config/config.php` to match your folder name.
- File upload errors: ensure `uploads/` exists and is writable by the web server.

## License

No license is specified. If you plan to redistribute or collaborate publicly, add a license file that matches your intended use.
