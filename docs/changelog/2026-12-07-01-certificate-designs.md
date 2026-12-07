# Companies design their own certificates, and anyone can check one

Every company's certificates used to look the same, with fixed words. Now each
company designs its own training certificates, award certificates and Certificate of
Employment. It picks one of six layouts and finishes it with its colours, type, frame,
background, logo, seal, wording and signatures, with a live preview. It sets a
default for each kind, and a training program or award type can choose its own design.
Every printed certificate is a real PDF with a code and a QR code that anyone can
check at `/verify`. Awards now come with certificates (ADR 0111).

## Highlights

- **Company Setup → Certificates:** a design library with one shelf per kind and a
  live thumbnail for each design. It has *Make default*, *Duplicate*, *Archive* /
  *Restore* / *Delete permanently*, and *Make it yours* on each kind's standard
  design.
- **The editor:** four tabs (Layout, Look, Words, Signatures) beside a live preview of
  the page, drawn by the server exactly as it prints, with *Open as PDF*.
  - Six layouts: Heritage, Gala, Modern, Geometric, Minimal and Letter.
  - Seven colour schemes, and each colour on its own.
  - Nine faces, each with a size.
  - A frame, and a background picture with its strength.
  - The logo, a seal, and switches for the QR code, number and dates.
  - Words with merge fields inserted at the cursor, and up to three signatories with
    signature pictures.
- **Choose per program or award type:** *Design* on a training program, and *Comes
  with a certificate* plus *Design* on an award type.
- **Real PDFs:** *Download PDF* and *Open to print* on the training and award
  certificate pages. The mobile app opens the PDF through a short-lived signed link.
- **Award certificates:** from the awards register's row menu, and *Your certificate*
  on the recipient's own award on the wall. Each is numbered `AW-<year>-<id>` the
  first time it is issued.
- **Anyone can check a certificate:** `/verify` needs no sign-in. It shows the
  company, *Genuine* / *Genuine, but expired* / *Withdrawn*, the holder, and what the
  paper says. A withdrawn certificate shows nothing about its holder.
- **Works before a company designs anything:** each kind has a standard design,
  modelled on what was printed before and now with a verification code.

## Backend

- Migration `2026_12_07_000000_create_certificate_designs`:
  - new tables `certificate_templates` and `certificate_verifications`;
  - `certificate_template_id` on `training_programs` and `award_types`;
  - `award_types.issues_certificate`;
  - `employee_awards.certificate_no` / `certificate_issued_at`;
  - `setup.certificates.view` / `.manage` granted to HR Manager.
- `App\Support\Certificates\`:
  - `CertificateCatalogue`: layouts, fonts, palettes, fields, standards and
    `normalize()`.
  - `CertificateTemplates`: which design a record uses.
  - `CertificateTemplateWorkflow`: logged under *company-setup*.
  - `CertificateDocuments`, `CertificateRenderer`, `CertificateSheet`,
    `CertificateText`, `CertificateOrnaments`, `CertificateColors` and
    `CertificateFonts`: drawing the page.
  - `CertificateAssets`: pictures.
  - `CertificateVerifications`: codes and the public check.
  - `PrintableCertificate`.
- `App\Support\Awards\AwardCertificates`.
- One Blade sheet (`documents/certificates/sheet.blade.php`) for the PDF and the
  screen. `DocumentRenderer::pdf()` takes any paper size and uses the bundled fonts
  (`public/fonts/certificates/`, OFL), with font metrics cached in `storage/fonts/`.
- Controllers:
  - `Setup\CertificateTemplateController`: library, editor, CRUD, preview, preview
    PDF, picture upload, and the sheet and standard pages.
  - `Awards\AwardCertificateController`.
  - `Public\CertificateVerificationController`.
  - `Public\SignedCertificateController`.
  - `TrainingCertificateController::pdf`.
  - `certificateLink` on the training and awards API controllers.
- The Certificate of Employment is drawn through the same renderer, with the
  company's default employment design. `certificate-of-employment.blade.php` was
  removed.
- `SecurityHeaders` keeps a response's own CSP. The sheet routes set a strict one and
  can be framed by the same origin.
- Uploads: a `certificate-designs` folder, readable with `setup.certificates.view` in
  its own workspace.
- Data export: a *Certificates* dataset. The system guide and help centre: a
  *Certificates* article.
- Dockerfile: creates `storage/fonts`.

## Frontend

- `features/certificate-designs/`:
  - the library;
  - the editor, with its layout, look, words and signatures panels and shared
    controls;
  - `CertificateFrame`: the sheet in a scaled, sandboxed iframe;
  - `CertificateViewer`, `CertificateDesignSelect` and `useCertificatePreview`.
- Pages: `setup/certificates`, `setup/certificate-design`, `awards/certificate` and
  `verify-certificate` (public, no layout). `training/certificate` was rebuilt on the
  shared viewer.
- The training program form, the award type form, the awards register's row menu, the
  recognition wall's feed card, and a *Certificates* item in the navigation.
- Mobile: *Open the PDF* on a training certificate, and *Open the certificate* on
  each award.

## Notes

- Tests: `tests/Feature/Setup/CertificateDesignsTest.php` (12) and
  `tests/Feature/Certificates/CertificatesTest.php` (7). The page smoke test also
  covers the library and the editor.
- The mobile changes were not type-checked here: `mobile/` has no `node_modules`.
