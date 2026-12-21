# Database schema

MariaDB, database `cuc_v3` (tests: `cuc_v3_testing`). 15 migration files in `api/database/migrations/`, 44 tables. Generated from `information_schema` on 21 December 2026 (phase 0 baseline); the migrations are the source of truth.

Conventions: money `DECIMAL(20,4)` with a currency code; every tenant table carries `conference_id` with a global scope; soft deletes (`deleted_at`) everywhere except `audit_logs`.

## Change log

Every new migration is described here **before** it is written: date, phase, file name, tables and columns added or changed, reason and D-numbers, and how existing data is kept.

| Date | Phase | Migration | Change | Why |
|---|---|---|---|---|
| 2026-12-21 | p0 | (none) | Baseline recorded below | |
| 2026-12-21 | p1 | `2026_12_21_000001_normalise_associate_posting_position.php` | Data only: `UPDATE postings SET position = 'associate_pastor' WHERE position = 'associate'` (all rows, soft-deleted included). No column changes. `down()` is a no-op: once normalised the legacy rows cannot be told apart, and `associate_pastor` is the only correct value. | D25, D61: registration stored `associate`, the code reads `associate_pastor` (dashboard view, admin screens). Non-destructive; no row is removed. Registration still accepts `associate` input and stores `associate_pastor`. |
| 2026-12-21 | p1 | `2026_12_21_000002_create_password_reset_tokens_table.php` | New table `password_reset_tokens` (`email` varchar(255) PK, `token` varchar(255) hashed, `created_at` timestamp null), Laravel 12's standard shape; created only if missing. Not tenant-scoped (the broker looks it up by email before any conference is known; tokens are short-lived, 60 min) a row is deleted by the broker when its token is used or a new link replaces it; expired, unused rows are removed by the scheduled `auth:clear-resets` (hourly, `routes/console.php`). | D46, D61: self-service forgot password by email, no SMS. |

## Baseline tables

### `announcements`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| author_id | bigint(20) unsigned | NO | MUL FK→users |
| title | varchar(255) | NO |  |
| body | text | NO |  |
| audience | longtext | YES |  |
| attachment_path | varchar(255) | YES |  |
| published_at | timestamp | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |

### `announcement_reads`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| announcement_id | bigint(20) unsigned | NO | MUL FK→announcements |
| user_id | bigint(20) unsigned | NO | MUL FK→users |
| read_at | timestamp | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |

### `app_notifications`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | YES | MUL FK→conferences |
| user_id | bigint(20) unsigned | NO | MUL FK→users |
| type | varchar(64) | NO |  |
| title | varchar(255) | NO |  |
| body | text | YES |  |
| data | longtext | YES |  |
| read_at | timestamp | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |

### `attachments`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| submission_id | bigint(20) unsigned | NO | MUL FK→submissions |
| field_key | varchar(128) | NO |  |
| path | varchar(255) | NO |  |
| mime | varchar(128) | NO |  |
| size | int(10) unsigned | NO |  |
| checksum | char(64) | NO |  |
| uploaded_by | bigint(20) unsigned | NO | MUL FK→users |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |

### `audit_logs`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | YES | MUL FK→conferences |
| user_id | bigint(20) unsigned | YES | MUL FK→users |
| action | varchar(64) | NO |  |
| subject_type | varchar(64) | YES |  |
| subject_id | varchar(64) | YES |  |
| ip | varchar(45) | YES |  |
| user_agent | varchar(512) | YES |  |
| meta | longtext | YES |  |
| created_at | timestamp | NO |  |

### `backups`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | YES | MUL FK→conferences |
| path | varchar(255) | NO |  |
| size | bigint(20) unsigned | NO |  |
| created_by | bigint(20) unsigned | YES | MUL FK→users |
| downloaded_at | timestamp | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |

### `cache`

| Column | Type | Null | Key |
|---|---|---|---|
| key | varchar(255) | NO | PRI |
| value | mediumtext | NO |  |
| expiration | int(11) | NO | MUL |

### `cache_locks`

