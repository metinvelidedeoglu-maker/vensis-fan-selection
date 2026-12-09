"""Authenticated Selection Suite PDF rendering and short-lived file delivery."""
import base64
import hashlib
import hmac
import os
import secrets
import threading
import time
from pathlib import Path

from flask import Flask, Response, abort, jsonify, request

from render import render

app = Flask(__name__)
app.config["MAX_CONTENT_LENGTH"] = 2 * 1024 * 1024
app.config["SEND_FILE_MAX_AGE_DEFAULT"] = 0
suite = Path(os.environ.get("SUITE_DIRECTORY", "/suite")).resolve()
token = os.environ["PDF_RENDER_TOKEN"]
if len(token) < 32:
    raise RuntimeError("Set a dedicated PDF_RENDER_TOKEN.")
render_slot = threading.BoundedSemaphore(1)
cache_lock = threading.Lock()
cache = {}
ttl_seconds = 600
cache_limit = 96 * 1024 * 1024


@app.after_request
def private_response(response):
    response.headers["Cache-Control"] = "private, no-store"
    response.headers["X-Content-Type-Options"] = "nosniff"
    response.headers["Referrer-Policy"] = "no-referrer"
    return response


@app.get("/health")
def health():
    return jsonify(ok=True)


def expire(batch_id):
    with cache_lock:
        cache.pop(batch_id, None)


@app.post("/render")
def create_pdfs():
    if not hmac.compare_digest(request.headers.get("Authorization", "").encode(), ("Bearer " + token).encode()):
        abort(401)
    body = request.get_json()
    if not isinstance(body, dict):
        abort(400)
    packet = body.get("printInput", {})
    language = body.get("language", "tr")
    delivery = body.get("delivery", "files")
    if not isinstance(packet, dict) or language not in ("tr", "en") or delivery not in ("files", "inline"):
        abort(400)
    project = packet.get("project")
    if not isinstance(project, dict) or not isinstance(project.get("items"), list) or not project["items"]:
        abort(400)
    if not render_slot.acquire(blocking=False):
        return jsonify(error="PDF service is busy. Retry shortly."), 503, {"Retry-After": "5"}
    try:
        try:
            pdfs = render(packet, suite, language)
        except (ValueError, KeyError, TypeError):
            return jsonify(error="Project data or quotation total could not be verified."), 422
        except Exception:
            return jsonify(error="The Suite print pages could not be rendered."), 502
        batch_id = secrets.token_urlsafe(32)
        files = []
        for name, data in pdfs.items():
            if not data.startswith(b"%PDF-"):
                abort(502)
            meta = {"filename": name + ".pdf", "mimeType": "application/pdf", "size": len(data),
                    "sha256": hashlib.sha256(data).hexdigest()}
            if delivery == "inline":
                meta["data"] = base64.b64encode(data).decode("ascii")
            else:
                meta["path"] = f"/files/{batch_id}/{name}.pdf"
            files.append(meta)
        if delivery == "files":
            with cache_lock:
                used = sum(len(data) for _, docs in cache.values() for data in docs.values())
                if used + sum(map(len, pdfs.values())) > cache_limit:
                    return jsonify(error="Temporary file capacity reached. Retry later."), 503
                cache[batch_id] = (time.monotonic() + ttl_seconds, pdfs)
            cleanup = threading.Timer(ttl_seconds, expire, args=(batch_id,))
            cleanup.daemon = True
            cleanup.start()
        return jsonify(files=files, expiresInSeconds=ttl_seconds if delivery == "files" else None)
    finally:
        render_slot.release()


@app.get("/files/<batch_id>/<name>.pdf")
def download(batch_id, name):
    with cache_lock:
        expires, docs = cache.get(batch_id, (0, {}))
        data = docs.get(name) if expires > time.monotonic() else None
    if data is None:
        abort(404)
    return Response(data, mimetype="application/pdf", headers={"Content-Disposition": f'attachment; filename="{name}.pdf"'})
