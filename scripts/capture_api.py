#!/usr/bin/env python3
"""Capture Sanctum actual API responses. Run only against a disposable local demo DB."""
import argparse
import datetime
import html
import json
import os
import pathlib
import shutil
import subprocess
import tempfile
import urllib.error
import urllib.parse
import urllib.request
import uuid

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--base-url", default="http://127.0.0.1:8000")
parser.add_argument("--output", default="screenshots")
parser.add_argument("--browser", help="Path to Chromium, Chrome or Microsoft Edge")
parser.add_argument("--confirm-demo", action="store_true", help="Confirm the target DB is a local demo database.")
args = parser.parse_args()
if not args.confirm_demo:
    parser.error("Use --confirm-demo only for a disposable demo database.")
base = args.base_url.rstrip("/")
if urllib.parse.urlsplit(base).hostname not in ("localhost", "127.0.0.1", "::1"):
    parser.error("This script accepts only a local API server.")
out = pathlib.Path(args.output).resolve()
out.mkdir(parents=True, exist_ok=True)
browser = args.browser
if not browser:
    for candidate in ("google-chrome", "chromium", "chromium-browser", "msedge", "chrome"):
        browser = shutil.which(candidate)
        if browser:
            break
if not browser and os.name == "nt":
    for folder, tail in [
        ("PROGRAMFILES(X86)", r"Microsoft\Edge\Application\msedge.exe"),
        ("PROGRAMFILES", r"Google\Chrome\Application\chrome.exe"),
        ("PROGRAMFILES", r"Microsoft\Edge\Application\msedge.exe"),
    ]:
        test = pathlib.Path(os.environ.get(folder, "C:\\")) / tail
        if test.is_file():
            browser = str(test)
            break
if not browser:
    parser.error("Chromium/Chrome/Edge not found. Use --browser with its absolute path.")

def call(method, path, payload=None, expected=200):
    request = urllib.request.Request(
        base + path,
        method=method,
        headers={**headers, "Accept": "application/json", "Content-Type": "application/json"},
        data=json.dumps(payload).encode("utf-8") if payload is not None else None,
    )
    try:
        response = urllib.request.urlopen(request, timeout=20)
    except urllib.error.HTTPError as exc:
        response = exc
    with response:
        raw = response.read().decode("utf-8")
        status = response.status
    # Verification BEFORE capture, never synthesize a successful API response.
    if status != expected:
        raise RuntimeError(f"{method} {path} returned {status}, expected {expected}: {raw[:500]}")
    body = json.loads(raw) if raw else None
    return {"method": method, "url": base + path, "status": status, "request": payload,
            "response": body, "captured_at": datetime.datetime.now(datetime.timezone.utc).isoformat()}

