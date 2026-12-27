<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/studio/quadratic-logo-dark.png">
    <img src="assets/studio/quadratic-logo.png" alt="Quadratic" width="360">
  </picture>
</p>

# Quadratic Survey

Quadratic is a self-hosted survey system built with PHP and MySQL. Combine single choice, multiple choice, Likert scales, written answers and **quadratic voting** in one survey.
Administrators design surveys, invite respondents by email or with a public link, and watch the results come in live.

![Quadratic workspace showing active, ended and draft surveys](docs/screenshots/overview.png)

## What is quadratic voting?
Each respondent gets a budget of voice credits for a question. Casting *n* votes on one option costs *n²* credits,
so 1 vote costs 1 credit, 2 votes cost 4 and 3 votes cost 9. Votes can be cast **in favour of** or **against** each option.
Because extra votes get expensive quickly, the result shows how strongly people feel, not only what they prefer.
The credit budget is enforced on the server, so a respondent can't exceed it by editing the page.

## Features
* **Question types:** single choice, multiple choice, Likert scale, short text and quadratic voting (with a configurable credit budget); any question can be required
* **Survey builder:** sections, drag-and-drop or button reordering, survey covers, a preview where you can try the voting controls, scheduling and duplication
* **Survey lifecycle:** Draft → Active (or Scheduled until it opens) → Suspended / Ended → Archived; activation locks the questions, and an ended survey can be reopened with a later closing time
* **Distribution:** personal invitation links sent by email, or a public link where respondents register with their name and email (optionally limited to one email domain). A public link can be replaced, which switches the old one off
* **Respondent experience:** works on phones, shows progress and the remaining credit budget, lets respondents review unanswered questions, keeps unsent answers through a reload, and ends with a printable confirmation
* **Results:** live reports with quadratic options ranked by net votes, answer distributions and written feedback, printing, and CSV export with one row per response or per answer
* **User management:** searchable users with role filters; role changes and removals take effect on the next request
* **Security:** role checks on every request, CSRF protection, prepared statements, bcrypt passwords, server-side answer validation, sign-in rate limiting, a strict Content-Security-Policy and safe uploads (see [Security](#security))

## Create and share a survey
1. Sign in as an administrator. Select **Create survey**, choose a cover, set the opening and closing times and continue to the [builder](docs/screenshots/builder.png).
2. Add questions and sections. Drag questions or use the up and down buttons. **Preview** lets you try the voting controls without recording answers.
3. Select **Activate survey** when the questions are ready. Activation locks the questions. If the opening date is in the future, the survey shows as **Scheduled** until it opens.
4. Choose **Invite** for personal email links or **Share link** for a public URL, where enabled. In **Invite**, select an outstanding recipient again to send a reminder, or choose **Revoke** to cancel their personal link. Sending to several people requires confirmation in the dialog.
5. Open [Reports](docs/screenshots/report.png) to inspect results, print or export CSV. Cards show distinct respondents and total submissions separately.

### Audience and verification

| Audience | Who can respond |
| --- | --- |
| Signed-in members (default) | Signed-in accounts only. No personal or public links. |
| Invitees only | Staff and subscribers with an active personal invitation accepted by SMTP. They can use their personal link or respond from My surveys. A completed, expired or revoked invitation no longer grants access. |
| Public link and members | Signed-in accounts, personal invitees and visitors registering through the shared link. The optional domain restriction applies to public registrations. |

Changing the audience retires all outstanding links, including personal invitations. Send new ones after saving. For public surveys, revoking a personal link leaves the other participation routes open. Duplicating a survey copies its settings into a draft without copying recipients or responses.

**Verify email with a one-time code** applies to all three routes. Configure SMTP before activating an invitation-only or verified survey. The respondent requests a six-digit code, valid for ten minutes and five attempts. Resending replaces the code for that attempt. Up to three requests per email and thirty per network are allowed in fifteen minutes. Verification lasts up to two hours within that browser session and applies to that specific account, public attempt or invitation. The app stores a password hash of the pending code in the session.

**One response per person** is selected in the creation form and enforced for invitation-only and verified surveys. Public registrations always allow one response per email. Verified surveys also enforce a unique normalized email across channels, even when two submissions arrive together. Addresses are trimmed and lowercased. Different addresses or aliases can belong to the same person.

### Results and audit history

* **Private results** is selected for new surveys. Reports, printouts and CSVs show aggregate choices, vote totals and comment counts only. Even the survey owner cannot download individual records. The database still stores individual answers and respondent details. Small groups and changes to live totals can reveal information about individuals. Avoid collecting unnecessary free text.
* For standard surveys, administrators can export totals or either row layout with names, emails, timestamps, stable IDs and free text removed. Rows are grouped using export-specific numbers in shuffled order. Only the creating administrator can see comments and explicitly request **Identifiable responses** or **Identifiable answers** through a CSRF-protected form. Those exports include stable submission IDs and respondent details. Free text and unusual combinations of answers may identify people.
* Verification and privacy settings lock at activation. Duplicate a launched survey to start a new collection under a different policy.
* **Audit log** is administrator-only. Filter by survey from a report or browse recent events in pages of 50. Events record the actor ID, time, action and applicable survey and user IDs. History covers account and role changes, survey and question edits, invitations, report views and export authorizations. A download event records authorization, even if the client cancels the transfer. The log excludes submitted content, credentials, codes and links. Account deletion preserves event IDs. The application offers no log-editing interface. Protect the database and its backups separately.
* Schedule `php scripts/prune_registrations.php` daily to delete incomplete public registrations older than 30 days. The command preserves registrations with recorded submissions. Docker users can schedule `docker compose exec -T web php scripts/prune_registrations.php` from the project directory. No scheduler is installed automatically.

### What respondents see on a phone

| Welcome | Details | Voting | Confirmation |
| --- | --- | --- | --- |
| ![Welcome and deadline](docs/screenshots/welcome.png) | ![Name and email form](docs/screenshots/details.png) | ![A quadratic vote and the remaining budget](docs/screenshots/voting.png) | ![Printable confirmation after submission](docs/screenshots/confirmation.png) |

Screenshots use sample surveys, accounts and responses.

### Manage access
Administrators can search [Users](docs/screenshots/users.png), filter by role, add accounts, edit details and remove access. Leave the password fields blank when editing to keep the current password. Staff and subscribers can take surveys and update their own accounts. Changing a password signs that account out everywhere else. Once [email](#option-3-manual-installation) and `APP_BASE_URL` are set, people can also reset a forgotten password themselves from the sign-in page.

## Getting started

### Requirements
* PHP **8.0+** with the `mysqli` and `mbstring` extensions (8.2 recommended). Enable `dom` to keep simple formatting from older surveys; without it they display as plain text
* MySQL 8.0 with InnoDB. The dump and locking queries target MySQL 8.
* Apache 2.4 with `mod_rewrite`. The bundled `.htaccess` blocks access to `.git/`, `.env`, the `app/` code folder, SQL dumps, scripts and uploaded files, and redirects the old names of renamed pages. For nginx, use [`docs/nginx.conf`](docs/nginx.conf), which repeats these rules
* Front-end libraries and PHPMailer are included in `assets/` and `PHPMailer-master/`. The interface uses local copies of the [Inter](assets/studio/inter-LICENSE.txt) font and [Lucide](assets/studio/lucide-LICENSE.txt) icons
* Or just Docker, for local development

### Option 1: Docker (recommended for development)
```bash
./scripts/init-env.sh             # once: writes .env with random passwords and stores the admin login
docker compose up -d --build      # MySQL + PHP/Apache; creates the database and the admin account
open http://localhost:8080        # log in with the admin email and password from .env
./tests/smoke_test.sh             # end-to-end checks against the running stack
```
* `.env` is git-ignored, so every developer gets their own random passwords and nothing secret is committed.
* To choose your own admin email, run `ADMIN_EMAIL=you@example.com ./scripts/init-env.sh` (or edit `.env` before the first start).
* `docker compose down -v` deletes the database; the next `up` recreates it from `database/survey_db_dump_20230724.sql`.
* MySQL only sets its passwords when it first creates the database. If you get "Database connection failed" after creating or changing `.env` (for example, with a database left over from an older version of this project), restore the matching credentials from your backup. Removing the volume permanently erases every survey and response.

### Email test
Checks invitations, one-time codes, privacy, audit events, password reset and simultaneous submissions. It starts its own copy of the app and a mail server that only stores messages, so nothing is really sent.
```bash
docker compose exec -T web php tests/mail_test.php    # Docker
php tests/mail_test.php                               # local MySQL
```

### Browser test (optional)
The Chromium test creates a survey, submits a response, checks the report and CSV downloads, changes the admin password (to the same one), and runs axe accessibility checks on the live pages. It needs Node.js 20 or later, reads the admin login from `.env`, and should run against a disposable development database.
```bash
npm ci --prefix tests
(cd tests && npx playwright install chromium)
npm test --prefix tests
```
Set `BASE_URL` if the server uses a different port, or `CHROMIUM_PATH` to use a Chromium you already have.

### Option 2: Claude Code cloud environment or a plain Ubuntu machine (no Docker)
Use `bash scripts/cloud-setup.sh` as the environment's setup script, or run it as root on a fresh Ubuntu box.
It installs PHP and MySQL, generates `.env`, loads the database, creates the admin account and serves the app on port 8080.
Run the tests with:
```bash
LOCAL_MYSQL=1 ./tests/smoke_test.sh
```

### Option 3: Manual installation
1. Create a database and import `database/survey_db_dump_20230724.sql`. For an existing install, see [Upgrading](#upgrading-an-existing-database) instead.
2. Configure the app with environment variables, or copy `config.local.php.example` to `config.local.php` (git-ignored):

   | Setting | Purpose |
   |---|---|
   | `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASSWORD`, `DB_NAME` | MySQL connection |
   | `APP_BASE_URL` | Public URL used in emailed survey links, e.g. `https://survey.example.com` |
   | `APP_DEBUG` | `1` shows PHP errors and enables development behaviour (respondents may retake surveys; questions of non-draft surveys can be edited). Keep `0` in production |
   | `APP_TIMEZONE` | Defaults to `Asia/Singapore` |
   | `PUBLIC_SURVEY_EMAIL_DOMAIN` | Optional, e.g. `example.org`: public-link respondents must use this email domain |
   | `SMTP_HOST`, `SMTP_PORT`, `SMTP_USERNAME`, `SMTP_PASSWORD`, `SMTP_FROM` | Outgoing mail for survey invitations, verification codes and password resets. The default host is Gmail, which needs an app password: create one at <https://myaccount.google.com/apppasswords> (requires 2-Step Verification) |
   | `SMTP_ENCRYPTION` | `tls` (STARTTLS, the default), `ssl` (the default for port 465) or `none` for a local relay |
3. Create the first administrator from the command line:
   ```bash
   ADMIN_EMAIL=you@example.com ADMIN_PASSWORD='a-long-password' php scripts/create_admin.php
   ```
   Further users are added from the app's user management pages.
4. Make `assets/uploads/` writable by the web server.

### Upgrading an existing database
Back up the database and stop application writes. Use a single migration process with permission to alter tables. Run the following from the updated checkout before accepting traffic. The Docker web container runs it at startup.

```bash
php scripts/migrate.php
```

Change 06 preserves the existing public-capable audience, unverified participation and standard reporting for legacy surveys. Existing CSV integrations now receive de-identified data by default. Only an active administrator whose account ID matches the survey owner can export identifiable data.

The script applies changes 03 through 06, repairs legacy sections and assigns persistent submission IDs to existing answers. It preserves the previous export rule of starting a new response when a question repeats for the same person. Legacy data does not record explicit submission boundaries. Verify historical totals against your backup. Running just the SQL files omits the backfill.

If the migration reports duplicate email addresses, reconcile those accounts before retrying. The script will not merge or remove users. Use `MIGRATE_DB_USER` and `MIGRATE_DB_PASSWORD` for a separate migration account. Web requests that require the updated database return HTTP 503 until the upgrade completes.

Rebuild the Docker web image with `docker compose up -d --build` to install the access log settings. For manual installations, reload the web server and PHP workers after updating configuration. Refresh browser tabs before submitting responses. Users must sign in again after upgrading.

Installs from before sections and archiving also need `db_change_01.sql` and `db_change_02.sql` first. Read `db_change_02.sql` before running it: it deletes answers that did not come from a public link.

Never commit credentials: `.env` and `config.local.php` are git-ignored. Legacy MD5 passwords from old installs are upgraded to bcrypt automatically at the next login.

## Project layout
| Path | Contents |
|---|---|
| `*.php` (root) | Only the URLs people and the browser open: the workspace (`index.php`), sign-in, the AJAX endpoint (`ajax.php`), the pop-up loader (`modal.php`), CSV export and the respondent pages (`survey*.php`) |
| `app/lib/` | Code the pages share: configuration (`config.php`), sessions, CSRF and access checks (`security.php`), the database connection, the AJAX actions (`actions.php`), email, and survey rules |
| `app/partials/` | Shared page parts (head, sidebar, top bar, public layout) and forms used by more than one page |
| `app/pages/` | The workspace pages that `index.php?page=…` shows; the `page` value is the file name, e.g. `index.php?page=survey_builder` shows `survey_builder.php` |
| `app/modals/` | The pop-up forms and details that `modal.php?name=…` loads |
| `database/` | Schema with sample surveys, and upgrade scripts for older installs |
| `scripts/` | `init-env.sh`, `create_admin.php`, `migrate.php` (database updates), `cloud-setup.sh` and the development server router |
| `assets/studio/` | The interface's stylesheet, scripts, icons, covers and font |
| `tests/smoke_test.sh` | End-to-end HTTP test (run by CI on every push and pull request) |
| `tests/mail_test.php` | Invitations, password reset and simultaneous submissions (also run by CI) |
| `tests/browser.cjs` | Optional Chromium journey and accessibility test |
| `docs/` | Setup guides, screenshots and the nginx config (`nginx.conf`) |

## Security
Every request is authenticated and authorised per role, protected against CSRF, and uses prepared statements.
Respondent answers are validated on the server, including the quadratic-voting credit budget.
Sign-in is blocked for 15 minutes after five wrong passwords for an account from one network address. Behind a reverse proxy, configure the web server to pass on the visitor's address (for example Apache's `mod_remoteip`, or nginx's `set_real_ip_from`); otherwise all visitors count as one.
Pages only run scripts from `assets/`: a Content-Security-Policy blocks inline scripts and `onclick` attributes, so put new scripts in a file.
An unverified public poll accepts the address as entered. Anyone with an unverified personal link can use it. Enable email verification to require mailbox access.
Treat personal invitation links as private. Changing an account's email address invalidates all outstanding invitations and reset links for that account. Resend invitations to the new address. Links expire at their stored deadline or when the survey closes, whichever comes first. New links use the closing time at issuance. Extending or reopening a survey does not extend links by itself: choose **Share link** or send the invitation again, and the link lasts until the new closing time.

The app replaces personal links with session-only references once they are opened, and sends a no-referrer policy. A public link stays in the address bar of its first page so that people can pass it on. Exclude URL queries and referrers in every access log, proxy and analytics system, including the first request for an invitation or reset link. For Apache, use `CustomLog /var/log/apache2/access.log "%a %t %m %U %>s %b"` in the virtual host in place of combined logging. The Docker image and example nginx configuration already omit these fields. Apply an appropriate retention policy to existing logs.

### Response data

Each accepted submission has a stable ID in both identifiable CSV layouts. Reports distinguish submissions from distinct respondents. Where permitted, reports show 50 written comments per question at a time.

Updated clients submit one `answers_json` field with a value or explicit null for each question. Public registrations require a CSRF token and each attempt is bound to the registering session. The maximum answer payload is 4,000,000 bytes. Activation checks capacity including worst-case text escaping. Keep PHP and proxy request limits above this with room for multipart fields.

## Contributing
Questions, bug reports and pull requests are welcome via GitHub issues and pull requests. Please run `./tests/smoke_test.sh` and the email test before opening a pull request.

## License
Copyright (C) 2022-2026 JW Zhu. The Quadratic Online Survey System is free software under the [GNU Affero General Public License version 3](LICENSE) (`AGPL-3.0-only`), with additional attribution terms in [NOTICE.md](NOTICE.md).

You may use, modify and share it at no charge. If you share a modified version, or run one as a service for other people, you must make its complete source code available under the same license, keep the attribution "Based on Quadratic Online Survey System by JW Zhu — https://github.com/jwzhu-maker/quadratic-survey", and mark your changes. Using it under any other terms, such as in a closed-source product or service, requires the copyright holder's written permission. See [NOTICE.md](NOTICE.md).

Bundled third-party libraries (PHPMailer and the front-end libraries in `assets/`) keep their own licenses.

If you improve it, please send the change back as a pull request.

## Acknowledgements
* [Simple Online Survey System using PHP/MySQLi](https://www.sourcecodester.com/php/14590/simple-online-survey-system-using-phpmysqli-source-code.html) by oretnom23, the starting point of this project in 2022 (see [NOTICE.md](NOTICE.md))
* [PhpStorm](https://www.jetbrains.com/phpstorm/)
* [Apache](https://httpd.apache.org/)
* [MySQL](https://www.mysql.com/)
* [PHP](https://www.php.net/)
* [Bootstrap](https://getbootstrap.com/)
* [AdminLTE](https://adminlte.io/)
* [Font Awesome](https://fontawesome.com/)
* [jQuery](https://jquery.com/)
* [PHPMailer](https://github.com/PHPMailer/PHPMailer)

## Change Log
### 0.1 - 1.0
* Initial release
* Add user registration
* Add user login
* Add user logout
* Add user profile
* Add user change password
* Add user forgot password
* Add user reset password
* Change the DB to have public survey user Id and also fix some bugs of survey question number sequence and download csv file format
* Change the survey number to default 6 figures
* Fix the bug for 2nd page onwards, the 'Copy Link' button is not working
* Implement the quadratic voting report data calculation and display
* Change the public_survey_user_id to use  to transfer among pages
* Adjust the survey report UI and upgrade the system to v1.0

### 1.1
* Fix the bug for without total_credits, the quadratic voting questions cannot be saved.
* Hide Manage Survey Questions when survey status is in suspended.
* When the survey is in Active, ignore the start date comparison with current date
* Only ignore checking the start_date with currrent_date relationship
* Fix the bug for edit_survey dates comparison, as the current_date is always GMT date by default
* Fix the 1 page cannot have 2 more quadratic questions issue
* Fix the incomplete survey logic
* When the survey is cancelled by user, do not need to update the DB record
* Fix the bug for quadratic voting question saving issue
* Fix the quadratic voting question Option number issue

### 1.2
* Fix the quadratic voting percentage calculation in view_survey_report.php when multiple quadratic questions in one page
* Only hide the questions in Active or Suspended mode in production server
* Add survey preview, archive, delete, clone functions; And display survey description, question in formatted manner
* Adjust the survey description display in preview page
* Complete Archive Survey clone, download results and end-to-end experience

### 1.3
* Add survey section to all surveys
* Remove the '&lt;pre&gt;' tag in description
* Remove bold for description and the field labels “Survey title” and “Description”
* Adjust the survey title and description display and fix some section bugs
* Adjust section title to allow html tags
* Fix the section id is wrong when edit and save the existing questions

### 1.4
* Fix the csv report issues when title has html tags
* Fix the NULL condition for some array in view_survey_report.php
* Remove html tags for survey title in survey_list.php
* Support html in quadratic voting questions' options

### 1.5
* Implement the section for survey, and rename section name, display correct Respondent view for sections; implement clone survey with multiple sections
* Implement the initial version of copy question to other sections
* Fix some section numbering issues
* Give a new key name for all the options of copied question
* Fix the issue when multiple survey list page becomes one page, the tooltip cannot work properly for 2nd page onwards
* To apply DB escape to the copied questions; add question number, section number in copy questions to... page
* Add more text color styles and improve error handling for copy_question function

### 1.6
* Enhance several parts and allow html format in section title
* Add 'page.dt' event in survey_list table, to fix the issue of tooltip now shown properly when table page changes
* Remove any possible single quote (') in the places where allow html format

### 1.7
* Security hardening after a full code review: authentication and role checks on every endpoint, CSRF protection, prepared statements, bcrypt passwords, safe file uploads, server-side answer and quadratic-credit validation, XSS escaping
* Configuration via environment variables / `config.local.php`
* Fixed public survey flow, email invitations, CSV export, survey cloning/deletion and the DB dump import
* Added a Docker development stack, an end-to-end smoke test and CI

### 1.8
* No default accounts or passwords in the repository: the sample `admin@admin.com` login and the seeded respondent account are gone, and so are the fixed development database passwords
* `scripts/init-env.sh` writes a git-ignored `.env` with random passwords and the first admin login; `scripts/create_admin.php` creates that admin (Docker and the cloud setup run it automatically)
* PHP's built-in server now uses `scripts/dev-router.php`, which applies the same deny rules as `.htaccess` (so `.env`, SQL dumps and scripts are never served)
* Removed the unused `composer.phar` and the personal contact email; rewrote this README
* License changed from MIT to the GNU AGPL v3 (`AGPL-3.0-only`) with attribution terms; see `LICENSE` and `NOTICE.md`

### 1.9
* Redesigned the whole interface, on desktop and phone: sign-in, navigation, the overview, survey collections, the builder and reports
* The builder, preview and live survey share one questionnaire; authors can reorder questions, try quadratic voting, schedule collection and share a link from the builder
* Survey covers (`database/db_change_03.sql` for existing databases)
* Public flow: per-link registration, progress, review of unanswered questions, clear link states and session-bound confirmations
* Reports show vote distributions and written feedback; searchable user management with role filters
* Optional Chromium browser test with accessibility checks (`tests/browser.cjs`)
* New Quadratic logo (`assets/studio/quadratic-logo.png`, plus a dark-mode version) based on the interface's Q mark; the respondent pages no longer point to a missing logo file

### 2.0
* Add email invitations to the workspace, with who was invited and who has responded
* Add required questions, one response per person, and reopening an ended survey
* Rank quadratic voting results by net votes, and add a CSV layout with one row per response
* Add password reset by email, limit sign-in attempts, and sign out other sessions when a password changes
* Keep unsent answers when a respondent reloads the page
* Reuse a survey's public link instead of creating a new one each time, and add a button to replace it
* Fix options such as "<18" showing as blank, and answers such as "I <3 this" being cut off in the CSV
* Fix long answers with line breaks losing their last characters
* Fix duplicate responses when the same person submits twice at the same moment
* Fix suspended surveys getting stuck after their closing time
* Fix the "resubmit form" warning when a respondent reloads the questions
* Block inline scripts with a Content-Security-Policy
* Remove about 50 front-end libraries and demo files that the app no longer loaded (62 MB)
* Update PHPMailer to 7.5.0, jQuery to 3.7.1, jQuery UI to 1.13.3, DataTables to 1.13.11 and Bootstrap to 4.6.2

### 2.1
* Choose who can respond: signed-in members, invited people only, or anyone with the public link
* Optional email verification with a one-time code, with one response per verified address
* Private results show totals only; standard CSV files leave out names, emails and free text
* Audit log of administrator actions and downloads
* Each response has its own ID, so reports and CSV files count responses and people separately
* Reserve each account email for one account, and cancel open invitations when it changes
* Links now expire with their survey. Links sent before this update keep working until their survey closes, and sharing or inviting again extends a link to a new closing time
