import * as ImagePicker from 'expo-image-picker';

/**
 * The longest side a selfie is kept at (ADR 0116). A phone camera's photo runs to
 * several megabytes: more than some servers accept, and slow to send on a weak
 * signal. A selfie only has to show a face, and at this size it is a few hundred
 * kilobytes.
 */
const LONGEST_SIDE = 1280;

/**
 * Capture a verification selfie for a DTR punch. Returns the local file URI, or
 * null when permission is denied or the user cancels (the selfie is optional).
 */
export async function captureSelfie(): Promise<string | null> {
  try {
    const { status } = await ImagePicker.requestCameraPermissionsAsync();

    if (status !== 'granted') {
      return null;
    }

    const result = await ImagePicker.launchCameraAsync({
      cameraType: ImagePicker.CameraType.front,
      quality: 0.5,
      allowsEditing: false,
    });

    if (result.canceled || !result.assets?.[0]) {
      return null;
    }

    return await shrink(result.assets[0].uri);
  } catch {
    return null;
  }
}

/**
 * The photo scaled down to {@link LONGEST_SIDE}. Decoded at that size, so the
 * full-size picture is never held in memory. An app built before the image
 * module was added has no native half to call, and its photo is sent as taken.
 */
async function shrink(uri: string): Promise<string> {
  try {
    const { ImageManipulator, SaveFormat } = await import('expo-image-manipulator');
    const context = ImageManipulator.manipulate(uri, { maxWidth: LONGEST_SIDE, maxHeight: LONGEST_SIDE });
    const image = await context.renderAsync();
    const saved = await image.saveAsync({ compress: 0.7, format: SaveFormat.JPEG });

    context.release();
    image.release();

    return saved.uri;
  } catch {
    return uri;
  }
}
