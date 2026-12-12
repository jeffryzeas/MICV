// Foto del chat: endereza según EXIF, limita a 4096 px y QUITA los metadatos (GPS, cámara, fecha), como WhatsApp.
const sharp = require("sharp");
const [, , entrada, salida, formato] = process.argv;
let img = sharp(entrada, { limitInputPixels: 80000000, animated: formato === "webp" })
    .rotate()
    .resize({ width: 4096, height: 4096, fit: "inside", withoutEnlargement: true });
img = formato === "png" ? img.png({ compressionLevel: 8 }) : formato === "webp" ? img.webp({ quality: 90 }) : img.jpeg({ quality: 90, mozjpeg: true });
img.toFile(salida).catch((e) => {
    console.error(e.message);
    process.exit(1);
});
