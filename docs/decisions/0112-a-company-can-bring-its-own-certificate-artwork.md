# 0112 — A company can bring its own certificate artwork

- **Status:** Accepted
- **Date:** 2026-12-07
- **Amends:** [0111 — Companies design their own certificates](./0111-companies-design-their-own-certificates.md)
  (its "six layouts, not free placement")
- **Related:** module doc: [Certificates](../modules/certificates.md#your-own-artwork);
  tables: [certificates tables](../database/certificates-tables.md).

## Context

ADR 0111 gave companies six layouts to finish with colours, faces and words, and
turned down free placement: it would trade the promise that every certificate prints
cleanly for freedom few HR teams need.

Many companies, though, already have a certificate. A printer or a designer made it,
or someone in the team made it in Canva. It has the company's own frame, seal,
illustration and fixed wording, and no layout of ours can reproduce it. For these
companies, the question isn't "which layout?". It's "where on our certificate does
the name go?".

## Decision

**A seventh layout, *Your own artwork*: the whole page is one picture the company
uploads, and the parts that change are set in boxes the company places on it.**

- **The artwork is a raster picture** (PNG, JPEG or WebP, up to 20 MB). Dompdf cannot
  draw another PDF's pages, and a picture is what every design tool exports. On upload
  it is flattened onto white, scaled to at most 3,508 pixels (A4 at 300 dpi), and kept
  as a JPEG, which Dompdf embeds without decoding. So a print-quality page costs
  about 0.2 s and 0.3–0.5 MB of PDF. The editor tells the company how sharply it
  will print, and turns the page to the artwork's shape.
- **The elements are placed, not drawn.** There are nine: logo, title, line before
  the name, name, body, signatures, number and dates, QR code and small print. Each
  has a box in percent of the page (so a box stays put when the paper changes) and is
  set in a bundled face, at a size, colour and alignment. The words, the merge fields,
  the signatories, the verification code and the choice by program or award type are
  unchanged: artwork is a layout, not a separate kind of design.
- **The "always prints cleanly" promise is kept by fitting, not by fixing the
  layout.** A box's size is the largest a text is set at. `CertificateArtwork` sets
  each text at the largest size, at or under that, at which its estimated lines fit
  the box. A name keeps to one line. Each box also clips what it holds. So a long name
  or citation is set smaller and never runs over the artwork, whatever is typed.
- **Placing is direct manipulation on the real page.** The boxes are drawn over the
  live preview, which is still the server's drawing. A box is dragged and sized at
  once, snaps to the page's middle and to other boxes, and can be nudged from the
  keyboard. The page is redrawn when the box is let go, since the server is what fits
  the words. Exact numbers are in the *Elements* tab for those who prefer them.
- **Free placement stays limited to artwork.** The six built-in layouts keep placing
  their elements themselves: they are the choice for a company without artwork, and
  they need no placing.

## Consequences

- A company with an existing certificate can use it as it is in a few minutes, and
  every certificate it gives is still a real PDF with a verification code.
- A poorly placed box is the company's to fix, but it can't spill: at worst a text is
  set small. The preview shows exactly what prints.
- The fit uses an estimate (each kind of face's average letter width). It errs on the
  side of smaller, and the clip covers any shortfall. A face whose letters run much
  wider than the estimate could be clipped at the edge of a very tight box.
- Artwork is cropped from the centre when the paper's shape differs from the
  picture's, and the editor says so. Crops are cached for a week, so the live preview
  stays quick.
- Vector or PDF artwork, and artwork that changes between certificates, are out of
  scope.
