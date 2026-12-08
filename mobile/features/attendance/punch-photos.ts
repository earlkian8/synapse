/**
 * The selfie of a punch waiting on the phone (ADR 0116). The camera leaves its
 * photo in the app's cache, which Android empties whenever it runs short of room,
 * and a punch whose photo has gone cannot be uploaded. So a punch that has to wait
 * gets its own copy in the app's documents, and the copy is deleted once the punch
 * is sent, refused or taken off the phone.
 *
 * Every step is allowed to fail (the web build has no such folders): the photo
 * then stays where the camera left it, and the queue copes if it disappears.
 */
import { Directory, File, Paths } from 'expo-file-system';

const FOLDER = 'queued-punch-photos';

function folder(): Directory {
  return new Directory(Paths.document, FOLDER);
}

/** Copy a queued punch's photo somewhere it stays, and say where it went. */
export function keepPhoto(uri: string | null | undefined, punchId: string): string | null {
  if (!uri) {
    return null;
  }

  try {
    const dir = folder();
    dir.create({ intermediates: true, idempotent: true });

    const kept = new File(dir, `${punchId}.jpg`);
    if (kept.exists) {
      kept.delete();
    }

    new File(uri).copySync(kept);

    return kept.uri;
  } catch {
    return uri;
  }
}

/** Whether the photo is still there to upload. When it can't be told, it is assumed to be. */
export function photoExists(uri: string): boolean {
  try {
    return new File(uri).exists;
  } catch {
    return true;
  }
}

/** Delete a kept photo. The camera's own files are left to the system. */
export function forgetPhoto(uri: string | null | undefined): void {
  if (!uri) {
    return;
  }

  try {
    const file = new File(uri);

    if (file.uri.startsWith(folder().uri) && file.exists) {
      file.delete();
    }
  } catch {
    // Already gone, or nothing to delete here.
  }
}
