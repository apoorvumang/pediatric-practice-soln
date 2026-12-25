# Codex guide

Read CLAUDE.md for the module map and README.md for installation context. Use the existing checkout and assigned branch. Keep changes focused and describe validation and limitations in the PR.

## Application structure

- Start at index.php. Staff pages include header.php, which loads local connect.php and header_db_link.php, then render content and include footer.php. Patient pages use patient-header.php and patient-footer.php. Preserve the distinction between staff and patient authorization.
- The root doctors table maps each authenticated doctor to a separate practice database. Use the existing session and header_db_link.php for that selection. Verify tenant isolation and never trust a request parameter to choose a database.
- Match the procedural PHP style. Pair search-*.php forms with search-*-results.php handlers and put shared logic in descriptive *-func.php files. Follow the existing FPDF helpers for schedules, invoices and certificates.
- Validate inputs, use parameterized queries, escape output for its context and handle errors without exposing patient data. Keep secrets in environment variables via phpdotenv. Never commit .env, connect.php, vendor/ or patient records.

## Local checks

- Use PHP 8.3 with mysqli and Composer install from composer.lock. Use synthetic records in isolated MySQL databases. Avoid importing dumps containing real records.
- Run php -l on changed PHP files. Exercise affected forms and handlers together, including invalid input, session checks and cross-practice access. Inspect generated PDFs when changing document code.
- Treat test-email.php, test_twilio.php, testsms.php and webhook scripts as integrations with potential side effects. Use offline mocks or skip and report them. Keep tests away from production.
- Update README.md for setup changes and CLAUDE.md for major feature changes. Keep deployment separate from development checks. Review deploy.sh and git-pull.sh before any authorized release.
