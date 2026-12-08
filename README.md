# UNIMAS Student Attendance & At-Risk Monitoring System

A web application for educators to import, track, and monitor student attendance across multiple semesters and class groups. The system automatically highlights at-risk students who fall below an attendance threshold, allowing for early intervention.

## Workflow

1. **Create a semester.**
2. **Create, rename, or delete groups** in the semester.
3. **Import the group roster** (registered students) from a DOCX, PDF, XLSX, CSV, or TXT file, or by pasting raw text.
4. **Add sessions**, either:
   - from the Master Attendance Grid with **+ Add Session** (week number + date), then upload the PDF later, or
   - from **Import Attendance PDF**, which creates the session and imports it in one step.
5. **View all sessions** in the Master Attendance Grid.
6. **Upload and parse an attendance PDF for any session** using the upload icon in that session's column header.
7. **Edit or delete sessions** using the pencil and bin icons in the column header.
8. **Export** the grid to Excel (`.xlsx`) or PDF.

## Core Features

- **Multi-Tenant Architecture**: Each registered user gets their own private workspace for their semesters and groups.
- **Hierarchical Management**: Organize attendance by `Semester -> Group -> Session`.
- **Roster Import**: Finds a 6-digit matric number followed by a name. Word (`.docx`) rosters are read table by table. Names with `A/L`, `A/P`, or hyphens are kept whole.
- **Automated PDF Parsing**:
  - A student listed in the attendance PDF is marked **present**, even if they have no check-out time. Roster students not in the PDF count as **absent**.
  - Students in the PDF who aren't on the group's roster are skipped. The result message shows how many were recorded and skipped.
  - Choosing a PDF on the import page reads the week number and date from its header (e.g. `... - Week 10 ...`, `Date:2026-12-01`) and fills in the form. Both fields stay editable.
- **One Session per Day**: Each group has at most one session per date. Uploading a second PDF for the same date merges into the existing session instead of duplicating it, and each student keeps a single record. Use this when students from one group join another group's session.
- **Session Management**: Sessions can be added without a PDF, re-uploaded, edited (week/date), or deleted (removes their attendance records).
  - A session with no PDF yet shows **Not imported** and `–` in the grid and exports. It doesn't count towards attendance rates until a PDF is uploaded.
  - When uploading into a session, a PDF dated differently from the session is still imported, but you get a warning.
- **Master Attendance Grid**: A spreadsheet-like view of each student's attendance rate, status, and week-by-week presence.
  - Absent cells have a reason box that grows to fit longer text (Enter saves, up to 255 characters).
  - The group page includes a pie chart of present vs absent, with the percentage shown on hover.
- **At-Risk Detection**: Students below the 80% attendance threshold are flagged red in the grid and highlighted yellow in Excel and PDF exports. Thresholds are set in [config/attendance.php](config/attendance.php).
- **Smart Filtering & Sorting**: Filter the grid to "At-Risk" or "Good Standing" students, and sort by name.
- **Custom Email Verification**: Registration uses a 6-digit email verification code rather than magic links.

## Tech Stack