| Column | Type | Null | Key |
|---|---|---|---|
| key | varchar(255) | NO | PRI |
| owner | varchar(255) | NO |  |
| expiration | int(11) | NO | MUL |

### `churches`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| district_id | bigint(20) unsigned | NO | MUL FK→districts |
| name | varchar(255) | NO |  |
| type | varchar(16) | NO |  |
| active | tinyint(1) | NO |  |
| sort | smallint(5) unsigned | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `conferences`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| name | varchar(255) | NO |  |
| slug | varchar(64) | NO | MUL |
| logo_path | varchar(255) | YES |  |
| theme | longtext | YES |  |
| default_language | varchar(8) | NO |  |
| default_currency | varchar(8) | NO |  |
| structure_labels | longtext | YES |  |
| settings | longtext | YES |  |
| is_demo | tinyint(1) | NO |  |
| status | varchar(16) | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `corrections`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| submission_id | bigint(20) unsigned | NO | MUL FK→submissions |
| requested_by | bigint(20) unsigned | NO | MUL FK→users |
| note | text | NO |  |
| requested_at | timestamp | NO |  |
| resolved_at | timestamp | YES |  |
| resolved_by | bigint(20) unsigned | YES | MUL FK→users |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |

### `currencies`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| code | varchar(8) | NO |  |
| name | varchar(255) | NO |  |
| symbol | varchar(16) | NO |  |
| decimals | tinyint(3) unsigned | NO |  |
| is_default | tinyint(1) | NO |  |
| active | tinyint(1) | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `delegations`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| user_id | bigint(20) unsigned | NO | MUL FK→users |
| form_id | bigint(20) unsigned | YES | MUL FK→forms |
| scope_type | varchar(16) | NO |  |
| scope_id | bigint(20) unsigned | YES |  |
| expires_on | date | YES |  |
| granted_by | bigint(20) unsigned | NO | MUL FK→users |
| revoked_at | timestamp | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |

### `departments`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| key | varchar(64) | NO |  |
| name | varchar(255) | NO |  |
| sort | smallint(5) unsigned | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `department_users`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| department_id | bigint(20) unsigned | NO | MUL FK→departments |
| user_id | bigint(20) unsigned | NO | MUL FK→users |
| role | varchar(16) | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `device_tokens`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | YES | MUL FK→conferences |
| user_id | bigint(20) unsigned | NO | MUL FK→users |
| platform | varchar(16) | NO |  |
| token | text | NO |  |
| keys | longtext | YES |  |
| token_hash | char(64) | NO | UNI |
| last_seen_at | timestamp | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |

### `districts`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| zone_id | bigint(20) unsigned | NO | MUL FK→zones |
| name | varchar(255) | NO |  |
| status | varchar(16) | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `draft_field_edits`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| submission_id | bigint(20) unsigned | NO | MUL FK→submissions |
| field_path | varchar(255) | NO |  |
| user_id | bigint(20) unsigned | NO | MUL FK→users |
| edited_at | timestamp | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |

### `failed_jobs`

Rows older than 7 days are pruned daily by the scheduled `queue:prune-failed --hours=168` (`routes/console.php`).

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| uuid | varchar(255) | NO | UNI |
| connection | text | NO |  |
| queue | text | NO |  |
| payload | longtext | NO |  |
| exception | longtext | NO |  |
| failed_at | timestamp | NO |  |

### `forms`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| key | varchar(64) | NO |  |
| name | varchar(255) | NO |  |
| display_name | varchar(255) | YES |  |
| department_id | bigint(20) unsigned | YES | MUL FK→departments |
| cycle | varchar(16) | NO |  |
| subject_level | varchar(16) | NO |  |
| due_rule | longtext | YES |  |
| status | varchar(16) | NO |  |
| current_version_id | bigint(20) unsigned | YES | MUL FK→form_versions |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `form_versions`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| form_id | bigint(20) unsigned | NO | MUL FK→forms |
| version | int(10) unsigned | NO |  |
| definition | longtext | NO |  |
| checksum | char(64) | NO |  |
| published_at | timestamp | YES |  |
| created_by | bigint(20) unsigned | YES | MUL FK→users |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `jobs`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| queue | varchar(255) | NO | MUL |
| payload | longtext | NO |  |
| attempts | tinyint(3) unsigned | NO |  |
| reserved_at | int(10) unsigned | YES |  |
| available_at | int(10) unsigned | NO |  |
| created_at | int(10) unsigned | NO |  |

