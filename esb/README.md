# Energy System Builder (ESB)

A multi-user PHP/MySQL web app for sizing off-grid/hybrid solar power
systems - panels, batteries, inverter, and MPPT charge controller - with
a dashboard, monthly generation-vs-consumption chart, and hardware cost
estimate. This is a web port of the reference sizing spreadsheet; the
calculation logic in `esb/includes/calc.php` matches it formula-for-formula.

## Requirements

- PHP 8.1+ with `pdo_mysql` enabled
- MySQL 5.7+ / MariaDB 10.3+ (for `GENERATED ALWAYS AS ... STORED` columns)
- Any standard web server (Apache, Nginx, or PHP's built-in server for testing)

## Quick start

1. **Create the database and import the schema:**
   ```bash
   mysql -u root -p -e "CREATE DATABASE esb CHARACTER SET utf8mb4;"
   mysql -u root -p esb < esb/sql/schema.sql
   ```
   This also seeds the global preset tables (solar panels, charge
   controllers, batteries, and locations) so the app is usable immediately.

2. **Create a database user** (recommended over using root):
   ```sql
   CREATE USER 'esb_user'@'localhost' IDENTIFIED BY 'a-strong-password';
   GRANT ALL PRIVILEGES ON esb.* TO 'esb_user'@'localhost';
   FLUSH PRIVILEGES;
   ```

3. **Configure the app.** Either set environment variables on your server
   (preferred for production):
   ```
   ESB_DB_HOST=127.0.0.1
   ESB_DB_NAME=esb
   ESB_DB_USER=esb_user
   ESB_DB_PASS=a-strong-password
   ESB_ENV=production
   ```
   ...or edit the defaults directly in `esb/config.php`.

4. **Point your web server's document root at the `esb/` folder** (or a
   parent folder, with the app accessed at `/esb/`) and browse to
   `login.php` to create your first account.

### Renaming the folder

The folder name `esb` is not hardcoded anywhere except `APP_FOLDER` at the
top of `esb/config.php`. If you rename the folder on disk, update that one
constant to match and every generated link/URL updates automatically.

### Upgrading an existing installation

Fresh installs get everything from `sql/schema.sql` in one shot. If you
already have a database from an earlier version of this app, run the
migrations in `sql/migrations/` **in order** - each one is safe to run
against live data (they only add tables/columns, nothing is dropped):

```bash
mysql -u root -p esb < esb/sql/migrations/001_add_sizing_method.sql
mysql -u root -p esb < esb/sql/migrations/002_add_energy_sources.sql
mysql -u root -p esb < esb/sql/migrations/003_add_wind_generator_priority.sql
mysql -u root -p esb < esb/sql/migrations/004_add_microgrids.sql
mysql -u root -p esb < esb/sql/migrations/005_add_electricity_pricing.sql
mysql -u root -p esb < esb/sql/migrations/006_add_location_hierarchy_and_csv_import.sql
```

| Migration | Adds |
|---|---|
| `001_add_sizing_method.sql` | `inputs.sizing_method` - array sizing basis (annual average vs. worst month) |
| `002_add_energy_sources.sql` | `energy_sources` table - the solar/wind/other % mix, with Line/Grid as the automatic remainder |
| `003_add_wind_generator_priority.sql` | `wind_db` and `generator_db` preset tables, `energy_sources.priority` + `.wind_id`, `inputs.generator_id` + `.generator_backup_hours` |
| `004_add_microgrids.sql` | `microgrids` and `microgrid_projects` tables - named portfolio rollups of existing projects |
| `005_add_electricity_pricing.sql` | `buy_price_per_kwh` / `sell_price_per_kwh` on both `inputs` and `microgrids` - a microgrid's rate always governs its members' pricing |
| `006_add_location_hierarchy_and_csv_import.sql` | `location_db.country` / `.state` / `.city`; upgrades the 7 legacy overlapping cities in place; imports 244 more US cities (top 5 per state) |
| `007_account_tier_and_storage_only_projects.sql` | `users.account_type` ('standard'/'commercial'); makes `inputs.panel_id` and `inputs.mppt_id` nullable so a project can be a panel-less, battery-only ("storage-only") microgrid asset |
| `008_systems_rename_and_project_management.sql` | Renames `projects`->`systems` (+ address & owner columns), renames every `project_id` FK to `system_id`; adds the new `projects`/`project_actions`/`project_materials` tables (work performed on a System) and the commercial-tier `payment_settings`/`payment_logs` tables |

### Local testing without MySQL

`includes/db.php` also supports SQLite (handy for quick local testing,
not recommended for production) - set `ESB_DB_DRIVER=sqlite` and the app
will use a SQLite file at `esb/data/esb.sqlite` instead. You'll need to
create that file from an equivalent SQLite schema first (the shipped
`sql/schema.sql` uses MySQL-specific syntax for generated columns and
`AUTO_INCREMENT`).

