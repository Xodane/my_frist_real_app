# Al-Khalil Phase 2: live database + browser smoke testing

## Important safety notes

- These initial tests are read-only. The PHP test uses SELECT and information_schema only. The HTTP/browser tests issue GETs only and never submit the login form.
- They do not replace full staging workflows (creating students, posting payments, grading exams, export/print, or backup/restore).
- Do not run write/workflow tests against the live production database. Use a separate staging database with synthetic test records.
- No database passwords are printed by the test scripts.

## 1. Start the local services

1. Open XAMPP Control Panel; start **Apache** and **MySQL**.
2. Confirm the app loads in your browser. Default URL is `http://localhost/Alkhalil_system_management` if the folder is inside `C:\xampp\htdocs\Alkhalil_system_management`.
3. If you use another URL, set it in PowerShell before testing, e.g.:

   ```powershell
   $env:ALKHALIL_BASE_URL = 'http://localhost/your-folder-name'
   ```

4. Ensure `db_config.php` exists in the application root and points to the database you intend to inspect. If not present, copy `db_config.example.php` to `db_config.php` and configure it. Never put a production password into a file you intend to share.

## 2. Run live database and HTTP smoke tests

From the application root in PowerShell:

```powershell
Set-ExecutionPolicy -Scope Process -ExecutionPolicy Bypass -Force
$env:Path += ';C:\xampp\php'
$env:ALKHALIL_BASE_URL = 'http://localhost/Alkhalil_system_management'
.\tests\phase2\run_phase2.ps1
```

The DB smoke script checks connection, database/server metadata, core tables, the `exam_final_results` view, `expenses.recorded_by` type, and the login lockout columns. It does not reveal student names or row contents.

The HTTP smoke checks the login page, login/CSRF fields, session-cookie flags and that unauthenticated visits to admin/teacher/parent dashboards return to login.

## 3. Turn on real browser testing (Python; no Node.js)

This uses Playwright's Python package and its Chromium browser. Node.js/npm are not required.

```powershell
python -m pip install --user playwright
python -m playwright install chromium
```

Then run:

```powershell
python .\tests\phase2\browser_playwright.py
```

The browser script checks visible login controls, PHP session cookie flags, a 390px mobile viewport, and unauthenticated access redirects. It saves screenshots under `tests\phase2\results\`.

## 4. Interpreting the result

- `PASS`: the specific smoke check passed in this local environment.
- `FAIL`: inspect the printed check and fix the underlying config, database schema, HTTP route, or page issue.
- `BLOCKED`: required local setup is missing (e.g. DB config or Chromium).
- `SKIP`: only the optional Playwright browser stage was not installed.

A green result confirms these limited smoke tests only. A full end-to-end acceptance test still needs a disposable staging database plus dedicated synthetic admin/teacher/parent accounts.
