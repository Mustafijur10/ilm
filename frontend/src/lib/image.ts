/**
 * Makes a phone photo smaller before it is sent, which saves mobile data and
 * turns it the right way up. Other files, or images the browser cannot read,
 * are returned unchanged and the API decides.
 */
export async function shrinkImage(file: File, maxSide = 2000): Promise<File> {
  if (!file.type.startsWith("image/")) return file;
  try {
    const image = await createImageBitmap(file);
    const scale = Math.min(1, maxSide / Math.max(image.width, image.height));
    const canvas = document.createElement("canvas");
    canvas.width = Math.round(image.width * scale);
    canvas.height = Math.round(image.height * scale);
    const context = canvas.getContext("2d")!;
    context.fillStyle = "#fff";
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.drawImage(image, 0, 0, canvas.width, canvas.height);
    image.close();
    const blob = await new Promise<Blob | null>((done) =>
      canvas.toBlob(done, "image/jpeg", 0.88),
    );
    return blob
      ? new File([blob], file.name.replace(/\.\w+$/, "") + ".jpg", { type: blob.type })
      : file;
  } catch {
    return file;
  }
}
