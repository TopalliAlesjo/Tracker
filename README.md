[![Tracker at a glance: click to watch the video](docs/video/tracker-preview-en.gif)](docs/video/tracker-presentation-en.mp4)

**▶ [Watch the presentation video](docs/video/tracker-presentation-en.mp4)** (a minute and
a half) · **[Step-by-step tutorial](docs/video/tracker-demo.mp4)** (three and a half
minutes, Italian interface). No audio, made-up data.

[![Leggi in italiano](https://img.shields.io/badge/Leggi_in-italiano-2f6fed?style=for-the-badge)](README.it.md)

# Tracker

A configurable, self-hosted issue tracker to report, assign and follow issues:
projects, customers, statuses and permissions are up to you. Laravel 13, PHP 8.5,
Livewire 4, MySQL. The interface is available in English and Italian.

Source-available and free to use, even at work; reselling it is not allowed
([license](#license)).

Current state: all the everyday pages (my overview, issue list with filters, issue
details, reporting, editing, status changes, recap, statistics, changelog, roadmap,
account, administration), email notifications, users and projects with per-customer
access, import from another tracker, REST API, guided installation, status and
workflow management, AI access via MCP. Progress is in
[docs/AVANZAMENTO.md](docs/AVANZAMENTO.md), differences from the old tracker in
[docs/DIFFERENZE.md](docs/DIFFERENZE.md).

> The documents in `docs/` and the comments in the code are in Italian.

## Installation

| Where | What you need | Guide |
|---|---|---|
| On your computer, to try it or develop it | Docker with Compose v2 | [Locally](#locally) |
| On a server, with Docker (recommended) | Docker with Compose v2, a domain, ports 80 and 443 free | [In production with Docker](#in-production-with-docker) |
| On a server, without Docker | PHP 8.5, MySQL 8.4, Composer 2, a web server | [In production without Docker](#in-production-without-docker) |

In every case, start by downloading the code:

```sh
git clone https://github.com/TopalliAlesjo/Tracker.git
cd Tracker
```

### Locally

```sh
cp .env.example .env
docker compose up -d --build   # app, database, worker (queued email) and scheduler
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose restart worker scheduler
```

Then open http://localhost:8092: the [guided installation](#guided-installation) starts.

### In production with Docker

The domain must already point to the server. Replace `tracker.example.com` with yours:

```sh
sh docker/production/init.sh tracker.example.com
docker compose -f compose.production.yaml --env-file .env.production up -d --build
```

1. The first command creates `.env.production` with random keys and passwords and shows
   the **installation code**: keep it at hand.
2. The second one builds and starts everything. The HTTPS certificate is obtained and
   renewed automatically.
3. Open `https://tracker.example.com`, enter the code and follow the
   [guided installation](#guided-installation).

If a proxy (Nginx, Traefik…) already handles HTTPS, add `--proxy` to the first
command. **Keep a copy of `.env.production`** in a safe place and never upload it to
Git: without `APP_KEY` the encrypted data can no longer be read.

Memory, backups and proxies: [docs/PRODUZIONE.md](docs/PRODUZIONE.md#con-docker) (Italian).

### In production without Docker

With PHP 8.5 and its extensions, MySQL 8.4, Composer 2 and an empty database:

```sh
composer install --no-dev --classmap-authoritative
cp .env.example .env
php artisan key:generate
```

Fill in `.env` (address, database, `APP_ENV=production`, `APP_DEBUG=false`,
`TRACKER_INSTALL_TOKEN`), then:

```sh
php artisan tracker:check-config
php artisan migrate --force
php artisan optimize
```

The web server (site root: `public/`), the queue and cron remain to be configured.
Extensions, versions and ready-made examples for Nginx, systemd and cron:
[docs/PRODUZIONE.md](docs/PRODUZIONE.md#senza-docker) (Italian).

### Updating

[Back up](docs/PRODUZIONE.md#backup) first, then:

```sh
git pull
docker compose -f compose.production.yaml --env-file .env.production up -d --build
```

Without Docker, after `git pull` repeat `composer install` and the commands listed in
[docs/PRODUZIONE.md](docs/PRODUZIONE.md#installazione) (Italian).

### If something goes wrong

| Problem | What to do |
|---|---|
| The page does not open | `docker compose ps` and `docker compose logs app`; on first start the database takes a few tens of seconds |
| Error 500 right after starting locally | `composer install` or `key:generate` is missing |
| Port 8092 is in use | change `8092:80` in `compose.yaml` and `APP_URL` in `.env` |
| Emails are not sent | **Manage → Status** tells you whether the queue or the scheduler is stopped |
| A wrong address prevents you from signing in | `TRACKER_SETTINGS_FROM_ENV=true` in `.env` |

## Guided installation

Until it is complete, every page leads to `/install`; afterwards, that address no longer
exists. If the server can be reached from the internet, set `TRACKER_INSTALL_TOKEN` in
`.env` first: without that code nobody can install in your place.

The installer follows your browser's language.

1. **Server**: requirements and database; it warns you if the scheduler is stopped or if
   the environment is not a production one.
2. **Address**: public address and time zone (the name is always “Tracker”).
3. **Administrator**.
4. **Email**: off until you turn on “Tracker sends email”; it then asks for the SMTP
   server (or uses the one in `.env`), tries to connect before moving on and can send a
   test email.
5. **Data**: first project with its categories, or an **import from the old tracker**.
6. **Statuses**, matched with those of the old tracker if you are importing.
7. **Import** (only from the old tracker): run by the scheduler; Tracker opens when it is
   done.

The values from steps 2 and 4 are stored in the database (the SMTP password is encrypted
with `APP_KEY`), take precedence over `.env` and can be changed in **Manage → Settings**
(`/admin/settings`, permission `config.set`). If a wrong address prevents you from
signing in, `TRACKER_SETTINGS_FROM_ENV=true` in `.env` makes Tracker ignore them.

The administrator is the one you choose during installation. To get projects, issues and
one user per role (`demo.manager`, `demo.developer`, `demo.reporter`…), in development
only: `docker compose exec app php artisan db:seed --class=DemoSeeder`. The password of
new demo users is in `database/seeders/DemoSeeder.php`; existing ones keep theirs.

## Managing statuses

**Manage → Statuses and workflow** (`/admin/statuses`), for roles with the
`statuses.manage` permission (only `administrator` by default). Four views:

- **Statuses**: a sortable list and a page for each status with its name per language,
  color, meaning (open, resolved, closed), initial status, active, where it can be
  reached from, where you can go next and which roles can set it.
- **Map**: the path of issues from one status to another.
- **Try it**: pick a role and a starting status, and it tells you where you can go and
  what is missing for the others. It also considers unsaved changes.
- **Full table**: the “from → to” matrix and the roles, all together.

Changes stay pending until you press “Save”; “Discard changes” drops them. The text color
in badges (black or white) is chosen automatically for contrast.

Rules that block saving: a single initial status (active and of the open type), at least
one active closed status, unique keys and names, valid colors, existing roles, no
transition from a status to itself. Warnings that do not block: statuses that cannot be
reached from the initial one, statuses with no way out, statuses no role can set.

If two administrators edit at the same time, the second save is refused and the page
offers to load the updated version.

## AI access (MCP)

Tracker exposes an [MCP](https://modelcontextprotocol.io) server at `/mcp` (HTTP
transport), so an AI assistant (Claude Code, Claude Desktop, Codex, Cursor…) can use it
as a tool.

- **Tokens** (called “keys” in the pages): each user creates and revokes them in
  **AI assistants** (`/account/ai`). A token is shown only once; the database only keeps
  its hash. It always expires (durations in `config/tracker/mcp.php`).
- **Authentication**: only the `Authorization: Bearer <token>` header. The browser
  session is not valid on the MCP endpoint.
- **Password changes** (including recovery or a reset by the administrator): all of the
  user's keys are revoked and must be created again.
- **Permissions**: the AI acts as the user who owns the token and goes through the same
  checks as the interface. The role needs the `mcp.use` permission (by default developer,
  manager and administrator): if it is removed, existing tokens stop working immediately.
- **Limits**: 120 requests per minute per user (`requests_per_minute`). Tokens that
  expired more than a week ago are deleted every day by the scheduler
  (`php artisan schedule:run` from cron).
- **Turning it off**: `TRACKER_MCP_ENABLED=false` in `.env`.

Connecting from Claude Code (the AI assistants page shows the command ready to paste):

```sh
claude mcp add --transport http --scope user tracker https://tracker.example/mcp --header "Authorization: Bearer <token>"
```

Available tools (`app/Mcp/Tools`, each can be turned off in Manage → AI and MCP):

| Tool | Type | What it does |
|---|---|---|
| `current-user` | read | User, role and permissions the AI is working for |
| `list-projects` | read | Visible projects with code, categories, versions and what the user can do |
| `list-statuses` | read | Statuses, colors, transitions and the statuses the user can reach |
| `list-users` | read | Users of a project (by default those who can be assigned) |
| `search-tickets` | read | Search with the list's filters (status, assignee, text, priority, tag, dates, overdue), paginated |
| `get-ticket` | read | Full ticket: fields, visible notes, attachments, relationships, `you_can`, history on request |
| `tracker-summary` | read | Numbers by status, priority, assignee, overdue, opened in the last 7/30 days |
| `read-attachment` | read | Text and code attachments as text, images as images |
| `get-note-versions` | read | All versions of a note's text (to view or restore) |
| `create-ticket` | write | New ticket (category, priority, severity, tags, assignee, due date…) |
| `update-ticket` | write | Edits the fields; says which ones the user cannot touch |
| `change-status` | write | Status change with workflow, resolution and note |
| `assign-ticket` | write | Assigns (also "me") or removes the assignment |
| `add-note` / `update-note` | write | Public or private notes, time spent; versions are kept |
| `manage-tags` | write | Adds or removes tags |
| `link-tickets` | write | Links or unlinks (related, duplicate, parent/child) |
| `watch-ticket` | write | Follows a ticket or stops following it |
| `add-attachment` | write | Attaches text or a base64 file, with the upload rules |

**AI assistants** (`/account/ai`, in the menu of those with `mcp.use`) guides you in four
steps: program (Claude Code, Claude Desktop, Cursor, VS Code, Codex, Gemini CLI or
other), key, configuration to copy with the key already filled in, live check of the
first connection. The instructions are in `app/Support/Mcp/ConnectionGuide.php`: to
support another program, just add it there.

**Manage → AI and MCP** (`/admin/mcp`, permission `mcp.manage`, administrator only): a
main switch and four views. Connect (the same guide), Tools (on or off, with calls and
errors of the last 7 days), Keys (of all users, with revocation) and Call log (never
arguments or responses). The switch only concerns the MCP server: the REST API stays
active until the keys are revoked.

## Ticket overview

`/situation`, for those with `recap.view` (manager and administrator), only for the
projects where they have that permission. It splits open tickets into four levels:

- **To unblock now**: urgent or immediate, stuck beyond the threshold or overdue;
- **Need attention**: other urgent ones, overdue, important ones that are stuck;
- **To keep an eye on**: stuck, or important without an assignee;
- **On track**: the rest, visible by opening “Open in total”.

For equal urgency, those only waiting for a release come first, then severity and days of
waiting. Thresholds, release statuses and texts are in `config/tracker/dashboard.php`;
the rule is in `app/Support/Tickets/Situation.php`.

## REST API

Under `/api/rest` there is a REST API for issues and projects, compatible with the old
tracker's: existing clients work by changing the base address.

| Method and path | What it does |
|---|---|
| `GET users/me` | The token's user, access level, visible projects |
| `GET projects`, `GET projects/{id}` | Visible projects with categories, versions and readable custom fields |
| `GET issues?page_size=&page=&project_id[]=&search=&filter_id=` | List and search (closed ones excluded); `filter_id`: `assigned`, `reported`, `monitored`, `unassigned` |
| `GET issues/{id}` | Issue with visible notes, attachments, relationships, tags and custom fields |
| `POST issues` | New issue: `summary`, `description`, `project`, `category`, `handler`, `priority`, `severity`, `view_state`, `custom_fields`, `tags`, `files`… as `{"id": …}` or `{"name": …}` |
| `PATCH issues/{id}` | Edits only the fields sent, including `status`, `handler`, `resolution`, `custom_fields` |
| `DELETE issues/{id}` | Deletes the issue (`tickets.delete`) |
| `POST issues/{id}/tags`, `DELETE issues/{id}/tags/{tag_id}` | Tags by name or id |
| `POST issues/{id}/relationships`, `DELETE issues/{id}/relationships/{id}` | Relationships: `{"issue": {"id": 5}, "type": {"name": "related-to"}}` |
| `POST issues/{id}/monitors` | Watchers: `{"users": [{"name": "mario"}]}`; with no users, the caller |
| `POST issues/{id}/notes` | Note: `{"text": "…", "view_state": {"name": "private"}}`, optional files |
| `POST issues/{id}/files` | Attachments: `{"files": [{"name": "log.txt", "content": "<base64>"}]}` |
| `GET issues/{id}/files[/{file_id}]` | Attachments with base64 content |

- **Tokens**: the same as in “AI assistants”, in the `Authorization: <token>` header
  (like the old tracker) or `Authorization: Bearer <token>`. Same `mcp.use` permission
  and same request limit as MCP.
- Responses use the old tracker's format (`name` in English, `label` in the default
  language); every call has the user's permissions and goes through `TicketService`.
- Code: `app/Http/Controllers/Api/RestController.php`,
  `app/Support/Api/RestJson.php`, routes in `routes/api.php`, tests in
  `tests/Feature/RestApiTest.php`.

To add an MCP tool: a class in `app/Mcp/Tools` (see the existing ones), registered in
`app/Mcp/TrackerServer.php`, with a test in `tests/Feature/McpToolsTest.php`. Tools
extend `TrackerTool` and go through `TicketService`, `Workflow` and `ProjectPermissions`,
never their own checks; ticket responses use `App\Mcp\Support\TicketPresenter`.

## Issues

Pages and behavior:

- **My overview** (`/`): the boxes of `my_view_page.php` (assigned to me, unassigned,
  reported by me, resolved, recently modified, monitored by me), plus the timeline.
- **View issues** (`/tickets`): the old tracker's filter (`IssueFilter`), search, sorting
  by column, saved and shared filters (`/tickets/filters`), permanent link, bulk actions,
  printing, CSV/Excel export, columns chosen in Account → Manage columns.
- **Details** (`/tickets/{id}`): fields, public/private notes, attachments with Dropzone,
  relationships, watchers, tags, history; buttons to edit, assign, change status,
  monitor, stick, move/copy, send a reminder.
- **Reporting**, **editing** and **status changes** with the old tracker's pages.
- **Ticket recap** (`/recap`, permission `recap.view`): waiting issues, sorted by days in
  their status (from the history).
- **Statistics** (`/summary`), **Changelog** and **Roadmap**.
- The old tracker's addresses (`view.php?id=12`, `my_view_page.php`…) are redirected to
  the matching pages.

All changes go through `App\Support\Tickets\TicketService` (permissions, history,
notifications); who sees what is decided only by
`App\Support\Projects\ProjectPermissions`; filter, columns and bulk actions are in
`app/Support/Tickets/`.

## Notifications

Email and a **bell** in the top bar for: mentions, assignments (also as a collaborator),
new notes and status changes on followed tickets, field changes, new tickets in your
projects, assigned tickets that have been stale for too long. In **Account → Edit
preferences** everyone chooses “Immediately”, “Daily digest”, “Only in Tracker” (bell) or
“Never” (initial values in `config/tracker/notifications.php`). Emails are queued: you
need the worker (`php artisan queue:work`, the `worker` service in Docker) and the
scheduler for the digest (`schedule:run` from cron, the `scheduler` service). No alert
goes to whoever made the change, to disabled users or to those who cannot see the ticket
or the private note. `TRACKER_NOTIFICATIONS=false` turns them off.

## Access security

- **New users**: by default they receive an **email invitation** to choose their password
  (link valid for 72 hours). Alternatively, a password generated or written by the
  administrator, which must be changed at first sign-in.
- **Forgotten password** from the sign-in page (link valid for 60 minutes; the response
  does not reveal whether the email exists).
- **Account**: name, email, password (changing it closes other sessions and revokes AI/API
  keys); **Preferences**: notifications, time zone, language, refresh.
- **Two-factor authentication** (TOTP: Google/Microsoft Authenticator, 1Password…) from
  **Account → Two-factor authentication**, with 8 recovery codes. Mandatory for the roles
  in `two_factor_required_roles` (`config/tracker/users.php`); the administrator resets it
  from the user's page. After 5 wrong codes you go back to the password; after 20 in one
  day the code is blocked until the next day.
- **OpenID Connect single sign-on** (Entra ID, Google, Keycloak, Okta…) with
  `TRACKER_SSO_*` (`config/tracker/sso.php`): only those who already have an active account
  with the same email, verified by the provider, can sign in (Entra ID does not say so:
  use `TRACKER_SSO_TRUST_EMAIL=true` only with a single company tenant). At first sign-in
  the account is linked to the provider's identity.
- **Content-Security-Policy**: scripts only from Tracker with a nonce, no external
  resources; images in texts only if they are Tracker attachments.
- **Activity log** (Manage, permission `audit.view`): users created/edited/disabled,
  project access (before/after), passwords, invitations, projects, categories, versions,
  statuses, fields, tags, webhooks, AI access, appearance, deleted tickets, failed
  sign-ins. Entries are readable sentences that can be filtered by topic, person and
  period.

Emails are HTML (with a text version and an embedded logo, no external resources): the
frame is in `resources/views/components/mail`, the contents in `resources/views/mail`.
They use the server chosen in Manage → Settings or, if there is none, the `MAIL_*`
configuration in `.env` (in development `MAIL_MAILER=log`: they end up in
`storage/logs/laravel.log`).

## Import from the old tracker

The easiest way is the “Data” step of the guided installation: a MySQL user with SELECT
only is enough. It detects the table prefix by itself, shows what it found, proposes the
statuses (custom ones are added, with their name and color if the old tracker keeps them
in the database) and copies in the background with `tracker:import-pending`, started by
the scheduler every minute. If it stops, the administrator fixes the problem and retries
from the same page, without duplicates. The old tracker's password is stored encrypted
and deleted at the end. The report stays in Manage → Status. The administrator created
during installation keeps their email, password and role even if the old tracker has the
same username or email.

After installation, or for more control, from the command line:

```sh
# in .env: LEGACY_DB_HOST, LEGACY_DB_DATABASE, LEGACY_DB_USERNAME, LEGACY_DB_PASSWORD
php artisan tracker:import --dry-run      # checks and counts, writes nothing
php artisan tracker:import --files=/path/to/attachments
```

- It only reads from the old tracker (preferably with a SELECT-only MySQL user).
- It first checks that every status in use has a `legacy_id` in Tracker.
- **Tickets, notes, attachments and relationships keep the same number**: `#123` and
  `~456` in texts keep working.
- Users: role from the access level (`legacy_level` in `roles.php`), disabled users stay
  disabled, **the old tracker's password stays valid** (at first sign-in the MD5 becomes
  bcrypt). Empty or duplicate emails become `name.id@import.invalid` (reported at the end
  of the import).
- Access: those who saw all projects, from developer up, become internal; the others get
  the public projects and the private ones they belonged to, with their project role, and
  private notes if the role sees them.
- Attachments stored in the database or on disk (`--files`); those not found are listed.
  Subprojects, project status and visibility, version details, the issues' enumerated
  fields, watchers, tags and custom fields (with values and history) are imported too.
- Always use a **local copy** of the old tracker's database, never the production one.
- It can be run again: it updates what was already imported and rewrites the history of
  imported tickets. So it must be completed **before** using Tracker in production.

## Users and projects

**Manage → Users** (`/admin/users`, permission `users.manage`) and **Projects**
(`/admin/projects`, permission `projects.manage`), administrator only by default. The
password is asked again before opening them (like the old tracker's reauthentication).

- **New user**: the type (Customer or Internal) pre-fills role and access
  (`config/tracker/users.php`). The username is suggested from the name. The first
  password can be chosen by the user through the invitation, generated and shown only
  once, or written by you.
- **Internal**: sees all active projects; private notes depend on the role (permission
  `notes.private`, by default developer and manager).
- **Customer**: only sees the projects ticked on their page. For each one: *Role in this
  project* (if different from their own), *Sees private notes*, *Only sees their own
  issues* (those they reported), *Version* (only sees tickets with that version, target
  version or fixed in version). **Copy access from another customer** reuses another
  user's projects and limits. Projects, versions and categories: Manage → Projects.
- **Can sign in**: turning it off blocks access and immediately ends the session and MCP
  access. “Generate a new password” closes open sessions and revokes AI/API keys.

The rules are only in `App\Support\Projects\ProjectPermissions`: tickets and notes must
use that class, not their own checks.

## Mentions in notes

`<x-mention-textarea wire:model="body" :project="$ticket->project_id" />` is a text area
that, when you type `@`, suggests the active users whose username or a word of whose name
starts with what you typed (`@a` → `@anna`, `@andrew`…), usernames first. Arrow keys to
choose, Enter or Tab to insert, Esc to close. With `project` it only suggests those who
see that project; a customer still only sees those who work on their projects. It works
with `wire:model` in Livewire components or with `name` in regular forms (it uses
Alpine). Code in `public/js/mentions.js`, data from `GET /mentions/users?q=…&project=…`.

## Text formatting

Descriptions and notes use the same syntax as the old tracker (with Markdown on), so
imported texts look as they did before: `**bold**`, `*italic*`, `~~strikethrough~~`,
`` `code` ``, ```` ``` ```` blocks, lists, tables, quotes, headings (`# Heading`, with the
space). A single line break is kept. `#123` becomes a link to the ticket, `~456` to the
note, `@user` is highlighted if the user exists. Web and email addresses become links.
Hand-written HTML is shown as text, except `<b>`, `<i>`, `<u>`, `<em>`, `<strong>`,
`<br>`, `<p>`, `<pre>` and lists (without attributes).

In views: `<x-formatted :text="$note->body" />`, or
`<x-formatted inline :text="$ticket->summary" />` for single-line texts. Code in
`app/Support/Formatting/TextFormatter.php`, options in `config/tracker/formatting.php`.

## Features beyond the old tracker

- **Custom fields** (Manage → Fields): 11 types, read/write thresholds per role,
  visible/required for reporting, editing, resolving and closing; `custom_name` columns,
  API and import.
- **Reporting**: similar issues while you type the summary, draft saved in the browser,
  automatic due date by priority (`due_hours_by_priority`).
- **Issue**: “+1” votes, collaborators besides the assignee, readable code `PRJ-120` (the
  code is set in the project), time spent on notes with a report (“Time spent” menu),
  canned texts for notes (Account).
- **List**: quick edit (priority, “Assign to me”, status) from the menu next to the
  pencil, keyboard shortcuts (`?` for the list).
- **Global search**: in the “Issue # or text” box a number or `PRJ-120` opens the issue,
  any other text searches issues, notes and attachments.
- **My overview**: “Collaborating” and “Stale for more than N days” boxes; which ones to
  show and in what order is set in the preferences.
- **Absences**: in Account you set until when and the substitute, who receives new
  assignments.
- **Statistics**: charts of opened/resolved per week and average days to resolve.
- **Incoming email**: `php artisan tracker:mail-in < message.eml` (from fetchmail or the
  mail server) or a POST to `/mail/inbound` with `X-Tracker-Token`. Replies to
  notifications become notes, private when the issue has private notes the sender can see. Only emails authenticated by your own mail server count
  (Authentication-Results with DMARC, DKIM or SPF of the sender's domain;
  `TRACKER_MAIL_IN_AUTHSERV_ID`, mandatory: it is your server's name in that header).
  Automatic replies (holidays, receipts, failed deliveries) are ignored.
- **Webhooks** (Manage → Webhooks): signed JSON (HMAC) or text for Slack and Mattermost,
  a card for Teams (address from “Workflows”); never private issues or notes, and issues
  of private projects only through that project's webhooks.
- **Git**: push webhooks from GitHub, GitLab or Gitea at `/git/webhook`; “#123” or
  “PRT-123” add a note, “fixes #1, #2” moves the issues to `fix_status`; the lines
  “Merge pull request #45” and “PR #45” are ignored.
- **Attachments on S3**: `TRACKER_ATTACHMENTS_DISK=s3` with the `AWS_*` variables.
- Personal **RSS feed** (Account) and Word export from the print page.

## Where to customize

| File | Contents | Can be changed after installation |
|---|---|---|
| `config/tracker/statuses.php` | Status presets offered during installation | Does not change existing statuses |
| `config/tracker/roles.php` | Roles, labels, permissions | Yes, after a deploy |
| `config/tracker/general.php` | Languages of names, time zone, installation code, first user's role | Yes |
| `config/tracker/formatting.php` | Markdown, links to tickets/notes, mentions, allowed HTML tags | Yes |
| `config/tracker/fields.php` | Priorities, severities, private by default, attachments, tickets per page | Yes |
| `config/tracker/recap.php` | Recap statuses and waiting threshold | Yes |
| `config/tracker/notifications.php` | Events, initial values, digest time | Yes |
| `config/tracker/users.php` | Values proposed for internal users and customers, generated password length, number of @ suggestions | Yes |
| `config/tracker/dashboard.php` | Ticket overview: maximum waiting days by priority, release statuses, texts | Yes |
| `config/tracker/mcp.php` | AI access: on/off, token durations, request limit | Yes |
| `config/tracker/mail.php` | Incoming email: token, project and category of new issues | Yes |
| `config/tracker/git.php` | Git integration: secret, user, status for “fixes #123” | Yes |
| `config/tracker/sso.php` | OpenID Connect single sign-on | Yes |
| `config/tracker/retention.php` | Retention days for the nightly cleanup | Yes |
| Statuses panel | Statuses, colors, workflow, permissions per status (in the database) | Yes, immediately |

New issues are private by default: set `private_by_default` to `false` in
`config/tracker/fields.php` to change that.

After every change to these files: `php artisan tracker:check-config`. It applies the
same rules as the panel; run it on deploy too, before `config:cache`.

## Environments

`compose.production.yaml` is for production; `compose.yaml` and `Dockerfile` in the main
folder are for development only. **Manage → Status** shows whether the database, queue,
scheduler, email and attachments are working.

Dates are stored in UTC and shown in the `TRACKER_TIMEZONE` time zone (`Europe/Rome` by
default).

## Code

- `app/Support/Statuses/StatusSetRules.php`: all the rules and warnings about statuses.
  Used by the installation, the panel and `tracker:check-config`.
- `app/Support/Statuses/StatusSetRepository.php`: loads and saves the status set in a
  transaction.
- `app/Support/Statuses/Workflow.php`: the only place that decides which statuses a user
  can move a ticket to.
- `app/Livewire/Concerns/EditsStatusSet.php` +
  `resources/views/livewire/partials/status-editor.blade.php`: the shared editor.
- `app/Livewire/Install/Installer.php`, `app/Livewire/Admin/StatusManager.php`.
- `app/Mcp/TrackerServer.php` + `app/Mcp/Tools/`: MCP server and tools; route in
  `routes/ai.php`, tokens in `app/Livewire/Account/AiAccess.php`.

In the database statuses are identified by their key (e.g. `work_in_progress`), never by
name: renaming or translating a status breaks nothing. `legacy_id` is the status number in
the old tracker, for importing data.

## Languages

English and Italian: everyone chooses theirs in their **preferences**, the default one is
in **Manage → Settings**. Adding another takes one translation file and one line of
configuration: [docs/LINGUE.md](docs/LINGUE.md) (Italian).

## Checks

```sh
docker compose exec app composer test
```

It runs `tracker:check-config`, Pint, Larastan (level 8) and the Pest tests. Tests always
use in-memory SQLite: `tests/TestCase.php` stops if another database is configured, so as
not to empty the development one.

## License

Tracker is source-available: you can use, modify and distribute it for free, even at work.
**You cannot resell it**, nor charge for a product or service (hosting and support
included) based largely on Tracker: see [LICENSE](LICENSE) (MIT with Commons Clause).

Some interface files belong to third parties and stay under their own licenses, including
the GPL: they are listed in [THIRD-PARTY.md](THIRD-PARTY.md) (Italian) and the resale ban
does not apply to them.
