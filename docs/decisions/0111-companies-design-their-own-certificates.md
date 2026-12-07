# 0111 — Companies design their own certificates, and anyone can check one

- **Status:** Accepted; amended by [0112 — A company can bring its own artwork](./0112-a-company-can-bring-its-own-certificate-artwork.md)
- **Date:** 2026-12-07
- **Related:** [0014 — Awards and recognition](./0014-awards-and-recognition.md);
  [0075 — Training certificates with expiry](./0075-training-certificates-with-expiry-and-budgets-with-costs.md);
  [0077 — An exit's papers are generated as PDFs](./0077-an-exits-papers-are-generated-as-pdfs.md);
  module doc: [Certificates](../modules/certificates.md); tables:
  [certificates tables](../database/certificates-tables.md).

## Context

The system printed two certificates, each with a fixed design. A training certificate
was a page laid out in React and printed by the browser. The Certificate of Employment
was a Blade view sent through Dompdf. Awards had no certificate. Every company's
certificates looked the same: the company could not change the wording, the signatory,
the colours or the paper. Nothing on a certificate let a reader tell a genuine one
from a doctored one.

Companies differ widely. A bank wants a restrained letter on its letterhead, a
logistics firm wants a framed safety certificate, and a sales team wants a gala award.
The feature has to suit any company without becoming a page-layout tool that HR staff
must learn to use.

## Decision

**A design is a layout chosen from a set, finished with controls, in two parts:
`design` (how it looks) and `content` (what it says).**

- **Six layouts, not free placement.** Heritage, Gala, Modern, Geometric, Minimal and
  Letter each place every element themselves, for both paper sizes and both
  orientations. The company finishes the layout: colour schemes and each colour,
  three faces with sizes, a frame, a background picture with its strength, the logo,
  a seal, and which extras show (QR code, number, dates). A design cannot overflow or
  overlap, so every certificate prints, whatever was typed.
- **Words are templates with merge fields.** Title, subtitle, wording and footer may
  say `{{field}}`. Each kind has its own fields (training: program, provider, score,
  valid until; award: award, citation, points; employment: dates hired and left,
  tenure, the day issued, and so on), and some are common to all. A design has up to
  three signatories, each with an optional signature picture. Fields are filled from
  the record, and the text is escaped before any of it is drawn. Basic emphasis is
  supported (`**bold**`, `*italic*`).
- **Each kind has a default; a program or award type can choose its own.** The order
  is: the program's or type's choice, then the company's default, then the kind's
  **standard design** (in code, never saved). So nothing changes for a company until
  it saves a design, and an archived choice is passed over rather than breaking.
  The Certificate of Employment always prints with the default.
- **One drawing, two outputs.** A single Blade sheet draws the page for Dompdf
  (the real PDF download) and for the screen (the editor's live preview, the library
  thumbnails and the viewers). The two cannot drift apart. The training certificate's
  React layout and the old Certificate of Employment view are gone. On screen, the
  sheet is a sandboxed same-origin iframe under its own strict CSP, and
  `SecurityHeaders` keeps a response's own CSP. The live preview posts the draft,
  debounced, and the server draws it, so what the editor shows is what prints.
- **Fonts are bundled.** Seven OFL faces are shipped in `public/fonts/certificates/`
  and registered with Dompdf, together with the DejaVu pair. A company cannot upload
  fonts: a font file is a licence and a parsing risk, and the set covers serif,
  capitals, script and sans.
- **Pictures belong to the company's designs.** Signatures and backgrounds are
  uploaded as soon as they are chosen, re-encoded, and stored under
  `certificate-designs/{organization}/`. Only the owning company's paths are
  accepted. They are embedded as data URIs, so the sheet needs no outside requests,
  and pictures no design uses any more are deleted on save and on delete.
- **Every printed certificate can be checked.** A record gets a ten-character code
  the first time it prints, shown as `XXXXX-XXXXX` and as a QR code of
  `/verify/{code}`. That page is public (no sign-in: the reader is an employer or a
  client) and shows what the paper itself says, plus whether it still stands: valid,
  expired, or withdrawn. The code row outlives the record, so a deleted certificate
  reads as *Withdrawn*, and then shows only the company, never the holder.
- **Awards get certificates.** `award_types.issues_certificate` (on by default)
  decides whether an award comes with one. An award's certificate is numbered
  `AW-<year>-<id>` the first time it is issued, and that issue is logged, the way the
  Certificate of Employment already was.
- **Real PDFs everywhere, on mobile through signed links.** The web offers *Download
  PDF* and *Open to print*. The mobile app asks the API for a 10-minute signed URL and
  opens it in the browser, as it already did for the Certificate of Employment.
- **Managed in Company Setup** under `setup.certificates.view` / `.manage` (HR Manager
  by default), through `CertificateTemplateWorkflow`, logged under *company-setup*.
  The first design of a kind becomes its default. Archiving the default gives the
  role back to the standard design.

## Consequences

- Any company can make its certificates its own in a few minutes, without layout
  skills, and the result always prints cleanly on A4 or Letter.
- Editing a design changes how every past certificate made with it prints, but never
  what it says: the facts stay as they were recorded.
- A forged or withdrawn certificate is exposed by its code, and so is one with no code.
  The public check is rate-limited and reveals nothing the paper does not already say.
- Drawing a certificate is server work: Dompdf for each PDF, and a short HTML render
  for each preview. Both are throttled. Fonts are subset into each PDF, and their
  metrics are cached in `storage/fonts/`.
- A layout the company wants that none of the six fits means adding a layout in
  code. A drag-and-drop editor was weighed and declined: it would trade the
  "always prints cleanly" guarantee for freedom few HR teams need.
