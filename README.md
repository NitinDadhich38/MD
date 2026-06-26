# PRAN MD Build

This repo starts from the audited `techzedd/codepran` static HTML/PHP codebase and continues the PRAN V3 build guide in the same production stack:

- static HTML/CSS/vanilla JS pages
- procedural PHP
- MySQL/MariaDB on shared hosting
- local filesystem uploads under `uploads/`

## First Deployment Steps

1. Copy `config.example.php` to `config.php` on the server.
2. Set the real MySQL password in `config.php` or through the `PRAN_DB_PASS` environment variable.
3. Keep `config.php` untracked. It is ignored by `.gitignore`.
4. Import `database/schema.sql` into the existing PRAN database.
5. Confirm the existing `ngos` table is still present before using `RTN/register_entity.php`.

## Implemented Foundation

- Removed committed production DB credentials from `RTN/register_entity.php`.
- Added shared PHP bootstrap/config/session/database helpers in `RTN/includes/bootstrap.php`.
- Added real signup, login, logout, and dashboard redirect endpoints.
- Added `RTN/Login.html`, copied from the existing account-page visual pattern.
- Wired visible login links to `RTN/Login.html` / `Login.html`.
- Added MySQL schema for users, marketplace, compliance, requests, and notifications.

## Not Yet Implemented

The next slices from the guide are the specific registration backends and dashboard data wiring:

- corporate buyer registration
- community/institute/municipal registration
- project protocol submissions
- admin review console
- marketplace database rendering
- compliance landing and compliance entity registration
