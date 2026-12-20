"""
Rescata videos H.264 dañados que ffmpeg no puede leer («Invalid NAL unit size», «missing picture in access unit»).

Pasa mucho con videos bajados de páginas de novelas/series: el MP4 dice que cada cuadro empieza con un largo
de N bytes, pero en realidad usa otro tamaño, o trae el formato «Annex B» (00 00 00 01) adentro del MP4.
El navegador y ffmpeg leen basura y se rinden. Aquí se prueba cuál es el formato real y se arma un MP4 sano.

Otro caso común: el índice del MP4 (dónde empieza cada cuadro) quedó corrido respecto a los datos — p. ej. un programa
movió el índice al inicio sin corregir las posiciones, o se agregaron/quitaron bytes. Entonces TODO sale roto (imagen y audio).
Se busca el corrimiento real y se corrigen las posiciones.

Solo usa la biblioteca estándar de Python + ffmpeg.
Uso: python3 rescatar.py ENTRADA SALIDA FFMPEG [SEGUNDOS_MAX]
Salida (stdout, una línea JSON): {"ok": true, "metodo": "..."} o {"ok": false, "error": "..."}
"""
import json
import mmap
import os
import struct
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


# ───────────── índice del MP4 ─────────────
CONTENEDORES = {b"moov", b"trak", b"mdia", b"minf", b"stbl", b"edts", b"dinf"}


def cajas(m, ini, fin):
    p = ini
    while p + 8 <= fin:
        tam, tipo = struct.unpack(">I4s", m[p:p + 8])
        cab = 8
        if tam == 1:
            tam = struct.unpack(">Q", m[p + 8:p + 16])[0]
            cab = 16
        elif tam == 0:
            tam = fin - p
        if tam < cab or p + tam > fin:
            return
        yield tipo, p, p + cab, p + tam
        p += tam


def pistas(m):
    """Por pista: tipo (vide/soun), tamaños de muestra, posiciones de los trozos (para corregirlas), stsc y largo de NAL."""
    res = []

    def recorrer(ini, fin, actual):
        for tipo, p, d, f in cajas(m, ini, fin):
            if tipo == b"trak":
                t = {"tipo": None, "stsz": [], "stco": [], "stsc": [], "nal": 4}
                recorrer(d, f, t)
                res.append(t)
            elif tipo in CONTENEDORES:
                recorrer(d, f, actual)
            elif actual is None:
                continue
            elif tipo == b"hdlr":
                actual["tipo"] = bytes(m[d + 8:d + 12])
            elif tipo == b"stsz":
                fijo, n = struct.unpack(">II", m[d + 4:d + 12])
                actual["stsz"] = [fijo] * n if fijo else list(struct.unpack(">%dI" % n, m[d + 12:d + 12 + 4 * n]))
            elif tipo in (b"stco", b"co64"):
                n = struct.unpack(">I", m[d + 4:d + 8])[0]
                w = 4 if tipo == b"stco" else 8
                actual["stco"] = [(d + 8 + w * k, w) for k in range(n)]
            elif tipo == b"stsc":
                n = struct.unpack(">I", m[d + 4:d + 8])[0]
                actual["stsc"] = [struct.unpack(">III", m[d + 8 + 12 * k:d + 20 + 12 * k]) for k in range(n)]
            elif tipo == b"stsd":
                k = bytes(m[d:f]).find(b"avcC")
                if k >= 0:
                    actual["nal"] = (m[d + k + 8] & 3) + 1

    for tipo, p, d, f in cajas(m, 0, len(m)):
        if tipo == b"moov":
            recorrer(d, f, None)
    return res


def posiciones(m, t, maximo):
    """Posición y tamaño de las primeras «maximo» muestras de la pista."""
    out = []
    reglas = t["stsc"] or [(1, 1, 1)]
    s = 0
    for c, (pos, w) in enumerate(t["stco"], start=1):
        por = next((spc for fc, spc, _ in reversed(reglas) if fc <= c), 1)
        base = int.from_bytes(m[pos:pos + w], "big")
        for _ in range(por):
            if s >= len(t["stsz"]) or len(out) >= maximo:
                return out
            out.append((base, t["stsz"][s]))
            base += t["stsz"][s]
            s += 1
    return out


def cuadro_valido(m, o, n, largo):
    """¿En o empieza un cuadro H.264 de n bytes bien armado (NALs con largo de «largo» bytes que llenan justo el cuadro)?"""
    if o < 0 or o + n > len(m) or n < largo + 1:
        return False
    p, fin = o, o + n
    while p < fin:
        if p + largo >= fin:
            return False
        L = int.from_bytes(m[p:p + largo], "big")
        if L == 0 or p + largo + L > fin or m[p + largo] & 0x80:
            return False
        p += largo + L
    return p == fin


def probar_desfase(ffmpeg, entrada, salida, base):
    """El índice está corrido: busca el corrimiento con el que los cuadros de video calzan y corrige todas las posiciones."""
    with open(entrada, "rb") as f, mmap.mmap(f.fileno(), 0, access=mmap.ACCESS_READ) as m:
        todas = pistas(m)
        video = next((t for t in todas if t["tipo"] == b"vide" and t["stco"] and t["stsz"]), None)
        if not video:
            return None
        muestras = posiciones(m, video, 40)
        if len(muestras) < 5:
            return None
        L = video["nal"]

        def puntos(d):
            return sum(cuadro_valido(m, o + d, n, L) for o, n in muestras)

        if puntos(0) >= len(muestras) * 0.8:
            return None  # el índice está bien: el daño es otro
        o0, n0 = muestras[0]
        # El primer NAL casi siempre mide menos de 64 KB: su largo empieza con (L-2) ceros.
        pref = b"\x00" * max(0, L - 2)
        radio = min(len(m), (256 if pref else 4) * 1024 * 1024)
        ini, fin = max(0, o0 - radio), min(len(m) - n0, o0 + radio)
        mejor = (0, 0)
        p = ini
        while True:
            p = m.find(pref, p, fin) if pref else (p if p < fin else -1)
            if p < 0:
                break
            if cuadro_valido(m, p, n0, L):
                pts = puntos(p - o0)
                if pts > mejor[0]:
                    mejor = (pts, p - o0)
                    if pts == len(muestras):
                        break
            p += 1
    pts, d = mejor
    if d == 0 or pts < len(muestras) * 0.8:
        return None
    shutil.copyfile(entrada, salida)
    with open(salida, "r+b") as f:
        for t in todas:
            for pos, w in t["stco"]:
                f.seek(pos)
                v = int.from_bytes(f.read(w), "big") + d
                if v < 0 or v >= 1 << (8 * w):
                    raise ValueError("corrimiento fuera de rango")
                f.seek(pos)
                f.write(v.to_bytes(w, "big"))
    n = errores(ffmpeg, ["-i", salida])
    if n is None or n >= base:
        os.remove(salida)
        return None
    return "índice corrido %+d bytes corregido" % d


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
    for intento in (lambda: probar_desfase(ffmpeg, entrada, salida, base), lambda: probar_largos(ffmpeg, entrada, salida, base), lambda: probar_annexb(ffmpeg, entrada, salida, base, fps)):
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