- **Framework**: [Laravel 12](https://laravel.com/)
- **Authentication**: Laravel Breeze (Blade stack)
- **Frontend / Styling**: [Tailwind CSS](https://tailwindcss.com/), Vanilla JavaScript, [Chart.js](https://www.chartjs.org/)
- **Database**: MySQL (via Eloquent ORM)
- **PDF Extraction**: [smalot/pdfparser](https://github.com/smalot/pdfparser)
- **Excel Export**: [phpoffice/phpspreadsheet](https://github.com/PHPOffice/PhpSpreadsheet)
- **PDF Export**: [barryvdh/laravel-dompdf](https://github.com/barryvdh/laravel-dompdf)

## Local Setup & Development (without Docker)

1. Clone the repository.
2. Make sure PHP has the `gd` and `zip` extensions enabled. They are required by PhpSpreadsheet and for reading `.docx`/`.xlsx` rosters. On XAMPP, uncomment `extension=gd` and `extension=zip` in `C:\xampp\php\php.ini`.
3. Run `composer install` and `npm install`.
4. Copy `.env.example` to `.env` and configure your database settings (`DB_HOST=127.0.0.1` for a local MySQL).
5. Set `MAIL_MAILER=log` in your `.env` to test registration codes locally (they will print to `storage/logs/laravel.log`).
6. Run `php artisan key:generate`.
7. Run `php artisan migrate --seed` to scaffold the database.
8. Run `npm run build` to compile the Tailwind CSS assets.
9. Serve the application via `php artisan serve`.

## Running with Docker

This project uses [dockerfile](dockerfile) (`php:8.5.12-apache`, pinned to a patched PHP release, + `pdo_mysql`, `zip`, `gd`, Composer, Node.js 22) and [compose.yaml](compose.yaml) (`app` + `mysql:8.4`).

### 1. Prerequisites
- Install and start **Docker Desktop** (with WSL 2 enabled on Windows).
- Stop Laragon (or any local Apache/Nginx/MySQL) so ports `80` and `3306` do not conflict. *(Alternatively, set `APP_PORT=8080` and `FORWARD_DB_PORT=3307` in `.env`.)*

### 2. Configure `.env`
Update your `.env` file to point to the `mysql` Docker service:

```env
APP_URL=http://localhost

DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=lab_demo
DB_USERNAME=root
DB_PASSWORD=
```

*(If you set a `DB_PASSWORD`, MySQL will use it as `MYSQL_ROOT_PASSWORD`; if left empty, `MYSQL_ALLOW_EMPTY_PASSWORD=1` allows passwordless root access locally.)*

> **Note:** `DB_HOST=mysql` is the Docker service name and only resolves *inside* Docker. Running `php artisan migrate` directly from Windows will fail with `getaddrinfo for mysql failed`. Run Artisan through the container instead (see below).

### 3. Build & Start the Containers
From the project root, build the image and start the services in the background:

```powershell
docker compose up -d --build
```

### 4. Initial Setup & Migrations
Run Composer, Artisan, and Vite commands inside the `app` container. The project folder (including `vendor/`) is shared with the container, so code changes apply immediately.

```powershell
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate
docker compose exec app npm install
docker compose exec app npm run build
```

After pulling new changes, run `docker compose exec app php artisan migrate` again to apply any new migrations.

### 5. (Optional) Import Existing Database Backup
If migrating from Laragon, import your `.sql` dump (e.g. `lab_demo.sql`) into the Docker MySQL container *(omit `-p` if `DB_PASSWORD` is empty)*:

```powershell
Get-Content lab_demo.sql -Raw | docker compose exec -T mysql mysql -uroot -p
```

Then run `docker compose exec app php artisan migrate` to bring the imported schema up to date.

To verify the imported tables and records:

```powershell
docker compose exec mysql mysql -uroot -p -e "SHOW TABLES; SELECT COUNT(*) FROM students;" lab_demo
```

### 6. Access & Stop
- **Open the app:** `http://localhost` (or `http://localhost:8080` if `APP_PORT` was changed).
- **Stop containers:** `docker compose down` *(database data persists in the `mysql-data` volume)*.

## Running Tests

The test suite can run against an in-memory SQLite database, without Docker:

```powershell
$env:DB_CONNECTION="sqlite"; $env:DB_DATABASE=":memory:"; php artisan test; Remove-Item Env:DB_CONNECTION, Env:DB_DATABASE
```

*(The last part clears the variables so later Artisan commands in the same window use your real database again.)*

Key tests for the attendance features:
- `tests/Feature/AttendanceSessionManagementTest.php`: adding, uploading, editing, and deleting sessions.
- `tests/Feature/GroupAttendanceImportMergeTest.php`: merging a second PDF into the same day's session.
- `tests/Feature/AttendanceImportPreviewTest.php`: reading the week and date from the PDF header. One test uses a real attendance PDF at `sample/sample data.pdf`. The `sample/` folder is git-ignored because it holds real student data, so that test is skipped when the file isn't present.

## Feedback & Contact

Found a bug, ran into an issue, or have an idea to improve the system? I'd love to hear from you. ^^

- **Email:** [jazzjoane@gmail.com](mailto:jazzjoane@gmail.com)
- **LinkedIn:** [Jazzier Joane](https://www.linkedin.com/in/jazzier-joane/)

When reporting a bug, please include:
- what you were trying to do and the steps to reproduce it,
- what you expected to happen and what actually happened (screenshots or the error message help),
- a sample file if the problem is with a PDF or roster import. **Remove or anonymise student names and matric numbers first.**