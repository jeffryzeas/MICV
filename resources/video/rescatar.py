"""
Rescata videos H.264 dañados que ffmpeg no puede leer («Invalid NAL unit size», «missing picture in access unit»).

Pasa mucho con videos bajados de páginas de novelas/series: el MP4 dice que cada cuadro empieza con un largo
de N bytes, pero en realidad usa otro tamaño, o trae el formato «Annex B» (00 00 00 01) adentro del MP4.
El navegador y ffmpeg leen basura y se rinden. Aquí se prueba cuál es el formato real y se arma un MP4 sano.

Solo usa la biblioteca estándar de Python + ffmpeg.
Uso: python3 rescatar.py ENTRADA SALIDA FFMPEG [SEGUNDOS_MAX]
Salida (stdout, una línea JSON): {"ok": true, "metodo": "..."} o {"ok": false, "error": "..."}
"""
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile

ERRORES = re.compile(rb"Invalid NAL|missing picture|error while decoding|non-existing PPS|decode_slice|no frame|Invalid data", re.I)
MUESTRA = 20  # segundos que se decodifican para juzgar cada intento


def errores(ffmpeg, args, tiempo=180):
    """Decodifica unos segundos y cuenta los errores. None si no se pudo ni empezar."""
    try:
        p = subprocess.run([ffmpeg, "-hide_banner", "-v", "error", "-nostdin", *args, "-t", str(MUESTRA), "-map", "0:v:0", "-f", "null", "-"],
                           capture_output=True, timeout=tiempo)
    except (subprocess.TimeoutExpired, OSError):
        return None
    n = len(ERRORES.findall(p.stderr))
    if p.returncode != 0 and n == 0:
        return None
    return n


def cajas_avcc(ruta):
    """Posiciones del byte «lengthSizeMinusOne» de cada caja avcC (va en el moov, normalmente pequeño)."""
    tam = os.path.getsize(ruta)
    pos = []
    with open(ruta, "rb") as f:
        # El moov puede estar al inicio o al final: se busca en los primeros y últimos 64 MB.
        for ini in sorted({0, max(0, tam - 64 * 1024 * 1024)}):
            f.seek(ini)
            datos = f.read(64 * 1024 * 1024)
            for m in re.finditer(rb"avcC", datos):
                p = ini + m.end() + 4  # versión, perfil, compatibilidad, nivel → luego lengthSizeMinusOne
                if p < tam:
                    pos.append(p)
    return sorted(set(pos))


def probar_largos(ffmpeg, entrada, salida, base):
    """El MP4 dice un tamaño de largo (1, 2 o 4 bytes) pero los cuadros usan otro: se prueba cada uno."""
    pos = cajas_avcc(entrada)
    if not pos:
        return None
    with open(entrada, "rb") as f:
        f.seek(pos[0])
        actual = f.read(1)[0] & 3
    copia = salida + ".prueba.mp4"
    shutil.copyfile(entrada, copia)
    mejor = None
    try:
        for largo in (3, 1, 0):  # 4, 2 y 1 byte
            if largo == actual:
                continue
            with open(copia, "r+b") as f:
                for p in pos:
                    f.seek(p)
                    b = f.read(1)[0]
                    f.seek(p)
                    f.write(bytes([(b & 0xFC) | largo]))
            n = errores(ffmpeg, ["-i", copia])
            if n is not None and (mejor is None or n < mejor[0]):
                mejor = (n, largo)
                if n == 0:
                    break
        if mejor is None or mejor[0] >= base:
            return None
        with open(copia, "r+b") as f:
            for p in pos:
                f.seek(p)
                b = f.read(1)[0]
                f.seek(p)
                f.write(bytes([(b & 0xFC) | mejor[1]]))
        os.replace(copia, salida)
        return "largo de NAL corregido a %d bytes" % (mejor[1] + 1)
    finally:
        if os.path.exists(copia):
            os.remove(copia)


def probar_annexb(ffmpeg, entrada, salida, base, fps):
    """Los cuadros vienen en formato Annex B (00 00 00 01) aunque el MP4 diga otra cosa: se sacan crudos y se rearman."""
    with tempfile.TemporaryDirectory() as tmp:
        crudo = os.path.join(tmp, "video.h264")
        r = subprocess.run([ffmpeg, "-hide_banner", "-v", "error", "-nostdin", "-y", "-i", entrada, "-map", "0:v:0", "-c", "copy", "-f", "data", crudo],
                           capture_output=True)
        if r.returncode != 0 or not os.path.exists(crudo) or os.path.getsize(crudo) == 0:
            return None
        with open(crudo, "rb") as f:
            cabeza = f.read(1024 * 1024)
        if b"\x00\x00\x01" not in cabeza:
            return None
        n = errores(ffmpeg, ["-f", "h264", "-r", fps, "-i", crudo])
        if n is None or n >= base:
            return None
        r = subprocess.run([ffmpeg, "-hide_banner", "-v", "error", "-nostdin", "-y", "-fflags", "+genpts", "-f", "h264", "-r", fps, "-i", crudo,
                            "-i", entrada, "-map", "0:v:0", "-map", "1:a:0?", "-c", "copy", "-movflags", "+faststart", salida], capture_output=True)
        if r.returncode != 0:
            return None
        return "cuadros Annex B rearmados"


def main():
    if len(sys.argv) < 4:
        print(json.dumps({"ok": False, "error": "uso: rescatar.py ENTRADA SALIDA FFMPEG"}))
        return 2
    entrada, salida, ffmpeg = sys.argv[1:4]
    fps = "30"
    try:
        p = subprocess.run([os.path.join(os.path.dirname(ffmpeg), "ffprobe") if os.path.basename(ffmpeg) == "ffmpeg" else "ffprobe",
                            "-v", "error", "-select_streams", "v:0", "-show_entries", "stream=avg_frame_rate,r_frame_rate", "-of", "json", entrada],
                           capture_output=True, timeout=60)
        s = (json.loads(p.stdout or b"{}").get("streams") or [{}])[0]
        for k in ("avg_frame_rate", "r_frame_rate"):
            v = s.get(k, "0/0")
            a, _, b = v.partition("/")
            if b and float(b) > 0 and float(a) > 0:
                fps = v
                break
    except Exception:
        pass

    base = errores(ffmpeg, ["-i", entrada])
    if base == 0:
        print(json.dumps({"ok": False, "error": "el video no tiene cuadros rotos que corregir"}))
        return 1
    base = 10 ** 9 if base is None else base
    for intento in (lambda: probar_largos(ffmpeg, entrada, salida, base), lambda: probar_annexb(ffmpeg, entrada, salida, base, fps)):
        try:
            metodo = intento()
        except Exception as e:  # un intento que falla no impide el siguiente
            metodo = None
            sys.stderr.write("%s\n" % e)
        if metodo:
            print(json.dumps({"ok": True, "metodo": metodo}))
            return 0
    print(json.dumps({"ok": False, "error": "el archivo está dañado de una forma que no se puede reparar"}))
    return 1


if __name__ == "__main__":
    sys.exit(main())
