# Certificates

Each company designs the certificates the system prints: the look (layout, colours,
type, frame, background, logo, seal) and the words (title, wording with merge fields,
footer, signatories). There are three kinds:

- **Training certificates**, earned by completing a program that issues them
  ([Training](./training.md#certificates-adr-0075)).
- **Award certificates**, one for each award whose type comes with one
  ([Awards & Recognition](./awards.md)).
- **The Certificate of Employment**, issued at exit ([Offboarding](./offboarding.md)).

Every printed certificate carries a **verification code**, in words and as a QR code.
Anyone can check it at `/verify`. See
[ADR 0111](../decisions/0111-companies-design-their-own-certificates.md).

> Status: **Active** · Route prefix: `/setup/certificates` · Public check: `/verify`
> Sidebar: Company Setup → Certificates (`setup.certificates.view`)

## Surfaces

- **`/setup/certificates`** — the **design library**, one shelf for each kind. Each
  design is a live thumbnail (the design drawn for a sample person) with its name, a
  *Default* mark, and where it is used (programs or award types). Its menu has *Edit*,
  *Make default*, *Duplicate* and *Archive*. Each shelf ends with the kind's
  **standard design**, the one used until the company saves its own; *Make it yours*
  opens a copy of it in the editor. Archived designs are listed below with *Restore*
  and *Delete permanently*.
- **`/setup/certificates/create?kind=…[&from=…]`** and
  **`/setup/certificates/{design}`** — the **editor**. On the left: the name, the
  *default for the kind* switch, and four tabs. On the right: a live preview of the
  page, drawn by the server, with *Open as PDF*. A sticky bar saves. Leaving with
  unsaved changes asks first. The tabs are:
  - **Layout**: six layouts, each drawn as a small glyph. Choosing a layout also
    applies its own orientation and frame, which can then be changed: orientation,
    paper (A4, US Letter) and frame (none, single, double, ornate).
  - **Look**: seven colour schemes, then each of the four colours on its own; a face
    and a size for the title, the name and the text; a background picture with its
    strength; the logo and its size; a seal with its letters.
  - **Words**: title, subtitle, wording and footer. The kind's merge fields are chips
    that insert `{{field}}` at the cursor, and an unknown field is flagged. Also here:
    whether to show the QR code, the number and the dates.
  - **Signatures**: up to three signatories, each with a name, a title and an
    optional signature picture. They can be reordered.
- **Choosing a design**: a training program (under *Certificate*, while it issues
  them) and an award type (*Comes with a certificate*, then the design) each pick a
  design or *Company default*.
- **Viewing a certificate**: `/training/certificates/{id}` and
  `/awards/{award}/certificate` show the page with *Open to print* (the sheet in a new
  tab) and *Download PDF*. The awards register's row menu and the recognition wall
  (*Your certificate*, for the recipient) link to an award's certificate.
- **`/verify`, `/verify/{code}`** — the public **certificate check**, with no sign-in.
  It shows the issuing company, a status (*Genuine*, *Genuine, but expired*,
  *Withdrawn*), the holder, what the certificate is for, and its facts. A withdrawn
  certificate shows only that it was withdrawn and by which company. The QR code
  opens this page with its own code.
- **Mobile app**: the training certificate screen has *Open the PDF*, and each award
  has *Open the certificate*. Both ask the API for a 10-minute signed link and open
  it in the browser.

## How a certificate is drawn

- **Which design:** the one the program or award type chose. Otherwise the company's
  default for the kind. Otherwise the kind's **standard design**, which every company
  has without saving anything. A chosen design that has been archived is passed over
  (`CertificateTemplates`).
- **What it says:** merge fields are filled from the record as it stands. A training
  certificate keeps its own frozen name. The design in use today decides the look, so
  editing a design changes how every certificate made with it prints, never what it
  says.
- **One sheet, two outputs:** `resources/views/documents/certificates/sheet.blade.php`
  draws both the PDF (Dompdf) and the on-screen page. On screen it is a sandboxed
  `<iframe>` (`allow-same-origin`), scaled to fit. Its route sends a strict
  CSP (`default-src 'none'`, images from `data:` and self, fonts from self, inline
  styles only, `frame-ancestors 'self'`). `SecurityHeaders` keeps a response's own
  CSP, and allows framing by the same origin when the response sets one.
- **Fonts:** seven open-licence faces ship in `public/fonts/certificates/` (OFL files
  alongside): Cormorant Garamond, Libre Baskerville, Cinzel, Pinyon Script, Great
  Vibes, Jost and Manrope. DejaVu Serif and DejaVu Sans are also offered. Script and
  capital faces can set the title and the name, but not the text. Dompdf caches the
  font metrics in `storage/fonts/` (git-ignored).
- **Pictures:** signatures and backgrounds are uploaded as soon as they are chosen
  (`POST /setup/certificates/assets`; PNG, JPEG or WebP) to
  `certificate-designs/{organization}/`. They are re-encoded on upload, and a
  background is cropped to the page's shape when drawn. When a design is saved or
  deleted, pictures no design uses any more are removed.
- **Numbers:** training certificates keep `TC-<year>-<id>`. An award's certificate is
  numbered `AW-<year awarded>-<id>` the first time it is issued, and the first issue
  is logged. The Certificate of Employment keeps `COE-<year>-<id>`.
- **Verification codes:** ten characters from an alphabet with no look-alikes (no
  0/O, 1/I/L), printed `XXXXX-XXXXX`. A record gets its code the first time it is
  printed and keeps it. The code outlives the record, so a deleted certificate reads
  as *Withdrawn* rather than unknown. A design's preview shows `XXXXX-XXXXX`, which no
  certificate has.

## Permissions

- `setup.certificates.view` — the library and the editor, read-only.
- `setup.certificates.manage` — create, edit, duplicate, make default, archive,
  restore, delete permanently, upload pictures.
- Built-in **HR Manager** gets both (granted by the migration for existing companies).
- Viewing a certificate keeps each module's own rules. A training certificate is
  visible to whoever may see the register and to its holder. An award certificate is
  visible to whoever has `awards.view` and to its recipient. The Certificate of
  Employment follows offboarding. Anyone else gets a 404.

## Where the rules live

- `App\Support\Certificates\CertificateCatalogue` — kinds, layouts, fonts, palettes,
  papers, frames, sizes, limits, merge fields, each kind's standard design, and
  `normalize()`, which fills any gap in a stored design so a design always arrives
  complete.
- `CertificateTemplates` — which design a record uses; the options for a program or
  award type.
- `CertificateTemplateWorkflow` — create (the first design of a kind becomes its
  default), update, duplicate (`… (copy)`, never the default), make default, archive
  (gives up the default), restore, delete permanently. Each is logged under
  *company-setup*.
- `CertificateDocuments` — the record → a `PrintableCertificate` (design + values +
  code), including the sample person for previews.
- `CertificateRenderer` / `CertificateSheet` / `CertificateText` /
  `CertificateOrnaments` / `CertificateColors` / `CertificateFonts` — drawing the
  page: as a PDF, or as HTML for the screen.
- `CertificateAssets` — picture upload, ownership checks, embedding and pruning.
- `CertificateVerifications` — codes and the public check.
- `App\Support\Awards\AwardCertificates` — whether an award has a certificate, who
  may see it, and numbering it.
- Controllers: `Setup\CertificateTemplateController`,
  `Training\TrainingCertificateController` (`show`, `pdf`),
  `Awards\AwardCertificateController`, `Public\CertificateVerificationController`,
  `Public\SignedCertificateController` (the signed mobile links), plus
  `certificateLink` on `Api\TrainingController` and `Api\AwardController`.
- Frontend: `resources/js/features/certificate-designs/` (library, editor and panels,
  `CertificateFrame`, `CertificateViewer`, `CertificateDesignSelect`,
  `useCertificatePreview`), `pages/setup/certificates.tsx`,
  `pages/setup/certificate-design.tsx`, `pages/awards/certificate.tsx`,
  `pages/training/certificate.tsx` and `pages/verify-certificate.tsx`.

## Routes

| Method | Path | Name / gate |
| --- | --- | --- |
| GET | `/setup/certificates` | `setup.certificates.index` · view |
| GET | `/setup/certificates/create` | `.create` · manage |
| GET | `/setup/certificates/standard/{kind}` | `.standard` (the standard design as a page) · view |
| POST | `/setup/certificates/preview` | `.preview` (JSON sheet; throttle 120/min) · view |
| POST | `/setup/certificates/preview/pdf` | `.preview-pdf` (throttle 20/min) · view |
| POST | `/setup/certificates/assets` | `.assets` (throttle 30/min) · manage |
| POST | `/setup/certificates` | `.store` · manage |
| GET | `/setup/certificates/{design}` | `.edit` · view |
| GET | `/setup/certificates/{design}/sheet` | `.sheet` · view |
| POST | `/setup/certificates/{design}` | `.update` · manage |
| POST | `/setup/certificates/{design}/duplicate` | `.duplicate` · manage |
| PATCH | `/setup/certificates/{design}/default` | `.default` · manage |
| DELETE | `/setup/certificates/{design}` | `.destroy` (archive) · manage |
| PATCH | `/setup/certificates/{design}/restore` | `.restore` · manage |
| DELETE | `/setup/certificates/{design}/force` | `.force-delete` · manage |
| GET | `/training/certificates/{id}/pdf` | `training.certificates.pdf` (throttle 30/min) |
| GET | `/awards/{award}/certificate`, `/certificate/pdf` | `awards.certificate`, `awards.certificate.pdf` |
| GET, POST | `/verify`, GET `/verify/{code}` | `certificates.verify.index`, `.lookup`, `certificates.verify` · public, throttle 30/min |
| POST | `/api/training/certificates/{id}/link`, `/api/awards/{award}/certificate-link` | a 10-minute signed link |
| GET | `/api/documents/certificates/{kind}/{subject}/{user}` | `api.documents.certificate-pdf` (signed) |

## Data

`certificate_templates`, `certificate_verifications`, and new columns on
`training_programs`, `award_types` and `employee_awards`. See
[certificates tables](../database/certificates-tables.md). Data export: the
*Certificates* dataset (Company Setup, `setup.certificates.view`).

## Help

*Company Setup → Certificates* (`resources/help/company-setup/certificates.md`), linked
from *Training certificates* and *Award types*.

## Out of scope (this cut)

- Free-form placement (drag-and-drop) of elements. Layouts are fixed, and each one
  places its elements well on both paper sizes and orientations.
- Uploading custom fonts.
- More than one Certificate of Employment design in use at a time. That kind always
  prints with the default.
