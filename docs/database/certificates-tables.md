# Database: certificates tables

The tables behind [Certificates](../modules/certificates.md), created by
`2026_12_07_000000_create_certificate_designs`
([ADR 0111](../decisions/0111-companies-design-their-own-certificates.md)). Both are
tenant-scoped (`organization_id`, cascade on delete).

## `certificate_templates`

A company's design for one kind of certificate. Managed at `/setup/certificates`.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | Addressed by hashid in URLs. |
| `organization_id` | FK → organizations | Tenant. |
| `kind` | string(20) | `training`, `award` or `employment`. |
| `name` | string(120) | e.g. "Safety programs". |
| `design` | json | How it looks: `layout`, `orientation`, `paper`, `colors` {primary, accent, paper, ink}, `fonts` {heading, name, body}, `sizes` {title, name, body}, `border`, `background` {image, opacity}, `logo` {show, size}, `seal` {show, text}, `show` {qr, number, dates}, `artwork` {image, elements} — for the *Your own artwork* layout (ADR 0112): the page picture, and for each of `logo`, `title`, `subtitle`, `name`, `body`, `signatures`, `details`, `qr`, `footer` a box {show, x, y, w, h — percent of the page} and how it is set {font, size (pt, a maximum), color, align, valign, bold}. |
| `content` | json | What it says: `title`, `subtitle`, `body`, `footer` (with `{{field}}` merge fields) and `signatories` (up to 3 × {name, title, signature}). |
| `is_default` | boolean, default false | The company's default for the kind. `CertificateTemplateWorkflow` keeps it to one per kind among live rows; archiving the default unsets it. |
| `created_by` | FK → users, nullable | `nullOnDelete`. |
| timestamps + soft deletes | | Archived designs are passed over when a program or award type still points at one. |

**Indexes:** (`organization_id`, `kind`, `deleted_at`).

Both JSON columns are read through `CertificateCatalogue::normalize()`. It fills any
key missing from an older row with the kind's standard value, so a design always
arrives complete: a design saved before artwork existed gets every element in its
starting place, and a box is kept on the page and never smaller than 2%. Picture paths
(`background.image`, `artwork.image`, `signatories[].signature`) point to files under
`certificate-designs/{organization}/` on the uploads disk.

## `certificate_verifications`

The code printed on a certificate, and the record it stands for. Written the first
time a record's certificate is printed, and never removed with the record: a code
whose record is gone reads as *Withdrawn* on `/verify`.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | |
| `organization_id` | FK → organizations | Tenant. The public check finds the company through it. |
| `code` | string(16), unique | Ten characters from `23456789ABCDEFGHJKMNPQRSTUVWXYZ`, stored without the dash. |
| `kind` | string(20) | `training` (→ `employee_certifications`), `award` (→ `employee_awards`) or `employment` (→ `offboarding_cases`). |
| `subject_id` | unsigned bigint | The record's id. There is no foreign key, by design. |
| `created_at` | timestamp, nullable | |

**Indexes:** unique `code`; unique (`kind`, `subject_id`).

## Columns added elsewhere

| Table | Column | Type | Notes |
| --- | --- | --- | --- |
| `training_programs` | `certificate_template_id` | FK → certificate_templates, nullable | The design the program's certificates print with; null = the company default. `nullOnDelete`. |
| `award_types` | `issues_certificate` | boolean, default true | Whether an award of the type comes with a certificate. |
| `award_types` | `certificate_template_id` | FK → certificate_templates, nullable | As for programs. |
| `employee_awards` | `certificate_no` | string(40), nullable | `AW-<year awarded>-<id>`, given the first time the certificate is issued and kept. |
| `employee_awards` | `certificate_issued_at` | timestamp, nullable | When it was first issued. |

The migration also grants `setup.certificates.view` and `setup.certificates.manage` to
every company's HR Manager role.
