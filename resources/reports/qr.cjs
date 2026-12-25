'use strict';
// Código QR en SVG (documentos con validación).
require('qrcode').toString(process.argv[2] || '', { type: 'svg', errorCorrectionLevel: 'M', margin: 0 }).then((s) => process.stdout.write(s)).catch((e) => { process.stderr.write(e.message); process.exitCode = 1; });
