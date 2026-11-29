"""Fabrique les vidéos de règles : python public/video_regles/build.py [jeu ...]

Pipeline : page HTML + <canvas> (moteur.js / jeux.js) -> Playwright pilote Chrome et capture une image
par 1/25 s -> ffmpeg assemble le MP4 (H.264). Pour chaque jeu, génère aussi la voix (edge-tts, Denise)
scène par scène et le fichier <jeu>.json lu par l'application (src, horodatage et audio de chaque phrase).

Prérequis : pip install playwright imageio-ffmpeg edge-tts   (Chrome ou Edge installé)
"""
import base64
import json
import subprocess
import sys
import threading
from pathlib import Path

import imageio_ffmpeg
from playwright.sync_api import sync_playwright

DOSSIER = Path(__file__).resolve().parent
FPS = 25
VOIX = "fr-FR-DeniseNeural"
URL = (DOSSIER / "video.html").as_uri()


def serveur():
    """Petit serveur local (les scripts du canvas se chargent plus proprement qu'en file://)."""
    import functools
    import http.server

    handler = functools.partial(http.server.SimpleHTTPRequestHandler, directory=str(DOSSIER))
    handler.log_message = lambda *a, **k: None
    httpd = http.server.ThreadingHTTPServer(("127.0.0.1", 0), handler)
    threading.Thread(target=httpd.serve_forever, daemon=True).start()
    return httpd


def voix(texte, fichier):
    # Processus séparé : Playwright occupe déjà la boucle asyncio de ce processus.
    subprocess.run([sys.executable, "-m", "edge_tts", "--voice", VOIX, "--rate=-3%", "--text", texte,
                    "--write-media", str(fichier)], check=True, capture_output=True)


def melanger(silencieux, narration, sortie, duree):
    """Ajoute la voix dans la vidéo : chaque mp3 est placé à son instant, puis tout est encodé en AAC."""
    entrees, filtres, noms = [], [], []
    for i, ligne in enumerate(narration):
        entrees += ["-i", str(DOSSIER / Path(ligne["audio"]).name)]
        filtres.append(f"[{i + 1}:a]adelay={int(ligne['at'] * 1000)}:all=1[a{i}]")
        noms.append(f"[a{i}]")
    filtres.append("".join(noms) + f"amix=inputs={len(noms)}:normalize=0,apad[voix]")
    subprocess.run(
        [imageio_ffmpeg.get_ffmpeg_exe(), "-y", "-loglevel", "error", "-i", str(silencieux), *entrees,
         "-filter_complex", ";".join(filtres), "-map", "0:v", "-map", "[voix]", "-c:v", "copy",
         "-c:a", "aac", "-b:a", "128k", "-t", f"{duree}", "-movflags", "+faststart", str(sortie)],
        check=True, stdin=subprocess.DEVNULL,
    )


def construire(page, base, jeu):
    page.goto(f"{base}/video.html?jeu={jeu}&export=1")
    duree = page.evaluate("JEU.duree")
    narration = page.evaluate("narration()")

    # Voix : un mp3 par phrase.
    for i, ligne in enumerate(narration, 1):
        mp3 = DOSSIER / f"{jeu}-{i}.mp3"
        voix(ligne["text"], mp3)
        ligne["audio"] = f"/video_regles/{mp3.name}"

    # Images -> ffmpeg (JPEG envoyés sur stdin).
    mp4 = DOSSIER / f"{jeu}.mp4"
    silencieux = DOSSIER / f"{jeu}.silencieux.mp4"
    ffmpeg = subprocess.Popen(
        [imageio_ffmpeg.get_ffmpeg_exe(), "-y", "-loglevel", "error", "-f", "image2pipe", "-framerate", str(FPS),
         "-c:v", "mjpeg", "-i", "-", "-c:v", "libx264", "-pix_fmt", "yuv420p", "-crf", "23", "-preset", "medium",
         "-movflags", "+faststart", str(silencieux)],
        stdin=subprocess.PIPE,
    )
    total = int(duree * FPS)
    for n in range(total):
        data = page.evaluate("t => { render(t); return cv.toDataURL('image/jpeg', 0.92); }", n / FPS)
        ffmpeg.stdin.write(base64.b64decode(data.split(",", 1)[1]))
    ffmpeg.stdin.close()
    ffmpeg.wait()
    melanger(silencieux, narration, mp4, duree)
    silencieux.unlink()

    (DOSSIER / f"{jeu}.json").write_text(
        json.dumps({"src": f"/video_regles/{mp4.name}", "sound": True, "narration": narration}, ensure_ascii=False, indent=2),
        encoding="utf-8",
    )
    print(f"{jeu}: {total} images, {mp4.stat().st_size // 1024} Ko")


def calcul_impossible():
    """La vidéo du calcul impossible existe déjà (muette) : on y ajoute seulement la voix."""
    json_file = DOSSIER / "calcul_impossible.json"
    data = json.loads(json_file.read_text(encoding="utf-8"))
    mp4 = DOSSIER / "calcul-impossible.mp4"
    silencieux = DOSSIER / "calcul-impossible.silencieux.mp4"
    if not silencieux.exists():
        mp4.rename(silencieux)  # sauvegarde de l'original muet
    melanger(silencieux, data["narration"], mp4, 38)
    data["sound"] = True
    json_file.write_text(json.dumps(data, ensure_ascii=False, indent=2), encoding="utf-8")
    print("calcul_impossible: voix ajoutée")


def main():
    if sys.argv[1:] == ["--calcul"]:
        calcul_impossible()
        return
    httpd = serveur()
    base = f"http://127.0.0.1:{httpd.server_address[1]}"
    with sync_playwright() as p:
        try:
            navigateur = p.chromium.launch(channel="chrome")
        except Exception:
            navigateur = p.chromium.launch(channel="msedge")
        page = navigateur.new_page(viewport={"width": 1280, "height": 720})
        jeux = sys.argv[1:]
        if not jeux:
            page.goto(f"{base}/video.html?jeu=jokes_of_tonton&export=1")
            jeux = page.evaluate("Object.keys(JEUX)")
        for jeu in jeux:
            construire(page, base, jeu)
        navigateur.close()


if __name__ == "__main__":
    main()
