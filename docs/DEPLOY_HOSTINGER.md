# Deploying to Hostinger Shared Hosting

The app is pure PHP + static HTML/JS, designed to drop into a Hostinger shared
hosting account with no special configuration.

## 1. Prerequisites on your Hostinger plan

- **PHP 8.0+** (8.3 recommended). hPanel → Advanced → PHP Configuration.
- **MySQL database**. hPanel → Databases → MySQL Databases. Note the database
  name, user, password, and host (usually `localhost`).
- **File Manager** or **FTP** access (FileZilla works).

Confirm allowed PHP ini overrides on your plan. The app expects:

| Setting               | Required | Notes |
|-----------------------|----------|-------|
| `upload_max_filesize` | ≥ 32 M   | Set via root `.htaccess`; rejected silently on some plans |
| `post_max_size`       | ≥ 33 M   | Same |
| `memory_limit`        | ≥ 256 M  | For PDF generation; 128 M usually works for ≤25 MB models |
| `max_execution_time`  | 30–90 s  | Per-algo; runner survives via chained continuation |

If the `php_value` lines in `.htaccess` aren't permitted on your plan, set
these in hPanel → PHP Configuration instead.

## 2. Upload the project

Upload the **entire project directory** (everything from this folder) to your
domain's document root, typically `public_html/`. Preserve the folder
structure. After upload you should have:

```
public_html/
├── index.html
├── .htaccess
├── api/
├── algorithms/
├── assets/
├── config/
├── data/
├── lib/
├── samples/
├── sql/
└── storage/
```

If the project lives in a subdirectory (e.g. `public_html/carbon/`), open the
URL `https://your-domain.com/carbon/`.

## 3. Create the MySQL schema

1. hPanel → Databases → phpMyAdmin → select your database → **SQL** tab.
2. Open `sql/schema.sql` from the project, copy its contents into the SQL
   editor, click **Go**.
3. Verify tables `jobs`, `elements`, `materials_assigned`, `algo_runs` were
   created.

## 4. Configure database credentials

Edit `config/db.php` (via File Manager or FTP):

```php
return [
    'driver'   => 'mysql',
    'host'     => 'localhost',
    'port'     => 3306,
    'database' => 'u123456789_carbon',     // your hPanel DB name
    'username' => 'u123456789_app',        // your hPanel DB user
    'password' => 'YOUR_PASSWORD_HERE',    // your hPanel DB password
    'charset'  => 'utf8mb4',
    // ... leave the rest as-is
];
```

## 5. Storage permissions

The `storage/` directory and its subdirectories must be **writable** by PHP.
On most Hostinger plans the default umask gives this for free; verify in
File Manager → right-click `storage` → Permissions = **0775** (or 0777 if 0775
fails). Same for `storage/uploads`, `storage/jobs`, `storage/results`,
`storage/logs`.

## 6. Update the error log path (optional)

In root `.htaccess`, replace `u_replace_with_hostinger_user` in the
`php_value error_log` line with your actual Hostinger username (visible in
hPanel → File Manager path), or remove that line entirely to use the default
PHP error log.

## 7. Smoke-test

Open `https://your-domain.com/` in a browser:

1. Fill the project form, click **Create Project**.
2. Drag/drop `samples/simple_box.obj` (also uploaded with the project).
3. Confirm element list appears (20 elements).
4. Click **Confirm & Compute Baseline**. Baseline embodied carbon should be
   ~52,000 kg CO₂e.
5. Click **Run All 12 Algorithms**. Watch live status — each algorithm should
   complete in 1–10 s.
6. After all 12 finish, click **Download PDF Report**.

If any step fails, check `storage/logs/{job_id}.log` for the error.

## 8. Common issues

**"Failed to load material database JSONs"** — `data/*.json` files weren't
uploaded or have wrong line endings. Re-upload via FTP in **binary** mode.

**"Database error: SQLSTATE[HY000] [1045] Access denied"** — wrong DB
credentials in `config/db.php`. Hostinger requires the prefixed format
`u123456789_dbname` / `u123456789_user`.

**"Sandbox failed to initialize"** — only relevant if you're running this in
Claude Code's sandbox. Not applicable to Hostinger.

**Run stalls mid-algorithm** — your plan's `max_execution_time` is below the
algorithm's per-iteration cost. Lower the population size or iterations in
the **Optimization Setup** step (`pop` and `iter` fields), or raise
`max_execution_time` in `.htaccess`.

**PDF generation fails with "Allowed memory size exhausted"** — raise
`memory_limit` in `.htaccess` to `512M`. Confirm Hostinger allows it.

**Upload fails for files > 25 MB** — Hostinger's hard cap, not negotiable on
shared. Simplify the model in your CAD tool first.

## 9. Optional: set up cleanup cron

To auto-clean jobs older than 30 days:

```
hPanel → Advanced → Cron Jobs → Add new cron
Schedule: 0 4 * * *   (daily at 04:00)
Command:  curl -s "https://your-domain.com/api/cleanup.php?confirm=yes" > /dev/null
```

Or trigger manually from the URL when needed.

## 10. Optional: lock down access

The app has no authentication. If you want to restrict it to yourself, add
HTTP basic auth via `.htaccess`:

```
AuthType Basic
AuthName "Carbon Calculator"
AuthUserFile /home/uXXXXX/.htpasswd
Require valid-user
```

Generate `.htpasswd` via hPanel → Directory Privacy.