### `job_batches`

| Column | Type | Null | Key |
|---|---|---|---|
| id | varchar(255) | NO | PRI |
| name | varchar(255) | NO |  |
| total_jobs | int(11) | NO |  |
| pending_jobs | int(11) | NO |  |
| failed_jobs | int(11) | NO |  |
| failed_job_ids | longtext | NO |  |
| options | mediumtext | YES |  |
| cancelled_at | int(11) | YES |  |
| created_at | int(11) | NO |  |
| finished_at | int(11) | YES |  |

### `metrics`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| submission_id | bigint(20) unsigned | NO | MUL FK→submissions |
| form_id | bigint(20) unsigned | NO | MUL FK→forms |
| period_id | bigint(20) unsigned | NO | MUL FK→periods |
| district_id | bigint(20) unsigned | YES | MUL FK→districts |
| zone_id | bigint(20) unsigned | YES | MUL FK→zones |
| church_id | bigint(20) unsigned | YES | MUL FK→churches |
| field_key | varchar(128) | NO |  |
| row_key | varchar(128) | YES |  |
| value_num | decimal(20,4) | YES |  |
| value_text | text | YES |  |
| currency_code | varchar(8) | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |

### `migrations`

| Column | Type | Null | Key |
|---|---|---|---|
| id | int(10) unsigned | NO | PRI |
| migration | varchar(255) | NO |  |
| batch | int(11) | NO |  |

### `model_has_permissions`

| Column | Type | Null | Key |
|---|---|---|---|
| permission_id | bigint(20) unsigned | NO | PRI FK→permissions |
| model_type | varchar(255) | NO | PRI |
| model_id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | PRI |

### `model_has_roles`

| Column | Type | Null | Key |
|---|---|---|---|
| role_id | bigint(20) unsigned | NO | PRI FK→roles |
| model_type | varchar(255) | NO | PRI |
| model_id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | PRI |

### `officer_assistants`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| assistant_user_id | bigint(20) unsigned | NO | MUL FK→users |
| officer_user_id | bigint(20) unsigned | NO | MUL FK→users |
| permissions | longtext | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |

### `periods`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| cycle | varchar(16) | NO |  |
| year | smallint(5) unsigned | NO |  |
| number | tinyint(3) unsigned | NO |  |
| starts_on | date | NO |  |
| ends_on | date | NO |  |
| due_on | date | NO |  |
| label | varchar(64) | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `period_waivers`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| district_id | bigint(20) unsigned | NO | MUL FK→districts |
| form_id | bigint(20) unsigned | NO | MUL FK→forms |
| period_id | bigint(20) unsigned | NO | MUL FK→periods |
| reason | text | NO |  |
| granted_by | bigint(20) unsigned | NO | MUL FK→users |
| granted_at | timestamp | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `permissions`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| name | varchar(255) | NO | MUL |
| guard_name | varchar(255) | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |

### `personal_access_tokens`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| tokenable_type | varchar(255) | NO | MUL |
| tokenable_id | bigint(20) unsigned | NO |  |
| name | text | NO |  |
| token | varchar(64) | NO | UNI |
| abilities | text | YES |  |
| last_used_at | timestamp | YES |  |
| expires_at | timestamp | YES | MUL |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |

### `postings`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| user_id | bigint(20) unsigned | NO | MUL FK→users |
| district_id | bigint(20) unsigned | NO | MUL FK→districts |
| church_id | bigint(20) unsigned | YES | MUL FK→churches |
| position | varchar(24) | NO |  |
| claims_zone_leadership | tinyint(1) | NO |  |
| status | varchar(16) | NO |  |
| starts_on | date | YES |  |
| ends_on | date | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| active_pastor_district | bigint(20) unsigned | YES | UNI |

