# SafeSpace

SafeSpace is a PHP/MySQL web application for a mental-health support community. It includes user authentication with multiple roles, an admin panel for moderation and verification workflows, community/forum-style content, and a simple gamification/rewards system.

This repository is primarily intended for educational use (DBMS/course project).

## Features

- Role-based accounts: client/patient, professional, volunteer, admin
- Authentication: registration, login, sessions, bcrypt password hashing
- Admin panel: user management, verification queues, announcements, reports, analytics
- Community & forum features: posts, reactions, reporting/moderation hooks
- Points, badges, rewards-related APIs/pages (see `dashboard/api_*` and `docs/rewards-system.md`)

## Tech stack

- PHP (procedural + small helper library style)
- MySQL/MariaDB
- Apache (XAMPP/WAMP/Laragon recommended for local development)
- HTML/CSS/JS (no framework build step required)

## Getting started (Windows + XAMPP)

### 1) Prerequisites

- PHP 8.0+ (XAMPP/Laragon bundles this)
- MySQL/MariaDB
- Apache

### 2) Put the project under the web root

Copy this folder into your web server document root:

- XAMPP: `C:\xampp\htdocs\safespace\`
- WAMP: `C:\wamp64\www\safespace\`
- Laragon: `C:\laragon\www\safespace\`

Then open:

- `http://localhost/safespace/`

If you use a different folder name, update `SITE_URL` in `config/config.php`.

### 3) Create the database and import schema

1. Open phpMyAdmin: `http://localhost/phpmyadmin`
2. Create a database named `safe_space_db`
3. Import `database/schema.sql`

### 4) Configure database credentials (recommended: local override)

Do not edit secrets into `config/config.php`. Instead, create `config/config.local.php` (this file is ignored by git).

Option A: copy the example

1. Copy `config/config.local.php.example` to `config/config.local.php`
2. Edit values to match your MySQL credentials

Option B: environment variables

Set the following variables:

- `SAFESPACE_DB_HOST`
- `SAFESPACE_DB_PORT`
- `SAFESPACE_DB_USER`
- `SAFESPACE_DB_PASS`
- `SAFESPACE_DB_NAME`

Optional:

- `SAFESPACE_DEBUG` (default: `1`)
- `SAFESPACE_DEMO_SEED` (default: `1` when debug is enabled)

### 5) Log in

- User login: `http://localhost/safespace/auth/login.php`
- Registration: `http://localhost/safespace/auth/registration.php`
- Admin login: `http://localhost/safespace/auth/admin_login.php`

The schema seeds a default admin user:

- Username: `admin`
- Password: `Admin@123`

Security note: if you publish/deploy this outside a local environment, change or remove seeded demo credentials.

## Project layout (high level)

- `index.php`: landing page
- `auth/`: authentication pages
- `dashboard/`: logged-in experience (forums, communities, tests, rewards, messaging)
- `admin/`: admin panel
- `config/`: configuration + database connection helpers
- `database/`: schema and migration scripts
- `assets/`, `images/`: UI assets
- `uploads/`: runtime user uploads (ignored by git)

## Common troubleshooting

- Database connection error: verify MySQL is running and check `config/config.local.php` values.
- Wrong base URL / broken links: update `SITE_URL` in `config/config.php` to match your folder name.
- File upload errors: ensure `uploads/` exists and is writable by the web server.

## License

No license is specified in this repository. If you plan to redistribute, add an appropriate license file.

## 🎯 Next Development Phases

### Phase 2 - Dashboard & Profile
- [ ] User dashboard
- [ ] Profile management
- [ ] Settings page

### Phase 3 - Forums & Community
- [ ] Anonymous forums
- [ ] Post creation and moderation
- [ ] Comment system

### Phase 4 - Professional Services
- [ ] Professional verification system
- [ ] Consultation booking
- [ ] Video/chat consultations

### Phase 5 - Gamification
- [ ] Points system implementation
- [ ] Badge awards
- [ ] Tier progression

---

## 🛡️ Security Features

- ✅ Password hashing (bcrypt)
- ✅ SQL injection prevention (prepared statements)
- ✅ XSS protection (htmlspecialchars)
- ✅ CSRF protection ready
- ✅ Session security
- ✅ Activity logging
- ✅ Input validation & sanitization

---

## 📧 Support

For issues or questions:
- Email: support@safespace.com
- Admin Email: admin@safespace.com

---

## 📝 Notes

- All passwords are hashed using bcrypt
- Default admin password should be changed in production
- The system uses UTF-8 encoding
- Session timeout is set to 1 hour
- File uploads limited to 5MB

---

## 🎨 Design Philosophy

The interface uses:
- **Calming colors** (soft blues, purples, teals)
- **Smooth animations** for engagement
- **Accessible design** for all users
- **Responsive layout** for mobile devices
- **Mental health-focused** messaging

---

**Safe Space** - *Your journey to wellness starts here* 💙