## Folder structure

The sidebar footer shows a small "Built with..." credit with a logo at
`assets/app_logo.png` - replace that file with your own logo (same
filename) to rebrand it; if the file is missing, the image just hides
itself and the text-only credit remains.

```
esb/
  config.php          - all configuration in one place (APP_FOLDER, DB creds, PRESETS_PER_PAGE)
  index.php            - redirects to dashboard or login
  login.php / register.php / logout.php
  account_settings.php  - account tier (standard/commercial)
  dashboard.php         - summary cards + monthly chart for a System
  systems.php             - create / edit name + Real Estate assignment / delete Systems
  system_edit.php          - the engineering inputs form (every adjustable field)
  real_estate.php            - Real Estate CRUD: the fixed property (address + Contact) a System is built on
  microgrids.php            - create / rename / delete microgrids (System rollups)
  microgrid_edit.php         - checklist of which Systems belong to a microgrid
  microgrid_dashboard.php     - combined totals + chart across a microgrid's member Systems
  projects.php                 - Project Management list (work performed on a System), with filters
  project_edit.php               - create/edit a Project: dates, manager, status, actions, materials
  presets.php               - browse + add/delete custom equipment presets
  instructions.php           - in-app user guide
  contacts.php                  - Contacts CRM: independent person records, assignable to Systems (all tiers)
  payment_settings.php          - PayPal vendor credentials + API audit log (commercial tier)
  project_payment.php            - customer-facing, tablet-handoff payment screen (commercial tier)
  includes/
    db.php                    - PDO connection (mysql or sqlite)
    auth.php                   - register/login/logout/session guard, account tier helpers
    calc.php                    - the sizing engine (pure functions)
    system.php                   - Real Estate/System/inputs/calculation data access (formerly project.php)
    real_estate.php               - Real Estate CRUD + lookup helpers
    contact.php                    - Contacts CRUD + lookup helpers
    workproject.php               - Project (work order) CRUD, actions, materials
    payments.php                   - PayPal settings/audit-log + a documented capture stub
    helpers.php                   - small shared utilities (e, url, csrf, ...)
    layout_top.php / layout_bottom.php - shared page shell (sidebar, topbar)
  sql/
    schema.sql                     - full MySQL schema + seed data
  data/                             - only used in SQLite dev mode
```

Vocabulary: a **System** is the permanent infrastructure (what this app used
to just call a "project") - one solar/battery/wind design at an address,
with an owner. A **Project** is a unit of *work* performed on a System (an
install, an expansion, a maintenance visit) with its own dates, manager,
status, actions, and materials - a System can have many Projects over its
life. See `includes/system.php` and `includes/workproject.php`.

## Database design

- **users** / **projects** - multi-user support; each user can have
  multiple independent system-design projects.
- **microgrids** / **microgrid_projects** - a microgrid is a named portfolio
  rollup of a user's existing projects (many-to-many via the join table).
  It has no hardware fields of its own; its "dashboard" is purely a sum of
  its member projects' already-persisted `calculations` snapshots. Projects
  are completely unaware of microgrids - no FK on `projects` at all.
- **panel_db / mppt_db / battery_db / wind_db / generator_db / location_db** - the
  preset/reference databases. Rows with `user_id IS NULL` are global presets
  seeded from `schema.sql`; rows with a `user_id` are custom entries a user
  added themselves via the Presets page (visible only to them).
- **energy_sources** - a project's energy mix: one row per source (solar/wind/
  other), each with a target % of daily demand and a dispatch `priority`
  (lower = used first). Line/Grid is never stored as its own row - it's
  always `100 - sum(other sources)`, computed on the fly.
- **inputs** - every adjustable field from the form, one row per project,
  including the optional backup generator selection and desired runtime.
- **calculations** - the sizing engine's output, one row per project,
  recalculated and overwritten every time inputs are saved. Monthly
  generation/consumption, the energy-mix breakdown, and generator sizing
  aren't stored separately - they're cheap to derive from this snapshot
  plus the relevant preset tables on page load (`calc.php`'s
  `monthly_analysis()`, `energy_mix_breakdown()`, and `calculate_generator()`).

## Security notes

- Passwords are hashed with `password_hash()` / verified with
  `password_verify()`.
- All database queries use PDO prepared statements.
- Every state-changing form includes a CSRF token, verified on submit.
- Projects are scoped to `user_id` on every read/write - one user can
  never view or edit another user's data.
- `includes/`, `sql/`, and `data/` each ship with a `.htaccess` that
  denies direct web access (Apache). If you're on Nginx, add an
  equivalent `location` block denying access to those paths.

## Extending

- Add more global presets by inserting more rows into `panel_db` /
  `mppt_db` / `battery_db` / `location_db` with `user_id = NULL`.
- The calculation engine (`includes/calc.php`) is a small set of pure
  functions - safe to unit test and to change without touching any page.
