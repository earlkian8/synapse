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
  page, drawn by the server, with *Open as PDF*. On wide screens the page stays in
  view while the controls scroll. A sticky bar saves. The tabs are:
  - **Layout**: six layouts, each drawn as a small glyph, and **Your own artwork**
    (see [below](#your-own-artwork)). Choosing a layout also applies its own
    orientation and frame, which can then be changed: orientation, paper (A4, US
    Letter) and frame (none, single, double, ornate; not on artwork, which brings its
    own).
  - **Look**: seven colour schemes, then each of the four colours on its own; a face
    and a size for the title, the name and the text; a background picture with its
    strength; the logo and its size; a seal with its letters. On artwork this tab is
    **Elements** instead.
  - **Words**: title, subtitle, wording and footer. The kind's merge fields are chips
    that insert `{{field}}` at the cursor, and an unknown field is flagged. Also here:
    whether to show the QR code, the number and the dates.
  - **Signatures**: up to three signatories, each with a name, a title and an
    optional signature picture. They can be reordered.
- **Leaving with unsaved changes** (ADR 0113): following a link to another page opens
  the app's own *Leave without saving?* dialog (*Keep editing* / *Leave without
  saving*). Saving, hover prefetches and background reloads are not held. Closing or
  reloading the tab doesn't ask, since a browser only allows its own dialog for
  that. Instead, unsaved changes are kept on the device (`localStorage`, for 14
  days), and the next time the design is opened a note offers *Bring them back* or
  *Discard them*. Changing the design without choosing replaces the kept draft. A
  draft of an older save of the design is not offered.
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
- **Pictures:** signatures, backgrounds and artwork are uploaded as soon as they are
  chosen (`POST /setup/certificates/assets` with a `purpose`; PNG, JPEG or WebP) to
  `certificate-designs/{organization}/`. Signatures and backgrounds are up to 4 MB.
  Artwork is up to 20 MB and 400–9,000 pixels a side; it is flattened onto white,
  scaled to at most 3,508 pixels (A4 at 300 dpi) and kept as a JPEG. A background or
  artwork is cropped from the centre to the page's shape when drawn: at 1,800 pixels
  for the screen, and at full size for the PDF. A JPEG already that shape goes in
  untouched. Crops are cached for 7 days, so the live preview doesn't crop on every
  change. When a design is saved or deleted, pictures no design uses any more are
  removed.
- **Numbers:** training certificates keep `TC-<year>-<id>`. An award's certificate is
  numbered `AW-<year awarded>-<id>` the first time it is issued, and the first issue
  is logged. The Certificate of Employment keeps `COE-<year>-<id>`.
- **Verification codes:** ten characters from an alphabet with no look-alikes (no
  0/O, 1/I/L), printed `XXXXX-XXXXX`. A record gets its code the first time it is
  printed and keeps it. The code outlives the record, so a deleted certificate reads
  as *Withdrawn* rather than unknown. A design's preview shows `XXXXX-XXXXX`, which no
  certificate has.

## Your own artwork

For a company whose certificate is already designed (in Canva, Illustrator or by a
printer), ADR 0112.

- **The artwork** is the whole page as one picture, with blank space for what
  changes. It is dropped or chosen under *Layout → Your own artwork*, or onto the page
  itself, which offers *Choose artwork* while there is none. On upload, the page takes
  the artwork's orientation and the paper closest to its shape, and a note says so.
  Then the editor reports how sharply it prints: *Prints sharp* (250 dpi or more),
  *Fine on screen, a little soft in print* (150 or more), or *Will print blurry*. It
  also says when the paper trims the artwork's edges.
- **The elements** are placed on it: logo, title, line before the name, recipient's
  name, body, signatures, number and dates, QR code and small print. Each has a box
  kept in percent of the page, so the box stays put when the paper changes. Each can
  be shown or hidden. Each starts in the place for the page's shape
  (`CertificateCatalogue::artworkPlaces()`), and a box that hasn't been moved follows
  the page when it turns.
- **On the page**, each shown element is a box drawn over the preview:
  - drag the box to move it, and its eight handles to size it;
  - edges and centres snap to the middle of the page and to the other boxes, with a
    guide; hold Alt to place freely;
  - a label shows the size in millimetres while dragging;
  - the arrow keys nudge the picked box (Shift for 2%, Alt to resize);
  - a box with nothing to print says so.
  
  *Hide boxes* shows the page alone. Picking a box opens it in the **Elements** tab.
- **The Elements tab** lists every element with a switch. The QR code's switch is
  also the one under *Layout*. The open element sets:
  - face, size (a maximum, 5–120 pt) and bold, for text;
  - colour (*Ink* for the QR code and its caption);
  - alignment across and down;
  - its exact place, in percent.
  
  *Put every box back where it started* asks first.
- **Fitting:** `CertificateArtwork` turns each box into millimetres and sets each text
  at its size, or the largest smaller size at which it fits. It estimates line wraps
  from each kind of face's average letter width. A name keeps to one line. The
  signatures share the box, up to 70 mm each, and leave room above the line for a
  signature. The QR code is as large as the box allows, with its code and address
  underneath where there's room. Each box clips what it holds, so nothing runs over
  the artwork. In the PDF, a text box is a one-cell table, which is how Dompdf aligns
  to the top, middle or foot.
- **Saving** needs the artwork (*Upload your artwork, or choose another layout*). The
  preview doesn't need it.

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
- `CertificateArtwork` — places and fits the elements on a company's own artwork.
- `CertificateAssets` — picture upload (artwork prepared for print by
  `storeArtwork()`), ownership checks, cropping, embedding and pruning.
- `CertificateVerifications` — codes and the public check.
- `App\Support\Awards\AwardCertificates` — whether an award has a certificate, who
  may see it, and numbering it.
- Controllers: `Setup\CertificateTemplateController`,
  `Training\TrainingCertificateController` (`show`, `pdf`),
  `Awards\AwardCertificateController`, `Public\CertificateVerificationController`,
  `Public\SignedCertificateController` (the signed mobile links), plus
  `certificateLink` on `Api\TrainingController` and `Api\AwardController`.
- Frontend: `resources/js/features/certificate-designs/` (library, editor and panels,
  `ArtworkCanvas`, `ElementsPanel`, `ArtworkPicker`, `CertificateFrame`,
  `CertificateViewer`, `CertificateDesignSelect`, `useCertificatePreview`); the shared
  `hooks/use-leave-guard.ts` and `hooks/use-draft-recovery.ts`; `pages/setup/certificates.tsx`,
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
| POST | `/setup/certificates/assets` | `.assets` (`purpose`: signature, background or artwork; throttle 30/min) · manage |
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

- Free placement on the built-in layouts. They stay fixed, so each one places its
  elements well on both paper sizes and orientations. Placing elements freely is
  for a company's own artwork.
- PDF or vector artwork. Artwork is a raster picture (PNG, JPEG or WebP), because
  Dompdf cannot draw another PDF's pages.
- Uploading custom fonts.
- More than one Certificate of Employment design in use at a time. That kind always
  prints with the default.