### `roles`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | YES | MUL |
| name | varchar(255) | NO |  |
| guard_name | varchar(255) | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |

### `role_has_permissions`

| Column | Type | Null | Key |
|---|---|---|---|
| permission_id | bigint(20) unsigned | NO | PRI FK→permissions |
| role_id | bigint(20) unsigned | NO | PRI FK→roles |

### `sessions`

| Column | Type | Null | Key |
|---|---|---|---|
| id | varchar(255) | NO | PRI |
| user_id | bigint(20) unsigned | YES | MUL |
| ip_address | varchar(45) | YES |  |
| user_agent | text | YES |  |
| payload | longtext | NO |  |
| last_activity | int(11) | NO | MUL |

### `settings`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| key | varchar(128) | NO |  |
| value | longtext | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `submissions`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| form_id | bigint(20) unsigned | NO | MUL FK→forms |
| form_version_id | bigint(20) unsigned | NO | MUL FK→form_versions |
| period_id | bigint(20) unsigned | NO | MUL FK→periods |
| subject_type | varchar(16) | NO |  |
| district_id | bigint(20) unsigned | YES | MUL FK→districts |
| zone_id | bigint(20) unsigned | YES | MUL FK→zones |
| subject_key | varchar(64) | YES |  |
| status | varchar(16) | NO |  |
| answers | longtext | YES |  |
| answers_version | int(10) unsigned | NO |  |
| is_late | tinyint(1) | NO |  |
| completeness_pct | decimal(5,2) | NO |  |
| reference_no | varchar(64) | YES |  |
| submitted_by | bigint(20) unsigned | YES | MUL FK→users |
| submitted_at | timestamp | YES |  |
| received_at | timestamp | YES |  |
| received_by | bigint(20) unsigned | YES | MUL FK→users |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `submission_revisions`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| submission_id | bigint(20) unsigned | NO | MUL FK→submissions |
| version | int(10) unsigned | NO |  |
| snapshot | longtext | NO |  |
| action | varchar(16) | NO |  |
| actor_id | bigint(20) unsigned | YES | MUL FK→users |
| note | text | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |

### `submission_rows`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| submission_id | bigint(20) unsigned | NO | MUL FK→submissions |
| church_id | bigint(20) unsigned | NO | MUL FK→churches |
| status | varchar(16) | NO |  |
| completeness_pct | decimal(5,2) | NO |  |
| updated_by | bigint(20) unsigned | YES | MUL FK→users |
| row_updated_at | timestamp | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `targets`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| form_id | bigint(20) unsigned | NO | MUL FK→forms |
| field_key | varchar(128) | NO |  |
| scope_type | varchar(16) | NO |  |
| scope_id | bigint(20) unsigned | YES |  |
| year | smallint(5) unsigned | NO |  |
| quarter | tinyint(3) unsigned | YES |  |
| value | decimal(20,4) | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |

### `users`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | YES | MUL FK→conferences |
| name | varchar(255) | NO |  |
| phone | varchar(32) | YES |  |
| email | varchar(255) | NO |  |
| password | varchar(255) | NO |  |
| status | varchar(16) | NO |  |
| language | varchar(8) | NO |  |
| theme | varchar(16) | NO |  |
| lite_look | tinyint(1) | NO |  |
| must_change_password | tinyint(1) | NO |  |
| policy_accepted_at | timestamp | YES |  |
| last_login_at | timestamp | YES |  |
| decided_by | bigint(20) unsigned | YES |  |
| decided_at | timestamp | YES |  |
| decision_note | varchar(500) | YES |  |
| remember_token | varchar(100) | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| conference_key | bigint(20) unsigned | YES | MUL |
| alive_key | tinyint(3) unsigned | YES |  |

### `zones`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| code | varchar(16) | NO |  |
| name | varchar(255) | NO |  |
| type | varchar(16) | NO |  |
| sort | smallint(5) unsigned | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `zone_leaders`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| zone_id | bigint(20) unsigned | NO | MUL FK→zones |
| user_id | bigint(20) unsigned | NO | MUL FK→users |
| starts_on | date | YES |  |
| ends_on | date | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
