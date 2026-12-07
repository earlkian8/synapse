# 0113 — Confirmations are the app's own, never the browser's or the phone's

- **Status:** Accepted
- **Date:** 2026-12-07
- **Related:** [0111 — Companies design their own certificates](./0111-companies-design-their-own-certificates.md)
  (the certificate editor, where the web app last used a browser dialog);
  module doc: [Certificates](../modules/certificates.md#surfaces).

## Context

Almost every confirmation in the web app was already its own dialog
(`components/confirm-dialog.tsx`). Two places were not:

- The certificate editor asked "Leave without saving this design?" with
  `window.confirm()`, and warned on closing the tab with `beforeunload`. Both open the
  browser's own dialog: unstyled, its wording partly the browser's, and on some
  browsers headed with the site's address. Its `before` guard also caught hover
  prefetches and background reloads, which are not leaving.
- The mobile app asked eight questions with `Alert.alert()`: signing out, emailing a
  reset link, cancelling a leave request, discarding a problem report, withdrawing a
  nomination, withdrawing a resignation, redeeming a reward, and leaving a training
  program. That is the system alert, which looks like neither the app nor its other
  sheets.

A system dialog breaks the product's voice at the moment a person is deciding
something, and it cannot say *Keep editing* instead of *Cancel*.

## Decision

**Every confirmation is the app's own. On the web, it is `ConfirmDialog`. On mobile,
it is a confirmation sheet, `useConfirm()`. Neither app calls `window.confirm`,
`window.alert`, `window.prompt`, `beforeunload` or `Alert.alert`.**

- **Leaving a form on the web:** `useLeaveGuard(dirty)` holds an Inertia visit to
  another page and opens a `ConfirmDialog`; *Leave* then makes the held visit as it
  was asked for. It holds only a GET to another path that is neither a prefetch nor an
  async reload, so saving, prefetching on hover and partial reloads go through.
  `ConfirmDialog` gained `cancelLabel` so that staying can be called what it is.
- **Closing the tab is not asked about**, because a browser allows only its own dialog
  there. Unsaved changes are kept on the device instead. `useDraftRecovery` writes the
  form to `localStorage` shortly after each change. It offers the draft back the next
  time the form opens (*Bring them back* / *Discard them*), forgets it on save, and
  drops it if the record was saved again since. Nothing is lost, and nothing is asked.
- **On mobile**, `ConfirmProvider` sits at the root and `useConfirm()` returns a
  promise. It shows the app's bottom sheet with the question, a primary or
  destructive action and a plain way back. Given `onConfirm`, the sheet stays up with
  its button busy while the work runs, so the person sees it happen.

## Consequences

- Confirmations look and read like the rest of each app, with words fitted to the
  moment (*Keep editing*, *Keep request*, *Not now*).
- Closing a tab with unsaved changes no longer warns. The changes are on the device
  and are offered back. A person on someone else's computer can discard them.
- A new form that needs a leave guard uses the two hooks; a new mobile question uses
  `useConfirm()`. Reviews should treat a native dialog as a bug.