def render(name, title, result, notes, compact=None):
    # Les secrets sont masqués avant toute écriture.
    (out / f"{name}.json").write_text(json.dumps(result, ensure_ascii=False, indent=2), encoding="utf-8")
    esc = lambda x: html.escape(str(x))
    actual = result["response"] if compact is None else compact
    code = esc(json.dumps(actual, ensure_ascii=False, indent=2))
    request = "" if result["request"] is None else (
        "<h3>Corps de la requête</h3><pre>"+esc(json.dumps(result["request"], indent=2))+"</pre>"
    )
    detail = "" if compact is None else " · extrait du JSON réel (fichier JSON complet joint)"
    page = """<!doctype html><html lang="fr"><meta charset="utf-8"><title>TP 10 · réponse HTTP réelle</title>
<style>
*{box-sizing:border-box} body{font-family:system-ui,sans-serif;background:#eef3f7;color:#142e40;margin:0;padding:36px}
main{background:white;max-width:1320px;margin:auto;border:1px solid #cddbe2;border-radius:15px;padding:30px}
h1{font-size:32px;margin:0 0 12px}h2{font-size:18px;margin:20px 0 8px}h3{font-size:15px;margin:12px 0 6px}
.top{display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;color:#496271;font-size:13px;letter-spacing:.04em}
.status{background:#e1f7e8;border-radius:7px;color:#116133;font-weight:700;padding:7px 12px;font-size:18px}
.error{background:#ffebde;color:#934212}.url{font:16px monospace;background:#eff5f7;border-radius:7px;padding:16px;overflow-wrap:anywhere}
.note{font-size:16px;color:#006e61;border-left:4px solid #0d9e89;padding:8px 16px;background:#f1fcf9}
pre{font:14px/1.38 Consolas,monospace;white-space:pre-wrap;overflow-wrap:anywhere;background:#172d3c;color:#e3f0f6;padding:18px;border-radius:7px;margin:0}
.foot{color:#5e6f79;font-size:12px;margin-top:14px}
</style><main>"""
    page += f'<div class="top"><span>ECOMMERCE API / TP 10</span><span>CAPTURE HTTP RÉELLE</span></div><h1>{esc(title)}</h1>'
    page += f'<p class="url"><strong>{esc(result["method"])}</strong> {esc(result["url"])}</p>'
    page += f'<div style="display:flex;align-items:center;gap:16px"><span class="status {"error" if result["status"]>=400 else ""}">HTTP {result["status"]}</span><span>{esc(result["captured_at"])} UTC</span></div>'
    page += f'<p class="note">{esc(notes)}</p>{request}<h2>Réponse JSON{esc(detail)}</h2><pre>{code}</pre><p class="foot">Capturé depuis le serveur Laravel local par scripts/capture_api.py. Données de démonstration fictives.</p></main></html>'
    with tempfile.TemporaryDirectory(ignore_cleanup_errors=True) as d:
        tmp = pathlib.Path(d)
        html_path = tmp / "response.html"
        html_path.write_text(page, encoding="utf-8")
        screenshot = out / f"{name}.png"
        subprocess.run([browser, "--headless", "--disable-dev-shm-usage",
                        "--hide-scrollbars", "--window-size=1100,1000",
                        f"--user-data-dir={tmp / 'browser-profile'}",
                        f"--screenshot={screenshot}", html_path.as_uri()],
                       check=True, timeout=40, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        if not screenshot.is_file() or screenshot.stat().st_size < 1000:
            raise RuntimeError(f"Screenshot not created: {screenshot}")
    print("Saved", screenshot)

headers = {}
identity = {"email": "alice-"+uuid.uuid4().hex[:8]+"@example.test", "password": uuid.uuid4().hex}
def authenticate(path, data, expected, name, title):
    result = call("POST", "/api/auth/"+path, data, expected)
    headers["Authorization"] = "Bearer " + result["response"]["access_token"]
    result["response"]["access_token"] = "[masqué]"
    result["request"] = {k: "[masqué]" if "password" in k else v for k,v in data.items()}
    render(name, title, result, "Le mot de passe et le jeton sont masqués.")

render("01-anonyme", "Profil sans jeton", call("GET","/api/auth/me",expected=401), "Le profil exige une authentification.")
authenticate("register", dict(identity,name="Alice",password_confirmation=identity["password"]),201,"02-inscription","Création du compte")
call("POST","/api/auth/logout")
authenticate("login",dict(identity,device_name="Chrome local"),200,"03-connexion","Connexion par appareil")
profile = call("GET","/api/auth/me")
assert profile["response"]["roles"][0]["name"] == "USER"
render("04-profil","Profil authentifié",profile,"Le serveur attribue le rôle USER à l’inscription.")
render("05-interdit","Écriture réservée aux administrateurs",call("POST","/api/products",{},403),"Le jeton USER est valide mais ne permet pas de créer un produit.")
order = call("POST","/api/orders",{"items":[{"product_id":1,"quantity":1}]},201)
row = order["response"]["data"]
render("06-commande","Commande du client connecté",order,"Le serveur déduit le client du compte.",{k: row[k] for k in ["id","status","total_amount"]})
render("07-deconnexion","Révocation du jeton",call("POST","/api/auth/logout"),"Seul le jeton actif est supprimé.")
render("08-revocation","Réutilisation du jeton révoqué",call("GET","/api/auth/me",expected=401),"Le même jeton ne donne plus accès au profil.")
