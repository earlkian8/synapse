# A company can bring its own certificate artwork, and every confirmation is the app's own

A company with a certificate already designed elsewhere can now use it as it is. It
uploads the finished page as one picture and places the name, words, signatures,
details and QR code on it by dragging boxes over the live page. Text is fitted to its
box, so nothing runs over the artwork (ADR 0112). Separately, neither app uses the
browser's or the phone's own dialogs any more. Leaving the certificate editor asks in
the app's own dialog, and unsaved changes survive closing the tab. The mobile app's
eight confirmations are now its own bottom sheet (ADR 0113).

## Highlights

- **Your own artwork** (Company Setup → Certificates → a design → *Layout*):
  - **Upload:** drop the picture onto the panel or onto the page (PNG, JPG or WebP,
    up to 20 MB). The page turns to the artwork's orientation and the nearest paper.
    The editor says how sharply it prints (*Prints sharp*, *Fine on screen, a little
    soft in print*, *Will print blurry*) and whether the edges are trimmed.
  - **Nine elements**, each a box on the page: logo, title, line before the name,
    name, body, signatures, number and dates, QR code, small print. Drag a box to move
    it and its handles to size it. Edges snap to the page's middle and to other boxes,
    with guides (Alt to place freely), and a live size in millimetres shows while
    dragging. Arrow keys nudge the box (Shift for more, Alt to resize). *Hide boxes*
    shows the clean page.
  - **The Elements tab** (in place of *Look*): show or hide each element; set its face,
    size, bold, colour, alignment across and down, and its exact place in percent.
    *Put every box back where it started* asks first.
  - **Fitting:** each text is set at its size or smaller until it fits its box. A name
    keeps to one line, signatures share their box (up to 70 mm each), and each box
    clips what it holds.
- **Leaving the certificate editor** with unsaved changes opens *Leave without
  saving?* with *Keep editing*, in the app's own dialog. Hovering a link or a
  background reload no longer trips it. Closing or reloading the tab doesn't ask:
  the changes are kept on the device, and the next visit offers *Bring them back*.
- **Mobile:** these eight questions are now the app's own confirmation sheet:
  - signing out;
  - emailing a password reset link;
  - cancelling a leave request;
  - discarding a problem report;
  - withdrawing a nomination;
  - withdrawing a resignation;
  - redeeming a reward;
  - leaving or withdrawing from a training program.

  The sheet stays up with its button busy while the action runs.
- **The editor's page stays in view** below the header while the controls scroll, and
  is sized so a portrait page fits the screen.

## Fixes

- The certificate library and editor failed (500) for any design saved through the
  editor. The design's creator was loaded by a `users.name` column that no longer
  exists. The creator is now loaded by name parts and shown by `full_name`. A test
  covers it.

## Backend

- `CertificateCatalogue`:
  - layout `artwork`;
  - `ARTWORK_ELEMENTS`, `ALIGNS`, `VALIGNS`, `ARTWORK_SIZE` and `ARTWORK_MIN_BOX`;
  - each shape's starting places (`artworkPlaces()`);
  - `design.artwork` normalised (boxes kept on the page, faces by role) and sent to
    the editor.
- `CertificateArtwork` (new): places and fits each element in millimetres.
- `CertificateSheet` uses it for the artwork layout. The artwork is drawn at full
  strength, at 1,800 px on screen and up to 3,508 px in the PDF.
- `CertificateAssets`:
  - `storeArtwork()` prepares artwork for print;
  - `dimensions()` reads a picture's size;
  - `embed()` takes a pixel size and caches crops for 7 days;
  - a JPEG already the page's shape is embedded untouched;
  - artwork counts as a picture in use when pruning.
- `layouts/artwork.blade.php`: clipped boxes, one-cell tables for vertical alignment,
  absolutely placed QR code and logo.
- `CertificateAssetRequest`: a `purpose`; artwork up to 20 MB and 400–9,000 px a side.
- `CertificateTemplateRequest`: rules for `design.artwork`, with the artwork required
  on save when it is the layout.
- The editor is sent `artworkSize`.

## Frontend

- `features/certificate-designs`:
  - `ArtworkCanvas` (boxes, handles, snapping, keyboard);
  - `ElementsPanel`;
  - `ArtworkPicker`;
  - the artwork tile and glyph;
  - `pageFor`, `printQuality`, `elementsFor` and `artworkGaps`;
  - `uploadAsset(file, purpose)`.
- `hooks/use-leave-guard.ts` and `hooks/use-draft-recovery.ts` (shared).
- `ConfirmDialog` takes `cancelLabel`.
- Mobile: `components/ui/confirm.tsx` (`ConfirmProvider`, `useConfirm`), provided in
  `app/_layout.tsx`.

## Notes

- Tests: `tests/Feature/Setup/CertificateArtworkTest.php` (6), plus a creator test in
  `CertificateDesignsTest`.
- Help: *Company Setup → Certificates* gained *Using your own artwork* and a line on
  unsaved changes.
- The mobile changes were checked with TypeScript's parser only: `mobile/` has no
  `node_modules`, so it wasn't type-checked or linted here.
